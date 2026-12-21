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
            // Do not interrupt user if upload/import collapse form or preview modal is open.
            const openCollapse = document.querySelector('#uploadCollapse.show, #importCollapse.show');
            const openModal = document.querySelector('#videoPreviewModal.show');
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
            setupStatusPolling(hasProcessing);
        }
    };
});
