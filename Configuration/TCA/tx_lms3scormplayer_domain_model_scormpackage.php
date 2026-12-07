<?php

// @codingStandardsIgnoreFile

return [
    'ctrl' => [
        'title' => 'LLL:EXT:lms3scormplayer/Resources/Private/Language/locallang_db.xlf'
            . ':tx_scormpackage_domain_model_scormpackage',
        'label' => 'name',
        'iconfile' => 'EXT:lms3scormplayer/Resources/Public/Icons/Scorm.svg',
        // A translation has its own file. The progress of the learners is stored for the default language
        // record, so a package finished in one language is finished in all of them.
        'languageField' => 'sys_language_uid',
        'transOrigPointerField' => 'l10n_parent',
        'transOrigDiffSourceField' => 'l10n_diffsource',
        'translationSource' => 'l10n_source',
        'security' => [
            'ignorePageTypeRestriction' => true,
        ],
        // Deleting moves a package to the recycler: the learners' rows of it stay, and so does the record
        'delete' => 'deleted',
        // A hidden package is not played: the player shows a message instead
        'enablecolumns' => [
            'disabled' => 'hidden',
        ],
    ],
    'columns' => [
        'sys_language_uid' => [
            'exclude' => true,
            'label' => 'LLL:EXT:core/Resources/Private/Language/locallang_general.xlf:LGL.language',
            'config' => ['type' => 'language'],
        ],
        'l10n_parent' => [
            'displayCond' => 'FIELD:sys_language_uid:>:0',
            'label' => 'LLL:EXT:core/Resources/Private/Language/locallang_general.xlf:LGL.l18n_parent',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [['label' => '', 'value' => 0]],
                'foreign_table' => 'tx_lms3scormplayer_domain_model_scormpackage',
                'foreign_table_where' => 'AND {#tx_lms3scormplayer_domain_model_scormpackage}.{#pid}=###CURRENT_PID### AND {#tx_lms3scormplayer_domain_model_scormpackage}.{#sys_language_uid} IN (-1,0)',
                'default' => 0,
            ],
        ],
        'l10n_source' => ['config' => ['type' => 'passthrough']],
        'l10n_diffsource' => ['config' => ['type' => 'passthrough', 'default' => '']],
        'hidden' => [
            'exclude' => true,
            'label' => 'LLL:EXT:lms3scormplayer/Resources/Private/Language/locallang_db.xlf:tx_scormpackage_domain_model_scormpackage.hidden',
            'config' => [
                'type' => 'check',
                'renderType' => 'checkboxToggle',
                'items' => [
                    ['label' => '', 'invertStateDisplay' => true],
                ],
            ],
        ],
        'name' => [
            'label' => 'LLL:EXT:lms3scormplayer/Resources/Private/Language/locallang_db.xlf'
                . ':tx_scormpackage_domain_model_scormpackage.name',
            'config' => [
                'type' => 'input',
                'size' => '20',
                'required' => true,
                'eval' => 'trim',
            ],
        ],
        'zip_file' => [
            'label' => 'LLL:EXT:lms3scormplayer/Resources/Private/Language/locallang_db.xlf'
                . ':tx_scormpackage_domain_model_scormpackage.zip_file',
            'config' => [
                'type' => 'file',
                'minitems' => 1,
                'maxitems' => 1,
                'allowed' => 'zip'
            ]
        ],
    ],
    'types' => [
        '0' => ['showitem' => 'name, zip_file, --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:language, sys_language_uid, l10n_parent, --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access, hidden'],
    ],
];
