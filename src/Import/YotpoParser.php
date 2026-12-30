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
        $headers_lower = $this->normalize_headers($headers);

        // Must have a review score and a matchable product identifier.
        // product_id alone isn't enough — ImportService::find_product() only
        // matches on SKU/slug, so accepting it here would just fail every row later.
        $has_score = in_array('review_score', $headers_lower, true) || in_array('score', $headers_lower, true);
        $has_product = in_array('sku', $headers_lower, true)
            || in_array('product_sku', $headers_lower, true)
            || in_array('product_handle', $headers_lower, true)
            || in_array('product_url', $headers_lower, true);

        return $has_score && $has_product;
    }

    /**
     * Parse a row
     */
    public function parse_row(array $row, array $headers): ?array {
        $headers = $this->normalize_headers($headers);

        $product_handle = $this->get_value_multi($row, $headers, ['product_handle', 'handle', 'slug']);
        if ($product_handle === '') {
            $product_handle = $this->handle_from_url($this->get_value($row, $headers, 'product_url'));
        }

        $data = [
            'product_id' => $this->get_value_multi($row, $headers, ['product_id', 'external_product_id']),
            'product_sku' => $this->get_value_multi($row, $headers, ['sku', 'product_sku']),
            'product_handle' => $product_handle,
            'author_name' => $this->get_value_multi($row, $headers, ['display_name', 'name', 'reviewer_name', 'reviewer_display_name']),
            'author_email' => $this->get_value_multi($row, $headers, ['email', 'reviewer_email']),
            'rating' => $this->parse_rating($this->get_value_multi($row, $headers, ['review_score', 'score', 'rating'])),
            'title' => $this->get_value_multi($row, $headers, ['review_title', 'title']),
            'content' => $this->get_value_multi($row, $headers, ['review_body', 'body', 'content', 'review_content']),
            'date' => $this->parse_date($this->get_value_multi($row, $headers, ['created_at', 'date', 'review_date', 'review_creation_date'])),
            'verified' => $this->parse_bool($this->get_value_multi($row, $headers, ['verified_buyer', 'verified', 'verified_purchase'])),
            'images' => $this->parse_images($this->get_value_multi($row, $headers, ['images', 'image_urls', 'photos', 'published_image_urls'])),
            'videos' => $this->parse_images($this->get_value_multi($row, $headers, ['videos', 'video_urls', 'published_video_urls'])),
            'source_id' => $this->get_value_multi($row, $headers, ['review_id', 'id']),
        ];

        if (!$this->has_required_fields($data)) {
            return null;
        }

        $normalized = $this->normalize($data);

        // Only reviews Yotpo published go live; rejected or pending ones wait for moderation.
        $status = strtolower($this->get_value($row, $headers, 'review_status'));
        if ($status !== '') {
            $normalized['status'] = $status === 'published' ? 'approve' : 'pending';
        }

        return $normalized;
    }

    /**
     * Get column mapping for UI
     */
    public function get_column_mapping(): array {
        return [
            'product_id' => ['product_id', 'external_product_id'],
            'product_sku' => ['sku', 'product_sku'],
            'product_handle' => ['product_handle', 'handle', 'slug'],
            'product_url' => ['product_url'],
            'author_name' => ['display_name', 'name', 'reviewer_name', 'reviewer_display_name'],
            'author_email' => ['email', 'reviewer_email'],
            'rating' => ['review_score', 'score', 'rating'],
            'title' => ['review_title', 'title'],
            'content' => ['review_body', 'body', 'content', 'review_content'],
            'date' => ['created_at', 'date', 'review_date', 'review_creation_date'],
            'verified' => ['verified_buyer', 'verified', 'verified_purchase'],
            'images' => ['images', 'image_urls', 'photos', 'published_image_urls'],
            'videos' => ['videos', 'video_urls', 'published_video_urls'],
            'status' => ['review_status'],
            'source_id' => ['review_id', 'id'],
        ];
    }

    /**
     * Normalize export headers to snake_case so old and current Yotpo exports
     * ("review_score" and "Review Score") match the same names.
     *
     * @param array $headers Raw CSV header row.
     * @return array
     * @since 1.5.0
     */
    protected function normalize_headers(array $headers): array {
        return array_map(
            static function ($header): string {
                $header = strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string) $header)));
                return (string) preg_replace('/[\s\-]+/', '_', $header);
            },
            $headers
        );
    }

    /**
     * Product slug from a product permalink, for exports without a handle column.
     *
     * @param string $url Product URL from the export.
     * @return string
     * @since 1.5.0
     */
    private function handle_from_url(string $url): string {
        if ($url === '') {
            return '';
        }

        $path = wp_parse_url($url, PHP_URL_PATH);
        $handle = is_string($path) ? wp_basename($path) : '';
        if ($handle !== '') {
            return $handle;
        }

        $query = wp_parse_url($url, PHP_URL_QUERY);
        if (!is_string($query)) {
            return '';
        }
        parse_str($query, $args);

        return isset($args['product']) && is_string($args['product']) ? $args['product'] : '';
    }
}
