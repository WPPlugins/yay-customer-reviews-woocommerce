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
 * Style is caller-parameterized ('gravatar' | 'initials' | 'none'); this service
 * holds no settings so it can be reused by both the frontend and store surfaces
 * (which read different avatar-style settings). Size is caller-controlled and
 * applied inline — the shared CSS (.yayrev-avatar) carries no dimensions.
 *
 * @package YayReviews
 */
class AvatarService {
    /**
     * Normalize caller args to a predictable shape.
     *
     * @param array $args ['email','email_hash','name','size','style','class']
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
        ];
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

        if ($a['style'] === 'initials') {
            $classes = trim('yayrev-avatar yayrev-avatar--initials ' . $a['class']);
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
     * @return array ['type'=>'initials','initial'=>..] | ['type'=>'gravatar','url'=>..] | ['type'=>'none']
     */
    public function build_data(array $args): array {
        $a = $this->normalize($args);

        if ($a['style'] === 'none') {
            return ['type' => 'none'];
        }

        if ($a['style'] === 'initials') {
            return [
                'type'    => 'initials',
                'initial' => $this->get_avatar_initial($a['name']),
            ];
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
