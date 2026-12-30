<?php
namespace YayRev\Support;

defined('ABSPATH') || exit;

class Installer {
    private const DB_VERSION_KEY = 'yayrev_db_version';
    private const DB_VERSION = '1.5.1';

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

        // Grant role capabilities on activation so the first page load is already authorised.
        Capabilities::install();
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
        // Migration from legacy (pre-1.0.1) version. Trigger on has_legacy_schema()
        // alone — it inspects the DB directly for actual legacy artifacts (the old
        // email_data column, legacy tables), so it's accurate regardless of what
        // $from_version says. version_compare($from_version, '1.0.1', '<') used to
        // be OR'd in here too, but $from_version defaults to '0' on a genuinely
        // fresh install (yayrev_db_version option never set) — '0' < '1.0.1' is
        // always true, so every fresh install falsely ran migrate_from_legacy()
        // and showed its one-time "Database migrated, please reconfigure your
        // settings" admin notice even though there was nothing to migrate.
        if (self::has_legacy_schema()) {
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

        // Migration to 1.3.1: Create Review Topics tables for existing installs
        if (version_compare($from_version, '1.3.1', '<')) {
            self::migrate_to_1_3_1();
        }
        
        // Migration to 1.3.3: Add display_content column to nuggets table
        if (version_compare($from_version, '1.3.3', '<')) {
            self::migrate_to_1_3_3();
        }

        // Migration to 1.3.5: Add reward_type column to reward claims table and backfill it
        if (version_compare($from_version, '1.3.5', '<')) {
            self::migrate_to_1_3_5();
        }

        // Migration to 1.3.6: Create review topic categories table for existing installs
        // And add customer_id index to reward claims table
        // (needed to query "my rewards" by the logged-in user)
        if (version_compare($from_version, '1.3.6', '<')) {
            self::migrate_to_1_3_6();
        }

        // Migration to 1.3.7: Add target_review_type to badges and review_type to
        // badge assignments (Badges applied to Store Reviews)
        if (version_compare($from_version, '1.3.7', '<')) {
            self::migrate_to_1_3_7();
        }
        
        // Migration to 1.3.8: Q&A votes table and helpful_yes/helpful_no counters
        if (version_compare($from_version, '1.3.8', '<')) {
            self::migrate_to_1_3_8();
        }
        
        // Migration to 1.3.9: Create Survey tables
        if (version_compare($from_version, '1.3.9', '<')) {
            self::migrate_to_1_3_9();
        }

        // Migration to 1.4.0: Nuggets can attach to store reviews (review_type discriminator)
        if (version_compare($from_version, '1.4.0', '<')) {
            self::migrate_to_1_4_0();
        }

        // Migration to 1.4.1: email queue gains a meta column (store review request token + vendor)
        if (version_compare($from_version, '1.4.1', '<')) {
            self::migrate_to_1_4_1();
        }

        // Migration to 1.4.2: export jobs table gains an updated_at activity column
        if (version_compare($from_version, '1.4.2', '<')) {
            self::migrate_to_1_4_2();
        }

        // Migration to 1.4.3: review link moves from the automation rule to its email template
        if (version_compare($from_version, '1.4.3', '<')) {
            self::migrate_to_1_4_3();
        }

        // Migration to 1.4.4: purchase labels on reviews keep only variation attributes
        if (version_compare($from_version, '1.4.4', '<')) {
            self::migrate_to_1_4_4();
        }

        // Migration to 1.5.0: orders get a saved review status (filled in the background)
        if (version_compare($from_version, '1.5.0', '<')) {
            update_option(\YayRev\Services\OrderReviewStatusService::BACKFILL_OPTION, 1, false);
        }

        if (version_compare($from_version, '1.5.1', '<')) {
            self::migrate_to_1_5_1();
        }

        }

    /**
     * Migration to 1.5.1: AI summaries record when they were last checked, so the daily
     * job moves past a summary whose reviews haven't changed, and how many reviews matched,
     * so growth is counted even for reviews approved long after they were written. Idempotent, because dbDelta
     * doesn't reliably ADD COLUMN on existing tables.
     */
    private static function migrate_to_1_5_1(): void {
        global $wpdb;
        $table   = $wpdb->prefix . 'yayrev_review_summaries';
        $columns = $wpdb->get_col("SHOW COLUMNS FROM {$table}", 0);

        if ($columns && !in_array('checked_at', $columns, true)) {
            $wpdb->query("ALTER TABLE {$table} ADD COLUMN checked_at DATETIME NULL AFTER generated_at");
        }
        if ($columns && !in_array('reviews_total', $columns, true)) {
            $wpdb->query("ALTER TABLE {$table} ADD COLUMN reviews_total INT UNSIGNED NULL AFTER review_count");
        }
    }

    /**
     * Migration to 1.4.1: Add meta column to the email queue. Store review requests
     * store their review token and vendor id here; without the column every
     * store review INSERT failed silently and nothing was ever scheduled.
     * Idempotent, because dbDelta doesn't reliably ADD COLUMN on existing tables.
     */
    private static function migrate_to_1_4_1(): void {
        global $wpdb;
        $table   = $wpdb->prefix . 'yayrev_email_queue';
        $columns = $wpdb->get_col("SHOW COLUMNS FROM {$table}", 0);

        if (!in_array('meta', $columns, true)) {
            $wpdb->query("ALTER TABLE {$table} ADD COLUMN meta LONGTEXT NULL AFTER last_error");
        }

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews: Migrated to 1.4.1 - meta column added to email queue');
        }
    }

    /**
     * Migration to 1.4.2: Add updated_at to the export jobs table. Every
     * progress write bumps it, so staleness checks can tell "still working
     * after an hour" from "dead since it started". The table itself is
     * created by create_tables() (run before this) on installs that predate
     * the export feature. Idempotent, because dbDelta doesn't reliably ADD
     * COLUMN on existing tables.
     */
    private static function migrate_to_1_4_2(): void {
        global $wpdb;
        $table   = $wpdb->prefix . 'yayrev_export_jobs';
        $columns = $wpdb->get_col("SHOW COLUMNS FROM {$table}", 0);

        if (!in_array('updated_at', $columns, true)) {
            $wpdb->query("ALTER TABLE {$table} ADD COLUMN updated_at DATETIME NULL AFTER created_at");
        }

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews: Migrated to 1.4.2 - updated_at column added to export jobs');
        }
    }

    /**
     * Migration to 1.4.3: the per-rule review link (1.4.0) now lives on the
     * rule's email template. Copy each rule's value onto its template unless
     * the template already has one, then drop the rule key. Idempotent.
     */
    private static function migrate_to_1_4_3(): void {
        $settings  = get_option('yayrev_settings', []);
        $rules     = $settings['automation']['rules'] ?? [];
        $templates = $settings['email']['templates'] ?? [];
        $changed   = false;

        foreach ($rules as &$rule) {
            if (!is_array($rule) || !array_key_exists('review_link', $rule)) {
                continue;
            }
            $link        = trim((string) $rule['review_link']);
            $template_id = (string) ($rule['template_id'] ?? '');
            if ($link !== '' && $template_id !== '' && isset($templates[$template_id])
                && trim((string) ($templates[$template_id]['review_link'] ?? '')) === '') {
                $templates[$template_id]['review_link'] = $link;
            }
            unset($rule['review_link']);
            $changed = true;
        }
        unset($rule);

        if ($changed) {
            $settings['automation']['rules'] = $rules;
            $settings['email']['templates']  = $templates;
            update_option('yayrev_settings', $settings);
        }
    }

    /**
     * Migration to 1.4.4: the purchase label saved on a review (shown publicly
     * under it) took every visible order item meta field, so fields other
     * plugins add at checkout (emails, passwords, account IDs) were published.
     * Rebuild each stored label from its order item with the fixed builder,
     * then drop the cached dropdowns. Idempotent.
     */
    private static function migrate_to_1_4_4(): void {
        global $wpdb;
        $builder = new \YayRev\Services\PurchaseLabelBuilder();
        $last_id = 0;

        do {
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT comment_id FROM {$wpdb->commentmeta}
                 WHERE meta_key IN (%s, %s) AND comment_id > %d
                 ORDER BY comment_id ASC LIMIT 200",
                \YayRev\Models\ReviewMeta::PURCHASE_ATTRIBUTES,
                \YayRev\Models\ReviewMeta::PURCHASE_ATTRIBUTES_LABEL,
                $last_id
            ));
            foreach ($ids as $id) {
                $builder->refresh_review_purchase_meta((int) $id);
                $last_id = (int) $id;
            }
        } while (count($ids) === 200);

        $wpdb->query(
            "DELETE FROM {$wpdb->options}
             WHERE option_name LIKE '\\_transient\\_yayrev\\_purchase\\_options\\_%'
                OR option_name LIKE '\\_transient\\_timeout\\_yayrev\\_purchase\\_options\\_%'"
        );

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews: Migrated to 1.4.4 - review purchase labels rebuilt from variation attributes');
        }
    }

    /**
     * Migration to 1.3.6: Create review_topic_categories join table for existing & indexing customer id in reward claims
     * installs (new installs get it via create_review_topics_tables() directly).
     */
    private static function migrate_to_1_3_6(): void {
        self::create_review_topics_tables();

        global $wpdb;
        $table = $wpdb->prefix . 'yayrev_reward_claims';

        $indexes = $wpdb->get_results("SHOW INDEX FROM {$table} WHERE Key_name = 'idx_customer_id'");
        if (empty($indexes)) {
            $wpdb->query("ALTER TABLE {$table} ADD INDEX idx_customer_id (customer_id)");
        }

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews: Migrated to 1.3.6 - customer_id index added to reward claims');
        }
    }

    /**
     * Migration to 1.3.3: Add display_content column to nuggets table (recovers
     * real line breaks for display; dbDelta doesn't reliably ADD COLUMN on
     * existing tables from the CREATE TABLE diff alone, so this is explicit).
     */
    private static function migrate_to_1_3_3(): void {
        global $wpdb;
        $table   = $wpdb->prefix . 'yayrev_nuggets';
        $columns = $wpdb->get_col("SHOW COLUMNS FROM {$table}", 0);
        
        if (!in_array('display_content', $columns, true)) {
            $wpdb->query("ALTER TABLE {$table} ADD COLUMN display_content TEXT NULL DEFAULT NULL AFTER content");
        }
    }

    /**
     * Idempotent: add the reward_type column to the reward claims table if it's
     * missing. Single source of truth for that ALTER TABLE, called both from
     * migrate_to_1_3_5() (the normal upgrade path) and, as a self-heal, from
     * RewardRepository::create_claim() when an insert fails with "Unknown
     * column 'reward_type'" - covers sites where the ALTER TABLE below failed
     * silently the first time (e.g. a DB user without ALTER privilege) and
     * never got retried because yayrev_db_version was already bumped past 1.3.5.
     *
     * @return bool True if the column exists after this call (already did, or was just added).
     */
    public static function ensure_reward_type_column(): bool {
        global $wpdb;
        $table = $wpdb->prefix . 'yayrev_reward_claims';
        $columns = $wpdb->get_col("SHOW COLUMNS FROM {$table}", 0);

        if (in_array('reward_type', $columns, true)) {
            return true;
        }

        $wpdb->query("ALTER TABLE {$table} ADD COLUMN reward_type VARCHAR(20) NOT NULL DEFAULT '' AFTER coupon_type");

        $columns_after = $wpdb->get_col("SHOW COLUMNS FROM {$table}", 0);
        return in_array('reward_type', $columns_after, true);
    }

    /**
     * Migration to 1.3.5: Add reward_type column to the reward claims table and backfill it.
     */
    private static function migrate_to_1_3_5(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'yayrev_reward_claims';

        if (!self::ensure_reward_type_column()) {
            if (function_exists('wc_get_logger')) {
                wc_get_logger()->error(
                    sprintf(
                        'Migration to 1.3.5 failed: could not add reward_type column to %s (%s). Reward claims will fail to save until this is fixed.',
                        $table,
                        $wpdb->last_error ?: 'unknown error'
                    ),
                    ['source' => 'yayrev-rewards']
                );
            }
        }

        // Backfill (set-based, idempotent - only touches rows not yet backfilled)
        $wpdb->query(
            "UPDATE {$table} rc
            INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = rc.coupon_id AND pm.meta_key = '_yayrev_referral_code'
            SET rc.reward_type = 'referral'
            WHERE rc.reward_type = ''"
        );

        $wpdb->query(
            "UPDATE {$table} SET reward_type = 'personal' WHERE reward_type = ''"
        );

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews: Migrated to 1.3.5 - reward_type backfilled on reward claims');
        }
    }

    /**
     * Migration to 1.3.7: Badges applied to Store Reviews.
     * - Adds `target_review_type` to yayrev_badges (which review type a badge's
     *   auto-assign rules apply to). Defaults to 'product' so existing badges
     *   keep behaving exactly as they do today.
     * - Adds `review_type` to yayrev_badge_assignments and widens the unique
     *   key to (review_type, review_id, badge_id) so a store review and a
     *   product review that happen to share a numeric ID can never collide.
     */
    private static function migrate_to_1_3_7(): void {
        global $wpdb;

        $badges_table = $wpdb->prefix . 'yayrev_badges';
        $badge_columns = $wpdb->get_col("SHOW COLUMNS FROM {$badges_table}", 0);

        if (!in_array('target_review_type', $badge_columns, true)) {
            $wpdb->query(
                "ALTER TABLE {$badges_table}
                 ADD COLUMN target_review_type ENUM('product', 'store', 'both') NOT NULL DEFAULT 'product' AFTER match_type"
            );
        }

        $assignments_table = $wpdb->prefix . 'yayrev_badge_assignments';
        $assignment_columns = $wpdb->get_col("SHOW COLUMNS FROM {$assignments_table}", 0);

        if (!in_array('review_type', $assignment_columns, true)) {
            $wpdb->query(
                "ALTER TABLE {$assignments_table}
                 ADD COLUMN review_type ENUM('product', 'store') NOT NULL DEFAULT 'product' AFTER review_id"
            );
        }

        // Widen the unique key to include review_type. All existing rows are
        // implicitly 'product' (the column above defaults to it), so this is
        // guaranteed to be at least as permissive as the key it replaces.
        // SHOW INDEX columns: Table(0), Non_unique(1), Key_name(2), Seq_in_index(3), Column_name(4), ...
        $existing_indexes = $wpdb->get_col("SHOW INDEX FROM {$assignments_table} WHERE Key_name = 'idx_review_badge'", 4);
        $has_review_type_in_key = in_array('review_type', $existing_indexes, true);

        if (!$has_review_type_in_key) {
            if (!empty($existing_indexes)) {
                $wpdb->query("ALTER TABLE {$assignments_table} DROP INDEX idx_review_badge");
            }
            $wpdb->query(
                "ALTER TABLE {$assignments_table} ADD UNIQUE KEY idx_review_badge (review_type, review_id, badge_id)"
            );
        }

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews: Migrated to 1.3.7 - badges now support Store Reviews (target_review_type / review_type)');
        }
    }
  
    /**
     * Migration to 1.3.9: Create Survey tables.
     */
    private static function migrate_to_1_3_9(): void {
        self::create_survey_tables();

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews: Migrated to 1.3.9 - Survey tables created');
        }
    }

    /**
     * Migration to 1.4.0: Nuggets can attach to Store Reviews.
     * - Adds `review_type` to yayrev_nuggets (which source a nugget's review_id
     *   points into). Defaults to 'product' so existing nuggets keep behaving
     *   exactly as they do today.
     * - Widens the review lookup index to (review_type, review_id) so a store
     *   review and a product review that happen to share a numeric ID can
     *   never collide (idx_review_id -> idx_review).
     */
    private static function migrate_to_1_4_0(): void {
        global $wpdb;

        $table   = $wpdb->prefix . 'yayrev_nuggets';
        $columns = $wpdb->get_col("SHOW COLUMNS FROM {$table}", 0);

        if (!in_array('review_type', $columns, true)) {
            $wpdb->query(
                "ALTER TABLE {$table}
                 ADD COLUMN review_type ENUM('product', 'store') NOT NULL DEFAULT 'product' AFTER review_id"
            );
        }

        // Replace idx_review_id with a composite (review_type, review_id) index.
        // All existing rows are implicitly 'product' (the column above defaults
        // to it), so this is guaranteed to be at least as permissive as the
        // index it replaces. No backfill needed for the same reason.
        $old_index = $wpdb->get_results("SHOW INDEX FROM {$table} WHERE Key_name = 'idx_review_id'");
        if (!empty($old_index)) {
            $wpdb->query("ALTER TABLE {$table} DROP INDEX idx_review_id");
        }

        $new_index = $wpdb->get_results("SHOW INDEX FROM {$table} WHERE Key_name = 'idx_review'");
        if (empty($new_index)) {
            $wpdb->query("ALTER TABLE {$table} ADD INDEX idx_review (review_type, review_id)");
        }

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews: Migrated to 1.4.0 - nuggets now support Store Reviews (review_type)');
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

        // Keep old meta as backup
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
        // Free installs don't create the table.
        if (!$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table))) {
            return;
        }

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
            meta LONGTEXT NULL,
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

        // Export Jobs table (CSV export)
        $sql_export_jobs = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_export_jobs (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            type VARCHAR(20) NOT NULL DEFAULT 'product',
            file_path VARCHAR(500) NOT NULL,
            filename VARCHAR(255) DEFAULT '',
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            total_rows INT UNSIGNED DEFAULT 0,
            processed_rows INT UNSIGNED DEFAULT 0,
            error TEXT NULL,
            options LONGTEXT NULL,
            started_at DATETIME NULL,
            completed_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY idx_status (status),
            KEY idx_type (type)
        ) {$charset_collate};";

        dbDelta($sql_export_jobs);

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
            reward_type VARCHAR(20) NOT NULL DEFAULT '',
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            created_at DATETIME NOT NULL,
            sent_at DATETIME NULL,
            used_at DATETIME NULL,
            expires_at DATETIME NULL,
            PRIMARY KEY (id),
            KEY idx_reward_id (reward_id),
            KEY idx_review_id (review_id),
            KEY idx_customer_id (customer_id),
            KEY idx_customer_email (customer_email(100)),
            KEY idx_coupon_code (coupon_code),
            KEY idx_status (status)
        ) {$charset_collate};";

        dbDelta($sql_reward_claims);

        // Store Review tables (Premium)
        self::create_store_review_tables();

        // Badge tables (Premium)
        self::create_badge_tables();
        self::seed_default_badges();

        // Vote table (Premium)
        self::create_vote_table();

        // Store Review Vote table (Premium)
        self::create_store_review_vote_table();

        // Nuggets table (Premium)
        self::create_nuggets_table();

        // Q&A tables
        self::create_qna_tables();

        // Q&A votes table (Premium)
        self::create_qna_votes_table();
      
        // Review Topics tables (Premium)
        self::create_review_topics_tables();
      
        // Survey tables (Premium)
        self::create_survey_tables();
    }

    /**
     * Create nuggets table (Premium feature)
     * Stores highlighted excerpts of product or store reviews (review_type
     * discriminates); product/rating/reviewer fields derived via JOIN to
     * comments/commentmeta (product) or yayrev_store_reviews (store).
     */
    private static function create_nuggets_table(): void {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $sql_nuggets = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_nuggets (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            review_id BIGINT(20) UNSIGNED NOT NULL,
            review_type ENUM('product', 'store') NOT NULL DEFAULT 'product',
            content TEXT NOT NULL,
            display_content TEXT NULL DEFAULT NULL,
            start_offset INT(11) UNSIGNED NOT NULL DEFAULT 0,
            end_offset INT(11) UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'enabled',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_review (review_type, review_id),
            KEY idx_status (status)
        ) {$charset_collate};";

        dbDelta($sql_nuggets);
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
            target_review_type ENUM('product', 'store', 'both') NOT NULL DEFAULT 'product',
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
            review_type ENUM('product', 'store') NOT NULL DEFAULT 'product',
            badge_id BIGINT(20) UNSIGNED NOT NULL,
            source ENUM('auto', 'manual') DEFAULT 'auto',
            is_locked TINYINT(1) DEFAULT 0,
            assigned_at DATETIME NOT NULL,
            assigned_by BIGINT(20) UNSIGNED NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idx_review_badge (review_type, review_id, badge_id),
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
            helpful_yes INT UNSIGNED NOT NULL DEFAULT 0,
            helpful_no INT UNSIGNED NOT NULL DEFAULT 0,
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
            helpful_yes INT UNSIGNED NOT NULL DEFAULT 0,
            helpful_no INT UNSIGNED NOT NULL DEFAULT 0,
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
     * Create Q&A votes table (Premium feature)
     * Dedup is application-level: by user_id for logged-in, by ip_hash for guests.
     * No UNIQUE KEY — allows same IP with different user_ids (multi-account on shared network).
     */
    private static function create_qna_votes_table(): void {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_qna_votes (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            entity_type ENUM('question','answer') NOT NULL,
            entity_id BIGINT(20) UNSIGNED NOT NULL,
            user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            ip_hash VARCHAR(64) NOT NULL DEFAULT '',
            vote_type TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY idx_entity_user (entity_type, entity_id, user_id),
            KEY idx_entity_ip (entity_type, entity_id, ip_hash)
        ) {$charset_collate};";

        dbDelta($sql);
    }
    
     /**
     * Create Survey tables (Premium feature)
     */
    private static function create_survey_tables(): void {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $sql_forms = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_survey_forms (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            title VARCHAR(255) NOT NULL DEFAULT '',
            status ENUM('active','inactive','archived') NOT NULL DEFAULT 'inactive',
            success_message LONGTEXT NULL,
            settings LONGTEXT NULL,
            shortcode_id VARCHAR(20) NOT NULL DEFAULT '',
            author_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idx_shortcode_id (shortcode_id),
            KEY idx_status (status)
        ) {$charset_collate};";

        dbDelta($sql_forms);

        $sql_questions = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_survey_questions (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            form_id BIGINT(20) UNSIGNED NOT NULL,
            question_text TEXT NOT NULL,
            type VARCHAR(30) NOT NULL,
            options LONGTEXT NULL,
            is_required TINYINT(1) NOT NULL DEFAULT 0,
            allow_screenshot TINYINT(1) NOT NULL DEFAULT 0,
            conditions LONGTEXT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_form_id (form_id),
            KEY idx_form_sort (form_id, sort_order)
        ) {$charset_collate};";

        dbDelta($sql_questions);

        $sql_responses = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_survey_responses (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            form_id BIGINT(20) UNSIGNED NOT NULL,
            user_id BIGINT(20) UNSIGNED NULL,
            customer_name VARCHAR(255) NULL,
            customer_email VARCHAR(255) NULL,
            ip_address VARCHAR(45) NOT NULL DEFAULT '',
            user_agent VARCHAR(255) NOT NULL DEFAULT '',
            replied_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_form_id (form_id),
            KEY idx_user_id (user_id),
            KEY idx_customer_email (customer_email(100)),
            KEY idx_created_at (created_at)
        ) {$charset_collate};";

        dbDelta($sql_responses);

        $sql_answers = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_survey_answers (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            response_id BIGINT(20) UNSIGNED NOT NULL,
            question_id BIGINT(20) UNSIGNED NOT NULL,
            answer_value LONGTEXT NOT NULL,
            screenshot_attachment_ids LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_response_id (response_id),
            KEY idx_question_id (question_id)
        ) {$charset_collate};";

        dbDelta($sql_answers);
    }
      
    /**
     * Create Review Topics tables (Premium feature)
     */
    private static function create_review_topics_tables(): void {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        $sql_review_topics = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_review_topics (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(191) NOT NULL,
            slug VARCHAR(191) NOT NULL,
            description TEXT NULL,
            keywords LONGTEXT NULL,
            status ENUM('active', 'hidden') DEFAULT 'active',
            sentiment_score DECIMAL(4,3) NULL,
            confidence_avg DECIMAL(4,3) NULL,
            review_count INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idx_name (name),
            UNIQUE KEY idx_slug (slug),
            KEY idx_status (status),
            KEY idx_created_at (created_at)
        ) {$charset_collate};";

        dbDelta($sql_review_topics);

        $sql_review_topic_assignments = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_review_topic_assignments (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            topic_id BIGINT(20) UNSIGNED NOT NULL,
            comment_id BIGINT(20) UNSIGNED NOT NULL,
            product_id BIGINT(20) UNSIGNED NOT NULL,
            source ENUM('ai', 'shopper', 'admin') DEFAULT 'ai',
            confidence DECIMAL(4,3) NOT NULL DEFAULT 1.000,
            sentiment ENUM('positive', 'negative', 'neutral') DEFAULT 'neutral',
            status ENUM('approved', 'pending', 'rejected') DEFAULT 'pending',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idx_topic_comment (topic_id, comment_id),
            KEY idx_topic_id (topic_id),
            KEY idx_comment_id (comment_id),
            KEY idx_product_id (product_id),
            KEY idx_status (status)
        ) {$charset_collate};";

        dbDelta($sql_review_topic_assignments);

        // Topic <-> product_cat scoping (many-to-many). No rows for a topic_id =
        // that topic is global (shown/suggested for every product) - the default,
        // matching pre-scoping behavior for every topic that existed before this table.
        $sql_review_topic_categories = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}yayrev_review_topic_categories (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            topic_id BIGINT(20) UNSIGNED NOT NULL,
            category_id BIGINT(20) UNSIGNED NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY idx_topic_category (topic_id, category_id),
            KEY idx_topic_id (topic_id),
            KEY idx_category_id (category_id)
        ) {$charset_collate};";

        dbDelta($sql_review_topic_categories);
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
     * Migration to 1.3.8: Q&A votes table and helpful_yes/helpful_no counters (Premium feature)
     */
    private static function migrate_to_1_3_8(): void {
        global $wpdb;

        self::create_qna_votes_table();

        foreach (['yayrev_qna_questions', 'yayrev_qna_answers'] as $table_name) {
            $table   = $wpdb->prefix . $table_name;
            $columns = $wpdb->get_col("SHOW COLUMNS FROM `{$table}`", 0);

            if (!in_array('helpful_yes', $columns, true)) {
                $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `helpful_yes` INT UNSIGNED NOT NULL DEFAULT 0");
            }

            if (!in_array('helpful_no', $columns, true)) {
                $wpdb->query("ALTER TABLE `{$table}` ADD COLUMN `helpful_no` INT UNSIGNED NOT NULL DEFAULT 0");
            }
        }

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews: Migrated to 1.3.8 - Q&A votes table and helpful counters added');
        }
    }
      
     /**
     * Migration to 1.3.1: Create Review Topics tables for existing installs.
     * New installs use create_tables() directly.
     */
    private static function migrate_to_1_3_1(): void {
        self::create_review_topics_tables();

        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('YayReviews: Migrated to 1.3.1 - Review Topics tables created');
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
