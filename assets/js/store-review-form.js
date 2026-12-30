/**
 * Store Review Form JavaScript
 *
 * @package YayReviews
 */
(function($) {
    'use strict';

    var StoreReviewForm = {
        form: null,
        submitBtn: null,
        preview: null,
        files: [],
        settings: {},

        init: function() {
            this.form = $('#yayrev-store-review-form');
            if (!this.form.length) return;

            this.submitBtn = $('#yayrev-submit-btn');
            this.preview = $('#yayrev-media-preview');
            this.settings = window.yayrevStoreReview || {};

            this.bindEvents();
            this.initRatingInputs();
            this.initCharCount();
        },

        bindEvents: function() {
            var self = this;

            // File upload
            $('#review_media').on('change', function(e) {
                self.handleFiles(e.target.files);
            });

            // Drag and drop
            var $dropzone = $('#yayrev-store-review-dropzone');
            $dropzone.on('dragover dragenter', function(e) {
                e.preventDefault();
                $(this).addClass('dragover');
            }).on('dragleave drop', function(e) {
                e.preventDefault();
                $(this).removeClass('dragover');
            }).on('drop', function(e) {
                self.handleFiles(e.originalEvent.dataTransfer.files);
            });

            // Form submission
            this.form.on('submit', function(e) {
                e.preventDefault();
                self.submitForm();
            });

            // Character count
            $('#review_content').on('input', function() {
                var count = $(this).val().length;
                $('.yayrev-char-count .current').text(count);
            });
        },

        /**
         * Wire every rating field to the shared YayRevRatingSelector component so
         * store reviews use the configured rating type (icons, labels, modes).
         */
        initRatingInputs: function() {
            var self = this;

            this.form.find('.yayrev-rating-input').each(function() {
                var container = this;
                var selector = new window.YayRevRatingSelector(container);

                selector.on('change', function(detail) {
                    var $wrapper = $(container).closest('.yayrev-star-rating');
                    var $field = $(container).closest('.yayrev-field');

                    self.updateRatingText($wrapper, detail.value, detail.label);

                    // Clear error state on selection
                    $field.removeClass('has-error');
                    $field.find('.yayrev-field-error').remove();
                });
            });
        },

        initCharCount: function() {
            var content = $('#review_content');
            if (content.length) {
                $('.yayrev-char-count .current').text(content.val().length);
            }
        },

        updateRatingText: function($container, value, label) {
            if (label) {
                $container.find('.yayrev-rating-text').text(label);
                return;
            }

            var texts = {
                1: this.settings.i18n?.rating1 || 'Poor',
                2: this.settings.i18n?.rating2 || 'Fair',
                3: this.settings.i18n?.rating3 || 'Good',
                4: this.settings.i18n?.rating4 || 'Very Good',
                5: this.settings.i18n?.rating5 || 'Excellent'
            };
            $container.find('.yayrev-rating-text').text(texts[value] || '');
        },

        handleFiles: function(fileList) {
            var self = this;
            var maxFiles = this.settings.maxFiles || 5;
            var maxImageSize = this.settings.maxImageSize || 5242880;
            var maxVideoSize = this.settings.maxVideoSize || 52428800;
            var allowVideo = this.settings.allowVideo !== false;

            var allowedImageTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            var allowedVideoTypes = ['video/mp4', 'video/webm', 'video/quicktime'];

            $.each(fileList, function(i, file) {
                if (self.files.length >= maxFiles) {
                    self.showToast(self.settings.i18n?.maxFilesReached || 'Maximum files reached', 'error');
                    return false;
                }

                var isImage = allowedImageTypes.indexOf(file.type) !== -1;
                var isVideo = allowedVideoTypes.indexOf(file.type) !== -1;

                if (!isImage && (!allowVideo || !isVideo)) {
                    self.showToast(self.settings.i18n?.invalidFileType || 'Invalid file type', 'error');
                    return true;
                }

                var maxSize = isImage ? maxImageSize : maxVideoSize;
                if (file.size > maxSize) {
                    self.showToast(self.settings.i18n?.fileTooLarge || 'File too large', 'error');
                    return true;
                }

                self.files.push(file);
                self.addPreview(file, self.files.length - 1);
            });

            this.updateFileInput();
        },

        addPreview: function(file, index) {
            var self = this;
            var isVideo = file.type.indexOf('video') === 0;
            var $item = $('<div class="yayrev-preview-item" data-index="' + index + '"></div>');

            if (isVideo) {
                var $video = $('<video class="yayrev-preview-video" muted playsinline preload="metadata"></video>');
                // #t=0.1 makes browsers (notably Safari) paint a frame instead of a blank tile.
                $video.attr('src', URL.createObjectURL(file) + '#t=0.1');
                $item.append($video, '<span class="yayrev-preview-video-icon"><svg viewBox="0 0 24 24"><polygon points="5 3 19 12 5 21 5 3"/></svg></span>');
            } else {
                var $img = $('<img>');
                $img.attr('src', URL.createObjectURL(file));
                $item.append($img);
            }

            var $remove = $('<button type="button" class="yayrev-preview-remove">&times;</button>');
            $remove.on('click', function() {
                self.removeFile(index);
            });
            $item.append($remove);

            this.preview.append($item);
        },

        removeFile: function(index) {
            this.files.splice(index, 1);
            // Previews are rebuilt below; release the old blob URLs first.
            this.preview.find('img, video').each(function() {
                URL.revokeObjectURL(this.src.split('#')[0]);
            });
            this.preview.empty();

            var self = this;
            $.each(this.files, function(i, file) {
                self.addPreview(file, i);
            });

            this.updateFileInput();
        },

        updateFileInput: function() {
            var dt = new DataTransfer();
            $.each(this.files, function(i, file) {
                dt.items.add(file);
            });
            $('#review_media')[0].files = dt.files;
        },

        submitForm: function() {
            var self = this;

            // Validate
            if (!this.validate()) {
                return;
            }

            // Show loading state
            this.setLoading(true);

            // Prepare form data
            var formData = new FormData(this.form[0]);
            var progress = window.YayRevUploadProgress;
            var mediaField = this.form.find('.yayrev-media-upload')[0];
            var request = {
                url: this.settings.ajaxUrl || '/wp-admin/admin-ajax.php',
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false
            };

            // Show upload progress when photos/videos are attached
            if (progress && mediaField && progress.hasFiles(formData)) {
                request.xhr = progress.xhr(mediaField);
            }

            // Submit via AJAX
            $.ajax($.extend(request, {
                success: function(response) {
                    self.setLoading(false);

                    if (!response.success && progress) {
                        // admin-ajax reports a rejected review as HTTP 200
                        progress.reset(mediaField);
                    }

                    if (response.success) {
                        self.showSuccess(response.data?.message, response.data?.description);
                    } else {
                        self.showToast(response.data?.message || 'Error', 'error');
                    }
                },
                error: function(xhr) {
                    self.setLoading(false);
                    var message = 'Something went wrong';
                    try {
                        var data = JSON.parse(xhr.responseText);
                        message = data.data?.message || message;
                    } catch(e) {}
                    self.showToast(message, 'error');
                }
            }));
        },

        validate: function() {
            var valid = true;

            // Clear previous errors
            this.form.find('.yayrev-field').removeClass('has-error');
            this.form.find('.yayrev-field-error').remove();

            // Overall rating required
            if (!this.form.find('input[name="overall_rating"]').val()) {
                this.addError('.yayrev-overall-rating', this.settings.i18n?.ratingRequired || 'Please select a rating');
                valid = false;
            }

            // Review content required
            var content = $('#review_content').val().trim();
            if (!content) {
                this.addError('#review_content', this.settings.i18n?.reviewRequired || 'Please write a review');
                valid = false;
            }

            return valid;
        },

        addError: function(selector, message) {
            var $field = $(selector).closest('.yayrev-field');
            $field.addClass('has-error');
            $field.append('<span class="yayrev-field-error">' + $('<span>').text(message).html() + '</span>');
        },

        setLoading: function(loading) {
            if (loading) {
                this.submitBtn.prop('disabled', true);
                this.submitBtn.find('.yayrev-btn-text').hide();
                this.submitBtn.find('.yayrev-btn-loading').show();
            } else {
                this.submitBtn.prop('disabled', false);
                this.submitBtn.find('.yayrev-btn-text').show();
                this.submitBtn.find('.yayrev-btn-loading').hide();
            }
        },

        showSuccess: function(message, description) {
            this.form.find('.yayrev-field, .yayrev-criteria-section, .yayrev-order-info, .yayrev-submit').hide();
            var $success = $('#yayrev-success-message');
            // Approved vs pending description, decided by StoreReviewService::submit()
            if (description) {
                $success.find('.yayrev-success-state__text').text(description);
            }
            $success.show().find('.yayrev-success-state__title').trigger('focus');

            // Scroll to top of form
            $('html, body').animate({
                scrollTop: $('.yayrev-store-review-form').offset().top - 50
            }, 300);
        },

        showToast: function(message, type) {
            var $toast = $('<div class="yayrev-toast ' + (type || 'success') + '">' + message + '</div>');
            $('body').append($toast);

            setTimeout(function() {
                $toast.fadeOut(300, function() {
                    $(this).remove();
                });
            }, 4000);
        }
    };

    $(document).ready(function() {
        StoreReviewForm.init();
    });

})(jQuery);
