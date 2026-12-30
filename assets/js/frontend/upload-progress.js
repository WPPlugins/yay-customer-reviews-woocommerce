/**
 * YayReviews - Upload Progress
 *
 * Shared upload progress bar for every storefront form that sends files
 * (product reviews, store reviews, surveys). fetch() can't report upload
 * progress, so requests that carry files go through XMLHttpRequest instead.
 */
(function() {
    'use strict';

    const i18n = (window.yayrevUploadProgress && window.yayrevUploadProgress.i18n) || {};
    const BAR_KEY = '__yayrevUploadProgress';

    /**
     * Whether a request body carries at least one non-empty file
     */
    function hasFiles(body) {
        if (!(body instanceof FormData)) return false;

        for (const value of body.values()) {
            if (value instanceof File && value.size > 0) return true;
        }

        return false;
    }

    /**
     * The progress bar inside `mount`, created on first use. The markup is built
     * here rather than in templates so theme overrides get it too.
     *
     * @param {HTMLElement}      mount  Element the bar lives in; gets .is-uploading while busy
     * @param {HTMLElement|null} before Optional child of `mount` to insert the bar before
     */
    function bar(mount, before) {
        if (mount[BAR_KEY]) return mount[BAR_KEY];

        const root = document.createElement('div');
        root.className = 'yayrev-upload-progress';
        root.setAttribute('role', 'progressbar');
        root.setAttribute('aria-valuemin', '0');
        root.setAttribute('aria-valuemax', '100');
        root.innerHTML =
            '<div class="yayrev-upload-progress__track"><div class="yayrev-upload-progress__bar"></div></div>' +
            '<span class="yayrev-upload-progress__label" aria-live="polite"></span>';
        mount.insertBefore(root, before && before.parentNode === mount ? before : null);

        const fill = root.querySelector('.yayrev-upload-progress__bar');
        const label = root.querySelector('.yayrev-upload-progress__label');

        function show(value, text) {
            root.style.display = '';
            root.setAttribute('aria-valuenow', String(value));
            fill.style.width = value + '%';
            label.textContent = text;
        }

        const controller = {
            /**
             * @param {number|null} percent 0-100, or null once the bytes are sent and the server is saving
             */
            set: function(percent) {
                const processing = percent === null;
                const value = processing ? 100 : Math.round(percent);

                mount.classList.add('is-uploading');
                root.classList.remove('yayrev-upload-progress--done');
                root.classList.toggle('yayrev-upload-progress--processing', processing);
                show(value, processing
                    ? (i18n.processing || '')
                    : (i18n.progress || '%s').replace('%s', value + '%'));
            },

            /**
             * End the upload: a "done" bar on success, hidden otherwise
             */
            finish: function(success) {
                mount.classList.remove('is-uploading');

                if (!success) {
                    root.style.display = 'none';
                    return;
                }

                root.classList.remove('yayrev-upload-progress--processing');
                root.classList.add('yayrev-upload-progress--done');
                show(100, i18n.complete || '');
            },

            reset: function() {
                mount.classList.remove('is-uploading');
                root.style.display = 'none';
            }
        };

        mount[BAR_KEY] = controller;
        return controller;
    }

    /**
     * Drive `progressBar` from an XMLHttpRequest's upload and load events
     */
    function track(xhr, progressBar) {
        xhr.upload.addEventListener('progress', function(e) {
            if (e.lengthComputable) {
                progressBar.set((e.loaded / e.total) * 100);
            }
        });

        // Bytes are sent; the server still has to save the files
        xhr.upload.addEventListener('load', function() {
            progressBar.set(null);
        });

        xhr.addEventListener('load', function() {
            progressBar.finish(xhr.status >= 200 && xhr.status < 300);
        });

        ['error', 'abort', 'timeout'].forEach(function(type) {
            xhr.addEventListener(type, function() {
                progressBar.finish(false);
            });
        });

        progressBar.set(0);
    }

    window.YayRevUploadProgress = {
        hasFiles: hasFiles,

        /**
         * Hide the bar in `mount`, if it has one
         */
        reset: function(mount) {
            if (mount && mount[BAR_KEY]) {
                mount[BAR_KEY].reset();
            }
        },

        /**
         * Drop-in for fetch(url, options) that shows upload progress in `mount`
         * when the body carries files. Without files (or a mount) it is plain
         * fetch(). Resolves with a fetch-like response ({ ok, status, url, text(),
         * json() }) and rejects on a network error.
         *
         * @param {string}           url
         * @param {Object}           options fetch() options: headers, body
         * @param {HTMLElement|null} mount   Where the bar goes
         * @param {HTMLElement|null} before  Optional child of `mount` to put the bar before
         * @return {Promise}
         */
        post: function(url, options, mount, before) {
            if (!mount || !hasFiles(options.body)) {
                return fetch(url, Object.assign({ method: 'POST', credentials: 'same-origin' }, options));
            }

            return new Promise(function(resolve, reject) {
                const xhr = new XMLHttpRequest();

                xhr.open('POST', url);
                Object.entries(options.headers || {}).forEach(function([name, value]) {
                    xhr.setRequestHeader(name, value);
                });

                track(xhr, bar(mount, before));

                xhr.addEventListener('load', function() {
                    const text = xhr.responseText;

                    resolve({
                        ok: xhr.status >= 200 && xhr.status < 300,
                        status: xhr.status,
                        url: xhr.responseURL,
                        text: function() {
                            return Promise.resolve(text);
                        },
                        json: function() {
                            return new Promise(function(done) {
                                done(JSON.parse(text));
                            });
                        }
                    });
                });

                ['error', 'abort', 'timeout'].forEach(function(type) {
                    xhr.addEventListener(type, function() {
                        reject(new TypeError('Network request failed'));
                    });
                });

                xhr.send(options.body);
            });
        },

        /**
         * An `xhr` factory for jQuery.ajax() that shows upload progress in `mount`.
         * Pass it only when the request carries files.
         *
         * @param {HTMLElement}      mount
         * @param {HTMLElement|null} before Optional child of `mount` to put the bar before
         * @return {Function}
         */
        xhr: function(mount, before) {
            return function() {
                const xhr = new XMLHttpRequest();
                track(xhr, bar(mount, before));
                return xhr;
            };
        }
    };
})();
