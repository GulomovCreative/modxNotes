<?php

require_once dirname(__DIR__, 3) . '/model/modxnotes/processor.class.php';

class modxNotesItemChangeColorProcessor extends modxNotesProcessor
{
    /**
     * @return array|string
     */
    public function process()
    {
        return $this->saveNote(['color' => (string)$this->getProperty('color')], 'modxnotes_log_color');
    }
}

return 'modxNotesItemChangeColorProcessor';
