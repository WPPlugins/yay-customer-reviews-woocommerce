<?php
/**
 * Shortcode Registry - Registers all plugin shortcodes
 *
 * @package YayReviews
 */

namespace YayRev\Shortcodes;

use YayRev\Shortcodes\ProductRatingShortcode;
defined('ABSPATH') || exit;

/**
 * ShortcodeRegistry class
 */
class ShortcodeRegistry {
    /**
     * Registered shortcodes
     *
     * @var array<string, string>
     */
    private array $shortcodes = [];

    /**
     * Register all shortcodes
     */
    public function register(): void {
        $this->add('yayrev_all_reviews', AllReviewsShortcode::class);
        $this->add('yayrev_product_rating', ProductRatingShortcode::class);
        foreach ($this->shortcodes as $tag => $class) {
            add_shortcode($tag, [$this->resolve($class), 'render']);
        }
    }

    /**
     * Add shortcode to registry
     *
     * @param string $tag Shortcode tag
     * @param string $class Handler class name
     */
    private function add(string $tag, string $class): void {
        $this->shortcodes[$tag] = $class;
    }

    /**
     * Resolve class from container
     *
     * @param string $class Class name
     * @return object
     */
    private function resolve(string $class): object {
        return yayrev_container()->get($class);
    }

    /**
     * Get all registered shortcodes
     *
     * @return array<string, string>
     */
    public function get_shortcodes(): array {
        return $this->shortcodes;
    }
}
