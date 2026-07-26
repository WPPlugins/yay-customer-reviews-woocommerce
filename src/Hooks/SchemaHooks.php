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

    /** @var bool True once we've injected into WooCommerce's native Product schema */
    private bool $wc_product_schema_injected = false;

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

        // No supported SEO plugin (e.g. Slim SEO, or none): take over WooCommerce's own
        // Product schema instead of printing a second one. Emitting a separate Product node
        // alongside WooCommerce core's produces two aggregateRating blocks on the same URL,
        // which Google rejects ("Review has multiple aggregate ratings").
        add_filter('woocommerce_structured_data_product', [$this, 'inject_into_wc_product_schema'], 20, 2);

        // Fallback: if WooCommerce core did not emit Product structured data (e.g. some block
        // themes never fire woocommerce_single_product_summary), print our own in the footer
        // AFTER WC's output (priority 10) so a product page is never left without schema.
        add_action('wp_footer', [$this, 'output_standalone_schema_fallback'], 20);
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
     * Inject review data into WooCommerce's native Product structured data.
     *
     * WooCommerce core already outputs a Product JSON-LD block (with its own
     * aggregateRating from _wc_average_rating) on single product pages. We overwrite that
     * aggregateRating with our own review data so there is exactly one Product node and one
     * aggregateRating on the page.
     *
     * @param array       $markup  WooCommerce Product schema markup
     * @param \WC_Product $product Current product
     * @return array Modified markup
     */
    public function inject_into_wc_product_schema(array $markup, $product): array {
        if (!is_a($product, 'WC_Product')) {
            return $markup;
        }

        $product_id = $product->get_id();

        // Replace WC's aggregateRating with ours (single source of truth on-page)
        $aggregate = $this->schema_service->build_aggregate_rating($product_id);
        if ($aggregate) {
            $markup['aggregateRating'] = $aggregate;
        } else {
            // No reviews: drop any rating WC added so we don't advertise an empty rating
            unset($markup['aggregateRating']);
        }

        // Add individual reviews if enabled
        if ($this->schema_service->should_include_reviews()) {
            $reviews = $this->schema_service->build_reviews_schema(
                $product_id,
                $this->schema_service->get_max_reviews()
            );
            if (!empty($reviews)) {
                $markup['review'] = $reviews;
            }
        }

        // Mark handled so the footer fallback does not print a duplicate Product node
        $this->wc_product_schema_injected = true;

        return $markup;
    }

    /**
     * Footer fallback: emit standalone Product schema only when WooCommerce core did not
     * output its own Product structured data (so we injected into nothing).
     */
    public function output_standalone_schema_fallback(): void {
        if ($this->wc_product_schema_injected) {
            return;
        }

        $this->output_standalone_schema();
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
