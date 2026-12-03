<?php

class modxNotesItemGetListProcessor extends modObjectGetListProcessor
{
    public $objectType = 'modxNotesItem';
    public $classKey = 'modxNotesItem';
    public $defaultSortField = 'rank';
    public $defaultSortDirection = 'ASC';
    //public $permission = 'list';


    /**
     * We do a special check of permissions
     * because our objects is not an instances of modAccessibleObject
     *
     * @return boolean|string
     */
    public function beforeQuery()
    {
        if (!$this->checkPermissions()) {
            return $this->modx->lexicon('access_denied');
        }

        return true;
    }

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