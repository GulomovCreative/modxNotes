<?php
/**
 * Smoke test steps on a site of the local stand (MODX 2 or MODX 3 in /var/www/html),
 * run by _build/ci/smoke.sh as www-data:
 *
 *   php smoke.php clean                    undo "docker/modx.php link" (table, menu, namespace) and drop the
 *                                          package records of earlier installs; refuses if the table has notes
 *   php smoke.php check                    the installed elements and policy, every processor as a user without
 *                                          permissions (denied) and as a member of Administrator, cancelling
 *                                          by a plugin, the Manager Actions log, the snippet with sortby/sortdir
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
// The connector loads it: permission_denied_processor and the other core messages of the processors
$modx->lexicon->load('core:default');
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

// $groups: [user group name => role name]
function user($username, array $groups = [])
{
    global $modx, $prefix;
    $user = $modx->getObject($prefix . 'modUser', ['username' => $username]) ?: $modx->newObject($prefix . 'modUser');
    $user->fromArray(['username' => $username, 'active' => true, 'sudo' => false]);
    if (!$user->save()) {
        fwrite(STDERR, "Could not save the user {$username}\n");
        exit(1);
    }
    $modx->removeCollection($prefix . 'modUserGroupMember', ['member' => $user->get('id')]);
    foreach ($groups as $group => $role) {
        $g = $modx->getObject($prefix . 'modUserGroup', ['name' => $group]);
        $r = $modx->getObject($prefix . 'modUserGroupRole', ['name' => $role]);
        $member = $modx->newObject($prefix . 'modUserGroupMember');
        if ($g && $r) {
            $member->fromArray(['user_group' => $g->get('id'), 'member' => $user->get('id'), 'role' => $r->get('id')]);
        }
        if (!$g || !$r || !$member->save()) {
            fwrite(STDERR, "Could not add the user {$username} to {$group} as {$role}\n");
            exit(1);
        }
    }

    return $user;
}

function login($user)
{
    global $modx;
    $modx->user = $user;
    // addSessionContext() would regenerate a session the CLI has not; this is what isAuthenticated() reads
    $_SESSION['modx.user.contextTokens'] = ['mgr' => $user->get('id')];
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
        // Without a session checkPolicy() grants everything, sudo or not
        (function () {
            $this->_sessionState = modX::SESSION_STATE_INITIALIZED;
        })->call($modx);

        check($modx->getCount($prefix . 'modMenu', ['text' => 'modxnotes', 'namespace' => 'modxnotes', 'permissions' => 'modxnotes_view']) === 1, 'menu installed, needs modxnotes_view');
        check($modx->getCount($prefix . 'modSystemSetting', ['key' => 'modxnotes_date_format']) === 1, 'setting installed');
        check($modx->getCount($prefix . 'modEvent', ['name:LIKE' => 'mnOn%']) === 6, 'events installed');
        $permissions = ['modxnotes_view', 'modxnotes_save', 'modxnotes_remove', 'modxnotes_view_all'];
        $template = $modx->getObject($prefix . 'modAccessPolicyTemplate', ['name' => 'modxNotes']);
        check($template && $modx->getCount($prefix . 'modAccessPermission', ['template' => $template->get('id'), 'name:IN' => $permissions]) === 4, 'policy template with 4 permissions installed');
        $policy = $modx->getObject($prefix . 'modAccessPolicy', ['name' => 'modxNotesManager']);
        check($policy && $template && $policy->get('template') == $template->get('id') && $policy->get('data') == array_fill_keys($permissions, true), 'policy modxNotesManager grants the 4 permissions');
        $administrator = $modx->getObject($prefix . 'modUserGroup', ['name' => 'Administrator']);
        check($policy && $administrator && $modx->getCount($prefix . 'modAccessContext', [
            'target' => 'mgr',
            'principal_class' => $prefix . 'modUserGroup',
            'principal' => $administrator->get('id'),
            'authority' => 9999,
            'policy' => $policy->get('id'),
        ]) === 1, 'Administrator has modxNotesManager in mgr for every role');

        // Not sudo: the permissions come from the policy that the install gave to Administrator
        $user = user('smoke-manager', ['Administrator' => 'Super User']);
        $nobody = user('smoke-nobody');

        login($nobody);
        $denied = [
            'getlist' => 'modxnotes_view',
            'get' => 'modxnotes_view',
            'create' => 'modxnotes_save',
            'update' => 'modxnotes_save',
            'changecolor' => 'modxnotes_save',
            'enable' => 'modxnotes_save',
            'disable' => 'modxnotes_save',
            'sort' => 'modxnotes_save',
            'remove' => 'modxnotes_remove',
        ];
        foreach ($denied as $action => $permission) {
            $r = run($action, ['id' => 1, 'source' => 1, 'target' => 2, 'name' => 'smoke denied']);
            check(!$r['success'] && strpos($r['message'], $permission) !== false, "{$action} denied without {$permission}", $r);
        }
        check(!$modx->getCount('modxNotesItem'), 'nothing created without permissions');

        login($user);
        check($modx->user->isAuthenticated('mgr'), 'logged in as ' . $user->get('username'));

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

        $actions = [];
        foreach ($modx->getIterator($prefix . 'modManagerLog', ['user' => $user->get('id'), 'classKey' => 'modxNotesItem']) as $log) {
            $actions[$log->get('action')] = true;
        }
        $logged = ['create', 'update', 'color', 'disable', 'enable', 'sort', 'remove'];
        $missing = array_diff($logged, array_map(function ($action) {
            return substr($action, strlen('modxnotes_log_'));
        }, array_keys($actions)));
        check(!$missing, 'Manager Actions log has ' . implode(', ', $logged) . ($missing ? '; missing ' . implode(', ', $missing) : ''));

        // A plugin cancels removing, recolouring and moving "smoke keep" and records what the events get
        $plugin = $modx->newObject($prefix . 'modPlugin');
        $plugin->fromArray(['name' => 'smoke modxNotes', 'plugincode' => '
            $modx->setPlaceholder("smoke." . $modx->event->name, json_encode(["id" => $id, "changes" => $changes ?? null]));
            $cancel = $modx->event->name === "mnOnBeforeRemoveNote" || isset($changes["color"]) || isset($changes["rank"]);
            if ($cancel && strpos($modx->event->name, "mnOnBefore") === 0 && $object->get("name") === "smoke keep") {
                $modx->event->output("kept by smoke " . json_encode($changes ?? null));
            }
        ']);
        check($plugin->save(), 'plugin saved');
        $placeholder = function ($event) {
            global $modx;
            return json_decode((string)$modx->getPlaceholder('smoke.' . $event), true);
        };
        foreach (['mnOnBeforeRemoveNote', 'mnOnBeforeUpdateNote', 'mnOnUpdateNote', 'mnOnRemoveNote'] as $event) {
            $link = $modx->newObject($prefix . 'modPluginEvent');
            $link->fromArray(['pluginid' => $plugin->get('id'), 'event' => $event, 'priority' => 0, 'propertyset' => 0], '', true, true);
            $link->save();
            // The event map of the context was loaded before the plugin existed
            $modx->eventMap[$event][$plugin->get('id')] = '';
        }
        $keep = run('create', ['name' => 'smoke keep', 'color' => 'green']);
        check($keep['success'], 'create smoke keep', $keep);
        $keep = isset($keep['object']['id']) ? (int)$keep['object']['id'] : 0;
        $other = run('create', ['name' => 'smoke other']);
        $other = isset($other['object']['id']) ? (int)$other['object']['id'] : 0;
        $ranks = function () use ($keep, $other) {
            global $modx;
            return [$modx->getObject('modxNotesItem', $keep)->get('rank'), $modx->getObject('modxNotesItem', $other)->get('rank')];
        };
        $before = $ranks();
        $r = run('remove', ['id' => $keep]);
        check(!$r['success'] && strpos($r['message'], 'kept by smoke') !== false && $modx->getCount('modxNotesItem', $keep), 'mnOnBeforeRemoveNote cancels remove', $r);
        $r = run('changecolor', ['id' => $keep, 'color' => 'red']);
        check(!$r['success'] && strpos($r['message'], 'kept by smoke {"color":{"old":"green","new":"red"}}') !== false, 'mnOnBeforeUpdateNote gets changes and cancels changecolor', $r);
        check($modx->getObject('modxNotesItem', $keep)->get('color') === 'green', 'cancelled color is not saved');
        $r = run('sort', ['source' => $keep, 'target' => $other]);
        check(!$r['success'] && strpos($r['message'], 'kept by smoke {"rank":') !== false && $ranks() === $before, 'mnOnBeforeUpdateNote cancels sort, the order stays', $r);

        $r = run('update', ['id' => $keep, 'name' => 'smoke gone']);
        check($r['success'] && $placeholder('mnOnBeforeUpdateNote') === ['id' => $keep, 'changes' => null], 'update of the text passes no changes', $r);
        $r = run('changecolor', ['id' => $keep, 'color' => 'red']);
        check($r['success'] && $modx->getObject('modxNotesItem', $keep)->get('color') === 'red', 'changecolor after the rename', $r);
        check($placeholder('mnOnUpdateNote') === ['id' => $keep, 'changes' => ['color' => ['old' => 'green', 'new' => 'red']]], 'mnOnUpdateNote gets the id and changes');
        $r = run('remove', ['id' => $keep]);
        check($r['success'] && !$modx->getCount('modxNotesItem', $keep), 'remove after the rename', $r);
        check($keep && $placeholder('mnOnRemoveNote')['id'] === $keep, 'mnOnRemoveNote gets the id of the removed note');
        check(run('remove', ['id' => $other])['success'], 'remove smoke other');

        $plugin->remove();
        // modUser::remove() fails on its relation to the abstract class modAccess
        $modx->removeCollection($prefix . 'modUserGroupMember', ['member:IN' => [$user->get('id'), $nobody->get('id')]]);
        $modx->removeCollection($prefix . 'modUser', ['id:IN' => [$user->get('id'), $nobody->get('id')]]);
        break;

    case 'uninstall':
        $name = isset($argv[2]) ? $argv[2] : '';
        $package = $modx->getObject($packageClass, ['signature' => $name]);
        $policy = $modx->getObject($prefix . 'modAccessPolicy', ['name' => 'modxNotesManager']);
        check($package && $package->removePackage(false, true), "uninstall {$name}");
        check(!$modx->getCount($prefix . 'modAccessPolicyTemplate', ['name' => 'modxNotes']) && !$modx->getCount($prefix . 'modAccessPolicy', ['name' => 'modxNotesManager']), 'policy and its template removed');
        check($policy && !$modx->getCount($prefix . 'modAccessContext', ['policy' => $policy->get('id')]), 'access to the policy removed');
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
