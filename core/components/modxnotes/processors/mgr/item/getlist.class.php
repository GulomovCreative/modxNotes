<?php

class modxNotesItemGetListProcessor extends modObjectGetListProcessor
{
    public $objectType = 'modxNotesItem';
    public $classKey = 'modxNotesItem';
    public $defaultSortField = 'position';
    public $defaultSortDirection = 'ASC';
    public $permission = 'modxnotes_view';

    public function prepareQueryBeforeCount(xPDOQuery $c)
    {
        // leftJoin: заметки удалённых пользователей остаются в списке с user = null
        $c->leftJoin('modUser', 'User');
        $c->select($this->modx->getSelectColumns($this->classKey, $this->classKey));
        $c->select('User.username AS user');

        return $c;
    }

}

return 'modxNotesItemGetListProcessor';