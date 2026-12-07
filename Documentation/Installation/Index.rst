:navigation-title: Installation

..  include:: /Includes.rst.txt

..  _installation:

============
Installation
============

..  contents:: On this page
    :local:

..  _installation-ter:

Install from the TYPO3 Extension Repository
===========================================

The extension is in the TYPO3 Extension Repository (TER) with the key
`lms3scormplayer`:
`extensions.typo3.org/extension/lms3scormplayer
<https://extensions.typo3.org/extension/lms3scormplayer>`__.
Each release there is a ZIP file, :file:`lms3scormplayer_<version>.zip`.

TYPO3 without Composer
    In :guilabel:`System > Extensions`, choose :guilabel:`Get Extensions`,
    search for `lms3scormplayer` and click :guilabel:`Import and Install`.
    Or download the ZIP from the TER, upload it in
    :guilabel:`System > Extensions` with :guilabel:`Upload Extension`, and
    activate the extension.

TYPO3 with Composer
    The extension is not on Packagist. Download the ZIP from the TER,
    unpack it into the folder :file:`packages/lms3scormplayer/` of the
    installation, make the folder :file:`packages/` known to Composer once,
    and require the extension:

    ..  code-block:: bash

        composer config repositories.local '{"type": "path", "url": "packages/*"}'
        composer require lms3/lms3scormplayer:^14.0

    The ZIP knows its version, so the installation needs no development
    versions. For an update, replace the folder with the new ZIP and run
    `composer update lms3/lms3scormplayer`.

The source code of every release is on GitHub:
`github.com/learntube/lms3scormplayer
<https://github.com/learntube/lms3scormplayer>`__. That repository is a
mirror with one commit and one tag for each release; the development
happens in an internal repository. Report problems there as issues.

..  _installation-database:

Update the database
===================

The extension has two tables:

*   `tx_lms3scormplayer_domain_model_scormpackage`: the package records.
*   `tx_lms3scormplayer_domain_model_userscormpackage`: one row for each
    learner and package, see
    :ref:`Data stored for each learner <administration-learner-data>`.

Create the tables after the installation. Compare the database again after
every update of the extension, because updates add columns. Use one of these
two ways:

*   On the command line:

    ..  code-block:: bash

        vendor/bin/typo3 extension:setup

*   In the backend: :guilabel:`System > Maintenance`, card
    :guilabel:`Analyze Database Structure`.

See also `Database analyzer in TYPO3 Explained
<https://docs.typo3.org/permalink/t3coreapi:database-analyser>`_.

..  _installation-database-missing-columns:

What happens when columns are missing
-------------------------------------

Status, score and time spent have columns of their own. They came with a
later version of the extension:

..  code-block:: text

    completion_status, success_status, score_raw, score_min, score_max,
    score_scaled, time_spent, visit_base, visit_id, visit_save, last_access

When the extension was updated but the database was not, the player cannot
write these columns. With every save of a learner it then does two things:

#.  It writes an error to the TYPO3 log:

    ..  code-block:: text

        Status, score and time of a SCORM package were not saved. Is the
        database up to date (Analyze Database Structure)?

    The message of the database follows this text.

#.  It saves the rest once more without these columns: the place in the
    module, the completion and the progress.

Learners can go on and resume in this state. Status, score and time spent of
these saves are lost. Update the database as soon as this error is in the log.

..  _installation-database-unique-key:

One row for a learner and a package
-----------------------------------

The table of the learners' rows has the unique key `learner_package` for
learner and package. In older versions two requests at the same moment could
create two rows for one learner and one package. While such rows exist, the
database update on the command line leaves the key out and reports no
error.

The upgrade wizard :guilabel:`SCORM player: one row for a learner and a
package` makes one row of them. The row with the latest save stays and keeps
its place in the module, its status and its score. It takes the completion
(with the earliest time of completion) and the highest progress of all of
them, and the sum of their time spent. Run the wizard, then update the
database once more:

..  code-block:: bash

    vendor/bin/typo3 upgrade:run lms3scormplayer_mergeDuplicateLearnerRows
    vendor/bin/typo3 extension:setup

In the backend the wizard is in :guilabel:`System > Upgrade`, card
:guilabel:`Upgrade Wizard`. It is offered only while such rows exist.

..  _installation-database-hidden:

Columns for hidden and deleted packages
---------------------------------------

The table of the package records has the columns `hidden` and `deleted`.
TYPO3 creates them from the TCA of the extension, with the database update
above. They came with a later version of the extension. Until the database
has them, the player cannot read a package record: the player and every
save fail with a database error. Update the database right after
the update of the extension.

Existing package records get 0 in both columns: they stay visible and are
played as before. See :ref:`Hide or delete a package <editor-hide>`.

..  _installation-typoscript:

TypoScript
==========

There is nothing to include. The file :file:`ext_localconf.php` of the
extension adds its TypoScript constants and its TypoScript setup to every
site of the installation. The setup holds:

*   the configuration of the player (`plugin.tx_lms3scormplayer_scormplayeriframe`),
*   the page type `1776776`, to which the player in the browser sends its
    saves.

The settings an administrator can change are described in
:ref:`TypoScript settings <administration-settings>`. The extension has no
extension configuration (no :file:`ext_conf_template.txt`), so it is not
listed in :guilabel:`System > Settings`, card
:guilabel:`Extension Configuration`.

..  _installation-minimal-setup:

A minimal setup
===============

The test installation of the extension shows how little is needed:

*   A site that uses `typo3/fluid-styled-content` to render content, and
    `typo3/felogin` for the login of the learners.
*   This TypoScript for the pages:

    ..  code-block:: typoscript
        :caption: TypoScript setup of the site

        page = PAGE
        page.10 < styles.content.get

No theme, no CSS framework and no jQuery are needed.

..  _installation-first-package:

Check the installation
======================

#.  Upload a SCORM package and create a package record for it, see
    :ref:`For editors <editor>`.
#.  Place the content element :guilabel:`LMS3: SCORM player` on a page, with
    the mode :guilabel:`Guests (without a login; also logged-in users are
    guests here)`.
#.  Open the page in the frontend. The package starts in a frame.
#.  Look into the public folder of the website. It now has a folder
    :path:`scorm` with one folder for the package, see
    :ref:`Where packages are unpacked <administration-unpacking>`.
