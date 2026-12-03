<?php

require_once dirname(__DIR__, 3) . '/model/modxnotes/processor.class.php';

class modxNotesItemSortProcessor extends modxNotesProcessor
{
    /**
     * @return array|string
     */
    public function process()
    {
        /** @var modxNotesItem $target */
        $target = $this->modx->getObject($this->classKey, array('id' => $this->getProperty('target')));
        /** @var modxNotesItem $source */
        $source = $this->modx->getObject($this->classKey, array('id' => $this->getProperty('source')));
        if (!$target || !$source) {
            return $this->failure($this->modx->lexicon('modxnotes_item_err_nf'));
        }

        // The other notes shift without events: the event is about the dragged one
        $from = $source->get('position');
        $source->set('position', $target->get('position'));
        $changes = ['position' => ['old' => $from, 'new' => $source->get('position')]];
        $source->touch($this->modx->user->get('id'));
        $error = $this->fireNoteEvent($this->beforeSaveEvent, $source, $changes);
        if ($error !== '') {
            return $this->failure($error);
        }

        if (!$this->modx->beginTransaction()) {
            $this->logError(null);
            return $this->failure($this->modx->lexicon('modxnotes_item_err_save'));
        }
        if (!$this->sort($from, $source->get('position')) || !$source->save() || !$this->updateIndex()) {
            $this->modx->rollBack();
            return $this->failure($this->modx->lexicon('modxnotes_item_err_save'));
        }
        if (!$this->modx->commit()) {
            $this->logError(null);
            return $this->failure($this->modx->lexicon('modxnotes_item_err_save'));
        }

        $this->fireNoteEvent($this->afterSaveEvent, $source, $changes);
        $this->modx->logManagerAction('modxnotes_log_sort', $this->classKey, $source->get('id'));

        return $this->modx->error->success();
    }

    /**
     * Shifts the notes between the old and the new position of the dragged note
     *
     * @param int $from
     * @param int $to
     * @return bool
     */
    public function sort($from, $to)
    {
        $position = $this->modx->escape('position');
        $c = $this->modx->newQuery($this->classKey);
        $c->command('UPDATE');
        
        if ($from < $to) {
            $c->query['set']['position'] = array(
                'value' => $position . ' - 1',
                'type' => false,
            );
            $c->andCondition(array(
                'position:<=' => $to,
                'position:>' => $from,
            ));
            $c->andCondition(array(
                'position:>' => 0,
            ));
        } else {
            $c->query['set']['position'] = array(
                'value' => $position . ' + 1',
                'type' => false,
            );
            $c->andCondition(array(
                'position:>=' => $to,
                'position:<' => $from,
            ));
        }
        if (!$c->prepare() || !$c->stmt->execute()) {
            return $this->logError($c->stmt);
        }

        return true;
    }

    /**
     * @return bool
     */
    public function updateIndex()
    {
        // Update indexes
        $position = $this->modx->escape('position');
        $c = $this->modx->newQuery($this->classKey);
        $c->select('id');
        $c->sortby("{$position} ASC, id", 'ASC');
        if (!$c->prepare() || !$c->stmt->execute()) {
            return $this->logError($c->stmt);
        }
        $table = $this->modx->getTableName($this->classKey);
        if (!$update = $this->modx->prepare("UPDATE {$table} SET {$position} = ? WHERE id = ?")) {
            return $this->logError(null);
        }
        $i = 0;
        while ($id = $c->stmt->fetch(PDO::FETCH_COLUMN)) {
            if (!$update->execute(array($i, $id))) {
                return $this->logError($update);
            }
            $i++;
        }

        return true;
    }

    /**
     * С ERRMODE_SILENT ошибка execute() иначе не попадает в журнал MODX
     *
     * @param PDOStatement|null $stmt
     * @return bool
     */
    protected function logError($stmt)
    {
        $error = $stmt ? $stmt->errorInfo() : $this->modx->errorInfo();
        $this->modx->log(modX::LOG_LEVEL_ERROR, '[modxNotes] sort: ' . print_r($error, true));

        return false;
    }
}
return 'modxNotesItemSortProcessor';