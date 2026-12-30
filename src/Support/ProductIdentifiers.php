<?php
namespace YayRev\Support;

use YayRev\Models\ReviewMeta;

defined('ABSPATH') || exit;

/**
 * ProductIdentifiers - gtin / sku / mpn / brand lookups shared by schema.org
 * output and the Google product ratings feed.
 *
 * WooCommerce stores GTIN/UPC/EAN/ISBN in one field (`global_unique_id`) and
 * has no MPN field; stores that keep one expose it through `yayrev_product_mpn`.
 */
class ProductIdentifiers {

    /**
     * Product a review's identifiers should come from: the purchased variation
     * when the review records one, otherwise the reviewed product itself.
     */
    public static function for_review(\WP_Comment $comment): ?\WC_Product {
        $variation_id = (int) ReviewMeta::for_review((int) $comment->comment_ID)->get(ReviewMeta::PURCHASE_VARIATION_ID, 0);
        $product      = $variation_id ? wc_get_product($variation_id) : null;

        return $product ?: (wc_get_product((int) $comment->comment_post_ID) ?: null);
    }

    public static function gtin(\WC_Product $product): string {
        return method_exists($product, 'get_global_unique_id') ? (string) $product->get_global_unique_id() : '';
    }

    public static function sku(\WC_Product $product): string {
        return (string) $product->get_sku();
    }

    /**
     * @param string $mpn Manufacturer part number, empty by default.
     * @param \WC_Product $product
     */
    public static function mpn(\WC_Product $product): string {
        return (string) apply_filters('yayrev_product_mpn', '', $product);
    }

    /** Brand from a `brand` attribute, else the first `pa_brand` / `product_brand` term. */
    public static function brand(\WC_Product $product): string {
        $brand = $product->get_attribute('brand');
        if (!empty($brand)) {
            return $brand;
        }

        foreach (['pa_brand', 'product_brand'] as $taxonomy) {
            $terms = get_the_terms($product->get_id(), $taxonomy);
            if ($terms && !is_wp_error($terms)) {
                return $terms[0]->name;
            }
        }

        return '';
    }

    /** True when Google can match the product: a GTIN, a SKU, or an MPN paired with a brand. */
    public static function has_any(\WC_Product $product): bool {
        return self::bucket($product) !== 'none';
    }

    /**
     * The first identifier Google can match the product by: gtin, sku, mpn_brand, or none.
     *
     * @since 1.5.0
     */
    public static function bucket(\WC_Product $product): string {
        if (self::gtin($product) !== '') {
            return 'gtin';
        }
        if (self::sku($product) !== '') {
            return 'sku';
        }
        if (self::mpn($product) !== '' && self::brand($product) !== '') {
            return 'mpn_brand';
        }
        return 'none';
    }
}
