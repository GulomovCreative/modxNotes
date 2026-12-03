<?php
class modxNotesItemSortProcessor extends modObjectProcessor
{
    public $objectType = 'modxNotesItem';
    public $classKey = 'modxNotesItem';
    public $beforeSaveEvent = 'mnOnBeforeUpdateNote';
    public $afterSaveEvent = 'mnOnUpdateNote';


    /**
     * @return array|string
     */
    public function process()
    {
        if (!$this->checkPermissions()) {
            return $this->failure($this->modx->lexicon('access_denied'));
        }

        /** @var modxNotesItem $target */
        $target = $this->modx->getObject($this->classKey, array('id' => $this->getProperty('target')));
        /** @var modxNotesItem $source */
        $source = $this->modx->getObject($this->classKey, array('id' => $this->getProperty('source')));
        if (!$target || !$source) {
            return $this->failure($this->modx->lexicon('modxnotes_item_err_nf'));
        }

        if (!$this->modx->beginTransaction()) {
            $this->logError(null);
            return $this->failure($this->modx->lexicon('modxnotes_item_err_save'));
        }
        if (!$this->sort($source, $target) || !$this->updateIndex()) {
            $this->modx->rollBack();
            return $this->failure($this->modx->lexicon('modxnotes_item_err_save'));
        }
        if (!$this->modx->commit()) {
            $this->logError(null);
            return $this->failure($this->modx->lexicon('modxnotes_item_err_save'));
        }

        $this->modx->invokeEvent($this->afterSaveEvent, array(
            'object' => $source,
        ));

        return $this->modx->error->success();
    }

    /**
     * @param modxNotesItem $source
     * @param modxNotesItem $target
     * @return bool
     */
    public function sort(modxNotesItem $source, modxNotesItem $target)
    {
        $rank = $this->modx->escape('rank');
        $c = $this->modx->newQuery($this->classKey);
        $c->command('UPDATE');
        
        if ($source->get('rank') < $target->get('rank')) {
            $c->query['set']['rank'] = array(
                'value' => $rank . ' - 1',
                'type' => false,
            );
            $c->andCondition(array(
                'rank:<=' => $target->rank,
                'rank:>' => $source->rank,
            ));
            $c->andCondition(array(
                'rank:>' => 0,
            ));
        } else {
            $c->query['set']['rank'] = array(
                'value' => $rank . ' + 1',
                'type' => false,
            );
            $c->andCondition(array(
                'rank:>=' => $target->rank,
                'rank:<' => $source->rank,
            ));
        }
        if (!$c->prepare() || !$c->stmt->execute()) {
            return $this->logError($c->stmt);
        }
        $source->set('rank', $target->get('rank'));

        $this->modx->invokeEvent($this->beforeSaveEvent, array(
            'object' => $source,
        ));

        return $source->save() !== false;
    }

    /**
     * @return bool
     */
    public function updateIndex()
    {
        // Update indexes
        $rank = $this->modx->escape('rank');
        $c = $this->modx->newQuery($this->classKey);
        $c->select('id');
        $c->sortby("{$rank} ASC, id", 'ASC');
        if (!$c->prepare() || !$c->stmt->execute()) {
            return $this->logError($c->stmt);
        }
        $table = $this->modx->getTableName($this->classKey);
        if (!$update = $this->modx->prepare("UPDATE {$table} SET {$rank} = ? WHERE id = ?")) {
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