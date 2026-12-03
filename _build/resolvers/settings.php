<?php
/** @var xPDOTransport $transport */
/** @var array $options */
/** @var modX $modx */
// On uninstall the file resolver has already removed the component files, compat.inc.php too
if (is_file(MODX_CORE_PATH . 'components/modxnotes/model/modxnotes/compat.inc.php')) {
    require_once MODX_CORE_PATH . 'components/modxnotes/model/modxnotes/compat.inc.php';
} elseif (!class_exists('xPDOTransport', false)) {
    class_alias(get_class($transport), 'xPDOTransport');
}
if ($transport->xpdo && $options[xPDOTransport::PACKAGE_ACTION] == xPDOTransport::ACTION_UPGRADE) {
    $modx =& $transport->xpdo;

    // Since 2.1.0 the date follows the manager language, modxnotes_date_format of 1.x and 2.0 is not used (#29)
    $prefix = class_exists('MODX\Revolution\modX') ? 'MODX\Revolution\\' : '';
    /** @var modSystemSetting $setting */
    $setting = $modx->getObject($prefix . 'modSystemSetting', ['key' => 'modxnotes_date_format']);
    if ($setting && !$setting->remove()) {
        $modx->log(modX::LOG_LEVEL_ERROR, 'Could not remove the setting modxnotes_date_format');
    }
}

return true;
