# Changelog

## v1.2.0 (2026-12-29)
- Added library-level master chapters (`local_securevideolibrary_chapters`) and WebVTT subtitle tracks (`local_securevideolibrary_subtitles`) with upgrade step `2026122901`.
- Added `metadata_manager` helper with bulk count aggregation (zero N+1), cascade deletion, and capability helpers.
- Added external web services: `get_metadata`, `save_chapter`, `delete_chapter`, `save_subtitle`, and `delete_subtitle`.
- Added master Chapters & Subtitles management modal (with `.vtt` file upload) and live count badges in `manage.php`.
- Wired automatic cleanup of master chapters and subtitles into media deletion and Privacy API delete handlers.
- Promoted plugin metadata to `MATURITY_STABLE`.

## v1.1.0 (2026-12-07)
- Hardened CORS allowlist in `token_manager::handle_cors_and_preflight()` (removed arbitrary origin reflection with credentials).
- Fixed IDOR in `local_securevideolibrary_can_access_media()` and enforced capability checks in `key.php` for mobile stream tokens.
- Added HTTP `Range` (`206 Partial Content`) support for `.ts` segments in `serve.php` and `.vtt` whitelist support in `storage.php`.
- Eliminated N+1 queries in `manage.php`, `lib.php`, and `privacy/provider.php`.
- Escaped SQL `LIKE` search queries and restricted course-tab visibility of private videos.
- Added ZIP bomb protection, external-URI playlist rejection, and stream extraction in `package_importer.php`.
- Replaced blind full-page reload polling in `manage.js` with `core/ajax` status polling and removed debug `console.*` calls.
- Added `thirdpartylibs.xml` for `hls.js` 1.5.17 and replaced standalone CLI test scripts with Moodle PHPUnit tests.
- Marked plugin as `MATURITY_STABLE` for Moodle 4.5–5.1.

## v1.0.0 (2026-11-09)
- Initial release with AES-128 HLS transcoding, `.svideo.zip` package import, and Moodle Mobile App stream tokens.
