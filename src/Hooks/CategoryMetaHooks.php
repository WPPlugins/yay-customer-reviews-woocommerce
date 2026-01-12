<?php
namespace YayRev\Hooks;

use YayRev\Services\RatingTypeService;

defined('ABSPATH') || exit;

/**
 * CategoryMetaHooks - Adds rating type assignment field to WooCommerce product categories
 */
class CategoryMetaHooks {
    private RatingTypeService $rating_type_service;

    public function __construct(RatingTypeService $rating_type_service) {
        $this->rating_type_service = $rating_type_service;
    }

    /**
     * Register hooks
     */
    public function register(): void {
        // Add fields to add/edit category forms
        add_action('product_cat_add_form_fields', [$this, 'add_category_fields']);
        add_action('product_cat_edit_form_fields', [$this, 'edit_category_fields'], 10);

        // Save fields
        add_action('created_product_cat', [$this, 'save_category_fields']);
        add_action('edited_product_cat', [$this, 'save_category_fields']);

        // Invalidate cache when category meta changes
        add_action('updated_term_meta', [$this, 'maybe_invalidate_cache'], 10, 4);
        add_action('added_term_meta', [$this, 'maybe_invalidate_cache'], 10, 4);
        add_action('deleted_term_meta', [$this, 'maybe_invalidate_cache'], 10, 4);
    }

    /**
     * Add rating type field to "Add Category" form
     */
    public function add_category_fields(): void {
        $rating_types = $this->rating_type_service->get_all();
        ?>
        <div class="form-field">
            <label for="yayrev_rating_type"><?php esc_html_e('Rating Type', 'yay-customer-reviews-woocommerce'); ?></label>
            <select name="yayrev_rating_type" id="yayrev_rating_type">
                <option value=""><?php esc_html_e('Inherit from parent', 'yay-customer-reviews-woocommerce'); ?></option>
                <?php foreach ($rating_types as $type): ?>
                    <option value="<?php echo esc_attr($type['id']); ?>">
                        <?php echo esc_html(($type['icons'][5] ?? '⭐') . ' ' . $type['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <p class="description"><?php esc_html_e('Select the rating display style for products in this category.', 'yay-customer-reviews-woocommerce'); ?></p>
        </div>
        <?php
    }

    /**
     * Add rating type field to "Edit Category" form
     */
    public function edit_category_fields($term): void {
        $current_value = get_term_meta($term->term_id, '_yayrev_rating_type', true);
        $rating_types = $this->rating_type_service->get_all();
        ?>
        <tr class="form-field">
            <th scope="row">
                <label for="yayrev_rating_type"><?php esc_html_e('Rating Type', 'yay-customer-reviews-woocommerce'); ?></label>
            </th>
            <td>
                <select name="yayrev_rating_type" id="yayrev_rating_type">
                    <option value="" <?php selected($current_value, ''); ?>>
                        <?php esc_html_e('Inherit from parent', 'yay-customer-reviews-woocommerce'); ?>
                    </option>
                    <?php foreach ($rating_types as $type): ?>
                        <option value="<?php echo esc_attr($type['id']); ?>" <?php selected($current_value, $type['id']); ?>>
                            <?php echo esc_html(($type['icons'][5] ?? '⭐') . ' ' . $type['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="description"><?php esc_html_e('Select the rating display style for products in this category.', 'yay-customer-reviews-woocommerce'); ?></p>
            </td>
        </tr>
        <?php
    }

    /**
     * Save category rating type field
     */
    public function save_category_fields(int $term_id): void {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WordPress handles nonce verification for term forms
        $rating_type = isset($_POST['yayrev_rating_type'])
            ? sanitize_key($_POST['yayrev_rating_type'])
            : '';

        if ($rating_type) {
            update_term_meta($term_id, '_yayrev_rating_type', $rating_type);
        } else {
            delete_term_meta($term_id, '_yayrev_rating_type');
        }
    }

    /**
     * Invalidate all product caches when category rating type changes
     */
    public function maybe_invalidate_cache($meta_id, $term_id, $meta_key, $meta_value): void {
        if ($meta_key === '_yayrev_rating_type') {
            // Flush all product caches since multiple products may be affected
            $this->rating_type_service->flush_all_product_caches();
        }
    }
}
