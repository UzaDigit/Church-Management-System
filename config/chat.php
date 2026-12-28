<?php

/** How the chat works at the start. An administrator changes it on the page "Chat groups and safety" (settings 'chat'). */
return [
    'private' => 'all',        // all: members may write to each other alone; leaders: only to leaders
    'all' => 'members',        // who writes to all members: members (everyone), leaders (only those who may announce)
    'young' => 'leaders',      // leaders: someone under 18 and an adult member cannot chat alone; all: they can
    'filter' => 'mask',        // off, mask (***), refuse
    'words' => ['fuck', 'shit', 'bitch', 'bastard', 'malaya', 'shenzi', 'mshenzi', 'mpumbavu', 'pumbavu'],
    'edit' => 15,              // minutes in which one may change one's own message
    'delete' => 60,            // minutes in which one may delete it for everyone
    'alert' => 30,             // minutes before an unread private message becomes a notice and an email; 0 = never
];
