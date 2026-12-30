<?php
namespace YayRev\Hooks;

use YayRev\Contracts\SettingsInterface;
use YayRev\Services\AvatarService;
use YayRev\Services\MediaService;
use YayRev\Services\ReviewDisplayService;
use YayRev\Models\ReviewMeta;

defined('ABSPATH') || exit;

/**
 * ReviewDisplayHooks - Modify review display output
 */
class ReviewDisplayHooks {
    private SettingsInterface $settings;
    private MediaService $media_service;
    private ?GeolocationService $geolocation_service = null;
    private ReviewDisplayService $display_service;

    public function __construct(
        SettingsInterface $settings,
        MediaService $media_service,
        ?GeolocationService $geolocation_service = null,
        ?ReviewDisplayService $display_service = null
    ) {
        $this->settings = $settings;
        $this->media_service = $media_service;
        $this->geolocation_service = $geolocation_service;
        $this->display_service = $display_service ?? new ReviewDisplayService($settings);
    }

    /**
     * Register hooks
     */
    public function register(): void {

        add_filter( 'comments_template', [$this, 'custom_comments_template'], PHP_INT_MAX );

        add_filter( 'wc_get_template', [$this, 'custom_single_review_template'], 10, 2 );

        // Add layout class to reviews wrapper
        add_filter('yayrev_reviews_wrapper_class', [$this, 'add_layout_class']);

        // Prefetch reviewer counts before comments are rendered (prevents N+1 queries)
        add_filter('comments_array', [$this, 'prefetch_reviewer_counts_for_comments'], 10, 2);

        // Format reviewer name based on settings
        add_filter('get_comment_author', [$this, 'format_comment_author'], 10, 3);

        // Replace avatar with initials if configured
        add_filter('get_avatar', [$this, 'maybe_replace_avatar_with_initials'], 10, 6);

        // Add review count after author name
        add_filter('get_comment_author', [$this, 'append_review_count'], 20, 3);

        // Format review date based on settings
        add_filter('get_comment_date', [$this, 'format_comment_date'], 10, 3);

        // Hide date if disabled via CSS class
        add_filter('comment_class', [$this, 'add_date_hidden_class'], 10, 5);

        // Save anonymous flag when review is posted
        add_action('comment_post', [$this, 'save_anonymous_flag'], 10, 3);

        // Add title to review
        add_filter('woocommerce_review_before_comment_text', [$this, 'render_review_title'], 10);

        // Add media to review
        add_filter('woocommerce_review_after_comment_text', [$this, 'render_review_media'], 10);

        // Review rating row
        add_action('yayrev_review_rating_row', [$this, 'render_overall_rating'], 10);
        add_action('yayrev_review_meta_badges', [$this, 'render_verified_badge'], 10);
        add_action('yayrev_review_rating_row', [$this, 'render_variation_attributes'], 11);
        // Review variation attributes
        add_action('yayrev_review_card_after_rating', [$this, 'render_variation_attributes'], 20);

        // Add product media gallery (all customer photos/videos)
        add_action('yayrev_before_reviews_list', [$this, 'render_product_media'], 30);

        // Enqueue display styles
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);

        // Review anchor button
        // Add defer attribute to non-critical scripts
        add_filter('script_loader_tag', [$this, 'add_defer_to_scripts'], 10, 2);

        // Pagination: Override comments per page for product reviews
        add_filter('pre_option_comments_per_page', [$this, 'filter_comments_per_page'], 10, 3);

        // // Pagination: Enable comment pagination on product pages
        add_filter('pre_option_page_comments', [$this, 'filter_page_comments']);


    }

    /**
     * Add layout class to reviews wrapper
     */
    public function add_layout_class(string $classes): string {
        $layout = $this->display_service->get_layout();

        $classes .= ' yayrev-layout-' . $layout;
        $classes .= ' yayrev-reviews--' . str_replace('_', '-', $this->display_service->get_product_reviews_layout());

        return $classes;
    }

    /**
     * Alter product reviews template
     *
     * @param string $template The template file that was found.
     * @return string The template file that should be used.
     */
    public function custom_comments_template( $template ) {

		if ( get_post_type() !== 'product' ) {
			return $template;
		}

		$template = YAYREV_PLUGIN_DIR . 'templates/reviews-section.php';

		return $template;
	}

    public function custom_single_review_template( $template, $template_name ) {
        if ( $template_name === 'single-product/review.php' ) {
            // Use card template for grid/masonry/slider layouts
            $layout = $this->display_service->get_layout();
            if ( in_array( $layout, [ 'grid', 'masonry', 'slider' ], true ) ) {
                $template = YAYREV_PLUGIN_DIR . 'templates/single-review-card.php';
            } else {
                $template = YAYREV_PLUGIN_DIR . 'templates/single-review.php';
            }
        }
        if ( function_exists( 'brandy_get_rating_html' ) ) {
            if ( $template_name === 'single-product/review-rating.php' ) {
                $template = YAYREV_PLUGIN_DIR . 'templates/review-rating.php';
            }
        }
        return $template;
    }

    /**
     * Render purchased variation attributes under rating row
     */
    public function render_variation_attributes($comment): void {
        $comment_id = is_object($comment) ? (int) $comment->comment_ID : (int) $comment;
        if ($comment_id <= 0 || !$this->settings->get('general.show_purchased_option', true)) {
            return;
        }

        $attributes_label = get_comment_meta( $comment_id, ReviewMeta::PURCHASE_ATTRIBUTES_LABEL, true );
        if (!empty($attributes_label)) : ?>
            <div class="yayrev-review-variation-attributes">
                <?php echo esc_html($attributes_label); ?>
            </div>
        <?php endif;
    }

    /**
     * Prefetch reviewer counts for all comments before rendering (prevents N+1 queries)
     *
     * @param array $comments Array of comments
     * @param int   $post_id  Post ID
     * @return array Unmodified comments array
     */
    public function prefetch_reviewer_counts_for_comments(array $comments, int $post_id): array {
        // Only process if review count display is enabled
        if (!$this->display_service->should_show_review_count()) {
            return $comments;
        }

        // Only for product reviews
        if (get_post_type($post_id) !== 'product') {
            return $comments;
        }

        // Collect all reviewer emails
        $emails = [];
        foreach ($comments as $comment) {
            if ($comment->comment_type === 'review' && !empty($comment->comment_author_email)) {
                $emails[] = $comment->comment_author_email;
            }
        }

        // Prefetch all counts in single query
        if (!empty($emails)) {
            $this->display_service->prefetch_reviewer_counts($emails);
        }

        return $comments;
    }

    /**
     * Format comment author name based on display settings
     */
    public function format_comment_author(string $author, int $comment_id, \WP_Comment $comment): string {
        // Only apply to product reviews
        if ($comment->comment_type !== 'review') {
            return $author;
        }

        $meta = ReviewMeta::for_review($comment_id);
        $is_anonymous = $meta->is_anonymous();

        return $this->display_service->format_reviewer_name($author, $is_anonymous);
    }

    /**
     * Replace gravatar with initials circle if configured
     */
    public function maybe_replace_avatar_with_initials(string $avatar, $id_or_email, int $size, string $default, string $alt, array $args): string {

        if ( \is_admin() ) {
            return $avatar;
        }

        // Get comment from id_or_email
        $comment = null;
        if ($id_or_email instanceof \WP_Comment) {
            $comment = $id_or_email;
        } elseif (is_object($id_or_email) && isset($id_or_email->comment_ID)) {
            $comment = get_comment($id_or_email->comment_ID);
        }

        // Only apply to product reviews
        if (!$comment || $comment->comment_type !== 'review') {
            return $avatar;
        }

        $meta = ReviewMeta::for_review($comment->comment_ID);
        $is_anonymous = $meta->is_anonymous();

        // Check if avatar style is initials (single or multicolour)
        $avatar_style = $this->display_service->get_avatar_style();
        if (!AvatarService::is_initials_style($avatar_style) && !$is_anonymous) {
            return $avatar;
        }

        // Get displayed name (already formatted by format_comment_author)
        $displayed_name = apply_filters('get_comment_author', $comment->comment_author, $comment->comment_ID, $comment);

        // Remove review count suffix if present (from append_review_count)
        $displayed_name = preg_replace('/\s*\(\d+\s+reviews?\)\s*$/i', '', $displayed_name);

        if ( $is_anonymous ) {
            $initial = 'A';
        } else{
            $initial = $this->display_service->get_avatar_initial($displayed_name);
        }

        // Generate initials avatar HTML via the shared renderer. $initial is
        // already resolved above (incl. the anonymous 'A'), so pass it as the
        // name — get_avatar_initial() returns a single char unchanged. The
        // multicolour tone hashes the real author name, not that initial.
        // Anonymous reviews under the gravatar style fall back to single-colour initials.
        return yayrev_avatar_html([
            'name'      => $initial,
            'size'      => 32,
            'style'     => AvatarService::is_initials_style($avatar_style) ? $avatar_style : AvatarService::STYLE_INITIALS,
            'color_key' => (string) $comment->comment_author,
            'anonymous' => $is_anonymous,
        ]);
    }

    /**
     * Append review count after author name
     */
    public function append_review_count(string $author, int $comment_id, \WP_Comment $comment): string {
        // Only apply to product reviews
        if ($comment->comment_type !== 'review') {
            return $author;
        }

        // Check if review count should be shown
        if (!$this->display_service->should_show_review_count()) {
            return $author;
        }

        $email = $comment->comment_author_email;
        $count = $this->display_service->get_reviewer_review_count($email);

        if ($count <= 0) {
            return $author;
        }

        $count_html = $this->display_service->format_review_count($count);

        return $author . ' ' . $count_html;
    }

    /**
     * Format comment date based on display settings
     */
    public function format_comment_date(string $date, string $format, \WP_Comment $comment): string {

        if ( \is_admin() ) {
            return $date;
        }

        // Only apply to product reviews
        if ($comment->comment_type !== 'review') {
            return $date;
        }

        // Check if date should be shown
        if (!$this->settings->get('display.show_review_date', true)) {
            return '';
        }

        $date_format = $this->settings->get('display.date_format', 'relative');

        return yayrev_format_date($comment->comment_date_gmt, $date_format);
    }

    /**
     * Add CSS class to hide date if disabled
     *
     * @param array        $classes    Array of CSS classes.
     * @param string|array $class      Additional CSS class(es) - can be string or array per WP docs.
     * @param int          $comment_id Comment ID.
     * @param \WP_Comment  $comment    Comment object.
     * @param int|null     $post_id    Post ID.
     */
    public function add_date_hidden_class(array $classes, $class, int $comment_id, \WP_Comment $comment, $post_id): array {
        // Only apply to product reviews
        if ($comment->comment_type !== 'review') {
            return $classes;
        }

        if (!$this->settings->get('display.show_review_date', true)) {
            $classes[] = 'yayrev-hide-date';
        }

        return $classes;
    }

    /**
     * Save anonymous flag when review is posted
     */
    public function save_anonymous_flag(int $comment_id, $comment_approved, array $comment_data): void {
        // Only for product reviews
        $comment = get_comment($comment_id);
        if (!$comment || $comment->comment_type !== 'review') {
            return;
        }

        // Check if anonymous was selected
        $is_anonymous = isset($_POST['yayrev_anonymous']) && $_POST['yayrev_anonymous'] === '1';

        if ($is_anonymous && $this->display_service->is_anonymous_allowed()) {
            $meta = ReviewMeta::for_review($comment_id);
            $meta->set_anonymous(true);
        }
    }

    /**
     * Render review title
     */
    public function render_review_title(\WP_Comment $comment): void {
        if (!$this->settings->get('display.show_review_title', true)) {
            return;
        }

        $title = get_comment_meta($comment->comment_ID, ReviewMeta::TITLE, true);

        if (empty($title)) {
            return;
        }

        $args = [
            'title' => $title,
            'comment' => $comment,
        ];

        $args = apply_filters('yayrev_review_title_args', $args);

        yayrev_get_template('review-display/review-title.php', $args);
    }

    /**
     * Render review media
     */
    public function render_review_media(\WP_Comment $comment): void {
        if (!$this->settings->get('display.show_media_gallery', true)) {
            return;
        }

        if (!$this->media_service->is_enabled()) {
            return;
        }

        // Include review data for gallery display
        $media = $this->media_service->get_review_media($comment->comment_ID, true);

        if (empty($media)) {
            return;
        }

        $args = [
            'media' => $media,
            'comment' => $comment,
            'review_id' => $comment->comment_ID,
        ];

        $args = apply_filters('yayrev_review_media_args', $args);

        yayrev_get_template('review-display/review-media.php', $args);
    }

    /**
     * Render the review's overall rating (list layout)
     */
    public function render_overall_rating(\WP_Comment $comment): void {
        /** This filter is documented in templates/single-review-card.php */
        if (apply_filters('yayrev_show_review_overall_rating', true, $comment)) {
            woocommerce_review_display_rating();
        }
    }

    /**
     * Render verified purchase badge
     */
    public function render_verified_badge(\WP_Comment $comment): void {
        if (!$this->settings->get('display.show_verified_badge', true)) {
            return;
        }

        $is_verified = get_comment_meta($comment->comment_ID, 'verified', true);

        if (!$is_verified) {
            return;
        }

        $args = [
            'comment' => $comment,
        ];

        $args = apply_filters('yayrev_verified_badge_args', $args);

        yayrev_get_template('review-display/verified-badge.php', $args);
    }

    /**
     * Render product media gallery (all customer photos/videos)
     */
    public function render_product_media(): void {
        if (!$this->settings->get('display.show_product_media_gallery', true)) {
            return;
        }

        if (!$this->media_service->is_enabled()) {
            return;
        }

        $product = yayrev_get_current_product();

        if (!$product) {
            return;
        }

        $product_id = $product->get_id();
        $data = $this->media_service->get_aggregated_media('product', $product_id);

        if (empty($data['media'])) {
            return;
        }

        $args = [
            'media'         => $data['media'],
            'counts'        => $data['counts'],
            'context'       => 'product',
            'container_id'  => $product_id,
            'preview_count' => (int) $this->settings->get('display.product_media_preview_count', 6),
            'show_header'   => true,
            // Legacy key retained so existing yayrev_product_media_args consumers keep working.
            'product_id'    => $product_id,
        ];

        $args = apply_filters('yayrev_product_media_args', $args);

        // Routed through the template path (not yayrev_media_grid directly) so a
        // theme override of review-display/product-media.php still takes effect;
        // the default template is a shim that forwards to yayrev_media_grid().
        yayrev_get_template('review-display/product-media.php', $args);
    }

    /**
     * Enqueue display assets
     */
    public function enqueue_assets(): void {
        if (!is_product()) {
            return;
        }

        // Review display styles
        wp_enqueue_style(
            'yayrev-review-display',
            YAYREV_PLUGIN_URL . 'assets/css/frontend/review-display.css',
            [],
            YAYREV_VERSION
        );

        // Add inline CSS to hide date when disabled
        if (!$this->settings->get('display.show_review_date', true)) {
            wp_add_inline_style('yayrev-review-display', '
                .yayrev-hide-date .woocommerce-review__published-date,
                .yayrev-hide-date .comment-metadata time,
                .yayrev-hide-date time.woocommerce-review__published-date,
                .yayrev-hide-date .meta .woocommerce-review__dash{
                    display: none !important;
                }
            ');
        }

        // Layout styles (grid, masonry, slider)
        $layout = $this->display_service->get_layout();
        if ($layout !== 'list') {
            wp_enqueue_style(
                'yayrev-review-layouts',
                YAYREV_PLUGIN_URL . 'assets/css/frontend/review-layouts.css',
                ['yayrev-review-display'],
                YAYREV_VERSION
            );

            }

        // Gallery styles and scripts (if media is enabled)
        if ($this->media_service->is_enabled()) {
            wp_enqueue_style(
                'yayrev-media-gallery',
                YAYREV_PLUGIN_URL . 'assets/css/frontend/media-gallery.css',
                ['yayrev-review-display'],
                YAYREV_VERSION
            );

            wp_enqueue_script(
                'yayrev-media-gallery',
                YAYREV_PLUGIN_URL . 'assets/js/frontend/media-gallery.js',
                ['jquery', 'yayrev-rating-render', 'yayrev-avatar-render'],
                YAYREV_VERSION,
                true
            );

            // Video thumbnail extraction (browser-based)
            wp_enqueue_script(
                'yayrev-video-thumbnail',
                YAYREV_PLUGIN_URL . 'assets/js/frontend/video-thumbnail.js',
                ['jquery', 'yayrev-media-gallery'],
                YAYREV_VERSION,
                true
            );

            // Localize shared media gallery lightbox data (single source)
            yayrev_localize_gallery('yayrev-media-gallery');
        }

        }

    /**
     * Override comments per page for product reviews
     *
     * @param mixed $_ Current option value.
     * @return mixed
     */
    public function filter_comments_per_page($_) {
        $per_page = (int) $this->settings->get('general.reviews_per_page', 10);
        return $per_page > 0 ? $per_page : 10;
    }

    /**
     * Enable comment pagination on product pages
     *
     * @param mixed $value Current option value.
     * @return mixed
     */
    public function filter_page_comments($value) {
        if (yayrev_is_product_page()) {
            return '1'; // Force enable pagination
        }
        return $value;
    }

    /**
     * Add defer attribute to non-critical scripts
     *
     * @param string $tag    Script HTML tag
     * @param string $handle Script handle
     * @return string Modified tag
     */
    public function add_defer_to_scripts(string $tag, string $handle): string {
        // Only defer our non-critical scripts
        $defer_handles = [
            'yayrev-media-gallery',
            'yayrev-rating-summary',
        ];

        if (in_array($handle, $defer_handles, true)) {
            // Don't add defer if already present
            if (strpos($tag, ' defer') === false) {
                $tag = str_replace(' src', ' defer src', $tag);
            }
        }

        return $tag;
    }

    /**
     * Sort reviews by date
     *
     * @param array             $clauses Query clauses
     * @param \WP_Comment_Query $query   Comment query
     * @return array Modified clauses
     */
    public function sort_reviews(array $clauses, $query): array {
        if (!yayrev_is_product_page()) {
            return $clauses;
        }

        global $wpdb;

        // Check if comments will be reversed (newest first display)
        // WordPress reverses when comment_order is 'desc' (reverse_top_level = true)
        $clauses['orderby'] = "
            {$wpdb->comments}.comment_date_gmt ASC";

        return $clauses;
    }
}
