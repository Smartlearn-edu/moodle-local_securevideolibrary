# Moodle Secure Video Library (`local_securevideolibrary`)

Centralized, role-based video management, background HLS AES-128 transcoding queue via `ffmpeg`, direct filesystem storage in `$CFG->dataroot/securevideo/{media_id}/`, and session-locked / mobile-signed decryption key distribution.

Designed for **Moodle 4.5+ and 5.x (PHP 8.2+, Boost / Bootstrap 5)**.

---

## Security & Transcoding Architecture

```
[Teacher / Admin]
       │
       ▼ (Uploads MP4/MOV or imports .svideo.zip package)
[local_securevideolibrary]
       │
       ▼ (Queues Adhoc Task: \local_securevideolibrary\task\transcode_video)
[Server FFmpeg Worker]
       ├── Generates random 16-byte cryptographic AES-128 key & IV
       ├── Encrypts video segments (-hls_key_info_file pointing to key.php)
       ├── Outputs playlist.m3u8 + seg_0000.ts, seg_0001.ts...
       ├── Extracts video poster frame (thumbnail.jpg)
       ├── Purges raw source video file to reclaim server disk space
       ├── Stores encrypted segments in $CFG->dataroot/securevideo/{media_id}/
       └── Updates status in DB: STATUS_READY
```

### Protection Model
1. **Encrypted Ciphertext:** Intercepted `.ts` segments are AES-128 encrypted blocks.
2. **Session & Capability Protected Key:** HLS decryption keys are delivered via `key.php` after validating `require_login()` (or signed mobile stream tokens), single-use handshake tokens, and course/activity capabilities.
3. **Desktop Encoder Support:** Teachers can pre-transcode and encrypt videos locally with the companion open-source Desktop Encoder (GPLv3) and import `.svideo.zip` packages directly without consuming server CPU.
4. **Privacy API:** Implements `\core_privacy\local\metadata\provider` and `core_userlist_provider` for full GDPR export and deletion.

---

## Requirements
* **Moodle:** 4.5+ / 5.0+ / 5.1+
* **PHP:** 8.2+ (with OpenSSL and Zip extensions)
* **FFmpeg:** Installed on server (default path `/usr/bin/ffmpeg`) if using server-side transcoding (optional if importing pre-processed `.svideo.zip` packages).

---

## Installation & Setup
1. Install this plugin into `local/securevideolibrary` (e.g. `public/local/securevideolibrary` in Moodle 5.1+ or `local/securevideolibrary` in Moodle 4.5).
2. Visit **Site administration > Notifications** or run `php admin/cli/upgrade.php`.
3. Configure the FFmpeg binary path under **Site administration > Plugins > Local plugins > Secure Video Library**.
4. Access the library at **Site administration > Plugins > Local plugins > Manage video library** (`/local/securevideolibrary/manage.php`) or through the course secondary navigation.

---

## Third-Party Libraries
* **hls.js** v1.5.17 (Apache-2.0) — bundled locally in `amd/src/hls-lazy.js` (no external CDN requests).

---

## License
Licensed under the GNU General Public License v3 or later.
Copyright &copy; 2025 Mohammad Nabil <mohammad@smartlearn.education>.
