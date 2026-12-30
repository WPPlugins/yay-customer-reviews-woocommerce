<?php
namespace YayRev\Services;

use YayRev\Contracts\SettingsInterface;

defined('ABSPATH') || exit;

/**
 * AppearanceService - the merchant's storefront colours: a tone (Light, Dark,
 * Dim or Warm) and one optional brand colour for primary buttons and active
 * states. Every tone but Light loads dark.css; Dim and Warm swap its palette.
 */
class AppearanceService {
    public const MODES = ['light', 'dark', 'dim', 'warm'];

    /** Tones that swap the dark.css palette through body.yayrev-tone-<mode>. */
    public const PALETTE_TONES = ['dim', 'warm'];

    private SettingsInterface $settings;

    public function __construct(SettingsInterface $settings) {
        $this->settings = $settings;
    }

    /**
     * Clean the `appearance` group from a settings save: mode one of MODES,
     * brand a lowercase hex colour or ''.
     */
    public static function sanitize(array $values): array {
        $mode  = isset($values['mode']) && is_string($values['mode']) ? $values['mode'] : 'light';
        $brand = isset($values['brand']) && is_string($values['brand']) ? sanitize_hex_color(trim($values['brand'])) : '';

        return [
            'mode'  => in_array($mode, self::MODES, true) ? $mode : 'light',
            'brand' => $brand ? strtolower($brand) : '',
        ];
    }

    public function get_mode(): string {
        $mode = $this->settings->get('appearance.mode', 'light');
        return is_string($mode) && in_array($mode, self::MODES, true) ? $mode : 'light';
    }

    /** True for every tone that loads dark.css (all but Light). */
    public function is_dark(): bool {
        return $this->get_mode() !== 'light';
    }

    /** The body class that swaps the dark.css palette, or '' for Light and Dark. */
    public function tone_class(): string {
        $mode = $this->get_mode();
        return in_array($mode, self::PALETTE_TONES, true) ? 'yayrev-tone-' . $mode : '';
    }

    public function get_brand(): string {
        $brand = $this->settings->get('appearance.brand', '');
        return is_string($brand) ? (string) sanitize_hex_color($brand) : '';
    }

    /**
     * The brand colour rules from assets/css/brand.tpl.css, or '' when no
     * brand colour is set.
     */
    public function brand_css(): string {
        $brand = $this->get_brand();
        if ($brand === '') {
            return '';
        }

        $template = file_get_contents(YAYREV_PLUGIN_DIR . 'assets/css/brand.tpl.css');
        if ($template === false) {
            return '';
        }

        return strtr($template, [
            '{{brand}}'         => $brand,
            '{{brand_hover}}'   => 'color-mix(in srgb, ' . $brand . ' 88%, #000)',
            '{{brand_text}}'    => self::text_on($brand),
            '{{brand_on_dark}}' => $this->brand_on_tone($brand),
        ]);
    }

    /**
     * Brand-coloured text on the tone's cards. Dark and Dim cards: lightened
     * below 4.5:1 contrast. Warm cards are light: darkened when the brand is
     * too light to read on cream.
     */
    private function brand_on_tone(string $brand): string {
        $luminance = self::luminance($brand);
        if ($this->get_mode() === 'warm') {
            return $luminance > 0.16 ? 'color-mix(in srgb, ' . $brand . ' 45%, #000)' : $brand;
        }
        return $luminance < 0.26 ? 'color-mix(in srgb, ' . $brand . ' 55%, #fff)' : $brand;
    }

    /**
     * White or near-black text, whichever contrasts more with the colour
     * (WCAG relative luminance).
     */
    public static function text_on(string $hex): string {
        $luminance = self::luminance($hex);

        // #111111 has a luminance of about 0.0056.
        $on_white = 1.05 / ($luminance + 0.05);
        $on_dark  = ($luminance + 0.05) / 0.0556;

        return $on_white >= $on_dark ? '#ffffff' : '#111111';
    }

    /** WCAG relative luminance of a hex colour, 0 (black) to 1 (white). */
    private static function luminance(string $hex): float {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        $luminance = 0.0;
        foreach ([0.2126, 0.7152, 0.0722] as $i => $weight) {
            $channel    = hexdec(substr($hex, $i * 2, 2)) / 255;
            $channel    = $channel <= 0.03928 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
            $luminance += $weight * $channel;
        }

        return $luminance;
    }
}
