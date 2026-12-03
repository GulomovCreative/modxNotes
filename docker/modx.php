<?php
/**
 * modxNotes on the local stand, MODX 2 or MODX 3 in /var/www/html.
 *
 *   php modx.php link                       register the symlinked sources:
 *                                           namespace, menu, table
 *   php modx.php install <x.transport.zip>  install a transport package
 */

define('MODX_API_MODE', true);
require '/var/www/html/config.core.php';
require MODX_CORE_PATH . 'config/' . MODX_CONFIG_KEY . '.inc.php';
require MODX_CORE_PATH . 'model/modx/modx.class.php';

// MODX stops on a fatal error with exit status 0; only a finished command
// counts as success.
$done = false;
register_shutdown_function(function () use (&$done) {
    if (!$done) {
        fwrite(STDERR, "Failed, see above and core/cache/logs/error.log\n");
        exit(1);
    }
});

// modMenu::save() on MODX 3 reads the session, which the CLI has not.
$_SESSION = [];
$modx = new modX();
$modx->initialize('mgr');
$modx->setLogLevel(modX::LOG_LEVEL_INFO);
$modx->setLogTarget('ECHO');

$modx3 = class_exists('MODX\Revolution\modX');

function fail($message)
{
    fwrite(STDERR, $message . "\n");
    exit(1);
}

function save($modx, $class, array $data)
{
    $key = reset($data);
    $object = $modx->getObject($class, $key) ?: $modx->newObject($class);
    $object->fromArray($data, '', true, true);
    if (!$object->save()) {
        fail("Could not save {$class} {$key}");
    }
}

switch (isset($argv[1]) ? $argv[1] : '') {
    case 'link':
        $model = MODX_CORE_PATH . 'components/modxnotes/model/';
        if (!$modx3) {
            // Keep the model in git in step with the schema. xPDO 2 classes
            // load on MODX 3 as well, so they are generated on modx2 only.
            $schema = $model . 'schema/modxnotes.mysql.schema.xml';
            if (!$modx->getManager()->getGenerator()->parseSchema($schema, $model)) {
                fail('Could not generate the model from the schema.');
            }
        }
        for ($i = 0; !is_dir($model . 'modxnotes/mysql'); $i++) {
            if ($i === 60) {
                fail('No model classes in core/components/modxnotes/model/modxnotes/: is modx2 running?');
            }
            sleep(2);
        }

        $prefix = $modx3 ? 'MODX\Revolution\\' : '';
        save($modx, $prefix . 'modNamespace', [
            'name' => 'modxnotes',
            'path' => '{core_path}components/modxnotes/',
            'assets_path' => '{assets_path}components/modxnotes/',
        ]);
        save($modx, $prefix . 'modMenu', [
            'text' => 'modxnotes',
            'parent' => 'components',
            'action' => 'home',
            'description' => 'modxnotes_menu_desc',
            'permissions' => 'modxnotes_view',
            'namespace' => 'modxnotes',
            'icon' => '',
            'menuindex' => 0,
            'params' => '',
            'handler' => '',
        ]);

        if (!$modx->addPackage('modxnotes', $model)) {
            fail('Could not load the modxnotes model.');
        }
        $table = trim((string)$modx->getTableName('modxNotesItem'), '`');
        if ($table === '') {
            fail('modxNotesItem is not in the model.');
        }
        if (!$modx->query("SHOW TABLES LIKE '{$table}'")->fetch()
            && !$modx->getManager()->createObjectContainer('modxNotesItem')
        ) {
            fail("Could not create {$table}.");
        }

        $modx->cacheManager->refresh();
        echo "modxNotes sources linked\n";
        $done = true;
        break;

    case 'install':
        $file = isset($argv[2]) ? $argv[2] : '';
        if (!is_file($file)) {
            fail('Usage: php modx.php install <package.transport.zip>');
        }
        $source = basename($file);
        if (!copy($file, MODX_CORE_PATH . 'packages/' . $source)) {
            fail("Could not copy {$source} into core/packages/.");
        }

        // modxnotes-1.2.1-pl: name, version, release.
        $signature = preg_replace('/\.transport\.zip$/', '', $source);
        list($name, $version, $release) = array_pad(explode('-', $signature, 3), 3, '');
        $parts = array_pad(explode('.', $version), 3, 0);
        preg_match('/^([a-z]+)(\d*)$/i', $release, $match);

        $class = $modx3 ? 'MODX\Revolution\Transport\modTransportPackage' : 'transport.modTransportPackage';
        $package = $modx->getObject($class, ['signature' => $signature]) ?: $modx->newObject($class);
        $package->fromArray([
            'signature' => $signature,
            'created' => date('Y-m-d H:i:s'),
            'state' => 1,
            'workspace' => 1,
            'provider' => 0,
            'source' => $source,
            'package_name' => $name,
            'version_major' => (int)$parts[0],
            'version_minor' => (int)$parts[1],
            'version_patch' => (int)$parts[2],
            'release' => isset($match[1]) ? $match[1] : $release,
            'release_index' => !empty($match[2]) ? (int)$match[2] : 0,
        ], '', true);
        // install() is true when any vehicle was processed, even a failed one.
        if (!$package->save() || !$package->install() || !is_dir(MODX_CORE_PATH . 'components/modxnotes')) {
            fail("Could not install {$signature}.");
        }

        $modx->cacheManager->refresh();
        echo "Installed {$signature}\n";
        $done = true;
        break;

    default:
        fail('Usage: php modx.php link | install <package.transport.zip>');
}
