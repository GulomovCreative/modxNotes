<?php
/**
 * Smoke test steps on a site of the local stand (MODX 2 or MODX 3 in /var/www/html),
 * run by _build/ci/smoke.sh as www-data:
 *
 *   php smoke.php clean                    undo "docker/modx.php link" (table, menu, namespace) and drop the
 *                                          package records of earlier installs; refuses if the table has notes
 *   php smoke.php check                    the installed elements, every processor as the manager admin,
 *                                          the snippet with sortby/sortdir
 *   php smoke.php uninstall <signature>    uninstall and remove the transport package, check that it is gone
 *
 * Errors and warnings (PHP notices among them) go to core/cache/logs/error.log, which smoke.sh checks afterwards.
 */

define('MODX_API_MODE', true);
require '/var/www/html/config.core.php';
require MODX_CORE_PATH . 'config/' . MODX_CONFIG_KEY . '.inc.php';
require MODX_CORE_PATH . 'model/modx/modx.class.php';

// MODX stops on a fatal error with exit status 0; only a finished command counts as success.
$done = false;
register_shutdown_function(function () use (&$done) {
    if (!$done) {
        fwrite(STDERR, "Failed, see above and core/cache/logs/error.log\n");
        exit(1);
    }
});

$_SESSION = [];
$modx = new modX();
$modx->initialize('mgr');
// MODX logs PHP notices at WARN, below the default ERROR level
$modx->setLogLevel(modX::LOG_LEVEL_WARN);
$prefix = class_exists('MODX\Revolution\modX') ? 'MODX\Revolution\\' : '';
$packageClass = $prefix ? $prefix . 'Transport\modTransportPackage' : 'transport.modTransportPackage';
$failed = 0;

// $result: a processor response, whose message and field errors are shown on failure
function check($ok, $message, array $result = [])
{
    global $failed;
    if ($ok) {
        echo "ok   {$message}\n";
    } else {
        $failed++;
        $detail = isset($result['message']) ? trim($result['message'] . ' ' . json_encode($result['errors'])) : '';
        echo "FAIL {$message}" . ($detail !== '' ? ": {$detail}" : '') . "\n";
    }

    return $ok;
}

/** @return array{success: bool, message: string, errors: array, object: array, results: array} */
function run($action, array $properties = [])
{
    global $modx;
    // Field errors stay in $modx->error between processors; the connector starts each request with a clean one
    if ($modx->error) {
        $modx->error->reset();
    }
    $response = $modx->runProcessor('mgr/item/' . $action, $properties, [
        'processors_path' => MODX_CORE_PATH . 'components/modxnotes/processors/',
    ]);
    if (!$response) {
        return ['success' => false, 'message' => "processor {$action} not found", 'errors' => [], 'object' => [], 'results' => []];
    }
    $result = $response->getResponse();
    // getlist answers with a JSON string, the others with an array
    if (is_string($result)) {
        $result = json_decode($result, true);
    }

    return array_merge(['success' => !$response->isError(), 'message' => $response->getMessage(), 'errors' => [], 'object' => [], 'results' => []], (array)$result);
}

switch (isset($argv[1]) ? $argv[1] : '') {
    case 'clean':
        $modx->addPackage('modxnotes', MODX_CORE_PATH . 'components/modxnotes/model/');
        $table = $modx->getTableName('modxNotesItem');
        if ($table && $modx->query('SHOW TABLES LIKE ' . $modx->quote(trim($table, '`')))->fetch()) {
            $notes = (int)$modx->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
            if ($notes > 0) {
                fwrite(STDERR, "{$table} has {$notes} notes; the smoke test installs on a clean site: run it on a fresh stand (docker compose down -v)\n");
                exit(1);
            }
            check($modx->exec("DROP TABLE {$table}") !== false, "drop {$table}");
        }
        check($modx->removeCollection($prefix . 'modMenu', ['namespace' => 'modxnotes']) !== false, 'remove the menu');
        check($modx->removeCollection($prefix . 'modNamespace', ['name' => 'modxnotes']) !== false, 'remove the namespace');
        check($modx->removeCollection($packageClass, ['package_name' => 'modxnotes']) !== false, 'remove package records');
        $modx->cacheManager->refresh();
        break;

    case 'check':
        $modx->addPackage('modxnotes', MODX_CORE_PATH . 'components/modxnotes/model/');
        $user = $modx->getObject($prefix . 'modUser', ['username' => getenv('MODX_ADMIN_USER') ?: 'admin']);
        if (!$user) {
            fwrite(STDERR, "No manager admin\n");
            exit(1);
        }
        $modx->user = $user;
        // addSessionContext() would regenerate a session the CLI has not; this is what isAuthenticated() reads
        $_SESSION['modx.user.contextTokens'] = ['mgr' => $user->get('id')];
        check($modx->user->isAuthenticated('mgr'), 'logged in as ' . $user->get('username'));

        check($modx->getCount($prefix . 'modMenu', ['text' => 'modxnotes', 'namespace' => 'modxnotes']) === 1, 'menu installed');
        check($modx->getCount($prefix . 'modSystemSetting', ['key' => 'modxnotes_date_format']) === 1, 'setting installed');
        check($modx->getCount($prefix . 'modEvent', ['name:LIKE' => 'mnOn%']) === 6, 'events installed');

        // упрощение: процессоры зовутся только от администратора, потому что права в них закомментированы;
        // с #1 добавить пользователя без прав и ждать access_denied от каждого процессора
        echo "skip processors as a user without permissions (#1)\n";

        $a = run('create', ['name' => 'smoke A', 'description' => 'a & b # c + d', 'color' => 'yellow']);
        check($a['success'] && !empty($a['object']['id']), 'create A', $a);
        $b = run('create', ['name' => 'smoke B', 'color' => 'green']);
        check($b['success'] && !empty($b['object']['id']), 'create B', $b);
        $a = isset($a['object']['id']) ? (int)$a['object']['id'] : 0;
        $b = isset($b['object']['id']) ? (int)$b['object']['id'] : 0;
        $r = run('create', ['name' => '']);
        check(!$r['success'] && in_array('name', array_column($r['errors'], 'id'), true), 'create without a name fails on name');

        $get = run('get', ['id' => $a]);
        check($get['success'] && $get['object']['description'] === 'a & b # c + d', 'get keeps & # +', $get);
        $update = run('update', ['id' => $a, 'name' => 'smoke A2', 'description' => 'updated']);
        check($update['success'], 'update', $update);
        $r = run('changecolor', ['id' => $a, 'color' => 'red']);
        check($r['success'], 'changecolor', $r);
        $r = run('disable', ['id' => $b]);
        check($r['success'], 'disable', $r);
        $r = run('enable', ['id' => $b]);
        check($r['success'], 'enable', $r);
        $r = run('sort', ['source' => $b, 'target' => $a]);
        check($r['success'], 'sort B before A', $r);

        $list = run('getlist', ['limit' => 0, 'sort' => 'rank', 'dir' => 'ASC']);
        $rows = array_values(array_filter($list['results'], function ($row) use ($a, $b) {
            return in_array((int)$row['id'], [$a, $b], true);
        }));
        check($list['success'] && count($rows) === 2, 'getlist has both notes', $list);
        check(count($rows) === 2 && (int)$rows[0]['id'] === $b, 'getlist puts B before A');
        check(count($rows) === 2 && $rows[1]['name'] === 'smoke A2' && $rows[1]['color'] === 'red' && $rows[1]['user'] === $user->get('username'), 'getlist has name, color and author of A');

        $position = function ($sortby, $sortdir) {
            global $modx;
            $output = (string)$modx->runSnippet('modxNotes', ['sortby' => $sortby, 'sortdir' => $sortdir, 'limit' => 0]);
            $a = strpos($output, 'smoke A2');
            $b = strpos($output, 'smoke B');

            return $a === false || $b === false ? 'missing' : ($a < $b ? 'A first' : 'B first');
        };
        check($position('rank', 'ASC') === 'B first', 'snippet sortby=rank sortdir=ASC');
        check($position('rank', 'DESC') === 'A first', 'snippet sortby=rank sortdir=DESC');
        check($position('name', 'ASC') === 'A first', 'snippet sortby=name sortdir=ASC');
        check($position('name', 'desc') === 'B first', 'snippet sortby=name sortdir=desc');
        check($position('no_such_field', 'ASC') === 'B first', 'snippet falls back to rank for an unknown sortby');

        check(run('remove', ['id' => $a])['success'] && run('remove', ['id' => $b])['success'], 'remove');
        check(!$modx->getCount('modxNotesItem', ['id:IN' => [$a, $b]]), 'removed notes are gone');
        break;

    case 'uninstall':
        $name = isset($argv[2]) ? $argv[2] : '';
        $package = $modx->getObject($packageClass, ['signature' => $name]);
        check($package && $package->removePackage(false, true), "uninstall {$name}");
        check(!$modx->getCount($prefix . 'modSnippet', ['name' => 'modxNotes']), 'snippet removed');
        check(!$modx->getCount($prefix . 'modNamespace', ['name' => 'modxnotes']), 'namespace removed');
        check(!$modx->getCount($prefix . 'modMenu', ['namespace' => 'modxnotes']), 'menu removed');
        check(!is_dir(MODX_CORE_PATH . 'components/modxnotes') && !is_dir(MODX_ASSETS_PATH . 'components/modxnotes'), 'files removed');
        break;

    default:
        fwrite(STDERR, "Usage: php smoke.php clean | check | uninstall <signature>\n");
        exit(1);
}

$done = true;
exit($failed ? 1 : 0);
