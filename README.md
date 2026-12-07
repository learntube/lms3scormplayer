# LMS3 SCORM Player

TYPO3 extension `lms3scormplayer` (Composer package `lms3/lms3scormplayer`).

It plays SCORM 1.2 and SCORM 2004 packages on pages of a TYPO3 website. It
unpacks the uploaded ZIP file and shows the package in a frame. For every
logged-in frontend user it stores where the learner stopped, whether the
package is completed, the progress, the status and the score the package
reported, and the time spent. Guests can use a package without a login;
the player stores nothing about them on the server. A content element is
for logged-in learners, for guests, or for all visitors (logged-in learners
saved, everyone else as a guest). Package records can be hidden, and deleted
ones restored from the recycler; the learners' data stays. The labels of
the backend and the texts of the player are in English, German and
Brazilian Portuguese (pt_BR). Another extension can
ask for the saves of guests (without a name) through an event, for example
for a report.

- TYPO3 Extension Repository: https://extensions.typo3.org/extension/lms3scormplayer
- Manual: https://docs.typo3.org/p/lms3/lms3scormplayer/main/en-us/
- Source and issues: https://github.com/learntube/lms3scormplayer
- Product page: https://www.lms3scorm.com/scorm-player

The repository on GitHub is a mirror of the releases: one commit and one tag
for each release. The development happens in an internal repository, so
pull requests on GitHub are not merged there; please open an issue instead.

## Requirements

- TYPO3 14.3 (14.3.0 to 14.3.99)
- PHP 8.2 or newer, with the extensions `zip`, `simplexml` and `mbstring`
- MySQL or MariaDB
- The ZIP files of the packages in the file storage `fileadmin`
- A public folder PHP can write to (the packages are unpacked to `scorm/` in it)

## Installation

Without Composer: in System > Extensions choose "Get Extensions", search for
`lms3scormplayer` and click "Import and Install". Or download the ZIP
`lms3scormplayer_<version>.zip` from the TER and upload it there with
"Upload Extension".

With Composer (the extension is not on Packagist): unpack the ZIP from the
TER into `packages/lms3scormplayer/` and run

```bash
composer config repositories.local '{"type": "path", "url": "packages/*"}'
composer require lms3/lms3scormplayer:^14.0
vendor/bin/typo3 extension:setup
```

Update the database again after every update of the extension
(`vendor/bin/typo3 extension:setup`, or System > Maintenance, "Analyze
Database Structure"): updates add columns, for example `hidden` and
`deleted` of the package table. There is no TypoScript to include: the
extension adds its own. The extension has no extension configuration.

## What an editor does

1. Upload the ZIP file of the package in the module "Media".
2. Create a record "SCORM package" and choose the ZIP file in it
   ("SCORM package (ZIP file)").
3. Place the content element "LMS3: SCORM player" on a page, choose the
   package and who uses the player ("Logged-in learners (frontend users)",
   "Guests (without a login; also logged-in users are guests here)" or
   "All visitors (logged-in learners saved, everyone else as a guest)").
   Height of the player and a link after completion are optional.

## Package builder

Add-ons that make SCORM packages in TYPO3 (PDF slideshows, the Creator) use the classes in
`Classes/Builder/`: put the package together (`PackageFolder`), add the SCORM 1.2 adapter, manifest and ZIP
(`ScormPackageWriter`), and make the ZIP the package of a record (`PackagePublisher`). See
[For developers](Documentation/Developer/Index.rst), *Building packages*.

## Documentation

The manual is in [Documentation/](Documentation/Index.rst):

- [Introduction](Documentation/Introduction/Index.rst): what is supported, requirements
- [Installation](Documentation/Installation/Index.rst)
- [For editors](Documentation/Editor/Index.rst)
- [Administration](Documentation/Administration/Index.rst): settings, unpacked files, stored data, security notes
- [For developers](Documentation/Developer/Index.rst): events (also for the saves of guests), reading package records, save headers, progress decoders, templates, tests
- [Limits and known behaviour](Documentation/Limits/Index.rst)

Render it locally, in this folder:

```bash
docker run --rm --pull always -v $(pwd):/project -it ghcr.io/typo3-documentation/render-guides:latest --config=Documentation
```

The pages are written to `Documentation-GENERATED-temp/`.

## Tests

The tests are not in the ZIP (`.gitattributes` marks them `export-ignore`);
run them from a Git checkout.

In a TYPO3 project that has PHPUnit 11 installed and the extension as a Git
checkout (through a Composer repository of the type `path`):

```bash
vendor/bin/phpunit -c vendor/lms3/lms3scormplayer/phpunit.xml.dist
```

Or in a checkout of the extension:

```bash
composer install --no-plugins
vendor/bin/phpunit
```

## Licence

GPL-2.0-or-later, see [LICENSE](LICENSE). The bundled SCORM runtime
`Resources/Public/JavaScript/scorm-again.js` is under the MIT licence, see
`Resources/Public/JavaScript/scorm-again.js.LICENSE.txt`.

## The ZIP, and the test alone

`php Build/release-zip.php` builds the ZIP of the extension, the file of the release in the TER:
`build/lms3scormplayer_<version>.zip`, the files of the commit without what `.gitattributes` marks `export-ignore`,
the version of `ext_emconf.php` in `composer.json`.
`Build/solo-test.sh build/lms3scormplayer_<version>.zip` installs it alone in a fresh TYPO3 14, with Composer and
without (classic mode), and runs `Build/solo-test/smoke.php` there.
