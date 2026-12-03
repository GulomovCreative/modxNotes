<?php

class modxNotesItemRemoveProcessor extends modObjectRemoveProcessor
{
    public $objectType = 'modxNotesItem';
    public $classKey = 'modxNotesItem';
    public $languageTopics = ['modxnotes:default'];
    public $beforeRemoveEvent = 'mnOnBeforeRemoveNote';
    public $afterRemoveEvent = 'mnOnRemoveNote';
    public $permission = 'modxnotes_remove';


    /**
     * @return void
     */
    public function logManagerAction()
    {
        $this->modx->logManagerAction('modxnotes_log_remove', $this->classKey, $this->object->get('id'));
    }
}

return 'modxNotesItemRemoveProcessor';
