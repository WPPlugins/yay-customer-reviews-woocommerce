/**
 * YayReviews - Video Thumbnail Extractor
 *
 * Extracts thumbnail frames from videos using Canvas API
 * Caches thumbnails in localStorage for performance
 */
(function($) {
    'use strict';

    const CACHE_PREFIX = 'yayrev_video_thumb_';
    const CACHE_VERSION = 'v1';
    const SEEK_TIME = 1; // Extract frame at 1 second
    const THUMB_WIDTH = 300;
    const THUMB_HEIGHT = 300;

    const VideoThumbnail = {
        /**
         * Initialize - process all video thumbnails on page
         */
        init: function() {
            this.processVideoThumbnails();
            this.observeNewContent();
        },

        /**
         * Process all video thumbnails on the page
         */
        processVideoThumbnails: function() {
            // Find all video thumbnails that need extraction
            $('.yayrev-media-thumb[data-type="video"], .yayrev-product-media-item[data-type="video"]').each((_, el) => {
                this.processThumbnail($(el));
            });
        },

        /**
         * Process a single thumbnail element
         */
        processThumbnail: function($thumb) {
            const $img = $thumb.find('img');
            const videoUrl = $thumb.data('video-url');

            // Skip if no video URL or already has valid thumbnail
            if (!videoUrl) return;

            const currentSrc = $img.attr('src') || '';
            if (currentSrc && !currentSrc.includes('data:') && currentSrc !== '') {
                // Has a real thumbnail URL, skip
                return;
            }

            // Check cache first
            const cached = this.getCached(videoUrl);
            if (cached) {
                $img.attr('src', cached);
                $thumb.addClass('yayrev-thumb-loaded');
                return;
            }

            // Show loading state
            $thumb.addClass('yayrev-thumb-loading');

            // Extract thumbnail
            this.extractThumbnail(videoUrl)
                .then(dataUrl => {
                    $img.attr('src', dataUrl);
                    $thumb.removeClass('yayrev-thumb-loading').addClass('yayrev-thumb-loaded');
                    this.setCached(videoUrl, dataUrl);
                })
                .catch(() => {
                    // Use fallback SVG on error
                    $img.attr('src', this.getFallbackSvg());
                    $thumb.removeClass('yayrev-thumb-loading').addClass('yayrev-thumb-error');
                });
        },

        /**
         * Extract thumbnail from video URL
         * @param {string} videoUrl - URL of the video
         * @returns {Promise<string>} - Data URL of the thumbnail
         */
        extractThumbnail: function(videoUrl) {
            return new Promise((resolve, reject) => {
                const video = document.createElement('video');
                video.crossOrigin = 'anonymous';
                video.muted = true;
                video.preload = 'metadata';
                video.playsInline = true;
                video.setAttribute('playsinline', '');
                video.setAttribute('webkit-playsinline', '');

                const cleanup = () => {
                    video.removeEventListener('loadeddata', onLoaded);
                    video.removeEventListener('seeked', onSeeked);
                    video.removeEventListener('error', onError);
                    video.src = '';
                    video.load();
                };

                const onError = () => {
                    cleanup();
                    reject(new Error('Failed to load video'));
                };

                const onSeeked = () => {
                    try {
                        const canvas = document.createElement('canvas');
                        const ctx = canvas.getContext('2d');

                        // Calculate dimensions maintaining aspect ratio
                        const aspectRatio = video.videoWidth / video.videoHeight;
                        let width = THUMB_WIDTH;
                        let height = THUMB_HEIGHT;

                        if (aspectRatio > 1) {
                            height = width / aspectRatio;
                        } else {
                            width = height * aspectRatio;
                        }

                        canvas.width = width;
                        canvas.height = height;

                        // Draw video frame to canvas
                        ctx.drawImage(video, 0, 0, width, height);

                        // Convert to data URL
                        const dataUrl = canvas.toDataURL('image/jpeg', 0.8);
                        cleanup();
                        resolve(dataUrl);
                    } catch (e) {
                        cleanup();
                        reject(e);
                    }
                };

                const onLoaded = () => {
                    // Seek to specific time or 10% of duration
                    const seekTime = Math.min(SEEK_TIME, video.duration * 0.1);
                    video.currentTime = seekTime;
                };

                video.addEventListener('loadeddata', onLoaded);
                video.addEventListener('seeked', onSeeked);
                video.addEventListener('error', onError);

                // Set timeout for slow connections
                setTimeout(() => {
                    // timeout while still loading, skip if already cleaned up/settled.
                    if (video.src && video.readyState < 2) {
                        cleanup();
                        reject(new Error('Video load timeout'));
                    }
                }, 10000);

                video.src = videoUrl;

                // Play video to extract thumbnail (mobile block autoplay)
                try {
                    video.play();
                } catch (e) {

                }
            });
        },

        /**
         * Get cached thumbnail
         */
        getCached: function(videoUrl) {
            try {
                const key = this.getCacheKey(videoUrl);
                const cached = localStorage.getItem(key);
                if (cached) {
                    const data = JSON.parse(cached);
                    if (data.version === CACHE_VERSION) {
                        return data.dataUrl;
                    }
                }
            } catch (e) {
                // Ignore cache errors
            }
            return null;
        },

        /**
         * Set cached thumbnail
         */
        setCached: function(videoUrl, dataUrl) {
            try {
                const key = this.getCacheKey(videoUrl);
                localStorage.setItem(key, JSON.stringify({
                    version: CACHE_VERSION,
                    dataUrl: dataUrl
                }));
            } catch (e) {
                // Ignore cache errors (quota exceeded, etc.)
            }
        },

        /**
         * Generate cache key from video URL
         */
        getCacheKey: function(videoUrl) {
            // Simple hash of URL
            let hash = 0;
            for (let i = 0; i < videoUrl.length; i++) {
                const char = videoUrl.charCodeAt(i);
                hash = ((hash << 5) - hash) + char;
                hash = hash & hash;
            }
            return CACHE_PREFIX + Math.abs(hash).toString(16);
        },

        /**
         * Get fallback SVG for failed extractions
         */
        getFallbackSvg: function() {
            return 'data:image/svg+xml,' + encodeURIComponent(`
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" width="100" height="100">
                    <rect fill="#1a1a2e" width="100" height="100"/>
                    <polygon fill="#fff" points="40,30 40,70 70,50" opacity="0.8"/>
                </svg>
            `.trim());
        },

        /**
         * Observe for dynamically added content
         */
        observeNewContent: function() {
            const observer = new MutationObserver((mutations) => {
                mutations.forEach((mutation) => {
                    mutation.addedNodes.forEach((node) => {
                        if (node.nodeType === 1) {
                            const $node = $(node);
                            if ($node.hasClass('yayrev-media-thumb') || $node.hasClass('yayrev-product-media-item')) {
                                this.processThumbnail($node);
                            }
                            $node.find('.yayrev-media-thumb[data-type="video"], .yayrev-product-media-item[data-type="video"]').each((_, el) => {
                                this.processThumbnail($(el));
                            });
                        }
                    });
                });
            });

            observer.observe(document.body, {
                childList: true,
                subtree: true
            });
        }
    };

    // Initialize on document ready
    $(function() {
        VideoThumbnail.init();
    });

    // Expose for external use
    window.YayRevVideoThumbnail = VideoThumbnail;

})(jQuery);
