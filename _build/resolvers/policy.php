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
if ($transport->xpdo) {
    $modx =& $transport->xpdo;
    $prefix = class_exists('MODX\Revolution\modX') ? 'MODX\Revolution\\' : '';
    // This vehicle comes after the policy template: it is installed already and on uninstall not removed yet
    switch ($options[xPDOTransport::PACKAGE_ACTION]) {
        case xPDOTransport::ACTION_INSTALL:
        case xPDOTransport::ACTION_UPGRADE:
            // The policy came in 2.0.0. After an upgrade from 2.x the access stays as the administrator set it
            $from2x = $modx->getCount($prefix ? $prefix . 'Transport\modTransportPackage' : 'transport.modTransportPackage', [
                'package_name' => 'modxnotes',
                'installed:IS NOT' => null,
                'signature:!=' => $transport->signature,
                'version_major:>=' => 2,
            ]);
            if ($from2x) {
                break;
            }
            $policy = $modx->getObject($prefix . 'modAccessPolicy', ['name' => 'modxNotesManager']);
            $group = $modx->getObject($prefix . 'modUserGroup', ['name' => 'Administrator']);
            if (!$policy || !$group) {
                $modx->log(modX::LOG_LEVEL_ERROR, 'Could not give the policy modxNotesManager to the user group Administrator: '
                    . ($policy ? 'no such group' : 'no such policy') . '. Assign it in Access Control Lists.');
                break;
            }
            $acl = [
                'target' => 'mgr',
                'principal_class' => $prefix . 'modUserGroup',
                'principal' => $group->get('id'),
                'policy' => $policy->get('id'),
            ];
            if ($modx->getCount($prefix . 'modAccessContext', $acl)) {
                break;
            }
            $access = $modx->newObject($prefix . 'modAccessContext');
            // Minimum role 9999 (Member): every member of the group
            $access->fromArray(array_merge($acl, ['authority' => 9999]), '', true, true);
            if (!$access->save()) {
                $modx->log(modX::LOG_LEVEL_ERROR, 'Could not give the policy modxNotesManager to the user group Administrator');
                break;
            }
            // Logged in users load their permissions again on the next request
            $modx->cacheManager->flushPermissions();
            break;

        case xPDOTransport::ACTION_UNINSTALL:
            // The template takes with it every policy made on it, modxNotesManager and the administrator's own
            $template = $modx->getObject($prefix . 'modAccessPolicyTemplate', ['name' => 'modxNotes']);
            if (!$template) {
                $modx->log($modx::LOG_LEVEL_WARN, 'No policy template modxNotes: remove the access to its policies in Access Control Lists by hand');
                break;
            }
            $policies = [];
            foreach ($modx->getIterator($prefix . 'modAccessPolicy', ['template' => $template->get('id')]) as $policy) {
                $policies[] = $policy->get('id');
            }
            if ($policies) {
                $modx->removeCollection($prefix . 'modAccessContext', ['policy:IN' => $policies]);
            }
            break;
    }
}

return true;
