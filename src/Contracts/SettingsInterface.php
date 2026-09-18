<?php
namespace YayRev\Contracts;

defined('ABSPATH') || exit;

interface SettingsInterface {
    /**
     * Get setting value using dot notation
     */
    public function get(string $key, $default = null);

    /**
     * Set setting value using dot notation
     */
    public function set(string $key, $value): void;

    /**
     * Get all settings
     */
    public function get_all(): array;

    /**
     * Get settings group
     */
    public function get_group(string $group): array;

    /**
     * Update multiple settings
     */
    public function update(array $settings): void;

    /**
     * Get default settings
     */
    public function get_defaults(): array;

    /**
     * Reset to defaults
     */
    public function reset(): void;

    /**
     * Validate automation rule has required fields
     */
    public function validate_automation_rule(array $rule): bool;

    /**
     * Check if can add more rules (max 5)
     */
    public function can_add_rule(): bool;

    /**
     * Get automation rules
     */
    public function get_automation_rules(): array;

    /**
     * Get single automation rule by ID
     */
    public function get_automation_rule(string $id): ?array;

    /**
     * Get a review-request email template (email.templates[<id>]) by ID
     */
    public function get_email_template(string $id): ?array;

    /**
     * Add automation rule
     */
    public function add_automation_rule(array $rule): bool;

    /**
     * Update automation rule
     */
    public function update_automation_rule(string $id, array $data): bool;

    /**
     * Delete automation rule
     */
    public function delete_automation_rule(string $id): bool;

    /**
     * Reorder automation rules by providing an ordered list of IDs
     */
    public function reorder_automation_rules(array $ids): bool;

    /**
     * Get all reward items
     */
    public function get_reward_items(): array;
}
