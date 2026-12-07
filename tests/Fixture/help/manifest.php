<?php
// A deliberately flawed manual for HelpAuditCommandTest and HelpTopicsTest.
return [
    'good-topic' => ['audience' => 'everyone', 'icon' => 'bi-book', 'section' => 'Start here', 'position' => 1],
    'english-only' => ['audience' => 'instructor', 'icon' => 'book', 'section' => 'Not a section', 'position' => 2],
    'typo-audience' => ['audience' => 'admni', 'icon' => 'bi-book', 'section' => 'Start here', 'position' => 3],
    'planned-later' => ['audience' => 'everyone', 'icon' => 'bi-book', 'section' => 'Start here', 'position' => 4],
];
