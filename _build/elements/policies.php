<?php

// Policy templates. Each policy of a template is packaged inside it and grants every permission of the template
return [
    'modxNotes' => [
        'description' => 'Permissions of modxNotes.',
        // Admin: the template of policies for the manager context
        'template_group' => 1,
        'permissions' => [
            'modxnotes_view',
            'modxnotes_save',
            'modxnotes_remove',
            'modxnotes_view_all',
        ],
        'policies' => [
            'modxNotesManager' => 'Full access to the notes of modxNotes.',
        ],
    ],
];
