<?php
namespace YayRev\Services;

use YayRev\Contracts\SettingsInterface;
use YayRev\Support\RateLimiter;

defined('ABSPATH') || exit;

class QnaSpamService {
    private SettingsInterface $settings;

    public function __construct(SettingsInterface $settings) {
        $this->settings = $settings;
    }

    /**
     * Rate limit: max 3 questions per IP per 60 minutes, via transient-backed RateLimiter.
     */
    public function is_rate_limited(string $ip): bool {
        if (!$this->settings->get('qna.spam_protection', true)) {
            return false;
        }
        return RateLimiter::check('qna_submit', $ip, 3, 3600);
    }

    /**
     * Akismet check — returns true if spam.
     * Falls back to basic content heuristics when Akismet is unavailable or the request fails.
     */
    public function check_akismet(array $comment_data): bool {
        if (!$this->settings->get('qna.spam_protection', true)) {
            return false;
        }

        if (class_exists('\Akismet') && method_exists('\Akismet', 'http_post')) {
            $api_key = get_option('wordpress_api_key');
            if (!empty($api_key)) {
                $comment  = array_merge($comment_data, [
                    'blog'         => get_option('home'),
                    'blog_lang'    => get_locale(),
                    'blog_charset' => get_option('blog_charset'),
                    'comment_type' => 'comment',
                    'user_role'    => '',
                    'is_test'      => defined('YAYREV_DEBUG') && YAYREV_DEBUG ? '1' : '0',
                ]);
                $response = \Akismet::http_post(http_build_query($comment), 'comment-check');

                // Only trust a definitive Akismet response; fall through on empty/error
                if (isset($response[1]) && in_array(trim($response[1]), ['true', 'false'], true)) {
                    return trim($response[1]) === 'true';
                }
            }
        }

        return $this->check_content_spam($comment_data);
    }

    /**
     * Basic spam check.
     */
    private function check_content_spam(array $data): bool {
        $content = $data['comment_content'] ?? '';
        $author  = $data['comment_author'] ?? '';
        $email   = $data['comment_author_email'] ?? '';

        $keywords = ['viagra', 'cialis', 'casino', 'lottery', 'bitcoin', 'crypto currency', 'free money'];
        $text     = strtolower($content . ' ' . $author);
        foreach ($keywords as $keyword) {
            if (strpos($text, $keyword) !== false) {
                return true;
            }
        }

        if (preg_match_all('/https?:\/\//', $content) > 2) {
            return true;
        }

        if (!empty($email) && preg_match('/\.(ru|cn|tk|ml|ga|cf)$/i', $email)) {
            return true;
        }

        return false;
    }
}
