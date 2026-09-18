<?php
namespace YayRev\Import;

use YayRev\Models\ImportJob;

defined('ABSPATH') || exit;

/**
 * JudgemeParser - Parse Judge.me CSV exports
 */
class JudgemeParser extends AbstractReviewParser {
    /**
     * Get source identifier
     */
    public function get_source(): string {
        return ImportJob::SOURCE_JUDGEME;
    }

    /**
     * Get expected headers
     */
    public function get_expected_headers(): array {
        return [
            'title',
            'body',
            'rating',
            'reviewer_name',
            'reviewer_email',
            'product_handle',
            'product_title',
            'created_at',
            'verified',
            'picture_urls',
        ];
    }

    /**
     * Validate headers
     */
    public function validate_headers(array $headers): bool {
        $headers_lower = array_map('strtolower', $headers);

        // Must have a rating and a matchable product identifier.
        // product_id/product_title alone aren't enough — ImportService::find_product()
        // only matches on SKU/slug, so accepting them here would just fail every row later.
        $has_rating = in_array('rating', $headers_lower, true);
        $has_product = in_array('product_handle', $headers_lower, true)
            || in_array('sku', $headers_lower, true);

        return $has_rating && $has_product;
    }

    /**
     * Parse a row
     */
    public function parse_row(array $row, array $headers): ?array {
        $data = [
            'product_id' => $this->get_value_multi($row, $headers, ['product_id', 'external_id']),
            'product_sku' => $this->get_value($row, $headers, 'sku'),
            'product_handle' => $this->get_value($row, $headers, 'product_handle'),
            'author_name' => $this->get_value_multi($row, $headers, ['reviewer_name', 'name', 'author']),
            'author_email' => $this->get_value_multi($row, $headers, ['reviewer_email', 'email']),
            'rating' => $this->parse_rating($this->get_value($row, $headers, 'rating')),
            'title' => $this->get_value($row, $headers, 'title'),
            'content' => $this->get_value_multi($row, $headers, ['body', 'content', 'review']),
            'date' => $this->parse_date($this->get_value_multi($row, $headers, ['created_at', 'date', 'reviewed_at'])),
            'verified' => $this->parse_verified_judgeme($this->get_value($row, $headers, 'verified')),
            'images' => $this->parse_images($this->get_value_multi($row, $headers, ['picture_urls', 'images', 'photos'])),
            'videos' => [],
            'source_id' => $this->get_value_multi($row, $headers, ['id', 'review_id']),
        ];

        if (!$this->has_required_fields($data)) {
            return null;
        }

        return $this->normalize($data);
    }

    /**
     * Parse Judge.me verified field (can be "verified-buyer" string)
     */
    private function parse_verified_judgeme($value): bool {
        if (empty($value)) {
            return false;
        }

        $value = strtolower(trim($value));

        return in_array($value, ['1', 'true', 'yes', 'y', 'verified-buyer', 'verified_buyer', 'buyer'], true);
    }

    /**
     * Get column mapping for UI
     */
    public function get_column_mapping(): array {
        return [
            'product_id' => ['product_id', 'external_id'],
            'product_sku' => ['sku'],
            'product_handle' => ['product_handle'],
            'author_name' => ['reviewer_name', 'name', 'author'],
            'author_email' => ['reviewer_email', 'email'],
            'rating' => ['rating'],
            'title' => ['title'],
            'content' => ['body', 'content', 'review'],
            'date' => ['created_at', 'date', 'reviewed_at'],
            'verified' => ['verified'],
            'images' => ['picture_urls', 'images', 'photos'],
        ];
    }
}
