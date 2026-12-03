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
        if (empty($id)) {
            return $this->modx->lexicon('modxnotes_item_err_ns');
        }

        // A property left out of the request keeps the saved value
        $name = (string)$this->getProperty('name', $this->object->get('name'));
        $description = (string)$this->getProperty('description', $this->object->get('description'));
        if (trim($name) === '' && trim($description) === '') {
            $this->modx->error->addField('name', $this->modx->lexicon('modxnotes_item_err_name'));
        }
        $color = $this->getProperty('color');
        if ($color !== null && !in_array((string)$color, modxNotesItem::COLORS, true)) {
            $this->modx->error->addField('color', $this->modx->lexicon('modxnotes_item_err_color'));
        }

        return parent::beforeSet();
    }

    /**
     * @return bool
     */
    public function beforeSave()
    {
        $this->object->touch($this->modx->user->get('id'));

        return parent::beforeSave();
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
