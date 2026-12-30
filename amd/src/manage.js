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
 * Management UI interactions, status polling, and HLS preview player.
 *
 * @module     local_securevideolibrary/manage
 * @copyright  2025 Mohammad Nabil <mohammad@smartlearn.education>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['core/ajax', 'core/notification', 'core/str'], function(Ajax, Notification, Str) {
    'use strict';

    let hlsInstance = null;
    let pollInterval = null;
    let currentPlaylistUrl = null;
    let activeMetaMediaId = 0;
    let activeMetaDuration = 0;
    let metaChapters = [];
    let metaSubtitles = [];

    /**
     * Load HLS.js library locally via AMD bundle.
     *
     * @return {Promise<window.Hls>}
     */
    function loadHls() {
        return new Promise(function(resolve, reject) {
            if (window.Hls) {
                resolve(window.Hls);
                return;
            }

            // Load local bundled AMD module.
            require(['local_securevideolibrary/hls-lazy'], function(HlsModule) {
                const Hls = HlsModule || window.Hls;
                if (Hls) {
                    resolve(Hls);
                    return;
                }
                reject(new Error('Local HLS.js module could not be initialized'));
            }, function(err) {
                reject(err || new Error('Failed to load local HLS.js bundle'));
            });
        });
    }

    /**
     * Open the preview player modal and start encrypted HLS stream.
     *
     * @param {string} title Video title.
     * @param {string} playlistUrl Playlist M3U8 URL.
     */
    function openPreview(title, playlistUrl) {
        const modalEl = document.getElementById('videoPreviewModal');
        const modalTitle = document.getElementById('videoPreviewModalLabel');
        const videoEl = document.getElementById('previewPlayerElement');

        if (!modalEl || !videoEl || !playlistUrl) {
            return;
        }

        if (title && modalTitle) {
            modalTitle.textContent = title;
        }

        // Prevent duplicate re-initialization if already active for this URL.
        if (currentPlaylistUrl === playlistUrl && hlsInstance) {
            return;
        }
        currentPlaylistUrl = playlistUrl;

        // Reset player element.
        if (hlsInstance) {
            hlsInstance.destroy();
            hlsInstance = null;
        }
        videoEl.pause();
        videoEl.removeAttribute('src');
        videoEl.load();

        loadHls().then(function(Hls) {
            if (Hls.isSupported()) {
                hlsInstance = new Hls({
                    debug: false,
                    enableWorker: true,
                    xhrSetup: function(xhr, url) {
                        xhr.withCredentials = true; // Crucial for Moodle session cookies.
                        if (url && url.indexOf('key.php') !== -1) {
                            try {
                                const urlObj = new URL(url, window.location.href);
                                const token = urlObj.searchParams.get('token');
                                if (token) {
                                    xhr.setRequestHeader('X-Moodle-Player-Token', token);
                                }
                            } catch (e) {
                                const match = /[?&]token=([a-fA-F0-9]+)/.exec(url);
                                if (match) {
                                    xhr.setRequestHeader('X-Moodle-Player-Token', match[1]);
                                }
                            }
                            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                        }
                    }
                });

                hlsInstance.loadSource(playlistUrl);
                hlsInstance.attachMedia(videoEl);

                hlsInstance.on(Hls.Events.MANIFEST_PARSED, function() {
                    videoEl.play().catch(function() {
                        // Browser autoplay may be blocked until user clicks play.
                    });
                });

                hlsInstance.on(Hls.Events.ERROR, function(event, data) {
                    if (data.fatal) {
                        switch (data.type) {
                            case Hls.ErrorTypes.NETWORK_ERROR:
                                hlsInstance.startLoad();
                                break;
                            case Hls.ErrorTypes.MEDIA_ERROR:
                                hlsInstance.recoverMediaError();
                                break;
                            default:
                                hlsInstance.destroy();
                                break;
                        }
                    }
                });
            } else if (videoEl.canPlayType('application/vnd.apple.mpegurl')) {
                // Native Safari HLS.
                videoEl.src = playlistUrl;
                videoEl.play().catch(function() {
                    // Safari autoplay may be blocked until user clicks play.
                });
            }
        }).catch(function(err) {
            Notification.exception(err);
        });

        // Ensure modal display.
        if (!modalEl.classList.contains('show')) {
            if (window.bootstrap && window.bootstrap.Modal) {
                const bsModal = window.bootstrap.Modal.getOrCreateInstance(modalEl);
                bsModal.show();
            } else if (window.jQuery && typeof window.jQuery(modalEl).modal === 'function') {
                window.jQuery(modalEl).modal('show');
            } else {
                modalEl.style.display = 'block';
                modalEl.classList.add('show');
                document.body.classList.add('modal-open');
            }
        }
    }

    /**
     * Stop preview playback on modal close.
     */
    function setupModalCloseHandler() {
        const modalEl = document.getElementById('videoPreviewModal');
        const videoEl = document.getElementById('previewPlayerElement');
        if (!modalEl || !videoEl) {
            return;
        }

        const stopPlayback = function() {
            currentPlaylistUrl = null;
            videoEl.pause();
            if (hlsInstance) {
                hlsInstance.destroy();
                hlsInstance = null;
            }
            videoEl.removeAttribute('src');
            videoEl.load();
            modalEl.style.display = '';
            modalEl.classList.remove('show');
            document.body.classList.remove('modal-open');
            document.body.style.removeProperty('overflow');
            document.body.style.removeProperty('padding-right');
            const backdrop = document.querySelector('.modal-backdrop');
            if (backdrop) {
                backdrop.remove();
            }
        };

        modalEl.addEventListener('hidden.bs.modal', stopPlayback);
        if (window.jQuery) {
            window.jQuery(modalEl).on('hidden.bs.modal', stopPlayback);
        }

        const closeButtons = modalEl.querySelectorAll('[data-bs-dismiss="modal"], [data-dismiss="modal"], .btn-close');
        closeButtons.forEach(function(btn) {
            btn.addEventListener('click', stopPlayback);
        });
    }

    /**
     * Setup delete confirmation dialogs.
     */
    function setupDeleteHandlers() {
        document.addEventListener('click', function(e) {
            const deleteBtn = e.target.closest('.action-delete-video');
            if (!deleteBtn) {
                return;
            }

            e.preventDefault();
            const targetUrl = deleteBtn.getAttribute('href');
            const videoTitle = deleteBtn.dataset.title || '';

            Str.get_strings([
                {key: 'confirmdelete', component: 'local_securevideolibrary', param: videoTitle},
                {key: 'delete', component: 'local_securevideolibrary'},
                {key: 'cancel', component: 'moodle'}
            ]).done(function(strings) {
                Notification.confirm(
                    strings[1],
                    strings[0],
                    strings[1],
                    strings[2],
                    function() {
                        window.location.href = targetUrl;
                    }
                );
            }).fail(Notification.exception);
        });
    }

    /**
     * Setup preview click and modal show handlers.
     */
    function setupPreviewHandlers() {
        const modalEl = document.getElementById('videoPreviewModal');
        if (modalEl) {
            modalEl.addEventListener('show.bs.modal', function(event) {
                const target = event.relatedTarget;
                const button = target ? target.closest('.action-preview-video') : null;
                if (button) {
                    const title = button.getAttribute('data-title') || '';
                    const playlistUrl = button.getAttribute('data-playlisturl') || '';
                    openPreview(title, playlistUrl);
                }
            });
        }

        // Global capture-phase listener to catch preview button clicks immediately.
        document.addEventListener('click', function(e) {
            const previewBtn = e.target.closest('.action-preview-video');
            if (!previewBtn) {
                return;
            }

            const title = previewBtn.getAttribute('data-title') || '';
            const playlistUrl = previewBtn.getAttribute('data-playlisturl') || '';
            openPreview(title, playlistUrl);
        }, true);
    }

    /**
     * Setup lightweight AJAX polling to refresh only when processing videos finish.
     *
     * @param {boolean} hasProcessing Whether any media items are queued or transcoding.
     */
    function setupStatusPolling(hasProcessing) {
        if (!hasProcessing) {
            return;
        }

        pollInterval = setInterval(function() {
            // Do not interrupt user if upload/import collapse form or preview/metadata modal is open.
            const openCollapse = document.querySelector('#uploadCollapse.show, #importCollapse.show');
            const openModal = document.querySelector('#videoPreviewModal.show, #videoMetadataModal.show');
            if (openCollapse || openModal) {
                return;
            }

            const processingCards = document.querySelectorAll('[data-processing="1"][data-mediaid]');
            if (!processingCards.length) {
                clearInterval(pollInterval);
                pollInterval = null;
                return;
            }

            const requests = [];
            processingCards.forEach(function(card) {
                const mediaId = parseInt(card.getAttribute('data-mediaid'), 10);
                if (mediaId > 0) {
                    requests.push({
                        methodname: 'local_securevideolibrary_get_video_status',
                        args: {mediaid: mediaId}
                    });
                }
            });

            if (!requests.length) {
                clearInterval(pollInterval);
                pollInterval = null;
                return;
            }

            Promise.all(Ajax.call(requests)).then(function(results) {
                const finished = results.some(function(item) {
                    return item && (item.status === 'ready' || item.status === 'failed');
                });
                if (finished) {
                    clearInterval(pollInterval);
                    pollInterval = null;
                    window.location.reload();
                }
            }).catch(function() {
                // Keep polling silently on transient network error.
            });
        }, 6000);
    }

    /**
     * Parse HH:MM:SS, MM:SS, or raw seconds into integer seconds.
     *
     * @param {string} input Raw timestamp input.
     * @return {number}
     */
    function parseTime(input) {
        const str = String(input || '').trim();
        if (!str) {
            return 0;
        }
        if (str.indexOf(':') !== -1) {
            const parts = str.split(':').map(function(p) {
                return Math.max(0, parseInt(p, 10) || 0);
            });
            if (parts.length === 3) {
                return (parts[0] * 3600) + (parts[1] * 60) + parts[2];
            }
            if (parts.length === 2) {
                return (parts[0] * 60) + parts[1];
            }
        }
        return Math.max(0, parseInt(str, 10) || 0);
    }

    /**
     * Format seconds into MM:SS or HH:MM:SS.
     *
     * @param {number} totalSeconds Seconds offset.
     * @return {string}
     */
    function formatTime(totalSeconds) {
        const s = Math.max(0, Math.floor(totalSeconds || 0));
        const hours = Math.floor(s / 3600);
        const mins = Math.floor((s % 3600) / 60);
        const secs = s % 60;
        const pad = function(n) {
            return String(n).padStart(2, '0');
        };
        if (hours > 0) {
            return pad(hours) + ':' + pad(mins) + ':' + pad(secs);
        }
        return pad(mins) + ':' + pad(secs);
    }

    /**
     * Update chapter and subtitle count badges on the video card.
     *
     * @param {number} mediaId Media ID.
     * @param {number} chapterCount Chapter count.
     * @param {number} subtitleCount Subtitle count.
     */
    function updateCardMetadataBadges(mediaId, chapterCount, subtitleCount) {
        const wrap = document.querySelector('[data-metadata-badges="' + mediaId + '"]');
        if (!wrap) {
            return;
        }
        const chapBadge = wrap.querySelector('[data-chapter-badge]');
        const chapNum = wrap.querySelector('[data-chapter-count]');
        if (chapBadge && chapNum) {
            chapNum.textContent = String(chapterCount);
            chapBadge.classList.toggle('d-none', chapterCount <= 0);
        }
        const subBadge = wrap.querySelector('[data-subtitle-badge]');
        const subNum = wrap.querySelector('[data-subtitle-count]');
        if (subBadge && subNum) {
            subNum.textContent = String(subtitleCount);
            subBadge.classList.toggle('d-none', subtitleCount <= 0);
        }
    }

    /**
     * Reset chapter editor form.
     */
    function resetChapterForm() {
        const idInput = document.getElementById('metaChapterId');
        const timeInput = document.getElementById('metaChapterTime');
        const titleInput = document.getElementById('metaChapterTitle');
        const cancelBtn = document.getElementById('metaChapterCancelBtn');
        if (idInput) {
            idInput.value = '0';
        }
        if (timeInput) {
            timeInput.value = '';
        }
        if (titleInput) {
            titleInput.value = '';
        }
        if (cancelBtn) {
            cancelBtn.classList.add('d-none');
        }
    }

    /**
     * Reset subtitle editor form.
     */
    function resetSubtitleForm() {
        const idInput = document.getElementById('metaSubtitleId');
        const langInput = document.getElementById('metaSubtitleLang');
        const labelInput = document.getElementById('metaSubtitleLabel');
        const fileInput = document.getElementById('metaSubtitleFile');
        const contentInput = document.getElementById('metaSubtitleContent');
        const cancelBtn = document.getElementById('metaSubtitleCancelBtn');
        if (idInput) {
            idInput.value = '0';
        }
        if (langInput) {
            langInput.value = '';
        }
        if (labelInput) {
            labelInput.value = '';
        }
        if (fileInput) {
            fileInput.value = '';
        }
        if (contentInput) {
            contentInput.value = '';
        }
        if (cancelBtn) {
            cancelBtn.classList.add('d-none');
        }
    }

    /**
     * Render master chapters list into #metaChaptersList using safe DOM APIs.
     *
     * @param {Array} chapters Chapter items.
     */
    function renderChaptersList(chapters) {
        const container = document.getElementById('metaChaptersList');
        if (!container) {
            return;
        }
        while (container.firstChild) {
            container.removeChild(container.firstChild);
        }

        if (!chapters.length) {
            const empty = document.createElement('div');
            empty.className = 'text-center text-muted small py-3';
            Str.get_string('nochapters', 'local_securevideolibrary').done(function(text) {
                empty.textContent = text;
            });
            container.appendChild(empty);
            return;
        }

        const tableWrap = document.createElement('div');
        tableWrap.className = 'table-responsive';
        const table = document.createElement('table');
        table.className = 'table table-sm table-hover align-middle mb-0';
        const tbody = document.createElement('tbody');

        chapters.forEach(function(ch) {
            const tr = document.createElement('tr');

            const tdTime = document.createElement('td');
            tdTime.style.width = '100px';
            const badge = document.createElement('span');
            badge.className = 'badge bg-light text-dark border font-monospace';
            badge.textContent = ch.timeformatted || formatTime(ch.timecode);
            tdTime.appendChild(badge);
            tr.appendChild(tdTime);

            const tdTitle = document.createElement('td');
            tdTitle.className = 'fw-semibold';
            tdTitle.textContent = ch.title;
            tr.appendChild(tdTitle);

            const tdActions = document.createElement('td');
            tdActions.className = 'text-end';
            tdActions.style.width = '100px';
            const group = document.createElement('div');
            group.className = 'btn-group btn-group-sm';

            const editBtn = document.createElement('button');
            editBtn.type = 'button';
            editBtn.className = 'btn btn-outline-secondary btn-meta-edit-chapter';
            editBtn.setAttribute('data-chapterid', String(ch.id));
            const editIcon = document.createElement('i');
            editIcon.className = 'fa fa-pencil';
            editIcon.setAttribute('aria-hidden', 'true');
            editBtn.appendChild(editIcon);

            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'btn btn-outline-danger btn-meta-delete-chapter';
            delBtn.setAttribute('data-chapterid', String(ch.id));
            const delIcon = document.createElement('i');
            delIcon.className = 'fa fa-trash';
            delIcon.setAttribute('aria-hidden', 'true');
            delBtn.appendChild(delIcon);

            group.appendChild(editBtn);
            group.appendChild(delBtn);
            tdActions.appendChild(group);
            tr.appendChild(tdActions);

            tbody.appendChild(tr);
        });

        table.appendChild(tbody);
        tableWrap.appendChild(table);
        container.appendChild(tableWrap);
    }

    /**
     * Render master subtitles list into #metaSubtitlesList using safe DOM APIs.
     *
     * @param {Array} subtitles Subtitle track items.
     */
    function renderSubtitlesList(subtitles) {
        const container = document.getElementById('metaSubtitlesList');
        if (!container) {
            return;
        }
        while (container.firstChild) {
            container.removeChild(container.firstChild);
        }

        if (!subtitles.length) {
            const empty = document.createElement('div');
            empty.className = 'text-center text-muted small py-3';
            Str.get_string('nosubtitles', 'local_securevideolibrary').done(function(text) {
                empty.textContent = text;
            });
            container.appendChild(empty);
            return;
        }

        const tableWrap = document.createElement('div');
        tableWrap.className = 'table-responsive';
        const table = document.createElement('table');
        table.className = 'table table-sm table-hover align-middle mb-0';
        const tbody = document.createElement('tbody');

        subtitles.forEach(function(sub) {
            const tr = document.createElement('tr');

            const tdLang = document.createElement('td');
            tdLang.style.width = '90px';
            const langBadge = document.createElement('span');
            langBadge.className = 'badge bg-primary-subtle text-primary border border-primary-subtle font-monospace text-uppercase';
            langBadge.textContent = sub.lang;
            tdLang.appendChild(langBadge);
            tr.appendChild(tdLang);

            const tdLabel = document.createElement('td');
            tdLabel.className = 'fw-semibold';
            tdLabel.textContent = sub.label;
            tr.appendChild(tdLabel);

            const tdCues = document.createElement('td');
            tdCues.style.width = '110px';
            const cueBadge = document.createElement('span');
            cueBadge.className = 'badge bg-light text-dark border';
            cueBadge.textContent = String(sub.cuecount || 0) + ' cues';
            tdCues.appendChild(cueBadge);
            tr.appendChild(tdCues);

            const tdActions = document.createElement('td');
            tdActions.className = 'text-end';
            tdActions.style.width = '100px';
            const group = document.createElement('div');
            group.className = 'btn-group btn-group-sm';

            const editBtn = document.createElement('button');
            editBtn.type = 'button';
            editBtn.className = 'btn btn-outline-secondary btn-meta-edit-subtitle';
            editBtn.setAttribute('data-subtitleid', String(sub.id));
            const editIcon = document.createElement('i');
            editIcon.className = 'fa fa-pencil';
            editIcon.setAttribute('aria-hidden', 'true');
            editBtn.appendChild(editIcon);

            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'btn btn-outline-danger btn-meta-delete-subtitle';
            delBtn.setAttribute('data-subtitleid', String(sub.id));
            const delIcon = document.createElement('i');
            delIcon.className = 'fa fa-trash';
            delIcon.setAttribute('aria-hidden', 'true');
            delBtn.appendChild(delIcon);

            group.appendChild(editBtn);
            group.appendChild(delBtn);
            tdActions.appendChild(group);
            tr.appendChild(tdActions);

            tbody.appendChild(tr);
        });

        table.appendChild(tbody);
        tableWrap.appendChild(table);
        container.appendChild(tableWrap);
    }

    /**
     * Fetch master metadata from server and refresh modal lists and card badges.
     *
     * @param {number} mediaId Media ID.
     */
    function loadMetadata(mediaId) {
        Ajax.call([{
            methodname: 'local_securevideolibrary_get_metadata',
            args: {mediaid: mediaId}
        }])[0].then(function(res) {
            if (!res) {
                return;
            }
            activeMetaDuration = res.duration || activeMetaDuration;
            metaChapters = res.chapters || [];
            metaSubtitles = res.subtitles || [];
            renderChaptersList(metaChapters);
            renderSubtitlesList(metaSubtitles);
            updateCardMetadataBadges(mediaId, metaChapters.length, metaSubtitles.length);
        }).catch(Notification.exception);
    }

    /**
     * Show modal compatible with Bootstrap 5 or 4.
     *
     * @param {HTMLElement} modalEl Modal element.
     */
    function showModalElement(modalEl) {
        if (!modalEl || modalEl.classList.contains('show')) {
            return;
        }
        if (window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        } else if (window.jQuery && typeof window.jQuery(modalEl).modal === 'function') {
            window.jQuery(modalEl).modal('show');
        } else {
            modalEl.style.display = 'block';
            modalEl.classList.add('show');
            document.body.classList.add('modal-open');
        }
    }

    /**
     * Hide modal cleanly when BS JS isn't driving dismissal.
     *
     * @param {HTMLElement} modalEl Modal element.
     */
    function hideModalElement(modalEl) {
        if (!modalEl) {
            return;
        }
        if (window.bootstrap && window.bootstrap.Modal) {
            const instance = window.bootstrap.Modal.getInstance(modalEl);
            if (instance) {
                instance.hide();
                return;
            }
        }
        if (window.jQuery && typeof window.jQuery(modalEl).modal === 'function') {
            window.jQuery(modalEl).modal('hide');
            return;
        }
        modalEl.style.display = '';
        modalEl.classList.remove('show');
        document.body.classList.remove('modal-open');
    }

    /**
     * Open the master chapters & subtitles modal for a media record.
     *
     * @param {number} mediaId Media ID.
     * @param {string} title Video title.
     * @param {number} duration Duration in seconds.
     */
    function openMetadataModal(mediaId, title, duration) {
        const modalEl = document.getElementById('videoMetadataModal');
        const titleEl = document.getElementById('videoMetadataModalLabel');
        if (!modalEl || !mediaId) {
            return;
        }

        activeMetaMediaId = mediaId;
        activeMetaDuration = duration || 0;
        resetChapterForm();
        resetSubtitleForm();

        if (titleEl) {
            Str.get_string('mastermetadata', 'local_securevideolibrary').done(function(label) {
                titleEl.textContent = title ? (label + ': ' + title) : label;
            });
        }

        showModalElement(modalEl);
        loadMetadata(mediaId);
    }

    /**
     * Wire master chapters & subtitles modal handlers.
     */
    function setupMetadataHandlers() {
        const modalEl = document.getElementById('videoMetadataModal');
        if (!modalEl) {
            return;
        }

        // Open button delegation.
        document.addEventListener('click', function(e) {
            const btn = e.target.closest('.action-manage-metadata');
            if (!btn) {
                return;
            }
            e.preventDefault();
            const mediaId = parseInt(btn.getAttribute('data-mediaid'), 10) || 0;
            const title = btn.getAttribute('data-title') || '';
            const duration = parseInt(btn.getAttribute('data-duration'), 10) || 0;
            openMetadataModal(mediaId, title, duration);
        });

        // Close button fallback.
        modalEl.querySelectorAll('[data-bs-dismiss="modal"], [data-dismiss="modal"], .btn-close').forEach(function(btn) {
            btn.addEventListener('click', function() {
                hideModalElement(modalEl);
            });
        });

        // Manual tab switching (works cleanly in BS4 & BS5 without conflicting plugins).
        const tabButtons = modalEl.querySelectorAll('[data-meta-tab]');
        tabButtons.forEach(function(tabBtn) {
            tabBtn.addEventListener('click', function(e) {
                e.preventDefault();
                const target = tabBtn.getAttribute('data-meta-tab');
                tabButtons.forEach(function(b) {
                    const isActive = (b === tabBtn);
                    b.classList.toggle('active', isActive);
                    b.setAttribute('aria-selected', isActive ? 'true' : 'false');
                });
                const chapPane = document.getElementById('metaChaptersPane');
                const subPane = document.getElementById('metaSubtitlesPane');
                if (chapPane) {
                    chapPane.classList.toggle('show', target === 'chapters');
                    chapPane.classList.toggle('active', target === 'chapters');
                }
                if (subPane) {
                    subPane.classList.toggle('show', target === 'subtitles');
                    subPane.classList.toggle('active', target === 'subtitles');
                }
            });
        });

        // Chapter form submit.
        const chapterForm = document.getElementById('metaChapterForm');
        if (chapterForm) {
            chapterForm.addEventListener('submit', function(e) {
                e.preventDefault();
                if (!activeMetaMediaId) {
                    return;
                }
                const chapterId = parseInt((document.getElementById('metaChapterId') || {}).value, 10) || 0;
                const timecode = parseTime((document.getElementById('metaChapterTime') || {}).value);
                const title = ((document.getElementById('metaChapterTitle') || {}).value || '').trim();
                if (!title) {
                    return;
                }

                Ajax.call([{
                    methodname: 'local_securevideolibrary_save_chapter',
                    args: {
                        mediaid: activeMetaMediaId,
                        chapterid: chapterId,
                        timecode: timecode,
                        title: title
                    }
                }])[0].then(function() {
                    resetChapterForm();
                    loadMetadata(activeMetaMediaId);
                }).catch(Notification.exception);
            });
        }

        const chapCancel = document.getElementById('metaChapterCancelBtn');
        if (chapCancel) {
            chapCancel.addEventListener('click', resetChapterForm);
        }

        // Chapter edit/delete delegation.
        const chapList = document.getElementById('metaChaptersList');
        if (chapList) {
            chapList.addEventListener('click', function(e) {
                const editBtn = e.target.closest('.btn-meta-edit-chapter');
                if (editBtn) {
                    const id = parseInt(editBtn.getAttribute('data-chapterid'), 10);
                    const found = metaChapters.find(function(c) {
                        return parseInt(c.id, 10) === id;
                    });
                    if (found) {
                        document.getElementById('metaChapterId').value = String(found.id);
                        document.getElementById('metaChapterTime').value = found.timeformatted || formatTime(found.timecode);
                        document.getElementById('metaChapterTitle').value = found.title;
                        document.getElementById('metaChapterCancelBtn').classList.remove('d-none');
                    }
                    return;
                }

                const delBtn = e.target.closest('.btn-meta-delete-chapter');
                if (delBtn) {
                    const id = parseInt(delBtn.getAttribute('data-chapterid'), 10);
                    const found = metaChapters.find(function(c) {
                        return parseInt(c.id, 10) === id;
                    });
                    const title = found ? found.title : '';
                    Str.get_strings([
                        {key: 'confirmdeletechapter', component: 'local_securevideolibrary', param: title},
                        {key: 'delete', component: 'local_securevideolibrary'},
                        {key: 'cancel', component: 'moodle'}
                    ]).done(function(strings) {
                        Notification.confirm(strings[1], strings[0], strings[1], strings[2], function() {
                            Ajax.call([{
                                methodname: 'local_securevideolibrary_delete_chapter',
                                args: {mediaid: activeMetaMediaId, chapterid: id}
                            }])[0].then(function() {
                                loadMetadata(activeMetaMediaId);
                            }).catch(Notification.exception);
                        });
                    }).fail(Notification.exception);
                }
            });
        }

        // Subtitle file upload reader.
        const subFileInput = document.getElementById('metaSubtitleFile');
        if (subFileInput) {
            subFileInput.addEventListener('change', function() {
                const file = subFileInput.files && subFileInput.files[0];
                if (!file) {
                    return;
                }
                const reader = new FileReader();
                reader.onload = function(ev) {
                    const contentEl = document.getElementById('metaSubtitleContent');
                    if (contentEl && typeof ev.target.result === 'string') {
                        contentEl.value = ev.target.result;
                    }
                };
                reader.readAsText(file);

                const langEl = document.getElementById('metaSubtitleLang');
                const labelEl = document.getElementById('metaSubtitleLabel');
                const baseName = file.name.replace(/\.vtt$/i, '');
                if (langEl && !langEl.value.trim() && /^[a-z]{2}(-[a-z]{2})?$/i.test(baseName)) {
                    langEl.value = baseName.toLowerCase();
                }
                if (labelEl && !labelEl.value.trim() && baseName) {
                    labelEl.value = baseName.toUpperCase();
                }
            });
        }

        // Subtitle form submit.
        const subForm = document.getElementById('metaSubtitleForm');
        if (subForm) {
            subForm.addEventListener('submit', function(e) {
                e.preventDefault();
                if (!activeMetaMediaId) {
                    return;
                }
                const subtitleId = parseInt((document.getElementById('metaSubtitleId') || {}).value, 10) || 0;
                const lang = ((document.getElementById('metaSubtitleLang') || {}).value || '').trim();
                const label = ((document.getElementById('metaSubtitleLabel') || {}).value || '').trim();
                const content = ((document.getElementById('metaSubtitleContent') || {}).value || '').trim();
                if (!content) {
                    return;
                }

                Ajax.call([{
                    methodname: 'local_securevideolibrary_save_subtitle',
                    args: {
                        mediaid: activeMetaMediaId,
                        subtitleid: subtitleId,
                        lang: lang,
                        label: label,
                        content: content
                    }
                }])[0].then(function() {
                    resetSubtitleForm();
                    loadMetadata(activeMetaMediaId);
                }).catch(Notification.exception);
            });
        }

        const subCancel = document.getElementById('metaSubtitleCancelBtn');
        if (subCancel) {
            subCancel.addEventListener('click', resetSubtitleForm);
        }

        // Subtitle edit/delete delegation.
        const subList = document.getElementById('metaSubtitlesList');
        if (subList) {
            subList.addEventListener('click', function(e) {
                const editBtn = e.target.closest('.btn-meta-edit-subtitle');
                if (editBtn) {
                    const id = parseInt(editBtn.getAttribute('data-subtitleid'), 10);
                    const found = metaSubtitles.find(function(s) {
                        return parseInt(s.id, 10) === id;
                    });
                    if (found) {
                        document.getElementById('metaSubtitleId').value = String(found.id);
                        document.getElementById('metaSubtitleLang').value = found.lang;
                        document.getElementById('metaSubtitleLabel').value = found.label;
                        document.getElementById('metaSubtitleContent').value = found.content;
                        document.getElementById('metaSubtitleCancelBtn').classList.remove('d-none');
                    }
                    return;
                }

                const delBtn = e.target.closest('.btn-meta-delete-subtitle');
                if (delBtn) {
                    const id = parseInt(delBtn.getAttribute('data-subtitleid'), 10);
                    const found = metaSubtitles.find(function(s) {
                        return parseInt(s.id, 10) === id;
                    });
                    const label = found ? found.label : '';
                    Str.get_strings([
                        {key: 'confirmdeletesubtitle', component: 'local_securevideolibrary', param: label},
                        {key: 'delete', component: 'local_securevideolibrary'},
                        {key: 'cancel', component: 'moodle'}
                    ]).done(function(strings) {
                        Notification.confirm(strings[1], strings[0], strings[1], strings[2], function() {
                            Ajax.call([{
                                methodname: 'local_securevideolibrary_delete_subtitle',
                                args: {mediaid: activeMetaMediaId, subtitleid: id}
                            }])[0].then(function() {
                                loadMetadata(activeMetaMediaId);
                            }).catch(Notification.exception);
                        });
                    }).fail(Notification.exception);
                }
            });
        }
    }

    return {
        /**
         * Initialize module.
         *
         * @param {boolean} hasProcessing
         */
        init: function(hasProcessing) {
            setupModalCloseHandler();
            setupPreviewHandlers();
            setupDeleteHandlers();
            setupMetadataHandlers();
            setupStatusPolling(hasProcessing);
        }
    };
});
