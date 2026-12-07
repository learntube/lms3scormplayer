<?php

// @codingStandardsIgnoreFile

return [
    'ctrl' => [
        'title' => 'LLL:EXT:lms3scormplayer/Resources/Private/Language/locallang_db.xlf'
            . ':tx_scormpackage_domain_model_userscormpackage',
        'label' => 'package',
        'label_alt' => 'user',
        'label_alt_force' => true,
        'tstamp' => 'tstamp',
        'hideTable' => true,
        'iconfile' => 'EXT:lms3scormplayer/Resources/Public/Icons/Dot.svg',
    ],
    'columns' => [
        'user' => [
            'label' => 'LLL:EXT:lms3scormplayer/Resources/Private/Language/locallang_db.xlf'
                . ':tx_scormpackage_domain_model_userscormpackage.user',
            'config' => [
                'type' => 'group',
                'allowed' => 'fe_users',
                'foreign_table' => 'fe_users',
                'maxitems' => 1,
                'minitems' => 1,
                'size' => 1,
            ],
        ],
        'package' => [
            'label' => 'LLL:EXT:lms3scormplayer/Resources/Private/Language/locallang_db.xlf'
                . ':tx_scormpackage_domain_model_userscormpackage.package',
            'config' => [
                'type' => 'group',
                'allowed' => 'tx_lms3scormplayer_domain_model_scormpackage',
                'maxitems' => 1,
                'minitems' => 1,
                'size' => 1,
            ],
        ],
        'completed' => [
            'label' => 'LLL:EXT:lms3scormplayer/Resources/Private/Language/locallang_db.xlf'
                . ':tx_scormpackage_domain_model_userscormpackage.completed',
            'config' => [
                'type' => 'check',
                'renderType' => 'checkboxToggle',
                'default' => 0,
            ],
        ],
        'completed_at' => [
            'label' => 'LLL:EXT:lms3scormplayer/Resources/Private/Language/locallang_db.xlf'
                . ':tx_scormpackage_domain_model_userscormpackage.completed_at',
            'config' => [
                'type' => 'datetime',
                'readOnly' => true,
                'default' => 0,
            ],
        ],
        'progress' => [
            'label' => 'LLL:EXT:lms3scormplayer/Resources/Private/Language/locallang_db.xlf'
                . ':tx_scormpackage_domain_model_userscormpackage.progress',
            'config' => [
                'type' => 'number',
                'format' => 'decimal',
                'default' => 0.0,
            ],
        ],
        'completion_status' => [
            'label' => 'LLL:EXT:lms3scormplayer/Resources/Private/Language/locallang_db.xlf'
                . ':tx_scormpackage_domain_model_userscormpackage.completion_status',
            'config' => [
                'type' => 'input',
                'readOnly' => true,
            ],
        ],
        'success_status' => [
            'label' => 'LLL:EXT:lms3scormplayer/Resources/Private/Language/locallang_db.xlf'
                . ':tx_scormpackage_domain_model_userscormpackage.success_status',
            'config' => [
                'type' => 'input',
                'readOnly' => true,
            ],
        ],
        'score_raw' => [
            'label' => 'LLL:EXT:lms3scormplayer/Resources/Private/Language/locallang_db.xlf'
                . ':tx_scormpackage_domain_model_userscormpackage.score_raw',
            'config' => [
                'type' => 'number',
                'format' => 'decimal',
                'nullable' => true,
                'readOnly' => true,
            ],
        ],
        'score_min' => [
            'label' => 'LLL:EXT:lms3scormplayer/Resources/Private/Language/locallang_db.xlf'
                . ':tx_scormpackage_domain_model_userscormpackage.score_min',
            'config' => [
                'type' => 'number',
                'format' => 'decimal',
                'nullable' => true,
                'readOnly' => true,
            ],
        ],
        'score_max' => [
            'label' => 'LLL:EXT:lms3scormplayer/Resources/Private/Language/locallang_db.xlf'
                . ':tx_scormpackage_domain_model_userscormpackage.score_max',
            'config' => [
                'type' => 'number',
                'format' => 'decimal',
                'nullable' => true,
                'readOnly' => true,
            ],
        ],
        'score_scaled' => [
            'label' => 'LLL:EXT:lms3scormplayer/Resources/Private/Language/locallang_db.xlf'
                . ':tx_scormpackage_domain_model_userscormpackage.score_scaled',
            'config' => [
                'type' => 'number',
                'format' => 'decimal',
                'nullable' => true,
                'readOnly' => true,
            ],
        ],
        'time_spent' => [
            'label' => 'LLL:EXT:lms3scormplayer/Resources/Private/Language/locallang_db.xlf'
                . ':tx_scormpackage_domain_model_userscormpackage.time_spent',
            'config' => [
                'type' => 'number',
                'readOnly' => true,
                'default' => 0,
            ],
        ],
        'last_access' => [
            'label' => 'LLL:EXT:lms3scormplayer/Resources/Private/Language/locallang_db.xlf'
                . ':tx_scormpackage_domain_model_userscormpackage.last_access',
            'config' => [
                'type' => 'datetime',
                'readOnly' => true,
                'default' => 0,
            ],
        ],
        // bookkeeping of the time spent, see Classes/Tracking/VisitTime.php
        'visit_base' => ['config' => ['type' => 'passthrough']],
        'visit_id' => ['config' => ['type' => 'passthrough']],
        'visit_save' => ['config' => ['type' => 'passthrough']],
    ],
    'types' => [
        '0' => [
            'showitem' => 'user, package, progress, completed, completed_at, completion_status, success_status,'
                . ' score_raw, score_min, score_max, score_scaled, time_spent, last_access',
        ],
    ],
];
