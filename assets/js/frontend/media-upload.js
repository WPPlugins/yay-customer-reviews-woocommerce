/**
 * YayReviews - Media Upload Handler
 *
 * One instance per .yayrev-media-upload-field: a page can show the field more
 * than once (inline review form + popup/slider widget), and a shared singleton
 * left both copies writing into the same file list and preview grid.
 */
(function($) {
    'use strict';

    if (typeof yayrevMediaConfig === 'undefined') {
        console.warn('YayReviews: Media config not found');
        return;
    }

    const config = yayrevMediaConfig;
    const messages = config.messages || {};
    const INSTANCE_KEY = 'yayrevMediaUploadField';

    /**
     * Media upload field
     *
     * @param {jQuery} $root The .yayrev-media-upload-field wrapper
     */
    function MediaUploadField($root) {
        this.$root = $root;
        this.$uploadArea = $root.find('.yayrev-upload-area');
        this.$fileInput = $root.find('.yayrev-file-input');
        this.$previewContainer = $root.find('.yayrev-preview-container');
        this.$previewGrid = $root.find('.yayrev-preview-grid');
        this.$errorMessage = $root.find('.yayrev-error-message');
        this.files = [];
        this.dataTransfer = new DataTransfer();

        this.bindEvents();
    }

    MediaUploadField.prototype = {
        /**
         * Bind events
         */
        bindEvents: function() {
            const self = this;

            // Click to browse
            this.$uploadArea.find('.yayrev-upload-dropzone').on('click', function(e) {
                if (!$(e.target).is('input')) {
                    self.$fileInput.trigger('click');
                }
            });

            // File input change
            this.$fileInput.on('change', function(e) {
                self.handleFiles(e.target.files);
            });

            // Drag and drop
            this.$uploadArea
                .on('dragover dragenter', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    $(this).addClass('dragging');
                })
                .on('dragleave dragend drop', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    $(this).removeClass('dragging');
                })
                .on('drop', function(e) {
                    const files = e.originalEvent.dataTransfer.files;
                    self.handleFiles(files);
                });
        },

        /**
         * Handle selected files
         */
        handleFiles: function(fileList) {
            const self = this;
            const newFiles = Array.from(fileList);

            // Validate each file
            const validFiles = [];
            let imageCount = this.countType('image');
            let videoCount = this.countType('video');

            for (const file of newFiles) {
                const validation = this.validateFile(file, imageCount, videoCount);

                if (validation.valid) {
                    validFiles.push(file);

                    if (validation.type === 'image') {
                        imageCount++;
                    } else if (validation.type === 'video') {
                        videoCount++;
                    }
                } else {
                    this.showError(validation.message);
                    this.updateFileInput(); // Restore input to match our state
                    return;
                }
            }

            // Check total count
            if (this.files.length + validFiles.length > config.maxFiles) {
                this.showError(messages.tooManyFiles);
                this.updateFileInput(); // Restore input to match our state
                return;
            }

            // Add valid files
            validFiles.forEach(function(file) {
                self.addFile(file);
            });

            this.hideError();
            this.updatePreview();
            this.updateFileInput();
        },

        /**
         * Validate a single file
         */
        validateFile: function(file, currentImageCount, currentVideoCount) {
            const extension = file.name.split('.').pop().toLowerCase();
            const isImage = config.image.extensions.includes(extension);
            const isVideo = config.video.extensions.includes(extension);

            // Check type
            if (!isImage && !isVideo) {
                return { valid: false, message: messages.invalidType };
            }

            // Check image
            if (isImage) {
                if (!config.image.enabled) {
                    return { valid: false, message: messages.invalidType };
                }

                if (currentImageCount >= config.image.maxCount) {
                    return { valid: false, message: messages.tooManyImages };
                }

                if (file.size > config.image.maxSizeBytes) {
                    return { valid: false, message: messages.fileTooLarge };
                }

                return { valid: true, type: 'image' };
            }

            // Check video
            if (isVideo) {
                if (!config.video.enabled) {
                    return { valid: false, message: messages.invalidType };
                }

                if (currentVideoCount >= config.video.maxCount) {
                    return { valid: false, message: messages.tooManyVideos };
                }

                if (file.size > config.video.maxSizeBytes) {
                    return { valid: false, message: messages.fileTooLarge };
                }

                return { valid: true, type: 'video' };
            }

            return { valid: false, message: messages.invalidType };
        },

        /**
         * Add file to list
         */
        addFile: function(file) {
            const extension = file.name.split('.').pop().toLowerCase();
            const isVideo = config.video.extensions.includes(extension);

            this.files.push({
                file: file,
                type: isVideo ? 'video' : 'image',
                preview: null,
                id: Date.now() + Math.random()
            });

            // Add to DataTransfer
            this.dataTransfer.items.add(file);
        },

        /**
         * Remove file
         */
        removeFile: function(id) {
            const index = this.files.findIndex(f => f.id === id);

            if (index > -1) {
                this.files.splice(index, 1);
                this.rebuildDataTransfer();
                this.updatePreview();
                this.updateFileInput();
            }
        },

        /**
         * Rebuild DataTransfer after removal
         */
        rebuildDataTransfer: function() {
            this.dataTransfer = new DataTransfer();
            this.files.forEach(f => {
                this.dataTransfer.items.add(f.file);
            });
        },

        /**
         * Update file input
         */
        updateFileInput: function() {
            this.$fileInput[0].files = this.dataTransfer.files;
        },

        /**
         * Count files by type
         */
        countType: function(type) {
            return this.files.filter(f => f.type === type).length;
        },

        /**
         * Update preview
         */
        updatePreview: function() {
            const self = this;

            if (this.files.length === 0) {
                this.$previewContainer.hide();
                this.$previewGrid.empty();
                return;
            }

            this.$previewContainer.show();
            this.$previewGrid.empty();

            this.files.forEach(function(item) {
                const $thumb = self.createThumbnail(item);
                self.$previewGrid.append($thumb);
            });
        },

        /**
         * Create thumbnail element
         */
        createThumbnail: function(item) {
            const self = this;
            const $thumb = $('<div class="yayrev-preview-item" data-id="' + item.id + '"></div>');
            const $remove = $('<button type="button" class="yayrev-preview-remove">&times;</button>');

            $remove.on('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                self.removeFile(item.id);
            });

            if (item.type === 'video') {
                const $video = $('<video class="yayrev-preview-video" muted></video>');
                $video.attr('src', URL.createObjectURL(item.file));
                $thumb.append($video);
                $thumb.append('<span class="yayrev-preview-video-icon">▶</span>');

                // Validate duration
                $video.on('loadedmetadata', function() {
                    if (this.duration > config.video.maxDuration) {
                        self.showError(messages.videoTooLong);
                        self.removeFile(item.id);
                    }
                });
            } else {
                const $img = $('<img class="yayrev-preview-image" />');
                const reader = new FileReader();

                reader.onload = function(e) {
                    $img.attr('src', e.target.result);
                };

                reader.readAsDataURL(item.file);
                $thumb.append($img);
            }

            $thumb.append($remove);
            return $thumb;
        },

        /**
         * Show error message
         */
        showError: function(message) {
            this.$errorMessage.text(message).show();
        },

        /**
         * Hide error message
         */
        hideError: function() {
            this.$errorMessage.hide();
        },

        /**
         * Drop every staged file and clear the previews
         */
        reset: function() {
            this.files = [];
            this.dataTransfer = new DataTransfer();
            this.updateFileInput();
            this.$previewGrid.empty();
            this.$previewContainer.hide();
            this.hideError();
            window.YayRevUploadProgress.reset(this.$root[0]);
        }
    };

    /**
     * Media Upload Handler
     */
    const YayRevMediaUpload = {
        /**
         * Set up every upload field inside the given context (whole document by
         * default), creating the instance on first sight and resetting it after.
         *
         * @param {jQuery|HTMLElement|string} context - Optional context to search within
         */
        init: function(context) {
            if (!config.enabled) return;

            const $ctx = context ? $(context) : $(document);

            $ctx.find('.yayrev-media-upload-field')
                .addBack('.yayrev-media-upload-field')
                .each(function() {
                    const $root = $(this);
                    const instance = $root.data(INSTANCE_KEY);

                    if (instance) {
                        instance.reset();
                        return;
                    }

                    // Skip a field an override stripped the input out of
                    if (!$root.find('.yayrev-file-input').length) {
                        return;
                    }

                    $root.data(INSTANCE_KEY, new MediaUploadField($root));
                });
        },

        /**
         * Reinitialize for dynamically added content (popup/slider mode)
         *
         * @param {jQuery|HTMLElement|string} context - Optional context to search within
         */
        reinit: function(context) {
            this.init(context);
        },

        /**
         * Drop-in for fetch(url, options) on a review form submit: when the body
         * carries files, the form's upload field shows a progress bar while they
         * upload. Without files (or a field) it is plain fetch().
         *
         * @param {HTMLElement} form    The review form holding the upload field
         * @param {string}      url
         * @param {Object}      options fetch() options: headers, body
         * @return {Promise} Resolves with a fetch-like response
         */
        post: function(form, url, options) {
            const field = $(form).find('.yayrev-media-upload-field').first().data(INSTANCE_KEY);

            return window.YayRevUploadProgress.post(
                url,
                options,
                field ? field.$root[0] : null,
                field ? field.$errorMessage[0] : null
            );
        }
    };

    // Initialize on document ready
    $(function() {
        YayRevMediaUpload.init();
    });

    // Expose to window for external access (popup mode, dynamic content)
    window.YayRevMediaUpload = YayRevMediaUpload;

})(jQuery);
