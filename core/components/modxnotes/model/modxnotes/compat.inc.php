<?php
/**
 * MODX 3 classes under the MODX 2 names used in modxNotes, so one code base
 * runs on both. MODX 3 declares most of these aliases itself in
 * core/include/deprecated.php, but that file is deprecated and can be turned
 * off with load_deprecated_global_class_aliases.
 */
// A closure keeps $alias and $class out of the scope of the including file
(function () {
    foreach ([
        'modX' => 'MODX\Revolution\modX',
        'modExtraManagerController' => 'MODX\Revolution\modExtraManagerController',
        'modObjectProcessor' => 'MODX\Revolution\Processors\ModelProcessor',
        'modObjectCreateProcessor' => 'MODX\Revolution\Processors\Model\CreateProcessor',
        'modObjectGetProcessor' => 'MODX\Revolution\Processors\Model\GetProcessor',
        'modObjectGetListProcessor' => 'MODX\Revolution\Processors\Model\GetListProcessor',
        'modObjectUpdateProcessor' => 'MODX\Revolution\Processors\Model\UpdateProcessor',
        'xPDOQuery' => 'xPDO\Om\xPDOQuery',
        'xPDOSimpleObject' => 'xPDO\Om\xPDOSimpleObject',
        'xPDOTransport' => 'xPDO\Transport\xPDOTransport',
    ] as $alias => $class) {
        // On MODX 2 the old names are the real classes and the namespaced ones do not exist
        if (!class_exists($alias, false) && class_exists($class)) {
            class_alias($class, $alias);
        }
    }
})();
