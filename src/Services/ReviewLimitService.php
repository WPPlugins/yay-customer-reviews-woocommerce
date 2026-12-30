<?php
namespace YayRev\Services;

use YayRev\Contracts\SettingsInterface;
use YayRev\Models\ReviewMeta;
use WP_Error;

defined('ABSPATH') || exit;

/**
 * ReviewLimitService - How many product reviews a customer may leave.
 *
 * Reads general.single_review (on/off), general.review_limit_by
 * ('customer' or 'purchase') and general.purchase_unit ('order' or 'item').
 */
class ReviewLimitService {
    public const MODE_NONE     = 'none';
    public const MODE_CUSTOMER = 'customer';
    public const MODE_PURCHASE = 'purchase';

    public const UNIT_ORDER = 'order';
    public const UNIT_ITEM  = 'item';
    public const UNIT_VARIATION = 'variation';

    public const REPEAT_NEVER = 'never';
    public const REPEAT_AFTER = 'after';
    public const REPEAT_EVERY = 'every';

    private SettingsInterface $settings;
    private PurchaseQueryService $query_service;

    public function __construct(SettingsInterface $settings, PurchaseQueryService $query_service) {
        $this->settings = $settings;
        $this->query_service = $query_service;
    }

    /**
     * The active limit: none, one per customer, or one per purchase.
     */
    public function mode(): string {
        if (!$this->settings->get('general.single_review', false)) {
            return self::MODE_NONE;
        }

        return $this->settings->get('general.review_limit_by', self::MODE_CUSTOMER) === self::MODE_PURCHASE
            ? self::MODE_PURCHASE
            : self::MODE_CUSTOMER;
    }

    public function is_per_purchase(): bool {
        return $this->mode() === self::MODE_PURCHASE;
    }

    public function purchase_unit(): string {
        return $this->settings->get('general.purchase_unit', self::UNIT_ORDER) === self::UNIT_ITEM ? self::UNIT_ITEM : self::UNIT_ORDER;
    }

    /**
     * What one purchase is under the active limit: each option ever bought (one per customer),
     * the purchase setting (one per purchase), or the request email's lines (no limit).
     */
    public function effective_unit(): string {
        return self::effective_unit_for([
            'general' => [
                'single_review'   => $this->settings->get('general.single_review', false),
                'review_limit_by' => $this->settings->get('general.review_limit_by', self::MODE_CUSTOMER),
                'purchase_unit'   => $this->settings->get('general.purchase_unit', self::UNIT_ORDER),
            ],
            'email'   => ['variation_lines' => $this->settings->get('email.variation_lines', 'product')],
        ]);
    }

    /**
     * @param mixed $settings The saved settings option.
     */
    public static function effective_unit_for($settings): string {
        $general = is_array($settings) && is_array($settings['general'] ?? null) ? $settings['general'] : [];
        if (empty($general['single_review'])) {
            return ($settings['email']['variation_lines'] ?? 'product') === 'item' ? self::UNIT_ITEM : self::UNIT_ORDER;
        }
        if (($general['review_limit_by'] ?? self::MODE_CUSTOMER) === self::MODE_PURCHASE) {
            return ($general['purchase_unit'] ?? self::UNIT_ORDER) === self::UNIT_ITEM ? self::UNIT_ITEM : self::UNIT_ORDER;
        }

        return self::UNIT_VARIATION;
    }

    /**
     * Request email lines for variable products, 'product' or 'item'; locked by the limit unless there is none.
     */
    public function variation_lines(): string {
        $mode = $this->mode();
        if ($mode === self::MODE_CUSTOMER) {
            return 'item';
        }
        if ($mode === self::MODE_PURCHASE) {
            return $this->purchase_unit() === self::UNIT_ITEM ? 'item' : 'product';
        }

        return $this->settings->get('email.variation_lines', 'product') === 'item' ? 'item' : 'product';
    }

    public function asks_purchased_option(): bool {
        return $this->is_per_purchase() || (bool) $this->settings->get('general.ask_purchased_option', true);
    }

    /**
     * When a customer who reviewed a product from an earlier purchase is asked again.
     * One per customer never asks again; unset follows the limit: every purchase under one-per-purchase, otherwise never.
     */
    public function repeat_purchase_mode(): string {
        if ($this->mode() === self::MODE_CUSTOMER) {
            return self::REPEAT_NEVER;
        }

        $mode = (string) $this->settings->get('email.repeat_purchase', '');
        if (in_array($mode, [self::REPEAT_NEVER, self::REPEAT_AFTER, self::REPEAT_EVERY], true)) {
            return $mode;
        }

        return $this->is_per_purchase() ? self::REPEAT_EVERY : self::REPEAT_NEVER;
    }

    /**
     * Under no limit with ask every time, extra reviews don't use up later purchases.
     */
    public function untied_reviews_cover_purchases(): bool {
        return !($this->mode() === self::MODE_NONE && $this->repeat_purchase_mode() === self::REPEAT_EVERY);
    }

    public function repeat_purchase_months(): int {
        return max(1, (int) $this->settings->get('email.repeat_purchase_months', 12));
    }

    /**
     * Order statuses that count as a purchase.
     *
     * @return string[]
     */
    public function eligible_statuses(int $product_id, int $user_id): array {
        /**
         * Filters the order statuses that count as a purchase for review limits,
         * reminders, the order review status, the purchase dropdown, the My Account
         * Review button and one-click star links. An item refunded in full never
         * counts. Fired from ReviewLimitService::eligible_statuses().
         *
         * @param string[] $statuses   Order statuses, without the wc- prefix. Default: completed.
         * @param int      $product_id Product being reviewed (the parent of a variable product).
         * @param int      $user_id    Reviewer's user ID, or 0 for a guest.
         */
        $statuses = (array) apply_filters('yayrev_review_limit_order_statuses', ['completed'], $product_id, $user_id);

        return array_values(array_unique(array_map(static function ($status) {
            $status = (string) $status;
            return strpos($status, 'wc-') === 0 ? substr($status, 3) : $status;
        }, $statuses)));
    }

    /**
     * The reviewer's product reviews (approved and pending), newest first, by user ID and by email.
     *
     * @return \WP_Comment[]
     */
    public function get_reviewer_reviews(int $product_id, int $user_id, string $email): array {
        if ($product_id <= 0 || ($user_id <= 0 && $email === '')) {
            return [];
        }

        $args = [
            'post_id' => $product_id,
            'type'    => 'review',
            'status'  => 'all',
            'parent'  => 0,
            'orderby' => 'comment_date_gmt',
            'order'   => 'DESC',
        ];

        $reviews = [];
        if ($user_id > 0) {
            foreach ((array) get_comments($args + ['user_id' => $user_id]) as $review) {
                $reviews[(int) $review->comment_ID] = $review;
            }
        }
        if ($email !== '') {
            foreach ((array) get_comments($args + ['author_email' => $email]) as $review) {
                $reviews[(int) $review->comment_ID] = $review;
            }
        }

        uasort($reviews, static function ($a, $b) {
            return strcmp((string) $b->comment_date_gmt, (string) $a->comment_date_gmt);
        });

        return array_values($reviews);
    }

    /**
     * The customer's purchases of a product, oldest first: one per order, one per
     * order line under the 'item' unit, or one per option across orders under 'variation'.
     *
     * @return array<int, array{order_id: int, order_ids: int[], item_ids: int[], variation_id: int, date: string}>
     */
    public function get_purchase_units(int $product_id, int $user_id, string $email, ?string $unit = null): array {
        $unit  = $unit ?? $this->effective_unit();
        $items = $this->query_service->fetch_customer_product_items($user_id, $email, $product_id, $this->eligible_statuses($product_id, $user_id));

        $units = [];
        foreach ($items as $item) {
            if ($unit === self::UNIT_ITEM) {
                $key = 'i' . $item['order_item_id'];
            } elseif ($unit === self::UNIT_VARIATION) {
                $key = 'v' . $item['variation_id'];
            } else {
                $key = 'o' . $item['order_id'];
            }
            if (!isset($units[$key])) {
                $units[$key] = [
                    'order_id' => $item['order_id'],
                    'order_ids' => [],
                    'item_ids' => [],
                    'variation_id' => $item['variation_id'],
                    'date' => $item['date'],
                ];
            }
            if (!in_array($item['order_id'], $units[$key]['order_ids'], true)) {
                $units[$key]['order_ids'][] = $item['order_id'];
            }
            if (!in_array($item['order_item_id'], $units[$key]['item_ids'], true)) {
                $units[$key]['item_ids'][] = $item['order_item_id'];
            }
        }

        return array_values($units);
    }

    /**
     * @param array<int, array{order_id: int, order_ids?: int[]}> $units
     * @return array<int, array{order_id: int, order_ids?: int[]}>
     */
    public function units_in_order(array $units, int $order_id): array {
        return array_values(array_filter($units, static function ($purchase) use ($order_id) {
            return in_array($order_id, $purchase['order_ids'] ?? [$purchase['order_id']], true);
        }));
    }

    /**
     * Purchases of the product that still have no review. A review tied to an order
     * item (or, per order, to the order) covers that purchase; each other review,
     * untied or tied to a purchase that no longer counts, covers the oldest purchase left,
     * unless $untied_cover is false.
     *
     * @return array<int, array{order_id: int, item_ids: int[], variation_id: int, date: string}>
     */
    public function unreviewed_units(int $product_id, int $user_id, string $email, ?string $unit = null, int $ignore_review_id = 0, bool $untied_cover = true): array {
        $unit    = $unit ?? $this->effective_unit();
        $reviews = array_filter(
            $this->get_reviewer_reviews($product_id, $user_id, $email),
            static function ($review) use ($ignore_review_id) {
                return (int) $review->comment_ID !== $ignore_review_id;
            }
        );

        return $this->uncovered_units($this->get_purchase_units($product_id, $user_id, $email, $unit), $reviews, $unit, $untied_cover);
    }

    /**
     * @param array<int, array{order_id: int, item_ids: int[], variation_id: int, date: string}> $units
     * @param \WP_Comment[] $reviews
     * @return array<int, array{order_id: int, item_ids: int[], variation_id: int, date: string}>
     */
    private function uncovered_units(array $units, array $reviews, string $unit, bool $untied_cover = true): array {
        if (empty($units)) {
            return [];
        }

        $by_item = $unit === self::UNIT_ITEM || $unit === self::UNIT_VARIATION;
        $keys    = [];
        foreach ($units as $index => $purchase) {
            foreach ($by_item ? $purchase['item_ids'] : [$purchase['order_id']] as $key) {
                $keys[$key] = $index;
            }
        }

        $covered = [];
        $untied  = 0;
        foreach ($reviews as $review) {
            $meta     = ReviewMeta::for_review((int) $review->comment_ID);
            $order_id = (int) $meta->get(ReviewMeta::PURCHASE_ORDER_ID, 0);
            $key      = $by_item ? (int) $meta->get(ReviewMeta::PURCHASE_ORDER_ITEM_ID, 0) : $order_id;
            if ($key > 0 && isset($keys[$key])) {
                $covered[$keys[$key]] = true;
                continue;
            }

            $matched = false;
            if ($by_item && $key <= 0 && $order_id > 0) {
                foreach ($units as $index => $purchase) {
                    if (in_array($order_id, $purchase['order_ids'] ?? [$purchase['order_id']], true)) {
                        $covered[$index] = true;
                        $matched         = true;
                    }
                }
            }
            if (!$matched) {
                $untied++;
            }
        }

        $left = [];
        foreach ($units as $index => $purchase) {
            if (!isset($covered[$index])) {
                $left[] = $purchase;
            }
        }

        return $untied_cover ? array_slice($left, min($untied, count($left))) : $left;
    }

    /**
     * Check the limit: one review for each purchase (or, per customer, each option bought).
     *
     * Returns true when there is no limit or the reviewer has a review left (for the
     * picked order item, when given), otherwise a WP_Error coded 'purchase_required'
     * (per purchase only), 'purchase_not_counted' (the picked item isn't a counted
     * purchase) or 'already_reviewed'.
     *
     * @return true|WP_Error
     */
    public function check(int $product_id, int $user_id, string $email, int $order_item_id = 0) {
        $mode = $this->mode();
        if ($mode === self::MODE_NONE || $product_id <= 0) {
            return true;
        }

        $unit        = $this->effective_unit();
        $units       = $this->get_purchase_units($product_id, $user_id, $email, $unit);
        $purchases   = count($units);
        $review_list = $this->get_reviewer_reviews($product_id, $user_id, $email);
        $reviews     = count($review_list);
        $left        = $this->uncovered_units($units, $review_list, $unit);

        $picked_done    = false;
        $picked_counted = true;
        if ($order_item_id > 0) {
            $picked_counted = (bool) array_filter($units, static function ($purchase) use ($order_item_id) {
                return in_array($order_item_id, $purchase['item_ids'], true);
            });
            $picked_done = !array_filter($left, static function ($purchase) use ($order_item_id) {
                return in_array($order_item_id, $purchase['item_ids'], true);
            });
        }

        if ($purchases <= 0 && $mode === self::MODE_PURCHASE) {
            $result = new WP_Error(
                'purchase_required',
                __('Only customers who bought this product can review it.', 'yay-customer-reviews-woocommerce')
            );
        } elseif (!$picked_counted) {
            $result = new WP_Error(
                'purchase_not_counted',
                __('This purchase can\'t be reviewed.', 'yay-customer-reviews-woocommerce')
            );
        } elseif ($mode === self::MODE_CUSTOMER && ($purchases <= 0 ? $reviews > 0 : empty($left) || $picked_done)) {
            $result = new WP_Error(
                'already_reviewed',
                $picked_done
                    ? __('You have already reviewed this option. Use Edit on your review to change it.', 'yay-customer-reviews-woocommerce')
                    : __('You have already reviewed this product. Use Edit on your review to change it.', 'yay-customer-reviews-woocommerce')
            );
        } elseif ($mode === self::MODE_PURCHASE && (empty($left) || $picked_done)) {
            $result = new WP_Error(
                'already_reviewed',
                __('You have already reviewed each of your purchases of this product.', 'yay-customer-reviews-woocommerce')
            );
        } else {
            $result = true;
        }

        /**
         * Filters the result of the review limit check. Fired from
         * ReviewLimitService::check() on submit and when the Pro form widget renders.
         *
         * @param true|WP_Error $result     True when the reviewer has a review left.
         * @param int           $product_id Product being reviewed.
         * @param int           $user_id    Reviewer's user ID, or 0 for a guest.
         * @param string        $email      Reviewer's email, possibly empty.
         * @param int           $purchases  Purchases that count (orders, or order lines per item).
         * @param int           $reviews    Reviews already left (approved and pending), by user ID or email.
         */
        return apply_filters('yayrev_review_limit_check', $result, $product_id, $user_id, $email, $purchases, $reviews);
    }
}
