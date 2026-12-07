<?php

declare(strict_types=1);

use LMS3\Lms3scormplayer\Controller\ScormPlayerController;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Extbase\Utility\ExtensionUtility;

defined('TYPO3') or die();

ExtensionManagementUtility::addTypoScriptConstants(
    "@import 'EXT:lms3scormplayer/Configuration/TypoScript/constants.typoscript'"
);

ExtensionManagementUtility::addTypoScriptSetup(
    "@import 'EXT:lms3scormplayer/Configuration/TypoScript/setup.typoscript'"
);

ExtensionUtility::configurePlugin(
    'Lms3scormplayer',
    'ScormPlayerIframe',
    [
        ScormPlayerController::class => ['show'],
    ],
    [
        ScormPlayerController::class => ['show'],
    ]
);

ExtensionUtility::configurePlugin(
    'Lms3scormplayer',
    'ScormPlayerAjax',
    [
        ScormPlayerController::class => ['ajax'],
    ],
    [
        ScormPlayerController::class => ['ajax'],
    ]
);
