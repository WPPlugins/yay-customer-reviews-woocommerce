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
     * Header row in the form this parser compares column names against.
     *
     * @param array $headers Raw CSV header row.
     * @return array
     * @since 1.5.0
     */
    protected function normalize_headers(array $headers): array {
        return array_map('strtolower', $headers);
    }

    /**
     * Map each field to the CSV column this parser reads it from, for the import preview.
     *
     * @param array $headers Raw CSV header row.
     * @return array Field => CSV header.
     * @since 1.5.0
     */
    public function detect_mapping(array $headers): array {
        $keys = $this->normalize_headers($headers);
        $mapping = [];

        foreach ($this->get_column_mapping() as $field => $aliases) {
            // Product ID is never used to match products, so don't present it as mapped.
            if ($field === 'product_id') {
                continue;
            }
            foreach ($aliases as $alias) {
                $index = array_search($alias, $keys, true);
                if ($index !== false) {
                    $mapping[$field] = $headers[$index];
                    break;
                }
            }
        }

        return $mapping;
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

    // Note: no find_product() helper here — it was dead code (every parser's
    // rows flow through ImportService::find_product() instead, the one
    // method actually used on the live import path). That method matches on
    // SKU or slug/handle only; product ID is never used to match products
    // for any import source, since a numeric ID is only ever meaningful on
    // whichever site/import run it came from.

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
        // Must carry some product identifier. product_id alone can't be
        // matched (ImportService::find_product() only uses SKU/handle), but
        // it's accepted here on purpose so the row reaches import_row() and
        // gets the explicit "not matched by ID" error instead of a silent skip.
        $has_product = !empty($data['product_id']) || !empty($data['product_sku']) || !empty($data['product_handle']);

        // Must have content or at least a rating
        $has_content = !empty($data['content']) || !empty($data['rating']);

        return $has_product && $has_content;
    }
}
