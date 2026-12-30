<?php
namespace YayRev\Support;

defined('ABSPATH') || exit;

/**
 * Country flag images bundled in assets/images/flags/.
 */
class CountryFlag {

    /**
     * Flag image markup for an ISO 3166-1 alpha-2 country code.
     *
     * @param string $code Country code.
     * @return string Image markup, or '' when there is no flag for the code.
     */
    public static function html(string $code): string {
        if (!preg_match('/^[a-z]{2}$/iD', $code)) {
            return '';
        }

        $path = 'assets/images/flags/' . strtolower($code) . '.png';

        if (!is_readable(YAYREV_PLUGIN_DIR . $path)) {
            return '';
        }

        return sprintf(
            '<img class="yayrev-flag" src="%s" width="11" height="8" alt="%s" loading="lazy" />',
            esc_url(YAYREV_PLUGIN_URL . $path),
            esc_attr(strtoupper($code))
        );
    }
}
