<?php

class modxNotesItemUpdateProcessor extends modObjectUpdateProcessor
{
    public $objectType = 'modxNotesItem';
    public $classKey = 'modxNotesItem';
    public $languageTopics = ['modxnotes'];
    public $beforeSaveEvent = 'mnOnBeforeUpdateNote';
    public $afterSaveEvent = 'mnOnUpdateNote';
    public $permission = 'modxnotes_save';


    /**
     * @return bool
     */
    public function beforeSet()
    {
        $id = (int)$this->getProperty('id');
        $name = trim($this->getProperty('name'));
        if (empty($id)) {
            return $this->modx->lexicon('modxnotes_item_err_ns');
        }

        if (empty($name)) {
            $this->modx->error->addField('name', $this->modx->lexicon('modxnotes_item_err_name'));
        } elseif ($this->modx->getCount($this->classKey, ['name' => $name, 'id:!=' => $id])) {
            $this->modx->error->addField('name', $this->modx->lexicon('modxnotes_item_err_ae'));
        }

        return parent::beforeSet();
    }


    /**
     * @return void
     */
    public function logManagerAction()
    {
        $this->modx->logManagerAction('modxnotes_log_update', $this->classKey, $this->object->get('id'));
    }
}

return 'modxNotesItemUpdateProcessor';
