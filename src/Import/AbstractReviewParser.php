<?php
namespace YayRev\Import;

defined('ABSPATH') || exit;

/**
 * AbstractReviewParser - Base class for review parsers
 */
abstract class AbstractReviewParser implements ReviewParserInterface {
    protected array $options = [];

    public function __construct(array $options = []) {
        $this->options = $options;
    }

    /**
     * Get value from row by column name (case-insensitive)
     */
    protected function get_value(array $row, array $headers, string $column, $default = ''): string {
        $column_lower = strtolower($column);

        foreach ($headers as $index => $header) {
            if (strtolower($header) === $column_lower) {
                return isset($row[$index]) ? trim($row[$index]) : $default;
            }
        }

        return $default;
    }

    /**
     * Get value by multiple possible column names
     */
    protected function get_value_multi(array $row, array $headers, array $columns, $default = ''): string {
        foreach ($columns as $column) {
            $value = $this->get_value($row, $headers, $column);
            if ($value !== '') {
                return $value;
            }
        }

        return $default;
    }

    /**
     * Parse rating value
     */
    protected function parse_rating($value): int {
        $rating = (int) $value;
        return max(1, min(5, $rating));
    }

    /**
     * Parse date value
     */
    protected function parse_date($value): ?string {
        if (empty($value)) {
            return null;
        }

        // Try various date formats
        $formats = [
            'Y-m-d H:i:s',
            'Y-m-d',
            'm/d/Y H:i:s',
            'm/d/Y',
            'd/m/Y H:i:s',
            'd/m/Y',
            'Y-m-d\TH:i:s',
            'Y-m-d\TH:i:sP',
            'U', // Unix timestamp
        ];

        foreach ($formats as $format) {
            $date = \DateTime::createFromFormat($format, $value);
            if ($date !== false) {
                return $date->format('Y-m-d H:i:s');
            }
        }

        // Try strtotime as fallback
        $timestamp = strtotime($value);
        if ($timestamp !== false) {
            return date('Y-m-d H:i:s', $timestamp);
        }

        return null;
    }

    /**
     * Parse boolean value
     */
    protected function parse_bool($value): bool {
        if (is_bool($value)) {
            return $value;
        }

        $value = strtolower(trim($value));

        return in_array($value, ['1', 'true', 'yes', 'y'], true);
    }

    /**
     * Parse image URLs from string
     */
    protected function parse_images($value): array {
        if (empty($value)) {
            return [];
        }

        // Could be JSON array, comma-separated, or pipe-separated
        if (strpos($value, '[') === 0) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                return array_filter($decoded);
            }
        }

        // Try comma-separated
        if (strpos($value, ',') !== false) {
            return array_filter(array_map('trim', explode(',', $value)));
        }

        // Try pipe-separated
        if (strpos($value, '|') !== false) {
            return array_filter(array_map('trim', explode('|', $value)));
        }

        // Single URL
        return [trim($value)];
    }

    /**
     * Find product by various identifiers
     */
    protected function find_product(string $product_id = '', string $sku = '', string $handle = ''): ?int {
        // Try product ID first
        if (!empty($product_id)) {
            $product = wc_get_product((int) $product_id);
            if ($product && $product->get_id()) {
                return $product->get_id();
            }
        }

        // Try SKU
        if (!empty($sku)) {
            $product_id = wc_get_product_id_by_sku($sku);
            if ($product_id) {
                return $product_id;
            }
        }

        // Try handle/slug
        if (!empty($handle)) {
            $product = get_page_by_path($handle, OBJECT, 'product');
            if ($product) {
                return $product->ID;
            }
        }

        return null;
    }

    /**
     * Normalize review data structure
     */
    protected function normalize(array $data): array {
        return [
            'product_id' => $data['product_id'] ?? null,
            'product_sku' => $data['product_sku'] ?? '',
            'product_handle' => $data['product_handle'] ?? '',
            'author_name' => $data['author_name'] ?? '',
            'author_email' => $data['author_email'] ?? '',
            'rating' => $data['rating'] ?? 5,
            'title' => $data['title'] ?? '',
            'content' => $data['content'] ?? '',
            'date' => $data['date'] ?? current_time('mysql'),
            'verified' => $data['verified'] ?? false,
            'images' => $data['images'] ?? [],
            'videos' => $data['videos'] ?? [],
            'source' => $this->get_source(),
            'source_id' => $data['source_id'] ?? '',
        ];
    }

    /**
     * Check if required fields are present
     */
    protected function has_required_fields(array $data): bool {
        // Must have either product_id, sku, or handle
        $has_product = !empty($data['product_id']) || !empty($data['product_sku']) || !empty($data['product_handle']);

        // Must have content or at least a rating
        $has_content = !empty($data['content']) || !empty($data['rating']);

        return $has_product && $has_content;
    }
}
