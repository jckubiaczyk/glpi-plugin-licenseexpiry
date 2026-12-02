<?php

class PluginLicenseexpiryConfig extends CommonDBTM
{
    public static string $rightname = 'config';

    /**
     * Identifiant du destinataire "Email supplémentaire" dans les cibles de
     * notification (type Notification::USER_TYPE). Valeur choisie hors de la
     * plage utilisée par GLPI pour ses destinataires prédéfinis.
     */
    public const EXTRA_EMAIL_TARGET = 91001;

    /**
     * Champs jamais renvoyés par l'API de GLPI (identifiants Microsoft, secret
     * chiffré, rapport contenant des noms de comptes).
     */
    public static array $undisclosedFields = [
        'm365_tenant_id',
        'm365_client_id',
        'm365_client_secret',
        'm365_last_result',
    ];

    public static function getTypeName($nb = 0)
    {
        return __('License Alerts', 'licenseexpiry');
    }

    public static function getIcon()
    {
        return 'ti ti-license';
    }

    public static function canCreate(): bool
    {
        return Session::haveRight('config', UPDATE);
    }

    public static function canView(): bool
    {
        // La configuration contient les identifiants Microsoft : réservée aux droits d'écriture
        return Session::haveRight('config', UPDATE);
    }

    public static function getDefaults()
    {
        return [
            'alert_days_orange'     => 30,
            'notify_enabled'        => 1,
            'notify_frequency_days' => 1,
            'notify_email'          => '',
            'color_expired'         => '#ffcdd2',
            'color_expired_text'    => '#b71c1c',
            'color_warning'         => '#ffe0b2',
            'color_warning_text'    => '#e65100',
            'color_valid'           => '#c8e6c9',
            'color_valid_text'      => '#1b5e20',
            'm365_enabled'          => 0,
            'm365_tenant_id'        => '',
            'm365_client_id'        => '',
            'm365_client_secret'    => '',
            'm365_secret_expire'    => null,
            'm365_sync_users'       => 1,
            'm365_ignore_trials'    => 1,
            'm365_excluded_skus'    => '',
            'm365_entities_id'      => 0,
            'm365_last_sync'        => null,
            'm365_last_result'      => null,
        ];
    }

    public static function getConfig()
    {
        global $DB;

        $config = new self();
        if (!$DB->tableExists('glpi_plugin_licenseexpiry_configs')) {
            return self::getDefaults();
        }

        $iterator = $DB->request([
            'FROM'  => 'glpi_plugin_licenseexpiry_configs',
            'WHERE' => ['id' => 1],
        ]);

        if (count($iterator)) {
            return array_merge(self::getDefaults(), $iterator->current());
        }

        return self::getDefaults();
    }

    public static function showConfigForm()
    {
        global $CFG_GLPI;

        $config = self::getConfig();

        echo "<div class='center'>";
        echo "<form method='post' action='" . htmlspecialchars($CFG_GLPI['root_doc'] . '/plugins/licenseexpiry/front/config.form.php') . "'>";

        echo "<table class='tab_cadre_fixe'>";
        echo "<tr class='headerRow'><th colspan='2'><i class='" . self::getIcon() . "'></i> " . __('Configuration - License Alerts', 'licenseexpiry') . "</th></tr>";

        // Dashboard settings
        echo "<tr class='tab_bg_1'><th colspan='2'>" . __('Dashboard', 'licenseexpiry') . "</th></tr>";

        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Orange alert threshold (days before expiry)', 'licenseexpiry') . "</td>";
        echo "<td><input type='number' name='alert_days_orange' value='" . (int)$config['alert_days_orange'] . "' min='1' max='365' class='form-control' style='width:100px;display:inline;'> " . __('days', 'licenseexpiry') . "</td>";
        echo "</tr>";

        // Color settings
        echo "<tr class='tab_bg_1'><th colspan='2'>" . __('Dashboard Colors', 'licenseexpiry') . "</th></tr>";

        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Expired license', 'licenseexpiry') . "</td>";
        echo "<td>";
        echo "<input type='color' name='color_expired' value='" . htmlspecialchars($config['color_expired']) . "' style='width:50px;height:30px;border:1px solid #ccc;border-radius:4px;cursor:pointer;vertical-align:middle;'> " . __('Background', 'licenseexpiry') . " &nbsp;&nbsp;";
        echo "<input type='color' name='color_expired_text' value='" . htmlspecialchars($config['color_expired_text']) . "' style='width:50px;height:30px;border:1px solid #ccc;border-radius:4px;cursor:pointer;vertical-align:middle;'> " . __('Text', 'licenseexpiry');
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Soon-to-expire license (orange)', 'licenseexpiry') . "</td>";
        echo "<td>";
        echo "<input type='color' name='color_warning' value='" . htmlspecialchars($config['color_warning']) . "' style='width:50px;height:30px;border:1px solid #ccc;border-radius:4px;cursor:pointer;vertical-align:middle;'> " . __('Background', 'licenseexpiry') . " &nbsp;&nbsp;";
        echo "<input type='color' name='color_warning_text' value='" . htmlspecialchars($config['color_warning_text']) . "' style='width:50px;height:30px;border:1px solid #ccc;border-radius:4px;cursor:pointer;vertical-align:middle;'> " . __('Text', 'licenseexpiry');
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Valid license', 'licenseexpiry') . "</td>";
        echo "<td>";
        echo "<input type='color' name='color_valid' value='" . htmlspecialchars($config['color_valid']) . "' style='width:50px;height:30px;border:1px solid #ccc;border-radius:4px;cursor:pointer;vertical-align:middle;'> " . __('Background', 'licenseexpiry') . " &nbsp;&nbsp;";
        echo "<input type='color' name='color_valid_text' value='" . htmlspecialchars($config['color_valid_text']) . "' style='width:50px;height:30px;border:1px solid #ccc;border-radius:4px;cursor:pointer;vertical-align:middle;'> " . __('Text', 'licenseexpiry');
        echo "</td></tr>";

        // Notification settings
        echo "<tr class='tab_bg_1'><th colspan='2'>" . __('Email Notifications', 'licenseexpiry') . "</th></tr>";

        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Enable expiry notifications', 'licenseexpiry') . "</td>";
        echo "<td>";
        Dropdown::showYesNo('notify_enabled', $config['notify_enabled']);
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Reminder frequency', 'licenseexpiry') . "</td>";
        echo "<td><input type='number' name='notify_frequency_days' value='" . (int)$config['notify_frequency_days'] . "' min='1' max='30' class='form-control' style='width:100px;display:inline;'> " . __('day(s)', 'licenseexpiry') . "</td>";
        echo "</tr>";

        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Additional email (besides GLPI admin)', 'licenseexpiry') . "</td>";
        echo "<td><input type='email' name='notify_email' value='" . htmlspecialchars($config['notify_email'] ?? '') . "' class='form-control' style='width:300px;display:inline;' placeholder='optionnel@example.com'></td>";
        echo "</tr>";

        self::showM365Section($config);

        // Info section
        echo "<tr class='tab_bg_1'><th colspan='2'>" . __('Information', 'licenseexpiry') . "</th></tr>";

        global $DB;
        $today = date('Y-m-d');
        $orange_date = date('Y-m-d', strtotime('+' . (int)$config['alert_days_orange'] . ' days'));

        $expired = $DB->request([
            'COUNT' => 'cnt',
            'FROM'  => 'glpi_softwarelicenses',
            'WHERE' => [
                'is_deleted' => 0,
                'NOT' => ['expire' => null],
                ['NOT' => ['expire' => '0000-00-00']],
                ['expire' => ['<', $today]],
            ],
        ])->current()['cnt'];

        $expiring = $DB->request([
            'COUNT' => 'cnt',
            'FROM'  => 'glpi_softwarelicenses',
            'WHERE' => [
                'is_deleted' => 0,
                'NOT' => ['expire' => null],
                ['NOT' => ['expire' => '0000-00-00']],
                ['expire' => ['>=', $today]],
                ['expire' => ['<=', $orange_date]],
            ],
        ])->current()['cnt'];

        $valid = $DB->request([
            'COUNT' => 'cnt',
            'FROM'  => 'glpi_softwarelicenses',
            'WHERE' => [
                'is_deleted' => 0,
                'NOT' => ['expire' => null],
                ['NOT' => ['expire' => '0000-00-00']],
                ['expire' => ['>', $orange_date]],
            ],
        ])->current()['cnt'];

        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Expired licenses', 'licenseexpiry') . "</td>";
        echo "<td><span style='background:#c62828;color:#fff;padding:3px 12px;border-radius:10px;'>$expired</span></td>";
        echo "</tr>";

        echo "<tr class='tab_bg_1'>";
        echo "<td>" . sprintf(__('Licenses expiring within %d days', 'licenseexpiry'), (int)$config['alert_days_orange']) . "</td>";
        echo "<td><span style='background:#ef6c00;color:#fff;padding:3px 12px;border-radius:10px;'>$expiring</span></td>";
        echo "</tr>";

        echo "<tr class='tab_bg_1'>";
        echo "<td>" . __('Valid licenses', 'licenseexpiry') . "</td>";
        echo "<td><span style='background:#2e7d32;color:#fff;padding:3px 12px;border-radius:10px;'>$valid</span></td>";
        echo "</tr>";

        echo "<tr class='tab_bg_1'>";
        echo "<td colspan='2' class='center'>";
        echo "<button type='submit' name='update' class='btn btn-primary'>" . __('Save', 'licenseexpiry') . "</button>";
        echo "</td></tr>";

        echo "</table>";
        Html::closeForm();
        echo "</div>";
    }

    public static function updateConfig($input)
    {
        global $DB;

        $DB->update('glpi_plugin_licenseexpiry_configs', [
            'alert_days_orange'     => (int)($input['alert_days_orange'] ?? 30),
            'notify_enabled'        => (int)($input['notify_enabled'] ?? 1),
            'notify_frequency_days' => (int)($input['notify_frequency_days'] ?? 1),
            'notify_email'          => self::sanitizeEmail($input['notify_email'] ?? ''),
            'color_expired'         => self::sanitizeColor($input['color_expired'] ?? '#ffcdd2'),
            'color_expired_text'    => self::sanitizeColor($input['color_expired_text'] ?? '#b71c1c'),
            'color_warning'         => self::sanitizeColor($input['color_warning'] ?? '#ffe0b2'),
            'color_warning_text'    => self::sanitizeColor($input['color_warning_text'] ?? '#e65100'),
            'color_valid'           => self::sanitizeColor($input['color_valid'] ?? '#c8e6c9'),
            'color_valid_text'      => self::sanitizeColor($input['color_valid_text'] ?? '#1b5e20'),
            'date_mod'              => date('Y-m-d H:i:s'),
        ], ['id' => 1]);

        $entity = new Entity();
        $entity->update([
            'id'                               => 0,
            'use_licenses_alert'               => (int)($input['notify_enabled'] ?? 1),
            'send_licenses_alert_before_delay'  => (int)($input['alert_days_orange'] ?? 30) * DAY_TIMESTAMP,
        ]);

        $crontask = new CronTask();
        if ($crontask->getFromDBbyName('SoftwareLicense', 'software')) {
            $crontask->update([
                'id'        => $crontask->fields['id'],
                'state'     => (int)($input['notify_enabled'] ?? 1),
                'frequency' => (int)($input['notify_frequency_days'] ?? 1) * DAY_TIMESTAMP,
            ]);
        }

        self::updateM365Config($input);

        Session::addMessageAfterRedirect(__('Configuration saved', 'licenseexpiry'), true, INFO);
    }

    /**
     * Section "Synchronisation Microsoft 365" du formulaire.
     */
    private static function showM365Section(array $config): void
    {
        $input_style = "class='form-control' style='width:360px;display:inline;'";
        echo "<tr class='tab_bg_1'><th colspan='2'>" . __('Microsoft 365 synchronization', 'licenseexpiry') . "</th></tr>";

        echo "<tr class='tab_bg_1'><td colspan='2' class='small'>";
        echo __('Daily read-only update of Microsoft 365 licenses (quantities, renewal date, assigned users) through Microsoft Graph.', 'licenseexpiry') . '<br>';
        echo __('Requires an Entra ID app registration with these application permissions (admin consent): LicenseAssignment.Read.All, Organization.Read.All, User.Read.All.', 'licenseexpiry');
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Enable synchronization', 'licenseexpiry') . "</td><td>";
        Dropdown::showYesNo('m365_enabled', $config['m365_enabled']);
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Tenant ID (directory)', 'licenseexpiry') . "</td>";
        echo "<td><input type='text' name='m365_tenant_id' value='" . htmlspecialchars((string) $config['m365_tenant_id']) . "' $input_style placeholder='00000000-0000-0000-0000-000000000000'></td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Client ID (application)', 'licenseexpiry') . "</td>";
        echo "<td><input type='text' name='m365_client_id' value='" . htmlspecialchars((string) $config['m365_client_id']) . "' $input_style placeholder='00000000-0000-0000-0000-000000000000'></td></tr>";

        $has_secret = !empty($config['m365_client_secret']);
        echo "<tr class='tab_bg_1'><td>" . __('Client secret (value)', 'licenseexpiry') . "</td>";
        echo "<td><input type='password' name='m365_client_secret' value='' autocomplete='new-password' $input_style placeholder='"
            . htmlspecialchars($has_secret ? __('Saved — leave empty to keep', 'licenseexpiry') : '') . "'></td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Client secret expiry date', 'licenseexpiry') . "<br><span class='small text-muted'>"
            . __('Shown in Entra ID next to the secret; used to warn you before it expires', 'licenseexpiry') . "</span></td>";
        echo "<td><input type='date' name='m365_secret_expire' value='" . htmlspecialchars((string) ($config['m365_secret_expire'] ?? '')) . "' class='form-control' style='width:180px;display:inline;'>";
        $expiry = PluginLicenseexpiryM365::getSecretExpiry($config);
        if ($expiry !== null) {
            $badge = ['expired' => '#c62828', 'warning' => '#ef6c00', 'valid' => '#2e7d32'][$expiry['level']];
            echo " <span style='background:$badge;color:#fff;padding:3px 12px;border-radius:10px;'>" . htmlspecialchars($expiry['label']) . "</span>";
        }
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Synchronize assigned users', 'licenseexpiry') . "<br><span class='small text-muted'>"
            . __('Users of synchronized licenses are aligned with Microsoft 365 (manual assignments are replaced)', 'licenseexpiry') . "</span></td><td>";
        Dropdown::showYesNo('m365_sync_users', $config['m365_sync_users']);
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Ignore trial subscriptions', 'licenseexpiry') . "</td><td>";
        Dropdown::showYesNo('m365_ignore_trials', $config['m365_ignore_trials']);
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Excluded products (SKU, comma separated)', 'licenseexpiry') . "</td>";
        echo "<td><input type='text' name='m365_excluded_skus' value='" . htmlspecialchars((string) $config['m365_excluded_skus']) . "' $input_style placeholder='POWER_BI_PRO, VISIOCLIENT'></td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Entity of created licenses', 'licenseexpiry') . "</td><td>";
        Entity::dropdown(['name' => 'm365_entities_id', 'value' => (int) $config['m365_entities_id']]);
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td>" . __('Last synchronization', 'licenseexpiry') . "</td><td>";
        if (!empty($config['m365_last_sync'])) {
            echo htmlspecialchars(Html::convDateTime($config['m365_last_sync']));
            $report = json_decode((string) $config['m365_last_result'], true);
            if (is_array($report)) {
                echo "<ul class='small mb-0'>";
                foreach (PluginLicenseexpiryM365::formatReport($report) as $line) {
                    echo '<li>' . htmlspecialchars($line) . '</li>';
                }
                echo '</ul>';
            }
        } else {
            echo __('Never', 'licenseexpiry');
        }
        echo "</td></tr>";

        echo "<tr class='tab_bg_1'><td colspan='2' class='center'>";
        echo "<button type='submit' name='m365_test' class='btn btn-outline-secondary'><i class='ti ti-plug-connected'></i> " . __('Save and test connection', 'licenseexpiry') . "</button> ";
        echo "<button type='submit' name='m365_dryrun' class='btn btn-outline-secondary'><i class='ti ti-eye'></i> " . __('Save and simulate', 'licenseexpiry') . "</button> ";
        echo "<button type='submit' name='m365_sync' class='btn btn-outline-primary'><i class='ti ti-refresh'></i> " . __('Save and synchronize now', 'licenseexpiry') . "</button>";
        echo "</td></tr>";
    }

    private static function updateM365Config(array $input): void
    {
        global $DB;

        $clean_id = fn($v) => preg_replace('/[^A-Za-z0-9.\-]/', '', trim((string) $v));
        $excluded = implode(', ', array_filter(array_map(
            fn($v) => preg_replace('/[^A-Za-z0-9_\/\-]/', '', trim($v)),
            explode(',', (string) ($input['m365_excluded_skus'] ?? ''))
        )));

        $fields = [
            'm365_enabled'       => (int) !empty($input['m365_enabled']),
            'm365_tenant_id'     => $clean_id($input['m365_tenant_id'] ?? ''),
            'm365_client_id'     => $clean_id($input['m365_client_id'] ?? ''),
            'm365_sync_users'    => (int) !empty($input['m365_sync_users']),
            'm365_ignore_trials' => (int) !empty($input['m365_ignore_trials']),
            'm365_excluded_skus' => $excluded,
            'm365_entities_id'   => max(0, (int) ($input['m365_entities_id'] ?? 0)),
            'm365_secret_expire' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($input['m365_secret_expire'] ?? ''))
                ? $input['m365_secret_expire']
                : null,
        ];
        // Le secret n'est jamais renvoyé au navigateur : champ vide = conserver l'actuel
        $secret = trim((string) ($input['m365_client_secret'] ?? ''));
        if ($secret !== '') {
            $fields['m365_client_secret'] = (new GLPIKey())->encrypt($secret);
        }
        $DB->update('glpi_plugin_licenseexpiry_configs', $fields, ['id' => 1]);

        // La tâche automatique suit l'activation de la synchronisation
        $crontask = new CronTask();
        if ($crontask->getFromDBbyName('PluginLicenseexpiryM365', 'm365sync')) {
            $crontask->update([
                'id'    => $crontask->fields['id'],
                'state' => $fields['m365_enabled'] ? CronTask::STATE_WAITING : CronTask::STATE_DISABLE,
            ]);
        }
    }

    /**
     * Actions des boutons Microsoft 365 (après enregistrement de la configuration).
     */
    public static function handleM365Action(array $input): void
    {
        $sync = new PluginLicenseexpiryM365(self::getConfig());
        if (!$sync->isConfigured()) {
            Session::addMessageAfterRedirect(
                htmlspecialchars(__('Enable the synchronization and fill in tenant ID, client ID and secret first', 'licenseexpiry')),
                false,
                WARNING
            );
            return;
        }

        if (isset($input['m365_test'])) {
            $result = $sync->testConnection();
            Session::addMessageAfterRedirect(htmlspecialchars($result['message']), false, $result['ok'] ? INFO : ERROR);
            return;
        }

        $dry_run = isset($input['m365_dryrun']);
        $report = $sync->run($dry_run);
        $lines = PluginLicenseexpiryM365::formatReport($report);
        if ($dry_run) {
            array_unshift($lines, __('Simulation — nothing was changed:', 'licenseexpiry'));
        }
        $ok = !count($report['errors']);
        Session::addMessageAfterRedirect(
            implode('<br>', array_map('htmlspecialchars', $lines)),
            false,
            $ok ? (count($report['warnings']) ? WARNING : INFO) : ERROR
        );
    }

    /**
     * Hook item_add_targets : déclare le destinataire du plugin.
     */
    public static function addNotificationTargets(NotificationTarget $target): void
    {
        if (!($target instanceof NotificationTargetSoftwareLicense)) {
            return;
        }
        $target->addTarget(
            self::EXTRA_EMAIL_TARGET,
            __('Additional email (License Alerts)', 'licenseexpiry'),
            Notification::USER_TYPE
        );
    }

    /**
     * Hook item_action_targets : ajoute l'adresse configurée aux destinataires.
     */
    public static function addNotificationRecipients(NotificationTarget $target): void
    {
        global $CFG_GLPI;

        if (
            !($target instanceof NotificationTargetSoftwareLicense)
            || (int) ($target->data['type'] ?? 0) !== Notification::USER_TYPE
            || (int) ($target->data['items_id'] ?? 0) !== self::EXTRA_EMAIL_TARGET
        ) {
            return;
        }

        $config = self::getConfig();
        $email  = self::sanitizeEmail($config['notify_email'] ?? '');
        if ($email === '' || !$config['notify_enabled']) {
            return;
        }

        $target->addToRecipientsList([
            'email'    => $email,
            'language' => $CFG_GLPI['language'],
        ]);
    }

    private static function sanitizeEmail($email)
    {
        $email = trim((string)$email);
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return '';
        }
        return $email;
    }

    private static function sanitizeColor($color)
    {
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            return $color;
        }
        return '#cccccc';
    }
}
