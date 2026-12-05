# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [3.1.2] - 2026-12-05

### Fixed

- Translation errors in CLI runs (scheduler, console commands, import scripts) no longer crash DataHandler with "Call to a member function set() on null"; the error is logged and reported as a non-session flash message.
- Translated values are clipped to the column's TCA `max`, so longer translations (e.g. `pages.subtitle`) no longer fail with "Data too long for column".

## [3.1.1] - 2026-11-28

### Changed

- Require `deepl/deepl-php` instead of the abandoned `deeplcom/deepl-php` package (same library, new Packagist name).

## [3.1.0] - 2026-11-28

### Changed

- **PHP 8.3–8.6 only:** `composer.json` and `ext_emconf.php` require `>=8.3 <8.7` (was `>=8.2 <8.6`); PHP 8.2 is no longer supported. CI quality matrix and functional jobs use 8.3–8.6; PHPStan baseline targets 8.3+; installation docs and README updated.

## [3.0.12] - 2026-09-12

### Fixed
- Images and other file references are no longer duplicated in translations. Translation now runs in `processDatamap_afterAllOperations`, after DataHandler resolved its remap stack: for a newly added relation the translation TYPO3 creates itself still carries an unresolved `NEW...` pointer to its default language record, so autotranslate did not recognise it and attached a second reference to the same record
- Reconnect translated references that already sit on a translated record but lost the pointer to their default language record, instead of adding yet another copy of the same file on every run

### Added
- `autotranslate:references:repair` command to clean up translated reference records left behind by earlier runs: duplicates of the same source record, unlinked copies, and pointers to records that no longer exist (which made the backend fail with `DatabaseDefaultLanguageException`). Reports by default, writes with `--apply`

### Tests
- Functional coverage that an image added to an already translated page is localized exactly once, and that an unlinked translated reference is reused instead of duplicated

## [3.0.11] - 2026-08-12

### Performance
- Skip the DeepL request entirely when a language is configured to translate into itself (identical `deeplSourceLang` and `deeplTargetLang`), which was billed without producing new content
- Compare stored source hashes on editor saves instead of trusting the submitted field list, so re-saving a record in the backend no longer re-translates fields whose text is unchanged
- Never send whitespace-only field values or blank HTML `title` attributes to DeepL
- Show the cached DeepL quota in the site configuration form instead of requesting usage from the API on every render

### Fixed
- Batch and scheduler runs no longer overwrite manually corrected translations (`l10n_state = custom`) while the source text is unchanged, matching the behaviour of the on-save path
- Determine whether file and inline references need translating from the reference records themselves when a save carries no reliable change information, instead of always translating them

### Added
- Report the characters DeepL billed: in the debug log per request, in the `autotranslate:batch:run` output, and in the scheduler task and backend module status for the last batch run
- Contribute the `autotranslate_*` tracking columns to the database schema for every table configured in `additionalTables` and `additionalReferenceTables`. Configured tables previously received the TCA fields but no columns, so translation silently did nothing until the columns were added to a site package by hand

### Tests
- Unit coverage for hash-based change detection on saves, custom-translation protection in batch runs, blank attribute handling, billed-character accounting, and schema contribution for configured tables

## [3.0.10] - 2026-07-18

### Tests
- Align CI with mpc-vidply: Docker `runTests.sh` runner, Codeception backend acceptance smoke test, PHP/YAML/TypoScript linters, quality matrix (PHP × TYPO3 13/14), functional DB matrix, and acceptance Docker job.
- Acceptance: add extension test that the Batch Translations backend module is registered in the module menu.

### Fixed
- Codeception acceptance: set `support_namespace: Support`, add Docker `--network-alias chrome`, and pass `TYPO3_PATH_*` to the acceptance PHP stack only (not the Codeception bootstrap container).
- Functional CI: require `typo3/testing-framework` ^9.3 for TYPO3 14; PostgreSQL CI uses `postgres` superuser; acceptance CI prefers Docker on GHA.
- PHPStan (TYPO3 13/14 matrix): scope the `ModifyButtonBarEvent::getRequest()` argument-type ignore so it no longer reports as unmatched on TYPO3 14.

## [3.0.9] - 2026-07-15

### Tests
- Functional TCA bootstrap and showitem integrity tests for batch/glossary tables and core-table autotranslate field overrides.

### Fixed
- Batch item TCA: use proper type key `1` and drop `crdate`/`tstamp` from showitem (fields were not defined in `columns`).

## [3.0.8] - 2026-07-06

### Changed
- Adopt TYPO3 coding standards (`typo3/coding-standards`): `.php-cs-fixer.dist.php`, `.editorconfig`, and `composer cs` / `composer cs:fix` scripts.
- Raise PHPStan to level 8 and remove the baseline; tighten typing across controllers, services, and utilities for TYPO3 13/14 compatibility.
- Enable SQLite for functional tests; switch PHP-CS-Fixer to `@PER-CS1x0` and drop deprecated `PHP_CS_FIXER_IGNORE_ENV`.

### Tests
- Remove obsolete `ReflectionMethod::setAccessible()` call in `MaskApiKeyTest` (deprecated in PHP 8.5).

## [3.0.7] - 2026-06-23

### Fixes
- Persist per-field source hashes on file/inline reference records when they are translated through the parent record's save, so batch and scheduler runs no longer re-evaluate already-translated reference fields as changed on every run (matters when the translation cache is disabled)

### Modernization
- Consolidate the change-detection ignore-field list into a single `TranslationScopeResolver::CHANGE_DETECTION_IGNORE_FIELDS` constant (previously duplicated in `Translator`)
- Remove dead code: an always-false null check in `Translator`, two inert `?? null` coalesces in the translation cache, and a superfluous second argument to `GeneralUtility::sanitizeLocalUrl()`

### Tests
- Add missing array/iterable PHPDoc value types throughout the codebase and trim the PHPStan baseline from ~170 entries to 7 (the rest cover Extbase generics and TYPO3 v13/v14 API differences); PHPStan level 6 runs clean

## [3.0.6] - 2026-06-23

### Security
- Enforce per-page and per-language backend authorization when queueing batch translations, so crafted requests can no longer enqueue (and have the scheduler translate) pages or languages the editor cannot access
- Require POST for the batch translation create action

### Fixes
- Populate the batch module's recursive item list from the resolved page id instead of an unreliable request argument
- Reset the DataHandler auto-translate suspension flag unconditionally so a failed copy no longer disables translation for the rest of the request
- Treat an empty configured DeepL target language as unset, raising a clear configuration error instead of an opaque API failure
- Avoid emitting duplicate translation placeholders for identical HTML attribute values
- Guard grid element container translation against cyclic `tx_gridelements_container` references
- Restore TYPO3 v13.4 compatibility for the glossary sync button: resolve the generic button at call time (v14 `ComponentFactory`, else v13.4 `GenericButton`) instead of constructor-injecting the v14-only `ComponentFactory`, which fatally broke the button bar listener (and the functional test container) on v13.4
- Remove a dead `FileBackend` fallback branch in cache-entry counting (the taggable-backend path already covers `FileBackend`); PHPStan is now clean on both TYPO3 13.4 and 14.x

### Compatibility
- Write extension logs through a dedicated `DatabaseTableWriter` instead of configuring the core `DatabaseWriter` with a `logTable` option, avoiding `DatabaseWriter::setLogTable()` (deprecated in TYPO3 v14.2, removed in v15); behaviour and the `tx_autotranslate_log` schema are unchanged
- Declare `extra.typo3/cms.Package.providesPackages` in `composer.json` to satisfy the TYPO3 v14.3 `ext_emconf.php` deprecation and prepare for v15 classic-mode metadata

### Performance
- Cache the DeepL usage/quota info shown in the backend module for a short period instead of calling the DeepL API on every module render

### Tests
- Add unit tests for HTML attribute deduplication and entity round-tripping, and for `L10nStateBuilder`
- Add functional tests for the create-authorization guard, changed-fields-only re-translation, custom `l10n_state` preservation, and `Records::updateRecord` null-write semantics
- Add a functional test for the reference-record translation flow (`Translator::translateReferenceRecord`) covering a directly saved `sys_file_reference` (localized alt/title and re-pointing to the localized parent)

## [3.0.5] - 2026-06-23

### Security
- Mask all but the last 4 characters of the DeepL API key in the backend module (the trailing portion of the key was previously shown in clear text)

### Fixes
- Fix backend module request handling so duplicate scalar parameters (e.g. `id`, `execute`) from query and body no longer merge into nested arrays (`array_merge_recursive` → `array_replace`)
- Harden the new-page root-level check against a missing or string `pid` value

### Performance
- Perform the DeepL usage/quota check only once per request instead of once per record during batch and on-save runs
- Resolve DeepL glossaries once per request (cached `listGlossaries` + lookup) instead of once per record and language
- Reduce redundant record fetches during batch content translation

### Database
- Add composite index `(pid, sys_language_uid)` on `tx_autotranslate_batch_item` (run the database analyzer after updating)

### Modernization
- Decompose the `Translator` class into focused, dependency-injected services (`DeeplTranslationClient`, `HtmlAttributeProcessor`, `L10nStateBuilder`, `TranslationScopeResolver`); the DeepL boundary is now isolated behind `DeeplTranslationClientInterface`
- Unify record write paths: `Records::updateRecord()` can now write `null` explicitly (opt-in), and the DataHandler hook routes through it instead of its own raw-connection writer
- Remove the unused FlexForm raw-text translation branch (FlexForm is carried verbatim via the `fieldsToCopy` setting, never translated as text)
- Remove dead code paths and tighten method visibility in `Translator` and `GlossaryBackendUtility`

### Tests
- Add a PHPUnit unit + functional test harness, PHPStan (level 6) configuration, and a GitHub Actions CI workflow
- Add unit tests for source-hash change detection, translation scope resolution, cache-key generation, HTML attribute round-tripping, API-key masking, and the DeepL client
- Add functional coverage of the on-save DataHandler translation flow using a faked DeepL client (no network calls)

### Documentation
- Document the `l10n_state = custom` tradeoff: manual target corrections are protected only while the source field is unchanged and are overwritten when the source changes

## [3.0.4] - 2026-06-11

### Features
- Add per-field `autotranslate_source_hash` tracking on source records; batch and scheduler runs now skip unchanged translatable fields when `translateChangedFieldsOnly` is enabled
- Continue reference translation when only child records (e.g. FAL alt/title) changed, without re-translating unchanged parent text fields

### Database
- Add `autotranslate_source_hash` column to `pages`, `tt_content`, `tx_news_domain_model_news`, and `sys_file_reference`

## [3.0.3] - 2026-06-11

### Features
- Respect `l10n_state` custom fields on existing translations: manually customized target fields are skipped unless the corresponding source field changed in the current save
- Translate reference records on direct save (e.g. `sys_file_reference` alt/title edits) when the parent reference column is configured for autotranslate
- Apply changed-fields-only and custom-field filtering to reference child translations

## [3.0.2] - 2026-06-11

### Features
- Add extension setting `translateChangedFieldsOnly` (enabled by default): on record updates, only changed translatable fields are sent to DeepL; new records and first localizations still translate all configured fields
- Skip DeepL API validation when an update has no relevant field changes

## [3.0.1] - 2026-06-11

### Security
- Enforce POST-only batch and log mutations in the backend module; reject legacy GET mutation URLs
- Add per-item authorization checks for batch execute, delete, and reset actions (page and language access)
- Redact translated field content from debug logs; log field names and counts only
- Register `deepltranslate_core` XCLASS only when that extension is loaded

### Fixes
- Fix DeepL API quota check for keys without character limits (`charactersLeft === null`)
- Remove erroneous multi-record selection event dispatch on module page load

## [3.0.0] - 2026-02-07

### Breaking Changes
- Dropped support for TYPO3 11 and 12; now requires TYPO3 13.4 LTS or 14
- Dropped support for PHP < 8.2; now requires PHP 8.2 - 8.5
- Removed all TYPO3 11/12 compatibility code (version checks, old TCA formats)

### Features
- Added "Create only" translation mode — only creates missing translations, never overwrites existing ones
- Added dedicated scheduler task (`BatchTranslationTask`) with visual progress bar via TYPO3's `ProgressProviderInterface`
- Added scheduler task status display (items done/pending/errors, last run info) in the Scheduler module
- Added duplicate batch item prevention — skips creation when pending items already exist for the same page/language
- Added error reporting — displays existing errors on pages when creating new batch items, with error summaries
- Added German backend translations (`de.locallang.xlf`, `de.locallang_db.xlf`, `de.locallang_mod.xlf`)
- Added scheduler run statistics display in the backend module (last run time, succeeded/failed/remaining counts)
- Added extension icon registration via `Configuration/Icons.php`

### Modernization
- Refactored batch translation into `BatchTranslationRunner` service — shared by CLI command and scheduler task, eliminating code duplication
- Replaced missing `FlashMessageUtility` with TYPO3 core `FlashMessageService` in DataHandler hook
- Replaced `header()` + `exit` redirect pattern with `PropagateResponseException` + `RedirectResponse`
- Updated SiteConfiguration items from old numeric array format to modern `label`/`value` associative format
- Removed TYPO3 version check in `PageUtility` (always uses `executeQuery()`)
- Replaced `Doctrine\DBAL\ParameterType` with `TYPO3\CMS\Core\Database\Connection` constants
- Replaced `strpos()` / `is_null()` with `str_starts_with()` / `str_contains()` / `=== null`
- Replaced `switch` statements with `match` expressions
- Added `final` keyword to utility, service, and repository classes
- Added `readonly` properties and promoted constructor parameters where appropriate
- Added proper visibility keywords to all class constants, methods, and properties
- Added typed properties and typed closure parameters throughout the codebase
- Added `declare(strict_types=1)` to all PHP files
- Used arrow functions and strict comparisons consistently
- Removed debug code from `TranslationCacheService`
- Removed empty `BackendLegacyModule.js`
- Removed `eval` from SiteConfiguration field configs (deprecated in TYPO3 13)
- Removed references to TYPO3 < v13 from `ext_conf_template.txt`
- Removed unused imports across the codebase
- Updated documentation to reflect TYPO3 13/14 only support

## [2.5.1] - 2026-02-08

### Fixes
- Fixed: The `autotranslate_languages` field was accidentally removed from the database, which prevented content elements from being translated.

## [2.5.0] - 2026-01-17

### Features
- Added comprehensive support for relation tables including ContentBlocks collections, `sys_file_reference`, and custom inline relations
- Autotranslate fields now available on all page doctypes (Standard, External URL, Shortcut, etc.)

## [2.4.1] - 2025-12-29

### Fixes
- Compatibility and security, thanks to Sebastian Mendel ([Pull request #97](https://github.com/thieleundklose/tk-typo3-autotranslate/pull/97)).
- Improved cache serialization to preserve array indices and prevent data corruption when mixing cached and fresh translations.
- Added defensive null checks in translation pipeline to prevent str_replace() errors with null values, thanks to Rainer Becker ([Issue #94](https://github.com/thieleundklose/tk-typo3-autotranslate/issues/94)).

## [2.4.0] - 2025-10-12

### Features
- Use caching to save quota and speed up translations ([Issue #55](https://github.com/thieleundklose/tk-typo3-autotranslate/issues/55)).

## [2.3.3] - 2025-10-08

### Fixes
- Corrected translation logic for handling with l10n_state fields, thanks to Rico Sonntag ([Issue #89](https://github.com/thieleundklose/tk-typo3-autotranslate/issues/89)).
- Drop duplicate assignment, thanks to Rico Sonntag ([Pull request #88](https://github.com/thieleundklose/tk-typo3-autotranslate/pull/88)).
- Determination of the API key in the hook in CLI mode corrected, tanks to Richard Krikler ([Pull request #86](https://github.com/thieleundklose/tk-typo3-autotranslate/pull/86)).

## [2.3.2] - 2025-10-05

### Fixes
- Content can be created in free mode without being automatically translated into other languages, thanks to Michael Henke and Wolfgang Wagner([Issue #69](https://github.com/thieleundklose/tk-typo3-autotranslate/issues/69)).

## [2.3.1] - 2025-07-23

### Stabilizations
- The DeepL source and target languages are now cached using the TYPO3 Cache Framework (“Autotranslate” cache), which ensures automatic cleanup when clearing the cache and no duplicate cache/data directories.

## [2.3.0] - 2025-07-18

### Features
- Log output and options for deleting logs in the backend module, log deactivation possible in the extension settings

## [2.2.5] - 2025-07-15

### Fixes
- (Un)Check all button is not working in TYPO3 v13, thanks to Rainer Becker ([Issue #57](https://github.com/thieleundklose/tk-typo3-autotranslate/issues/57))
- Missing required dependency php-http/discovery causes fatal error in non-Composer TYPO3 installation, thanks to Andrew ([Issue #72](https://github.com/thieleundklose/tk-typo3-autotranslate/issues/72))

## [2.2.4] - 2025-07-14

### Fixes
- Translation of the field title of pages and header of content elements: & becomes &amp;, thanks to Andreas Kessel ([Issue #49](https://github.com/thieleundklose/tk-typo3-autotranslate/issues/49))
- $localizedUid being null during record localization, thanks to Andreas Kessel ([Issue #39](https://github.com/thieleundklose/tk-typo3-autotranslate/issues/39))
- Optimization for determining the page ID due to php variable type check error, thanks to tot-bittner ([Issue #67](https://github.com/thieleundklose/tk-typo3-autotranslate/issues/67))

## [2.2.3] - 2025-06-19

### Stabilizations
- Added index for big page trees like 1000+ pages, thanks to Thomas Schöne ([Issue #64](https://github.com/thieleundklose/tk-typo3-autotranslate/issues/64) / [Pull request #63](https://github.com/thieleundklose/tk-typo3-autotranslate/pull/63))

## [2.2.2] - 2025-06-14

### Fixes
- TypeError on HTML Attribute detection, thanks to Wolfgang Wagner ([Issue #60](https://github.com/thieleundklose/tk-typo3-autotranslate/issues/60))

## [2.2.1] - 2025-06-09

### Fixes
- Backend authentication for CLI execution of batch translation to use the data handler to localize content elements

### Stabilizations
- API key check added to prevent site module breaks, the extension now provides feedback whether an API key is valid and whether the quota has been used up, thanks to Rainer Becker / saneinsane ([Issue #56](https://github.com/thieleundklose/tk-typo3-autotranslate/issues/56))

### Features
- Show usage and quota in backend module, thanks to Rainer Becker / saneinsane ([Issue #54](https://github.com/thieleundklose/tk-typo3-autotranslate/issues/54))

## [2.2.0] - 2025-06-04

### Features
- Added grid support for batch translations, thanks to Thomas Schöne ([Issue #42](https://github.com/thieleundklose/tk-typo3-autotranslate/issues/42) / [Pull request #41](https://github.com/thieleundklose/tk-typo3-autotranslate/pull/41))
- Preserve original values for specified fields in translated records, thanks to Thomas Schöne ([Issue #37](https://github.com/thieleundklose/tk-typo3-autotranslate/issues/37) / [Pull request #36](https://github.com/thieleundklose/tk-typo3-autotranslate/pull/36))
- Use PSR-14 event for TCA adjustments to avoid exceptions in production, thanks to Thomas Schöne ([Issue #47](https://github.com/thieleundklose/tk-typo3-autotranslate/issues/47) / [Pull request #46](https://github.com/thieleundklose/tk-typo3-autotranslate/pull/46))

## [2.1.3] - 2025-06-01

### Features
- Attribute translation for title tags of links in html content, thanks to t-bittner (Issue: https://github.com/thieleundklose/tk-typo3-autotranslate/issues/35)

### Stabilizations
- Remove deprecations
- Request processing of CLI queries for batch translations, thanks to bznovak (Issue: https://github.com/thieleundklose/tk-typo3-autotranslate/issues/40)

## [2.1.2] - 2025-04-13

### Fixes
- Stabilizations on TCA dependencies
- Support for 3rd party extensions with allowLanguageSynchronization like tt_address, thanks to Wolfgang Wagner (Issue: https://github.com/thieleundklose/tk-typo3-autotranslate/issues/26)

## [2.1.1] - 2025-03-25

### Fixes
- Keep line breaks in translations, thanks to Jahn Blechinger (Issue: https://github.com/thieleundklose/tk-typo3-autotranslate/issues/34)

## [2.1.0] - 2025-03-14

### Features
- Glossary support via compatibility with deepltranslate_glossary extension
- Possibility to define the DeepL API key globally for all sites in the extension configuration

### Fixes
- Stabilization backward compatibility
- Increased dependency on Official DeepL API version to support php 8.4

## [2.0.0] - 2025-02-27

### Added
- Editors can now also use BatchTranslation after approval via TYPO3 access rights
- PHP v8.4 support
- Update the DeepL PHP package for compatibility reasons

## [1.3.2] - 2025-02-26

### Fixes
- Add Missing BatchTranslation filename for usage in TYPO3 v13
- BatchTranslation created now with correct time offset from php / typo3 timezone settings

## [1.3.1] - 2025-02-20

### Fixes
- Handling of delete tca definition on additional tables
- Stabilizations, thanks to Rico Sonntag

## [1.3.0] - 2025-02-20

### Added
- Extension configuration to improve translation of 3rd party content (Check documentation for upgrade instructions)

## [1.2.3] - 2025-01-09

### Fixes
- Fixed: Empty database query caused SyntaxErrorException, thanks to Rico Sonntag

## [1.2.2] - 2024-10-27

### Fixes
- Stabilizations
- Fixed backend bugs when editing pages and content elements on pages without site configuration

## [1.2.1] - 2024-10-20

### Fixes
- Symfony command to perform a BatchTranslation in TYPO3 v13
- Number of translations per run limited to the maximum defined number

## [1.2.0] - 2024-10-15 (TYPO3 v13.4 LTS Release)

### Added
- Now with TYPO3 v13 support
- Compatibility of event listeners for PageTsConfig up to TYPO3 v13 established

## [1.1.1] - 2024-09-18

### Features
- Added the option to select a source language for DeepL translations in the page configuration. Otherwise, when translating individual words, the source language is often incorrectly recognized, thanks to Schorsch.

## [1.1.0] - 2024-09-09

### Features
- Added a new backend module "BatchTranslation", which enables automatic translation of pages and content elements. This feature streamlines the localization process, improving efficiency when managing multilingual content.
- Added a symfony command/scheduler task to process scheduled translations. This allows for automated handling of translations based on predefined plans, ensuring timely updates and improved workflow automation.

## [1.0.4] - 2024-05-22

### Fixes
- The news extension loaded condition did not work due to an incorrect extension key, thanks to SventB

## [1.0.3] - 2024-05-02

### Features
- Improved translations with tag_handling in DeepL

## [1.0.2] - 2024-04-21

### Fixes
- Bugfix a variable usage exception that was thrown caused by editing elements on the root page

## [1.0.1] - 2024-04-19

### Fixes
- Fixed Exception on DataHandler if no page or root page is selected

## [1.0.0] - 2024-03-22

### Fixes
- Translation mechanism restructured and errors in the translation process fixed

## [0.9.3] - 2024-02-26

### Fixes
- Fixed installation with Extension Manager from TER to use DeepL Vendor Files with TYPO3 autoloader (https://forge.typo3.org/issues/102443)
- PHP 8 bugfixes & translation stabilizations

## [0.9.2] - 2023-10-15

### Added
- TYPO3 v12 support

### Fixes
- Fixed field names in site configuration
- PHP 8 bugfixes & stabilizations

[3.1.2]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v3.1.1...v3.1.2
[3.1.1]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v3.1.0...v3.1.1
[3.1.0]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v3.0.12...v3.1.0
[3.0.12]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v3.0.11...v3.0.12
[3.0.11]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v3.0.10...v3.0.11
[3.0.10]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v3.0.9...v3.0.10
[3.0.9]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v3.0.8...v3.0.9
[3.0.8]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v3.0.7...v3.0.8
[3.0.7]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v3.0.6...v3.0.7
[3.0.6]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v3.0.5...v3.0.6
[3.0.5]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v3.0.4...v3.0.5
[3.0.4]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v3.0.3...v3.0.4
[3.0.3]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v3.0.2...v3.0.3
[3.0.2]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v3.0.1...v3.0.2
[3.0.1]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v3.0.0...v3.0.1
[3.0.0]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v2.5.1...v3.0.0
[2.5.1]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v2.5.0...v2.5.1
[2.5.0]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v2.4.1...v2.5.0
[2.4.1]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v2.4.0...v2.4.1
[2.4.0]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v2.3.3...v2.4.0
[2.3.3]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v2.3.2...v2.3.3
[2.3.2]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v2.3.1...v2.3.2
[2.3.1]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v2.3.0...v2.3.1
[2.3.0]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v2.2.5...v2.3.0
[2.2.5]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v2.2.4...v2.2.5
[2.2.4]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v2.2.3...v2.2.4
[2.2.3]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v2.2.2...v2.2.3
[2.2.2]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v2.2.1...v2.2.2
[2.2.1]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v2.2.0...v2.2.1
[2.2.0]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v2.1.3...v2.2.0
[2.1.3]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v2.1.2...v2.1.3
[2.1.2]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v2.1.1...v2.1.2
[2.1.1]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v2.1.0...v2.1.1
[2.1.0]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v2.0.0...v2.1.0
[2.0.0]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v1.3.2...v2.0.0
[1.3.2]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v1.3.1...v1.3.2
[1.3.1]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v1.3.0...v1.3.1
[1.3.0]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v1.2.3...v1.3.0
[1.2.3]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v1.2.2...v1.2.3
[1.2.2]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v1.2.1...v1.2.2
[1.2.1]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v1.2.0...v1.2.1
[1.2.0]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v1.1.1...v1.2.0
[1.1.1]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v1.0.4...v1.1.0
[1.0.4]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v1.0.3...v1.0.4
[1.0.3]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v1.0.2...v1.0.3
[1.0.2]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v0.9.3...v1.0.0
[0.9.3]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/compare/v0.9.2...v0.9.3
[0.9.2]: https://github.com/MatthiasPeltzer/tk-typo3-autotranslate/releases/tag/v0.9.2
