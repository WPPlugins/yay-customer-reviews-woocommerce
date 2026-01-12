<?php
namespace YayRev\Models;

defined('ABSPATH') || exit;

/**
 * ReviewMeta Model - YayRev comment meta handler
 */
class ReviewMeta {
    // Meta keys
    public const TITLE = '_yayrev_title';
    public const GDPR_CONSENT = '_yayrev_gdpr_consent';
    public const GDPR_TIMESTAMP = '_yayrev_gdpr_timestamp';
    public const MEDIA_IDS = '_yayrev_media_ids';
    public const REWARD_GIVEN = '_yayrev_reward_given';
    public const REWARD_TYPE = '_yayrev_reward_type';
    public const REWARD_VALUE = '_yayrev_reward_value';
    public const REWARD_DATE = '_yayrev_reward_date';
    public const IMPORTED = '_yayrev_imported';
    public const IMPORT_SOURCE = '_yayrev_import_source';
    public const HELPFUL_VOTES = '_yayrev_helpful_votes';
    public const COUNTRY_CODE = '_yayrev_country_code';
    public const COUNTRY_NAME = '_yayrev_country_name';
    public const REVIEWER_IP_HASH = '_yayrev_reviewer_ip_hash';
    public const IS_ANONYMOUS = '_yayrev_is_anonymous';

    private int $review_id;
    private array $meta_cache = [];

    public function __construct(int $review_id) {
        $this->review_id = $review_id;
    }

    /**
     * Factory method
     */
    public static function for_review(int $review_id): self {
        return new self($review_id);
    }

    /**
     * Get meta value
     */
    public function get(string $key, $default = null) {
        if (!isset($this->meta_cache[$key])) {
            $value = get_comment_meta($this->review_id, $key, true);
            $this->meta_cache[$key] = $value !== '' ? $value : $default;
        }
        return $this->meta_cache[$key] ?? $default;
    }

    /**
     * Set meta value
     */
    public function set(string $key, $value): bool {
        $this->meta_cache[$key] = $value;
        return (bool) update_comment_meta($this->review_id, $key, $value);
    }

    /**
     * Delete meta value
     */
    public function delete(string $key): bool {
        unset($this->meta_cache[$key]);
        return delete_comment_meta($this->review_id, $key);
    }

    // Title
    public function get_title(): string {
        return (string) $this->get(self::TITLE, '');
    }

    public function set_title(string $title): bool {
        return $this->set(self::TITLE, sanitize_text_field($title));
    }

    // GDPR
    public function has_gdpr_consent(): bool {
        return (bool) $this->get(self::GDPR_CONSENT, false);
    }

    public function set_gdpr_consent(bool $consent): bool {
        $this->set(self::GDPR_CONSENT, $consent);
        if ($consent) {
            $this->set(self::GDPR_TIMESTAMP, time());
        }
        return true;
    }

    public function get_gdpr_timestamp(): int {
        return (int) $this->get(self::GDPR_TIMESTAMP, 0);
    }

    // Media
    public function get_media_ids(): array {
        $ids = $this->get(self::MEDIA_IDS, []);
        return is_array($ids) ? array_map('intval', $ids) : [];
    }

    public function set_media_ids(array $ids): bool {
        return $this->set(self::MEDIA_IDS, array_map('intval', $ids));
    }

    public function add_media_id(int $id): bool {
        $ids = $this->get_media_ids();
        if (!in_array($id, $ids, true)) {
            $ids[] = $id;
            return $this->set_media_ids($ids);
        }
        return true;
    }

    public function remove_media_id(int $id): bool {
        $ids = $this->get_media_ids();
        $ids = array_filter($ids, fn($i) => $i !== $id);
        return $this->set_media_ids(array_values($ids));
    }

    // Rewards
    public function has_reward(): bool {
        return (bool) $this->get(self::REWARD_GIVEN, false);
    }

    public function set_reward(string $type, string $value): bool {
        $this->set(self::REWARD_GIVEN, true);
        $this->set(self::REWARD_TYPE, $type);
        $this->set(self::REWARD_VALUE, $value);
        $this->set(self::REWARD_DATE, time());
        return true;
    }

    public function get_reward_type(): string {
        return (string) $this->get(self::REWARD_TYPE, '');
    }

    public function get_reward_value(): string {
        return (string) $this->get(self::REWARD_VALUE, '');
    }

    public function get_reward_date(): int {
        return (int) $this->get(self::REWARD_DATE, 0);
    }

    // Import
    public function is_imported(): bool {
        return (bool) $this->get(self::IMPORTED, false);
    }

    public function set_imported(string $source): bool {
        $this->set(self::IMPORTED, true);
        return $this->set(self::IMPORT_SOURCE, $source);
    }

    public function get_import_source(): string {
        return (string) $this->get(self::IMPORT_SOURCE, '');
    }

    // Helpful votes
    public function get_helpful_votes(): int {
        return (int) $this->get(self::HELPFUL_VOTES, 0);
    }

    public function set_helpful_votes(int $votes): bool {
        return $this->set(self::HELPFUL_VOTES, $votes);
    }

    // Location
    public function get_country_code(): string {
        return (string) $this->get(self::COUNTRY_CODE, '');
    }

    public function set_country_code(string $code): bool {
        return $this->set(self::COUNTRY_CODE, strtoupper(sanitize_text_field($code)));
    }

    public function get_country_name(): string {
        return (string) $this->get(self::COUNTRY_NAME, '');
    }

    public function set_country_name(string $name): bool {
        return $this->set(self::COUNTRY_NAME, sanitize_text_field($name));
    }

    public function get_reviewer_ip_hash(): string {
        return (string) $this->get(self::REVIEWER_IP_HASH, '');
    }

    public function set_reviewer_ip_hash(string $ip): bool {
        $hash = wp_hash($ip . wp_salt('auth'));
        return $this->set(self::REVIEWER_IP_HASH, $hash);
    }

    public function has_location(): bool {
        return !empty($this->get_country_code());
    }

    // Anonymous
    public function is_anonymous(): bool {
        return (bool) $this->get(self::IS_ANONYMOUS, false);
    }

    public function set_anonymous(bool $is_anonymous): bool {
        if ($is_anonymous) {
            return $this->set(self::IS_ANONYMOUS, 1);
        }
        return $this->delete(self::IS_ANONYMOUS);
    }

    /**
     * Set location from country code
     */
    public function set_location(string $country_code, string $country_name): bool {
        $this->set_country_code($country_code);
        $this->set_country_name($country_name);
        return true;
    }

    /**
     * Get basic location display (flag + country)
     *
     * For formatted display with city/settings support, use
     */
    public function get_location_display(): string {
        $code = $this->get_country_code();
        $country = $this->get_country_name();

        if (empty($code)) {
            return '';
        }

        $flag = $this->country_code_to_flag($code);
        return $flag . ' ' . $country;
    }

    /**
     * Convert ISO 3166-1 alpha-2 country code to flag emoji
     */
    private function country_code_to_flag(string $code): string {
        if (strlen($code) !== 2) {
            return '';
        }

        $code = strtoupper($code);
        $flag = '';

        // Convert each letter to regional indicator symbol
        // A = 0x1F1E6, B = 0x1F1E7, etc.
        for ($i = 0; $i < 2; $i++) {
            $char = ord($code[$i]) - ord('A') + 0x1F1E6;
            $flag .= mb_chr($char, 'UTF-8');
        }

        return $flag;
    }

    /**
     * Get all meta as array
     */
    public function to_array(): array {
        return [
            'title' => $this->get_title(),
            'gdpr_consent' => $this->has_gdpr_consent(),
            'gdpr_timestamp' => $this->get_gdpr_timestamp(),
            'media_ids' => $this->get_media_ids(),
            'reward_given' => $this->has_reward(),
            'reward_type' => $this->get_reward_type(),
            'reward_value' => $this->get_reward_value(),
            'reward_date' => $this->get_reward_date(),
            'imported' => $this->is_imported(),
            'import_source' => $this->get_import_source(),
            'helpful_votes' => $this->get_helpful_votes(),
            'country_code' => $this->get_country_code(),
            'country_name' => $this->get_country_name(),
            'location_display' => $this->get_location_display(),
            'is_anonymous' => $this->is_anonymous(),
        ];
    }
}
