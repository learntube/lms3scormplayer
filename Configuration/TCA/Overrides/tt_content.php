<?php

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Extbase\Utility\ExtensionUtility;

defined('TYPO3') or die();

// Register Plugin
$contentTypeName = ExtensionUtility::registerPlugin(
    'Lms3scormplayer',
    'ScormPlayerIframe',
    'LLL:EXT:lms3scormplayer/Resources/Private/Language/locallang_db.xlf:tx_lms3scormplayer_scormplayeriframe.name',
    'tx-lms3scormplayer-svgicon',
    'LMS3',
    'LLL:EXT:lms3scormplayer/Resources/Private/Language/locallang_db.xlf'
        . ':tx_lms3scormplayer_scormplayeriframe.description',
    'FILE:EXT:lms3scormplayer/Configuration/FlexForms/ScormPlayerIframe.xml'
);

// Add the FlexForm to the show item list
ExtensionManagementUtility::addToAllTCAtypes(
    'tt_content',
    '--div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:plugin, pi_flexform',
    $contentTypeName,
    'after:palette:headers'
);
