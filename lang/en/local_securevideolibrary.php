<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Language strings for local_securevideolibrary.
 *
 * @package    local_securevideolibrary
 * @copyright  2025 Mohammad Nabil <mohammad@smartlearn.education>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['actions'] = 'Actions';
$string['addchapter'] = 'Add chapter';
$string['addsubtitle'] = 'Add subtitle track';
$string['allcategories'] = 'All categories';
$string['allscopes'] = 'All scopes';
$string['allvideos'] = 'All videos';
$string['bitrate_multi'] = 'Multi-bitrate (Adaptive 360p / 480p / 720p)';
$string['bitrate_single'] = 'Single bitrate (Optimized standard quality)';
$string['bitrateprofile'] = 'Transcoding profile';
$string['bitrateprofile_help'] = 'Single bitrate transcode provides fast processing for high quality playback. Multi-bitrate creates an adaptive ladder (360p, 480p, 720p) to support various network speeds.';
$string['cannotaccessvideo'] = 'You do not have permission to access or view this video.';
$string['categoryvideos'] = 'Category videos';
$string['chaptercount'] = '{$a} chapters';
$string['chapters'] = 'Chapters';
$string['chaptertitle'] = 'Chapter title';
$string['clearfilters'] = 'Clear';
$string['compressionprofile'] = 'Compression & bandwidth profile';
$string['compressionprofile_desc'] = 'Select the default encoding optimization. Data Saver reduces size by ~70% for weak mobile/3G connections. Balanced is ideal for standard online learning lectures.';
$string['compressionprofile_help'] = 'Data Saver is optimized for slow internet and mobile data (~90 MB/hr). Balanced gives the best balance of crisp text and small size (~160 MB/hr). High Quality preserves source fidelity (~400 MB/hr).';
$string['confirmdelete'] = 'Are you sure you want to delete the video "{$a}"? All encrypted streaming segments and files will be permanently deleted from the server.';
$string['confirmdeletechapter'] = 'Are you sure you want to delete the master chapter "{$a}"?';
$string['confirmdeletesubtitle'] = 'Are you sure you want to delete the master subtitle track "{$a}"?';
$string['coursevideos'] = 'Course videos';
$string['defaultbitrateprofile'] = 'Default transcoding profile';
$string['defaultbitrateprofile_desc'] = 'Select the default transcoding profile applied when uploading new videos.';
$string['delete'] = 'Delete';
$string['deletefailed'] = 'Could not delete the selected video.';
$string['deletesuccess'] = 'Video deleted successfully.';
$string['description'] = 'Description';
$string['duration'] = 'Duration';
$string['edit'] = 'Edit';
$string['editchapter'] = 'Edit chapter';
$string['editsubtitle'] = 'Edit subtitle track';
$string['editsuccess'] = 'Video details and sharing scope updated successfully.';
$string['editvideo'] = 'Edit video';
$string['err_duplicatelang'] = 'A subtitle track with this language code already exists for this video.';
$string['err_emptychaptertitle'] = 'Chapter title cannot be empty.';
$string['err_emptysubtitle'] = 'Subtitle content cannot be empty.';
$string['err_ffmpegnotfound'] = 'FFmpeg executable was not found at "{$a}". Please check plugin settings.';
$string['err_filenotfound'] = 'The requested video file or streaming segment was not found.';
$string['err_invalidcategory'] = 'Please select a valid category.';
$string['err_invalidcourse'] = 'Please select a valid course.';
$string['err_invalidcredentials'] = 'The encryption credentials in the package manifest are invalid or corrupted.';
$string['err_invalidmedia'] = 'Invalid or non-existent video media ID.';
$string['err_invalidpackage'] = 'The uploaded file is not a valid SecureVideo package or cannot be opened.';
$string['err_invalidscope'] = 'You do not have permission to assign this video to the selected scope.';
$string['err_missingmanifest'] = 'Package manifest (manifest.json) is missing from the ZIP archive.';
$string['err_missingplaylist'] = 'HLS master playlist (playlist.m3u8) is missing from the ZIP archive.';
$string['err_missingsegments'] = 'No encrypted video segments (.ts) were found inside the package.';
$string['err_packagetoolarge'] = 'The uploaded package exceeds the maximum permitted uncompressed size.';
$string['err_securityviolation'] = 'Security Violation: Raw encryption key file was detected inside the uploaded ZIP archive. Import rejected.';
$string['err_transcodefailed'] = 'Transcoding failed: {$a}';
$string['err_uploadempty'] = 'No video file was uploaded or file is empty.';
$string['ffmpegpath'] = 'FFmpeg binary path';
$string['ffmpegpath_desc'] = 'The absolute path to the ffmpeg executable on your server (e.g. /usr/bin/ffmpeg).';
$string['filesize'] = 'Size';
$string['filter'] = 'Filter';
$string['filterbycategory'] = 'Filter by category';
$string['filterbyscope'] = 'Filter by scope';
$string['importedvideo'] = 'Imported video';
$string['importpackage'] = 'Import pre-processed package (.zip)';
$string['importpackage_desc'] = 'Upload an encrypted video package (.zip) generated on your computer using the SecureVideo Desktop Encoder.';
$string['importsuccess'] = 'Video package imported successfully! Video is ready for playback immediately.';
$string['managevideos'] = 'Manage video library';
$string['masterchapters_hint'] = 'Master chapters defined here are automatically inherited by all Smart Video activities using this video unless overridden inside an activity.';
$string['mastermetadata'] = 'Chapters & Subtitles';
$string['mastersubtitles_hint'] = 'Master WebVTT subtitle tracks defined here are automatically inherited by all Smart Video activities using this video. An activity can override any language locally.';
$string['myvideos'] = 'My uploads';
$string['nav_securevideolibrary'] = 'Secure Video Library';
$string['nochapters'] = 'No master chapters added yet.';
$string['nosubtitles'] = 'No master subtitle tracks added yet.';
$string['novideos'] = 'No videos found in this library scope.';
$string['packagefile'] = 'Encrypted package (.zip)';
$string['packagefile_help'] = 'Select the .svideo.zip archive produced by the SecureVideo Desktop Encoder. It contains all encrypted HLS segments, manifest, and thumbnail.';
$string['pluginname'] = 'Secure Video Library';
$string['preview'] = 'Preview';
$string['previewvideo'] = 'Preview video: {$a}';
$string['profile_balanced'] = 'Balanced Education (Recommended for lectures - ~160 MB/hr)';
$string['profile_datasaver'] = 'Data Saver (Ultra-lightweight for weak mobile/3G - ~90 MB/hr)';
$string['profile_high'] = 'High Quality (High-speed broadband - ~400 MB/hr)';
$string['privacy:metadata:local_securevideolibrary_media'] = 'Stores uploaded encrypted video records and encryption credentials.';
$string['privacy:metadata:local_securevideolibrary_media:categoryid'] = 'The course category ID assigned when using category scope.';
$string['privacy:metadata:local_securevideolibrary_media:courseid'] = 'The course ID context where the video was uploaded.';
$string['privacy:metadata:local_securevideolibrary_media:description'] = 'Description of the video.';
$string['privacy:metadata:local_securevideolibrary_media:timecreated'] = 'Timestamp when the video was uploaded.';
$string['privacy:metadata:local_securevideolibrary_media:timemodified'] = 'Timestamp when the video record was last modified.';
$string['privacy:metadata:local_securevideolibrary_media:title'] = 'The title of the video.';
$string['privacy:metadata:local_securevideolibrary_media:uploaderid'] = 'The ID of the user who uploaded the video.';
$string['savechapter'] = 'Save chapter';
$string['savesubtitle'] = 'Save subtitle track';
$string['scope_category_badge'] = 'Category: {$a}';
$string['scope_course_badge'] = 'Course: {$a}';
$string['scope_private_badge'] = 'Private';
$string['scope_sitewide_badge'] = 'Site-wide';
$string['searchvideos'] = 'Search videos...';
$string['securevideolibrary:managecategory'] = 'Manage videos for assigned categories and subcategories';
$string['securevideolibrary:managecourse'] = 'Manage videos for enrolled courses';
$string['securevideolibrary:managesitewide'] = 'Manage all videos across the entire site';
$string['securevideolibrary:upload'] = 'Upload new videos to the library';
$string['securevideolibrary:view'] = 'View videos in the secure video library';
$string['segmentduration'] = 'HLS segment duration';
$string['segmentduration_desc'] = 'Duration of each encrypted TS segment in seconds (default: 6 seconds).';
$string['selectcategory'] = 'Select a category...';
$string['status'] = 'Status';
$string['status_failed'] = 'Failed';
$string['status_processing'] = 'Transcoding';
$string['status_queued'] = 'Queued';
$string['status_ready'] = 'Ready';
$string['subtitlecontent'] = 'WebVTT content';
$string['subtitlecount'] = '{$a} subtitles';
$string['subtitlefile'] = 'Upload .vtt file (optional)';
$string['subtitlelabel'] = 'Display label';
$string['subtitlelang'] = 'Language code';
$string['subtitles'] = 'Subtitles';
$string['targetcategory'] = 'Target category';
$string['targetcategory_help'] = 'Select the course category this video belongs to. Teachers in all courses inside this category and all nested subcategories will be able to view and use this video.';
$string['targetcourse'] = 'Target course';
$string['targetcourse_help'] = 'Select the course that this video is assigned to. Only teachers in this course (plus category managers and site admins) will be able to view and use it.';
$string['task_transcode'] = 'Transcode video to AES-128 HLS';
$string['timecode'] = 'Timecode (MM:SS)';
$string['title'] = 'Title';
$string['title_placeholder_import'] = 'Leave empty to use title from package';
$string['title_placeholder_import_help'] = 'If left blank, the video title defined inside the package manifest will be used automatically.';
$string['transcodingprogress'] = 'Transcoding in background... This page will update automatically.';
$string['upload'] = 'Upload video';
$string['uploadanother'] = 'Upload another video';
$string['uploadedby'] = 'Uploaded by';
$string['uploadsuccess'] = 'Video uploaded successfully. Transcoding task has been queued.';
$string['uploadvideo'] = 'Upload video to library';
$string['videofile'] = 'Video file';
$string['videofile_help'] = 'Upload MP4, MOV, MKV, or WebM video file. Once transcoding completes, the raw file will be purged from the server to save disk space.';
$string['visibility'] = 'Visibility and sharing';
$string['visibility_category'] = 'Category (includes all subcategories)';
$string['visibility_course'] = 'Course (Teachers in this course)';
$string['visibility_help'] = 'Controls who can use and select this video. Private is visible only to you. Course restricts it to teachers in the selected course. Category makes it available to teachers in the selected category and all nested subcategories. Site-wide makes it available across all courses.';
$string['visibility_private'] = 'Private (Only me)';
$string['visibility_sitewide'] = 'Site-wide (All teachers on site)';
$string['vttcues'] = '{$a} cues';
