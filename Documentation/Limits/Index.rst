:navigation-title: Limits

..  include:: /Includes.rst.txt

..  _limits:

==========================
Limits and known behaviour
==========================

..  contents:: On this page
    :local:

..  _limits-one-sco:

One learning unit for each package
==================================

The player plays one learning unit (SCO) of a package: the first resource of
the manifest that is marked as a SCO. It reads only the resources of the
manifest. It does not read the organisation of the package, and it does not
move from one learning unit to the next. Further learning units of a package
are unpacked, but the player does not start them.

..  _limits-sequencing:

No sequencing of SCORM 2004
===========================

The player does not read the sequencing rules of a SCORM 2004 manifest, and
the script of the page does not act on navigation requests of a package. A
package that relies on them does not work as intended.

..  _limits-not-handed-back:

What a package gets back on the next visit
==========================================

At its start a package gets two saved values: the location
(`cmi.core.lesson_location` in SCORM 1.2, `cmi.location` in SCORM 2004) and
its suspend data (`cmi.suspend_data`).

It does not get back the stored status, the score or the time. A package
that wants to show the result of an earlier attempt has to keep it in its
suspend data.

It also gets no name and no ID of the learner. A package that asks for them
gets an empty value.

..  _limits-location:

Which location is handed back
=============================

The player keeps a list of the locations a package reported. Each location
is in the list once, at the position of its first report. The package gets
back the last entry of the list.

A learner who goes from page 1 to page 3, returns to page 2 and leaves
therefore gets page 3 as the location on the next visit. Packages that
resume from their suspend data are not affected.

..  _limits-progress:

Progress in percent only for some packages
==========================================

The player knows a progress in percent only when a
:ref:`progress decoder <developer-decoders>` can read the suspend data of
the package, or when a SCORM 2004 package reports `cmi.progress_measure`.
For every other package the progress is 0 until the package is completed
and 100 after that.

The decoders for Rise, iSpring and VIWIS read nothing from suspend data that
unpacks to more than 8 MB. The progress then comes from
`cmi.progress_measure`, if the package reports it, or stays as it was.

..  _limits-scorm12-completion:

SCORM 1.2 packages that never report a status
=============================================

When a SCORM 1.2 package has set no status by the end of a session, the
SCORM runtime in the browser reports the status `completed` in its place.

*   For a package with a progress decoder this does not count. Such a
    package is completed when the decoder counts 100 percent or when the
    package sets `completed` or `passed` itself.
*   For a package without a progress decoder it counts: the learner's row
    is marked as completed when the learner leaves the page. The column
    `completion_status` stays empty, because the package reported nothing.

..  _limits-authoring-tools:

Packages behave differently
===========================

What a learner experiences depends on the package and on the tool it was
made with:

*   Whether it continues at the saved place, asks first or starts again.
*   When it reports `completed` or `passed`, and whether it reports a score.
*   How often it saves.
*   Whether it understands the place a learner saved in an older version of
    the same package.

The player hands over and stores what the package reports. It does not
correct it.

..  _limits-next-link:

The link to go on
=================

The :guilabel:`Link after completion` of the content element appears above
the player (CSS class `scorm-next-link`). It is hidden at first, and the
script of the page shows it when the package reports its completion during
the visit:

*   SCORM 1.2: the package sets `cmi.core.lesson_status` to `completed` or
    `passed`.
*   SCORM 2004: the package sets `cmi.completion_status` to `completed`.
    `cmi.success_status` with `passed` alone does not show it.

A logged-in learner whose row is completed already sees the link at once
when the page opens. For a translated package a completion in another
language counts as well. A guest sees the link only when the package
reports its completion during the visit. A content element without a link
renders no block.

The fields of the content element are the settings `settings.link` and
`settings.linkLabel`. A field that is empty in the content element keeps
the value of the TypoScript setup, see
:ref:`Defaults for the player elements <administration-settings-defaults>`.

..  _limits-fit-content:

Fit the height to the content
=============================

With :guilabel:`Fit the height to the content` the script of the page reads
the height of the module in the frame and sets the height of the frame to
it, at least 300 pixels. It measures again whenever the module changes its
size.

*   The browser lets the page look into the frame only when the package is
    served from the same website (protocol, host name and port). With a
    package from another address, for example through the setting
    :confval:`iframeDomain <settings-iframeDomain>`, the frame keeps the height
    of :guilabel:`Height of the player (pixels)`.
*   Most authoring tools make modules that fill the window and scroll
    inside. Such a module has no height of its own, and the frame keeps
    the height of the content element.
*   A module whose height depends on the height of the frame (100 percent of
    the window plus a margin) would make the frame grow without end. After
    ten steps up in a row the script stops and the frame keeps its height.
    The next loading of the module starts the count again.

..  _limits-one-player-per-page:

One player on a page
====================

The script of the page creates one API object for the page (`window.API` or
`window.API_1484_11`) and one set of saved values, and its inline scripts
have fixed identifiers. Two player elements on the same page share them. Put
each player on a page of its own.

..  _limits-login:

No login form in the player
===========================

In the mode :guilabel:`Logged-in learners (frontend users)` a visitor who is
not logged in sees a sentence that asks to log in, in place of the player.
The mode :guilabel:`All visitors (logged-in learners saved, everyone else as
a guest)` plays the package for such a visitor as a guest. The player has no
login form of its own.

..  _limits-files:

Files and folders
=================

*   The ZIP file must be in the file storage `fileadmin`.
*   Unpacked files are delivered by the web server to everybody who knows
    their address, also for players in the mode for logged-in learners, and
    also when the package record is hidden or deleted.
*   The unpacked folder of a hidden or deleted package stays until the
    :ref:`cleanup command <administration-cleanup>` runs. It removes the
    folder of a deleted package, not that of a hidden one.
*   A package that needs a file the player
    :ref:`does not unpack <administration-file-filter>`, for example a PHP
    script, does not work completely.

..  _limits-reports:

No reports
==========

The extension stores the data of the learners and dispatches events. It has
no backend module, no export and no list of results in the frontend. The
table of the learners' rows is hidden in the module
:guilabel:`Content > Records`.

Reports are made by other extensions from the events, for example LMS3
SCORM Report (`lms3scormreport`).
