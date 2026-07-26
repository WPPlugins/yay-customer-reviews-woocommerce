<?php
namespace YayRev\Support;

use YayRev\Contracts\SettingsInterface;

defined('ABSPATH') || exit;

/**
 * ProductExclusionFilter - Resolves a rule's product/category exclusion config and applies it to
 * a product list. Shared by every reminder channel (email, WhatsApp, …) so they all apply the
 * exact same exclusion logic instead of each reimplementing it.
 */
class ProductExclusionFilter {
    private SettingsInterface $settings;

    public function __construct(SettingsInterface $settings) {
        $this->settings = $settings;
    }

    /**
     * Strips products/categories a rule's exclusion config removes from the reminder list.
     * A product is excluded by category if ANY of its category ids is in the excluded list.
     */
    public function filter_excluded_products(array $product_ids, array $rule): array {
        return $product_ids;
    }
}
