:navigation-title: Administration

..  include:: /Includes.rst.txt

..  _administration:

==============
Administration
==============

..  contents:: On this page
    :local:

..  _administration-settings:

TypoScript settings
===================

The extension has two settings. Both are TypoScript constants; there is no
extension configuration in :guilabel:`System > Settings`:

..  code-block:: typoscript
    :caption: TypoScript constants, with the default values

    plugin.tx_lms3scormplayer_scormplayeriframe.settings {
        extractedScormPackagesPath = scorm
        iframeDomain =
    }

Set them as constants, not in the setup. The plugin that receives the saves
(`plugin.tx_lms3scormplayer_scormplayerajax`) copies the settings of the
player while the TypoScript of the extension is read. A value that is changed
later in the setup reaches the player but not the saves.

..  confval:: extractedScormPackagesPath
    :name: settings-extractedScormPackagesPath
    :type: string
    :default: `scorm`
    :Path: plugin.tx_lms3scormplayer_scormplayeriframe.settings

    The folder into which the packages are unpacked, as a path below the
    public folder of the website. It is also the first part of the address
    from which the browser loads the files of a package.

    Write the path without a slash at its start or its end.

    The player creates the folder when it is missing. After a change of this
    setting every package is unpacked again, into the new folder, when it is
    viewed the next time. The old folder stays where it is.

..  confval:: iframeDomain
    :name: settings-iframeDomain
    :type: string
    :default: empty
    :Path: plugin.tx_lms3scormplayer_scormplayeriframe.settings

    The start of the address from which the frame loads the package. Write it
    with the protocol and with a slash at the end, for example
    `https://www.example.org/`.

    When the setting is empty, the player builds this part of the address
    from two variables of the web server: `https://` when `HTTPS` is set and
    is not `off`, otherwise `http://`, then `SERVER_NAME` and a slash. It
    does not use the address of the site configuration. Set `iframeDomain`
    when these variables do not give the public address of the website, for
    example when `HTTPS` is not set and the address would start with
    `http://`.

    The setting changes the address only. The player unpacks the packages
    into the public folder of this installation in any case, so the address
    must lead to this folder.

..  _administration-settings-defaults:

Defaults for the player elements
--------------------------------

The fields :guilabel:`Height of the player (pixels)`,
:guilabel:`Link after completion` and :guilabel:`Text of the link` of a
content element are the settings `frameHeight`, `link` and `linkLabel` of
the plugin. The TypoScript setup of the extension lists them in
`ignoreFlexFormSettingsIfEmpty`: a field that is empty in the content
element keeps the value the TypoScript setup gives. This sets a link, its
text and a height for every player whose fields are empty:

..  code-block:: typoscript
    :caption: TypoScript setup

    plugin.tx_lms3scormplayer_scormplayeriframe.settings {
        link = 42
        linkLabel = Continue
        frameHeight = 800
    }

A value in the content element wins over the TypoScript setup. A new content
element has the height 1024 in its field; clear the field to use the height
of the TypoScript setup. The other fields of the content element (the
package, the mode and :guilabel:`Fit the height to the content`) always take
the value of the content element.

..  _administration-unpacking:

Where packages are unpacked
===========================

The player unpacks a package when a page with its player is requested and the
folder of the package does not exist yet, or holds the content of an earlier
file of the same name (see
:ref:`Removing unpacked folders <administration-cleanup>`). The record alone
does not unpack anything. The output of the player is not cached, so this
check runs with every request.

The player unpacks into a temporary folder next to the folder of the
package (:path:`.lms3scormplayer-new-<random>`) and moves it into place
only when every file was written. A learner never gets a half unpacked
package, and two requests at the same moment do not write into the same
folder.

The folder of a package is:

..  code-block:: text

    <public folder>/<extractedScormPackagesPath>/<uid>_<name of the ZIP file without .zip>/

For example, the package record 12 with the file :file:`fire-safety.zip` is
unpacked to :path:`public/scorm/12_fire-safety/`. `<uid>` is the uid of the
package record whose file is played. For a
:ref:`translated package <administration-translations>` that is the uid of
the translation.

A ZIP file with another name gets another folder. Folders also stay behind
when a package record is hidden or deleted or when
`extractedScormPackagesPath` is changed, see
:ref:`Removing unpacked folders <administration-cleanup>`.

When the ZIP file is missing:

*   and the package was never unpacked, the player shows "This learning
    module is not available at the moment." in place of the frame and
    writes a warning to the log, see :ref:`Logging <administration-logging>`.
*   but its folder exists, the player plays the folder as it is.

When the ZIP file is there but cannot be opened (for example an upload that
is not complete), nothing is unpacked and nothing is logged; the next page
view tries again. A folder unpacked earlier stays and is played. Without
such a folder the frame asks for :file:`index.html` in a folder that does
not exist.

..  _administration-start-file:

How the player finds the start of a package
-------------------------------------------

#.  It looks for a file :file:`imsmanifest.xml` in the unpacked folder and
    its subfolders.
#.  In the manifest it takes the first `<resource>` that is marked as a SCO
    (`adlcp:scormType="sco"`, also written `adlcp:scormtype`) and has an
    `href`. This file, relative to the folder of the manifest, is the start
    file.
#.  When the manifest cannot be read or there is none, it takes the first
    file :file:`index.html` it finds in the unpacked folder and its
    subfolders.
#.  When none of this leads to a file, it uses :file:`index.html` at the top
    of the unpacked folder.

The player adds a parameter `token` with the time and a random number to the
address of the start file, so that the browser does not take the start file
from its cache.

The manifest also decides which SCORM API the package gets:

*   The version stated in `<schemaversion>` decides. A value that contains
    `2004` or starts with `CAM 1.3` means SCORM 2004. Any other stated value
    means SCORM 1.2.
*   Only when the manifest states no version, its namespaces decide: it is
    SCORM 2004 when it declares `adlcp_v1p3` and does not declare
    `adlcp_rootv1p2`.
*   A package without a readable manifest is played as SCORM 1.2.

..  _administration-file-filter:

Files that are not unpacked
===========================

A package is unpacked below the document root. The web server would run some
kinds of files there, or read them as its own configuration. The player
therefore leaves out:

*   Files and folders with a name that TYPO3 refuses for an upload. This is
    the setting :php:`$GLOBALS['TYPO3_CONF_VARS']['BE']['fileDenyPattern']`.
    The default pattern of TYPO3 applies on top of it, also when the pattern
    of the installation was changed or emptied. Examples: :file:`probe.php`,
    :file:`UPPER.PHP`, :file:`shell.phtml`, :file:`tool.phar`,
    :file:`x.php5`, :file:`x.shtml`, :file:`x.cgi`, :file:`x.pl`, and names
    with such an ending in the middle like :file:`double.php.txt`.
*   Configuration files of web servers and of PHP, in any spelling of upper
    and lower case: :file:`.htaccess`, :file:`.htpasswd`, :file:`.user.ini`,
    :file:`php.ini`, :file:`web.config`.
*   Entries whose path leads out of the folder of the package: a path with
    the part `..`, a path that starts with a slash, a path with a drive
    letter.
*   Entries with a control character in their name.

Every part of a path is checked. A file with a harmless name inside a folder
named :path:`evil.php` is left out as well.

All other files are unpacked unchanged, for example HTML, JavaScript, JSON,
XML, images, sound, video and fonts.

When the player leaves files out, it writes a warning to the TYPO3 log. The
warning names the ZIP file, the number of files and the first 20 of them, see
:ref:`Logging <administration-logging>`. A package that needs one of these
files does not work completely.

The filter works at the moment a package is unpacked. Folders that an older
version of the extension unpacked are not checked again.

..  _administration-cleanup:

Removing unpacked folders
=========================

The player unpacks a package into a folder of its own, named after the uid
of the package record and the name of its ZIP file. In each folder it keeps
the small file `.lms3scormplayer.json` with the size and the modification
time of the ZIP file it unpacked.

When the ZIP file of a package is replaced by a file of the same name, the
player notices this with the next page view and unpacks the new content in
place of the old.

A folder that no package record uses any more stays on the disk until a
console command removes it. Look at what it would remove first:

..  code-block:: bash

    vendor/bin/typo3 lms3scormplayer:cleanup --dry-run
    vendor/bin/typo3 lms3scormplayer:cleanup

The command removes

*   folders of package records that do not exist any more or are in the
    recycler (deleted),
*   folders of an earlier ZIP file of a package, once the ZIP file it has
    now is unpacked,
*   folders that an unpacking which broke off left behind.

It leaves alone files, symbolic links and folders that are not named like
the folder of a package. The folder of a hidden package record stays. A
package record restored from the recycler is unpacked again when a page with
its player is opened the next time, as long as its ZIP file is still there.

`--dry-run`
    Only lists the folders that would be removed, each with its size and the
    reason.

`--path`
    The folder the packages are unpacked into, relative to the public
    folder. The default is `scorm`. Give the value of the TypoScript setting
    `extractedScormPackagesPath` when it is another one: the command cannot
    read TypoScript. Every folder in it whose name starts with a number and
    an underscore is taken as the folder of a package.

`--grace-hours`
    The default is 24. A folder is kept while it is younger than this, and
    the folder of an earlier ZIP file is kept until the folder of the
    current one is older than this. Learners who are in the old content
    right after a replacement can finish. A folder that an unpacking which
    broke off left behind is kept for one hour at least, whatever the value.

Where a deployment keeps this folder outside of the release and puts a
symbolic link in its place, the command follows that link. `--path` must
name a folder inside the public folder, not the public folder itself.

The command ends with an error status when `--path` or `--grace-hours` is
not valid, or when a folder could not be removed completely.

The command can be run by the TYPO3 scheduler, see
`Console commands as scheduler tasks
<https://docs.typo3.org/permalink/t3coreapi:symfony-console-commands-scheduler>`_.

..  _administration-learner-data:

Data stored for each learner
============================

The table `tx_lms3scormplayer_domain_model_userscormpackage` has one row for
each frontend user and package. The row is created when a logged-in user
opens a page with the player in the mode :guilabel:`Logged-in learners
(frontend users)` or :guilabel:`All visitors (logged-in learners saved,
everyone else as a guest)` for the first time. Guests have no rows, also
when an extension asks for their saves.

The rows stay when a package record is hidden or deleted, see
:ref:`Hidden and deleted packages <administration-hidden>`.

The table is hidden in the module :guilabel:`Content > Records`.

..  t3-field-list-table::
    :header-rows: 1

    -   :Column: Column
        :Meaning: Meaning

    -   :Column: `user`
        :Meaning: The uid of the frontend user (`fe_users`).

    -   :Column: `package`
        :Meaning:
            The uid of the package record whose file the learner plays. For
            a translated package see
            :ref:`Translated packages <administration-translations>`.

    -   :Column: `lesson_locations`
        :Meaning:
            The locations the package reported (`cmi.core.lesson_location`
            in SCORM 1.2, `cmi.location` in SCORM 2004), as a serialized PHP
            list. Each location is in the list once, in the order in which
            it was reported first. The last entry is handed back to the
            package at its next start.

    -   :Column: `suspend_data`
        :Meaning:
            The state the package saves for itself (`cmi.suspend_data`), as
            a serialized PHP string. It is handed back to the package at its
            next start.

    -   :Column: `completed`
        :Meaning:
            1 when the player counts the package as completed. This is the
            verdict of the player: the package reported `completed`
            (SCORM 2004 `cmi.completion_status`) or `completed` or `passed`
            (SCORM 1.2 `cmi.core.lesson_status`), or the progress reached
            100 percent. A SCORM 2004 `cmi.success_status` of `passed` alone
            does not complete a package. A later save in which the package
            reports `incomplete` or `failed` can take the completion back. A
            save that reports no status does not.

    -   :Column: `completed_at`
        :Meaning:
            The time of the completion. It is set with the save that
            completes the package and is kept by later saves. It is set
            back to 0 when a save takes the completion back.

    -   :Column: `progress`
        :Meaning:
            The progress in percent, 0 to 100. It comes from a
            :ref:`progress decoder <developer-decoders>` or from
            `cmi.progress_measure` of a SCORM 2004 package. Without either
            it stays 0. A completed package has 100.

    -   :Column: `progress_decoder`
        :Meaning:
            The class of the progress decoder that reads the suspend data
            of this package.

    -   :Column: `completion_status`
        :Meaning:
            The completion status as the package reported it: `completed`,
            `incomplete` or `not attempted`. Empty when the package
            reported none.

    -   :Column: `success_status`
        :Meaning:
            `passed` or `failed`, as the package reported it. Empty when
            the package reported neither.

    -   :Column: `score_raw`
        :Meaning: The score the package reported. NULL when it reported none.

    -   :Column: `score_min`, `score_max`
        :Meaning:
            The lowest and the highest possible score. They are stored only
            together with a score.

    -   :Column: `score_scaled`
        :Meaning:
            The score as a number between -1 and 1 (SCORM 2004). NULL when
            the package reported none.

    -   :Column: `time_spent`
        :Meaning:
            The time the learner spent with the package, in seconds, see
            :ref:`How the time is measured <administration-time>`.

    -   :Column: `visit_base`, `visit_id`, `visit_save`
        :Meaning:
            Bookkeeping of the time: the total before the visit that is
            under way, the name of this visit and the number of its newest
            save.

    -   :Column: `last_access`
        :Meaning: The time of the last save that was stored.

    -   :Column: `tstamp`
        :Meaning:
            The time at which the row was created. The saves of the player
            do not change it.

..  _administration-status:

How status and score are read
-----------------------------

SCORM 2004 has two statuses, SCORM 1.2 has one (`cmi.core.lesson_status`).
The player stores both versions in the same two columns. It reads the status
of SCORM 1.2 like this:

..  t3-field-list-table::
    :header-rows: 1

    -   :Reported: `cmi.core.lesson_status`
        :Completion: `completion_status`
        :Success: `success_status`

    -   :Reported: `passed`
        :Completion: `completed`
        :Success: `passed`

    -   :Reported: `completed`
        :Completion: `completed`
        :Success: unchanged

    -   :Reported: `failed`
        :Completion: `incomplete`
        :Success: `failed`

    -   :Reported: `incomplete`, `browsed`
        :Completion: `incomplete`
        :Success: unchanged

    -   :Reported: `not attempted`
        :Completion: `not attempted`
        :Success: unchanged

Three rules apply to both versions:

*   A value the package does not report leaves the stored value as it is.
*   `not attempted` does not replace a status the learner reached before.
*   The status of a SCORM 1.2 package is stored only when the package set
    it itself. The SCORM runtime in the browser reports a status of its own
    at the end of a session when the package set none. That one is not
    stored in these two columns.

..  _administration-time:

How the time is measured
------------------------

The browser measures the time, not the package:

*   A visit is one loading of the page with the player. The script of the
    page gives every visit a random name.
*   The script counts the seconds in which the page was the one in front. A
    tab in the background or a minimised window does not count.
*   With every save the browser sends the name of the visit, its seconds so
    far and the number of the save within the visit.
*   The server adds up the visits. `time_spent` is the total before the
    visit (`visit_base`) plus the seconds of the visit.

The total never goes back. One visit counts 86400 seconds (24 hours) at
most. The time arrives with the saves: what a learner spends after the last
save of a visit is not counted.

At the end of a visit the browser sends its last save without waiting for
one that is still on its way. An older save can therefore arrive after a
newer one. The server stores nothing of a save whose number is not higher
than the number of the newest stored save of the same visit.

..  _administration-translations:

Translated packages
-------------------

A translated package has several rows for one learner:

*   One row for each language version the learner played, with `package` set
    to the uid of that record. It holds the place in the module
    (`lesson_locations`, `suspend_data`) and the status, the score and the
    time of this language version.
*   The row of the record of the default language also holds what all
    languages share: `completed`, `completed_at` and `progress`. When the
    learner completes a translation, this row is completed as well. As long
    as the package has translations, the completion in this row stays and
    its progress only grows.

Whoever asks whether a learner completed a package reads the row of the
record of the default language.

..  _administration-hidden:

Hidden and deleted packages
===========================

The package records have the TYPO3 columns `hidden` and `deleted` (TCA
`enablecolumns.disabled` and `delete`). The editor sees the first one as the
switch :guilabel:`Package can be played` on the tab :guilabel:`Access`,
inverted: on means `hidden` = 0. Deleting a record sets `deleted` = 1 and
moves it to the recycler. Both columns come with the database update, see
:ref:`Columns for hidden and deleted packages
<installation-database-hidden>`.

*   The player plays no package record that is hidden or deleted. It shows
    the sentence "This learning module is not available at the moment." and
    writes a warning to the log. Saves for it are refused.
*   A hidden or deleted translation is skipped: the file of the default
    language is played.
*   The learners' rows in `tx_lms3scormplayer_domain_model_userscormpackage`
    stay as they are. Nothing in them is changed or removed.
*   A package that is shown again, or restored from the recycler, plays
    again. The learners continue with their saved data.
*   The unpacked folder of a hidden package stays. The folder of a deleted
    package is removed by :ref:`the cleanup command
    <administration-cleanup>`.

Code of other extensions that reads the package table with the query
builders of TYPO3 now gets only package records that are neither hidden nor
deleted. See :ref:`Reading package records <developer-package-records>`.

..  _administration-save-requests:

Who may save
============

The player in the browser saves with a POST request to the page it is on,
with the page type `1776776`. The player makes the address of this request
when it shows the page. The address names the package and the mode, and it
carries a token that is valid for this page, this package and this mode
only. The token is made with the encryption key of the installation.

In the mode for all visitors the address names the mode the player chose for
the visitor: the mode for learners for a visitor who is logged in, the mode
for guests for everyone else.

The server accepts a save in two cases: the token is valid, or, without a
valid token, a player element with this package and this mode is on the page
and the visitor may see it. A player element for all visitors counts for
both modes. In the mode for learners the server also asks for a logged-in
frontend user. A user whose account was disabled or deleted during the
session counts as not logged in.

Every other save is answered with the status 403 and is not stored. A save
for a package record that is hidden, deleted or missing is answered with the
status 404. A request that is not a POST with the values of the SCORM
runtime is answered with the status 400.

..  _administration-guests:

Guests
======

A player in the mode :guilabel:`Guests (without a login; also logged-in
users are guests here)` stores nothing about guests on the server: no
status, no score and no time. The same holds for a visitor who is not logged
in, in the mode :guilabel:`All visitors (logged-in learners saved, everyone
else as a guest)`.

The place of a guest in a module (the location and the suspend data) is kept
in the local storage of the browser, separately for each package. With local
storage nothing is sent to the server for a guest, unless another extension
asks for the saves of guests (see below). The place therefore stays in this
browser on this device. The entry is named `lms3scormplayer.guest.<uid>`,
with the uid of the package record whose file is played.

Browsers that do not allow local storage send the saves of a guest to the
server, which keeps the place in cookies:

*   two cookies for each package: `scp_gid_<number>_ld` with the locations
    and `scp_gid_<number>_sd` with the suspend data. The number is the uid
    of the package record whose file is played, times 1000.
*   set with the first save that carries suspend data, and kept for 30 days
    from the last save,
*   for the path `/`, with the attributes `HttpOnly` and `SameSite=Lax`, and
    `Secure` when the page is served over HTTPS,
*   with room for about 4 KB each. A module with a larger state cannot
    resume in such a browser.

The server writes and reads the cookies as JSON. Cookies of older versions,
in the format of PHP's :php:`serialize()`, are read by a parser that accepts
a list of texts or one text and nothing else, never by
:php:`unserialize()`.

Guests who come back with cookies of an older version of the player are
taken over into the local storage once.

..  _administration-guests-saves:

When an extension asks for the saves of guests
----------------------------------------------

The player itself never sends the saves of guests to the server. Another
extension can ask for them through an event, see
:ref:`The saves of guests <developer-events-guests>`. The extension LMS3
SCORM Report does this when its administrator switches on recording guests.
Without such an extension nothing changes.

When an extension asks for them:

*   The browser of a guest sends every save to the server, as it does for a
    logged-in learner. Each save is one request more for the server.
*   The browser makes a random identifier for the guest, for example
    `3f9a1c0b7d2e4a6f8c1b5e9d0a7f3c2b`, and keeps it in the entry
    `lms3scormplayer.guest.<uid>` of its local storage, in the field
    `guest`. It is sent with every save of this package. It is no name and
    no account, and it stays in this browser. A browser without local
    storage makes a new identifier with every page view, so each page view
    is another guest.
*   The player still stores nothing. It hands each save to the extension
    that asked, and that extension decides what it keeps. Its manual says
    what that is. An identifier kept in the browser can need the consent of
    the visitor; check this with your privacy policy.
*   A browser with local storage keeps the state there as before, and the
    server sets no cookies for it. A browser without local storage still
    gets the cookies.

Whether the saves are wanted is decided when the page is made and printed
into it. A page in the page cache keeps the decision it was made with:
after an extension starts or stops asking, clear the page caches.

..  _administration-logging:

Logging
=======

The player writes these entries through the logging of TYPO3. Where
they end up depends on the logging configuration of the installation, see
`Configuration of the logging system
<https://docs.typo3.org/permalink/t3coreapi:logging-configuration>`_.

..  t3-field-list-table::
    :header-rows: 1

    -   :Level: Level
        :Logger: Logger (class)
        :Message: Message and reason

    -   :Level: warning
        :Logger: :php:`LMS3\Lms3scormplayer\Service\ScormPlayerService`
        :Message:
            `SCORM package {package}: {count} file(s) not unpacked, the web
            server could run them or read them as configuration: {files}`

            Files of a package were left out, see
            :ref:`Files that are not unpacked <administration-file-filter>`.

    -   :Level: error
        :Logger: :php:`LMS3\Lms3scormplayer\Controller\ScormPlayerController`
        :Message:
            `Status, score and time of a SCORM package were not saved. Is
            the database up to date (Analyze Database Structure)? {message}`

            The database lacks columns, see
            :ref:`What happens when columns are missing
            <installation-database-missing-columns>`.

    -   :Level: warning
        :Logger: :php:`LMS3\Lms3scormplayer\Controller\ScormPlayerController`
        :Message:
            `The SCORM package {package} of a player on page {page} cannot be
            shown: the record or its ZIP file is missing.`

            Also written when the package record is hidden or deleted. The
            page shows a sentence in place of the player, see
            :ref:`The three modes <editor-modes>`.

    -   :Level: error
        :Logger: :php:`LMS3\Lms3scormplayer\Service\ScormPlayerService`
        :Message:
            `SCORM package {package} was not unpacked: not every file of it
            could be written to {folder}`

            Nothing was put in place. The next page view tries again.

Not logged are a ZIP file that cannot be opened and a save that was refused.

..  _administration-security:

Security notes
==============

*   **A package is code.** The HTML and the JavaScript of a package are
    unpacked into the public folder. With the default settings they run in
    the browser under the address of your website, in the same origin as the
    site itself. A script of a package can do in the browser of a visitor
    what a script of your site can do, for a logged-in user with the session
    of that user. Upload only packages from sources you trust.
*   **Some files of a package are never unpacked:** PHP and other scripts
    the web server would run, configuration files of web servers and of PHP,
    and paths that lead out of the folder of the package. See
    :ref:`Files that are not unpacked <administration-file-filter>`.
*   **Unpacked files are public.** The web server delivers them directly to
    everybody who knows their address. The mode for logged-in learners
    protects the saved data of the learners, not the files of the package.
    Hiding or deleting a package record does not remove its unpacked
    files.
*   **The save address is bound to page, package and mode.** A visitor
    cannot save for a package or in a mode that the page does not show. See
    :ref:`Who may save <administration-save-requests>`.
*   **The identifier of a guest proves nothing.** When an extension asks
    for the saves of guests, any visitor who can load the page can send
    saves with any identifier. It tells guests apart, it does not tell who
    they are, and nobody can be held to it.
*   **Saved state is data from outside.** It comes from the package or from
    the browser. The player hands it to the script of the page as complete
    JavaScript string literals. Templates of your own must do the same, see
    :ref:`Templates <developer-templates>`. The player reads the state it
    stored in the database with :php:`unserialize()` without classes
    (`allowed_classes` false), and the cookies of guests never with
    :php:`unserialize()`.
*   **Unpacking suspend data stops at 8 MB.** The progress decoders for
    Rise, iSpring and VIWIS unpack compressed suspend data. A crafted save
    of a few hundred kilobytes could otherwise make the server build
    hundreds of megabytes. They stop when the unpacked text is longer than
    8 MB (8,388,608 bytes) and then read no progress from it. Suspend data
    of a real package unpacks to far less, see
    :ref:`The decoders of the extension <developer-decoders-shipped>`.
