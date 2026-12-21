# Changelog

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
