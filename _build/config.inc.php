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
    'version' => '2.0.0',
    'release' => 'pl',
    // PKG_DIST=1: release build into _packages/, not installed, without _-prefixed dev resolvers
    'dist' => (bool)getenv('PKG_DIST'),
    // Install package to site right after build
    'install' => !getenv('PKG_DIST'),
    // The model classes are in git in xPDO 2 format, which MODX 3 loads too. Regenerate them on MODX 2 only:
    // the MODX 3 generator writes PSR-4 classes that MODX 2 cannot load
    'regenerate_model' => false,
    // Run "bun run build" when the repository has package.json. Off: the sites of the stand, where the package
    // is built, have no bun. The bundle in assets/components/modxnotes/mgr/ is committed, CI checks that it is
    // the build of src/, and the release workflow builds it before packaging
    'build_assets' => false,
    // Which elements should be updated on package upgrade
    'update' => [
        'chunks' => true,
        'menus' => true,
        'snippets' => true,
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
