<?php
namespace YayRev\Import;

use YayRev\Models\ImportJob;

defined('ABSPATH') || exit;

/**
 * GenericParser - Parse generic CSV with custom column mapping
 */
class GenericParser extends AbstractReviewParser {
    private array $mapping = [];

    public function __construct(array $options = []) {
        parent::__construct($options);

        // Column mapping from options
        $this->mapping = $options['mapping'] ?? [];
    }

    /**
     * Set column mapping
     */
    public function set_mapping(array $mapping): void {
        $this->mapping = $mapping;
    }

    /**
     * Get source identifier
     */
    public function get_source(): string {
        return ImportJob::SOURCE_GENERIC;
    }

    /**
     * Get expected headers (generic - any headers accepted)
     */
    public function get_expected_headers(): array {
        return [
            'product_id',
            'sku',
            'name',
            'email',
            'rating',
            'title',
            'content',
            'date',
            'verified',
            'images',
        ];
    }

    /**
     * Validate headers - for generic CSV, allow upload without mapping
     * Mapping validation happens before processing via validate_mapping()
     */
    public function validate_headers(array $headers): bool {
        // For generic import, allow upload without mapping
        // User will configure mapping in the next step (column mapping UI)
        if (empty($this->mapping)) {
            return true;
        }

        // If mapping is set, validate that mapped columns exist
        return $this->validate_mapping($headers) === true;
    }

    /**
     * Validate column mapping before processing
     *
     * @param array $headers CSV headers
     * @return true|string True if valid, error message string if invalid
     */
    public function validate_mapping(array $headers) {
        if (empty($this->mapping)) {
            return __('Column mapping is required for custom CSV import.', 'yay-customer-reviews-woocommerce');
        }

        $headers_lower = array_map('strtolower', $headers);

        // Check that mapped columns exist in CSV
        foreach ($this->mapping as $field => $column) {
            if (!empty($column) && !in_array(strtolower($column), $headers_lower, true)) {
                return sprintf(
                    /* translators: 1: field name, 2: column name */
                    __('Mapped column "%2$s" for field "%1$s" not found in CSV headers.', 'yay-customer-reviews-woocommerce'),
                    $field,
                    $column
                );
            }
        }

        // Must have a product identifier mapped. Product ID is deliberately
        // not accepted here — it's never used to match products (see
        // ImportService::find_product()), so mapping a column to it
        // wouldn't do anything.
        $has_product = !empty($this->mapping['product_sku'])
            || !empty($this->mapping['product_handle']);

        if (!$has_product) {
            return __('At least one product identifier (SKU or Slug) must be mapped.', 'yay-customer-reviews-woocommerce');
        }

        // Must have rating mapped
        if (empty($this->mapping['rating'])) {
            return __('Rating column must be mapped.', 'yay-customer-reviews-woocommerce');
        }

        return true;
    }

    /**
     * Parse a row using custom mapping
     */
    public function parse_row(array $row, array $headers): ?array {
        $data = [
            'product_id' => $this->get_mapped_value($row, $headers, 'product_id'),
            'product_sku' => $this->get_mapped_value($row, $headers, 'product_sku'),
            'product_handle' => $this->get_mapped_value($row, $headers, 'product_handle'),
            'author_name' => $this->get_mapped_value($row, $headers, 'author_name'),
            'author_email' => $this->get_mapped_value($row, $headers, 'author_email'),
            'rating' => $this->parse_rating($this->get_mapped_value($row, $headers, 'rating')),
            'title' => $this->get_mapped_value($row, $headers, 'title'),
            'content' => $this->get_mapped_value($row, $headers, 'content'),
            'date' => $this->parse_date($this->get_mapped_value($row, $headers, 'date')),
            'verified' => $this->parse_bool($this->get_mapped_value($row, $headers, 'verified')),
            'images' => $this->parse_images($this->get_mapped_value($row, $headers, 'images')),
            'videos' => $this->parse_images($this->get_mapped_value($row, $headers, 'videos')),
            'source_id' => $this->get_mapped_value($row, $headers, 'source_id'),
        ];

        if (!$this->has_required_fields($data)) {
            return null;
        }

        return $this->normalize($data);
    }

    /**
     * Get value using custom mapping
     */
    private function get_mapped_value(array $row, array $headers, string $field): string {
        if (empty($this->mapping[$field])) {
            return '';
        }

        return $this->get_value($row, $headers, $this->mapping[$field], '');
    }

    /**
     * Get column mapping for UI
     */
    public function get_column_mapping(): array {
        return [
            // No 'product_id' entry: it's never used to match products (see
            // ImportService::find_product()), so it isn't offered as a
            // mappable field — mapping a column to it wouldn't do anything.
            'product_sku' => [
                'label' => __('Product SKU', 'yay-customer-reviews-woocommerce'),
                'required' => false,
                'description' => __('Product SKU to match', 'yay-customer-reviews-woocommerce'),
            ],
            'product_handle' => [
                'label' => __('Product Slug', 'yay-customer-reviews-woocommerce'),
                'required' => false,
                'description' => __('Product URL slug', 'yay-customer-reviews-woocommerce'),
            ],
            'author_name' => [
                'label' => __('Reviewer Name', 'yay-customer-reviews-woocommerce'),
                'required' => false,
                'description' => __('Name of the reviewer', 'yay-customer-reviews-woocommerce'),
            ],
            'author_email' => [
                'label' => __('Reviewer Email', 'yay-customer-reviews-woocommerce'),
                'required' => false,
                'description' => __('Email of the reviewer', 'yay-customer-reviews-woocommerce'),
            ],
            'rating' => [
                'label' => __('Rating', 'yay-customer-reviews-woocommerce'),
                'required' => true,
                'description' => __('Star rating (1-5)', 'yay-customer-reviews-woocommerce'),
            ],
            'title' => [
                'label' => __('Review Title', 'yay-customer-reviews-woocommerce'),
                'required' => false,
                'description' => __('Review headline/title', 'yay-customer-reviews-woocommerce'),
            ],
            'content' => [
                'label' => __('Review Content', 'yay-customer-reviews-woocommerce'),
                'required' => false,
                'description' => __('Main review text', 'yay-customer-reviews-woocommerce'),
            ],
            'date' => [
                'label' => __('Date', 'yay-customer-reviews-woocommerce'),
                'required' => false,
                'description' => __('Review date', 'yay-customer-reviews-woocommerce'),
            ],
            'verified' => [
                'label' => __('Verified Purchase', 'yay-customer-reviews-woocommerce'),
                'required' => false,
                'description' => __('Is verified purchase (true/false)', 'yay-customer-reviews-woocommerce'),
            ],
            'images' => [
                'label' => __('Image URLs', 'yay-customer-reviews-woocommerce'),
                'required' => false,
                'description' => __('Comma-separated image URLs', 'yay-customer-reviews-woocommerce'),
            ],
        ];
    }

    /**
     * Get required fields for generic import
     */
    public static function get_required_fields(): array {
        return ['rating'];
    }

    /**
     * Get product identifier fields (at least one required)
     */
    public static function get_product_fields(): array {
        return ['product_sku', 'product_handle'];
    }
}
