<?php
namespace YayRev\Support;

defined('ABSPATH') || exit;

/**
 * The plugin's capabilities: names, role defaults, install/migrate/uninstall,
 * the AdminShell license guard, and the bootstrap payload the admin SPA reads.
 *
 * THE ONE RULE. Capabilities are checked at the HTTP boundary only — the menu
 * page, REST permission callbacks, AJAX handlers and the storefront privilege
 * flags that decide whether to render a staff control. Domain services take
 * ids and are user-unaware: a cap check inside ReviewReplyService::create_reply()
 * would break every cron, order-hook and WP-CLI path the moment there is no
 * current user. The SPA hides and disables; it is never a gate.
 *
 * Caps live on WP_Role and nowhere else — no mirror option, no custom table.
 * No custom role is created; caps are granted to roles that already exist.
 * Primitive caps, not meta caps: there is no map_meta_cap filter.
 *
 * All ten exist in Free. Only the permission-matrix editor is Pro; retrofitting
 * real caps later would mean revisiting every route.
 */
final class Capabilities {

    public const VIEW                    = 'yayrev_view';
    public const MANAGE_REVIEWS          = 'yayrev_manage_reviews';
    public const MANAGE_QNA              = 'yayrev_manage_qna';
    public const MANAGE_STORE_REVIEWS    = 'yayrev_manage_store_reviews';
    public const MANAGE_SURVEY_RESPONSES = 'yayrev_manage_survey_responses';
    public const MANAGE_REMINDERS        = 'yayrev_manage_reminders';
    public const MANAGE_REWARDS          = 'yayrev_manage_rewards';
    public const MANAGE_SETTINGS         = 'yayrev_manage_settings';
    public const RUN_TOOLS               = 'yayrev_run_tools';
    public const EXPORT_DATA             = 'yayrev_export_data';

    /** Bump when a capability is ADDED, then teach migrate() who inherits it. */
    public const VERSION        = 1;
    public const VERSION_OPTION = 'yayrev_caps_version';

    /**
     * Role slugs that have received their defaults at least once. Lets a role
     * that did not exist at install time (shop_manager before WooCommerce was
     * ever activated) be granted later, while a role editor's removal of a
     * capability from an already-granted role is respected.
     */
    public const GRANTED_ROLES_OPTION = 'yayrev_caps_granted_roles';

    /**
     * All capabilities, in display order.
     *
     * @return string[]
     */
    public static function all(): array {
        return [
            self::VIEW,
            self::MANAGE_REVIEWS,
            self::MANAGE_QNA,
            self::MANAGE_STORE_REVIEWS,
            self::MANAGE_SURVEY_RESPONSES,
            self::MANAGE_REMINDERS,
            self::MANAGE_REWARDS,
            self::MANAGE_SETTINGS,
            self::RUN_TOOLS,
            self::EXPORT_DATA,
        ];
    }

    /**
     * Human-readable label, description and group for every capability, keyed
     * in all() order. Read by role editors (Members / User Role Editor) and the
     * Pro permission matrix. Call lazily — never at plugins_loaded time — so
     * __() runs after text domains are loaded.
     *
     * @return array<string, array{label: string, description: string, group: string}>
     */
    public static function labels(): array {
        $td = 'yay-customer-reviews-woocommerce';

        return [
            self::VIEW => [
                'label'       => __('View YayReviews', $td),
                'description' => __('Open the YayReviews page, dashboard and read settings', $td),
                'group'       => 'operations',
            ],
            self::MANAGE_REVIEWS => [
                'label'       => __('Manage reviews', $td),
                'description' => __('Moderate reviews, reply, manage media, badges and analytics', $td),
                'group'       => 'operations',
            ],
            self::MANAGE_QNA => [
                'label'       => __('Manage Q&A', $td),
                'description' => __('Answer and moderate product questions', $td),
                'group'       => 'operations',
            ],
            self::MANAGE_STORE_REVIEWS => [
                'label'       => __('Manage store reviews', $td),
                'description' => __('Moderate and reply to store reviews', $td),
                'group'       => 'operations',
            ],
            self::MANAGE_SURVEY_RESPONSES => [
                'label'       => __('Manage survey responses', $td),
                'description' => __('Read and manage post-purchase survey responses', $td),
                'group'       => 'operations',
            ],
            self::MANAGE_REMINDERS => [
                'label'       => __('Manage reminders', $td),
                'description' => __('Email and WhatsApp queues, manual sends, tracking', $td),
                'group'       => 'operations',
            ],
            self::MANAGE_REWARDS => [
                'label'       => __('Manage rewards', $td),
                'description' => __('Rewards history and claims', $td),
                'group'       => 'operations',
            ],
            self::MANAGE_SETTINGS => [
                'label'       => __('Manage settings', $td),
                'description' => __('Change configuration, templates, extensions and the licence', $td),
                'group'       => 'administration',
            ],
            self::RUN_TOOLS => [
                'label'       => __('Run tools', $td),
                'description' => __('Database repair, geolocation backfill, bulk past-customer requests', $td),
                'group'       => 'administration',
            ],
            self::EXPORT_DATA => [
                'label'       => __('Export data', $td),
                'description' => __('CSV and feed exports containing customer data', $td),
                'group'       => 'administration',
            ],
        ];
    }

    /**
     * Role slug => capabilities granted on first install.
     *
     * Every role holding manage_options gets all ten: such a role already passes
     * is_administrator() (licence, permission matrix), so its yayrev_* set is
     * locked to "everything" rather than editable. Shop manager gets the seven
     * operational caps, not settings (licence, PII, behaviour), not tools
     * (irreversible) and not export (PII). Roles absent from the site are
     * still listed (shop_manager before WooCommerce) so migrate() can grant
     * them once they appear.
     *
     * @return array<string, string[]>
     */
    public static function defaults(): array {
        $defaults = ['administrator' => self::all()];

        foreach (wp_roles()->role_objects as $slug => $role) {
            if (self::holds_manage_options($role)) {
                $defaults[$slug] = self::all();
            }
        }

        $defaults['shop_manager'] = $defaults['shop_manager'] ?? [
            self::VIEW,
            self::MANAGE_REVIEWS,
            self::MANAGE_QNA,
            self::MANAGE_STORE_REVIEWS,
            self::MANAGE_SURVEY_RESPONSES,
            self::MANAGE_REMINDERS,
            self::MANAGE_REWARDS,
        ];

        return apply_filters('yayrev_capability_defaults', $defaults);
    }

    /**
     * Whether a role holds manage_options, read from the role's own capability
     * map so an explicit false denial counts as not held.
     */
    public static function holds_manage_options(\WP_Role $role): bool {
        return !empty($role->capabilities['manage_options']);
    }

    /**
     * Grant the defaults and stamp the version. Idempotent.
     *
     * Roles that do not exist yet (shop_manager before WooCommerce has ever
     * been activated) are skipped; migrate()'s self-heal grants them later.
     * The stamp is unconditional so a missing role never causes a role write
     * on every request.
     */
    public static function install(): void {
        $granted = [];
        foreach (self::defaults() as $role_slug => $caps) {
            $role = get_role($role_slug);

            if (!$role) {
                continue;
            }

            foreach ($caps as $cap) {
                $role->add_cap($cap);
            }
            $granted[] = $role_slug;
        }

        update_option(self::VERSION_OPTION, self::VERSION);
        update_option(self::GRANTED_ROLES_OPTION, $granted);
    }

    /**
     * Bring roles up to the current capability set.
     *
     * Runs on plugins_loaded: two option reads plus an in-memory has_cap()
     * check on the common path, no role write. Three situations re-run install():
     *
     * - stored version behind VERSION (never installed, or a release added a cap);
     * - self-heal: a role reset, staging push or WooCommerce reinstall wiped
     *   the caps while the version stayed stamped, or a role gained
     *   manage_options after it was granted its defaults. Detected on
     *   manage_options roles only — they are locked to "everything" (they can
     *   never be locked out and the Pro matrix reports them as full access),
     *   while a role editor removing a capability from shop_manager must stick;
     * - a default role exists that has never been granted (activated before
     *   WooCommerce created shop_manager).
     *
     * When a release adds a capability, add an inheritance block before
     * install() so custom roles that hold the related cap receive the new one,
     * e.g. when VERSION 2 adds MANAGE_FOO:
     *
     *   if ( $stored < 2 ) {
     *       foreach ( wp_roles()->role_objects as $role ) {
     *           if ( $role->has_cap( self::MANAGE_REVIEWS ) ) {
     *               $role->add_cap( self::MANAGE_FOO );
     *           }
     *       }
     *   }
     */
    public static function migrate(): void {
        $stored = (int) get_option(self::VERSION_OPTION, 0);

        if ($stored >= self::VERSION && self::locked_roles_are_granted() && !self::has_ungranted_default_role()) {
            return;
        }

        self::install();
    }

    /**
     * Every role holding manage_options holds every capability. In-memory only.
     */
    private static function locked_roles_are_granted(): bool {
        foreach (wp_roles()->role_objects as $role) {
            if (!self::holds_manage_options($role)) {
                continue;
            }
            foreach (self::all() as $cap) {
                if (!$role->has_cap($cap)) {
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * A default role exists on the site but was absent when install() last ran.
     */
    private static function has_ungranted_default_role(): bool {
        $granted = (array) get_option(self::GRANTED_ROLES_OPTION, []);
        foreach (array_keys(self::defaults()) as $role_slug) {
            if (get_role($role_slug) && !in_array($role_slug, $granted, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Strip every yayrev_* capability from every role, then re-grant the
     * defaults. Backs "Reset to defaults" in the Pro permission matrix.
     */
    public static function reset(): void {
        self::strip_from_every_role();
        self::install();
    }

    /**
     * Remove every capability from every role and delete the version option.
     *
     * Only for uninstall. Deactivation removes nothing: a merchant deactivating
     * to debug a conflict must not come back to a locked-out shop manager.
     */
    public static function uninstall(): void {
        self::strip_from_every_role();

        delete_option(self::VERSION_OPTION);
        delete_option(self::GRANTED_ROLES_OPTION);
    }

    private static function strip_from_every_role(): void {
        foreach (wp_roles()->role_objects as $role) {
            foreach (self::all() as $cap) {
                $role->remove_cap($cap);
            }
        }
    }

    public static function can(string $cap): bool {
        return current_user_can($cap);
    }

    /**
     * Lite: yayrev_* access follows defaults() only. Roles are still granted the
     * caps (install/migrate), but a grant added through a role editor (Members,
     * User Role Editor) is inert until Pro — the permission matrix is a Pro
     * feature and must not be reachable by editing roles directly. Pro: WP_Role
     * is authoritative (Settings → Permissions writes there), so nothing is hooked.
     */
    public static function enforce_default_grants(): void {
        $lite = true;
        if (!$lite) {
            return;
        }

        add_filter('user_has_cap', [self::class, 'apply_default_grants'], 10, 4);
    }

    /**
     * user_has_cap: replace every yayrev_* entry with the defaults() grant for
     * the user's roles. Only runs when a yayrev_* cap is being checked.
     *
     * @param array<string, bool> $allcaps
     * @param string[]            $caps    Primitive caps required
     * @param array<int, mixed>   $args
     * @return array<string, bool>
     */
    public static function apply_default_grants(array $allcaps, array $caps, array $args, \WP_User $user): array {
        if (!array_intersect($caps, self::all())) {
            return $allcaps;
        }

        static $defaults = null;
        $defaults = $defaults ?? self::defaults();

        $granted = [];
        foreach ($user->roles as $role) {
            $granted = array_merge($granted, $defaults[$role] ?? []);
        }

        foreach (self::all() as $cap) {
            $allcaps[$cap] = in_array($cap, $granted, true);
        }

        return $allcaps;
    }

    /**
     * Administrators are the safety OR on bypasses that would otherwise lock
     * them out (Q&A rate-limit exemption) and the only ones who may edit the
     * permission matrix (Pro) — a shop manager must not be able to grant
     * themselves manage_settings.
     */
    public static function is_administrator(): bool {
        return current_user_can('manage_options');
    }

    /**
     * Bootstrap payload for the admin SPA, exposed as window.yayrevData.caps.
     *
     * Known at page render, so there is no /permissions endpoint: a round trip
     * to learn them is a wasted request and a flash of wrong UI.
     *
     * @return array{capabilities: string[], isAdministrator: bool}
     */
    public static function payload(): array {
        return [
            'capabilities'    => array_values(array_filter(self::all(), [self::class, 'can'])),
            'isAdministrator' => self::is_administrator(),
        ];
    }

    /**
     * A REST permission_callback for the given capability.
     */
    public static function permission_callback(string $cap): callable {
        return static function () use ($cap): bool {
            return self::can($cap);
        };
    }

    /**
     * Guard AdminShell's license REST routes with manage_options.
     *
     * AdminShell registers /license/* under our namespace with the adapter's
     * page capability (yayrev_view), which every viewer holds. Until AdminShell
     * exposes an optional get_license_capability() (follow-up requested on the
     * yaycommerce/admin-shell repo), re-guard the routes here. Priority 5 so it
     * runs before any later rest_request_before_callbacks filter.
     */
    public static function register_guards(): void {
        add_filter('rest_request_before_callbacks', [self::class, 'guard_license_routes'], 5, 3);
    }

    /**
     * @param mixed            $response
     * @param array            $handler
     * @param \WP_REST_Request $request
     * @return mixed
     */
    public static function guard_license_routes($response, $handler, $request) {
        $callback           = $handler['callback'] ?? null;
        $is_license_handler = is_array($callback)
            && ($callback[0] ?? null) instanceof \YayReviewsScoped\YayCommerce\AdminShell\License\RestAPI;

        // Handler identity, not the path: WP matches routes case-insensitively but
        // hands the raw path to filters, so a prefix check on "/yayrev/v1/license/"
        // alone is bypassable via "/License/". The regex is a belt-and-braces
        // fallback for a scoped class rename.
        if (!$is_license_handler && !preg_match('#^/' . YAYREV_API_NAMESPACE . '/license/#i', $request->get_route())) {
            return $response;
        }

        if (!self::is_administrator()) {
            return new \WP_Error(
                'rest_forbidden',
                __('Sorry, you are not allowed to manage the license.', 'yay-customer-reviews-woocommerce'),
                ['status' => 403]
            );
        }

        return $response;
    }
}
