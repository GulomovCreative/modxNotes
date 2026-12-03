<?php

class modxNotesItemCreateProcessor extends modObjectCreateProcessor
{
    public $objectType = 'modxNotesItem';
    public $classKey = 'modxNotesItem';
    public $languageTopics = ['modxnotes'];
    public $beforeSaveEvent = 'mnOnBeforeCreateNote';
    public $afterSaveEvent = 'mnOnCreateNote';
    public $permission = 'modxnotes_save';


    /**
     * @return bool
     */
    public function beforeSet()
    {
        // A title is not required: a short thought fits in the text alone
        if (trim((string)$this->getProperty('name')) === '' && trim((string)$this->getProperty('description')) === '') {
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
        $c = $this->modx->newQuery($this->classKey);
        $c->limit(1);
        $c->sortby('position', 'DESC');
        $lastNote = $this->modx->getObject($this->classKey, $c);
        $this->object->touch($this->modx->user->get('id'));
        if ($lastNote) {
            $this->object->set('position', $lastNote->get('position') + 1);
        }

        return parent::beforeSave();
    }


    /**
     * @return void
     */
    public function logManagerAction()
    {
        $this->modx->logManagerAction('modxnotes_log_create', $this->classKey, $this->object->get('id'));
    }
}

return 'modxNotesItemCreateProcessor';