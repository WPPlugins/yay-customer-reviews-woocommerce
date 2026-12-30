<?php
namespace YayRev\Services;

use YayRev\Contracts\SettingsInterface;
use YayRev\Models\ReviewMeta;

defined('ABSPATH') || exit;

/**
 * ReviewDisplayService - Handle review display formatting
 */
class ReviewDisplayService {
    /** Values of display.product_reviews_layout; mirrored in the SPA's DisplaySettings type. */
    public const PRODUCT_REVIEWS_LAYOUTS = ['two_column', 'form_above', 'form_below'];

    private SettingsInterface $settings;

    /**
     * In-memory cache for reviewer counts (prevents N+1 queries)
     */
    private static array $reviewer_counts_cache = [];

    public function __construct(SettingsInterface $settings) {
        $this->settings = $settings;
    }

    /**
     * Format reviewer name based on settings
     */
    public function format_reviewer_name(string $name, bool $is_anonymous = false): string {
        $display_settings = $this->settings->get_group('display');

        // Anonymous override
        if ($is_anonymous) {
            return $display_settings['anonymous_display_text'] ?? 'Anonymous';
        }

        $format = $display_settings['reviewer_name_format'] ?? 'full';

        switch ($format) {
            case 'first_name':
                return $this->get_first_name($name);
            case 'first_last_initial':
                return $this->get_first_last_initial($name);
            case 'masked':
                return $this->get_masked_name($name);
            case 'masked_words':
                return self::mask_words($name);
            case 'custom':
                return $display_settings['reviewer_name_custom_text'] ?? 'Customer';
            case 'full':
            default:
                return $name;
        }
    }

    /**
     * Get first name only
     */
    private function get_first_name(string $name): string {
        $parts = explode(' ', trim($name));
        return $parts[0];
    }

    /**
     * Get first name + last initial (e.g., "John S.")
     */
    private function get_first_last_initial(string $name): string {
        $parts = explode(' ', trim($name));

        if (count($parts) === 1) {
            return $parts[0];
        }

        $first_name = $parts[0];
        $last_initial = mb_strtoupper(mb_substr(end($parts), 0, 1));

        return $first_name . ' ' . $last_initial . '.';
    }

    /**
     * Get masked name (e.g., "Jo*******")
     */
    private function get_masked_name(string $name): string {
        $first_two = mb_substr(trim($name), 0, 2);
        return $first_two . '*******';
    }

    /**
     * Keep each word's first letter and star the rest, one star per letter:
     * "John Doe Stuart" -> "J*** D** S*****". Store reviews use it too.
     */
    public static function mask_words(string $name): string {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $masked = array_map(static function (string $word): string {
            $length = mb_strlen($word);
            return mb_substr($word, 0, 1) . str_repeat('*', max(0, $length - 1));
        }, $words);

        return implode(' ', $masked);
    }

    /**
     * Check if anonymous reviews are allowed
     */
    public function is_anonymous_allowed(): bool {
        return (bool) $this->settings->get('display.allow_anonymous_reviews', true);
    }

    /**
     * Get anonymous display text
     */
    public function get_anonymous_text(): string {
        return $this->settings->get('display.anonymous_display_text', 'Anonymous');
    }

    /**
     * Check if a review is anonymous
     */
    public function is_review_anonymous(int $review_id): bool {
        return ReviewMeta::for_review($review_id)->is_anonymous();
    }

    /**
     * Set review as anonymous
     */
    public function set_review_anonymous(int $review_id, bool $is_anonymous): void {
        ReviewMeta::for_review($review_id)->set_anonymous($is_anonymous);
    }

    /**
     * Get formatted name for a review
     */
    public function get_review_display_name(int $review_id): string {
        $comment = get_comment($review_id);

        if (!$comment) {
            return '';
        }

        $is_anonymous = $this->is_review_anonymous($review_id);

        return $this->format_reviewer_name($comment->comment_author, $is_anonymous);
    }

    /**
     * Get display settings for frontend JS
     */
    public function get_display_config(): array {
        $display_settings = $this->settings->get_group('display');

        return [
            'reviewer_name_format' => $display_settings['reviewer_name_format'] ?? 'full',
            'allow_anonymous_reviews' => $display_settings['allow_anonymous_reviews'] ?? true,
            'anonymous_display_text' => $display_settings['anonymous_display_text'] ?? 'Anonymous',
            'show_review_date' => $display_settings['show_review_date'] ?? true,
            'date_format' => $display_settings['date_format'] ?? 'relative',
            'avatar_style' => $display_settings['avatar_style'] ?? 'gravatar',
            'show_review_count' => $display_settings['show_review_count'] ?? false,
        ];
    }

    /**
     * Get avatar style setting
     */
    public function get_avatar_style(): string {
        return $this->settings->get('display.avatar_style', 'gravatar');
    }

    /**
     * Check if review count should be shown
     */
    public function should_show_review_count(): bool {
        return (bool) $this->settings->get('display.show_review_count', false);
    }

    /**
     * Get avatar initial from displayed name
     */
    public function get_avatar_initial(string $displayed_name): string {
        return yayrev_container()
            ->get(AvatarService::class)
            ->get_avatar_initial($displayed_name);
    }

    /**
     * Prefetch reviewer counts for a batch of emails (prevents N+1 queries)
     *
     * Call this before displaying multiple reviews to load all counts in one query.
     *
     * @param array $emails List of reviewer emails
     */
    public function prefetch_reviewer_counts(array $emails): void {
        $emails = array_filter(array_unique($emails));
        if (empty($emails)) {
            return;
        }

        // Filter out already cached emails
        $emails_to_fetch = array_diff($emails, array_keys(self::$reviewer_counts_cache));
        if (empty($emails_to_fetch)) {
            return;
        }

        global $wpdb;

        // Build placeholders for IN clause
        $placeholders = implode(',', array_fill(0, count($emails_to_fetch), '%s'));

        // Single query to get all counts grouped by email
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT comment_author_email as email, COUNT(*) as count
             FROM {$wpdb->comments}
             WHERE comment_author_email IN ($placeholders)
             AND comment_type = 'review'
             AND comment_approved = '1'
             GROUP BY comment_author_email",
            ...$emails_to_fetch
        ), OBJECT_K);

        // Store in cache (including zeros for emails not found)
        foreach ($emails_to_fetch as $email) {
            self::$reviewer_counts_cache[$email] = isset($results[$email])
                ? (int) $results[$email]->count
                : 0;
        }
    }

    /**
     * Get reviewer's total review count by email
     */
    public function get_reviewer_review_count(string $email): int {
        if (empty($email)) {
            return 0;
        }

        // Check in-memory cache first
        if (isset(self::$reviewer_counts_cache[$email])) {
            return self::$reviewer_counts_cache[$email];
        }

        // Fallback to single query (for non-batched calls)
        global $wpdb;

        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->comments}
             WHERE comment_author_email = %s
             AND comment_type = 'review'
             AND comment_approved = '1'",
            $email
        ));

        // Cache the result
        self::$reviewer_counts_cache[$email] = (int) $count;

        return (int) $count;
    }

    /**
     * Format review count for display (e.g., "(5 reviews)")
     */
    public function format_review_count(int $count): string {
        if ($count === 0) {
            return '';
        }

        return sprintf(
            '(%s)',
            sprintf(
                _n('%d review', '%d reviews', $count, 'yay-customer-reviews-woocommerce'),
                $count
            )
        );
    }

    public function should_show_review_date(): bool {
        return (bool) $this->settings->get('display.show_review_date', true);
    }

    /**
     * Get review list layout setting
     */
    public function get_layout(): string {
        $layout_setting = $this->settings->get('display.review_list_layout', 'list');
        return in_array( $layout_setting, array( 'list', 'grid' ) ) ? $layout_setting : 'list';
    }

    /**
     * Get the product-page section layout: the form beside the reviews, or one column with
     * the form above or below them. Free always renders two columns.
     */
    public function get_product_reviews_layout(): string {
        return 'two_column';
    }

    /**
     * Get grid columns setting
     */
    public function get_grid_columns(): int {
        return (int) $this->settings->get('display.review_list_grid_columns', 2);
    }
}
