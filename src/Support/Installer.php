<?php
namespace YayRev\Support;

defined('ABSPATH') || exit;

class Installer {
    private const DB_VERSION_KEY = 'yayrev_db_version';
    private const DB_VERSION = '1.0.2';

    /**
     * Run installation
     */
    public static function install(): void {
        self::create_tables();
        self::update_db_version();
    }

    /**
     * Check and run upgrades if needed
     */
    public static function maybe_upgrade(): void {
        $current_version = get_option(self::DB_VERSION_KEY, '0');

        if (version_compare($current_version, self::DB_VERSION, '<')) {
            self::create_tables();
            self::run_migrations($current_version);
            self::update_db_version();
        }
    }

    /**
     * Run version-specific migrations
     */
    private static function run_migrations(string $from_version): void {
        // Migration from legacy (pre-1.0.1) version
        if (version_compare($from_version, '1.0.1', '<') || self::has_legacy_schema()) {
            self::migrate_from_legacy();
        }

        // Migration to 1.0.2: Add custom_summary_text column
        if (version_compare($from_version, '1.0.2', '<')) {
            self::migrate_to_1_0_2();
        }
    }

    /**
     * Migration to 1.0.2: Add custom_summary_text column for admin edits
     */
    private static function migrate_to_1_0_2(): void {
        global $wpdb;

        $table = $wpdb->prefix . 'yayrev_review_summaries';

        // Check if column already exists
        $column_exists = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = %s
                 AND TABLE_NAME = %s
                 AND COLUMN_NAME = 'custom_summary_text'",
                DB_NAME,
                $table
            )
        );

        if (!$column_exists) {
            $wpdb->query("ALTER TABLE {$table} ADD COLUMN custom_summary_text TEXT NULL AFTER summary_text");
        }
    }

    /**
     * Check if legacy schema exists (email_data column in email_queue)
     */
    private static function has_legacy_schema(): bool {
        global $wpdb;

        // Check for legacy email_queue schema (has email_data column)
        $has_email_data = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = %s
                 AND TABLE_NAME = %s
                 AND COLUMN_NAME = 'email_data'",
                DB_NAME,
                $wpdb->prefix . 'yayrev_email_queue'
            )
        );

        if ($has_email_data) {
            return true;
        }

        // Check for legacy tables
        $legacy_tables = [
            $wpdb->prefix . 'yayrev_email_queue_meta',
            $wpdb->prefix . 'yayrev_reward',
        ];

        foreach ($legacy_tables as $table) {
            $exists = $wpdb->get_var(
                $wpdb->prepare("SHOW TABLES LIKE %s", $table)
            );
            if ($exists) {
                return true;
            }
        }

        return false;
    }

    /**
     * Migrate from legacy version
     */
    private static function migrate_from_legacy(): void {
        global $wpdb;

        // 1. Drop legacy tables
        $legacy_tables = [
            'yayrev_email_queue_meta',
            'yayrev_reward',
        ];

        foreach ($legacy_tables as $table) {
            $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}{$table}");
        }

        // 2. Drop email_queue if it has legacy schema (incompatible)
        $has_legacy_email_queue = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = %s
                 AND TABLE_NAME = %s
                 AND COLUMN_NAME = 'email_data'",
                DB_NAME,
                $wpdb->prefix . 'yayrev_email_queue'
            )
        );

        if ($has_legacy_email_queue) {
            $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}yayrev_email_queue");
        }

        // 3. Delete legacy options
        delete_option('yayrev_wizard_completed');
        delete_option('yayrev_settings');

        // 4. Set transient for admin notice
        set_transient('yayrev_migrated_notice', true, 60);

        // 5. Log migration
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews: Migrated from legacy version to ' . self::DB_VERSION);
        }
    }

    /**
     * Create custom tables
     */
    public static function create_tables(): void {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        // Email Queue table
        $sql_email_queue = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_email_queue (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            order_id BIGINT(20) UNSIGNED NOT NULL,
            customer_email VARCHAR(200) NOT NULL,
            customer_name VARCHAR(200) DEFAULT '',
            product_ids LONGTEXT NOT NULL,
            email_type VARCHAR(50) NOT NULL,
            rule_id VARCHAR(50) NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            scheduled_at DATETIME NOT NULL,
            sent_at DATETIME NULL,
            attempts TINYINT(3) UNSIGNED DEFAULT 0,
            last_attempt_at DATETIME NULL,
            last_error TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_order_id (order_id),
            KEY idx_status_scheduled (status, scheduled_at),
            KEY idx_customer_email (customer_email(100)),
            KEY idx_email_type (email_type),
            KEY idx_rule_id (rule_id)
        ) {$charset_collate};";

        dbDelta($sql_email_queue);

        // Email Tracking table
        $sql_email_tracking = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_email_tracking (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            queue_id BIGINT(20) UNSIGNED NOT NULL,
            event_type VARCHAR(20) NOT NULL,
            event_data LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_queue_id (queue_id),
            KEY idx_event_type (event_type),
            KEY idx_created_at (created_at)
        ) {$charset_collate};";

        dbDelta($sql_email_tracking);

        // Import Jobs table
        $sql_import_jobs = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_import_jobs (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            source VARCHAR(50) NOT NULL,
            file_path VARCHAR(500) NOT NULL,
            original_filename VARCHAR(255) DEFAULT '',
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            total_rows INT UNSIGNED DEFAULT 0,
            processed_rows INT UNSIGNED DEFAULT 0,
            imported_count INT UNSIGNED DEFAULT 0,
            skipped_count INT UNSIGNED DEFAULT 0,
            error_count INT UNSIGNED DEFAULT 0,
            errors LONGTEXT NULL,
            options LONGTEXT NULL,
            started_at DATETIME NULL,
            completed_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_status (status),
            KEY idx_source (source)
        ) {$charset_collate};";

        dbDelta($sql_import_jobs);

        // Reward Claims table
        $sql_reward_claims = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_reward_claims (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            reward_id VARCHAR(50) NOT NULL DEFAULT '',
            review_id BIGINT(20) UNSIGNED NOT NULL,
            customer_id BIGINT(20) UNSIGNED DEFAULT 0,
            customer_email VARCHAR(200) NOT NULL,
            coupon_id BIGINT(20) UNSIGNED NOT NULL,
            coupon_code VARCHAR(50) NOT NULL,
            coupon_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
            coupon_type VARCHAR(20) NOT NULL DEFAULT 'percent',
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            created_at DATETIME NOT NULL,
            sent_at DATETIME NULL,
            used_at DATETIME NULL,
            expires_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY idx_reward_id (reward_id),
            KEY idx_review_id (review_id),
            KEY idx_customer_email (customer_email(100)),
            KEY idx_coupon_code (coupon_code),
            KEY idx_status (status)
        ) {$charset_collate};";

        dbDelta($sql_reward_claims);

        // AI Review Summaries table
        $sql_summaries = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_review_summaries (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            product_id BIGINT(20) UNSIGNED NOT NULL,
            summary_text TEXT NOT NULL,
            custom_summary_text TEXT NULL,
            pros TEXT NULL,
            cons TEXT NULL,
            review_count INT UNSIGNED NOT NULL DEFAULT 0,
            avg_rating DECIMAL(3,2) NOT NULL DEFAULT 0.00,
            sentiment VARCHAR(20) DEFAULT 'mixed',
            confidence DECIMAL(3,2) DEFAULT 0.00,
            reviews_hash VARCHAR(64) NOT NULL,
            language VARCHAR(10) DEFAULT 'en',
            generated_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idx_product_id (product_id),
            KEY idx_generated_at (generated_at)
        ) {$charset_collate};";

        dbDelta($sql_summaries);
    }

    /**
     * Drop custom tables (for uninstall)
     */
    public static function drop_tables(): void {
        // global $wpdb;

        // $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}yayrev_email_queue");
        // $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}yayrev_email_tracking");
        // $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}yayrev_import_jobs");
        // $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}yayrev_rewards");
        // $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}yayrev_reward_claims");
    }

    /**
     * Update DB version
     */
    private static function update_db_version(): void {
        update_option(self::DB_VERSION_KEY, self::DB_VERSION);
    }

    /**
     * Delete DB version option
     */
    public static function delete_db_version(): void {
        delete_option(self::DB_VERSION_KEY);
    }
}
