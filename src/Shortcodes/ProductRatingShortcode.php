<?php
namespace YayRev\Shortcodes;

use YayRev\Contracts\SettingsInterface;
use YayRev\Services\RatingSummaryService;
use YayRev\Services\RatingTypeService;

defined('ABSPATH') || exit;

/**
 * ProductRatingShortcode - Display a product star rating
 *
 * Usage: [yayrev_product_rating id="123"]
 *        [yayrev_product_rating id="123" show_overall="true"]  (Premium)
 */
class ProductRatingShortcode {
    private SettingsInterface $settings;
    private RatingSummaryService $rating_summary_service;
    private RatingTypeService $rating_type_service;

    private const DEFAULTS = [
        'id'           => '',
        'show_overall' => 'false',
    ];

    public function __construct(
        SettingsInterface $settings,
        RatingSummaryService $rating_summary_service,
        RatingTypeService $rating_type_service
    ) {
        $this->settings = $settings;
        $this->rating_summary_service = $rating_summary_service;
        $this->rating_type_service = $rating_type_service;
    }

    /**
     * Render the shortcode output
     */
    public function render(array $atts = []): string {
        $atts = shortcode_atts(self::DEFAULTS, $atts, 'yayrev_product_rating');

        $product_id = absint($atts['id']);
        if ($product_id <= 0) {
            $product = yayrev_get_current_product();
            $product_id = $product ? $product->get_id() : 0;
        }

        if ($product_id <= 0) {
            return '';
        }

        $summary = $this->rating_summary_service->get_summary_data($product_id);

        if (!$summary['has_reviews']) {
            return '';
        }

        $show_overall = false;
        $rating_type = $this->rating_type_service->get_for_product($product_id);
        $stars_html = $this->rating_type_service->render_rating_html(
            (float) $summary['average_rating'],
            $rating_type,
            'yayrev-average-rating'
        );

        $this->enqueue_assets();

        return yayrev_get_template_html('widgets/product-rating/rating.php', [
            'summary'      => $summary,
            'stars_html'   => $stars_html,
            'show_overall' => $show_overall,
        ]);
    }

    /**
     * Enqueue required assets
     */
    private function enqueue_assets(): void {
        do_action('yayrev_enqueue_rating_styles');

        wp_add_inline_style('woocommerce-general', '
            .yayrev-product-rating {
                display: flex;
                align-items: center;
                gap: 0.375em;
            }
            .yayrev-product-rating__overall {
                font-size: 0.875em;
            }
        ');
    }
}
