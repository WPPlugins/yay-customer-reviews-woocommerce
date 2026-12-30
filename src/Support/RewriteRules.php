<?php
namespace YayRev\Support;

defined('ABSPATH') || exit;

/**
 * Flushes rewrite rules once per plugin version, after every route class has
 * registered its rules on init (priority 10). One shared option replaces the
 * per-route copies that each flushed independently after an upgrade.
 */
class RewriteRules {
    private const FLUSHED_OPTION = 'yayrev_rewrite_flushed';

    public static function maybe_flush(): void {
        $key = YAYREV_VERSION;

        // The My Account endpoints are registered under merchant-configurable
        // slugs, so renaming a tab changes the rules it emits and has to
        // re-flush just like a plugin upgrade does.
        $key .= '|my-account:' . implode(',', MyAccountEndpoints::slugs());

        if (get_option(self::FLUSHED_OPTION) !== $key) {
            flush_rewrite_rules();
            update_option(self::FLUSHED_OPTION, $key);
        }
    }
}
