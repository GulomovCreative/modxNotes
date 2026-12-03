<?php

require_once dirname(__DIR__, 3) . '/model/modxnotes/processor.class.php';

class modxNotesItemEnableProcessor extends modxNotesProcessor
{
    /**
     * @return array|string
     */
    public function process()
    {
        return $this->saveNote(['active' => true], 'modxnotes_log_enable');
    }
}

return 'modxNotesItemEnableProcessor';
