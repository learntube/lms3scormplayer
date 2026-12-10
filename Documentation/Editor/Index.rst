:navigation-title: For editors

..  include:: /Includes.rst.txt

..  _editor:

===========
For editors
===========

You put a SCORM package on a page in three steps:

#.  :ref:`Upload the ZIP file <editor-upload>` of the package.
#.  :ref:`Create a package record <editor-package-record>` and choose the ZIP
    file in it.
#.  :ref:`Place the player <editor-content-element>` on a page and choose the
    package and the mode.

..  contents:: On this page
    :local:

..  _editor-upload:

Upload the ZIP file
===================

#.  Open the module :guilabel:`Media`.
#.  Upload the ZIP file into a folder of the file storage `fileadmin`.

Upload the ZIP file as the authoring tool exported it. Do not unpack it. The
player finds the start of the package through the file
:file:`imsmanifest.xml` inside the ZIP file.

The ZIP file must be in `fileadmin`. The player does not find files of other
file storages.

..  _editor-package-record:

Create a package record
=======================

#.  Open the module :guilabel:`Content > Records` and choose the page or
    folder that should hold the record. Package records can be stored on
    pages of any type.
#.  Create a new record of the type :guilabel:`SCORM package`.
#.  Fill in the fields and save.

..  t3-field-list-table::
    :header-rows: 1

    -   :Field: Field
        :Description: What to enter

    -   :Field: :guilabel:`Name of the package`
        :Description:
            A name for the package. It is required. The backend lists the
            record under this name, and the frame of the player on the page
            gets it as its title.

    -   :Field: :guilabel:`SCORM package (ZIP file)`
        :Description:
            The ZIP file. Click :guilabel:`Create new relation` and choose the
            file you uploaded. The field takes exactly one file, and only a
            file with the ending `.zip`.

    -   :Field: :guilabel:`Language` (tab :guilabel:`Language`)
        :Description:
            The language of the record. Leave it as it is unless you
            :ref:`translate the package <editor-translate>`.

    -   :Field: :guilabel:`Package can be played` (tab :guilabel:`Access`)
        :Description:
            On by default. Switch it off to hide the package, see
            :ref:`Hide or delete a package <editor-hide>`.

..  note::
    The field :guilabel:`SCORM package (ZIP file)` has no upload button and
    takes no web address. Uploading inside the record is switched off. You
    can only choose a file that is in the file storage already. That is why
    the upload in the module :guilabel:`Media` comes first.

The package is not unpacked when you save the record. The player unpacks it
when a page with the player is opened for the first time.

..  _editor-content-element:

Place the player on a page
==========================

#.  Open the page in the module :guilabel:`Content > Layout`.
#.  Add a content element of the type :guilabel:`LMS3: SCORM player`.
#.  Open the tab :guilabel:`Plugin` and fill in the fields:

    *   :guilabel:`SCORM package`: choose the package record.
    *   :guilabel:`Who uses the player`: choose who the package is for, see
        :ref:`The three modes <editor-modes>`.
    *   The other fields are optional, see
        :ref:`Display, height and link <editor-frame-link>`.

#.  Save.

Use one player per page. Two players on the same page get in each other's
way, see :ref:`Limits and known behaviour <limits-one-player-per-page>`.

..  _editor-modes:

The three modes
===============

..  t3-field-list-table::
    :header-rows: 1

    -   :Mode: :guilabel:`Who uses the player`
        :Who: Who gets the package
        :Saved: What is kept

    -   :Mode: :guilabel:`Logged-in learners (frontend users)`
        :Who:
            Frontend users who are logged in.
        :Saved:
            The place in the module, completion, progress, status, score and
            time spent, in the database, for each user.

    -   :Mode: :guilabel:`Guests (without a login; also logged-in users are
            guests here)`
        :Who:
            Every visitor of the page. A visitor who is logged in is treated
            as a guest as well.
        :Saved:
            Only the place in the module, in the browser of the visitor.
            The player stores nothing on the server.

    -   :Mode: :guilabel:`All visitors (logged-in learners saved, everyone
            else as a guest)`
        :Who:
            Every visitor of the page.
        :Saved:
            For a visitor who is logged in, the same as in the mode for
            logged-in learners. For everyone else, the same as in the mode
            for guests.

In the mode for all visitors the player decides for each visitor, each time
the page is opened. A guest who logs in and opens the page again is a
learner from then on. The place the guest reached in the browser is not
taken over: the learner starts with the data saved for the account.

..  note::
    In the mode :guilabel:`Logged-in learners (frontend users)` a visitor who
    is not logged in sees the sentence "Please log in to open this learning
    module." in place of the player. The player has no login form of its own.

    A player whose package record is hidden, was deleted or has no ZIP file
    shows "This learning module is not available at the moment.", and so
    do a player whose ZIP file was removed from the file storage before the
    package was ever unpacked and a player for which no mode was chosen.

..  _editor-frame-link:

Display, height and link
========================

These fields of the content element are optional:

..  t3-field-list-table::
    :header-rows: 1

    -   :Field: Field
        :Description: What it does

    -   :Field: :guilabel:`Display`
        :Description:
            :guilabel:`In the content column` (the default): the frame is
            as wide as the content area of the page.
            :guilabel:`Full width of the window`: the frame reaches from the
            left edge of the window to the right one, and on every screen it
            is at most as high as the window. A module that scrolls inside
            has its scroll bar at the right edge of the window, where the
            scroll bar of a page is. How wide the content of the module is,
            the module decides.
            :guilabel:`Full screen, opened with a button`: the page shows a
            button, :guilabel:`Open the learning module` (:guilabel:`Continue
            the learning module` when the learner stopped in the middle). It
            opens the module over the whole screen, where the browser allows
            it, else over the whole window, with :guilabel:`Close` above it.
            Closing
            saves the place and the results and loads the page again, with
            the new progress. The package is only loaded when the learner
            opens it. Height and :guilabel:`Fit the height to the content`
            do not apply. See
            :ref:`Full width of the window <limits-full-width>` and
            :ref:`Full screen <limits-full-screen>`.

    -   :Field: :guilabel:`Height of the player (pixels)`
        :Description:
            The height of the frame, from 200 to 3000 pixels. A new content
            element has 1024. Empty: 1024 pixels, or the height your
            administrator set for all players. On a phone the frame is at
            most as high as the window, see
            :ref:`What a learner sees <editor-learner-view>`.

    -   :Field: :guilabel:`Fit the height to the content`
        :Description:
            The frame grows and shrinks with the module, at least 300
            pixels, and the page scrolls instead of the module. This suits
            modules that scroll like a web page, and modules that scroll
            their pages between bars of their own, such as a lesson of Rise
            or a module of the LMS3 SCORM Creator. Modules made of slides
            that scale to the window (Storyline, Captivate, iSpring) keep
            the height above. It works only for packages that are served
            from this website, see
            :ref:`Fit the height to the content <limits-fit-content>`.

    -   :Field: :guilabel:`Link after completion`
        :Description:
            A page, a web address or a record. The link appears above the
            player once the learner has completed the module, for example
            to the next page of a course. A logged-in learner who completed
            the module before sees it at once. Empty: no link, or the link
            your administrator set for all players.

    -   :Field: :guilabel:`Text of the link`
        :Description:
            The text of the link. Empty: the text your administrator set
            for all players, otherwise "Continue" ("Weiter" on a page in
            German, "Continuar" on a page in Brazilian Portuguese).

..  _editor-learner-view:

What a learner sees
===================

The package appears in a frame on the page. The frame is as wide as the
content area, or as the window, or the module opens over the whole window
after a button, see :guilabel:`Display` in
:ref:`Display, height and link <editor-frame-link>`. It is as high as the
field :guilabel:`Height of the player (pixels)` says, 1024 pixels without a
value, or it follows the module.

On a phone (a window narrower than 768 pixels, or a touch screen lower than
500 pixels, as a phone held sideways) a frame of a fixed height is at most as
high as the window, less the bars that stay at the top and the bottom of the
window (a sticky header, a cookie notice) and a little space, and at least 320
pixels. A module that fills its frame then has its navigation in view, and the
learner does not scroll the page and the module at once. A frame across the
whole window has this limit on every screen, as nothing beside it scrolls the
page. A frame that follows the module keeps the height of the module.

Everything inside the frame comes from the package: its navigation, its
sound, its questions. The player adds no navigation and no progress display
of its own. The only additions are the :guilabel:`Link after completion`
above the frame, when the content element has one, and the buttons to open
and close the module in full screen. The frame allows fullscreen and
autoplay, so that a video in the module (for example from YouTube or Vimeo)
can go fullscreen and starts when the learner clicks it.

When the learner comes back later, the package gets back the place where the
learner stopped. Whether it continues there, asks first or starts again is
decided by the package.

..  _editor-saved-learner:

What is saved for a logged-in learner
=====================================

In the mode :guilabel:`Logged-in learners (frontend users)`, and in the mode
for all visitors for a visitor who is logged in, the player saves every time
the package reports a value, and once more when the learner leaves the page.
It stores for each learner and package:

*   The place in the module: the locations the package reported, and the
    state the package saves for itself (suspend data).
*   Whether the package is completed, and the time of the completion.
*   The progress in percent. The player can work out a percentage only for
    some kinds of packages. For all others the progress stays at 0 until the
    package is completed and then jumps to 100.
*   The status the package reports: completed or incomplete, passed or
    failed.
*   The score the package reports, with the lowest and the highest possible
    score.
*   The time spent with the package, in seconds. Only the time counts in
    which the page was in front. A tab in the background or a minimised
    window does not count.
*   The time of the last save.

The extension has no list of these results in the backend. Ask your
administrator where they are shown in your installation.

..  _editor-saved-guest:

What is saved for a guest
=========================

In the mode :guilabel:`Guests (without a login; also logged-in users are
guests here)`, and in the mode for all visitors for a visitor who is not
logged in, only the place in the module is kept, and it is kept in the
browser of the guest. A guest who comes
back with the same browser can continue. A guest who uses another browser or
another device starts from the beginning.

The player stores nothing about guests on the server: no status, no score,
no time. You cannot find out who used the package or who completed it.

Another extension can ask the player for the saves of guests, for example
LMS3 SCORM Report when your administrator switched on recording guests.
Such a report then counts guests without a name, as "Anonymous user". The
player itself still stores nothing. Without such an extension nothing
changes. See :ref:`Guests <administration-guests>` for the details.

..  _editor-translate:

Translate a package
===================

A package record can be translated like other records. The translation has
its own name and its own ZIP file.

#.  Upload the ZIP file of the other language in the module
    :guilabel:`Media`.
#.  Open the module :guilabel:`Content > Records` and translate the package
    record into the other language.
#.  In the translation, enter the :guilabel:`Name of the package` and choose
    the ZIP file of that language as :guilabel:`SCORM package (ZIP file)`.

What happens on the website:

*   The player takes the file by the language in which the page is shown. If
    the package has a translation with a ZIP file for this language, that
    file is played and the name of the translation is used. Otherwise the
    file of the default language is played.
*   In the content element it makes no difference whether you choose the
    record of the default language or one of its translations. The player
    always starts from the record of the default language.
*   Completion and progress are shared. A learner who completed the package
    in one language has completed it in all languages.
*   The place in the module is kept separately for each language, because
    the files of two languages need not have the same structure. A place
    saved in one language is not used in another.

..  _editor-replace:

Replace a package with a new version
====================================

#.  Upload the new ZIP file in the module :guilabel:`Media`.
#.  Open the package record, remove the old file from
    :guilabel:`SCORM package (ZIP file)` and choose the new one.

The player unpacks the new file when a page with the player is opened the
next time.

You can also replace the file itself in the module :guilabel:`Media` with a
new file of the same name. The package record then needs no change: the
player notices that the size or the time of the file changed and unpacks it
again with the next page view, in place of the old content.

The saved places of the learners stay with the package record. A learner who
stopped in the old version comes back with that place, and the new version
gets it. If the structure of the module changed, the new version may not find
the place again. This depends on the package.

..  _editor-hide:

Hide or delete a package
========================

To take a package off the website for a while, open the package record,
switch off :guilabel:`Package can be played` on the tab :guilabel:`Access`
and save. In the module :guilabel:`Content > Records` you can also use the
button that hides a record.

To remove a package, delete the package record. It goes to the recycler, as
other records do, and can be restored from there (module
:guilabel:`Content > Recycler`, when the system extension Recycler is
installed).

What happens on the website:

*   A player with a hidden or deleted package shows "This learning module is
    not available at the moment." in place of the package. Saves for it are
    refused.
*   A hidden or deleted record of the default language takes all its
    translations off the website as well. A hidden or deleted translation
    alone is not played: the page then plays the file of the default
    language.
*   The saved data of the learners stays: the place in the module, the
    completion, the status, the score and the time.
*   Show the package again, or restore it from the recycler, and it plays
    again. The learners continue where they stopped.

The content elements that show the package are not changed. Remove them or
choose another package in them if the package does not come back.

..  note::
    Editors who are not administrators see the switch
    :guilabel:`Package can be played` only when their backend user group
    allows this field. Backend user groups are edited in the module
    :guilabel:`Administration > Users`.
