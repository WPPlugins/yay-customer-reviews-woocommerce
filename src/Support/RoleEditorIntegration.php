<?php
namespace YayRev\Support;

defined('ABSPATH') || exit;

/**
 * Shows the yayrev_* capabilities as a labelled "YayReviews" group inside the
 * role editors merchants already use (Members, User Role Editor) instead of
 * raw slugs lost in the "Custom" bucket.
 *
 * register() only adds hooks; when neither plugin is active they never fire,
 * so a site without a role editor pays nothing. Labels are read lazily from
 * Capabilities::labels() inside the hooks, after text domains have loaded.
 *
 * Pro only: on Lite the caps are not editable per role (see
 * Capabilities::enforce_default_grants()), so advertising them as a labelled
 * group would invite changes that do nothing.
 */
final class RoleEditorIntegration {

    private const GROUP = 'yayrev';

    public static function register(): void {
        $lite = true;
        if ($lite) {
            return;
        }

        // Members (memberpress/members)
        add_action('members_register_cap_groups', [self::class, 'register_members_group']);
        add_action('members_register_caps', [self::class, 'register_members_caps']);

        // User Role Editor
        add_filter('ure_capabilities_groups_tree', [self::class, 'register_ure_group']);
        add_filter('ure_custom_capability_groups', [self::class, 'assign_ure_group'], 10, 2);
    }

    public static function register_members_group(): void {
        if (!function_exists('members_register_cap_group')) {
            return;
        }

        members_register_cap_group(self::GROUP, [
            'label'    => __('YayReviews', 'yay-customer-reviews-woocommerce'),
            'caps'     => Capabilities::all(),
            'icon'     => 'dashicons-star-filled',
            'priority' => 30,
        ]);
    }

    public static function register_members_caps(): void {
        if (!function_exists('members_register_cap')) {
            return;
        }

        foreach (Capabilities::labels() as $cap => $meta) {
            members_register_cap($cap, [
                'label' => $meta['label'],
                'group' => self::GROUP,
            ]);
        }
    }

    /**
     * @param array<string, array<string, mixed>> $groups
     * @return array<string, array<string, mixed>>
     */
    public static function register_ure_group(array $groups): array {
        $groups[self::GROUP] = [
            'caption' => __('YayReviews', 'yay-customer-reviews-woocommerce'),
            'parent'  => 'custom',
            'level'   => 2,
        ];

        return $groups;
    }

    /**
     * @param string[] $groups
     * @return string[]
     */
    public static function assign_ure_group(array $groups, string $cap): array {
        if (in_array($cap, Capabilities::all(), true)) {
            $groups[] = self::GROUP;
        }

        return $groups;
    }
}
