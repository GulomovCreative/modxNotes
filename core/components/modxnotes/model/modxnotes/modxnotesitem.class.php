<?php
class modxNotesItem extends xPDOSimpleObject
{
    // The palette of the manager page; white is an empty string
    const COLORS = ['', 'green', 'yellow', 'red'];


    /**
     * Sets who changed the note and when, in the time zone of MODX (server_offset_time);
     * a new note also gets its author and creation date
     *
     * @param int $user
     * @return void
     */
    public function touch($user)
    {
        $now = self::now($this->xpdo);
        if ($this->isNew()) {
            $this->set('created_at', $now);
            $this->set('user_id', $user);
        }
        $this->set('updated_at', $now);
        $this->set('updated_by', $user);
    }


    /**
     * The current time in the time zone of MODX (server_offset_time), as the notes store it
     *
     * @param xPDO $xpdo
     * @return string
     */
    public static function now($xpdo)
    {
        return date('Y-m-d H:i:s', time() + (int)round((float)$xpdo->getOption('server_offset_time', null, 0) * 3600));
    }
}
