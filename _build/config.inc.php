<?php

if (!defined('MODX_CORE_PATH')) {
    if (getenv('MODX_CORE_PATH')) {
        define('MODX_CORE_PATH', rtrim(getenv('MODX_CORE_PATH'), '/') . '/');
    } else {
        $path = dirname(__FILE__);
        while (!file_exists($path . '/core/config/config.inc.php') && (strlen($path) > 1)) {
            $path = dirname($path);
        }
        define('MODX_CORE_PATH', $path . '/core/');
    }
}

return [
    'name' => 'modxNotes',
    'name_lower' => 'modxnotes',
    'version' => '1.2.2',
    'release' => 'pl',
    // PKG_DIST=1: release build into _packages/, not installed, without _-prefixed dev resolvers
    'dist' => (bool)getenv('PKG_DIST'),
    // Install package to site right after build
    'install' => !getenv('PKG_DIST'),
    // упрощение: классы модели генерируются из схемы при каждой сборке, потому что в репозитории их нет;
    // выключить по умолчанию, когда #18 добавит сгенерированные классы в репозиторий
    'regenerate_model' => true,
    // Run "bun run build" when the repository has package.json
    'build_assets' => true,
    // Which elements should be updated on package upgrade
    'update' => [
        'chunks' => true,
        'menus' => true,
        'snippets' => true,
        'settings' => false,
    ],
    // Which elements should be static by default
    'static' => [
        'snippets' => false,
        'chunks' => false,
    ],
    // Log settings
    'log_level' => !empty($_REQUEST['download']) ? 0 : 3,
    'log_target' => php_sapi_name() == 'cli' ? 'ECHO' : 'HTML',
    // Download transport.zip after build
    'download' => !empty($_REQUEST['download']),
];
