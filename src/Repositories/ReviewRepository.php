<?php
namespace YayRev\Repositories;

use YayRev\Contracts\RepositoryInterface;
use YayRev\Models\Review;
use YayRev\Models\ReviewMeta;
use YayRev\Support\Cache;

defined('ABSPATH') || exit;

/**
 * ReviewRepository - Data access for reviews
 */
class ReviewRepository implements RepositoryInterface {

    /**
     * Find review by ID
     */
    public function find(int $id): ?Review {
        return Review::find($id);
    }

    /**
     * Get reviews for product
     */
    public function get_for_product(int $product_id, array $args = []): array {
        $defaults = [
            'post_id' => $product_id,
            'type' => 'review',
            'status' => 'approve',
            'orderby' => 'comment_date_gmt',
            'order' => 'DESC',
            'number' => 10,
            'offset' => 0,
        ];

        $args = wp_parse_args($args, $defaults);
        $comments = get_comments($args);

        return array_map(fn($comment) => Review::from_comment($comment), $comments);
    }

    /**
     * Get reviews by user email
     */
    public function get_by_email(string $email, array $args = []): array {
        $defaults = [
            'author_email' => $email,
            'type' => 'review',
            'status' => 'approve',
            'orderby' => 'comment_date_gmt',
            'order' => 'DESC',
        ];

        $args = wp_parse_args($args, $defaults);
        $comments = get_comments($args);

        return array_map(fn($comment) => Review::from_comment($comment), $comments);
    }

    /**
     * Get reviews by user ID
     */
    public function get_by_user(int $user_id, array $args = []): array {
        $defaults = [
            'user_id' => $user_id,
            'type' => 'review',
            'status' => 'approve',
            'orderby' => 'comment_date_gmt',
            'order' => 'DESC',
        ];

        $args = wp_parse_args($args, $defaults);
        $comments = get_comments($args);

        return array_map(fn($comment) => Review::from_comment($comment), $comments);
    }

    /**
     * Check if user has reviewed product
     */
    public function has_reviewed_product(int $product_id, string $email): bool {
        $count = get_comments([
            'post_id' => $product_id,
            'author_email' => $email,
            'type' => 'review',
            'count' => true,
        ]);

        return $count > 0;
    }

    /**
     * Count reviews for product
     */
    public function count_for_product(int $product_id, string $status = 'approve'): int {
        return (int) get_comments([
            'post_id' => $product_id,
            'type' => 'review',
            'status' => $status,
            'count' => true,
        ]);
    }

    /**
     * Get reviews with media for product
     */
    public function get_with_media_for_product(int $product_id, array $args = []): array {
        $reviews = $this->get_for_product($product_id, $args);

        return array_filter($reviews, fn($review) => $review->has_media());
    }

    /**
     * Get reviews with minimum rating
     */
    public function get_with_min_rating(int $product_id, int $min_rating, array $args = []): array {
        $reviews = $this->get_for_product($product_id, $args);

        return array_filter($reviews, fn($review) => $review->get_rating() >= $min_rating);
    }

    /**
     * Get average rating for product (cached)
     */
    public function get_average_rating(int $product_id): float {
        return Cache::remember(
            'avg_rating_' . $product_id,
            function() use ($product_id) {
                global $wpdb;

                $avg = $wpdb->get_var($wpdb->prepare(
                    "SELECT AVG(meta_value) FROM {$wpdb->commentmeta} cm
                     INNER JOIN {$wpdb->comments} c ON cm.comment_id = c.comment_ID
                     WHERE c.comment_post_ID = %d
                     AND c.comment_type = 'review'
                     AND c.comment_approved = '1'
                     AND cm.meta_key = 'rating'",
                    $product_id
                ));

                return $avg ? round((float) $avg, 1) : 0.0;
            },
            3600 // 1 hour cache
        );
    }

    /**
     * Get rating distribution for product (cached)
     */
    public function get_rating_distribution(int $product_id): array {
        return Cache::remember(
            'rating_dist_' . $product_id,
            function() use ($product_id) {
                global $wpdb;

                $results = $wpdb->get_results($wpdb->prepare(
                    "SELECT cm.meta_value as rating, COUNT(*) as count
                     FROM {$wpdb->commentmeta} cm
                     INNER JOIN {$wpdb->comments} c ON cm.comment_id = c.comment_ID
                     WHERE c.comment_post_ID = %d
                     AND c.comment_type = 'review'
                     AND c.comment_approved = '1'
                     AND cm.meta_key = 'rating'
                     GROUP BY cm.meta_value
                     ORDER BY cm.meta_value DESC",
                    $product_id
                ), ARRAY_A);

                $distribution = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];

                foreach ($results as $row) {
                    $rating = (int) $row['rating'];
                    // Accumulate: one level can arrive as several raw values ("5", "5.0", "4.5" → 4)
                    if (isset($distribution[$rating])) {
                        $distribution[$rating] += (int) $row['count'];
                    }
                }

                return $distribution;
            },
            3600 // 1 hour cache
        );
    }

    /**
     * Invalidate rating cache for product
     */
    public function invalidate_rating_cache(int $product_id): void {
        Cache::delete('avg_rating_' . $product_id);
        Cache::delete('rating_dist_' . $product_id);
        }

    /**
     * Save review meta
     */
    public function save_meta(int $review_id, array $data): bool {
        $meta = ReviewMeta::for_review($review_id);

        if (isset($data['title'])) {
            $meta->set_title($data['title']);
        }

        if (isset($data['gdpr_consent'])) {
            $meta->set_gdpr_consent((bool) $data['gdpr_consent']);
        }

        if (isset($data['media_ids'])) {
            $meta->set_media_ids((array) $data['media_ids']);
        }

        return true;
    }

    /**
     * Get recent reviews across all products
     */
    public function get_recent(int $limit = 10, int $offset = 0): array {
        $comments = get_comments([
            'type' => 'review',
            'status' => 'approve',
            'orderby' => 'comment_date_gmt',
            'order' => 'DESC',
            'number' => $limit,
            'offset' => $offset,
        ]);

        return array_map(fn($comment) => Review::from_comment($comment), $comments);
    }
}
