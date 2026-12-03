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

    switch ($options[xPDOTransport::PACKAGE_ACTION]) {
        case xPDOTransport::ACTION_INSTALL:
        case xPDOTransport::ACTION_UPGRADE:
            $modx->addPackage('modxnotes', MODX_CORE_PATH . 'components/modxnotes/model/');
            $manager = $modx->getManager();
            $objects = [];
            $schemaFile = MODX_CORE_PATH . 'components/modxnotes/model/schema/modxnotes.mysql.schema.xml';
            if (is_file($schemaFile)) {
                $schema = new SimpleXMLElement($schemaFile, 0, true);
                if (isset($schema->object)) {
                    foreach ($schema->object as $obj) {
                        $objects[] = (string)$obj['class'];
                    }
                }
                unset($schema);
            }
            foreach ($objects as $class) {
                $table = $modx->getTableName($class);
                $sql = "SHOW TABLES LIKE '" . trim($table, '`') . "'";
                $stmt = $modx->prepare($sql);
                $newTable = true;
                if ($stmt->execute() && $stmt->fetchAll()) {
                    $newTable = false;
                }
                // If the table is just created
                if ($newTable) {
                    $manager->createObjectContainer($class);
                } else {
                    // If the table exists
                    // 1. Operate with tables
                    $table = $modx->getTableName($class);
                    $tableFields = [];
                    $c = $modx->prepare("SHOW COLUMNS IN {$table}");
                    $c->execute();
                    while ($cl = $c->fetch(PDO::FETCH_ASSOC)) {
                        $tableFields[$cl['Field']] = $cl['Field'];
                    }
                    // Before color becomes varchar(16) NOT NULL: 1.x took any string, 2.0 only the palette
                    if (isset($tableFields['color'])) {
                        $colors = implode(', ', array_map([$modx, 'quote'], modxNotesItem::COLORS));
                        $count = $modx->exec("UPDATE {$table} SET color = '' WHERE color IS NULL OR color NOT IN ({$colors})");
                        if ($count === false) {
                            $modx->log(modX::LOG_LEVEL_ERROR, "Could not reset unknown colors in {$table}: " . print_r($modx->errorInfo(), true));
                        } elseif ($count) {
                            $modx->log(modX::LOG_LEVEL_INFO, "Reset {$count} unknown colors in {$table} to white");
                        }
                    }
                    foreach ($modx->getFields($class) as $field => $v) {
                        if (in_array($field, $tableFields)) {
                            unset($tableFields[$field]);
                            $manager->alterField($class, $field);
                        } else {
                            $manager->addField($class, $field);
                        }
                    }
                    // Columns the package made and no longer uses: [column => what keeps its data].
                    // Other columns of the table are not the package's and stay.
                    $old = ['rank' => 'position'];
                    foreach (array_intersect_key($old, $tableFields) as $field => $to) {
                        $moved = $modx->exec("UPDATE {$table} SET {$modx->escape($to)} = {$modx->escape($field)}");
                        if ($moved === false) {
                            $modx->log(modX::LOG_LEVEL_ERROR, "Could not copy {$field} to {$to} in {$table}, {$field} is kept: " . print_r($modx->errorInfo(), true));
                        } elseif ($manager->removeField($class, $field)) {
                            $modx->log(modX::LOG_LEVEL_INFO, "Removed column {$field} of {$table}, its values are in {$to}");
                        }
                    }
                    foreach (array_diff_key($tableFields, $old) as $field) {
                        $modx->log(modX::LOG_LEVEL_INFO, "Kept column {$field} of {$table}: modxNotes did not create it");
                    }
                    // 2. Operate with indexes
                    $indexes = [];
                    $c = $modx->prepare("SHOW INDEX FROM {$table}");
                    $c->execute();
                    while ($row = $c->fetch(PDO::FETCH_ASSOC)) {
                        $name = $row['Key_name'];
                        if (!isset($indexes[$name])) {
                            $indexes[$name] = [$row['Column_name']];
                        } else {
                            $indexes[$name][] = $row['Column_name'];
                        }
                    }
                    foreach ($indexes as $name => $values) {
                        sort($values);
                        $indexes[$name] = implode(':', $values);
                    }
                    $map = $modx->getIndexMeta($class);
                    // Remove old indexes of the package; a dropped column has taken its index with it
                    foreach ($indexes as $key => $index) {
                        if (isset($old[$key]) && !isset($map[$key])) {
                            if ($manager->removeIndex($class, $key)) {
                                $modx->log(modX::LOG_LEVEL_INFO, "Removed index \"{$key}\" of the table \"{$class}\"");
                            }
                        }
                    }
                    // Add or alter existing
                    foreach ($map as $key => $index) {
                        ksort($index['columns']);
                        $index = implode(':', array_keys($index['columns']));
                        if (!isset($indexes[$key])) {
                            if ($manager->addIndex($class, $key)) {
                                $modx->log(modX::LOG_LEVEL_INFO, "Added index \"{$key}\" in the table \"{$class}\"");
                            }
                        } else {
                            if ($index != $indexes[$key]) {
                                if ($manager->removeIndex($class, $key) && $manager->addIndex($class, $key)) {
                                    $modx->log(modX::LOG_LEVEL_INFO,
                                        "Updated index \"{$key}\" of the table \"{$class}\""
                                    );
                                }
                            }
                        }
                    }
                }
            }
            break;

        case xPDOTransport::ACTION_UNINSTALL:
            break;
    }
}

return true;