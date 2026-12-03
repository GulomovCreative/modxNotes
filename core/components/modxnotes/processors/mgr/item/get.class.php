<?php

class modxNotesItemGetProcessor extends modObjectGetProcessor
{
    public $objectType = 'modxNotesItem';
    public $classKey = 'modxNotesItem';
    public $languageTopics = ['modxnotes:default'];
    public $permission = 'modxnotes_view';
}

return 'modxNotesItemGetProcessor';