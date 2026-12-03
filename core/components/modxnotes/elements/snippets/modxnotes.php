<?php
/** @var modX $modx */
/** @var array $scriptProperties */
require_once MODX_CORE_PATH . 'components/modxnotes/model/modxnotes.class.php';
$modxNotes = new modxNotes($modx, $scriptProperties);

// Do your snippet code here. This demo grabs 5 items from our custom table.
$tpl = $modx->getOption('tpl', $scriptProperties, 'tpl.modxNotes.item');
$sortby = $modx->getOption('sortby', $scriptProperties, 'position');
// rank became position in 2.0.0; the old name works until 3.0
if ($sortby === 'rank') {
    $modx->log(modX::LOG_LEVEL_WARN, '[modxNotes] sortby=rank is deprecated and will stop working in 3.0, use sortby=position');
    $sortby = 'position';
}
if (!array_key_exists($sortby, $modx->getFields('modxNotesItem'))) {
    $sortby = 'position';
}
$sortdir = strtoupper($modx->getOption('sortdir', $scriptProperties, 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
$limit = $modx->getOption('limit', $scriptProperties, 5);
$outputSeparator = $modx->getOption('outputSeparator', $scriptProperties, "\n");
$toPlaceholder = $modx->getOption('toPlaceholder', $scriptProperties, false);

// Build query
$c = $modx->newQuery('modxNotesItem');
$c->sortby($modx->escape($sortby), $sortdir);
$c->where(['active' => 1]);
$c->limit($limit);
$items = $modx->getIterator('modxNotesItem', $c);

// Iterate through items
$list = [];
$charset = $modx->getOption('modx_charset', null, 'UTF-8');
/** @var modxNotesItem $item */
foreach ($items as $item) {
    // MODX parses tags inside a placeholder value before output filters, so values are escaped here
    $fields = array_map(function ($value) use ($charset) {
        if (!is_string($value)) {
            return $value;
        }

        return str_replace(['[', ']'], ['&#91;', '&#93;'], htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, $charset));
    }, $item->toArray());
    $list[] = $modx->getChunk($tpl, $fields);
}

// Output
$output = implode($outputSeparator, $list);
if (!empty($toPlaceholder)) {
    // If using a placeholder, output nothing and set output to specified placeholder
    $modx->setPlaceholder($toPlaceholder, $output);

    return '';
}
// By default just return output
return $output;
