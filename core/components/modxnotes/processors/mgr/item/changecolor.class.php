<?php

require_once dirname(__DIR__, 3) . '/model/modxnotes/processor.class.php';

class modxNotesItemChangeColorProcessor extends modxNotesProcessor
{
    /**
     * @return array|string
     */
    public function process()
    {
        // For modxNotesItem::COLORS: xPDO 2 has no autoloader for the classes of a package
        $this->modx->loadClass($this->classKey);
        $color = (string)$this->getProperty('color');
        if (!in_array($color, modxNotesItem::COLORS, true)) {
            return $this->failure($this->modx->lexicon('modxnotes_item_err_color'));
        }

        return $this->saveNote(['color' => $color], 'modxnotes_log_color');
    }
}

return 'modxNotesItemChangeColorProcessor';
