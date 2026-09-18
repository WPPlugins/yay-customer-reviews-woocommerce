<?php
namespace YayRev\Import;

use YayRev\Models\ImportJob;

defined('ABSPATH') || exit;

/**
 * YotpoParser - Parse Yotpo CSV exports
 */
class YotpoParser extends AbstractReviewParser {
    /**
     * Get source identifier
     */
    public function get_source(): string {
        return ImportJob::SOURCE_YOTPO;
    }

    /**
     * Get expected headers
     */
    public function get_expected_headers(): array {
        return [
            'review_title',
            'review_body',
            'review_score',
            'display_name',
            'email',
            'product_id',
            'sku',
            'product_handle',
            'created_at',
            'verified_buyer',
            'images',
        ];
    }

    /**
     * Validate headers
     */
    public function validate_headers(array $headers): bool {
        $headers_lower = array_map('strtolower', $headers);

        // Must have a review score and a matchable product identifier.
        // product_id alone isn't enough — ImportService::find_product() only
        // matches on SKU/slug, so accepting it here would just fail every row later.
        $has_score = in_array('review_score', $headers_lower, true) || in_array('score', $headers_lower, true);
        $has_product = in_array('sku', $headers_lower, true)
            || in_array('product_handle', $headers_lower, true);

        return $has_score && $has_product;
    }

    /**
     * Parse a row
     */
    public function parse_row(array $row, array $headers): ?array {
        $data = [
            'product_id' => $this->get_value_multi($row, $headers, ['product_id', 'external_product_id']),
            'product_sku' => $this->get_value($row, $headers, 'sku'),
            'product_handle' => $this->get_value_multi($row, $headers, ['product_handle', 'handle', 'slug']),
            'author_name' => $this->get_value_multi($row, $headers, ['display_name', 'name', 'reviewer_name']),
            'author_email' => $this->get_value($row, $headers, 'email'),
            'rating' => $this->parse_rating($this->get_value_multi($row, $headers, ['review_score', 'score', 'rating'])),
            'title' => $this->get_value_multi($row, $headers, ['review_title', 'title']),
            'content' => $this->get_value_multi($row, $headers, ['review_body', 'body', 'content']),
            'date' => $this->parse_date($this->get_value_multi($row, $headers, ['created_at', 'date', 'review_date'])),
            'verified' => $this->parse_bool($this->get_value_multi($row, $headers, ['verified_buyer', 'verified', 'verified_purchase'])),
            'images' => $this->parse_images($this->get_value_multi($row, $headers, ['images', 'image_urls', 'photos'])),
            'videos' => $this->parse_images($this->get_value_multi($row, $headers, ['videos', 'video_urls'])),
            'source_id' => $this->get_value_multi($row, $headers, ['review_id', 'id']),
        ];

        if (!$this->has_required_fields($data)) {
            return null;
        }

        return $this->normalize($data);
    }

    /**
     * Get column mapping for UI
     */
    public function get_column_mapping(): array {
        return [
            'product_id' => ['product_id', 'external_product_id'],
            'product_sku' => ['sku'],
            'product_handle' => ['product_handle', 'handle', 'slug'],
            'author_name' => ['display_name', 'name', 'reviewer_name'],
            'author_email' => ['email'],
            'rating' => ['review_score', 'score', 'rating'],
            'title' => ['review_title', 'title'],
            'content' => ['review_body', 'body', 'content'],
            'date' => ['created_at', 'date', 'review_date'],
            'verified' => ['verified_buyer', 'verified', 'verified_purchase'],
            'images' => ['images', 'image_urls', 'photos'],
        ];
    }
}
