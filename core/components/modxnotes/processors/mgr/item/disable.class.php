<?php

require_once dirname(__DIR__, 3) . '/model/modxnotes/processor.class.php';

class modxNotesItemDisableProcessor extends modxNotesProcessor
{
    /**
     * @return array|string
     */
    public function process()
    {
        return $this->saveNote(['active' => false], 'modxnotes_log_disable');
    }
}

return 'modxNotesItemDisableProcessor';
