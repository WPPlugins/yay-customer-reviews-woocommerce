/**
 * YayReviews - Media Upload Handler
 */
(function($) {
    'use strict';

    if (typeof yayrevMediaConfig === 'undefined') {
        console.warn('YayReviews: Media config not found');
        return;
    }

    const config = yayrevMediaConfig;
    const messages = config.messages || {};

    /**
     * Media Upload Handler
     */
    const YayRevMediaUpload = {
        $uploadArea: null,
        $fileInput: null,
        $previewContainer: null,
        $previewGrid: null,
        $errorMessage: null,
        files: [],
        dataTransfer: null,

        /**
         * Initialize
         */
        init: function() {
            if (!config.enabled) return;

            this.$uploadArea = $('#yayrev-upload-area');
            this.$fileInput = $('#yayrev_media');
            this.$previewContainer = $('#yayrev-preview-container');
            this.$previewGrid = $('#yayrev-preview-grid');
            this.$errorMessage = $('#yayrev-media-error');

            if (!this.$uploadArea.length) return;

            this.dataTransfer = new DataTransfer();
            this.bindEvents();
        },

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
         * Reinitialize for dynamically added content (popup mode)
         * Supports optional context parameter to scope selectors
         *
         * @param {jQuery|HTMLElement|string} context - Optional context to search within
         */
        reinit: function(context) {
            if (!config.enabled) return;

            // Reset state
            this.files = [];
            this.dataTransfer = new DataTransfer();

            // Find elements (scoped to context if provided)
            const $ctx = context ? $(context) : $(document);
            this.$uploadArea = $ctx.find('#yayrev-upload-area').length
                ? $ctx.find('#yayrev-upload-area')
                : $('#yayrev-upload-area');
            this.$fileInput = $ctx.find('#yayrev_media').length
                ? $ctx.find('#yayrev_media')
                : $('#yayrev_media');
            this.$previewContainer = $ctx.find('#yayrev-preview-container').length
                ? $ctx.find('#yayrev-preview-container')
                : $('#yayrev-preview-container');
            this.$previewGrid = $ctx.find('#yayrev-preview-grid').length
                ? $ctx.find('#yayrev-preview-grid')
                : $('#yayrev-preview-grid');
            this.$errorMessage = $ctx.find('#yayrev-media-error').length
                ? $ctx.find('#yayrev-media-error')
                : $('#yayrev-media-error');

            if (!this.$uploadArea.length) return;

            // Unbind previous handlers to avoid duplicates
            this.$uploadArea.find('.yayrev-upload-dropzone').off('click');
            this.$fileInput.off('change');
            this.$uploadArea.off('dragover dragenter dragleave dragend drop');

            // Rebind events
            this.bindEvents();

            // Clear previews
            this.$previewGrid.empty();
            this.$previewContainer.hide();
            this.hideError();
        }
    };

    // Initialize on document ready
    $(function() {
        YayRevMediaUpload.init();
    });

    // Expose to window for external access (popup mode, dynamic content)
    window.YayRevMediaUpload = YayRevMediaUpload;

})(jQuery);
