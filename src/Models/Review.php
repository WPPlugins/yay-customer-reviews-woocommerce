<?php
namespace YayRev\Models;

defined('ABSPATH') || exit;

/**
 * Review Model - Wrapper for WC review comment
 */
class Review {
    private int $id;
    private int $product_id;
    private int $user_id;
    private string $author;
    private string $author_email;
    private string $content;
    private int $rating;
    private string $status;
    private string $date;
    private ?ReviewMeta $meta = null;

    /**
     * Product data for widget display
     *
     * @var array|null
     */
    public ?array $product = null;

    /**
     * Store reply comments for widget display (only populated when the caller
     * opts in, e.g. HappyCustomerService::get_reviews(['with_replies' => true]))
     *
     * @var \WP_Comment[]
     */
    public array $replies = [];

    /**
     * Create Review from WP_Comment
     */
    public static function from_comment(\WP_Comment $comment): self {
        $review = new self();
        $review->id = (int) $comment->comment_ID;
        $review->product_id = (int) $comment->comment_post_ID;
        $review->user_id = (int) $comment->user_id;
        $review->author = $comment->comment_author;
        $review->author_email = $comment->comment_author_email;
        $review->content = $comment->comment_content;
        $review->rating = (int) get_comment_meta($comment->comment_ID, 'rating', true);
        $review->status = $comment->comment_approved;
        $review->date = $comment->comment_date_gmt;

        return $review;
    }

    /**
     * Get by ID
     */
    public static function find(int $id): ?self {
        $comment = get_comment($id);

        if (!$comment || $comment->comment_type !== 'review') {
            return null;
        }

        return self::from_comment($comment);
    }

    public function get_id(): int {
        return $this->id;
    }

    public function get_product_id(): int {
        return $this->product_id;
    }

    public function get_user_id(): int {
        return $this->user_id;
    }

    public function get_author(): string {
        return $this->author;
    }

    public function get_author_email(): string {
        return $this->author_email;
    }

    public function get_content(): string {
        return $this->content;
    }

    public function get_rating(): int {
        return $this->rating;
    }

    public function get_status(): string {
        return $this->status;
    }

    public function get_date(): string {
        return $this->date;
    }

    /**
     * Check if verified purchase
     */
    public function is_verified_purchase(): bool {
        return (bool) get_comment_meta($this->id, 'verified', true);
    }

    /**
     * Get YayRev meta
     */
    public function get_meta(): ReviewMeta {
        if ($this->meta === null) {
            $this->meta = ReviewMeta::for_review($this->id);
        }
        return $this->meta;
    }

    /**
     * Get title
     */
    public function get_title(): string {
        return $this->get_meta()->get_title();
    }

    /**
     * Check if has GDPR consent
     */
    public function has_gdpr_consent(): bool {
        return $this->get_meta()->has_gdpr_consent();
    }

    /**
     * Get media IDs
     */
    public function get_media_ids(): array {
        return $this->get_meta()->get_media_ids();
    }

    /**
     * Check if has media
     */
    public function has_media(): bool {
        return !empty($this->get_media_ids());
    }

    /**
     * Check if reward was given
     */
    public function has_reward(): bool {
        return $this->get_meta()->has_reward();
    }

    /**
     * Convert to array
     */
    public function to_array(): array {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'user_id' => $this->user_id,
            'author' => $this->author,
            'author_email' => $this->author_email,
            'content' => $this->content,
            'rating' => $this->rating,
            'status' => $this->status,
            'date' => $this->date,
            'verified_purchase' => $this->is_verified_purchase(),
            'title' => $this->get_title(),
            'has_media' => $this->has_media(),
            'media_ids' => $this->get_media_ids(),
            'has_reward' => $this->has_reward(),
        ];
    }
}
