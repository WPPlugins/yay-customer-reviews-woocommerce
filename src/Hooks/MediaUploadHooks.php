<?php
namespace YayRev\Hooks;

use YayRev\Services\MediaService;
use YayRev\Support\Cache;
use YayRev\Support\RateLimiter;

defined('ABSPATH') || exit;

/**
 * MediaUploadHooks - Hook media upload into review form
 */
class MediaUploadHooks {
    private MediaService $media_service;

    public function __construct(MediaService $media_service) {
        $this->media_service = $media_service;
    }

    /**
     * Register hooks
     */
    public function register(): void {
        if (!$this->media_service->is_enabled()) {
            return;
        }

        // Add upload field to review form
        add_filter('comment_form_field_comment', [$this, 'render_upload_field'], 20);

        // Handle upload after comment is posted
        add_action('comment_post', [$this, 'handle_upload'], 20, 3);

        // Answer the progress uploader with the redirect target instead of a 302.
        // Late, so other plugins' redirect filters still apply.
        add_filter('comment_post_redirect', [$this, 'respond_to_progress_upload'], 9999, 2);

        // Add enctype to form
        add_filter('comment_form_defaults', [$this, 'add_form_enctype']);

        // Enqueue assets
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);

        // Delete media when review is deleted
        add_action('delete_comment', [$this, 'delete_review_media']);
    }

    /**
     * Render media upload field
     */
    public function render_upload_field(string $field): string {
        if (!$this->is_product_review_form()) {
            return $field;
        }

        $args = [
            'accept' => $this->media_service->get_accept_attribute(),
            'max_files' => $this->media_service->get_max_file_count(),
            'image_allowed' => $this->media_service->is_image_allowed(),
            'video_allowed' => $this->media_service->is_video_allowed(),
            'image_settings' => $this->media_service->get_image_settings(),
            'video_settings' => $this->media_service->get_video_settings(),
        ];

        $args = apply_filters('yayrev_media_upload_args', $args);

        ob_start();
        yayrev_get_template('review-form/media-upload.php', $args);
        $media_upload_html = ob_get_clean();
        $field .= $media_upload_html;
        return $field;
    }

    /**
     * Handle file upload after comment is posted
     */
    public function handle_upload(int $comment_id, $comment_approved, array $comment_data): void {
        // Only for product reviews
        $comment = get_comment($comment_id);
        if (!$comment || $comment->comment_type !== 'review') {
            return;
        }

        // Check if files were uploaded
        if (empty($_FILES['yayrev_media']) || empty($_FILES['yayrev_media']['name'][0])) {
            return;
        }

        // Rate limiting: 10 uploads per 5 minutes per user/IP
        $identifier = RateLimiter::get_identifier();
        if (RateLimiter::check('media_upload', $identifier, 10, 300)) {
            yayrev_log('Rate limit exceeded for media upload', ['identifier' => $identifier]);
            return;
        }

        // Reorganize $_FILES array
        $files = self::reorganize_files($_FILES['yayrev_media']);

        if (empty($files)) {
            return;
        }

        // Process upload
        $result = $this->media_service->handle_upload($comment_id, $files);

        if (is_wp_error($result)) {
            // Log error but don't block comment
            yayrev_log('Media upload error: ' . $result->get_error_message());
        } else {
            // Invalidate media overview cache
            Cache::invalidate_media_overview();
        }
    }

    /**
     * Send the redirect target as JSON when review-form.js posted the review with
     * an upload progress bar (X-YayRev-Upload header).
     *
     * XMLHttpRequest follows a 302 on its own, so the product page would be built
     * once for the hidden request and again when the script navigates. The script
     * navigates to this URL instead, landing exactly where the native POST would.
     * Comment cookies are already set when this filter runs.
     *
     * @param string      $location Redirect target after the comment is saved
     * @param \WP_Comment $comment  The saved comment
     */
    public function respond_to_progress_upload(string $location, $comment): string {
        if (empty($_SERVER['HTTP_X_YAYREV_UPLOAD']) || !$comment instanceof \WP_Comment || $comment->comment_type !== 'review') {
            return $location;
        }

        // Same checks wp_safe_redirect() applies to the native redirect
        $location = wp_validate_redirect(wp_sanitize_redirect($location), admin_url());

        wp_send_json(['redirect' => $location]);
    }

    /**
     * Reorganize $_FILES array from multiple upload format
     */
    public static function reorganize_files(array $files_array): array {
        $files = [];

        if (!is_array($files_array['name'])) {
            return [$files_array];
        }

        $count = count($files_array['name']);

        for ($i = 0; $i < $count; $i++) {
            if (empty($files_array['name'][$i])) {
                continue;
            }

            $files[] = [
                'name' => $files_array['name'][$i],
                'type' => $files_array['type'][$i],
                'tmp_name' => $files_array['tmp_name'][$i],
                'error' => $files_array['error'][$i],
                'size' => $files_array['size'][$i],
            ];
        }

        return $files;
    }

    /**
     * Add enctype attribute to comment form
     */
    public function add_form_enctype(array $defaults): array {
        if (!$this->is_product_review_form()) {
            return $defaults;
        }

        // Set enctype via document.currentScript (not DOMContentLoaded + getElementById):
        // deferred/delayed inline scripts can miss DOMContentLoaded entirely, silently
        // leaving the form urlencoded and $_FILES empty.
        if (isset($defaults['id_form'])) {
            add_action('comment_form_top', function() {
                echo '<script>
                    (function() {
                        var form = document.currentScript && document.currentScript.closest("form");
                        if (form) {
                            form.setAttribute("enctype", "multipart/form-data");
                            form.enctype = "multipart/form-data";
                        }
                    })();
                </script>';
            });
        }

        return $defaults;
    }

    /**
     * Enqueue media upload assets
     */
    public function enqueue_assets(): void {
        // yayrev_is_product_page(), matching the rest of this class - also true on
        // /reviews/new, which sets the impersonation flag on the `wp` action.
        if (!yayrev_is_product_page()) {
            return;
        }

        wp_enqueue_style(
            'yayrev-media-upload',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/media-upload.css',
            ['yayrev-review-form', 'yayrev-upload-progress'],
            YAYREV_VERSION
        );

        wp_enqueue_script(
            'yayrev-media-upload',
            YAYREV_PLUGIN_URL . 'assets/js/frontend/media-upload.js',
            ['jquery', 'yayrev-review-form', 'yayrev-upload-progress'],
            YAYREV_VERSION,
            true
        );

        wp_localize_script('yayrev-media-upload', 'yayrevMediaConfig', $this->media_service->get_upload_config());
    }

    /**
     * Delete media when review is deleted
     */
    public function delete_review_media(int $comment_id): void {
        $comment = get_comment($comment_id);

        if (!$comment || $comment->comment_type !== 'review') {
            return;
        }

        $this->media_service->delete_review_media($comment_id);

        // Invalidate media overview cache
        Cache::invalidate_media_overview();
    }

    /**
     * Check if current page is product review form.
     */
    private function is_product_review_form(): bool {
        return yayrev_is_product_page() && comments_open();
    }
}
