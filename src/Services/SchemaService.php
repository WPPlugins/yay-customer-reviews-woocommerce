<?php
namespace YayRev\Services;

use YayRev\Contracts\SettingsInterface;
use YayRev\Repositories\ReviewRepository;
use YayRev\Models\Review;
use YayRev\Support\ProductIdentifiers;

defined('ABSPATH') || exit;

/**
 * SchemaService - Build Schema.org structured data for product reviews
 *
 * Generates JSON-LD compliant arrays for Product, AggregateRating, and Review schemas.
 * Integrates with Yoast SEO and RankMath via SchemaHooks.
 *
 * @package YayRev\Services
 */
class SchemaService {
    private SettingsInterface $settings;
    private RatingSummaryService $summary_service;
    private ReviewRepository $review_repository;

    public function __construct(
        SettingsInterface $settings,
        RatingSummaryService $summary_service,
        ReviewRepository $review_repository
    ) {
        $this->settings = $settings;
        $this->summary_service = $summary_service;
        $this->review_repository = $review_repository;
    }

    /**
     * Check if rich snippets are enabled
     */
    public function is_enabled(): bool {
        return (bool) $this->settings->get('seo.rich_snippets_enabled', true);
    }

    /**
     * Check if individual reviews should be included in schema
     */
    public function should_include_reviews(): bool {
        return (bool) $this->settings->get('seo.include_individual_reviews', false);
    }

    /**
     * Get maximum number of reviews to include in schema
     */
    public function get_max_reviews(): int {
        return (int) $this->settings->get('seo.max_reviews_in_schema', 10);
    }

    /**
     * Build AggregateRating schema for a product
     *
     * @param int $product_id Product ID
     * @return array|null Schema array or null if no reviews
     */
    public function build_aggregate_rating(int $product_id): ?array {
        $summary = $this->summary_service->get_summary_data($product_id);

        if (!$summary['has_reviews'] || $summary['total_reviews'] < 1) {
            return null;
        }

        // Rating is already WC 1-5 scale (stored that way)
        $rating_value = $summary['average_rating'];

        return [
            '@type' => 'AggregateRating',
            'ratingValue' => number_format($rating_value, 1),
            'bestRating' => '5',
            'worstRating' => '1',
            'reviewCount' => (string) $summary['total_reviews'],
            'ratingCount' => (string) $summary['total_reviews'],
        ];
    }

    /**
     * Build array of Review schemas for a product
     *
     * @param int $product_id Product ID
     * @param int $limit Maximum reviews to include
     * @return array Array of Review schema objects
     */
    public function build_reviews_schema(int $product_id, int $limit = 10): array {
        $reviews = $this->review_repository->get_for_product($product_id, [
            'number' => $limit,
            'status' => 'approve',
            // Store replies are saved as comment_type 'review' under their review.
            'parent' => 0,
            // Unrated reviews would otherwise take up the limit.
            'meta_query' => [
                [
                    'key' => 'rating',
                    'value' => [1, 5],
                    'compare' => 'BETWEEN',
                    'type' => 'NUMERIC',
                ],
            ],
        ]);

        if (empty($reviews)) {
            return [];
        }

        $schema_reviews = [];
        foreach ($reviews as $review) {
            // Google rejects a ratingValue outside worstRating-bestRating.
            if ($review->get_rating() < 1 || $review->get_rating() > 5) {
                continue;
            }
            $schema_reviews[] = $this->build_single_review($review);
        }

        return $schema_reviews;
    }

    /**
     * Build single Review schema
     *
     * @param Review $review Review model
     * @return array Review schema array
     */
    private function build_single_review(Review $review): array {
        $author_name = $review->get_author();

        // Handle anonymous reviews
        if (empty($author_name)) {
            $author_name = __('Anonymous', 'yay-customer-reviews-woocommerce');
        }

        $review_data = [
            '@type' => 'Review',
            'author' => [
                '@type' => 'Person',
                'name' => $author_name,
            ],
            'datePublished' => date('Y-m-d', strtotime($review->get_date())),
            'reviewRating' => [
                '@type' => 'Rating',
                'ratingValue' => (string) $review->get_rating(),
                'bestRating' => '5',
                'worstRating' => '1',
            ],
        ];

        // Add review body if exists
        $content = trim($review->get_content());
        if (!empty($content)) {
            $review_data['reviewBody'] = wp_strip_all_tags($content);
        }

        // Add title as name if exists
        $title = $review->get_title();
        if (!empty($title)) {
            $review_data['name'] = wp_strip_all_tags($title);
        }

        return $review_data;
    }

    /**
     * Build full Product schema (for standalone mode)
     *
     * @param int $product_id Product ID
     * @return array Complete Product schema
     */
    public function build_product_schema(int $product_id): array {
        $product = wc_get_product($product_id);

        if (!$product) {
            return [];
        }

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            '@id' => get_permalink($product_id) . '#product',
            'name' => $product->get_name(),
            'url' => get_permalink($product_id),
        ];

        // Description
        $description = $product->get_short_description();
        if (empty($description)) {
            $description = $product->get_description();
        }
        if (!empty($description)) {
            $schema['description'] = wp_strip_all_tags($description);
        }

        // Image
        $image_id = $product->get_image_id();
        if ($image_id) {
            $image_url = wp_get_attachment_url($image_id);
            if ($image_url) {
                $schema['image'] = [$image_url];
            }
        }

        // SKU
        $sku = $product->get_sku();
        if (!empty($sku)) {
            $schema['sku'] = $sku;
        }

        // Brand
        $brand = $this->get_product_brand($product);
        if (!empty($brand)) {
            $schema['brand'] = [
                '@type' => 'Brand',
                'name' => $brand,
            ];
        }

        // Offers
        $schema['offers'] = $this->build_offers_schema($product);

        // AggregateRating
        $aggregate = $this->build_aggregate_rating($product_id);
        if ($aggregate) {
            $schema['aggregateRating'] = $aggregate;
        }

        // Individual reviews (if enabled)
        if ($this->should_include_reviews()) {
            $reviews = $this->build_reviews_schema($product_id, $this->get_max_reviews());
            if (!empty($reviews)) {
                $schema['review'] = $reviews;
            }
        }

        return $schema;
    }

    /**
     * Build Offers schema for product
     *
     * @param \WC_Product $product WooCommerce product
     * @return array Offers schema
     */
    private function build_offers_schema(\WC_Product $product): array {
        $offers = [
            '@type' => 'Offer',
            'url' => get_permalink($product->get_id()),
            'priceCurrency' => get_woocommerce_currency(),
            'price' => $product->get_price(),
            'availability' => $product->is_in_stock()
                ? 'https://schema.org/InStock'
                : 'https://schema.org/OutOfStock',
        ];

        // Seller
        $offers['seller'] = [
            '@type' => 'Organization',
            'name' => get_bloginfo('name'),
        ];

        return $offers;
    }

    /**
     * Get product brand from various sources
     *
     * @param \WC_Product $product WooCommerce product
     * @return string Brand name or empty string
     */
    private function get_product_brand(\WC_Product $product): string {
        return ProductIdentifiers::brand($product);
    }

    /**
     * Check if product has any approved reviews
     *
     * @param int $product_id Product ID
     * @return bool True if product has reviews
     */
    public function product_has_reviews(int $product_id): bool {
        $summary = $this->summary_service->get_summary_data($product_id);
        return $summary['has_reviews'] && $summary['total_reviews'] > 0;
    }
}
