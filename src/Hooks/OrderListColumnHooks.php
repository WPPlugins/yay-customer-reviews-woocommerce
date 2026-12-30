<?php
namespace YayRev\Hooks;

use YayRev\Services\EmailService;
use YayRev\Services\OrderReviewStatusService;

defined('ABSPATH') || exit;

/**
 * OrderListColumnHooks - "Review Request Last Sent" and "Reviews" columns on the
 * WC Orders list (legacy shop_order post-type list table and HPOS
 * admin.php?page=wc-orders), plus a filter by review status.
 *
 * Via EmailService::get_review_request_last_sent_at() — the same source
 * OrderEditHooks uses for the order-edit-screen line — so both surfaces stay
 * consistent. Combines both the manual reminder button and automated rule
 * sends, with zero new storage. The review status is the order meta
 * OrderReviewStatusService saves.
 */
class OrderListColumnHooks {
    private const COLUMN_KEY        = 'yayrev_review_request_last_sent';
    private const STATUS_COLUMN_KEY = 'yayrev_review_status';
    private const FILTER_PARAM      = 'yayrev_review_status';

    private EmailService $email_service;

    public function __construct(EmailService $email_service) {
        $this->email_service = $email_service;
    }

    public function register(): void {
        // Legacy (post-type) order list.
        add_filter('manage_edit-shop_order_columns', [$this, 'add_column']);
        add_action('manage_shop_order_posts_custom_column', [$this, 'render_column_legacy'], 10, 2);
        add_action('restrict_manage_posts', [$this, 'render_filter_legacy'], 20, 1);
        add_filter('request', [$this, 'filter_query_legacy']);

        // HPOS order list.
        add_filter('manage_woocommerce_page_wc-orders_columns', [$this, 'add_column']);
        add_action('woocommerce_shop_order_list_table_custom_column', [$this, 'render_column_hpos'], 10, 2);
        add_action('woocommerce_order_list_table_restrict_manage_orders', [$this, 'render_filter_hpos'], 20, 1);
        add_filter('woocommerce_order_list_table_prepare_items_query_args', [$this, 'filter_query_hpos']);
    }

    /**
     * Insert the columns right after "Status" when present, otherwise append.
     *
     * @param array<string,string> $columns
     * @return array<string,string>
     */
    public function add_column(array $columns): array {
        $added = [
            self::COLUMN_KEY        => __('Review Request Last Sent', 'yay-customer-reviews-woocommerce'),
            self::STATUS_COLUMN_KEY => __('Reviews', 'yay-customer-reviews-woocommerce'),
        ];

        $new_columns = [];
        foreach ($columns as $key => $label) {
            $new_columns[$key] = $label;
            if ($key === 'order_status') {
                $new_columns += $added;
            }
        }

        return $new_columns + $added;
    }

    public function render_column_legacy(string $column, int $post_id): void {
        $this->render_column($column, $post_id);
    }

    public function render_column_hpos(string $column, \WC_Order $order): void {
        $this->render_column($column, $order);
    }

    public function render_filter_legacy(string $post_type): void {
        if ($post_type === 'shop_order') {
            $this->render_filter();
        }
    }

    public function render_filter_hpos(string $order_type): void {
        if ($order_type === 'shop_order') {
            $this->render_filter();
        }
    }

    /**
     * @param array $query_vars
     * @return array
     */
    public function filter_query_legacy($query_vars) {
        global $typenow;
        if ($typenow !== 'shop_order' || !is_array($query_vars)) {
            return $query_vars;
        }

        return $this->add_status_meta_query($query_vars);
    }

    /**
     * @param array $args
     * @return array
     */
    public function filter_query_hpos($args) {
        return is_array($args) ? $this->add_status_meta_query($args) : $args;
    }

    /**
     * @param int|\WC_Order $order
     */
    private function render_column(string $column, $order): void {
        if ($column === self::COLUMN_KEY) {
            echo $this->format_last_sent($order instanceof \WC_Order ? $order->get_id() : (int) $order); // phpcs:ignore WordPress.Security.EscapeOutput -- built via esc_html() internally
            return;
        }

        if ($column !== self::STATUS_COLUMN_KEY) {
            return;
        }

        $order  = $order instanceof \WC_Order ? $order : wc_get_order((int) $order);
        $status = $order ? (string) $order->get_meta(OrderReviewStatusService::META_KEY) : '';
        $labels = $this->status_labels();
        if (!isset($labels[$status])) {
            echo '—';
            return;
        }

        // WP admin's standard "good"/success green, matching core's own
        // positive-status text color rather than inventing a new one.
        $style = $status === OrderReviewStatusService::ALL ? 'color:#008a20;font-weight:600;' : '';
        echo '<span style="' . esc_attr($style) . '">' . esc_html($labels[$status]) . '</span>';
    }

    private function render_filter(): void {
        $current = $this->current_filter();
        echo '<select name="' . esc_attr(self::FILTER_PARAM) . '">';
        echo '<option value="">' . esc_html__('All review statuses', 'yay-customer-reviews-woocommerce') . '</option>';
        foreach ($this->status_labels() as $value => $label) {
            echo '<option value="' . esc_attr($value) . '"' . selected($current, $value, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
    }

    private function add_status_meta_query(array $args): array {
        $status = $this->current_filter();
        if ($status === '') {
            return $args;
        }

        $meta_query   = isset($args['meta_query']) && is_array($args['meta_query']) ? $args['meta_query'] : [];
        $meta_query[] = [
            'key'   => OrderReviewStatusService::META_KEY,
            'value' => $status,
        ];
        $args['meta_query'] = $meta_query;

        return $args;
    }

    private function current_filter(): string {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter
        $status = isset($_GET[self::FILTER_PARAM]) ? sanitize_key(wp_unslash($_GET[self::FILTER_PARAM])) : '';

        return isset($this->status_labels()[$status]) ? $status : '';
    }

    /**
     * @return array<string,string>
     */
    private function status_labels(): array {
        return [
            OrderReviewStatusService::ALL     => __('All reviewed', 'yay-customer-reviews-woocommerce'),
            OrderReviewStatusService::PARTIAL => __('Partially reviewed', 'yay-customer-reviews-woocommerce'),
            OrderReviewStatusService::NONE    => __('Not reviewed', 'yay-customer-reviews-woocommerce'),
        ];
    }

    /**
     * Single lookup per row (order meta read + indexed queue query).
     * Bounded by the list table's items-per-page (default 20), not total
     * order volume, so this stays cheap without a page-wide batch query.
     *
     * @return string Escaped HTML (plain text).
     */
    private function format_last_sent(int $order_id): string {
        $sent_at = $this->email_service->get_review_request_last_sent_at($order_id);
        if (!empty($sent_at)) {
            return esc_html(date_i18n(
                get_option('date_format') . ' ' . get_option('time_format'),
                strtotime($sent_at)
            ));
        }

        return '—';
    }
}
