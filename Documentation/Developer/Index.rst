:navigation-title: For developers

..  include:: /Includes.rst.txt

..  _developer:

==============
For developers
==============

..  contents:: On this page
    :local:

..  _developer-events:

Events
======

The player dispatches four PSR-14 events:

*   `LearnerStateSavedEvent` and `PackageCompletedEvent` for logged-in
    learners (mode `fe`, and mode `all` for a visitor who is logged in),
    after the save was stored. A save that was refused, or that arrived
    after a newer save of the same visit, dispatches nothing.
*   `AnnounceGuestSavesEvent` and `GuestStateSavedEvent` for guests (mode
    `nonfe`, and mode `all` for a visitor who is not logged in). The player
    stores nothing
    for a guest. Only when a listener asks for them does the browser of a
    guest send its saves, and the player hands each one on, see
    :ref:`The saves of guests <developer-events-guests>`.

..  _developer-events-state-saved:

LearnerStateSavedEvent
----------------------

:php:`\LMS3\Lms3scormplayer\Event\LearnerStateSavedEvent` is dispatched with
every stored save of a learner. Use it to keep more than the player keeps,
for example the answers to the questions of a package (`cmi.interactions`).

..  t3-field-list-table::
    :header-rows: 1

    -   :Method: Method
        :Returns: Returns

    -   :Method: `getUserUid(): int`
        :Returns: The uid of the frontend user.

    -   :Method: `getPackageUid(): int`
        :Returns: The uid of the package record of the default language.

    -   :Method: `getPlayedPackageUid(): int`
        :Returns:
            The uid of the package record of the language version the
            learner plays. The learner's row belongs to this record. It is
            the same as `getPackageUid()` for a package without
            translations.

    -   :Method: `getPageUid(): int`
        :Returns: The uid of the page with the player.

    -   :Method: `getCmi(): array`
        :Returns:
            The values of the SCORM runtime as the browser sent them. A
            SCORM 1.2 package sends its values under the key `core`
            (`$cmi['core']['lesson_status']`), a SCORM 2004 package sends
            them flat (`$cmi['completion_status']`).

    -   :Method: `getResult(): ReportedResult`
        :Returns:
            Status and score of this save, in one form for SCORM 1.2 and
            SCORM 2004, see below.

    -   :Method: `isCompleted(): bool`
        :Returns: The player counts the package as completed after this save.

    -   :Method: `getProgress(): float`
        :Returns: The progress in percent after this save.

    -   :Method: `getTimeSpent(): int`
        :Returns:
            The seconds the learner spent with the package so far, all
            visits together.

    -   :Method: `getVisit(): string`
        :Returns:
            The name of the visit this save belongs to. The player in the
            browser gives every opening of the page with the package a
            name, the same for all saves of that visit. It is empty when
            the browser sent none.

    -   :Method: `getVisitSeconds(): int`
        :Returns:
            The seconds the page was in front during this visit, as the
            browser counted them until this save.

    -   :Method: `isProgressKnown(): bool`
        :Returns:
            Whether the progress is a measured one: a progress decoder
            read it, or the package reported `cmi.progress_measure`. When
            it is `false`, the progress only says not completed (0) or
            completed (100).

    -   :Method: `getSaveNumber(): int`
        :Returns:
            The number of this save within its visit, as the browser
            counted it, from 1. 0 when the browser sent none. The player
            dispatches no event for a save that is older than one it
            stored, so the numbers of one visit only go up.

    -   :Method: `isResumed(): bool`
        :Returns:
            Whether the package was handed a saved place or saved suspend
            data when this visit started: `true` when it could go on where
            the learner left it, `false` when it started from the
            beginning. A browser that does not say (header
            `X-LMS3-Resumed` missing) counts as `true`.

`isResumed()` says what the player handed to the package, not what the
package did with it. A package that asks the learner whether to go on and
starts again on a "no" still counts as resumed.

:php:`\LMS3\Lms3scormplayer\Tracking\ReportedResult` has six public,
read-only properties. Each is `null` when the package did not report the
value with this save:

..  t3-field-list-table::
    :header-rows: 1

    -   :Property: Property
        :Value: Value

    -   :Property: `completionStatus`
        :Value: `completed`, `incomplete` or `not attempted`

    -   :Property: `successStatus`
        :Value: `passed` or `failed`

    -   :Property: `scoreRaw`
        :Value: The score, as a float

    -   :Property: `scoreMin`, `scoreMax`
        :Value: The lowest and the highest possible score

    -   :Property: `scoreScaled`
        :Value: The score between -1 and 1

The class has a constant for each status value (`COMPLETED`, `INCOMPLETE`,
`NOT_ATTEMPTED`, `PASSED`, `FAILED`). `hasValues()` tells whether the save
reported a status or a score at all.

..  _developer-events-package-completed:

PackageCompletedEvent
---------------------

:php:`\LMS3\Lms3scormplayer\Event\PackageCompletedEvent` is dispatched with
the save that makes a package completed: the learner's row was not completed
before this save and is completed after it. It follows the
`LearnerStateSavedEvent` of the same save.

..  t3-field-list-table::
    :header-rows: 1

    -   :Method: Method
        :Returns: Returns

    -   :Method: `getUserUid(): int`
        :Returns: The uid of the frontend user.

    -   :Method: `getPackageUid(): int`
        :Returns: The uid of the package record of the default language.

    -   :Method: `getPlayedPackageUid(): int`
        :Returns:
            The uid of the package record of the language version the
            learner played.

    -   :Method: `getCompletedAt(): int`
        :Returns: The time of the completion, as a Unix timestamp.

A learner has one row for each language version of a package. A learner who
completes a second language version gets the event again, with another
`getPlayedPackageUid()`. The event also comes again when a save took the
completion back and a later save completes the package once more.

..  _developer-events-guests:

The saves of guests
-------------------

The state of a guest stays in the browser (see
:ref:`Guests <administration-guests>`), and by default the browser sends
nothing to the server. An extension that wants the saves of guests, for
example to count them in a report, asks for them with
`AnnounceGuestSavesEvent` and receives them with `GuestStateSavedEvent`.
Without such a listener the player behaves as before.

#.  When a player is shown to a guest (mode `nonfe`, or mode `all` for a
    visitor who is not logged in), the player dispatches
    `AnnounceGuestSavesEvent`. A listener that wants the saves calls
    `announce()`. The answer is printed into the page as
    `javascript.guestSaves`.
#.  The browser then sends every save to the server, with a random
    identifier for the guest (header `X-LMS3-Guest`). The browser keeps this
    identifier with the state of the package, so the same browser sends the
    same identifier for the same package on the next visit.
#.  For each such save the player dispatches `AnnounceGuestSavesEvent`
    again. Only when a listener still calls `announce()` does it dispatch
    `GuestStateSavedEvent`. A save without a valid identifier dispatches
    nothing.

The answer to the first event is part of the page. A page in the page cache
keeps the answer it was made with: after a listener changes its mind, clear
the page caches.

..  _developer-events-announce-guest-saves:

AnnounceGuestSavesEvent
~~~~~~~~~~~~~~~~~~~~~~~

:php:`\LMS3\Lms3scormplayer\Event\AnnounceGuestSavesEvent` is dispatched
when a player is shown to a guest, and again for every save of a guest.

..  t3-field-list-table::
    :header-rows: 1

    -   :Method: Method
        :Returns: Returns

    -   :Method: `getPackageUid(): int`
        :Returns: The uid of the package record of the default language.

    -   :Method: `getPageUid(): int`
        :Returns: The uid of the page with the player.

    -   :Method: `announce(): void`
        :Returns: Asks for the saves of guests of this package on this page.

    -   :Method: `isAnnounced(): bool`
        :Returns: Whether a listener called `announce()`.

..  _developer-events-guest-state-saved:

GuestStateSavedEvent
~~~~~~~~~~~~~~~~~~~~

:php:`\LMS3\Lms3scormplayer\Event\GuestStateSavedEvent` is dispatched for
every save of a guest that a listener asked for. The player stores nothing
of it. Its methods are those of `LearnerStateSavedEvent`, with the guest in
place of the frontend user and without `getTimeSpent()`:

..  t3-field-list-table::
    :header-rows: 1

    -   :Method: Method
        :Returns: Returns

    -   :Method: `getGuest(): string`
        :Returns:
            The identifier of the guest as the browser sent it: 16 to 32
            letters and digits. The browser of the player makes 32.

    -   :Method: `getPackageUid(): int`, `getPlayedPackageUid(): int`, `getPageUid(): int`
        :Returns: As in `LearnerStateSavedEvent`.

    -   :Method: `getCmi(): array`, `getResult(): ReportedResult`
        :Returns: As in `LearnerStateSavedEvent`.

    -   :Method: `isCompleted(): bool`
        :Returns:
            The package is completed after this save, by the rules below.
            A save that reports no status says `false`.

    -   :Method: `isStatusReported(): bool`
        :Returns:
            Whether this save reports a status at all. A package that was
            opened again often reports nothing until the learner gets on.

    -   :Method: `getProgress(): float`, `isProgressKnown(): bool`
        :Returns: As in `LearnerStateSavedEvent`, by the rules below.

    -   :Method: `getVisit(): string`, `getVisitSeconds(): int`
        :Returns:
            As in `LearnerStateSavedEvent`. The seconds are those of this
            visit only: the player adds up no total for a guest.

    -   :Method: `getSaveNumber(): int`, `isResumed(): bool`
        :Returns: As in `LearnerStateSavedEvent`.

The player has no stored row of a guest, so three things differ from a
logged-in learner:

*   **The verdict has no memory.** For a learner, a save that reports no
    status keeps the completion of the learner's row. For a guest there is
    no row: `isCompleted()` is `false` for such a save. A listener that
    wants to keep an earlier completion asks `isStatusReported()` and keeps
    it itself.
*   **Older saves are not left out.** The player does not know the newest
    save of a guest's visit. A save that arrives after a newer one of the
    same visit is dispatched as well. Compare `getSaveNumber()` within a
    visit (`getVisit()`).
*   **The identifier proves nothing.** Anyone who can load the page can send
    a save with any identifier. It tells guests apart, it does not tell who
    they are. A listener must expect made-up identifiers and must limit
    what one save can write.

`\LMS3\Lms3scormplayer\Tracking\GuestSave::verdict()` makes completion and
progress of a guest's save, by the rules the player has for a logged-in
learner:

*   The progress comes from a progress decoder that reads the suspend data,
    else from `cmi.progress_measure` (times 100), else it is 0. The decoder
    is found from the files of the package, because a guest has no row that
    remembers it.
*   The progress is known when one of the two gave a value, or when the
    files of the package are those of a package with a decoder.
*   With a known progress, the package is completed at 100 percent, or when
    the package reports `completed` or `passed` (SCORM 2004
    `cmi.completion_status`, or a SCORM 1.2 `cmi.core.lesson_status` the
    package set itself).
*   Without a known progress, the package is completed when
    `cmi.completion_status` or `cmi.core.lesson_status` is `completed` or
    `passed`.
*   A completed package has the progress 100.
*   A status of `not attempted`, `unknown` or none counts as no status
    (`isStatusReported()` is `false`).

`GuestSave::guest()` checks the header `X-LMS3-Guest`: it returns the
identifier, or an empty text for anything that is not 16 to 32 letters and
digits.

..  _developer-events-listener:

Example listener
----------------

This listener writes one JSON line for each event to a log file. The
attribute :php:`#[AsEventListener]` registers each method. The class must be
a service of your extension, which it is when your
:file:`Configuration/Services.yaml` uses `autoconfigure: true` for the
folder :path:`Classes`.

..  code-block:: php
    :caption: EXT:my_extension/Classes/EventListener/LogScormEvents.php

    <?php

    declare(strict_types=1);

    namespace MyVendor\MyExtension\EventListener;

    use LMS3\Lms3scormplayer\Event\LearnerStateSavedEvent;
    use LMS3\Lms3scormplayer\Event\PackageCompletedEvent;
    use TYPO3\CMS\Core\Attribute\AsEventListener;
    use TYPO3\CMS\Core\Core\Environment;

    final class LogScormEvents
    {
        #[AsEventListener('my-extension/state-saved')]
        public function stateSaved(LearnerStateSavedEvent $event): void
        {
            $result = $event->getResult();
            $interactions = $event->getCmi()['interactions'] ?? null;
            $this->write([
                'event' => 'saved',
                'user' => $event->getUserUid(),
                'package' => $event->getPackageUid(),
                'played' => $event->getPlayedPackageUid(),
                'page' => $event->getPageUid(),
                'completion' => $result->completionStatus,
                'success' => $result->successStatus,
                'score' => $result->scoreRaw,
                'completed' => $event->isCompleted(),
                'progress' => $event->getProgress(),
                'timeSpent' => $event->getTimeSpent(),
                'interactions' => is_array($interactions) ? count($interactions) : 0,
            ]);
        }

        #[AsEventListener('my-extension/package-completed')]
        public function packageCompleted(PackageCompletedEvent $event): void
        {
            $this->write([
                'event' => 'completed',
                'user' => $event->getUserUid(),
                'package' => $event->getPackageUid(),
                'played' => $event->getPlayedPackageUid(),
                'at' => $event->getCompletedAt(),
            ]);
        }

        /**
         * @param array<string, mixed> $line
         */
        private function write(array $line): void
        {
            file_put_contents(
                Environment::getVarPath() . '/log/scorm-events.log',
                json_encode($line) . "\n",
                FILE_APPEND
            );
        }
    }

See also `Event listeners in TYPO3 Explained
<https://docs.typo3.org/permalink/t3coreapi:extension-development-event-listener>`_.

..  _developer-progress:

Reading the progress of a learner
=================================

:php:`\LMS3\Lms3scormplayer\Service\ScormProgressService` reads the progress
of one learner for one package:

..  code-block:: php

    public function getScormProgress(int $packageId, int $userId): float|int

It returns 100 when the package is completed, otherwise the stored progress
in percent, and 0 when the learner has no row for the package. Pass the uid
of the package record of the default language: its row holds what all
languages share, see
:ref:`Translated packages <administration-translations>`.

..  _developer-decoders:

Progress decoders
=================

A package stores its own state as suspend data, a text that only the package
understands. A progress decoder reads a progress in percent from the suspend
data of one kind of package.

The player asks the decoders with every save of a logged-in learner:

*   A decoder that returns a number sets the progress.
*   When no decoder returns a number, the player uses `cmi.progress_measure`
    of a SCORM 2004 package, if the package reports it.
*   Otherwise the progress stays as it is.

A decoder counts pages, slides or answered questions. It does not decide
alone when a package is completed: the package is completed when the
progress reaches 100 or when the package itself reports `completed` or
`passed`. A completed package gets the progress 100.

..  _developer-decoders-shipped:

The decoders of the extension
-----------------------------

All five are in the namespace
:php:`\LMS3\Lms3scormplayer\Service\Progress\Decoder`.

..  t3-field-list-table::
    :header-rows: 1

    -   :Class: Class
        :Recognises: Recognises suspend data that
        :Progress: Progress

    -   :Class: `RiseDecoder`
        :Recognises: is JSON with the keys `v` and `d`
        :Progress:
            The progress stored in the state, or the sum of the progress of
            the lessons divided by the number of lessons of the package.

    -   :Class: `ISpringDecoder`
        :Recognises: starts with `N4Ig`
        :Progress:
            For a package with a quiz, the answered questions out of all
            questions. For a package without a quiz, the visited slides out
            of the slides of the package.

    -   :Class: `CaptivateDecoder`
        :Recognises: contains `$nP`
        :Progress: The visited slides out of all slides.

    -   :Class: `ViwisDecoder`
        :Recognises: starts with `lz` and holds the key `s8` when decompressed
        :Progress:
            The completed pages out of the trackable pages of the package.

    -   :Class: `ModuleDecoder`
        :Recognises: starts with `lms3module|`
        :Progress:
            The pages seen out of all pages, 100 once the module was
            completed. The format is the one of
            :ref:`the shell of a learning module <developer-builder-shell>`.

`RiseDecoder`, `ISpringDecoder` and `ViwisDecoder` unpack compressed suspend
data (LZW, LZString). Crafted data grows quadratically when it is unpacked,
so they stop once the unpacked text is longer than 8 MB (8,388,608 bytes):
`decode()` then returns `null`, and `ViwisDecoder::canDecode()` returns
`false`. Suspend data of a real package unpacks to far less; SCORM 2004
allows 64,000 characters of suspend data, SCORM 1.2 4,096. A decoder of your
own that unpacks data needs such a limit as well.

..  _developer-decoders-own:

Register a decoder of your own
------------------------------

A decoder implements
:php:`\LMS3\Lms3scormplayer\Service\Progress\Decoder\DecoderInterface`:

..  code-block:: php

    interface DecoderInterface
    {
        public function canDecode(string $suspendData): bool;

        /**
         * @param string $packageDir directory the package is extracted to ('' if unknown)
         */
        public function decode(string $suspendData, string $packageDir = ''): ?float;
    }

`canDecode()` tells whether the suspend data is of the kind the decoder
reads. `decode()` returns the progress in percent, from 0 to 100, or `null`
when it cannot tell. `$packageDir` is the folder into which the played
package was unpacked. A decoder can read files of the package there, for
example to count its pages.

The following decoder reads a made-up format, `mytool|seen=3|of=12`:

..  code-block:: php
    :caption: EXT:my_extension/Classes/Progress/MyToolDecoder.php

    <?php

    declare(strict_types=1);

    namespace MyVendor\MyExtension\Progress;

    use LMS3\Lms3scormplayer\Service\Progress\Decoder\DecoderInterface;

    final class MyToolDecoder implements DecoderInterface
    {
        public function canDecode(string $suspendData): bool
        {
            return str_starts_with($suspendData, 'mytool|');
        }

        public function decode(string $suspendData, string $packageDir = ''): ?float
        {
            if (preg_match('/\|seen=(\d+)\|of=(\d+)/', $suspendData, $match) !== 1 || (int)$match[2] === 0) {
                return null;
            }

            return min(100.0, round((int)$match[1] / (int)$match[2] * 100.0, 2));
        }
    }

Register the class in the :file:`ext_localconf.php` of your extension:

..  code-block:: php
    :caption: EXT:my_extension/ext_localconf.php

    $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['lms3scormplayer']['progressDecoders'][]
        = \MyVendor\MyExtension\Progress\MyToolDecoder::class;

How the player chooses a decoder:

*   It asks the five decoders of the extension first, then the registered
    ones in the order of their registration. The first decoder whose
    `canDecode()` returns `true` is used.
*   An entry that is not the name of a class with the `DecoderInterface` is
    ignored.
*   The class of the decoder that was used is stored in the column
    `progress_decoder` of the learner's row. With later saves the player
    asks this decoder first.
*   The five decoders of the extension are also stored there when the
    learner's row is created, if the files of the unpacked package show
    which kind of package it is.
*   The player creates a decoder with
    :php:`\TYPO3\CMS\Core\Utility\GeneralUtility::makeInstance()`.

..  _developer-builder:

Building packages
=================

An add-on that makes SCORM packages in TYPO3 (the PDF slideshows of
`lms3pdfslides`, the Creator) uses the package builder of the player, in
the namespace `LMS3\Lms3scormplayer\Builder`. The add-on writes the content
of its package; the builder does what every built package needs.

..  t3-field-list-table::
    :header-rows: 1

    -   :Class: Class
        :Does: What it does

    -   :Class: `PackageFolder`
        :Does:
            The folder a package is put together in: `write()`, `copy()`,
            `copyDirectory()`, `files()`. A path cannot leave the folder.
            Created with `new`.

    -   :Class: `ScormPackageWriter`
        :Does:
            `addAdapter()` copies the SCORM 1.2 adapter into the package
            (:file:`lib/scorm.js` by default). `write()` writes
            :file:`imsmanifest.xml` (SCORM 1.2, one SCO with
            :file:`index.html`, every file listed) and packs the ZIP. Images,
            video, audio and fonts are stored as they are, the rest is
            compressed.

    -   :Class: `PackagePublisher`
        :Does:
            `publish()` stores the ZIP in a folder of the add-on in the
            storage `PackageStorage` finds, makes it the `zip_file` of the
            package record in place of the one before, deletes the ZIP of
            the version before (only in that folder, and only when no
            other record uses it) and lets `UnpackedVersions` tidy up.
            `removePackagesOfDeletedRecord()` deletes the ZIP files of a
            deleted record. `record()` reads a package record, hidden or
            not.

    -   :Class: `PackageStorage`
        :Does:
            The file storage of the folder :path:`fileadmin`, which is
            where the player reads packages from. The builder writes into
            it with the permission checks of the storage switched off: an
            editor needs the right to edit the record, not a file mount.

    -   :Class: `UnpackedVersions`
        :Does:
            The player unpacks each version into a folder of its own,
            :path:`public/scorm/<uid>_<name of the ZIP>/`. The version that
            was played until a new one was made stays for 24 hours, for the
            learners who are in it; older ones are removed.

    -   :Class: `PackageName`
        :Does:
            `slug()` of the name of a package and the name of the ZIP of
            each version, :file:`<slug>-<uid>-v<version>.zip`. A new name
            for each version means a new folder for each version.

    -   :Class: `Appearance`
        :Does:
            Checks an accent colour (`color()`, `firstColor()`), gives the
            colour of what stands on it (`contrastColor()`) and reads an
            additional style sheet (`styleSheet()`).

    -   :Class: `ModuleShell`
        :Does:
            The frame of a learning module made of pages (the Creator):
            `addAssets()` copies :file:`lib/shell.js` and
            :file:`lib/shell.css` into the package, `html()` writes the
            whole :file:`index.html`. See
            :ref:`The shell of a learning module <developer-builder-shell>`.

A failure is a `BuildException`. Its `key` (`error.package`,
`error.storage`, `error.storageWrite`, `error.attach`) and `arguments` are
meant for the labels of the add-on, which shows the reason to the editor.

The adapter :file:`Resources/Private/Builder/scorm12.js` offers
`window.LMS3Scorm` with `start()`, `get()`, `set()`, `commit()`,
`finish(completed)` and `connected()`. It looks for the SCORM 1.2 API in the
windows above the package and in the window that opened it. Without an API
every call does nothing, so a package also works when it is opened
directly.

A build in short:

..  code-block:: php

    use LMS3\Lms3scormplayer\Builder\PackageFolder;
    use LMS3\Lms3scormplayer\Builder\PackageName;

    $folder = new PackageFolder($work . '/package');
    $folder->write('index.html', $html);
    $this->writer->addAdapter($folder);
    $zip = $work . '/' . PackageName::zip(PackageName::slug($title) ?: 'module', $uid, $version);
    $this->writer->write($folder, 'module-' . $uid, $version, $title, $zip);
    $this->publisher->publish($uid, $zip, 'mymodules');

..  _developer-builder-shell:

The shell of a learning module
------------------------------

`ModuleShell` makes the frame of a learning module that consists of pages:
a bar on top with the menu button, the title of the module and of the page,
fullscreen in the middle and back, position and forward on the right; the
pages on a stage that scrolls; a bar below with a progress line, the audio
of the page in the middle (when it has audio) and back, position and
forward; and the menu with all pages. One page shows at a time. The add-on
writes the content of each page; the shell does the rest.
It is a public service, so it can also be had with `makeInstance()`.

..  code-block:: php

    $folder = new PackageFolder($work . '/package');
    $this->shell->addAssets($folder);         // lib/shell.js, lib/shell.css
    $this->writer->addAdapter($folder);       // lib/scorm.js
    $folder->write('index.html', $this->shell->html($pages, [
        'title' => $title,
        'language' => 'de',
        'version' => $contentVersion,
        'completion' => 'all',
        'labels' => $labels,
        'accentColor' => '#0f766e',
        'styleSheets' => ['lib/module.css'],
        'scripts' => ['lib/quiz.js'],
        'customCss' => false,
        'width' => 'reading',
    ]));

..  t3-field-list-table::
    :header-rows: 1

    -   :Option: Option
        :Meaning: Meaning

    -   :Option: `$pages`
        :Meaning:
            A list of pages with `title`, `html` and `level` (1 to 3, the
            indent in the menu). `html` is the inner HTML of the page and is
            written as it is: the add-on cleans what editors typed. Each
            page becomes :html:`<section class="shell-page" data-page="N">`
            in :html:`<main class="shell-stage">`.

            Optional `audio`: `['src' => 'media/page-2.mp3', 'type' =>
            'audio/mpeg', 'label' => 'Narration']`, see :ref:`below
            <developer-builder-shell-audio>`.

    -   :Option: `title`, `language`
        :Meaning: The title of the module and the language of the page.

    -   :Option: `version`
        :Meaning:
            The version of the content. Pages seen count only for the same
            version; a learner keeps the completion in a new version.

    -   :Option: `completion`
        :Meaning:
            `all`: completed when every page was seen. `last`: completed
            when the last page was reached.

    -   :Option: `labels`
        :Meaning:
            `menu`, `menuTitle`, `close`, `previous`, `next`, `fullscreen`,
            `page` ("Page %d", for a page without a title), `position`
            ("Page %1$d of %2$d"), `visited`, `current`; for the audio
            player `audio` (the name of a player without a label of its
            own), `play`, `pause`. A missing label is English.

    -   :Option: `accentColor`
        :Meaning:
            `#rrggbb`, or empty. Written as `--shell-accent` and, on a light
            colour, `--shell-accent-contrast` (`Appearance::contrastColor()`).

    -   :Option: `styleSheets`, `customCss`
        :Meaning:
            Further style sheets of the add-on in the package, linked after
            :file:`lib/shell.css`. With `customCss` set,
            :file:`lib/custom.css` (the style sheet of the installation,
            written by the add-on) comes last.

    -   :Option: `scripts`
        :Meaning:
            Scripts of the add-on in the package, loaded in this order after
            :file:`lib/shell.js`. Only relative paths of :file:`.js` files
            in the package; each once. They find `window.LMS3Shell` ready,
            with the state of the learner restored (see below).

    -   :Option: `width`
        :Meaning:
            `reading` (the default): the page is a column of `46rem` for
            reading in the middle of the stage. `full`: the page uses the
            whole width of the stage, with margins of
            `clamp(16px, 4vw, 48px)` on the sides, for pages with columns
            side by side. :html:`<main>` then has the class
            `shell-stage--full`.

..  _developer-builder-shell-audio:

A page with `audio` has a player in the middle of the bar below, between
the progress line and the navigation: a play/pause button, a slider for the
position and the time. It always has the audio of the page the learner is
on; a change of the page pauses what plays, and on a page without audio the
player is not there (no gap). The audio does not start by itself and is not
loaded before the learner plays it (`preload="none"`). On a narrow screen
the player takes the room left of the navigation; below 360 px the time,
below 300 px the slider make room, the play button stays. Keys: the button
with Enter or Space, the slider with the arrows (5 seconds), Page Up and
Page Down (30 seconds), Home and End.

`src` is a relative path in the package (no `..`, no scheme, no query)
with the extension of an audio file: `mp3`, `m4a`, `mp4`, `aac`, `oga`,
`ogg`, `opus`, `wav`, `weba`, `webm` or `flac`; the add-on writes the file
into the package. An audio with another `src` is left out. `type` is the
MIME type (`audio/...`); without one or with another the type comes from
the extension. `label` names the player for screen readers, else the label
`audio`.

Only a module with audio gets the player, its labels in the configuration
and the class `shell-bar--audio` of the bar below: the index.html of a
module without audio and with the width `reading` is the same as before
both options existed.

The script :file:`lib/shell.js` saves the place and the pages seen through
the adapter: the page number (1 = first page) as `cmi.core.lesson_location`,
the status as `cmi.core.lesson_status` (see below), and the state as
`cmi.suspend_data`, for example
`lms3module|v=3|n=12|s=fff0|c=0|p=7|r=80|g=p|quiz=12:45:1:twdxdz;13:f:0:1uvrc83`:

..  t3-field-list-table::
    :header-rows: 1

    -   :Part: Part
        :Meaning: Meaning

    -   :Part: `v`
        :Meaning: The version of the content.

    -   :Part: `n`
        :Meaning: The number of pages.

    -   :Part: `s`
        :Meaning:
            The pages seen, one bit per page in hexadecimal digits, four
            pages per digit, page 1 is the highest bit.

    -   :Part: `c`
        :Meaning: `1` once the module was completed; it stays completed.

    -   :Part: `p`
        :Meaning:
            The page the learner was on last. It wins over the bookmark,
            which an LMS need not hand back as it was set last.

    -   :Part: `r`
        :Meaning:
            The score (0 to 100) a script of the add-on reported with
            `result()`. Missing until then. Kept in a new version.

    -   :Part: `g`
        :Meaning:
            `p`: passed, `f`: failed, missing: neither. Kept in a new
            version.

    -   :Part: any other key
        :Meaning:
            Data of the add-on (`setData()`), one to eight letters `a-z`.
            In the value, `%`, `|`, `=` and line breaks are written as
            `%XX`. Dropped in a new version, like the pages seen.

The status is `passed` once the module was passed (it stays passed, also in
later attempts and versions), else `failed` when the last result was
failed, else `completed` or `incomplete` by the rule of `completion`.
Passed counts as completed (`c=1`). SCORM 1.2 keeps 4096 characters of
suspend data: data of the add-on that does not fit is not saved (the
shell's own part always is), with a warning in the console.

`ModuleDecoder` reads this state for the progress: pages seen of all pages,
100 once completed; it ignores the other parts.

Scripts of the add-on (option `scripts`) and of pages use
`window.LMS3Shell`:

..  t3-field-list-table::
    :header-rows: 1

    -   :Call: Call
        :Meaning: Meaning

    -   :Call: `current()`, `total()`, `go(index)`
        :Meaning: The index of the page (0 is the first), the number of
            pages, go to a page.

    -   :Call: `on('pagechange', listener)`
        :Meaning: After every change of the page, with an object with
            `index`, `previous` and `total`.

    -   :Call: `on('ready', listener)`
        :Meaning: Once the state is restored, with `index` and `total`. A
            listener added when the shell is ready already, as it is for a
            script of `scripts`, is called at once.

    -   :Call: `data(key)`
        :Meaning: The string kept for the add-on, `''` when there is none.

    -   :Call: `setData(key, value)`
        :Meaning: Keeps a string (`''` removes the key), written to
            `cmi.suspend_data` with the next commit: `save()`,
            `interaction()`, `result()`, a change of the page or leaving the
            module. `false` when the key is not allowed (one to eight
            letters `a-z`, none of `v n s c p r g`) or the value does not
            fit into the 4096 characters. Call `save()` when no other commit
            follows: the player may end the session before the module ends.

    -   :Call: `interaction({id, type, response, correct, result, weighting, latencySeconds})`
        :Meaning: One answer, appended as `cmi.interactions.n` (n is
            `cmi.interactions._count` of the LMS, else counted by the
            shell) and committed: `id` first, then `type`, `time` (now,
            `HH:MM:SS`), `weighting`, `student_response`,
            `correct_responses.0.pattern`, `result`, `latency`
            (`HHHH:MM:SS.SS` from `latencySeconds`). `id` is a
            CMIIdentifier (no spaces, up to 255 characters), `type` one of
            SCORM 1.2 (`choice`, `true-false`, ...); without them nothing is
            sent and the result is `-1`, else n. `response` and `correct`
            for `choice`: identifiers joined by `,`; for `true-false`: `t`
            or `f`; cut to 255 characters. `result`: `correct`, `wrong`
            (`incorrect` and `false` become `wrong`), `unanticipated`,
            `neutral` or a number. `weighting`: -100 to 100. Left out
            values are not sent.

    -   :Call: `result({score, passed})`
        :Meaning: `score` 0 to 100 (rounded, as `cmi.core.score.raw` with
            `score.min` 0 and `score.max` 100) or `null` (the score stays as
            it is); `passed` `true`, `false` or `null` (no pass mark: the
            completion rule decides). Committed.

    -   :Call: `save()`
        :Meaning: Writes the state and commits now.

    -   :Call: `score()`, `status()`
        :Meaning: The score (or `null`) and the lesson status as the shell
            reports them.

The attributes `data-shell-ready`, `data-shell-page`, `data-shell-seen`,
`data-shell-completed`, `data-shell-status` and `data-shell-score` of
:html:`<html>` show the state for tests, and in a module with audio
`data-shell-audio` (`playing`, `paused`, or `none` on a page without
audio).

..  _developer-package-records:

Reading package records
=======================

The table `tx_lms3scormplayer_domain_model_scormpackage` has the columns
`hidden` and `deleted` (TCA `enablecolumns.disabled` and `delete`), see
:ref:`Hidden and deleted packages <administration-hidden>`. TYPO3 applies
its default restrictions to them: :php:`Connection::select()` and the query
builders of TYPO3 leave out hidden and deleted package records by default.

Code of another extension that reads the table this way and needs hidden
package records as well, for example for a report, must remove the
restriction:

..  code-block:: php

    use TYPO3\CMS\Core\Database\ConnectionPool;
    use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
    use TYPO3\CMS\Core\Utility\GeneralUtility;

    $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)
        ->getQueryBuilderForTable('tx_lms3scormplayer_domain_model_scormpackage');
    // hidden package records too, deleted ones (in the recycler) not
    $queryBuilder->getRestrictions()
        ->removeAll()
        ->add(GeneralUtility::makeInstance(DeletedRestriction::class));

Plain SQL through :php:`Connection::executeQuery()` gets every record:
add `deleted = 0` and, if wanted, `hidden = 0` yourself. The player reads
the table this way and plays only records with both columns 0.

The learners' rows in `tx_lms3scormplayer_domain_model_userscormpackage`
stay when a package record is hidden or deleted. Join them to the package
records when you want only the rows of packages that are not deleted.

..  _developer-templates:

Templates
=========

..  _developer-templates-files:

The files
---------

:file:`Resources/Private/Templates/ScormPlayer/Show.html`
    The block with the link to go on and, after it, the frame of the player,
    see :ref:`The link to go on <limits-next-link>`. The block is rendered
    only when the content element has a :guilabel:`Link after completion`;
    it is visible at once when `completed` is set. The frame gets the height
    `frame.height`, the attribute `allow="fullscreen; autoplay"` and, when
    `frame.fitContent` is set, the attribute `data-scorm-fit-content`.

    When `unavailable` is set, the template renders a paragraph in place of
    the player, with the CSS classes `scorm-player-message` and
    `scorm-player-message-login` or `scorm-player-message-package`, and the
    text `player.unavailable.login` or `player.unavailable.package` of
    :file:`locallang.xlf`, see :ref:`The three modes <editor-modes>`.

:file:`Resources/Private/Partials/Scorm/JavaScript.html`
    Loads the SCORM runtime and prints the script of the page: the settings
    of the runtime with the save address, the saved location and suspend
    data, the counting of the time, the function `lms3OrderedSaves()` that
    sends one save at a time, the script that fits the height of every frame
    with the attribute `data-scorm-fit-content` to its module, the script
    that limits every other frame with the CSS class `scorm-player-frame`
    to the height of the window on a phone (an inline `max-height`), and the
    function `lms3ShowNextLink()`. It then renders one of the two following
    partials.

:file:`Resources/Private/Partials/Scorm/Scorm12.html`
    Creates the API object of SCORM 1.2, `window.API`.

:file:`Resources/Private/Partials/Scorm/Scorm2004.html`
    Creates the API object of SCORM 2004, `window.API_1484_11`.

Both API partials hand the saved location and suspend data to the package
when it starts, save after every value the package sets, and close the
session when the learner leaves the page (`lms3EndSessionOnLeave()`). The
package closes it first: the browser runs its `beforeunload`, `pagehide` and
`unload` after those of the page with the player. On `pagehide` the player
saves what the package set so far, with the exit `suspend` when the package
set no exit, and it closes the session itself only when the package did not,
once the frames of the package were unloaded.

..  _developer-templates-override:

Use templates of your own
-------------------------

Add your folders to the view paths of the plugin in the TypoScript setup.
Fluid looks into the folder with the highest number first and falls back to
the files of the extension.

..  code-block:: typoscript
    :caption: TypoScript setup

    plugin.tx_lms3scormplayer_scormplayeriframe.view {
        templateRootPaths.10 = EXT:my_sitepackage/Resources/Private/Extensions/Lms3scormplayer/Templates/
        partialRootPaths.10 = EXT:my_sitepackage/Resources/Private/Extensions/Lms3scormplayer/Partials/
    }

..  note::
    The TypoScript of the extension also has the constants
    `view.templateRootPath`, `view.partialRootPath` and
    `view.layoutRootPath`. Each names one folder, and the setup puts it at
    number 1 of the paths above. A folder at a higher number, as in the
    example, is looked at before it.

A :file:`Show.html` of your own that was copied from an older version still
has the fixed height of 1024 pixels and shows the block of the link also
without a link. Take over from the template of the extension:

*   `height="{frame.height}px"` on the frame, and the attribute
    `data-scorm-fit-content="1"` when `frame.fitContent` is set. The script
    of :file:`Partials/Scorm/JavaScript.html` fits only frames with this
    attribute.
*   The CSS class `scorm-player-frame` on the frame: on a phone the script
    limits only frames with this class to the height of the window.
*   The condition `<f:if condition="{settings.link}">` around the block with
    the CSS class `scorm-next-link`, and the text `player.next` of
    :file:`locallang.xlf` when `settings.linkLabel` is empty.
*   `style="display: none;"` on that block only when `completed` is not
    set, so that a learner who completed the package before sees the link
    at once.

..  _developer-templates-variables:

View variables
--------------

..  t3-field-list-table::
    :header-rows: 1

    -   :Variable: Variable
        :Content: Content

    -   :Variable: `settings`
        :Content:
            The settings of the plugin: `scrompackage` (the uid of the
            package record chosen in the content element; the key is
            spelled like this), `runtimemode` (`fe`, `nonfe` or `all`, as
            chosen in the content element), `frameHeight`, `fitContent`,
            `link`, `linkLabel`, `extractedScormPackagesPath` and
            `iframeDomain`.

    -   :Variable: `frame`
        :Content:
            `frame.height`: the height of the frame in pixels, the value of
            :guilabel:`Height of the player (pixels)` when it is between 200
            and 3000, otherwise 1024. `frame.fitContent`: `true` when the
            frame should follow the height of the module. Always set.

    -   :Variable: `javascript`
        :Content:
            `javascript.lmsCommitUrl`, `javascript.lessonLocation` and
            `javascript.suspendData`: the save address and the saved state
            as JavaScript string literals. `javascript.guestStorageKey`:
            the name of the entry in the local storage of a guest, `""` for
            a learner. `javascript.guestSaves`: `true` or `false`, whether
            the browser of a guest sends its saves, see
            :ref:`The saves of guests <developer-events-guests>`. Always
            set. Each is `""` (or `false`) when no package is shown.

    -   :Variable: `package`
        :Content:
            `package.uid` (the uid of the record of the default language),
            `package.name`, `package.startFile` (the address of the start
            file), `package.version2004` (true for a SCORM 2004 package)
            and `package.lmsCommitUrl`. Set only when a package is shown.

    -   :Variable: `user`
        :Content:
            The logged-in frontend user with `uid`, `first_name` and
            `last_name`, or an empty array. Set only when a package is
            shown.

    -   :Variable: `userscorm`
        :Content:
            `userscorm.lessonLocation` and `userscorm.suspendData`: the
            saved state as plain values. Set only when a package is shown.

    -   :Variable: `completed`
        :Content:
            `true` when the logged-in learner completed the package before:
            the learner's row of the played language version, or that of
            the record of the default language, is completed. Set only for
            a logged-in learner (mode `fe`, or mode `all` for a visitor who
            is logged in) when a package is shown.

    -   :Variable: `unavailable`
        :Content:
            Why no player is shown: `login` (mode `fe` and nobody is logged
            in) or `package` (the package record is hidden, deleted or
            missing, it has no ZIP file, the ZIP file is gone and was never
            unpacked, or no mode was chosen). Empty when a package is shown.
            Always set.

No package is shown in the mode `fe` when nobody is logged in, and none when
the package record is hidden or deleted. In the mode `all` the player
decides for each visitor: the visitor who is logged in gets the player of the
mode `fe`, everyone else that of the mode `nonfe`. `settings.runtimemode`
stays `all`; `javascript.guestStorageKey` tells the two apart.

..  _developer-templates-javascript:

Print state through the `javascript` variables
----------------------------------------------

The saved location and the suspend data are data from outside: they come
from the package or from the browser of a visitor. Printed between quotes
into a script, a quote, a backslash or a closing script tag in them breaks
the player or runs as a script.

The values of `javascript` are complete JavaScript string literals, with
their quotes, in which no character can end the literal or the script
element. Print them raw and without quotes of your own:

..  code-block:: html
    :caption: Resources/Private/Partials/Scorm/JavaScript.html (excerpt)

    let lesson_location = <f:format.raw>{javascript.lessonLocation}</f:format.raw>;
    let suspend_data = <f:format.raw>{javascript.suspendData}</f:format.raw>;

Never print `userscorm.lessonLocation`, `userscorm.suspendData` or
`package.lmsCommitUrl` into a script.

..  _developer-save-request:

The save request
================

The player in the browser sends a save as a POST request to the address in
`javascript.lmsCommitUrl`. This is the address of the page with these
parameters:

..  t3-field-list-table::
    :header-rows: 1

    -   :Parameter: Parameter
        :Value: Value

    -   :Parameter: `type`
        :Value: `1776776`, the page type of the save plugin

    -   :Parameter: `package`
        :Value: The uid of the package record of the default language

    -   :Parameter: `rtm`
        :Value:
            The mode, `fe` or `nonfe`. In the mode `all` it is the mode the
            player chose for the visitor. `all` itself is never sent.

    -   :Parameter: `saveToken`
        :Value:
            The token for this page, package and mode, see
            :ref:`Who may save <administration-save-requests>`

The body is JSON with the values of the SCORM runtime under the key `cmi`.
The script of the page adds these headers:

..  t3-field-list-table::
    :header-rows: 1

    -   :Header: Header
        :Value: Value

    -   :Header: `X-LMS3-Visit`
        :Value:
            The name of this visit of the page. The server keeps letters
            and digits of it, 32 at most.

    -   :Header: `X-LMS3-Visit-Seconds`
        :Value: The seconds the page was in front during this visit so far

    -   :Header: `X-LMS3-Save`
        :Value: The number of the save within the visit, starting at 1

    -   :Header: `X-LMS3-Resumed`
        :Value:
            `1` when the package got a saved place or saved suspend data at
            the start of this visit, `0` when it started from the
            beginning. Sent with every save. A save without it counts as
            `1`.

    -   :Header: `X-LMS3-Status-Set-By-Module`
        :Value:
            `1`, SCORM 1.2 only, from the moment the package set
            `cmi.core.lesson_status` itself

    -   :Header: `X-LMS3-Guest`
        :Value:
            Mode for guests only, and only when a listener asked for the
            saves of guests: the random identifier of the guest, 32 letters
            and digits. The browser keeps it in its entry of the local
            storage (`lms3scormplayer.guest.<uid>`, field `guest`). A
            browser without local storage makes a new one with every page
            view.

    -   :Header: `X-LMS3-Guest-Storage`
        :Value:
            `local`, sent with `X-LMS3-Guest` when the browser keeps the
            state of the guest in its local storage. The server then sets no
            cookies with the state.

The server answers a save it accepts with the status 200 and JSON with the
keys `learner_id`, `learner_name`, `lesson_location` and `cmi`. It answers a
save it refuses with the status 400, 403 or 404 (the package record is
hidden, deleted or missing) and JSON with the key `error`.
The SCORM runtime reads every answer other than 200 as a failed save.

A partial of your own must keep the call of `lms3OrderedSaves()` and these
headers. Without them the time spent is not counted, and saves can overtake
each other.

..  _developer-tests:

Unit tests
==========

The tests are in :path:`Tests/Unit`. They need PHPUnit 11 and the classes of
TYPO3, but no database and no running website.

The ZIP of the extension does not contain the tests: :file:`.gitattributes`
marks :path:`Tests`, :file:`phpunit.xml.dist` and :path:`Build` as
`export-ignore`. The tests run in a checkout of the Git repository.

..  t3-field-list-table::
    :header-rows: 1

    -   :Test: Test class
        :Covers: Covers

    -   :Test: `Service/ScormPlayerServiceTest`
        :Covers:
            Which files of a package are unpacked and which are not, with
            real ZIP files in a temporary folder. The start file and the
            SCORM version of a manifest.

    -   :Test: `Service/ScormPlayerServiceUnpackTest`
        :Covers:
            The folder of a package follows its ZIP file: the marker file,
            a ZIP file of the same name that replaced the other, ZIP files
            that are missing, broken or cannot be unpacked completely, and
            two requests that unpack at the same moment.

    -   :Test: `Service/UnusedPackageFoldersTest`
        :Covers:
            Which unpacked folders the cleanup command may remove, and
            after which grace period.

    -   :Test: `Command/CleanupCommandTest`
        :Covers:
            The command `lms3scormplayer:cleanup`: its options, the dry run,
            the folders of all languages, symbolic links and the folder
            given with `--path`.

    -   :Test: `Service/SaveRequestGuardTest`
        :Covers:
            Which save requests are accepted, also for an element for all
            visitors.

    -   :Test: `Service/GuestStateCodecTest`
        :Covers: Reading and writing the state cookies of guests.

    -   :Test: `Service/Progress/Decoder/ModuleDecoderTest`
        :Covers:
            The progress read from the state of a learning module of the
            shell, and how such a package is recognised.

    -   :Test: `Tracking/ReportedResultTest`
        :Covers: Status and score of SCORM 1.2 and SCORM 2004.

    -   :Test: `Tracking/VisitTimeTest`
        :Covers: Adding up the visits to the time spent.

    -   :Test: `Tracking/GuestSaveTest`
        :Covers:
            The identifier of a guest, and completion and progress of a
            guest's save.

    -   :Test: `Tracking/LearnerRowMergeTest`
        :Covers:
            How the upgrade wizard makes one row of several rows of a
            learner for a package.

    -   :Test: `Builder/ScormPackageWriterTest`
        :Covers:
            The folder of a package, its manifest (read by the player as
            SCORM 1.2) and which files the ZIP stores uncompressed.

    -   :Test: `Builder/ModuleShellTest`
        :Covers:
            The :file:`index.html` of a learning module of the shell: pages,
            menu, labels, colours, style sheets, scripts, audio and width.

    -   :Test: `Builder/PackageStorageTest`
        :Covers:
            Which configuration of a file storage counts as the storage of
            the folder :path:`fileadmin`.

    -   :Test: `Builder/UnpackedVersionsTest`
        :Covers:
            Which unpacked folders stay and which are removed when a
            package is created, with real folders in a temporary folder.

    -   :Test: `Builder/PackageNameTest`
        :Covers: File names of packages and of their versions.

..  _developer-tests-project:

Run the tests in a TYPO3 project
--------------------------------

In a TYPO3 project that has PHPUnit 11 installed and the extension as a
checkout of the Git repository, for example through a Composer repository
of the type `path` that points to the checkout:

..  code-block:: bash

    vendor/bin/phpunit -c vendor/lms3/lms3scormplayer/phpunit.xml.dist

:file:`Tests/bootstrap.php` looks for the autoloader of the project. It
walks up from the current directory until it finds a folder with
:file:`vendor/autoload.php` and :path:`vendor/typo3`. Start the tests from a
directory inside the project.

..  _developer-tests-standalone:

Run the tests in a checkout of the extension
--------------------------------------------

..  code-block:: bash

    composer install --no-plugins
    vendor/bin/phpunit

`--no-plugins` keeps the installer of TYPO3 from setting up a whole web
folder. The tests need the classes only.

..  _developer-tests-ci:

Build and test the ZIP
----------------------

The ZIP of a release, the file in the TER, is built from a commit of the
Git repository:

..  code-block:: bash

    php Build/release-zip.php build

It writes :file:`build/lms3scormplayer_<version>.zip`. The files are those
of the commit without what :file:`.gitattributes` marks `export-ignore`.
:file:`composer.json` gets the version of :file:`ext_emconf.php`: without
Git, Composer knows the version only from there.

..  code-block:: bash

    Build/solo-test.sh build/lms3scormplayer_<version>.zip

installs that ZIP alone in a fresh TYPO3 14, once with Composer and once
without (classic mode), each with SQLite, and runs
:file:`Build/solo-test/smoke.php` there: the plugin, the two tables, a
SCORM 1.2 package unpacked with its start file found, and the command
`lms3scormplayer:cleanup`. It needs `php`, `composer`, `curl` and `unzip`.

Before a release, these run together with the unit tests:
`composer validate`, `php -l` for every PHP file, `vendor/bin/phpunit`, the
build of the ZIP and the test of the ZIP alone.
