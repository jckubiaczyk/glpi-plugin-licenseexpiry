<?php

use Glpi\Plugin\Hooks;

define('PLUGIN_LICENSEEXPIRY_VERSION', '1.2.0');
define('PLUGIN_LICENSEEXPIRY_MIN_GLPI', '12.0.0');
define('PLUGIN_LICENSEEXPIRY_MAX_GLPI', '12.0.99');

function plugin_init_licenseexpiry()
{
    global $PLUGIN_HOOKS;

    // Dashboard cards and widget types
    $PLUGIN_HOOKS[Hooks::DASHBOARD_CARDS]['licenseexpiry'] = 'plugin_licenseexpiry_dashboard_cards';
    $PLUGIN_HOOKS[Hooks::DASHBOARD_TYPES]['licenseexpiry'] = 'plugin_licenseexpiry_dashboard_types';

    // Destinataire "Email supplémentaire" dans la notification des licences
    $PLUGIN_HOOKS[Hooks::ITEM_ADD_TARGETS]['licenseexpiry'] = [
        'NotificationTargetSoftwareLicense' => 'plugin_licenseexpiry_add_targets',
    ];
    $PLUGIN_HOOKS[Hooks::ITEM_ACTION_TARGETS]['licenseexpiry'] = [
        'NotificationTargetSoftwareLicense' => 'plugin_licenseexpiry_action_targets',
    ];

    // Configuration page
    if (Session::haveRight('config', UPDATE)) {
        $PLUGIN_HOOKS['config_page']['licenseexpiry'] = 'front/config.form.php';
    }

    // Menu
    $PLUGIN_HOOKS['menu_toadd']['licenseexpiry'] = ['config' => 'PluginLicenseexpiryConfig'];

}

function plugin_version_licenseexpiry()
{
    return [
        'name'           => __('License Alerts', 'licenseexpiry'),
        'version'        => PLUGIN_LICENSEEXPIRY_VERSION,
        'author'         => 'Nidaplast',
        'license'        => 'GPLv2+',
        'homepage'       => 'https://github.com/jckubiaczyk/glpi-plugin-licenseexpiry',
        'requirements'   => [
            'glpi' => [
                'min' => PLUGIN_LICENSEEXPIRY_MIN_GLPI,
                'max' => PLUGIN_LICENSEEXPIRY_MAX_GLPI,
            ],
        ],
    ];
}
