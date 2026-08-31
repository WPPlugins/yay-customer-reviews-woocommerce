/**
 * YayRev Survey — media upload widget.
 *
 * Adapted from assets/js/frontend/media-upload.js (Product Review's field):
 * same dropzone/preview/validation pattern (incl. client-side video duration
 * check via a probe <video> element — server can't reliably validate this),
 * but instantiable per-question — a survey can show several media-enabled
 * questions at once (single_page mode), which the original singleton (fixed
 * #yayrev-upload-area ids) can't support.
 *
 * Limits: images up to 5 files, 5MB each; videos up to 2 files, 50MB each, 60s max.
 */
(function () {
    'use strict';

    var IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    var VIDEO_TYPES = ['video/mp4', 'video/webm', 'video/quicktime'];
    var IMAGE_MAX_COUNT = 5;
    var IMAGE_MAX_SIZE = 5 * 1024 * 1024;
    var VIDEO_MAX_COUNT = 2;
    var VIDEO_MAX_SIZE = 50 * 1024 * 1024;
    var VIDEO_MAX_DURATION = 60;

    function classify(file) {
        if (IMAGE_TYPES.indexOf(file.type) !== -1) return 'image';
        if (VIDEO_TYPES.indexOf(file.type) !== -1) return 'video';
        return null;
    }

    /**
     * @param {HTMLElement} container Element to render the widget into.
     * @param {Object} i18n Labels: attachScreenshot, removeFile, invalidType,
     *   fileTooLarge, tooManyImages, tooManyVideos, videoTooLong.
     * @return {{getFiles: function(): File[], clear: function(): void}}
     */
    function create(container, i18n) {
        var items = []; // {id, file, type: 'image'|'video'}

        container.innerHTML =
            '<div class="yayrev-survey-upload">' +
                '<div class="yayrev-survey-upload__dropzone">' +
                    '<input type="file" class="yayrev-survey-upload__input" accept="' + IMAGE_TYPES.concat(VIDEO_TYPES).join(',') + '" multiple>' +
                    '<span class="yayrev-survey-upload__label">' + esc(i18n.attachScreenshot || 'Add photos/videos') + '</span>' +
                '</div>' +
                '<div class="yayrev-survey-upload__grid"></div>' +
                '<span class="yayrev-survey-error" style="display:none;"></span>' +
            '</div>';

        var dropzone = container.querySelector('.yayrev-survey-upload__dropzone');
        var input = container.querySelector('.yayrev-survey-upload__input');
        var grid = container.querySelector('.yayrev-survey-upload__grid');
        var errorEl = container.querySelector('.yayrev-survey-error');

        function showError(message) {
            errorEl.textContent = message;
            errorEl.style.display = 'block';
        }

        function hideError() {
            errorEl.style.display = 'none';
        }

        function countType(type) {
            return items.filter(function (it) { return it.type === type; }).length;
        }

        function addFiles(fileList) {
            var imageCount = countType('image');
            var videoCount = countType('video');

            Array.prototype.forEach.call(fileList, function (file) {
                var type = classify(file);
                if (!type) {
                    showError(i18n.invalidType || 'This file type is not allowed.');
                    return;
                }

                if (type === 'image') {
                    if (imageCount >= IMAGE_MAX_COUNT) {
                        showError(i18n.tooManyImages || 'Too many images selected.');
                        return;
                    }
                    if (file.size > IMAGE_MAX_SIZE) {
                        showError(i18n.fileTooLarge || 'File is too large.');
                        return;
                    }
                    imageCount++;
                } else {
                    if (videoCount >= VIDEO_MAX_COUNT) {
                        showError(i18n.tooManyVideos || 'Too many videos selected.');
                        return;
                    }
                    if (file.size > VIDEO_MAX_SIZE) {
                        showError(i18n.fileTooLarge || 'File is too large.');
                        return;
                    }
                    videoCount++;
                }

                hideError();
                addItem(file, type);
            });

            input.value = '';
        }

        function addItem(file, type) {
            var item = { id: 'm' + Date.now() + Math.random(), file: file, type: type };
            items.push(item);
            renderItem(item);
            if (type === 'video') {
                validateVideoDuration(item);
            }
        }

        function validateVideoDuration(item) {
            var probe = document.createElement('video');
            probe.preload = 'metadata';
            probe.muted = true;
            probe.onloadedmetadata = function () {
                URL.revokeObjectURL(probe.src);
                if (probe.duration > VIDEO_MAX_DURATION) {
                    showError(i18n.videoTooLong || 'Video is too long.');
                    removeItem(item.id);
                }
            };
            probe.src = URL.createObjectURL(item.file);
        }

        function removeItem(id) {
            items = items.filter(function (it) { return it.id !== id; });
            var el = grid.querySelector('[data-id="' + id + '"]');
            if (el) el.parentNode.removeChild(el);
        }

        function renderItem(item) {
            var thumb = document.createElement('div');
            thumb.className = 'yayrev-survey-upload__item';
            thumb.setAttribute('data-id', item.id);

            if (item.type === 'video') {
                var video = document.createElement('video');
                video.className = 'yayrev-survey-upload__thumb';
                video.muted = true;
                video.src = URL.createObjectURL(item.file);
                thumb.appendChild(video);

                var icon = document.createElement('span');
                icon.className = 'yayrev-survey-upload__video-icon';
                icon.setAttribute('aria-hidden', 'true');
                icon.textContent = '▶';
                thumb.appendChild(icon);
            } else {
                var img = document.createElement('img');
                img.className = 'yayrev-survey-upload__thumb';
                img.alt = '';
                thumb.appendChild(img);

                var reader = new FileReader();
                reader.onload = function (e) { img.setAttribute('src', e.target.result); };
                reader.readAsDataURL(item.file);
            }

            var removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'yayrev-survey-upload__remove';
            removeBtn.innerHTML = '&times;';
            removeBtn.setAttribute('aria-label', i18n.removeFile || 'Remove');
            removeBtn.addEventListener('click', function (e) {
                e.preventDefault();
                removeItem(item.id);
            });
            thumb.appendChild(removeBtn);

            grid.appendChild(thumb);
        }

        function clear() {
            items = [];
            grid.innerHTML = '';
            input.value = '';
            hideError();
        }

        /** Re-attaches previously selected files (e.g. returning to review after a submit error) without re-running count/size limits, since they already passed once. */
        function restoreFiles(files) {
            Array.prototype.forEach.call(files, function (file) {
                var type = classify(file);
                if (type) addItem(file, type);
            });
        }

        dropzone.addEventListener('click', function () {
            input.click();
        });

        input.addEventListener('change', function (e) {
            addFiles(e.target.files);
        });

        dropzone.addEventListener('dragover', function (e) {
            e.preventDefault();
            dropzone.classList.add('dragging');
        });
        dropzone.addEventListener('dragleave', function () {
            dropzone.classList.remove('dragging');
        });
        dropzone.addEventListener('drop', function (e) {
            e.preventDefault();
            dropzone.classList.remove('dragging');
            addFiles(e.dataTransfer.files);
        });

        return {
            getFiles: function () { return items.map(function (it) { return it.file; }); },
            restoreFiles: restoreFiles,
            clear: clear,
        };
    }

    function esc(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    window.YayRevSurveyMediaUpload = { create: create };
})();
