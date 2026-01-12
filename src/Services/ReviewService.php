<?php
namespace YayRev\Services;

use YayRev\Contracts\SettingsInterface;
use YayRev\Repositories\ReviewRepository;
use YayRev\Models\ReviewMeta;
use WP_Error;

defined('ABSPATH') || exit;

/**
 * ReviewService - Business logic for reviews
 */
class ReviewService {
    private SettingsInterface $settings;
    private ReviewRepository $repository;

    public function __construct(SettingsInterface $settings, ReviewRepository $repository) {
        $this->settings = $settings;
        $this->repository = $repository;
    }

    /**
     * Validate review data before submission
     *
     * @return true|WP_Error True on valid, WP_Error on invalid
     */
    public function validate(array $data) {
        $errors = new WP_Error();

        // Validate title
        $title_error = $this->validate_title($data['title'] ?? '');
        if (is_wp_error($title_error)) {
            $errors->merge_from($title_error);
        }

        // Validate content length
        $content_error = $this->validate_content($data['content'] ?? '');
        if (is_wp_error($content_error)) {
            $errors->merge_from($content_error);
        }

        // Validate GDPR
        $gdpr_error = $this->validate_gdpr($data['gdpr_consent'] ?? false);
        if (is_wp_error($gdpr_error)) {
            $errors->merge_from($gdpr_error);
        }

        if ($errors->has_errors()) {
            return $errors;
        }

        return true;
    }

    /**
     * Validate title field
     */
    public function validate_title(string $title) {
        $mode = $this->settings->get('review_form.title_mode', 'optional');
        $max_length = (int) $this->settings->get('review_form.title_max_length', 100);

        // Required check
        if ($mode === 'required' && empty(trim($title))) {
            return new WP_Error(
                'title_required',
                __('Please enter a review title.', 'yay-customer-reviews-woocommerce')
            );
        }

        // Max length check
        if ($max_length > 0 && mb_strlen($title) > $max_length) {
            return new WP_Error(
                'title_too_long',
                sprintf(
                    __('Review title must be %d characters or less.', 'yay-customer-reviews-woocommerce'),
                    $max_length
                )
            );
        }

        return true;
    }

    /**
     * Validate content
     */
    public function validate_content(string $content) {
        $mode = $this->settings->get('review_form.content_mode', 'required');
        $min_length = (int) $this->settings->get('review_form.content_min_length', 0);
        $max_length = (int) $this->settings->get('review_form.content_max_length', 0);
        $length = mb_strlen(trim($content));

        // If disabled, skip validation
        if ($mode === 'disabled') {
            return true;
        }

        // Required check
        if ($mode === 'required' && $length === 0) {
            return new WP_Error(
                'content_required',
                __('Please write a review.', 'yay-customer-reviews-woocommerce')
            );
        }

        // For optional mode with content provided, or required mode - check lengths
        if ($length > 0) {
            // Min length check
            if ($min_length > 0 && $length < $min_length) {
                return new WP_Error(
                    'content_too_short',
                    sprintf(
                        __('Review must be at least %d characters.', 'yay-customer-reviews-woocommerce'),
                        $min_length
                    )
                );
            }

            // Max length check
            if ($max_length > 0 && $length > $max_length) {
                return new WP_Error(
                    'content_too_long',
                    sprintf(
                        __('Review must be %d characters or less.', 'yay-customer-reviews-woocommerce'),
                        $max_length
                    )
                );
            }
        }

        return true;
    }

    /**
     * Validate GDPR consent
     */
    public function validate_gdpr(bool $consent) {
        $enabled = $this->settings->get('review_form.gdpr_enabled', false);
        $required = $this->settings->get('review_form.gdpr_required', true);

        if ($enabled && $required && !$consent) {
            return new WP_Error(
                'gdpr_required',
                __('Please agree to the privacy policy before submitting.', 'yay-customer-reviews-woocommerce')
            );
        }

        return true;
    }

    /**
     * Save review meta after comment is posted
     */
    public function save_review_meta(int $comment_id, array $data): bool {
        $meta = ReviewMeta::for_review($comment_id);

        // Save title
        if (isset($data['title']) && $this->is_title_enabled()) {
            $meta->set_title($data['title']);
        }

        // Save GDPR consent
        if (isset($data['gdpr_consent']) && $this->is_gdpr_enabled()) {
            $meta->set_gdpr_consent((bool) $data['gdpr_consent']);
        }

        do_action('yayrev_after_save_review', $comment_id, $data);

        return true;
    }

    /**
     * Check if title field is enabled
     */
    public function is_title_enabled(): bool {
        return $this->settings->get('review_form.title_mode', 'optional') !== 'disabled';
    }

    /**
     * Check if title field is required
     */
    public function is_title_required(): bool {
        return $this->settings->get('review_form.title_mode', 'optional') === 'required';
    }

    /**
     * Get title max length
     */
    public function get_title_max_length(): int {
        return (int) $this->settings->get('review_form.title_max_length', 100);
    }

    /**
     * Get title placeholder
     */
    public function get_title_placeholder(): string {
        $placeholder = $this->settings->get('review_form.title_placeholder', '');
        return $placeholder ?: __('Summarize your review in a few words', 'yay-customer-reviews-woocommerce');
    }

    /**
     * Check if GDPR checkbox is enabled
     */
    public function is_gdpr_enabled(): bool {
        return (bool) $this->settings->get('review_form.gdpr_enabled', false);
    }

    /**
     * Check if GDPR is required
     */
    public function is_gdpr_required(): bool {
        return $this->is_gdpr_enabled() && $this->settings->get('review_form.gdpr_required', true);
    }

    /**
     * Get GDPR checkbox text
     */
    public function get_gdpr_text(): string {
        $text = $this->settings->get('review_form.gdpr_checkbox_text', '');
        return $text ?: __('I agree that my review and personal data will be stored and processed.', 'yay-customer-reviews-woocommerce');
    }

    /**
     * Check if content field is enabled
     */
    public function is_content_enabled(): bool {
        return $this->settings->get('review_form.content_mode', 'required') !== 'disabled';
    }

    /**
     * Check if content field is required
     */
    public function is_content_required(): bool {
        return $this->settings->get('review_form.content_mode', 'required') === 'required';
    }

    /**
     * Get content mode
     */
    public function get_content_mode(): string {
        return $this->settings->get('review_form.content_mode', 'required');
    }

    /**
     * Get content min length
     */
    public function get_content_min_length(): int {
        return (int) $this->settings->get('review_form.content_min_length', 0);
    }

    /**
     * Get content max length
     */
    public function get_content_max_length(): int {
        return (int) $this->settings->get('review_form.content_max_length', 0);
    }

    /**
     * Get validation config for JS
     */
    public function get_validation_config(): array {
        $content_min = $this->get_content_min_length();
        $content_mode = $this->get_content_mode();

        return [
            'title' => [
                'enabled' => $this->is_title_enabled(),
                'required' => $this->is_title_required(),
                'maxLength' => $this->get_title_max_length(),
            ],
            'content' => [
                'enabled' => $this->is_content_enabled(),
                'required' => $this->is_content_required(),
                'minLength' => $content_min,
                'maxLength' => $this->get_content_max_length(),
            ],
            'gdpr' => [
                'enabled' => $this->is_gdpr_enabled(),
                'required' => $this->is_gdpr_required(),
            ],
            'messages' => [
                'titleRequired' => __('Please enter a review title.', 'yay-customer-reviews-woocommerce'),
                'titleTooLong' => __('Review title is too long.', 'yay-customer-reviews-woocommerce'),
                'contentRequired' => __('Please write a review.', 'yay-customer-reviews-woocommerce'),
                'contentTooShort' => __('Review is too short.', 'yay-customer-reviews-woocommerce'),
                'contentTooLong' => __('Review is too long.', 'yay-customer-reviews-woocommerce'),
                'contentOptionalMinLength' => $content_mode === 'optional' && $content_min > 0
                    ? sprintf(
                        __('Review text is optional. If provided, it must be at least %d characters.', 'yay-customer-reviews-woocommerce'),
                        $content_min
                    )
                    : '',
                'gdprRequired' => __('Please agree to the privacy policy.', 'yay-customer-reviews-woocommerce'),
            ],
        ];
    }

    /**
     * Get repository
     */
    public function get_repository(): ReviewRepository {
        return $this->repository;
    }

    /**
     * Check if reviews require approval
     */
    public function requires_approval(): bool {
        return (bool) $this->settings->get('general.require_approval', true);
    }

    public function is_rating_required(): bool {
        return (bool) $this->settings->get('review_form.ratings_required', true);
    }
}
