<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'LMS3 SCORM Player',
    'description' => 'Plays SCORM 1.2 and SCORM 2004 packages on TYPO3 pages and stores where each logged-in learner stopped, completion, status, score and time. Guests can use packages without a login.',
    'category' => 'plugin',
    'author' => 'Stefan Ramaker',
    'author_email' => 'sramaker@learntube.de',
    'author_company' => 'Learntube GmbH',
    'state' => 'stable',
    'version' => '14.0.6',
    'constraints' => [
        'depends' => [
            'typo3' => '14.3.0-14.3.99',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
];
