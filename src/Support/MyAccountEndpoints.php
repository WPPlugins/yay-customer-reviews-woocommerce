<?php
namespace YayRev\Support;

defined('ABSPATH') || exit;

/**
 * MyAccountEndpoints - the merchant-facing names of this plugin's My Account tabs.
 *
 * Each tab has two configurable parts: its endpoint slug (the URL segment under
 * the My Account page, and the array key WooCommerce builds the tab's link from)
 * and its menu label. Both are read through here rather than hardcoded, because
 * the slug also decides the names of WooCommerce's dynamic hooks
 * (`woocommerce_account_{slug}_endpoint`, `woocommerce_endpoint_{slug}_title`),
 * the `query_vars` entry the templates and asset gates test, and every
 * `wc_get_endpoint_url()` call that links to a tab.
 *
 * Normalisation happens on read, not on save: a saved slug can still be made
 * invalid later (a WooCommerce update claiming the name, the sibling tab being
 * renamed onto it), and every caller goes through here, so one gate covers all
 * of them. An unusable slug falls back to this plugin's own default.
 */
class MyAccountEndpoints {
    /**
     * Endpoint identifiers - the setting prefix and the default slug of each tab.
     *
     * REWARDS is not behind a Pro marker even though only Pro registers the
     * tab: Pro-only callers reference the constant from code and templates that
     * the Free build keeps, and a stripped constant would fatal there.
     * endpoints() is what decides which tabs a build actually registers.
     */
    public const REVIEWS = 'reviews';
    public const REWARDS = 'rewards';

    /**
     * Slugs WooCommerce's own My Account endpoints occupy.
     *
     * WC()->query is not built yet when this plugin registers its hooks, so the
     * list is kept here rather than read from it. It mirrors
     * WC_Query::init_query_vars(); a name WooCommerce adds later and this list
     * misses would be caught by the merchant seeing the wrong tab, not silently
     * corrupt data.
     */
    private const WC_RESERVED_SLUGS = [
        'order-pay',
        'order-received',
        'orders',
        'view-order',
        'downloads',
        'edit-account',
        'edit-address',
        'payment-methods',
        'add-payment-method',
        'delete-payment-method',
        'set-default-payment-method',
        'lost-password',
        'customer-logout',
    ];

    /**
     * Every endpoint this plugin registers, in menu order.
     *
     * @return string[] Endpoint identifiers (not slugs).
     */
    public static function endpoints(): array {
        $endpoints = [self::REVIEWS];

        return $endpoints;
    }

    /**
     * The configured slug of one endpoint, falling back to its identifier.
     *
     * @param string $endpoint One of the self::endpoints() identifiers.
     */
    public static function slug(string $endpoint): string {
        $slugs = self::slugs();

        return isset($slugs[$endpoint]) ? $slugs[$endpoint] : $endpoint;
    }

    /**
     * The configured slug of every endpoint, keyed by identifier.
     *
     * Resolved as a set because each tab's fallback is its own identifier, so
     * no tab may take another tab's identifier as its slug: that would leave
     * the two sharing one rewrite rule, with the second tab unreachable.
     *
     * @return array<string, string>
     */
    public static function slugs(): array {
        $endpoints = self::endpoints();
        $resolved = [];

        foreach ($endpoints as $endpoint) {
            $slug = self::sanitize_slug(self::setting($endpoint . '_slug'));

            // Every other tab's identifier is reserved, taken or not: it is the
            // slug that tab falls back to.
            $taken = array_merge(
                self::WC_RESERVED_SLUGS,
                array_values(array_diff($endpoints, [$endpoint])),
                array_values($resolved)
            );

            if ($slug === '' || in_array($slug, $taken, true)) {
                $slug = $endpoint;
            }

            $resolved[$endpoint] = $slug;
        }

        return $resolved;
    }

    /**
     * The configured menu label of one endpoint, falling back to its default.
     *
     * @param string $endpoint One of the self::endpoints() identifiers.
     */
    public static function label(string $endpoint): string {
        $label = self::setting($endpoint . '_label');
        $label = is_string($label) ? trim(wp_strip_all_tags($label)) : '';

        return $label !== '' ? $label : self::default_label($endpoint);
    }

    /**
     * Whether one endpoint's tab is listed in the My Account menu.
     *
     * Hiding a tab removes only its menu entry. The endpoint stays registered,
     * so existing links to it (the `{my_account_reviews_url}` email
     * placeholder, the review form's edit button, the cross-tab links) keep
     * resolving.
     *
     * @param string $endpoint One of the self::endpoints() identifiers.
     */
    public static function shows_in_menu(string $endpoint): bool {
        $value = self::setting($endpoint . '_show_in_menu');

        // A missing key (no saved value, no default) means shown, as before
        // this setting existed.
        return $value === null ? true : (bool) $value;
    }

    /**
     * The storefront URL of one endpoint, optionally with a record id appended.
     *
     * @param string $endpoint One of the self::endpoints() identifiers.
     * @param string $value    Endpoint value (e.g. a review id), '' for the list view.
     */
    public static function url(string $endpoint, string $value = ''): string {
        if (!function_exists('wc_get_endpoint_url') || !function_exists('wc_get_page_permalink')) {
            return '';
        }

        return wc_get_endpoint_url(self::slug($endpoint), $value, wc_get_page_permalink('myaccount'));
    }

    /**
     * Normalise a merchant-entered slug into a usable URL segment.
     *
     * @param mixed $value Raw setting value.
     */
    private static function sanitize_slug($value): string {
        if (!is_scalar($value)) {
            return '';
        }

        // sanitize_title() lowercases, strips accents and collapses anything
        // that isn't a URL-safe character into a dash - the same treatment
        // WordPress gives a post slug, which is what a rewrite segment is.
        return sanitize_title((string) $value);
    }

    /**
     * Untranslated default label, used when the merchant left the field empty.
     *
     * @param string $endpoint One of the self::endpoints() identifiers.
     */
    private static function default_label(string $endpoint): string {
        if ($endpoint === self::REWARDS) {
            return __('My Rewards', 'yay-customer-reviews-woocommerce');
        }

        return __('My Reviews', 'yay-customer-reviews-woocommerce');
    }

    /**
     * Read one `my_account` setting without a container dependency.
     *
     * The slugs are needed from a static activation hook
     * (MyAccountHooks::flush_rewrite_rules()) and from templates, where no
     * injected SettingsInterface is in reach.
     *
     * @return mixed
     */
    private static function setting(string $key) {
        if (!function_exists('yayrev_get_setting')) {
            return null;
        }

        return yayrev_get_setting('my_account.' . $key);
    }
}
