<?php
namespace YayRev\Support;

defined('ABSPATH') || exit;

/**
 * EmailText - plain text for email subjects, From names and text/plain bodies.
 *
 * WordPress stores some values HTML-encoded (blogname holds `Daisy&#039;s Store`,
 * comment authors and kses'd content hold `&amp;`). That is right inside an HTML
 * body, but a subject or From name shows the entity literally: wp_mail() never
 * decodes, and WC_Email::send() decodes only `&amp; &lt; &gt;`. Decode where the
 * plain text is built, never at the source, since the same values feed HTML.
 */
final class EmailText {
    /**
     * HTML-ish string to plain text. Tags go first, so a decoded `&lt;` stays text.
     */
    public static function plain(string $text): string {
        return html_entity_decode(wp_strip_all_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * The site name as plain text.
     */
    public static function site_name(): string {
        return self::plain((string) get_option('blogname'));
    }
}
