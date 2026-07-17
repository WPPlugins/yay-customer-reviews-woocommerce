<?php
namespace YayRev\Support;

defined('ABSPATH') || exit;

class Installer {
    private const DB_VERSION_KEY = 'yayrev_db_version';
    private const DB_VERSION = '1.2.2';

    /**
     * Run installation (also handles upgrades on reactivation)
     */
    public static function install(): void {
        $current_version = get_option(self::DB_VERSION_KEY, '0');

        self::create_tables();

        // Run pending migrations before updating version
        if (version_compare($current_version, self::DB_VERSION, '<')) {
            self::run_migrations($current_version);
        }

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

        // Migration to 1.0.6: Add extended KOL fields
        if (version_compare($from_version, '1.0.6', '<')) {
            self::migrate_to_1_0_6();
        }

        // Migration to 1.0.8: Add recommend column to store reviews
        if (version_compare($from_version, '1.0.8', '<')) {
            self::migrate_to_1_0_8();
        }

        // Migration to 1.0.9: Helpful voting meta key migration
        if (version_compare($from_version, '1.0.9', '<')) {
            self::migrate_to_1_0_9();
        }

        // Migration to 1.1.0: Store review vote table and helpful_yes/helpful_no columns
        if (version_compare($from_version, '1.1.0', '<')) {
            self::migrate_to_1_1_0();
        }

        // Migration to 1.1.1: Drop UNIQUE KEY on store review votes (dedup is application-level)
        if (version_compare($from_version, '1.1.1', '<')) {
            self::migrate_to_1_1_1();
        }

        // Migration to 1.1.2: Drop UNIQUE KEY on review votes (dedup is application-level)
        if (version_compare($from_version, '1.1.2', '<')) {
            self::migrate_to_1_1_2();
        }

        // Migration to 1.2.0: Create Q&A tables
        if (version_compare($from_version, '1.2.0', '<')) {
            self::migrate_to_1_2_0();
        }

        // Migration to 1.2.1: Add notify_me column to Q&A questions table
        if (version_compare($from_version, '1.2.1', '<')) {
            self::migrate_to_1_2_1();
        }

        // Migration to 1.2.2: Seed guest review settings from existing WP comment options
        if (version_compare($from_version, '1.2.2', '<')) {
            self::migrate_to_1_2_2();
        }
        }

    /**
     * Migration to 1.0.6: Add extended fields to KOL registry table
     */
    private static function migrate_to_1_0_6(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'yayrev_kol_registry';

        // Check if columns already exist before adding
        $columns = $wpdb->get_col("SHOW COLUMNS FROM {$table}", 0);

        if (!in_array('social_handle', $columns, true)) {
            $wpdb->query("ALTER TABLE {$table} ADD COLUMN social_handle VARCHAR(255) NULL AFTER name");
        }
        if (!in_array('platform', $columns, true)) {
            $wpdb->query("ALTER TABLE {$table} ADD COLUMN platform VARCHAR(100) NULL AFTER social_handle");
        }
        if (!in_array('follower_count', $columns, true)) {
            $wpdb->query("ALTER TABLE {$table} ADD COLUMN follower_count INT UNSIGNED NULL AFTER platform");
        }

        self::create_badge_tables();
        self::seed_default_badges();
        self::migrate_pinned_to_badges();

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews: Migrated to 1.0.6 - KOL extended fields added');
        }
    }

    /**
     * Migration to 1.0.8: Add recommend column to store reviews table
     */
    private static function migrate_to_1_0_8(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'yayrev_store_reviews';
        $columns = $wpdb->get_col("SHOW COLUMNS FROM {$table}", 0);

        if (!in_array('recommend', $columns, true)) {
            $wpdb->query("ALTER TABLE {$table} ADD COLUMN recommend TINYINT(1) NULL DEFAULT NULL AFTER incentivized");
        }

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews: Migrated to 1.0.8 - recommend column added to store reviews');
        }
    }

    /**
     * Migration to 1.0.9: Migrate helpful vote meta keys for new voting system
     * Treats existing _yayrev_helpful_votes count as "yes" votes (legacy was upvote-only)
     * Does NOT seed score=0 for all reviews (LEFT JOIN used in sort query instead)
     */
    private static function migrate_to_1_0_9(): void {
        global $wpdb;

        // Pre-fetch already-migrated review IDs to avoid N+1 queries
        $migrated_ids = array_map('intval', $wpdb->get_col(
            "SELECT comment_id FROM {$wpdb->commentmeta} WHERE meta_key = '_yayrev_helpful_yes'"
        ));

        // Migrate existing _yayrev_helpful_votes to new split keys
        $existing = $wpdb->get_results(
            "SELECT comment_id, meta_value FROM {$wpdb->commentmeta}
             WHERE meta_key = '_yayrev_helpful_votes'
             AND meta_value > 0"
        );

        foreach ($existing as $row) {
            $review_id = (int) $row->comment_id;
            $yes_count = (int) $row->meta_value;

            // Skip if already migrated (idempotent)
            if (in_array($review_id, $migrated_ids, true)) {
                continue;
            }

            update_comment_meta($review_id, '_yayrev_helpful_yes', $yes_count);
            update_comment_meta($review_id, '_yayrev_helpful_no', 0);
            update_comment_meta($review_id, '_yayrev_helpful_score', $yes_count);
        }

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews: Migrated to 1.0.9 - helpful vote meta keys consolidated');
        }
    }

    /**
     * Migrate pinned reviews to Highlight badge assignments
     */
    private static function migrate_pinned_to_badges(): void {
        global $wpdb;

        // Check if already migrated
        if (get_option('yayrev_pinned_migrated', false)) {
            return;
        }

        $badge_table = $wpdb->prefix . 'yayrev_badges';
        $assignment_table = $wpdb->prefix . 'yayrev_badge_assignments';

        // Get Highlight badge ID
        $highlight_id = $wpdb->get_var(
            "SELECT id FROM {$badge_table} WHERE slug = 'highlight' LIMIT 1"
        );

        if (!$highlight_id) {
            // Badge table not ready yet, will be created by create_badge_tables()
            // Migration will run on next upgrade check
            return;
        }

        // Get all pinned reviews
        $pinned_reviews = $wpdb->get_results(
            "SELECT cm.comment_id, cm.meta_value as pinned_at
             FROM {$wpdb->commentmeta} cm
             JOIN {$wpdb->comments} c ON cm.comment_id = c.comment_ID
             WHERE cm.meta_key = '_yayrev_pinned'
             AND c.comment_type = 'review'"
        );

        $migrated = 0;
        $now = current_time('mysql');

        foreach ($pinned_reviews as $review) {
            // Check if assignment already exists
            $exists = $wpdb->get_var($wpdb->prepare(
                "SELECT 1 FROM {$assignment_table}
                 WHERE review_id = %d AND badge_id = %d",
                $review->comment_id,
                $highlight_id
            ));

            if (!$exists) {
                // Create badge assignment
                // Handle both Unix timestamp and date string formats
                $assigned_at = $now;
                if (!empty($review->pinned_at)) {
                    if (is_numeric($review->pinned_at)) {
                        // Unix timestamp
                        $assigned_at = date('Y-m-d H:i:s', (int) $review->pinned_at);
                    } elseif (strtotime($review->pinned_at) !== false) {
                        // Date string - validate and convert
                        $assigned_at = date('Y-m-d H:i:s', strtotime($review->pinned_at));
                    }
                }

                $wpdb->insert($assignment_table, [
                    'review_id' => (int) $review->comment_id,
                    'badge_id' => (int) $highlight_id,
                    'source' => 'manual',
                    'is_locked' => 1,
                    'assigned_at' => $assigned_at,
                    'assigned_by' => null,
                ]);

                $migrated++;
            }
        }

        // Keep old meta as backup (per validated decision)
        // Don't delete: $wpdb->query("DELETE FROM {$wpdb->commentmeta} WHERE meta_key = '_yayrev_pinned'");

        // Migrate settings
        self::migrate_pinned_settings();

        // Mark migration complete
        update_option('yayrev_pinned_migrated', true);

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log("YayReviews: Migrated {$migrated} pinned reviews to Highlight badge");
        }
    }

    /**
     * Migrate pinned review settings to badge settings
     */
    private static function migrate_pinned_settings(): void {
        $settings = get_option('yayrev_settings', []);

        if (!is_array($settings)) {
            $settings = [];
        }

        $reviews = $settings['reviews'] ?? [];
        $pinned = $reviews['pinned_reviews'] ?? [];

        // Initialize badge settings if not exists
        if (!isset($reviews['badges'])) {
            $reviews['badges'] = [
                'enabled' => $pinned['enabled'] ?? true,
                'max_display' => $pinned['max_display'] ?? 3,
            ];

            $settings['reviews'] = $reviews;
            update_option('yayrev_settings', $settings);
        }
    }

    /**
     * Migration to 1.2.2: Seed guest review settings from existing WP comment options.
     *
     * Guest review allowance and required fields moved from WP's comment settings into the
     * plugin. Seed each site's current behavior once so nothing changes on upgrade:
     *  - guest_review_enabled  <- comment_registration ('1' means guests are NOT allowed)
     *  - guest_required_fields <- defaults to 'name_email' (WP has no name-only/email-only)
     */
    private static function migrate_to_1_2_2(): void {
        $settings = get_option('yayrev_settings', []);

        if (!is_array($settings)) {
            $settings = [];
        }

        $general = $settings['general'] ?? [];

        if (!isset($general['guest_review_enabled'])) {
            $general['guest_review_enabled'] = get_option('comment_registration') !== '1';
        }

        if (!isset($general['guest_required_fields'])) {
            $general['guest_required_fields'] = 'name_email';
        }

        $settings['general'] = $general;
        update_option('yayrev_settings', $settings);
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

        // Store Review tables (Premium)
        self::create_store_review_tables();

        // Badge tables (Premium)
        self::create_badge_tables();
        self::seed_default_badges();

        // Vote table (Premium)
        self::create_vote_table();

        // Store Review Vote table (Premium)
        self::create_store_review_vote_table();

        // Q&A tables
        self::create_qna_tables();
    }

    /**
     * Create store review tables (Premium feature)
     */
    private static function create_store_review_tables(): void {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        // Store Reviews table
        $sql_store_reviews = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_store_reviews (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            vendor_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            order_id BIGINT(20) UNSIGNED NULL,
            user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            author_name VARCHAR(200) NOT NULL,
            author_email VARCHAR(200) NOT NULL,
            overall_rating TINYINT(1) UNSIGNED NOT NULL,
            criteria_ratings JSON NULL,
            title VARCHAR(255) DEFAULT '',
            content TEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            verified_buyer TINYINT(1) NOT NULL DEFAULT 0,
            ip_address VARCHAR(45) DEFAULT '',
            incentivized TINYINT(1) NOT NULL DEFAULT 0,
            recommend TINYINT(1) NULL DEFAULT NULL,
            helpful_yes INT UNSIGNED NOT NULL DEFAULT 0,
            helpful_no INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_vendor_id (vendor_id),
            KEY idx_order_id (order_id),
            KEY idx_user_id (user_id),
            KEY idx_author_email (author_email(100)),
            KEY idx_status (status),
            KEY idx_overall_rating (overall_rating),
            KEY idx_created_at (created_at)
        ) {$charset_collate};";

        dbDelta($sql_store_reviews);

        // Store Review Media table
        $sql_store_review_media = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_store_review_media (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            review_id BIGINT(20) UNSIGNED NOT NULL,
            attachment_id BIGINT(20) UNSIGNED NOT NULL,
            media_type VARCHAR(20) NOT NULL DEFAULT 'image',
            sort_order TINYINT(3) UNSIGNED DEFAULT 0,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_review_id (review_id),
            KEY idx_attachment_id (attachment_id)
        ) {$charset_collate};";

        dbDelta($sql_store_review_media);

        // Store Review Meta table
        $sql_store_review_meta = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_store_review_meta (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            review_id BIGINT(20) UNSIGNED NOT NULL,
            meta_key VARCHAR(255) NOT NULL,
            meta_value LONGTEXT NULL,
            PRIMARY KEY (id),
            KEY idx_review_meta (review_id, meta_key(191))
        ) {$charset_collate};";

        dbDelta($sql_store_review_meta);

        // Store Review Replies table
        $sql_store_review_replies = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_store_review_replies (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            review_id BIGINT(20) UNSIGNED NOT NULL,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            content TEXT NOT NULL,
            is_owner_reply TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_review_id (review_id)
        ) {$charset_collate};";

        dbDelta($sql_store_review_replies);
    }

    /**
     * Create badge tables (Premium feature)
     */
    private static function create_badge_tables(): void {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        // Badge definitions table
        $sql_badges = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_badges (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(100) NOT NULL,
            slug VARCHAR(100) NOT NULL,
            icon VARCHAR(50) DEFAULT '',
            color VARCHAR(7) DEFAULT '#000000',
            priority TINYINT(3) UNSIGNED DEFAULT 0,
            is_auto TINYINT(1) DEFAULT 1,
            auto_rules JSON NULL,
            match_type ENUM('all', 'any') DEFAULT 'all',
            is_active TINYINT(1) DEFAULT 1,
            is_system TINYINT(1) DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idx_slug (slug),
            KEY idx_priority (priority),
            KEY idx_is_active (is_active)
        ) {$charset_collate};";

        dbDelta($sql_badges);

        // Badge assignments pivot table
        $sql_badge_assignments = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_badge_assignments (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            review_id BIGINT(20) UNSIGNED NOT NULL,
            badge_id BIGINT(20) UNSIGNED NOT NULL,
            source ENUM('auto', 'manual') DEFAULT 'auto',
            is_locked TINYINT(1) DEFAULT 0,
            assigned_at DATETIME NOT NULL,
            assigned_by BIGINT(20) UNSIGNED NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idx_review_badge (review_id, badge_id),
            KEY idx_badge_id (badge_id),
            KEY idx_source (source)
        ) {$charset_collate};";

        dbDelta($sql_badge_assignments);

        // KOL registry table
        $sql_kol_registry = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_kol_registry (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            email VARCHAR(255) NOT NULL,
            name VARCHAR(255) DEFAULT '',
            social_handle VARCHAR(255) NULL,
            platform VARCHAR(100) NULL,
            follower_count INT UNSIGNED NULL,
            notes TEXT NULL,
            is_active TINYINT(1) DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idx_email (email),
            KEY idx_is_active (is_active)
        ) {$charset_collate};";

        dbDelta($sql_kol_registry);
    }

    /**
     * Create review votes table (Premium feature)
     * Dedup is application-level: by user_id for logged-in, by ip_hash for guests.
     * No UNIQUE KEY — allows same IP with different user_ids (multi-account on shared network).
     */
    private static function create_vote_table(): void {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_review_votes (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            review_id BIGINT(20) UNSIGNED NOT NULL,
            user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            ip_hash VARCHAR(64) NOT NULL DEFAULT '',
            vote_type TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY idx_review_user (review_id, user_id),
            KEY idx_review_ip (review_id, ip_hash)
        ) {$charset_collate};";

        dbDelta($sql);
    }

    /**
     * Create store review votes table (Premium feature)
     * Dedup is application-level: by user_id for logged-in, by ip_hash for guests.
     * No UNIQUE KEY — allows same IP with different user_ids (multi-account on shared network).
     */
    private static function create_store_review_vote_table(): void {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_store_review_votes (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            review_id BIGINT(20) UNSIGNED NOT NULL,
            user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            ip_hash VARCHAR(64) NOT NULL DEFAULT '',
            vote_type TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY idx_review_user (review_id, user_id),
            KEY idx_review_ip (review_id, ip_hash)
        ) {$charset_collate};";

        dbDelta($sql);
    }

    /**
     * Migration to 1.1.0: Add store review vote table and helpful_yes/helpful_no columns
     */
    private static function migrate_to_1_1_0(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'yayrev_store_reviews';
        $columns = $wpdb->get_col("SHOW COLUMNS FROM {$table}", 0);

        if (!in_array('helpful_yes', $columns, true)) {
            $wpdb->query("ALTER TABLE {$table} ADD COLUMN helpful_yes INT UNSIGNED NOT NULL DEFAULT 0 AFTER recommend");
        }
        if (!in_array('helpful_no', $columns, true)) {
            $wpdb->query("ALTER TABLE {$table} ADD COLUMN helpful_no INT UNSIGNED NOT NULL DEFAULT 0 AFTER helpful_yes");
        }

        self::create_store_review_vote_table();

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews: Migrated to 1.1.0 - store review vote table and columns added');
        }
    }

    /**
     * Migration to 1.1.1: Drop UNIQUE KEY on store review votes table.
     * Dedup is application-level (by user_id for logged-in, by ip_hash for guests).
     * UNIQUE KEY prevented legitimate multi-account voting on shared networks.
     */
    private static function migrate_to_1_1_1(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'yayrev_store_review_votes';

        // Check if UNIQUE KEY exists before dropping
        $indexes = $wpdb->get_results("SHOW INDEX FROM {$table} WHERE Key_name = 'unique_ip_vote'");
        if (!empty($indexes)) {
            $wpdb->query("ALTER TABLE {$table} DROP INDEX unique_ip_vote");
            // Add non-unique indexes for query performance
            $wpdb->query("ALTER TABLE {$table} ADD INDEX idx_review_user (review_id, user_id)");
            $wpdb->query("ALTER TABLE {$table} ADD INDEX idx_review_ip (review_id, ip_hash)");
        }

        // Drop old composite index if it exists (replaced by new indexes above)
        $old_indexes = $wpdb->get_results("SHOW INDEX FROM {$table} WHERE Key_name = 'idx_user_ip'");
        if (!empty($old_indexes)) {
            $wpdb->query("ALTER TABLE {$table} DROP INDEX idx_user_ip");
        }
        $old_review_idx = $wpdb->get_results("SHOW INDEX FROM {$table} WHERE Key_name = 'idx_review_id'");
        if (!empty($old_review_idx)) {
            $wpdb->query("ALTER TABLE {$table} DROP INDEX idx_review_id");
        }

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews: Migrated to 1.1.1 - store review votes UNIQUE KEY replaced with application-level dedup');
        }
    }

    /**
     * Migration to 1.1.2: Drop UNIQUE KEY on review votes table.
     * Same fix as 1.1.1 for store review votes — dedup is application-level.
     * UNIQUE KEY prevented legitimate multi-account voting on shared networks.
     */
    private static function migrate_to_1_1_2(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'yayrev_review_votes';

        // Check if UNIQUE KEY exists before dropping
        $indexes = $wpdb->get_results("SHOW INDEX FROM {$table} WHERE Key_name = 'unique_ip_vote'");
        if (!empty($indexes)) {
            $wpdb->query("ALTER TABLE {$table} DROP INDEX unique_ip_vote");
            // Add non-unique indexes for query performance
            $wpdb->query("ALTER TABLE {$table} ADD INDEX idx_review_user (review_id, user_id)");
            $wpdb->query("ALTER TABLE {$table} ADD INDEX idx_review_ip (review_id, ip_hash)");
        }

        // Drop old composite index if it exists (replaced by new indexes above)
        $old_indexes = $wpdb->get_results("SHOW INDEX FROM {$table} WHERE Key_name = 'idx_user_ip'");
        if (!empty($old_indexes)) {
            $wpdb->query("ALTER TABLE {$table} DROP INDEX idx_user_ip");
        }
        $old_review_idx = $wpdb->get_results("SHOW INDEX FROM {$table} WHERE Key_name = 'idx_review_id'");
        if (!empty($old_review_idx)) {
            $wpdb->query("ALTER TABLE {$table} DROP INDEX idx_review_id");
        }

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews: Migrated to 1.1.2 - review votes UNIQUE KEY replaced with application-level dedup');
        }
    }

    /**
     * Seed default badges
     */
    public static function seed_default_badges(): void {
        global $wpdb;

        $table = $wpdb->prefix . 'yayrev_badges';
        $now = current_time('mysql');

        // Check if badges already exist
        $count = $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
        if ($count > 0) {
            return;
        }

        $defaults = [
            [
                'name' => 'Highlight',
                'slug' => 'highlight',
                'icon' => '📌',
                'color' => '#f59e0b',
                'priority' => 100,
                'is_auto' => 0,
                'auto_rules' => null,
                'match_type' => 'all',
                'is_system' => 1,
            ],
            [
                'name' => 'KOL Review',
                'slug' => 'kol-review',
                'icon' => '⭐',
                'color' => '#8b5cf6',
                'priority' => 90,
                'is_auto' => 1,
                'auto_rules' => wp_json_encode(['conditions' => [['field' => 'is_kol', 'operator' => 'is', 'value' => true]]]),
                'match_type' => 'all',
                'is_system' => 1,
            ],
            [
                'name' => 'Photo Review',
                'slug' => 'photo-review',
                'icon' => '📷',
                'color' => '#10b981',
                'priority' => 80,
                'is_auto' => 1,
                'auto_rules' => wp_json_encode(['conditions' => [['field' => 'has_media', 'operator' => 'is', 'value' => true]]]),
                'match_type' => 'all',
                'is_system' => 1,
            ],
            [
                'name' => 'Most Helpful',
                'slug' => 'most-helpful',
                'icon' => '👍',
                'color' => '#3b82f6',
                'priority' => 70,
                'is_auto' => 1,
                'auto_rules' => wp_json_encode(['conditions' => [['field' => 'helpful_votes', 'operator' => 'at_least', 'value' => 10]]]),
                'match_type' => 'all',
                'is_system' => 1,
            ],
            [
                'name' => 'Detailed Review',
                'slug' => 'detailed-review',
                'icon' => '📝',
                'color' => '#6366f1',
                'priority' => 60,
                'is_auto' => 1,
                'auto_rules' => wp_json_encode(['conditions' => [['field' => 'word_count', 'operator' => 'at_least', 'value' => 200]]]),
                'match_type' => 'all',
                'is_system' => 1,
            ],
            [
                'name' => 'Top Rated',
                'slug' => 'top-rated',
                'icon' => '🌟',
                'color' => '#eab308',
                'priority' => 40,
                'is_auto' => 1,
                'auto_rules' => wp_json_encode(['conditions' => [
                    ['field' => 'rating', 'operator' => 'is', 'value' => 5],
                    ['field' => 'word_count', 'operator' => 'at_least', 'value' => 100],
                ]]),
                'match_type' => 'all',
                'is_system' => 1,
            ],
        ];

        foreach ($defaults as $badge) {
            $wpdb->insert($table, array_merge($badge, [
                'is_active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]));
        }
        // Store Review tables (Premium)
        self::create_store_review_tables();

        // Badge tables (Premium)
        self::create_badge_tables();
        self::seed_default_badges();

        // Vote table (Premium)
        self::create_vote_table();

        // Store Review Vote table (Premium)
        self::create_store_review_vote_table();
    }

    /**
     * Create Q&A tables
     */
    private static function create_qna_tables(): void {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        $sql_questions = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_qna_questions (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            product_id BIGINT(20) UNSIGNED NOT NULL,
            author_user_id BIGINT(20) UNSIGNED NULL,
            author_name VARCHAR(191) NOT NULL DEFAULT '',
            author_email VARCHAR(191) NOT NULL DEFAULT '',
            author_email_hash CHAR(64) NOT NULL DEFAULT '',
            question_text TEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            notify_me TINYINT(1) NOT NULL DEFAULT 1,
            is_verified_owner TINYINT(1) NOT NULL DEFAULT 0,
            author_ip VARCHAR(45) NOT NULL DEFAULT '',
            source VARCHAR(50) NOT NULL DEFAULT 'product_page',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            published_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY idx_product_id (product_id),
            KEY idx_author_user_id (author_user_id),
            KEY idx_status (status),
            KEY idx_author_email_hash (author_email_hash),
            KEY idx_created_at (created_at)
        ) {$charset_collate};";

        dbDelta($sql_questions);

        $sql_answers = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_qna_answers (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            question_id BIGINT(20) UNSIGNED NOT NULL,
            product_id BIGINT(20) UNSIGNED NOT NULL,
            author_user_id BIGINT(20) UNSIGNED NOT NULL,
            answer_text LONGTEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'draft',
            is_official TINYINT(1) NOT NULL DEFAULT 1,
            internal_note TEXT NULL,
            helpful_votes INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            published_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY idx_question_id (question_id),
            KEY idx_product_id (product_id),
            KEY idx_status (status)
        ) {$charset_collate};";

        dbDelta($sql_answers);
    }

    /**
     * Migration to 1.2.0: Create Q&A tables for existing installs.
     * New installs use create_tables() directly.
     */
    private static function migrate_to_1_2_0(): void {
        self::create_qna_tables();

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews: Migrated to 1.2.0 - Q&A tables created');
        }
    }

    /**
     * Migration to 1.2.1: Add notify_me column to existing Q&A questions table.
     */
    private static function migrate_to_1_2_1(): void {
        global $wpdb;

        $table = $wpdb->prefix . 'yayrev_qna_questions';
        $col   = $wpdb->get_results("SHOW COLUMNS FROM `{$table}` LIKE 'notify_me'");

        if (empty($col)) {
            $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `notify_me` TINYINT(1) NOT NULL DEFAULT 1 AFTER `status`");
        }

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews: Migrated to 1.2.1 - notify_me column added');
        }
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
