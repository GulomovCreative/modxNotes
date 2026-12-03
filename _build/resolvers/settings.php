<?php
/** @var xPDOTransport $transport */
/** @var array $options */
/** @var modX $modx */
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
