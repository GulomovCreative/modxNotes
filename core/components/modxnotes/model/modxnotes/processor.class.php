<?php

require_once __DIR__ . '/compat.inc.php';

/**
 * Base of the note processors that do not extend modObjectCreate/Update/RemoveProcessor:
 * checks $permission and fires the note events with the parameters of the before save
 * event of modObjectUpdateProcessor, plus changes, in both events.
 */
abstract class modxNotesProcessor extends modObjectProcessor
{
    public $objectType = 'modxNotesItem';
    public $classKey = 'modxNotesItem';
    public $languageTopics = ['modxnotes:default'];
    public $permission = 'modxnotes_save';
    public $beforeSaveEvent = 'mnOnBeforeUpdateNote';
    public $afterSaveEvent = 'mnOnUpdateNote';


    /**
     * Unlike MODX, an empty $permission denies: a processor must name its permission
     *
     * @return bool
     */
    public function checkPermissions()
    {
        return !empty($this->permission) && $this->modx->hasPermission($this->permission);
    }


    /**
     * Sets $values, updated_at and updated_by on the note from the "id" property
     * and saves it between the before and after save events, then logs $logAction
     *
     * @param array $values
     * @param string $logAction
     * @return array|string
     */
    protected function saveNote(array $values, $logAction)
    {
        $id = (int)$this->getProperty('id');
        if (empty($id)) {
            return $this->failure($this->modx->lexicon('modxnotes_item_err_ns'));
        }
        /** @var modxNotesItem $object */
        if (!$object = $this->modx->getObject($this->classKey, $id)) {
            return $this->failure($this->modx->lexicon('modxnotes_item_err_nf'));
        }

        $changes = [];
        foreach ($values as $field => $value) {
            $old = $object->get($field);
            $object->set($field, $value);
            $changes[$field] = ['old' => $old, 'new' => $object->get($field)];
        }
        $object->touch($this->modx->user->get('id'));

        $error = $this->fireNoteEvent($this->beforeSaveEvent, $object, $changes);
        if ($error !== '') {
            return $this->failure($error);
        }
        if ($object->save() == false) {
            return $this->failure($this->modx->lexicon('modxnotes_item_err_save'));
        }
        $this->fireNoteEvent($this->afterSaveEvent, $object, $changes);
        $this->modx->logManagerAction($logAction, $this->classKey, $object->get('id'));

        return $this->success();
    }


    /**
     * @param string $event
     * @param modxNotesItem $object
     * @param array $changes [field => ['old' => value, 'new' => value]]
     * @return string What the plugins output: a reason to cancel the action, or ''
     */
    protected function fireNoteEvent($event, $object, array $changes)
    {
        $response = $this->modx->invokeEvent($event, [
            'mode' => 'upd', // modSystemEvent::MODE_UPD
            'data' => $object->toArray(),
            'id' => $object->get('id'),
            $this->objectType => &$object,
            'object' => &$object,
            'changes' => $changes,
        ]);

        return trim((string)$this->processEventResponse($response));
    }
}
