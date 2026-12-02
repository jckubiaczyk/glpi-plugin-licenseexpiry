<?php

/**
 * Ajoute la carte "Expiration des licences" au tableau de bord Central
 * (en bas de la grille) si elle n'y est pas déjà.
 */
function plugin_licenseexpiry_add_dashboard_card(): void
{
    global $DB;

    $dashboard_id = null;
    $dashboard = new \Glpi\Dashboard\Dashboard();
    if ($dashboard->getFromDB('central')) {
        $dashboard_id = $dashboard->fields['id'];
    } else {
        $iterator = $DB->request([
            'FROM'  => 'glpi_dashboards_dashboards',
            'WHERE' => ['name' => 'Central'],
            'LIMIT' => 1,
        ]);
        $dashboard_id = count($iterator) ? $iterator->current()['id'] : null;
    }
    if (!$dashboard_id) {
        return;
    }

    $existing = $DB->request([
        'FROM'  => 'glpi_dashboards_items',
        'WHERE' => [
            'dashboards_dashboards_id' => $dashboard_id,
            'card_id'                  => 'plugin_licenseexpiry_table',
        ],
    ]);
    if (count($existing) > 0) {
        return;
    }

    $max_y = 0;
    $rows = $DB->request([
        'SELECT' => ['y', 'height'],
        'FROM'   => 'glpi_dashboards_items',
        'WHERE'  => ['dashboards_dashboards_id' => $dashboard_id],
    ]);
    foreach ($rows as $row) {
        $max_y = max($max_y, (int) $row['y'] + (int) $row['height']);
    }

    $DB->insert('glpi_dashboards_items', [
        'dashboards_dashboards_id' => $dashboard_id,
        'gridstack_id'             => 'plugin_licenseexpiry_table_' . bin2hex(random_bytes(8)),
        'card_id'                  => 'plugin_licenseexpiry_table',
        'x'                        => 0,
        'y'                        => $max_y,
        'width'                    => 14,
        'height'                   => 6,
        'card_options'             => json_encode([
            'color'      => '#ffffff',
            'widgettype' => 'licenseExpiryTable',
        ]),
    ]);
}

/**
 * Ajoute un destinataire à la notification "Alertes licences" de GLPI s'il n'y est pas.
 */
function plugin_licenseexpiry_ensure_notification_target(int $items_id): void
{
    $notif = new Notification();
    if (!$notif->getFromDBByCrit(['itemtype' => 'SoftwareLicense', 'event' => 'alert'])) {
        return;
    }
    $criteria = [
        'notifications_id' => $notif->fields['id'],
        'type'             => Notification::USER_TYPE,
        'items_id'         => $items_id,
    ];
    $target = new NotificationTarget();
    if (!$target->getFromDBByCrit($criteria)) {
        $target->add($criteria);
    }
}

function plugin_licenseexpiry_install()
{
    global $DB;

    // Create config table
    if (!$DB->tableExists('glpi_plugin_licenseexpiry_configs')) {
        $query = "CREATE TABLE `glpi_plugin_licenseexpiry_configs` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `alert_days_orange` int unsigned NOT NULL DEFAULT 30,
            `notify_enabled` tinyint(1) NOT NULL DEFAULT 1,
            `notify_frequency_days` int unsigned NOT NULL DEFAULT 1,
            `notify_email` varchar(255) DEFAULT NULL,
            `color_expired` varchar(7) NOT NULL DEFAULT '#ffcdd2',
            `color_expired_text` varchar(7) NOT NULL DEFAULT '#b71c1c',
            `color_warning` varchar(7) NOT NULL DEFAULT '#ffe0b2',
            `color_warning_text` varchar(7) NOT NULL DEFAULT '#e65100',
            `color_valid` varchar(7) NOT NULL DEFAULT '#c8e6c9',
            `color_valid_text` varchar(7) NOT NULL DEFAULT '#1b5e20',
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        $DB->doQuery($query);

        // Insert default config
        $DB->insert('glpi_plugin_licenseexpiry_configs', [
            'id'                   => 1,
            'alert_days_orange'    => 30,
            'notify_enabled'       => 1,
            'notify_frequency_days' => 1,
            'notify_email'         => '',
            'date_mod'             => date('Y-m-d H:i:s'),
        ]);
    }

    // Migration 1.1.1 : colonne jamais utilisée
    if ($DB->fieldExists('glpi_plugin_licenseexpiry_configs', 'alert_days_red')) {
        $DB->doQuery("ALTER TABLE `glpi_plugin_licenseexpiry_configs` DROP COLUMN `alert_days_red`");
    }

    // Migration 1.2.0 : synchronisation Microsoft 365
    $m365_fields = [
        'm365_enabled'       => "tinyint(1) NOT NULL DEFAULT 0",
        'm365_tenant_id'     => "varchar(64) DEFAULT NULL",
        'm365_client_id'     => "varchar(64) DEFAULT NULL",
        'm365_client_secret' => "text DEFAULT NULL",
        'm365_secret_expire' => "date DEFAULT NULL",
        'm365_sync_users'    => "tinyint(1) NOT NULL DEFAULT 1",
        'm365_ignore_trials' => "tinyint(1) NOT NULL DEFAULT 1",
        'm365_excluded_skus' => "text DEFAULT NULL",
        'm365_entities_id'   => "int unsigned NOT NULL DEFAULT 0",
        'm365_last_sync'     => "timestamp NULL DEFAULT NULL",
        'm365_last_result'   => "mediumtext DEFAULT NULL",
    ];
    foreach ($m365_fields as $field => $definition) {
        if (!$DB->fieldExists('glpi_plugin_licenseexpiry_configs', $field)) {
            $DB->doQuery("ALTER TABLE `glpi_plugin_licenseexpiry_configs` ADD `$field` $definition");
        }
    }
    if (!$DB->tableExists('glpi_plugin_licenseexpiry_m365skus')) {
        $DB->doQuery("CREATE TABLE `glpi_plugin_licenseexpiry_m365skus` (
            `id` int unsigned NOT NULL AUTO_INCREMENT,
            `sku_id` varchar(36) NOT NULL,
            `sku_part_number` varchar(255) DEFAULT NULL,
            `softwarelicenses_id` int unsigned NOT NULL DEFAULT 0,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `sku_id` (`sku_id`),
            KEY `softwarelicenses_id` (`softwarelicenses_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    CronTask::register('PluginLicenseexpiryM365', 'm365sync', DAY_TIMESTAMP, [
        'comment' => 'Microsoft 365 licenses synchronization',
        'mode'    => CronTask::MODE_EXTERNAL,
        'state'   => CronTask::STATE_DISABLE,
        'hourmin' => 5,
        'hourmax' => 7,
    ]);

    // Enable license alerts on root entity if not already
    $entity = new Entity();
    $entity->getFromDB(0);
    if ($entity->fields['use_licenses_alert'] == 0) {
        $entity->update([
            'id'                               => 0,
            'use_licenses_alert'               => 1,
            'send_licenses_alert_before_delay' => 30 * DAY_TIMESTAMP,
        ]);
    }

    // Activate the software cron task
    $crontask = new CronTask();
    if ($crontask->getFromDBbyName('SoftwareLicense', 'software')) {
        if ($crontask->fields['state'] == 0) {
            $crontask->update([
                'id'    => $crontask->fields['id'],
                'state' => 1,
            ]);
        }
    }

    plugin_licenseexpiry_add_dashboard_card();

    // Destinataires de la notification GLPI "Alertes licences" :
    // administrateur GLPI + email supplémentaire du plugin
    plugin_licenseexpiry_ensure_notification_target(Notification::GLOBAL_ADMINISTRATOR);
    plugin_licenseexpiry_ensure_notification_target(PluginLicenseexpiryConfig::EXTRA_EMAIL_TARGET);

    return true;
}

function plugin_licenseexpiry_uninstall()
{
    global $DB;

    $DB->doQuery("DROP TABLE IF EXISTS `glpi_plugin_licenseexpiry_configs`");
    $DB->doQuery("DROP TABLE IF EXISTS `glpi_plugin_licenseexpiry_m365skus`");
    CronTask::unregister('licenseexpiry');

    // Remove dashboard card
    $DB->doQuery("DELETE FROM `glpi_dashboards_items` WHERE `card_id` = 'plugin_licenseexpiry_table'");

    // Remove the plugin's notification target
    $DB->delete('glpi_notificationtargets', [
        'type'     => Notification::USER_TYPE,
        'items_id' => PluginLicenseexpiryConfig::EXTRA_EMAIL_TARGET,
    ]);

    return true;
}

function plugin_licenseexpiry_deactivate()
{
    global $DB;
    $DB->doQuery("DELETE FROM `glpi_dashboards_items` WHERE `card_id` = 'plugin_licenseexpiry_table'");
}

function plugin_licenseexpiry_activate()
{
    plugin_licenseexpiry_add_dashboard_card();
}

/**
 * Hook item_add_targets : propose "Email supplémentaire (Alertes licences)"
 * comme destinataire dans la notification des licences.
 */
function plugin_licenseexpiry_add_targets(NotificationTarget $target): void
{
    PluginLicenseexpiryConfig::addNotificationTargets($target);
}

/**
 * Hook item_action_targets : ajoute l'adresse configurée aux destinataires.
 */
function plugin_licenseexpiry_action_targets(NotificationTarget $target): void
{
    PluginLicenseexpiryConfig::addNotificationRecipients($target);
}

function plugin_licenseexpiry_dashboard_cards(?array $cards = null)
{
    if ($cards === null) {
        $cards = [];
    }

    $cards['plugin_licenseexpiry_table'] = [
        'widgettype'   => ['licenseExpiryTable'],
        'itemtype'     => '\\SoftwareLicense',
        'group'        => __('Assets'),
        'label'        => __('License Expiry', 'licenseexpiry'),
        'provider'     => 'PluginLicenseexpiryDashboard::getCardHtml',
        'cache'        => false,
    ];

    return $cards;
}

function plugin_licenseexpiry_dashboard_types(?array $types = null)
{
    if ($types === null) {
        $types = [];
    }

    $types['licenseExpiryTable'] = [
        'label'    => 'License Expiry Table',
        'function' => 'PluginLicenseexpiryDashboard::renderWidget',
        'image'    => '',
        'width'    => 6,
        'height'   => 4,
    ];

    return $types;
}
