<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Controller;

/* * *************************************************************
 *
 *  Copyright notice
 *
 *  All rights reserved
 *
 *  This script is part of the TYPO3 project. The TYPO3 project is
 *  free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 2 of the License, or
 *  (at your option) any later version.
 *
 *  The GNU General Public License can be found at
 *  http://www.gnu.org/copyleft/gpl.html.
 *
 *  This script is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  This copyright notice MUST APPEAR in all copies of the script!
 * ************************************************************* */

use Doctrine\DBAL\Exception as DatabaseException;
use LMS3\Lms3scormplayer\Event\AnnounceGuestSavesEvent;
use LMS3\Lms3scormplayer\Event\GuestStateSavedEvent;
use LMS3\Lms3scormplayer\Event\LearnerStateSavedEvent;
use LMS3\Lms3scormplayer\Event\PackageCompletedEvent;
use LMS3\Lms3scormplayer\Service\GuestStateCodec;
use LMS3\Lms3scormplayer\Service\SaveRequestGuard;
use LMS3\Lms3scormplayer\Service\ScormPackageService;
use LMS3\Lms3scormplayer\Service\ScormPlayerService;
use LMS3\Lms3scormplayer\Tracking\GuestSave;
use LMS3\Lms3scormplayer\Tracking\ReportedResult;
use LMS3\Lms3scormplayer\Tracking\VisitTime;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;
use TYPO3\CMS\Extbase\Mvc\RequestInterface;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * @author (c) 2026 Stefan Ramaker <sramaker@learntube.de>
 */
class ScormPlayerController extends ActionController
{
    private const COOKIE_PREFIX = 'scp_gid_';

    private int $cookieExpiryDays = 30;
    private ScormPackageService $scormPackageService;
    private ScormPlayerService $scormPlayerService;
    private SaveRequestGuard $saveRequestGuard;
    private array $queryParams;

    public function __construct(
        ScormPackageService $scormPackageService,
        ScormPlayerService $scormPlayerService,
        SaveRequestGuard $saveRequestGuard
    ) {
        $this->scormPackageService = $scormPackageService;
        $this->scormPlayerService = $scormPlayerService;
        $this->saveRequestGuard = $saveRequestGuard;
    }

    public function processRequest(RequestInterface $request): ResponseInterface
    {
        $this->queryParams = $request->getQueryParams();
        return parent::processRequest($request);
    }

    public function showAction(): ResponseInterface
    {
        $runtimeMode = $this->settings['runtimemode'] ?? '';
        $feUser = $this->scormPackageService->queryCurrentUser();
        // "All visitors": a logged-in learner as in the mode for learners, everyone else as a guest
        if ($runtimeMode === 'all') {
            $runtimeMode = $feUser !== [] ? 'fe' : 'nonfe';
        }

        // What Partials/Scorm/JavaScript.html prints into the script of the page: complete JavaScript literals
        $this->view->assign('javascript', [
            'lmsCommitUrl' => $this->javaScriptString(''),
            'lessonLocation' => $this->javaScriptString(''),
            'suspendData' => $this->javaScriptString(''),
            'guestStorageKey' => $this->javaScriptString(''),
            'guestSaves' => 'false',
        ]);

        // Height of the frame: the element's setting (1024 pixels without one), and whether it follows the
        // height of the module (Partials/Scorm/JavaScript.html). Display: '' in the content column, 'wide' across
        // the whole window, 'overlay' over the whole window after a button (the frame fills it, no height)
        $height = (int)($this->settings['frameHeight'] ?? 0);
        $display = in_array($this->settings['display'] ?? '', ['wide', 'overlay'], true) ? $this->settings['display'] : '';
        $this->view->assign('frame', [
            'height' => $height >= 200 && $height <= 3000 ? $height : 1024,
            'fitContent' => $display !== 'overlay' && (bool)(int)($this->settings['fitContent'] ?? 0),
            'display' => $display,
        ]);

        // Shown instead of the player: "login" a player for learners and nobody is logged in, "package" the
        // package cannot be shown (also an element whose mode was never chosen)
        $this->view->assign('unavailable', $runtimeMode === 'fe' ? 'login' : 'package');

        if ((!empty($feUser) && $runtimeMode == 'fe') || $runtimeMode == 'nonfe') {
            // Query current package
            $packageId = intval($this->settings['scrompackage']);
            $package = $this->scormPackageService->queryPackageById($packageId);
            // the place in the module is kept per language version: the files of two languages need not match
            $stateUid = (int)($package['extract_uid'] ?? $package['uid'] ?? 0);
            $zipFile =  Environment::getPublicPath()  . '/fileadmin' . ($package['identifier'] ?? '');
            $packageName = basename($zipFile, '.zip');
            $extractPath = $this->scormPlayerService->getExtractPath($package, $this->settings);

            // The record was deleted or has no ZIP, or the ZIP is gone and was never unpacked: a message
            // instead of a frame that points nowhere
            if (
                $package === []
                || (string)($package['identifier'] ?? '') === ''
                || (!is_file($zipFile) && !is_dir($extractPath))
            ) {
                GeneralUtility::makeInstance(LogManager::class)->getLogger(self::class)->warning(
                    'The SCORM package {package} of a player on page {page} cannot be shown: the record or'
                    . ' its ZIP file is missing.',
                    [
                        'package' => $packageId,
                        'page' => (int)($this->request->getAttribute('frontend.page.information')?->getId() ?? 0),
                    ]
                );
                $this->view->assign('unavailable', 'package');

                return $this->htmlResponse();
            }

            // If extract path doesn't exist then create dir (recursive)
            $scormDir = Environment::getPublicPath()
                . '/'
                . $this->settings['extractedScormPackagesPath'];
            $webScormDir = $this->scormPlayerService->getIframeDomain($this->settings)
                . $this->settings['extractedScormPackagesPath']
                . '/' . (int)($package['extract_uid'] ?? $package['uid']) . "_$packageName/";
            if (!file_exists($scormDir)) {
                mkdir($scormDir, 0777, true);
            }

            // Extract package
            $this->scormPlayerService->unpack($zipFile, $extractPath);

            // Resolve start file
            $version2004 = false;
            $startFile = $this->scormPlayerService->resolveStartFile($extractPath, $webScormDir, $version2004);

            $lastLessonLocation = '';
            $suspendData = '';
            $completedBefore = false;

            // Determine Runtime Mode
            switch ($runtimeMode) {
                case 'nonfe':
                    $guestToken = $stateUid * 1000;
                    $cookieLastLessions = self::COOKIE_PREFIX . $guestToken . '_ld';
                    $cookieSuspendData = self::COOKIE_PREFIX . $guestToken . '_sd';
                    // The cookies are input of the visitor: read by GuestStateCodec, never by unserialize()
                    $lessonLocations = GuestStateCodec::decodeLocations($_COOKIE[$cookieLastLessions] ?? null);
                    if ($lessonLocations !== []) {
                        $lastLessonLocation = end($lessonLocations);
                    }
                    $suspendData = GuestStateCodec::decodeSuspendData($_COOKIE[$cookieSuspendData] ?? null);
                    break;
                case 'fe':
                    $userPackage = $this->scormPackageService->queryUserPackage($stateUid);
                    // completed before (in this or, for a translation, another language): the link to go on
                    // is there at once
                    $completedBefore = (int)($userPackage['completed'] ?? 0) === 1
                        || ($stateUid !== (int)$package['uid']
                            && (int)($this->scormPackageService->queryUserPackage((int)$package['uid'])['completed'] ?? 0) === 1);
                    $this->view->assign('completed', $completedBefore);
                    if (!empty($userPackage)) {
                        $lessonLocations = $this->storedLessonLocations($userPackage['lesson_locations']);
                        if ($lessonLocations !== []) {
                            $lastLessonLocation = end($lessonLocations);
                        }

                        if (!empty($userPackage['suspend_data'])) {
                            $storedSuspendData = $this->unserializeStored($userPackage['suspend_data']);
                            $suspendData = is_scalar($storedSuspendData) ? (string)$storedSuspendData : '';
                        }
                    } else {
                        $detectedDecoder = $this->scormPlayerService->detectDecoder($extractPath);
                        $this->scormPackageService->createUserPackage(
                            $stateUid,
                            serialize([]),
                            '',
                            false,
                            0.0,
                            $detectedDecoder ?? ''
                        );
                    }
                    break;
                default:
                    break;
            }

            // a saved place of a module not completed yet: the button of the full screen display says "continue"
            $this->view->assign('resume', !$completedBefore && ($lastLessonLocation !== '' || $suspendData !== ''));

            // Prevent browser cache
            $startFile = $startFile . '?token=' . time() . '-' . mt_rand(1111, 9999);

            // Generate link for sending AJAX request
            $cObj = GeneralUtility::makeInstance(ContentObjectRenderer::class);
            $cObj->setRequest($this->request);
            $pageId = (int)($this->request->getAttribute('frontend.page.information')?->getId() ?? 0);
            $conf = [
                'parameter' => $pageId,
                // the token: this page shows this package in this mode, see SaveRequestGuard
                'additionalParams' => '&type=1776776' . '&package=' . $package['uid'] .  '&rtm=' . $runtimeMode
                    . '&' . SaveRequestGuard::TOKEN_PARAMETER . '='
                    . $this->saveRequestGuard->token($pageId, (int)$package['uid'], (string)$runtimeMode),
                'useCashHash' => true,
                'returnLast' => 'url',
                'forceAbsoluteUrl' => false
            ];
            $lmsCommitUrl = $cObj->typolink_URL($conf);

            $this->view->assign('package', [
                'uid' => $package['uid'],
                'name' => $package['name'],
                'lmsCommitUrl' => $lmsCommitUrl,
                'startFile' => $startFile,
                'version2004' => $version2004
            ]);

            $this->view->assign('user', $feUser);

            $this->view->assign('userscorm', [
                'lessonLocation' => $lastLessonLocation,
                'suspendData' => $suspendData
            ]);

            $this->view->assign('unavailable', '');
            $this->view->assign('javascript', [
                'lmsCommitUrl' => $this->javaScriptString($lmsCommitUrl),
                'lessonLocation' => $this->javaScriptString($lastLessonLocation),
                'suspendData' => $this->javaScriptString($suspendData),
                // a guest's place in the module is kept in the browser, under this name
                'guestStorageKey' => $this->javaScriptString(
                    $runtimeMode === 'nonfe' ? 'lms3scormplayer.guest.' . $stateUid : ''
                ),
                // the browser of a guest sends its saves only when an extension wants them
                'guestSaves' => $runtimeMode === 'nonfe' && $this->areGuestSavesWanted((int)$package['uid'], $pageId)
                    ? 'true'
                    : 'false',
            ]);
        }

        return $this->htmlResponse();
    }

    public function ajaxAction(): ResponseInterface
    {
        $feUser = $this->scormPackageService->queryCurrentUser();
        $lessonLocation = '';
        $lessonLocations = [];
        $suspendData = '';
        $completed = false;
        $data = [];

        $payloadData = json_decode((string)$this->request->getBody(), true);
        $refusal = $this->refuseSaveRequest($payloadData, $feUser);
        if ($refusal !== null) {
            return $refusal;
        }
        // SCORM 1.2 sends its values in "core"; anything else under that name is not a list of values
        if (!is_array($payloadData['cmi']['core'] ?? [])) {
            unset($payloadData['cmi']['core']);
        }

        if (array_key_exists('cmi', $payloadData)) {
            // Get "Lesson Location"
            if (array_key_exists('location', $payloadData['cmi'])) {
                $lessonLocation = $payloadData['cmi']['location'];
            } elseif (
                array_key_exists('core', $payloadData['cmi'])
                && array_key_exists('lesson_location', $payloadData['cmi']['core'])
            ) {
                $lessonLocation = $payloadData['cmi']['core']['lesson_location'];
            }
            $lessonLocation = is_scalar($lessonLocation) ? (string)$lessonLocation : '';

            // Get "Lesson Suspend Data"
            if (
                array_key_exists('suspend_data', $payloadData['cmi'])
                && !empty($payloadData['cmi']['suspend_data'])
                && is_scalar($payloadData['cmi']['suspend_data'])
            ) {
                $suspendData = serialize($payloadData['cmi']['suspend_data']);
            }

            // Get "Lesson Complete Status"
            if (
                (
                    array_key_exists('completion_status', $payloadData['cmi'])
                    && in_array($payloadData['cmi']['completion_status'], ['completed', 'passed'], true)
                ) || (
                    array_key_exists('core', $payloadData['cmi'])
                    && array_key_exists('lesson_status', $payloadData['cmi']['core'])
                    && in_array($payloadData['cmi']['core']['lesson_status'], ['completed', 'passed'], true)
                )
            ) {
                $completed = true;
            }

            // The package itself reports the course as completed: SCORM 2004
            // completion_status, or a SCORM 1.2 lesson_status the package set
            // (not the runtime's fallback, see Partials/Scorm/Scorm12.html)
            $reportedCompleted = (
                in_array($payloadData['cmi']['completion_status'] ?? '', ['completed', 'passed'], true)
                || (
                    in_array($payloadData['cmi']['core']['lesson_status'] ?? '', ['completed', 'passed'], true)
                    && $this->request->getHeaderLine('X-LMS3-Status-Set-By-Module') === '1'
                )
            );
            // Nothing reported yet in this session (e.g. a revisit, before the
            // package has set its status again)
            $nothingReported = in_array(
                $payloadData['cmi']['completion_status'] ?? $payloadData['cmi']['core']['lesson_status'] ?? '',
                ['', 'not attempted', 'unknown'],
                true
            );

            $explicitlyIncomplete = false;
            if (
                (
                    array_key_exists('completion_status', $payloadData['cmi'])
                    && in_array($payloadData['cmi']['completion_status'], ['incomplete', 'failed'], true)
                ) || (
                    array_key_exists('core', $payloadData['cmi'])
                    && array_key_exists('lesson_status', $payloadData['cmi']['core'])
                    && in_array($payloadData['cmi']['core']['lesson_status'], ['incomplete', 'failed'], true)
                )
            ) {
                $explicitlyIncomplete = true;
            }

            // Handle current package
            $runtimeMode = $this->queryParams['rtm'];
            $packageId = (int) $this->queryParams['package'];
            $currentPackage = $packageId > 0 ? $this->scormPackageService->queryPackageById($packageId) : [];
            if ($currentPackage === []) {
                return $this->refusedSave(404, 'The package does not exist');
            }
            // the default language record holds what all languages share (completed, progress), the record of the
            // played language version holds the place in the module
            $defaultUid = (int)($currentPackage['uid'] ?? $packageId);
            $stateUid = (int)($currentPackage['extract_uid'] ?? $packageId);
            // A guest whose browser keeps the state itself (local storage) sends a save only when an extension
            // wants the saves of guests: the state is not stored here, the save is announced
            if ($runtimeMode === 'nonfe') {
                $this->announceGuestSave($payloadData['cmi'], $currentPackage, $defaultUid, $stateUid);
            }
            $guestStateInBrowser = $runtimeMode === 'nonfe'
                && $this->request->getHeaderLine('X-LMS3-Guest-Storage') === 'local';
            // A guest keeps only the place in the module (cookies). The save of a learner also carries status,
            // score and time, which a package without suspend data reports as well.
            if ($packageId > 0 && ((!empty($suspendData) && !$guestStateInBrowser) || $runtimeMode === 'fe')) {
                // Determine Runtime Mode
                switch ($runtimeMode) {
                    case 'nonfe':
                        $expiry = time() + (86400 * $this->cookieExpiryDays);
                        $guestToken = $stateUid * 1000;
                        $cookieLastLessions = self::COOKIE_PREFIX . $guestToken . '_ld';
                        $cookieSuspendData = self::COOKIE_PREFIX . $guestToken . '_sd';
                        if (!isset($_COOKIE[$cookieLastLessions])) {
                            $lessonLocations[] = $lessonLocation;
                        } else {
                            // The cookies are input of the visitor: read by GuestStateCodec, never by unserialize()
                            $lessonLocations = GuestStateCodec::decodeLocations($_COOKIE[$cookieLastLessions]);
                            if (!empty($lessonLocation)) {
                                if (!in_array($lessonLocation, $lessonLocations)) {
                                    $lessonLocations[] = $lessonLocation;
                                }
                            }
                        }

                        $guestSuspendData = $payloadData['cmi']['suspend_data'] ?? '';
                        $guestSuspendData = is_scalar($guestSuspendData) ? (string)$guestSuspendData : '';
                        $cookieOptions = [
                            'expires' => $expiry,
                            'path' => '/',
                            'secure' => (bool)$this->request->getAttribute('normalizedParams')?->isHttps(),
                            // only this controller reads the two cookies
                            'httponly' => true,
                            'samesite' => 'Lax',
                        ];
                        setcookie(
                            $cookieLastLessions,
                            GuestStateCodec::encodeLocations($lessonLocations),
                            $cookieOptions
                        );
                        setcookie(
                            $cookieSuspendData,
                            GuestStateCodec::encodeSuspendData($guestSuspendData),
                            $cookieOptions
                        );

                        break;
                    case 'fe':
                        if (!empty($feUser)) {
                            $progress = 0.0;

                            $rawSuspendData = $payloadData['cmi']['suspend_data'] ?? '';
                            $rawSuspendData = is_scalar($rawSuspendData) ? (string)$rawSuspendData : '';
                            $detectedDecoder = null;
                            $cachedDecoder = null;
                            // status and score as the package reports them, see ReportedResult
                            $result = ReportedResult::fromCmi(
                                $payloadData['cmi'],
                                $this->request->getHeaderLine('X-LMS3-Status-Set-By-Module') === '1'
                            );

                            $userScormPackage = $this->scormPackageService->queryUserPackage($stateUid);
                            $userPackageCount = $userScormPackage === [] ? 0 : 1;
                            $wasCompleted = (int)($userScormPackage['completed'] ?? 0) === 1;
                            // an older save of this visit that arrives after a newer one changes nothing
                            if (VisitTime::isOutdated($userScormPackage, $this->visitOfSave(), $this->numberOfSave())) {
                                break;
                            }
                            $stored = true;
                            if ($userPackageCount > 0) {
                                $cachedDecoder = $userScormPackage['progress_decoder'] ?? null;
                                $progress = (float)$userScormPackage['progress'];
                            }

                            $decodedProgress = $this->scormPlayerService->decodeSuspendData(
                                $rawSuspendData,
                                $detectedDecoder,
                                $cachedDecoder,
                                $this->scormPlayerService->getExtractPath(
                                    $this->scormPackageService->queryPackageById($packageId),
                                    $this->settings
                                )
                            );

                            if ($decodedProgress !== null) {
                                $progress = (float)$decodedProgress;
                            } elseif (
                                isset($payloadData['cmi']['progress_measure'])
                                && is_numeric($payloadData['cmi']['progress_measure'])
                                && (float)$payloadData['cmi']['progress_measure'] >= 0
                            ) {
                                $progress = (float)$payloadData['cmi']['progress_measure'] * 100.0;
                            }

                            $progressIdentified = (
                                $decodedProgress !== null
                                || (
                                    isset($payloadData['cmi']['progress_measure'])
                                    && is_numeric($payloadData['cmi']['progress_measure'])
                                    && (float)$payloadData['cmi']['progress_measure'] >= 0
                                )
                                || !empty($cachedDecoder)
                                || !empty($detectedDecoder)
                            );

                            // The page count only fills the progress bar until the package
                            // reports completion itself: decoders count every page, also
                            // alternative branches and closing pages a package does not
                            // require (e.g. VIWIS packages end at 96.55 %)
                            if ($progressIdentified) {
                                $completed = ($progress >= 100.0) || $reportedCompleted;
                            }

                            // A commit that reports nothing does not take a completion back
                            if ($nothingReported && (int)($userScormPackage['completed'] ?? 0) === 1) {
                                $completed = true;
                            }

                            // The default language record also carries what was reached in the other languages:
                            // a module that starts from the beginning here must not take that back
                            if ($stateUid === $defaultUid && $this->scormPackageService->hasTranslations($defaultUid)) {
                                $completed = $completed || (int)($userScormPackage['completed'] ?? 0) === 1;
                                $progress = max($progress, (float)($userScormPackage['progress'] ?? 0));
                            }

                            if ($completed === true) {
                                $progress = 100.0;
                            }

                            if ($userPackageCount == 0) {
                                if (!empty($lessonLocation)) {
                                    $lessonLocations[] = $lessonLocation;
                                }
                                $this->scormPackageService->createUserPackage(
                                    $stateUid,
                                    serialize($lessonLocations),
                                    $suspendData,
                                    $completed,
                                    $progress,
                                    $detectedDecoder ?? ''
                                );
                                $userScormPackage = $this->scormPackageService->queryUserPackage($stateUid);
                                $tracking = $userScormPackage !== [] ? $this->trackingFields($userScormPackage, $result) : [];
                                if ($tracking !== []) {
                                    $this->saveLearnerRow($userScormPackage, [], $tracking);
                                }
                            } else {
                                $lessonLocations = $this->storedLessonLocations($userScormPackage['lesson_locations']);
                                if (!empty($lessonLocation)) {
                                    if (!in_array($lessonLocation, $lessonLocations)) {
                                        $lessonLocations[] = $lessonLocation;
                                    }
                                    $this->scormPackageService->setProperty(
                                        $userScormPackage['uid'],
                                        'lesson_locations',
                                        serialize($lessonLocations)
                                    );
                                }
                                // the time of the completion: set when the package becomes completed, gone when a
                                // commit takes the completion back
                                if ($completed === true && (int)($userScormPackage['completed'] ?? 0) !== 1) {
                                    $this->scormPackageService->markCompleted((int)$userScormPackage['uid']);
                                } elseif ($completed !== true && (int)($userScormPackage['completed_at'] ?? 0) > 0) {
                                    $this->scormPackageService->setProperty((int)$userScormPackage['uid'], 'completed_at', 0);
                                }
                                // What every save writes, with one statement: completion and progress, the state of
                                // the module when the save carries one, and status, score and time spent
                                $tracking = $this->trackingFields($userScormPackage, $result);
                                $stored = $this->saveLearnerRow(
                                    $userScormPackage,
                                    ['completed' => $completed, 'progress' => $progress]
                                        + ($suspendData !== '' ? ['suspend_data' => $suspendData] : []),
                                    $tracking
                                );
                                if (!empty($detectedDecoder) && empty($cachedDecoder)) {
                                    $this->scormPackageService->setProperty(
                                        $userScormPackage['uid'],
                                        'progress_decoder',
                                        $detectedDecoder
                                    );
                                }
                            }

                            if ($stateUid !== $defaultUid) {
                                $this->scormPackageService->shareProgress($defaultUid, $completed, $progress);
                            }

                            if (!$stored) {
                                break;
                            }
                            $this->eventDispatcher->dispatch(new LearnerStateSavedEvent(
                                (int)$feUser['uid'],
                                $defaultUid,
                                $stateUid,
                                (int)($this->request->getAttribute('frontend.page.information')?->getId() ?? 0),
                                $payloadData['cmi'],
                                $result,
                                $completed === true,
                                (float)$progress,
                                (int)($tracking['time_spent'] ?? $userScormPackage['time_spent'] ?? 0),
                                $this->visitOfSave(),
                                max(0, (int)$this->request->getHeaderLine('X-LMS3-Visit-Seconds')),
                                $progressIdentified,
                                $this->numberOfSave(),
                                $this->isResumedVisit()
                            ));
                            if ($completed === true && !$wasCompleted) {
                                $this->eventDispatcher->dispatch(new PackageCompletedEvent(
                                    (int)$feUser['uid'],
                                    $defaultUid,
                                    $stateUid,
                                    $this->now()
                                ));
                            }
                        }
                        break;
                    default:
                        break;
                }
            }

            $data = [
                'learner_id' => $runtimeMode === 'fe' ? $feUser['uid'] : 0,
                'learner_name' => $runtimeMode === 'fe' ? $feUser['first_name'] . ' ' . $feUser['last_name'] : '',
                'lesson_location' => $lessonLocation,
                'cmi' => $payloadData['cmi']
            ];
        }

        $json = json_encode($data, JSON_THROW_ON_ERROR);
        return $this->jsonResponse((string)$json);
    }

    /**
     * Does an extension want the saves of guests for this package (AnnounceGuestSavesEvent)?
     */
    private function areGuestSavesWanted(int $packageUid, int $pageUid): bool
    {
        $event = new AnnounceGuestSavesEvent($packageUid, $pageUid);
        $this->eventDispatcher->dispatch($event);

        return $event->isAnnounced();
    }

    /**
     * A save of a guest, announced as a GuestStateSavedEvent when an extension wants it. Nothing is stored.
     * A save without the identifier of a guest is no save to announce: a page from before this version, or a
     * player whose browser was not asked to send the saves.
     *
     * @param array<string, mixed> $cmi
     * @param array<string, mixed> $package the package record of the save
     */
    private function announceGuestSave(array $cmi, array $package, int $defaultUid, int $stateUid): void
    {
        $guest = GuestSave::guest($this->request->getHeaderLine('X-LMS3-Guest'));
        $pageUid = (int)($this->request->getAttribute('frontend.page.information')?->getId() ?? 0);
        if ($guest === '' || !$this->areGuestSavesWanted($defaultUid, $pageUid)) {
            return;
        }
        $statusSetByModule = $this->request->getHeaderLine('X-LMS3-Status-Set-By-Module') === '1';
        $suspendData = is_scalar($cmi['suspend_data'] ?? null) ? (string)$cmi['suspend_data'] : '';
        $extractPath = $this->scormPlayerService->getExtractPath($package, $this->settings);
        // a guest has no row that remembers the decoder of the package: it is found from the files
        $decoder = $this->scormPlayerService->detectDecoder($extractPath);
        $detected = null;
        $decoded = $this->scormPlayerService->decodeSuspendData($suspendData, $detected, $decoder, $extractPath);
        $verdict = GuestSave::verdict($cmi, $statusSetByModule, $decoded, $decoder !== null || $detected !== null);

        $this->eventDispatcher->dispatch(new GuestStateSavedEvent(
            $guest,
            $defaultUid,
            $stateUid,
            $pageUid,
            $cmi,
            ReportedResult::fromCmi($cmi, $statusSetByModule),
            $verdict['completed'],
            $verdict['statusReported'],
            $verdict['progress'],
            $verdict['progressKnown'],
            $this->visitOfSave(),
            max(0, (int)$this->request->getHeaderLine('X-LMS3-Visit-Seconds')),
            $this->numberOfSave(),
            $this->isResumedVisit()
        ));
    }

    /**
     * The browser says whether the package was handed a saved state at the start of the visit
     */
    private function isResumedVisit(): bool
    {
        return $this->request->getHeaderLine('X-LMS3-Resumed') !== '0';
    }

    /**
     * The answer to a save request the player does not act on, null for a request it accepts:
     * a POST with the values of the SCORM runtime, for a package and a mode this page shows
     * (SaveRequestGuard), in the mode for learners only with a login.
     *
     * @param array<string, mixed> $feUser
     */
    private function refuseSaveRequest(mixed $payloadData, array $feUser): ?ResponseInterface
    {
        if (
            $this->request->getMethod() !== 'POST'
            || !is_array($payloadData)
            || !is_array($payloadData['cmi'] ?? null)
        ) {
            return $this->refusedSave(400, 'Not a save request of the SCORM player');
        }

        $runtimeMode = $this->queryParams['rtm'] ?? '';
        $token = $this->queryParams[SaveRequestGuard::TOKEN_PARAMETER] ?? '';
        $allowed = $this->saveRequestGuard->isAllowed(
            (int)($this->request->getAttribute('frontend.page.information')?->getId() ?? 0),
            is_scalar($this->queryParams['package'] ?? null) ? (int)$this->queryParams['package'] : 0,
            is_string($runtimeMode) ? $runtimeMode : '',
            is_string($token) ? $token : ''
        );
        if (!$allowed) {
            return $this->refusedSave(403, 'This page does not show the package in this mode');
        }
        if ($runtimeMode === 'fe' && $feUser === []) {
            return $this->refusedSave(403, 'Not logged in');
        }

        return null;
    }

    /**
     * The SCORM runtime reads an answer other than 200 as a failed save
     */
    private function refusedSave(int $status, string $reason): ResponseInterface
    {
        return $this->jsonResponse((string)json_encode(['error' => $reason]))->withStatus($status);
    }

    /**
     * Status, score and time spent of a save as columns of the learner's row
     *
     * @param array<string, mixed> $row the learner's row as it is stored
     * @return array<string, int|float|string>
     */
    private function trackingFields(array $row, ReportedResult $result): array
    {
        return $result->fieldsFor($row)
            + VisitTime::fieldsFor(
                $row,
                $this->visitOfSave(),
                (int)$this->request->getHeaderLine('X-LMS3-Visit-Seconds'),
                $this->numberOfSave()
            )
            + ['last_access' => $this->now()];
    }

    /**
     * The visit of the page a save belongs to and its number within the visit, as the player in the
     * browser sends them (Partials/Scorm/JavaScript.html)
     */
    private function visitOfSave(): string
    {
        return VisitTime::name($this->request->getHeaderLine('X-LMS3-Visit'));
    }

    private function numberOfSave(): int
    {
        return max(0, (int)$this->request->getHeaderLine('X-LMS3-Save'));
    }

    /**
     * Writes a save to the learner's row with one statement. A database that does not have the columns
     * for status, score and time yet (an update without the database compare) still gets the state.
     *
     * @param array<string, mixed> $row
     * @param array<string, bool|int|float|string|null> $state
     * @param array<string, int|float|string> $tracking
     * @return bool false: a newer save of the same visit was stored meanwhile, the row stays as it is
     */
    private function saveLearnerRow(array $row, array $state, array $tracking): bool
    {
        $visit = $this->visitOfSave();
        $number = $this->numberOfSave();
        try {
            return $this->scormPackageService->updateUserPackage(
                (int)$row['uid'],
                $state + $tracking,
                $visit !== '' && $number > 0 ? ['visit' => $visit, 'save' => $number] : null
            );
        } catch (DatabaseException $exception) {
            GeneralUtility::makeInstance(LogManager::class)->getLogger(self::class)->error(
                'Status, score and time of a SCORM package were not saved. Is the database up to date'
                . ' (Analyze Database Structure)? {message}',
                ['message' => $exception->getMessage()]
            );
            $this->scormPackageService->updateUserPackage((int)$row['uid'], $state);

            return true;
        }
    }

    private function now(): int
    {
        return (int)GeneralUtility::makeInstance(Context::class)->getPropertyFromAspect('date', 'timestamp');
    }

    /**
     * A value as a JavaScript string literal with its quotes, for an inline script:
     * no character of it can end the literal or the script element.
     */
    private function javaScriptString(mixed $value): string
    {
        return (string)json_encode(
            is_scalar($value) ? (string)$value : '',
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE
        );
    }

    /**
     * Value of a column this controller wrote with serialize(): scalars and
     * arrays only, so no class is ever instantiated when reading it back.
     */
    private function unserializeStored(mixed $stored): mixed
    {
        if (!is_string($stored) || $stored === '') {
            return false;
        }

        return @unserialize($stored, ['allowed_classes' => false]);
    }

    /**
     * @return array<int|string, mixed>
     */
    private function storedLessonLocations(mixed $stored): array
    {
        $lessonLocations = $this->unserializeStored($stored);

        return is_array($lessonLocations) ? $lessonLocations : [];
    }
}
