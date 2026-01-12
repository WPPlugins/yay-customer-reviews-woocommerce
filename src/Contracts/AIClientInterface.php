<?php
namespace YayRev\Contracts;

defined('ABSPATH') || exit;

/**
 * Interface for AI summary clients (ProxyClient, GeminiClient)
 */
interface AIClientInterface {
    /**
     * Generate review summary
     *
     * @param string $product_name Product name
     * @param array  $reviews      Array of WP_Comment objects
     * @param string $language     Target language code
     * @return array {success: bool, data?: array, error?: string, quota?: array}
     */
    public function generate_summary(string $product_name, array $reviews, string $language = 'en'): array;

    /**
     * Test API connection
     *
     * @return array {success: bool, message?: string, error?: string}
     */
    public function test_connection(): array;
}
