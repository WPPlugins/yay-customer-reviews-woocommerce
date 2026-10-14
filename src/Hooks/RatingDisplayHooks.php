<?php
namespace YayRev\Hooks;

use YayRev\Contracts\SettingsInterface;
use YayRev\Services\RatingTypeService;

defined('ABSPATH') || exit;

/**
 * RatingDisplayHooks - Replaces star ratings with custom rating types
 */
class RatingDisplayHooks {
    private RatingTypeService $rating_type_service;
    private SettingsInterface $settings;

    public function __construct(RatingTypeService $rating_type_service, SettingsInterface $settings) {
        $this->rating_type_service = $rating_type_service;
        $this->settings = $settings;
    }

    /**
     * Register hooks
     */
    public function register(): void {
        // Replace star rating HTML in individual reviews
        add_filter('woocommerce_product_get_rating_html', [$this, 'replace_rating_html'], 101, 2);

        // Replace average rating stars (product summary)
        add_filter('woocommerce_get_star_rating_html', [$this, 'replace_star_rating_html'], 101, 3);

        // Replace rating field in review form
        add_action('comment_form_before_fields', [$this, 'maybe_replace_rating_field'], 5);
        add_action('comment_form_logged_in_after', [$this, 'maybe_replace_rating_field'], 5);

        // Enqueue assets
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);

        // Allow widgets/shortcodes to trigger rating styles
        add_action('yayrev_enqueue_rating_styles', [$this, 'enqueue_assets']);
    }

    /**
     * Replace individual review rating HTML
     *
     * @param string $html   Rating HTML
     * @param float  $rating Rating value
     * @return string Modified HTML
     */
    public function replace_rating_html(?string $html, float $rating): string {
        $product = yayrev_get_current_product();

        if (!is_string($html)) {
            $html = '';
        }

        if (!$product) {
            return $html;
        }

        $type = $this->rating_type_service->get_for_product($product->get_id());

        return $this->rating_type_service->render_rating_html($rating, $type);
    }

    /**
     * Replace average star rating HTML
     *
     * @param string $html   Star rating HTML
     * @param float  $rating Rating value
     * @param int    $count  Review count
     * @return string Modified HTML
     */
    public function replace_star_rating_html(string $html, float $rating, int $count): string {
        $product = yayrev_get_current_product();

        if (!$product) {
            return $html;
        }

        $type = $this->rating_type_service->get_for_product($product->get_id());

        return $this->rating_type_service->render_rating_html($rating, $type, 'yayrev-average-rating');
    }

    /**
     * Maybe replace the rating field in comment form
     */
    public function maybe_replace_rating_field(): void {
        if (!yayrev_is_product_page()) {
            return;
        }

        $product = yayrev_get_current_product();
        if (!$product) {
            return;
        }

        $type = $this->rating_type_service->get_for_product($product->get_id());

        // Normally loaded via wp_footer after the rating field is rendered.
        // REST API requests don't trigger wp_footer, so load it inline instead.
        if (yayrev_is_rest_request()) {
            $this->render_rating_component($type, $product->get_id());
            return;
        }

        // Output shared rating component and init script in footer
        add_action('wp_footer', function() use ($type, $product) {
            $this->render_rating_component($type, $product->get_id());
        }, 100);
    }

    /**
     * Render rating component for WooCommerce comment form
     *
     * Uses the shared rating-input.php template and YayRevRatingSelector class.
     *
     * @param array $type       Rating type configuration
     * @param int   $product_id Product ID
     */
    private function render_rating_component(array $type, int $product_id): void {
        $levels = $this->rating_type_service->correct_levels((int) ($type['levels'] ?? 5));

        // Build level to WC rating map for syncing with WC select
        $level_to_wc_map = [];
        for ($level = 1; $level <= $levels; $level++) {
            $level_to_wc_map[$level] = $this->rating_type_service->level_to_wc_rating($level, $levels);
        }

        // Build rating type config for the shared component
        $rating_type = [
            'levels'      => $levels,
            'displayMode' => $type['display_mode'] ?? 'progressive',
            'icons'       => $this->rating_type_service->get_display_icons($type),
            'labels'      => $this->rating_type_service->get_display_labels($type),
            'showLabel'   => $type['show_label'] ?? false,
        ];

        $required = $this->settings->get('review_form.ratings_required', true);
        $instance_id = 'wc-comment-rating-' . $product_id;
        ?>
        <style>
            /* Hide WooCommerce's default rating */
            .comment-form-rating select#rating,
            .comment-form-rating p.stars {
                display: none !important;
            }
            /* Fix margin in YayRev reviews section */
            .yayrev-reviews #review_form_wrapper #commentform .yayrev-rating-input__option {
                margin-bottom: 0;
            }
        </style>
        <?php

        ?>

        <template id="yayrev-wc-rating-template-<?php echo esc_attr($product_id); ?>">
            <?php
            yayrev_get_template('components/rating-input.php', [
                'rating_type' => $rating_type,
                'name'        => 'rating',
                'required'    => $required,
                'instance_id' => $instance_id,
            ]);
            ?>
        </template>

        <script>
        (function() {
            const levelToWcMap = <?php echo wp_json_encode($level_to_wc_map); ?>;
            const templateId = 'yayrev-wc-rating-template-<?php echo esc_js($product_id); ?>';
            const instanceId = '<?php echo esc_js($instance_id); ?>';

            const ratingWrapper = document.querySelector('.comment-form-rating');
            if (!ratingWrapper) return;

            // Check if already initialized
            if (ratingWrapper.querySelector('.yayrev-rating-input')) return;

            // Get template content
            const template = document.getElementById(templateId);
            if (!template) return;

            const content = template.content.cloneNode(true);
            const container = content.querySelector('.yayrev-rating-input');
            if (!container) return;

            // Insert after the label
            const label = ratingWrapper.querySelector('label');
            if (label) {
                label.after(content);
            } else {
                ratingWrapper.prepend(content);
            }

            // Initialize shared rating selector
            if (typeof YayRevRatingSelector === 'undefined') {
                console.error('YayReviews: YayRevRatingSelector not loaded');
                return;
            }

            const actualContainer = document.getElementById(instanceId);
            if (!actualContainer) return;

            const selector = new YayRevRatingSelector(actualContainer);

            // Sync selection to WooCommerce hidden select
            selector.on('change', function(detail) {
                const wcValue = levelToWcMap[detail.value];
                const hiddenSelect = document.querySelector('select#rating');
                if (hiddenSelect && wcValue) {
                    hiddenSelect.value = wcValue;
                }
                // Also update hidden input value to WC rating
                const hiddenInput = actualContainer.querySelector('input[type="hidden"]');
                if (hiddenInput && wcValue) {
                    hiddenInput.value = wcValue;
                }
            });
        })();
        </script>
        <?php
    }

    /**
     * Enqueue rating display assets
     */
    public function enqueue_assets(): void {

        if ( ! wp_style_is('woocommerce-general', 'registered') ) {
            wp_register_style('woocommerce-general', false, [], YAYREV_VERSION);
        }
        if ( ! wp_style_is('woocommerce-general', 'enqueued') ) {
            wp_enqueue_style('woocommerce-general');
        }

        // Enqueue shared rating input component assets (for comment form).
        // yayrev_is_product_page(), matching the rest of this class - see the
        // same note in MediaUploadHooks::enqueue_assets().
        if (yayrev_is_product_page()) {
            wp_enqueue_style(
                'yayrev-rating-input',
                YAYREV_PLUGIN_URL . 'assets/css/components/rating-input.css',
                [],
                YAYREV_VERSION
            );

            wp_enqueue_script(
                'yayrev-rating-selector',
                YAYREV_PLUGIN_URL . 'assets/js/components/rating-selector.js',
                [],
                YAYREV_VERSION,
                true
            );
        }

        // Add inline styles for custom rating display
        wp_add_inline_style('woocommerce-general', '

            /* Support Storefront theme */
            .theme-storefront.single-product div.product .woocommerce-product-rating {
                margin-top: unset;
            }

            /* Custom WooCommerce rating display styles */
            .yayrev-average-rating {
                display: flex;
                align-items: center;
                justify-content: center;
                width: fit-content;
                gap: 0.125rem;
            }

            .yayrev-rating {
                display: inline-flex;
                gap: 0.125rem;
                align-items: center;
            }

            .yayrev-rating-icon {
                --yayrev-rating-icon-size: 1rem;
                display: inline-flex;
                font-size: 1rem;
                line-height: 1;
                position: relative;
                width: var(--yayrev-rating-icon-size);
                height: var(--yayrev-rating-icon-size);
                max-height: var(--yayrev-rating-icon-size);
            }

            [class*="yayrev-"] img.emoji {
                max-width: none;
            }

            .yayrev-rating-icon-image {
                width: 100%;
                height: 100%;
                object-fit: contain;
                display: block;
            }

            .yayrev-rating-icon--empty {
                opacity: 0.3;
            }

            /* Partial fill icon styles */
            .yayrev-rating-icon--partial {
                position: relative;
                display: inline-block;
            }

            .yayrev-rating-icon--partial .yayrev-icon-base {
                opacity: 0.3;
            }

            /* The fill layer stays full-size and is clipped to the fill ratio, so the
               icon inside is never squeezed by theme rules like img{max-width:100%}. */
            .yayrev-rating-icon--partial .yayrev-icon-fill {
                position: absolute;
                left: 0;
                top: 0;
                width: 100%;
                height: 100%;
                overflow: hidden;
                white-space: nowrap;
                clip-path: inset(0 calc(100% - var(--yayrev-icon-fill, 100%)) 0 0);
            }

            .yayrev-rating-icon[data-tooltip]:hover::before {
                content: attr(data-tooltip);
                position: absolute;
                bottom: calc(100% + 6px);
                left: 50%;
                transform: translateX(-50%);
                background: #1f2937;
                color: #fff;
                padding: 0.375rem 0.625rem;
                border-radius: 0.375rem;
                font-size: 0.6875rem;
                font-weight: 500;
                white-space: nowrap;
                z-index: 10;
                box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
                pointer-events: none;
            }

            .yayrev-rating-label {
                margin-left: 0.5rem;
                font-size: 0.875rem;
                color: #666;
            }
        ');
    }
}
