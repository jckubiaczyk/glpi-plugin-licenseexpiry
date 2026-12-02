<?php

Session::checkRight('config', UPDATE);

$m365_action = isset($_POST['m365_test']) || isset($_POST['m365_dryrun']) || isset($_POST['m365_sync']);
if (isset($_POST['update']) || $m365_action) {
    PluginLicenseexpiryConfig::updateConfig($_POST);
    if ($m365_action) {
        PluginLicenseexpiryConfig::handleM365Action($_POST);
    }
    Html::back();
}

Html::header(
    __('License Alerts', 'licenseexpiry'),
    $_SERVER['PHP_SELF'],
    'config',
    'PluginLicenseexpiryConfig'
);

PluginLicenseexpiryConfig::showConfigForm();

Html::footer();
