<?php
namespace YayRev\Services;

defined('ABSPATH') || exit;

/**
 * AvatarService - Single source of truth for reviewer-avatar rendering.
 *
 * ONE place the plugin builds avatar markup (gravatar <img> / initials <span> /
 * none) and the JS data payload. All frontend surfaces delegate here via the
 * global wrappers yayrev_avatar_html() / yayrev_avatar_data(). The JS mirror is
 * assets/js/frontend/avatar-render.js — keep the markup in sync with render_html().
 *
 * Style is caller-parameterized ('gravatar' | 'initials' | 'initials_multicolor'
 * | 'none'); this service
 * holds no settings so it can be reused by both the frontend and store surfaces
 * (which read different avatar-style settings). Size is caller-controlled and
 * applied inline — the shared CSS (.yayrev-avatar) carries no dimensions.
 *
 * @package YayReviews
 */
class AvatarService {
    /**
     * Initials circle, one background colour (avatar.css --yayrev-avatar-bg).
     */
    public const STYLE_INITIALS = 'initials';

    /**
     * Initials circle, background picked per reviewer from TONE_COUNT colours.
     */
    public const STYLE_INITIALS_MULTICOLOR = 'initials_multicolor';

    /**
     * Number of .yayrev-avatar--tone-N classes in assets/css/frontend/avatar.css.
     */
    public const TONE_COUNT = 20;

    /**
     * Tone for anonymous or nameless reviewers: one neutral colour, so a colour
     * never links an anonymous review to its author's other reviews.
     */
    public const TONE_NEUTRAL = 'neutral';

    /**
     * Whether a style renders an initials circle (single or multicolour).
     */
    public static function is_initials_style(string $style): bool {
        return $style === self::STYLE_INITIALS || $style === self::STYLE_INITIALS_MULTICOLOR;
    }

    /**
     * Normalize caller args to a predictable shape.
     *
     * 'color_key' is the stable identity the multicolour tone is hashed from:
     * the reviewer's real name, not the formatted display name (a name format
     * like masked initials would collapse many reviewers into a few colours).
     * Falls back to 'name'. 'anonymous' forces the neutral tone.
     *
     * @param array $args ['email','email_hash','name','size','style','class','color_key','anonymous']
     * @return array
     */
    private function normalize(array $args): array {
        return [
            'email'      => (string) ($args['email'] ?? ''),
            'email_hash' => (string) ($args['email_hash'] ?? ''),
            'name'       => (string) ($args['name'] ?? ''),
            'size'       => (int) ($args['size'] ?? 48),
            'style'      => (string) ($args['style'] ?? 'gravatar'),
            'class'      => (string) ($args['class'] ?? ''),
            'color_key'  => (string) ($args['color_key'] ?? ''),
            'anonymous'  => !empty($args['anonymous']),
        ];
    }

    /**
     * Multicolour tone for a reviewer: the same name always maps to the same
     * colour, on every surface and every request.
     *
     * @param array $a Normalized args.
     * @return int|string 0..TONE_COUNT-1, or TONE_NEUTRAL.
     */
    private function resolve_tone(array $a) {
        if ($a['anonymous']) {
            return self::TONE_NEUTRAL;
        }

        $key = $a['color_key'] !== '' ? $a['color_key'] : $a['name'];
        $key = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $key)));
        if ($key === '') {
            return self::TONE_NEUTRAL;
        }

        return (int) (sprintf('%u', crc32($key)) % self::TONE_COUNT);
    }

    /**
     * Render avatar HTML for server-side output.
     *
     * @param array $args See normalize().
     * @return string Avatar HTML ('' for style 'none').
     */
    public function render_html(array $args): string {
        $a    = $this->normalize($args);
        $size = $a['size'];

        if ($a['style'] === 'none') {
            return '';
        }

        if (self::is_initials_style($a['style'])) {
            $classes = 'yayrev-avatar yayrev-avatar--initials';
            if ($a['style'] === self::STYLE_INITIALS_MULTICOLOR) {
                $classes .= ' yayrev-avatar--multicolor yayrev-avatar--tone-' . $this->resolve_tone($a);
            }
            $classes = trim($classes . ' ' . $a['class']);
            // size <= 0 → no inline dimensions; the consumer's CSS controls sizing.
            $style = $size > 0
                ? sprintf(' style="width:%1$dpx;height:%1$dpx;font-size:%2$dpx;"', $size, (int) round($size * 0.4))
                : '';
            return sprintf(
                '<span class="%s"%s>%s</span>',
                esc_attr($classes),
                $style,
                esc_html($this->get_avatar_initial($a['name']))
            );
        }

        // gravatar
        $classes = trim('yayrev-avatar ' . $a['class']);

        // Inline style dimensions (in addition to width/height attrs) so theme
        // `img` rules can't override the intended size. Omitted when size <= 0,
        // letting the consumer's CSS control sizing.
        $dim_style = $size > 0 ? sprintf('width:%1$dpx;height:%1$dpx;', $size) : '';

        // Privacy path: only an md5 hash is available (never a raw email) — build
        // the <img> from the hash URL directly since get_avatar() needs an id/email.
        if ($a['email_hash'] !== '' && $a['email'] === '') {
            $dims = $size > 0 ? sprintf(' width="%1$d" height="%1$d" style="%2$s"', $size, esc_attr($dim_style)) : '';
            return sprintf(
                '<img class="%s" src="%s"%s alt="" />',
                esc_attr($classes),
                esc_url($this->resolve_gravatar_url('', $a['email_hash'], $size)),
                $dims
            );
        }

        $avatar_args = ['class' => $classes];
        if ($dim_style !== '') {
            $avatar_args['extra_attr'] = 'style="' . esc_attr($dim_style) . '"';
        }

        return get_avatar($a['email'], $size, '', '', $avatar_args);
    }

    /**
     * Build the avatar data payload for client-side JS rendering.
     *
     * @param array $args See normalize().
     * @return array ['type'=>'initials','initial'=>..,'tone'?=>..] | ['type'=>'gravatar','url'=>..] | ['type'=>'none']
     *               'tone' is present only for the multicolour style.
     */
    public function build_data(array $args): array {
        $a = $this->normalize($args);

        if ($a['style'] === 'none') {
            return ['type' => 'none'];
        }

        if (self::is_initials_style($a['style'])) {
            $data = [
                'type'    => 'initials',
                'initial' => $this->get_avatar_initial($a['name']),
            ];
            if ($a['style'] === self::STYLE_INITIALS_MULTICOLOR) {
                $data['tone'] = $this->resolve_tone($a);
            }
            return $data;
        }

        return [
            'type' => 'gravatar',
            'url'  => $this->resolve_gravatar_url($a['email'], $a['email_hash'], $a['size']),
        ];
    }

    /**
     * Single-character initial from a display name.
     *
     * @param string $name Display name.
     * @return string Uppercase initial, or '?' when empty.
     */
    public function get_avatar_initial(string $name): string {
        $name = trim($name);
        if ($name === '') {
            return '?';
        }
        return mb_strtoupper(mb_substr($name, 0, 1));
    }

    /**
     * Resolve a gravatar URL from either a precomputed md5 hash (privacy path)
     * or a raw email. Standardized on d=mm (mystery-person) & r=g.
     *
     * @param string $email      Raw email (used when hash absent).
     * @param string $email_hash Precomputed md5 of the lowercased/trimmed email.
     * @param int    $size       Pixel size.
     * @return string
     */
    private function resolve_gravatar_url(string $email, string $email_hash, int $size): string {
        if ($email_hash !== '') {
            return 'https://www.gravatar.com/avatar/' . $email_hash . '?s=' . $size . '&d=mm&r=g';
        }

        return get_avatar_url($email, ['size' => $size, 'default' => 'mm', 'rating' => 'g']);
    }
}
