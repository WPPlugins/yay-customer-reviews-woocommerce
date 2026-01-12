<?php
namespace YayRev\Hooks;

use YayRev\Services\SchemaService;

defined('ABSPATH') || exit;

/**
 * SchemaHooks - SEO plugin integration for Product review schema
 *
 * Integrates with Yoast SEO and RankMath via their filter hooks.
 * Falls back to standalone JSON-LD output when no SEO plugin is detected.
 *
 * @package YayRev\Hooks
 */
class SchemaHooks {
    private SchemaService $schema_service;

    public function __construct(SchemaService $schema_service) {
        $this->schema_service = $schema_service;
    }

    /**
     * Register hooks based on detected SEO plugin
     */
    public function register(): void {
        if (!$this->schema_service->is_enabled()) {
            return;
        }

        // Yoast SEO integration (priority 30 = late, after Yoast builds base schema)
        if ($this->has_yoast()) {
            add_filter('wpseo_schema_product', [$this, 'filter_yoast_product_schema'], 30, 1);
            return;
        }

        // RankMath integration (priority 30)
        if ($this->has_rankmath()) {
            add_filter('rank_math/snippet/rich_snippet_product_entity', [$this, 'filter_rankmath_product_schema'], 30, 2);
            return;
        }

        // Standalone fallback (only if no SEO plugin)
        add_action('wp_head', [$this, 'output_standalone_schema'], 5);
    }

    /**
     * Check if Yoast SEO is active
     */
    private function has_yoast(): bool {
        return defined('WPSEO_VERSION') || class_exists('WPSEO_Schema_IDs');
    }

    /**
     * Check if RankMath is active
     */
    private function has_rankmath(): bool {
        return defined('RANK_MATH_VERSION') || class_exists('RankMath');
    }

    /**
     * Check if we should use standalone mode
     */
    private function is_standalone_mode(): bool {
        return !$this->has_yoast() && !$this->has_rankmath();
    }

    /**
     * Filter Yoast Product schema to add review data
     *
     * @param array $schema Yoast product schema
     * @return array Modified schema
     */
    public function filter_yoast_product_schema(array $schema): array {
        // Only on product pages
        if (!is_product()) {
            return $schema;
        }

        $product = yayrev_get_current_product();

        if (!$product) {
            return $schema;
        }

        $product_id = $product->get_id();

        // Add/replace aggregateRating
        $aggregate = $this->schema_service->build_aggregate_rating($product_id);
        if ($aggregate) {
            $schema['aggregateRating'] = $aggregate;
        } else {
            // Remove any existing aggregateRating if we have no reviews
            unset($schema['aggregateRating']);
        }

        // Add individual reviews if enabled
        if ($this->schema_service->should_include_reviews()) {
            $reviews = $this->schema_service->build_reviews_schema(
                $product_id,
                $this->schema_service->get_max_reviews()
            );
            if (!empty($reviews)) {
                $schema['review'] = $reviews;
            }
        }

        return $schema;
    }

    /**
     * Filter RankMath Product schema to add review data
     *
     * @param array $entity RankMath product entity
     * @param array $context Schema context (optional)
     * @return array Modified entity
     */
    public function filter_rankmath_product_schema(array $entity, array $context = []): array {
        // Only on product pages
        if (!is_product()) {
            return $entity;
        }

        $product = yayrev_get_current_product();

        if (!$product) {
            return $entity;
        }

        $product_id = $product->get_id();

        // Add/replace aggregateRating
        $aggregate = $this->schema_service->build_aggregate_rating($product_id);
        if ($aggregate) {
            $entity['aggregateRating'] = $aggregate;
        } else {
            unset($entity['aggregateRating']);
        }

        // Add individual reviews if enabled
        if ($this->schema_service->should_include_reviews()) {
            $reviews = $this->schema_service->build_reviews_schema(
                $product_id,
                $this->schema_service->get_max_reviews()
            );
            if (!empty($reviews)) {
                $entity['review'] = $reviews;
            }
        }

        return $entity;
    }

    /**
     * Output standalone JSON-LD schema (no SEO plugin mode)
     */
    public function output_standalone_schema(): void {
        // Only on single product pages
        if (!is_product()) {
            return;
        }

        $product = yayrev_get_current_product();

        if (!$product) {
            return;
        }

        $product_id = $product->get_id();

        // Check if product has reviews (don't output empty schema)
        if (!$this->schema_service->product_has_reviews($product_id)) {
            return;
        }

        // Build full product schema
        $schema = $this->schema_service->build_product_schema($product_id);

        if (empty($schema)) {
            return;
        }

        // Output JSON-LD
        printf(
            '<script type="application/ld+json">%s</script>' . "\n",
            wp_json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * Get detected SEO plugin name (for admin display)
     *
     * @return string Plugin name or 'none'
     */
    public function get_detected_seo_plugin(): string {
        if ($this->has_yoast()) {
            return 'yoast';
        }
        if ($this->has_rankmath()) {
            return 'rankmath';
        }
        return 'none';
    }
}
