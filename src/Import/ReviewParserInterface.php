<?php
namespace YayRev\Import;

defined('ABSPATH') || exit;

/**
 * ReviewParserInterface - Contract for review CSV parsers
 */
interface ReviewParserInterface {
    /**
     * Get the source identifier
     */
    public function get_source(): string;

    /**
     * Parse a CSV row into normalized review data
     *
     * @param array $row CSV row data
     * @param array $headers CSV headers
     * @return array|null Normalized review data or null if invalid
     */
    public function parse_row(array $row, array $headers): ?array;

    /**
     * Get expected column headers
     */
    public function get_expected_headers(): array;

    /**
     * Validate that the CSV has required columns
     */
    public function validate_headers(array $headers): bool;

    /**
     * Get column mapping for UI
     */
    public function get_column_mapping(): array;
}
