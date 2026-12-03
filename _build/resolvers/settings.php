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

    // До 1.2.2 настройка создавалась в чужой области; переносим только область, чтобы не сбросить значение
    /** @var modSystemSetting $setting */
    $setting = $modx->getObject('modSystemSetting', [
        'key' => 'modxnotes_date_format',
        'area' => 'modextra_main',
    ]);
    if ($setting) {
        $setting->set('area', 'modxnotes_main');
        if (!$setting->save()) {
            $modx->log(modX::LOG_LEVEL_ERROR, 'Could not move modxnotes_date_format to area modxnotes_main');
        }
    }
}

return true;
