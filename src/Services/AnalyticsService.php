<?php
namespace YayRev\Services;

use YayRev\Models\ReviewMeta;
use YayRev\Repositories\ReviewRepository;
use YayRev\Repositories\EmailQueueRepository;
use YayRev\Support\Cache;

defined('ABSPATH') || exit;

/**
 * AnalyticsService - Aggregates analytics data for dashboard
 */
class AnalyticsService {
    private ReviewRepository $review_repo;
    private EmailQueueRepository $email_repo;
    private ?EmailTrackingService $tracking_service;
    private ?MediaService $media_service;
    /** @var object|null RewardRepository (premium only) */
    private $reward_repo = null;
    /** @var object|null VoteRepository (premium only) */
    private $vote_repo = null;

    public function __construct(
        ReviewRepository $review_repo,
        EmailQueueRepository $email_repo,
        ?EmailTrackingService $tracking_service = null,
        ?MediaService $media_service = null
    ) {
        $this->review_repo = $review_repo;
        $this->email_repo = $email_repo;
        $this->tracking_service = $tracking_service;
        $this->media_service = $media_service;
    }

    /**
     * Set reward repository (premium only)
     * @param object $repo RewardRepository instance
     */
    public function set_reward_repo($repo): void {
        $this->reward_repo = $repo;
    }

    /**
     * Set vote repository (premium only)
     * @param object $repo VoteRepository instance
     */
    public function set_vote_repo($repo): void {
        $this->vote_repo = $repo;
    }

    /**
     * Get helpful voting statistics
     *
     * @return array{total_votes: int, total_yes: int, total_no: int, avg_score: float, top_voted: array}
     */
    public function get_vote_stats(): array {
        if (!$this->vote_repo) {
            return [
                'total_votes' => 0,
                'total_yes'   => 0,
                'total_no'    => 0,
                'avg_score'   => 0,
                'top_voted'   => [],
            ];
        }

        return Cache::remember('yayrev_vote_stats', function () {
            global $wpdb;
            $table = $this->vote_repo->get_table_name();

            $stats = $wpdb->get_row(
                "SELECT
                    COUNT(*) as total_votes,
                    SUM(CASE WHEN vote_type = 1 THEN 1 ELSE 0 END) as total_yes,
                    SUM(CASE WHEN vote_type = 0 THEN 1 ELSE 0 END) as total_no
                 FROM {$table}"
            );

            $avg_score = (float) $wpdb->get_var(
                "SELECT AVG(score) FROM (
                    SELECT review_id,
                        SUM(CASE WHEN vote_type = 1 THEN 1 ELSE -1 END) as score
                    FROM {$table}
                    GROUP BY review_id
                ) as scores"
            );

            $top_voted = $wpdb->get_results(
                "SELECT v.review_id,
                    SUM(CASE WHEN v.vote_type = 1 THEN 1 ELSE 0 END) as yes_count,
                    SUM(CASE WHEN v.vote_type = 0 THEN 1 ELSE 0 END) as no_count,
                    COUNT(*) as total,
                    c.comment_content,
                    c.comment_author,
                    c.comment_post_ID as product_id
                 FROM {$table} v
                 JOIN {$wpdb->comments} c ON v.review_id = c.comment_ID
                 GROUP BY v.review_id
                 ORDER BY yes_count DESC
                 LIMIT 5"
            );

            // Preload products to prevent N+1 queries
            $product_ids = wp_list_pluck($top_voted, 'product_id');
            $this->preload_products($product_ids);

            $enriched = [];
            foreach ($top_voted as $row) {
                $product = wc_get_product((int) $row->product_id); // Uses preloaded cache
                $enriched[] = [
                    'review_id'    => (int) $row->review_id,
                    'yes_count'    => (int) $row->yes_count,
                    'no_count'     => (int) $row->no_count,
                    'total'        => (int) $row->total,
                    'author'       => $row->comment_author,
                    'excerpt'      => wp_trim_words($row->comment_content, 15),
                    'product_name' => $product ? $product->get_name() : 'Unknown',
                ];
            }

            return [
                'total_votes' => (int) ($stats->total_votes ?? 0),
                'total_yes'   => (int) ($stats->total_yes ?? 0),
                'total_no'    => (int) ($stats->total_no ?? 0),
                'avg_score'   => round($avg_score, 1),
                'top_voted'   => $enriched,
            ];
        }, YAYREV_ANALYTICS_CACHE_TTL);
    }

    /**
     * Preload products to prevent N+1 queries
     * Primes WooCommerce's object cache with a single query
     *
     * @param array $product_ids Array of product IDs
     */
    private function preload_products(array $product_ids): void {
        $product_ids = array_filter(array_unique(array_map('intval', $product_ids)));
        if (empty($product_ids)) {
            return;
        }

        // WC_Product_Factory uses object cache internally
        // wc_get_products primes this cache with a single query
        wc_get_products([
            'include' => $product_ids,
            'limit' => -1,
        ]);
    }

    /**
     * Get combined dashboard data for frontend
     * Returns stats + recent reviews in format matching frontend types
     *
     * @param string|null $start_date Start date (Y-m-d format)
     * @param string|null $end_date End date (Y-m-d format)
     */
    public function get_dashboard_data(?string $start_date = null, ?string $end_date = null): array {
        $cache_key = Cache::key('dashboard', $start_date ?? 'all', $end_date ?? 'now');

        return Cache::remember($cache_key, function() use ($start_date, $end_date) {
            return $this->build_dashboard_data($start_date, $end_date);
        }, 1800); // 30 min TTL
    }

    /**
     * Build dashboard data (internal, uncached)
     */
    private function build_dashboard_data(?string $start_date, ?string $end_date): array {
        $review_overview = $this->get_review_overview($start_date, $end_date);
        $review_counts = $this->get_review_counts_by_status($start_date, $end_date);
        $email_counts = $this->email_repo->get_counts($start_date, $end_date);
        $rating_dist = $this->get_rating_distribution($start_date, $end_date);
        $email_tracking = $this->tracking_service ? $this->tracking_service->get_aggregate_stats($start_date, $end_date) : [];

        // Convert rating distribution to simple object format
        $rating_distribution = [
            1 => 0,
            2 => 0,
            3 => 0,
            4 => 0,
            5 => 0,
        ];
        foreach ($rating_dist as $item) {
            $rating_distribution[$item['rating']] = $item['count'];
        }

        // WooCommerce reviews admin base URL
        $reviews_base_url = admin_url('edit.php?post_type=product&page=product-reviews');

        return [
            'stats' => [
                'totalReviews' => $review_counts['total'],
                'reviewsByStatus' => [
                    'approved' => $review_counts['approved'],
                    'pending' => $review_counts['pending'],
                    'spam' => $review_counts['spam'],
                    'trash' => $review_counts['trash'],
                ],
                'reviewsLinks' => [
                    'all' => $reviews_base_url,
                    'approved' => $reviews_base_url . '&comment_status=approved',
                    'pending' => $reviews_base_url . '&comment_status=moderated',
                    'spam' => $reviews_base_url . '&comment_status=spam',
                    'trash' => $reviews_base_url . '&comment_status=trash',
                ],
                'averageRating' => $review_overview['average_rating'],
                'pendingEmails' => ($email_counts['pending'] ?? 0) + ($email_counts['scheduled'] ?? 0),
                'sentEmails' => $email_counts['sent'] ?? 0,
                'emailsOpened' => $email_tracking['emails_opened'] ?? 0,
                'emailsClicked' => $email_tracking['emails_clicked'] ?? 0,
                'reviewsThisMonth' => $review_overview['this_month'],
                'reviewsTrend' => $review_overview['growth'],
                'ratingDistribution' => $rating_distribution,
            ],
            'recentReviews' => $this->get_recent_reviews(5, $start_date, $end_date),
            'dateRange' => [
                'startDate' => $start_date,
                'endDate' => $end_date,
            ],
            'periodStats' => $this->get_period_stats($start_date, $end_date),
        ];
    }

    /**
     * Get period-specific stats for the dashboard
     * Returns label, count, and trend based on selected date range
     */
    private function get_period_stats(?string $start_date, ?string $end_date): array {
        global $wpdb;

        // Determine the period type based on dates
        $now = new \DateTime();
        $period_info = $this->detect_period_type($start_date, $end_date, $now);

        // Get current period count
        $current_count = $this->get_approved_review_count($period_info['current_start'], $period_info['current_end']);

        // Get previous period count
        $previous_count = $this->get_approved_review_count($period_info['previous_start'], $period_info['previous_end']);

        // Calculate trend
        $trend = $previous_count > 0
            ? round(($current_count - $previous_count) / $previous_count * 100, 1)
            : ($current_count > 0 ? 100 : 0);

        return [
            'label' => $period_info['label'],
            'count' => $current_count,
            'previousLabel' => $period_info['previous_label'],
            'previousCount' => $previous_count,
            'trend' => $trend,
        ];
    }

    /**
     * Detect period type from date range and return period boundaries
     */
    private function detect_period_type(?string $start_date, ?string $end_date, \DateTime $now): array {
        // Default: All Time → This Month
        if (!$start_date && !$end_date) {
            return $this->get_month_period($now, 0);
        }

        $start = $start_date ? new \DateTime($start_date) : null;
        $end = $end_date ? new \DateTime($end_date) : null;

        // Check for This Year
        $this_year_start = $now->format('Y') . '-01-01';
        $today = $now->format('Y-m-d');
        if ($start_date === $this_year_start && $end_date === $today) {
            return $this->get_year_period($now, 0);
        }

        // Check for Previous Year
        $last_year = (int) $now->format('Y') - 1;
        $last_year_start = $last_year . '-01-01';
        $last_year_end = $last_year . '-12-31';
        if ($start_date === $last_year_start && $end_date === $last_year_end) {
            return $this->get_year_period($now, -1);
        }

        // Check for This Month
        $this_month_start = $now->format('Y-m-01');
        if ($start_date === $this_month_start && $end_date === $today) {
            return $this->get_month_period($now, 0);
        }

        // Check for Previous Month
        $prev_month = (clone $now)->modify('first day of last month');
        $prev_month_start = $prev_month->format('Y-m-01');
        $prev_month_end = $prev_month->format('Y-m-t');
        if ($start_date === $prev_month_start && $end_date === $prev_month_end) {
            return $this->get_month_period($now, -1);
        }

        // Check for This Week (Monday start)
        $day_of_week = (int) $now->format('N') - 1; // 0 = Monday
        $week_start = (clone $now)->modify("-{$day_of_week} days")->format('Y-m-d');
        if ($start_date === $week_start && $end_date === $today) {
            return $this->get_week_period($now, 0);
        }

        // Check for Previous Week
        $prev_week_start = (clone $now)->modify("-{$day_of_week} days")->modify('-7 days')->format('Y-m-d');
        $prev_week_end = (clone $now)->modify("-{$day_of_week} days")->modify('-1 day')->format('Y-m-d');
        if ($start_date === $prev_week_start && $end_date === $prev_week_end) {
            return $this->get_week_period($now, -1);
        }

        // Custom range: compare with same-length previous period
        if ($start && $end) {
            $days = $start->diff($end)->days + 1;
            $prev_end = (clone $start)->modify('-1 day');
            $prev_start = (clone $prev_end)->modify("-" . ($days - 1) . " days");

            return [
                'label' => __('Selected Period', 'yay-customer-reviews-woocommerce'),
                'current_start' => $start_date,
                'current_end' => $end_date,
                'previous_label' => __('Previous Period', 'yay-customer-reviews-woocommerce'),
                'previous_start' => $prev_start->format('Y-m-d'),
                'previous_end' => $prev_end->format('Y-m-d'),
            ];
        }

        // Fallback to This Month
        return $this->get_month_period($now, 0);
    }

    /**
     * Get year period boundaries
     */
    private function get_year_period(\DateTime $now, int $offset): array {
        $year = (int) $now->format('Y') + $offset;
        $prev_year = $year - 1;

        $labels = [
            0 => __('This Year', 'yay-customer-reviews-woocommerce'),
            -1 => __('Previous Year', 'yay-customer-reviews-woocommerce'),
        ];

        $prev_labels = [
            0 => __('Previous Year', 'yay-customer-reviews-woocommerce'),
            -1 => sprintf(__('%d', 'yay-customer-reviews-woocommerce'), $prev_year),
        ];

        return [
            'label' => $labels[$offset] ?? sprintf(__('%d', 'yay-customer-reviews-woocommerce'), $year),
            'current_start' => "{$year}-01-01",
            'current_end' => $offset === 0 ? $now->format('Y-m-d') : "{$year}-12-31",
            'previous_label' => $prev_labels[$offset] ?? sprintf(__('%d', 'yay-customer-reviews-woocommerce'), $prev_year),
            'previous_start' => "{$prev_year}-01-01",
            'previous_end' => "{$prev_year}-12-31",
        ];
    }

    /**
     * Get month period boundaries
     */
    private function get_month_period(\DateTime $now, int $offset): array {
        $current = (clone $now)->modify("{$offset} months");
        $previous = (clone $current)->modify('-1 month');

        $labels = [
            0 => __('This Month', 'yay-customer-reviews-woocommerce'),
            -1 => __('Previous Month', 'yay-customer-reviews-woocommerce'),
        ];

        return [
            'label' => $labels[$offset] ?? $current->format('M Y'),
            'current_start' => $current->format('Y-m-01'),
            'current_end' => $offset === 0 ? $now->format('Y-m-d') : $current->format('Y-m-t'),
            'previous_label' => $offset === 0
                ? __('Previous Month', 'yay-customer-reviews-woocommerce')
                : $previous->format('M Y'),
            'previous_start' => $previous->format('Y-m-01'),
            'previous_end' => $previous->format('Y-m-t'),
        ];
    }

    /**
     * Get week period boundaries
     */
    private function get_week_period(\DateTime $now, int $offset): array {
        $day_of_week = (int) $now->format('N') - 1;
        $week_start = (clone $now)->modify("-{$day_of_week} days")->modify("{$offset} weeks");
        $week_end = (clone $week_start)->modify('+6 days');
        $prev_week_start = (clone $week_start)->modify('-7 days');
        $prev_week_end = (clone $week_start)->modify('-1 day');

        $labels = [
            0 => __('This Week', 'yay-customer-reviews-woocommerce'),
            -1 => __('Previous Week', 'yay-customer-reviews-woocommerce'),
        ];

        return [
            'label' => $labels[$offset] ?? $week_start->format('M j') . ' - ' . $week_end->format('M j'),
            'current_start' => $week_start->format('Y-m-d'),
            'current_end' => $offset === 0 ? $now->format('Y-m-d') : $week_end->format('Y-m-d'),
            'previous_label' => $offset === 0
                ? __('Previous Week', 'yay-customer-reviews-woocommerce')
                : $prev_week_start->format('M j') . ' - ' . $prev_week_end->format('M j'),
            'previous_start' => $prev_week_start->format('Y-m-d'),
            'previous_end' => $prev_week_end->format('Y-m-d'),
        ];
    }

    /**
     * Get approved review count for a date range
     */
    private function get_approved_review_count(string $start_date, string $end_date): int {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->comments}
            WHERE comment_type = 'review'
            AND comment_approved = '1'
            AND comment_date >= %s
            AND comment_date <= %s",
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ));
    }

    /**
     * Convert optional Y-m-d filter dates to inclusive datetime bounds.
     * Defaults to the full MySQL DATETIME range so queries can bind both
     * placeholders unconditionally and stay fully static/prepared.
     *
     * @return array{0: string, 1: string} [start, end] datetime strings
     */
    private function date_bounds(?string $start_date, ?string $end_date): array {
        return [
            $start_date ? $start_date . ' 00:00:00' : '1000-01-01 00:00:00',
            $end_date ? $end_date . ' 23:59:59' : '9999-12-31 23:59:59',
        ];
    }

    /**
     * Get review counts by status
     *
     * @param string|null $start_date Start date (Y-m-d format)
     * @param string|null $end_date End date (Y-m-d format)
     */
    private function get_review_counts_by_status(?string $start_date = null, ?string $end_date = null): array {
        global $wpdb;

        list($start, $end) = $this->date_bounds($start_date, $end_date);

        // Get counts for each status
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT
                comment_approved,
                COUNT(*) as count
            FROM {$wpdb->comments}
            WHERE comment_type = 'review'
            AND comment_date >= %s
            AND comment_date <= %s
            GROUP BY comment_approved",
            $start,
            $end
        ), ARRAY_A);

        $counts = [
            'approved' => 0,
            'pending' => 0,
            'spam' => 0,
            'trash' => 0,
            'total' => 0,
        ];

        foreach ($results as $row) {
            $status = $row['comment_approved'];
            $count = (int) $row['count'];

            if ($status === '1') {
                $counts['approved'] = $count;
            } elseif ($status === '0') {
                $counts['pending'] = $count;
            } elseif ($status === 'spam') {
                $counts['spam'] = $count;
            } elseif ($status === 'trash') {
                $counts['trash'] = $count;
            }

            $counts['total'] += $count;
        }

        return $counts;
    }

    /**
     * Get recent reviews for dashboard
     *
     * @param int $limit Number of reviews to return
     * @param string|null $start_date Start date (Y-m-d format)
     * @param string|null $end_date End date (Y-m-d format)
     */
    private function get_recent_reviews(int $limit = 5, ?string $start_date = null, ?string $end_date = null): array {
        global $wpdb;

        list($start, $end) = $this->date_bounds($start_date, $end_date);

        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT
                c.comment_ID as id,
                c.comment_post_ID as product_id,
                c.comment_author as author,
                c.comment_content as content,
                c.comment_date_gmt as date,
                c.comment_approved as approved,
                cm.meta_value as rating
            FROM {$wpdb->comments} c
            LEFT JOIN {$wpdb->commentmeta} cm ON c.comment_ID = cm.comment_id AND cm.meta_key = 'rating'
            WHERE c.comment_type = 'review'
            AND c.comment_parent = 0
            AND c.comment_date >= %s
            AND c.comment_date <= %s
            AND c.comment_approved <> 'trash' AND c.comment_approved <> 'spam'
            ORDER BY c.comment_date_gmt DESC
            LIMIT %d",
            $start,
            $end,
            $limit
        ), ARRAY_A);

        // Preload products to prevent N+1 queries
        $product_ids = array_column($results, 'product_id');
        $this->preload_products($product_ids);

        $reviews = [];
        foreach ($results as $row) {
            $product = wc_get_product($row['product_id']); // Uses preloaded cache

            // Map approval status
            $status = 'pending';
            if ($row['approved'] === '1') {
                $status = 'approved';
            } elseif ($row['approved'] === 'spam') {
                $status = 'spam';
            }

            $reviews[] = [
                'id' => (int) $row['id'],
                'productName' => $product ? $product->get_name() : __('Unknown Product', 'yay-customer-reviews-woocommerce'),
                'productId' => (int) $row['product_id'],
                'productImage' => $product ? (get_the_post_thumbnail_url($row['product_id'], 'thumbnail') ?: null) : null,
                'productUrl' => $product ? get_permalink($row['product_id']) : null,
                'rating' => (int) ($row['rating'] ?? 5),
                'author' => $row['author'],
                'content' => $this->format_dashboard_review_content($row['content']),
                'date' => gmdate('c', strtotime($row['date'])),
                'status' => $status,
            ];
        }

        return $reviews;
    }

    /**
     * Format a recent-review's content for the dashboard list.
     *
     * Free tier: plain trimmed text (no nugget-selection UI to support).
     * Premium: full content, comment-safe HTML kept (not stripped) —
     * collapsed row truncates via CSS; the expanded nugget-selection view
     * needs the untrimmed markup, and textContent of it still matches
     * NuggetService::normalize_plaintext() for offset parity.
     */
    private function format_dashboard_review_content(string $content): string {
        return wp_trim_words($content, 20);
    }

    /**
     * Get dashboard overview statistics
     */
    public function get_overview(): array {
        return [
            'reviews' => $this->get_review_overview(),
            'emails' => $this->get_email_overview(),
            'rewards' => $this->get_reward_overview(),
            'media' => $this->get_media_overview(),
            'location' => $this->get_location_overview(),
        ];
    }

    /**
     * Get review overview stats
     *
     * @param string|null $start_date Start date (Y-m-d format)
     * @param string|null $end_date End date (Y-m-d format)
     */
    public function get_review_overview(?string $start_date = null, ?string $end_date = null): array {
        $cache_key = Cache::key('review_overview', $start_date ?? 'all', $end_date ?? 'now');

        return Cache::remember($cache_key, function() use ($start_date, $end_date) {
            return $this->build_review_overview($start_date, $end_date);
        }, 1800);
    }

    /**
     * Build review overview stats (internal, uncached)
     */
    private function build_review_overview(?string $start_date, ?string $end_date): array {
        global $wpdb;

        list($start, $end) = $this->date_bounds($start_date, $end_date);

        // Total reviews (filtered)
        $total = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->comments}
            WHERE comment_type = 'review' AND comment_approved = '1'
            AND comment_date >= %s
            AND comment_date <= %s",
            $start,
            $end
        ));

        // Average rating (filtered)
        $avg_rating = $wpdb->get_var($wpdb->prepare(
            "SELECT AVG(CAST(meta_value AS DECIMAL(2,1)))
            FROM {$wpdb->comments} c
            INNER JOIN {$wpdb->commentmeta} cm ON c.comment_ID = cm.comment_id
            WHERE c.comment_type = 'review'
            AND c.comment_approved = '1'
            AND cm.meta_key = 'rating'
            AND c.comment_date >= %s
            AND c.comment_date <= %s",
            $start,
            $end
        ));

        // Reviews this month (always current month, not affected by filter)
        $this_month = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->comments}
            WHERE comment_type = 'review'
            AND comment_approved = '1'
            AND comment_date >= %s",
            gmdate('Y-m-01 00:00:00')
        ));

        // Reviews last month
        $last_month = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->comments}
            WHERE comment_type = 'review'
            AND comment_approved = '1'
            AND comment_date >= %s
            AND comment_date < %s",
            gmdate('Y-m-01 00:00:00', strtotime('first day of last month')),
            gmdate('Y-m-01 00:00:00')
        ));

        // Pending reviews (not filtered - always show current pending)
        $pending = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->comments}
            WHERE comment_type = 'review' AND comment_approved = '0'"
        );

        // Calculate growth
        $growth = $last_month > 0 ? round(($this_month - $last_month) / $last_month * 100, 1) : 0;

        return [
            'total' => (int) $total,
            'this_month' => (int) $this_month,
            'last_month' => (int) $last_month,
            'growth' => $growth,
            'average_rating' => round((float) $avg_rating, 1),
            'pending' => (int) $pending,
        ];
    }

    /**
     * Get email overview stats
     */
    public function get_email_overview(): array {
        $counts = $this->email_repo->get_counts();

        // Get tracking stats if available
        $tracking = [
            'opened' => 0,
            'clicked' => 0,
            'open_rate' => 0,
            'click_rate' => 0,
        ];

        if ($this->tracking_service) {
            $tracking_stats = $this->tracking_service->get_aggregate_stats();
            $sent = $counts['sent'] ?? 0;

            $tracking['opened'] = $tracking_stats['emails_opened'];
            $tracking['clicked'] = $tracking_stats['emails_clicked'];
            $tracking['open_rate'] = $sent > 0 ? round($tracking_stats['emails_opened'] / $sent * 100, 1) : 0;
            $tracking['click_rate'] = $sent > 0 ? round($tracking_stats['emails_clicked'] / $sent * 100, 1) : 0;
        }

        return array_merge($counts, $tracking);
    }

    /**
     * Get reward overview stats
     */
    public function get_reward_overview(): array {
        if (!$this->reward_repo) {
            return [
                'total' => 0,
                'sent' => 0,
                'used' => 0,
                'expired' => 0,
                'usage_rate' => 0,
                'total_discount_value' => 0,
            ];
        }

        $stats = $this->reward_repo->get_claim_stats();

        // Calculate total discount value
        global $wpdb;
        $total_value = $wpdb->get_var(
            "SELECT SUM(p.post_excerpt)
            FROM {$wpdb->prefix}yayrev_reward_claims rc
            INNER JOIN {$wpdb->posts} p ON rc.coupon_id = p.ID
            WHERE rc.status = 'used'"
        );

        $stats['total_discount_value'] = (float) $total_value ?: 0;

        return $stats;
    }

    /**
     * Get media overview stats (cached)
     */
    public function get_media_overview(): array {
        return Cache::remember('analytics_media_overview', function() {
            return $this->build_media_overview();
        }, 1800);
    }

    /**
     * Build media overview stats (internal, uncached)
     */
    private function build_media_overview(): array {
        global $wpdb;

        // Count reviews with media (efficient SQL COUNT)
        $with_media = $wpdb->get_var(
            "SELECT COUNT(DISTINCT comment_id)
            FROM {$wpdb->commentmeta}
            WHERE meta_key = '" . ReviewMeta::MEDIA_IDS . "'"
        );

        return [
            'total_media' => $with_media,
        ];
    }

    /**
     * Count items in serialized meta arrays (batched for memory efficiency)
     */
    private function count_serialized_media_items(string $meta_key): int {
        global $wpdb;

        $total = 0;
        $offset = 0;
        $batch_size = 500;

        do {
            $meta_values = $wpdb->get_col($wpdb->prepare(
                "SELECT meta_value FROM {$wpdb->commentmeta}
                 WHERE meta_key = %s
                 LIMIT %d OFFSET %d",
                $meta_key,
                $batch_size,
                $offset
            ));

            foreach ($meta_values as $meta) {
                $ids = maybe_unserialize($meta);
                if (is_array($ids)) {
                    $total += count($ids);
                }
            }

            $offset += $batch_size;
        } while (count($meta_values) === $batch_size);

        return $total;
    }

    /**
     * Get rating distribution (cached)
     *
     * @param string|null $start_date Start date (Y-m-d format)
     * @param string|null $end_date End date (Y-m-d format)
     */
    public function get_rating_distribution(?string $start_date = null, ?string $end_date = null): array {
        $cache_key = Cache::key('rating_dist', $start_date ?? 'all', $end_date ?? 'now');

        return Cache::remember($cache_key, function() use ($start_date, $end_date) {
            return $this->build_rating_distribution($start_date, $end_date);
        }, 1800);
    }

    /**
     * Build rating distribution (internal, uncached)
     */
    private function build_rating_distribution(?string $start_date, ?string $end_date): array {
        global $wpdb;

        list($start, $end) = $this->date_bounds($start_date, $end_date);

        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT CAST(cm.meta_value AS UNSIGNED) as rating, COUNT(*) as count
            FROM {$wpdb->comments} c
            INNER JOIN {$wpdb->commentmeta} cm ON c.comment_ID = cm.comment_id
            WHERE c.comment_type = 'review'
            AND c.comment_approved = '1'
            AND cm.meta_key = 'rating'
            AND c.comment_date >= %s
            AND c.comment_date <= %s
            GROUP BY rating
            ORDER BY rating DESC",
            $start,
            $end
        ), ARRAY_A);

        // Initialize all ratings
        $distribution = [
            5 => 0,
            4 => 0,
            3 => 0,
            2 => 0,
            1 => 0,
        ];

        $total = 0;
        foreach ($results as $row) {
            $rating = (int) $row['rating'];
            if ($rating >= 1 && $rating <= 5) {
                $distribution[$rating] = (int) $row['count'];
                $total += (int) $row['count'];
            }
        }

        // Calculate percentages
        $with_percentages = [];
        foreach ($distribution as $rating => $count) {
            $with_percentages[] = [
                'rating' => $rating,
                'count' => $count,
                'percentage' => $total > 0 ? round($count / $total * 100, 1) : 0,
            ];
        }

        return $with_percentages;
    }

    /**
     * Get reviews trend (daily for last N days)
     */
    public function get_reviews_trend(int $days = 30): array {
        global $wpdb;

        $start_date = date('Y-m-d', strtotime("-{$days} days"));

        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT DATE(comment_date) as date, COUNT(*) as count
            FROM {$wpdb->comments}
            WHERE comment_type = 'review'
            AND comment_approved = '1'
            AND comment_date >= %s
            GROUP BY DATE(comment_date)
            ORDER BY date ASC",
            $start_date . ' 00:00:00'
        ), ARRAY_A);

        // Fill in missing dates
        $trend = [];
        $current = strtotime($start_date);
        $today = strtotime('today');

        while ($current <= $today) {
            $date = date('Y-m-d', $current);
            $trend[$date] = 0;
            $current = strtotime('+1 day', $current);
        }

        foreach ($results as $row) {
            $trend[$row['date']] = (int) $row['count'];
        }

        // Convert to array format
        $formatted = [];
        foreach ($trend as $date => $count) {
            $formatted[] = [
                'date' => $date,
                'count' => $count,
            ];
        }

        return $formatted;
    }

    /**
     * Get dashboard products with filter support
     *
     * @param string $filter Filter type: 'recent', 'top_rated', 'low_rated'
     * @param int $limit Number of products to return
     * @param string|null $start_date Start date (Y-m-d format)
     * @param string|null $end_date End date (Y-m-d format)
     */
    public function get_dashboard_products(string $filter = 'recent', int $limit = 5, ?string $start_date = null, ?string $end_date = null): array {
        global $wpdb;

        list($start, $end) = $this->date_bounds($start_date, $end_date);

        switch ($filter) {
            case 'top_rated':
                // Products with highest average rating (min 1 review)
                $results = $wpdb->get_results($wpdb->prepare(
                    "SELECT
                        c.comment_post_ID as product_id,
                        COUNT(*) as review_count,
                        AVG(CAST(cm.meta_value AS DECIMAL(2,1))) as avg_rating,
                        MAX(c.comment_date_gmt) as last_review_date
                    FROM {$wpdb->comments} c
                    INNER JOIN {$wpdb->commentmeta} cm ON c.comment_ID = cm.comment_id
                    WHERE c.comment_type = 'review'
                    AND c.comment_approved = '1'
                    AND cm.meta_key = 'rating'
                    AND c.comment_date >= %s
                    AND c.comment_date <= %s
                    GROUP BY c.comment_post_ID
                    ORDER BY avg_rating DESC, review_count DESC
                    LIMIT %d",
                    $start,
                    $end,
                    $limit
                ), ARRAY_A);
                break;

            case 'low_rated':
                // Products with lowest average rating (min 1 review)
                $results = $wpdb->get_results($wpdb->prepare(
                    "SELECT
                        c.comment_post_ID as product_id,
                        COUNT(*) as review_count,
                        AVG(CAST(cm.meta_value AS DECIMAL(2,1))) as avg_rating,
                        MAX(c.comment_date_gmt) as last_review_date
                    FROM {$wpdb->comments} c
                    INNER JOIN {$wpdb->commentmeta} cm ON c.comment_ID = cm.comment_id
                    WHERE c.comment_type = 'review'
                    AND c.comment_approved = '1'
                    AND cm.meta_key = 'rating'
                    AND c.comment_date >= %s
                    AND c.comment_date <= %s
                    GROUP BY c.comment_post_ID
                    ORDER BY avg_rating ASC, review_count DESC
                    LIMIT %d",
                    $start,
                    $end,
                    $limit
                ), ARRAY_A);
                break;

            case 'recent':
            default:
                // Products with most recent reviews
                $results = $wpdb->get_results($wpdb->prepare(
                    "SELECT
                        c.comment_post_ID as product_id,
                        COUNT(*) as review_count,
                        AVG(CAST(cm.meta_value AS DECIMAL(2,1))) as avg_rating,
                        MAX(c.comment_date_gmt) as last_review_date
                    FROM {$wpdb->comments} c
                    INNER JOIN {$wpdb->commentmeta} cm ON c.comment_ID = cm.comment_id
                    WHERE c.comment_type = 'review'
                    AND c.comment_approved = '1'
                    AND cm.meta_key = 'rating'
                    AND c.comment_date >= %s
                    AND c.comment_date <= %s
                    GROUP BY c.comment_post_ID
                    ORDER BY last_review_date DESC
                    LIMIT %d",
                    $start,
                    $end,
                    $limit
                ), ARRAY_A);
                break;
        }

        // Preload products to prevent N+1 queries
        $product_ids = array_column($results, 'product_id');
        $this->preload_products($product_ids);

        $products = [];
        foreach ($results as $row) {
            $product = wc_get_product($row['product_id']); // Uses preloaded cache
            if (!$product) {
                continue;
            }

            $products[] = [
                'id' => (int) $row['product_id'],
                'name' => $product->get_name(),
                'image' => wp_get_attachment_image_url($product->get_image_id(), 'thumbnail') ?: '',
                'permalink' => $product->get_permalink(),
                'reviewCount' => (int) $row['review_count'],
                'averageRating' => round((float) $row['avg_rating'], 1),
                'lastReviewDate' => gmdate('c', strtotime($row['last_review_date'])),
            ];
        }

        return $products;
    }

    /**
     * Get top reviewed products
     */
    public function get_top_products(int $limit = 10): array {
        global $wpdb;

        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT
                c.comment_post_ID as product_id,
                COUNT(*) as review_count,
                AVG(CAST(cm.meta_value AS DECIMAL(2,1))) as avg_rating
            FROM {$wpdb->comments} c
            INNER JOIN {$wpdb->commentmeta} cm ON c.comment_ID = cm.comment_id
            WHERE c.comment_type = 'review'
            AND c.comment_approved = '1'
            AND cm.meta_key = 'rating'
            GROUP BY c.comment_post_ID
            ORDER BY review_count DESC
            LIMIT %d",
            $limit
        ), ARRAY_A);

        // Preload products to prevent N+1 queries
        $product_ids = array_column($results, 'product_id');
        $this->preload_products($product_ids);

        $products = [];
        foreach ($results as $row) {
            $product = wc_get_product($row['product_id']); // Uses preloaded cache
            if (!$product) {
                continue;
            }

            $products[] = [
                'id' => (int) $row['product_id'],
                'name' => $product->get_name(),
                'image' => wp_get_attachment_image_url($product->get_image_id(), 'thumbnail'),
                'permalink' => $product->get_permalink(),
                'review_count' => (int) $row['review_count'],
                'average_rating' => round((float) $row['avg_rating'], 1),
            ];
        }

        return $products;
    }

    /**
     * Get top reviewers
     */
    public function get_top_reviewers(int $limit = 10): array {
        global $wpdb;

        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT
                comment_author_email as email,
                comment_author as name,
                COUNT(*) as review_count,
                AVG(CAST(cm.meta_value AS DECIMAL(2,1))) as avg_rating
            FROM {$wpdb->comments} c
            INNER JOIN {$wpdb->commentmeta} cm ON c.comment_ID = cm.comment_id
            WHERE c.comment_type = 'review'
            AND c.comment_approved = '1'
            AND cm.meta_key = 'rating'
            AND c.comment_author_email != ''
            GROUP BY c.comment_author_email
            ORDER BY review_count DESC
            LIMIT %d",
            $limit
        ), ARRAY_A);

        $reviewers = [];
        foreach ($results as $row) {
            $reviewers[] = [
                'email' => $row['email'],
                'name' => $row['name'],
                'avatar' => get_avatar_url($row['email'], ['size' => 48]),
                'review_count' => (int) $row['review_count'],
                'average_rating' => round((float) $row['avg_rating'], 1),
            ];
        }

        return $reviewers;
    }

    /**
     * Get location overview stats
     */
    public function get_location_overview(): array {
        global $wpdb;

        // Count reviews with location data
        $total_with_location = $wpdb->get_var(
            "SELECT COUNT(DISTINCT comment_id)
            FROM {$wpdb->commentmeta}
            WHERE meta_key = '_yayrev_country_code'
            AND meta_value != ''"
        );

        // Get top 5 countries
        $top_countries = $this->get_reviews_by_country(5);

        return [
            'total_with_location' => (int) $total_with_location,
            'top_countries' => $top_countries,
        ];
    }

    /**
     * Get reviews aggregated by country
     *
     * @param int $limit Max countries to return (0 = all)
     * @return array Array of ['country_code' => 'US', 'country_name' => 'United States', 'count' => 150]
     */
    public function get_reviews_by_country(int $limit = 0): array {
        global $wpdb;

        // 0 means "all countries": bind a max row count so LIMIT is always a prepared placeholder
        $row_limit = $limit > 0 ? $limit : PHP_INT_MAX;

        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT
                cm1.meta_value as country_code,
                cm2.meta_value as country_name,
                COUNT(*) as count
            FROM {$wpdb->commentmeta} cm1
            INNER JOIN {$wpdb->comments} c ON cm1.comment_id = c.comment_ID
            LEFT JOIN {$wpdb->commentmeta} cm2 ON cm1.comment_id = cm2.comment_id AND cm2.meta_key = '_yayrev_country_name'
            WHERE cm1.meta_key = '_yayrev_country_code'
            AND cm1.meta_value != ''
            AND c.comment_type = 'review'
            AND c.comment_approved = '1'
            GROUP BY cm1.meta_value
            ORDER BY count DESC
            LIMIT %d",
            $row_limit
        ), ARRAY_A);

        $countries = [];
        foreach ($results as $row) {
            $countries[] = [
                'country_code' => $row['country_code'],
                'country_name' => $row['country_name'] ?: $row['country_code'],
                'count' => (int) $row['count'],
            ];
        }

        return $countries;
    }

    /**
     * Get country distribution with percentages
     */
    public function get_country_distribution(): array {
        $countries = $this->get_reviews_by_country();

        $total = array_sum(array_column($countries, 'count'));

        foreach ($countries as &$country) {
            $country['percentage'] = $total > 0 ? round($country['count'] / $total * 100, 1) : 0;
        }

        return $countries;
    }

    /**
     * Get verified vs non-verified breakdown
     */
    public function get_verified_breakdown(): array {
        global $wpdb;

        $verified = $wpdb->get_var(
            "SELECT COUNT(*)
            FROM {$wpdb->comments} c
            INNER JOIN {$wpdb->commentmeta} cm ON c.comment_ID = cm.comment_id
            WHERE c.comment_type = 'review'
            AND c.comment_approved = '1'
            AND cm.meta_key = 'verified'
            AND cm.meta_value = '1'"
        );

        $total = $wpdb->get_var(
            "SELECT COUNT(*)
            FROM {$wpdb->comments}
            WHERE comment_type = 'review'
            AND comment_approved = '1'"
        );

        $non_verified = $total - $verified;

        return [
            'verified' => (int) $verified,
            'non_verified' => (int) $non_verified,
            'total' => (int) $total,
            'verified_percentage' => $total > 0 ? round($verified / $total * 100, 1) : 0,
        ];
    }

    /**
     * Get monthly comparison
     */
    public function get_monthly_comparison(): array {
        global $wpdb;

        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $start = date('Y-m-01', strtotime("-{$i} months"));
            $end = date('Y-m-t', strtotime("-{$i} months"));
            $label = date('M Y', strtotime("-{$i} months"));

            $count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*)
                FROM {$wpdb->comments}
                WHERE comment_type = 'review'
                AND comment_approved = '1'
                AND comment_date >= %s
                AND comment_date <= %s",
                $start . ' 00:00:00',
                $end . ' 23:59:59'
            ));

            $months[] = [
                'month' => $label,
                'start' => $start,
                'end' => $end,
                'count' => (int) $count,
            ];
        }

        return $months;
    }

    /**
     * Get products needing reviews (low review count)
     */
    public function get_products_needing_reviews(int $limit = 10, int $min_sales = 5): array {
        global $wpdb;

        // Get products with sales but few reviews
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT
                p.ID as product_id,
                COALESCE(review_counts.count, 0) as review_count,
                COALESCE(sales.total, 0) as sales_count
            FROM {$wpdb->posts} p
            LEFT JOIN (
                SELECT comment_post_ID, COUNT(*) as count
                FROM {$wpdb->comments}
                WHERE comment_type = 'review' AND comment_approved = '1'
                GROUP BY comment_post_ID
            ) review_counts ON p.ID = review_counts.comment_post_ID
            LEFT JOIN (
                SELECT oi.product_id, SUM(oi.qty) as total
                FROM {$wpdb->prefix}wc_order_product_lookup oi
                GROUP BY oi.product_id
            ) sales ON p.ID = sales.product_id
            WHERE p.post_type = 'product'
            AND p.post_status = 'publish'
            AND COALESCE(sales.total, 0) >= %d
            ORDER BY (COALESCE(sales.total, 0) / (COALESCE(review_counts.count, 0) + 1)) DESC
            LIMIT %d",
            $min_sales,
            $limit
        ), ARRAY_A);

        // Preload products to prevent N+1 queries
        $product_ids = array_column($results, 'product_id');
        $this->preload_products($product_ids);

        $products = [];
        foreach ($results as $row) {
            $product = wc_get_product($row['product_id']); // Uses preloaded cache
            if (!$product) {
                continue;
            }

            $products[] = [
                'id' => (int) $row['product_id'],
                'name' => $product->get_name(),
                'image' => wp_get_attachment_image_url($product->get_image_id(), 'thumbnail'),
                'permalink' => $product->get_permalink(),
                'review_count' => (int) $row['review_count'],
                'sales_count' => (int) $row['sales_count'],
                'review_rate' => $row['sales_count'] > 0
                    ? round($row['review_count'] / $row['sales_count'] * 100, 1)
                    : 0,
            ];
        }

        return $products;
    }

    /**
     * Get email funnel data
     */
    public function get_email_funnel(): array {
        $counts = $this->email_repo->get_counts();
        $total_scheduled = ($counts['pending'] ?? 0) + ($counts['scheduled'] ?? 0) + ($counts['sent'] ?? 0);

        $tracking = [
            'opened' => 0,
            'clicked' => 0,
        ];

        if ($this->tracking_service) {
            $tracking_stats = $this->tracking_service->get_aggregate_stats();
            $tracking['opened'] = $tracking_stats['emails_opened'];
            $tracking['clicked'] = $tracking_stats['emails_clicked'];
        }

        // Get reviews from email clicks (reviews with yayrev_order param)
        global $wpdb;
        $reviews_from_emails = $wpdb->get_var(
            "SELECT COUNT(DISTINCT comment_id)
            FROM {$wpdb->commentmeta}
            WHERE meta_key = '_yayrev_from_email'
            AND meta_value = '1'"
        );

        return [
            'scheduled' => $total_scheduled,
            'sent' => $counts['sent'] ?? 0,
            'opened' => $tracking['opened'],
            'clicked' => $tracking['clicked'],
            'converted' => (int) $reviews_from_emails,
            'funnel' => [
                [
                    'stage' => __('Sent', 'yay-customer-reviews-woocommerce'),
                    'count' => $counts['sent'] ?? 0,
                    'percentage' => 100,
                ],
                [
                    'stage' => __('Opened', 'yay-customer-reviews-woocommerce'),
                    'count' => $tracking['opened'],
                    'percentage' => ($counts['sent'] ?? 0) > 0
                        ? round($tracking['opened'] / $counts['sent'] * 100, 1)
                        : 0,
                ],
                [
                    'stage' => __('Clicked', 'yay-customer-reviews-woocommerce'),
                    'count' => $tracking['clicked'],
                    'percentage' => ($counts['sent'] ?? 0) > 0
                        ? round($tracking['clicked'] / $counts['sent'] * 100, 1)
                        : 0,
                ],
                [
                    'stage' => __('Reviewed', 'yay-customer-reviews-woocommerce'),
                    'count' => (int) $reviews_from_emails,
                    'percentage' => ($counts['sent'] ?? 0) > 0
                        ? round($reviews_from_emails / $counts['sent'] * 100, 1)
                        : 0,
                ],
            ],
        ];
    }

    /**
     * Get reward performance
     */
    public function get_reward_performance(): array {
        if (!$this->reward_repo) {
            return [
                'stats' => [
                    'total' => 0,
                    'sent' => 0,
                    'used' => 0,
                    'expired' => 0,
                    'usage_rate' => 0,
                ],
                'trend' => [],
            ];
        }

        $stats = $this->reward_repo->get_claim_stats();

        global $wpdb;

        // Get reward claims over time
        $claims_trend = $wpdb->get_results(
            "SELECT DATE(created_at) as date, COUNT(*) as count
            FROM {$wpdb->prefix}yayrev_reward_claims
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY DATE(created_at)
            ORDER BY date ASC",
            ARRAY_A
        );

        // Fill missing dates
        $trend = [];
        $start = strtotime('-30 days');
        $today = strtotime('today');

        while ($start <= $today) {
            $date = date('Y-m-d', $start);
            $trend[$date] = 0;
            $start = strtotime('+1 day', $start);
        }

        foreach ($claims_trend as $row) {
            $trend[$row['date']] = (int) $row['count'];
        }

        $formatted_trend = [];
        foreach ($trend as $date => $count) {
            $formatted_trend[] = ['date' => $date, 'count' => $count];
        }

        return [
            'stats' => $stats,
            'trend' => $formatted_trend,
        ];
    }

    /**
     * Export analytics data
     */
    public function export_data(string $type, array $params = []): array {
        switch ($type) {
            case 'reviews':
                return $this->export_reviews($params);
            case 'products':
                return $this->export_products($params);
            default:
                return [];
        }
    }

    /**
     * Export reviews data
     */
    private function export_reviews(array $params): array {
        global $wpdb;

        $start_date = $params['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
        $end_date = $params['end_date'] ?? date('Y-m-d');

        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT
                c.comment_ID,
                c.comment_post_ID,
                c.comment_author,
                c.comment_author_email,
                c.comment_date,
                c.comment_content,
                cm.meta_value as rating
            FROM {$wpdb->comments} c
            LEFT JOIN {$wpdb->commentmeta} cm ON c.comment_ID = cm.comment_id AND cm.meta_key = 'rating'
            WHERE c.comment_type = 'review'
            AND c.comment_approved = '1'
            AND c.comment_date >= %s
            AND c.comment_date <= %s
            ORDER BY c.comment_date DESC",
            $start_date . ' 00:00:00',
            $end_date . ' 23:59:59'
        ), ARRAY_A);

        // Preload products to prevent N+1 queries
        $product_ids = array_column($results, 'comment_post_ID');
        $this->preload_products($product_ids);

        $export = [];
        foreach ($results as $row) {
            $product = wc_get_product($row['comment_post_ID']); // Uses preloaded cache
            $export[] = [
                'review_id' => $row['comment_ID'],
                'product_id' => $row['comment_post_ID'],
                'product_name' => $product ? $product->get_name() : '',
                'author' => $row['comment_author'],
                'email' => $row['comment_author_email'],
                'date' => $row['comment_date'],
                'rating' => $row['rating'],
                'content' => $row['comment_content'],
            ];
        }

        return $export;
    }

    /**
     * Export products data
     */
    private function export_products(array $params): array {
        global $wpdb;

        $results = $wpdb->get_results(
            "SELECT
                c.comment_post_ID as product_id,
                COUNT(*) as review_count,
                AVG(CAST(cm.meta_value AS DECIMAL(2,1))) as avg_rating,
                SUM(CASE WHEN cm.meta_value = '5' THEN 1 ELSE 0 END) as five_star,
                SUM(CASE WHEN cm.meta_value = '4' THEN 1 ELSE 0 END) as four_star,
                SUM(CASE WHEN cm.meta_value = '3' THEN 1 ELSE 0 END) as three_star,
                SUM(CASE WHEN cm.meta_value = '2' THEN 1 ELSE 0 END) as two_star,
                SUM(CASE WHEN cm.meta_value = '1' THEN 1 ELSE 0 END) as one_star
            FROM {$wpdb->comments} c
            INNER JOIN {$wpdb->commentmeta} cm ON c.comment_ID = cm.comment_id
            WHERE c.comment_type = 'review'
            AND c.comment_approved = '1'
            AND cm.meta_key = 'rating'
            GROUP BY c.comment_post_ID
            ORDER BY review_count DESC",
            ARRAY_A
        );

        // Preload products to prevent N+1 queries
        $product_ids = array_column($results, 'product_id');
        $this->preload_products($product_ids);

        $export = [];
        foreach ($results as $row) {
            $product = wc_get_product($row['product_id']); // Uses preloaded cache
            if (!$product) {
                continue;
            }

            $export[] = [
                'product_id' => $row['product_id'],
                'product_name' => $product->get_name(),
                'sku' => $product->get_sku(),
                'review_count' => (int) $row['review_count'],
                'average_rating' => round((float) $row['avg_rating'], 2),
                'five_star' => (int) $row['five_star'],
                'four_star' => (int) $row['four_star'],
                'three_star' => (int) $row['three_star'],
                'two_star' => (int) $row['two_star'],
                'one_star' => (int) $row['one_star'],
            ];
        }

        return $export;
    }
}
