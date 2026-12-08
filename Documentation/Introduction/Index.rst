:navigation-title: Introduction

..  include:: /Includes.rst.txt

..  _introduction:

============
Introduction
============

..  contents:: On this page
    :local:

..  _introduction-what-it-does:

What the extension does
=======================

The extension plays SCORM packages on pages of a TYPO3 website.

An editor uploads a package as a ZIP file, creates a record for it and places
the content element :guilabel:`LMS3: SCORM player` on a page. When a page with
the player is opened for the first time, the player unpacks the ZIP file into
the public folder of the website. It shows the package in a frame (an iframe)
and gives it the SCORM API, the JavaScript object through which a package
reports to a learning platform.

For a logged-in frontend user the player stores:

*   the place in the module where the learner stopped, so that the package
    can continue there,
*   whether the package is completed, and when it was completed,
*   the progress in percent,
*   the status and the score the package reports,
*   the time the learner spent with the package.

A content element can also be set up for guests. Guests need no login, and
the player stores nothing about them on the server. Another extension can
ask for the saves of guests, without a name, see
:ref:`When an extension asks for the saves of guests
<administration-guests-saves>`.

..  _introduction-supported:

What is supported
=================

*   Packages of SCORM 1.2 and of SCORM 2004. The manifest of the package
    (:file:`imsmanifest.xml`) says which version it is. A SCORM 2004 package
    gets the API object `API_1484_11`, a SCORM 1.2 package the object `API`.
*   Three modes for each content element: for logged-in learners
    (frontend users), for guests, and for all visitors (logged-in learners
    are saved, everyone else is a guest).
*   Resuming: on the next visit the package gets back the saved location
    and its suspend data (the state a package saves for itself).
*   Translated packages: a package record can have a ZIP file of its own for
    each language. A package completed in one language counts as completed in
    all languages.
*   Hidden packages: a package record can be switched off, and a deleted one
    can be restored from the recycler. The saved data of the learners stays.
*   The height of the player, a height that follows the module, and a link
    that appears once the learner completed the module, set in each content
    element. On a phone a frame of a fixed height is at most as high as the
    window.
*   Labels of the backend and the texts of the player on the website in
    English, German and Brazilian Portuguese (`pt_BR`).
*   Progress in percent for packages whose saved state one of the
    :ref:`progress decoders <developer-decoders>` can read, and for
    SCORM 2004 packages that report `cmi.progress_measure`.
*   :ref:`Events <developer-events>` tell other extensions when a learner's
    state was saved and when a learner completed a package. Two more events
    let an extension ask for the saves of guests and receive them.

The player needs no jQuery and no CSS framework on the page. The SCORM runtime
it uses in the browser (:file:`Resources/Public/JavaScript/scorm-again.js`,
MIT licence) is part of the extension. The player loads nothing from other
servers.

..  _introduction-not-supported:

What is not supported
=====================

*   A package with several learning units: the player plays the first one
    only.
*   Sequencing and navigation of SCORM 2004. The player gives a SCORM 2004
    package the run-time API and stores what the package reports, but it
    does not read the sequencing rules and does not act on navigation
    requests.
*   Other standards such as AICC, xAPI (Tin Can) or cmi5. The player offers
    only the SCORM API objects `API` and `API_1484_11`.
*   Reports. The extension stores the data of the learners in one table and
    announces every save with an event. It has no backend module and no
    list of results.
*   A login. The mode :guilabel:`Logged-in learners (frontend users)` needs
    a frontend login from elsewhere, for example the TYPO3 login form.

The chapter :ref:`Limits and known behaviour <limits>` has the details.

..  _introduction-requirements:

Requirements
============

TYPO3
    Version 14.3. :file:`composer.json` requires `typo3/cms-core`,
    `typo3/cms-extbase`, `typo3/cms-fluid` and `typo3/cms-frontend` in
    `^14.3`; :file:`ext_emconf.php` allows 14.3.0 to 14.3.99.

PHP
    8.2 or newer, as TYPO3 14.3 requires. The checks of the extension run on
    PHP 8.4.

PHP extensions
    `zip`, to unpack the packages. `simplexml`, to read the manifest of a
    package and the settings of a player element. `mbstring`, for two of the
    progress decoders (iSpring and VIWIS). :file:`composer.json` requires
    all three (`ext-zip`, `ext-simplexml`, `ext-mbstring`), so Composer
    checks them when the extension is installed.

Database
    MySQL or MariaDB. The player creates the row of a learner with
    :sql:`INSERT IGNORE`, a statement of these two database systems.

File system
    PHP must be able to create and fill a folder in the public folder of the
    website (default: :path:`scorm`). The web server must deliver the files in
    it as they are.

File storage
    The ZIP files of the packages must be in the file storage
    :path:`fileadmin`. The player reads a ZIP file at
    :file:`<public folder>/fileadmin/<path of the file>`.

Frontend users
    Only for the modes :guilabel:`Logged-in learners (frontend users)` and
    :guilabel:`All visitors (logged-in learners saved, everyone else as a
    guest)`: frontend users (`fe_users`) and a way for them to log in. The player reads the fields `first_name`
    and `last_name` of the user.

..  _introduction-scorm-tools:

The SCORM Tools for TYPO3 Ecosystem
===================================

The **SCORM Player** is part of the modular **SCORM Tools for TYPO3** series
developed by **LEARNTUBE GmbH** for the **LMS3 E-Learning Management System**:

*   **SCORM Player** – Standalone playback of SCORM 1.2 & 2004 learning
    packages (`Live Demo <https://www.lms3scorm.com/scorm-player>`__)
*   **Additional SCORM Extensions & LMS3** – Reporting, course management,
    and full e-learning workflows for TYPO3
    (`Overview at www.lms3scorm.com <https://www.lms3scorm.com/>`__)
