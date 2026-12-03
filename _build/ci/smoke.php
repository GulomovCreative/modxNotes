<?php
/**
 * Smoke test steps on a site of the local stand (MODX 2 or MODX 3 in /var/www/html),
 * run by _build/ci/smoke.sh as www-data:
 *
 *   php smoke.php clean                    undo "docker/modx.php link" (table, menu, namespace) and drop the
 *                                          package records of earlier installs; refuses if the table has notes
 *   php smoke.php seed                     add notes to the table of 1.2.2-pl, with rank and any color, and a
 *                                          column of someone else
 *   php smoke.php upgraded                 after the upgrade to 2.x: the notes of seed keep their order, colors and
 *                                          authors, rank is gone and position has its values, the column of someone
 *                                          else stays; removes the notes and that column
 *   php smoke.php check                    the installed elements and policy, every processor as a user without
 *                                          permissions (denied) and as a member of Administrator, cancelling
 *                                          by a plugin, the Manager Actions log, the snippet with sortby/sortdir
 *   php smoke.php uninstall <signature>... uninstall and remove the transport packages in this order, newest
 *                                          first, check that the policy is gone, and after the last version that
 *                                          the elements and files are gone too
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

// Checks the 2.0 columns and index of the notes table, made as $how; returns [column => type]
function schema($how)
{
    global $modx;
    $table = $modx->getTableName('modxNotesItem');
    $columns = [];
    foreach ($modx->query("SHOW COLUMNS IN {$table}")->fetchAll(PDO::FETCH_ASSOC) as $column) {
        $columns[$column['Field']] = $column['Type'];
    }
    check(!isset($columns['rank']) && isset($columns['position'], $columns['updated_at'], $columns['updated_by']), "{$how}: position, updated_at and updated_by, no rank");
    check(isset($columns['color']) && $columns['color'] === 'varchar(16)', "{$how}: color is varchar(16)");
    check((bool)$modx->query("SHOW INDEX FROM {$table} WHERE Key_name = 'position'")->fetch(), "{$how}: position has an index");

    return $columns;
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

// The notes that seed adds to 1.2.2-pl: [name, color, active, rank, user_id], ranks not in the order of the ids.
// User 9999 is a deleted author; NULL, blue and Red are outside the palette, upgraded expects white for them.
$seed = [
    ['upgrade a', 'yellow', 1, 3, 1],
    ['upgrade b', '', 1, 0, 1],
    ['upgrade c', 'green', 0, 5, 9999],
    ['upgrade d', 'red', 1, 1, 1],
    ['upgrade e', null, 1, 4, 1],
    ['upgrade f', 'blue', 1, 2, 9999],
    ['upgrade g', 'Red', 1, 6, 1],
];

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
            // docker/modx.php link made it with createObjectContainer(), as the resolver does on a clean install
            schema('new table');
            check($modx->exec("DROP TABLE {$table}") !== false, "drop {$table}");
        }
        check($modx->removeCollection($prefix . 'modMenu', ['namespace' => 'modxnotes']) !== false, 'remove the menu');
        check($modx->removeCollection($prefix . 'modNamespace', ['name' => 'modxnotes']) !== false, 'remove the namespace');
        check($modx->removeCollection($packageClass, ['package_name' => 'modxnotes']) !== false, 'remove package records');
        $modx->cacheManager->refresh();
        break;

    case 'seed':
        $modx->addPackage('modxnotes', MODX_CORE_PATH . 'components/modxnotes/model/');
        $table = $modx->getTableName('modxNotesItem');
        $insert = $modx->prepare("INSERT INTO {$table} (name, description, color, active, `rank`, created_at, user_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
        foreach ($seed as $i => $note) {
            list($name, $color, $active, $rank, $user) = $note;
            check($insert && $insert->execute([$name, "text of {$name}", $color, $active, $rank, '2020-01-0' . ($i + 1) . ' 10:00:00', $user]), "1.2.2-pl note {$name}");
        }
        check($modx->exec("ALTER TABLE {$table} ADD COLUMN smoke_foreign varchar(10) NULL, ADD INDEX smoke_foreign (smoke_foreign)") !== false, 'add a column and an index that are not of modxNotes');
        break;

    case 'upgraded':
        $modx->addPackage('modxnotes', MODX_CORE_PATH . 'components/modxnotes/model/');
        $table = $modx->getTableName('modxNotesItem');
        $columns = schema('upgraded table');
        check(isset($columns['smoke_foreign']) && $modx->query("SHOW INDEX FROM {$table} WHERE Key_name = 'smoke_foreign'")->fetch(), 'a column and an index that are not of modxNotes stay');
        check($modx->exec("ALTER TABLE {$table} DROP COLUMN smoke_foreign") !== false, 'drop them');

        $notes = [];
        foreach ($modx->getIterator('modxNotesItem', ['name:LIKE' => 'upgrade %']) as $note) {
            $notes[$note->get('name')] = $note->toArray();
        }
        foreach ($seed as $i => $note) {
            list($name, $color, $active, $rank, $user) = $note;
            $row = isset($notes[$name]) ? $notes[$name] : null;
            $color = in_array($color, ['', 'green', 'yellow', 'red'], true) ? $color : '';
            check($row && (int)$row['position'] === $rank, "{$name}: position is the old rank {$rank}");
            check($row && $row['color'] === $color && (bool)$row['active'] === (bool)$active, "{$name}: color '{$color}' and active {$active}");
            check($row && (int)$row['user_id'] === $user && $row['created_at'] === '2020-01-0' . ($i + 1) . ' 10:00:00' && $row['description'] === "text of {$name}", "{$name}: author {$user}, date and text kept");
        }
        $c = $modx->newQuery('modxNotesItem', ['name:LIKE' => 'upgrade %']);
        $c->sortby('position', 'ASC');
        $order = array_map(function ($note) {
            return $note->get('name');
        }, array_values($modx->getCollection('modxNotesItem', $c)));
        $expected = array_column($seed, 0, 3);
        ksort($expected);
        check($order === array_values($expected), 'notes are in the order of 1.2.2-pl: ' . implode(', ', $order));

        check($modx->removeCollection('modxNotesItem', ['name:LIKE' => 'upgrade %']) !== false && !$modx->getCount('modxNotesItem'), 'remove the notes of 1.2.2-pl');
        break;

    case 'check':
        $modx->addPackage('modxnotes', MODX_CORE_PATH . 'components/modxnotes/model/');
        // Without a session checkPolicy() grants everything, sudo or not
        (function () {
            $this->_sessionState = modX::SESSION_STATE_INITIALIZED;
        })->call($modx);

        check($modx->getCount($prefix . 'modMenu', ['text' => 'modxnotes', 'namespace' => 'modxnotes', 'permissions' => 'modxnotes_view']) === 1, 'menu installed, needs modxnotes_view');
        check($modx->getCount($prefix . 'modSystemSetting', ['key' => 'modxnotes_date_format']) === 0, 'the upgrade removed modxnotes_date_format of 1.2.2-pl');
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
        $r = run('create', ['name' => ' ', 'description' => '']);
        check(!$r['success'] && in_array('name', array_column($r['errors'], 'id'), true), 'create without a title and a text fails on name', $r);
        $r = run('create', ['name' => 'smoke B', 'color' => 'blue']);
        check(!$r['success'] && in_array('color', array_column($r['errors'], 'id'), true), 'create with a color outside the palette fails on color', $r);
        // Two notes with the same title and a note without a title (#19); position follows the last note
        $same = run('create', ['name' => 'smoke B']);
        check($same['success'], 'create a second note titled smoke B', $same);
        // The page sends white as an empty color
        $text = run('create', ['description' => 'smoke text only', 'color' => '']);
        check($text['success'] && $text['object']['name'] === '' && $text['object']['color'] === '' && (int)$text['object']['position'] === (int)$same['object']['position'] + 1, 'create a white note with a text and no title', $text);
        $r = run('update', ['id' => $text['object']['id'], 'name' => '', 'color' => '']);
        check($r['success'], 'update without a title keeps the saved text', $r);
        $r = run('update', ['id' => $text['object']['id'], 'name' => 'smoke A']);
        check($r['success'], 'update to the title of another note', $r);
        check(run('remove', ['id' => $same['object']['id']])['success'] && run('remove', ['id' => $text['object']['id']])['success'], 'remove them');
        $r = run('update', ['id' => $b, 'name' => 'smoke B', 'color' => 'blue']);
        check(!$r['success'] && in_array('color', array_column($r['errors'], 'id'), true), 'update with a color outside the palette fails on color', $r);
        $r = run('update', ['id' => $b, 'name' => '', 'description' => ' ']);
        check(!$r['success'] && in_array('name', array_column($r['errors'], 'id'), true), 'update to no title and no text fails on name', $r);

        // The dates are in the time zone of MODX: server_offset_time hours ahead of PHP
        $modx->setOption('server_offset_time', 2);
        $r = run('create', ['name' => 'smoke time']);
        $modx->setOption('server_offset_time', 0);
        $created = isset($r['object']['id']) ? $modx->getObject('modxNotesItem', $r['object']['id']) : null;
        $shift = $created ? strtotime($created->get('created_at')) - time() : 0;
        check($created && abs($shift - 7200) < 60 && $created->get('updated_at') === $created->get('created_at') && (int)$created->get('updated_by') === $user->get('id'), 'created_at and updated_at with server_offset_time, updated_by', $r);
        check($created && run('remove', ['id' => $created->get('id')])['success'], 'remove smoke time');

        $get = run('get', ['id' => $a]);
        check($get['success'] && $get['object']['description'] === 'a & b # c + d', 'get keeps & # +', $get);
        $update = run('update', ['id' => $a, 'name' => 'smoke A2', 'description' => 'updated']);
        check($update['success'], 'update', $update);
        $r = run('changecolor', ['id' => $a, 'color' => 'red']);
        check($r['success'], 'changecolor', $r);
        $r = run('changecolor', ['id' => $a, 'color' => 'blue']);
        check(!$r['success'] && $modx->getObject('modxNotesItem', $a)->get('color') === 'red', 'changecolor refuses a color outside the palette', $r);
        // Every change stamps the note and keeps its author and creation date. The stamp is cleared and the
        // author set to another user first, to see what the processor sets
        $items = $modx->getTableName('modxNotesItem');
        foreach (['changecolor' => ['color' => 'red'], 'disable' => [], 'enable' => [], 'update' => ['name' => 'smoke A2'], 'sort' => ['source' => $a, 'target' => $a]] as $action => $properties) {
            $modx->exec("UPDATE {$items} SET updated_at = NULL, updated_by = 0, user_id = 9999, created_at = '2020-01-01 10:00:00' WHERE id = {$a}");
            $r = run($action, array_merge(['id' => $a], $properties));
            $note = $modx->getObject('modxNotesItem', $a);
            check($r['success'] && $note->get('updated_at') && (int)$note->get('updated_by') === $user->get('id'), "{$action} sets updated_at and updated_by", $r);
            check((int)$note->get('user_id') === 9999 && $note->get('created_at') === '2020-01-01 10:00:00', "{$action} keeps the author and the creation date");
        }
        $modx->exec("UPDATE {$items} SET user_id = {$user->get('id')} WHERE id = {$a}");
        $r = run('changecolor', ['id' => $b, 'color' => '']);
        check($r['success'] && $modx->getObject('modxNotesItem', $b)->get('color') === '', 'changecolor to white', $r);
        $r = run('disable', ['id' => $b]);
        check($r['success'], 'disable', $r);
        $r = run('enable', ['id' => $b]);
        check($r['success'], 'enable', $r);
        $r = run('sort', ['source' => $b, 'target' => $a]);
        check($r['success'], 'sort B before A', $r);

        $list = run('getlist', ['limit' => 0, 'sort' => 'position', 'dir' => 'ASC']);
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
        check($position('position', 'ASC') === 'B first', 'snippet sortby=position sortdir=ASC');
        check($position('position', 'DESC') === 'A first', 'snippet sortby=position sortdir=DESC');
        check($position('name', 'ASC') === 'A first', 'snippet sortby=name sortdir=ASC');
        check($position('name', 'desc') === 'B first', 'snippet sortby=name sortdir=desc');
        check($position('no_such_field', 'ASC') === 'B first', 'snippet falls back to position for an unknown sortby');
        // The old name still sorts and logs a warning. It goes to an ARRAY log target, so error.log, which smoke.sh
        // requires to be empty, stays clean
        $logged = [];
        $target = $modx->getLogTarget();
        $modx->setLogTarget(['target' => 'ARRAY', 'options' => ['var' => &$logged]]);
        $byRank = $position('rank', 'DESC');
        $modx->setLogTarget($target);
        check($byRank === 'A first', 'snippet sortby=rank sorts by position');
        check(count($logged) === 1 && strpos($logged[0], '(WARN') !== false && strpos($logged[0], 'sortby=rank is deprecated') !== false, 'snippet sortby=rank logs a warning: ' . trim(implode(' ', $logged)));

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
            $cancel = $modx->event->name === "mnOnBeforeRemoveNote" || isset($changes["color"]) || isset($changes["position"]);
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
        $positions = function () use ($keep, $other) {
            global $modx;
            return [$modx->getObject('modxNotesItem', $keep)->get('position'), $modx->getObject('modxNotesItem', $other)->get('position')];
        };
        $before = $positions();
        $r = run('remove', ['id' => $keep]);
        check(!$r['success'] && strpos($r['message'], 'kept by smoke') !== false && $modx->getCount('modxNotesItem', $keep), 'mnOnBeforeRemoveNote cancels remove', $r);
        $r = run('changecolor', ['id' => $keep, 'color' => 'red']);
        check(!$r['success'] && strpos($r['message'], 'kept by smoke {"color":{"old":"green","new":"red"}}') !== false, 'mnOnBeforeUpdateNote gets changes and cancels changecolor', $r);
        check($modx->getObject('modxNotesItem', $keep)->get('color') === 'green', 'cancelled color is not saved');
        $r = run('sort', ['source' => $keep, 'target' => $other]);
        check(!$r['success'] && strpos($r['message'], 'kept by smoke {"position":') !== false && $positions() === $before, 'mnOnBeforeUpdateNote cancels sort, the order stays', $r);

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
        $policy = $modx->getObject($prefix . 'modAccessPolicy', ['name' => 'modxNotesManager']);
        foreach (array_slice($argv, 2) as $name) {
            $package = $modx->getObject($packageClass, ['signature' => $name]);
            check($package && $package->removePackage(false, true), "uninstall {$name}");
        }
        check(!$modx->getCount($prefix . 'modAccessPolicyTemplate', ['name' => 'modxNotes']) && !$modx->getCount($prefix . 'modAccessPolicy', ['name' => 'modxNotesManager']), 'policy and its template removed');
        if ($policy) {
            check(!$modx->getCount($prefix . 'modAccessContext', ['policy' => $policy->get('id')]), 'access to the policy removed');
        }
        // Uninstalling the newest version brings back the elements of the version before it
        if ($modx->getCount($packageClass, ['package_name' => 'modxnotes'])) {
            echo "Other versions of modxnotes are installed, the elements and files are checked after the last one\n";
            break;
        }
        check(!$modx->getCount($prefix . 'modSnippet', ['name' => 'modxNotes']), 'snippet removed');
        check(!$modx->getCount($prefix . 'modNamespace', ['name' => 'modxnotes']), 'namespace removed');
        check(!$modx->getCount($prefix . 'modMenu', ['namespace' => 'modxnotes']), 'menu removed');
        check(!is_dir(MODX_CORE_PATH . 'components/modxnotes') && !is_dir(MODX_ASSETS_PATH . 'components/modxnotes'), 'files removed');
        break;

    default:
        fwrite(STDERR, "Usage: php smoke.php clean | seed | upgraded | check | uninstall <signature>...\n");
        exit(1);
}

$done = true;
exit($failed ? 1 : 0);
