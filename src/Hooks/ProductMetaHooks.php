<?php
namespace YayRev\Hooks;

use YayRev\Services\RatingTypeService;

defined('ABSPATH') || exit;

/**
 * ProductMetaHooks - Adds rating type assignment field to WooCommerce products
 */
class ProductMetaHooks {
    private RatingTypeService $rating_type_service;

    public function __construct(RatingTypeService $rating_type_service) {
        $this->rating_type_service = $rating_type_service;
    }

    /**
     * Register hooks
     */
    public function register(): void {
        // Add field to product data panel (Reviews section)
        add_action('woocommerce_product_options_reviews', [$this, 'add_rating_type_field']);

        // Save the field
        add_action('woocommerce_process_product_meta', [$this, 'save_rating_type_field']);

        // Invalidate cache when product meta changes
        add_action('updated_post_meta', [$this, 'maybe_invalidate_cache'], 10, 4);
        add_action('added_post_meta', [$this, 'maybe_invalidate_cache'], 10, 4);
        add_action('deleted_post_meta', [$this, 'maybe_invalidate_cache'], 10, 4);
    }

    /**
     * Add rating type field to product edit page
     */
    public function add_rating_type_field(): void {
        global $post;

        $current_value = get_post_meta($post->ID, '_yayrev_rating_type', true);
        $rating_types = $this->rating_type_service->get_all();

        // Build options array
        $options = [
            '' => __('Inherit from category', 'yay-customer-reviews-woocommerce'),
        ];

        foreach ($rating_types as $type) {
            $icon = $type['icons'][5] ?? '⭐';
            $options[$type['id']] = sprintf('%s %s', $icon, $type['name']);
        }

        woocommerce_wp_select([
            'id' => '_yayrev_rating_type',
            'label' => __('Rating Type', 'yay-customer-reviews-woocommerce'),
            'description' => __('Select the rating display style for this product.', 'yay-customer-reviews-woocommerce'),
            'desc_tip' => true,
            'options' => $options,
            'value' => $current_value,
        ]);
    }

    /**
     * Save rating type field
     */
    public function save_rating_type_field(int $post_id): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce handles nonce verification
        $rating_type = isset($_POST['_yayrev_rating_type'])
            ? sanitize_key($_POST['_yayrev_rating_type'])
            : '';

        if ($rating_type) {
            update_post_meta($post_id, '_yayrev_rating_type', $rating_type);
        } else {
            delete_post_meta($post_id, '_yayrev_rating_type');
        }
    }

    /**
     * Invalidate cache when rating type meta changes
     */
    public function maybe_invalidate_cache($meta_id, $object_id, $meta_key, $meta_value): void {
        if ($meta_key === '_yayrev_rating_type') {
            $this->rating_type_service->flush_product_cache((int) $object_id);
        }
    }
}
