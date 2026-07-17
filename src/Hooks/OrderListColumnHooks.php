<?php
namespace YayRev\Hooks;

use YayRev\Services\EmailService;

defined('ABSPATH') || exit;

/**
 * OrderListColumnHooks - "Review Request Last Sent" column on the WC Orders
 * list (legacy shop_order post-type list table and HPOS admin.php?page=wc-orders).
 *
 * Via EmailService::get_review_request_last_sent_at() — the same source
 * OrderEditHooks uses for the order-edit-screen line — so both surfaces stay
 * consistent. Combines both the manual reminder button and automated rule
 * sends, with zero new storage.
 */
class OrderListColumnHooks {
    private const COLUMN_KEY = 'yayrev_review_request_last_sent';

    private EmailService $email_service;

    public function __construct(EmailService $email_service) {
        $this->email_service = $email_service;
    }

    public function register(): void {
        // Legacy (post-type) order list.
        add_filter('manage_edit-shop_order_columns', [$this, 'add_column']);
        add_action('manage_shop_order_posts_custom_column', [$this, 'render_column_legacy'], 10, 2);

        // HPOS order list.
        add_filter('manage_woocommerce_page_wc-orders_columns', [$this, 'add_column']);
        add_action('woocommerce_shop_order_list_table_custom_column', [$this, 'render_column_hpos'], 10, 2);
    }

    /**
     * Insert the column right after "Status" when present, otherwise append.
     *
     * @param array<string,string> $columns
     * @return array<string,string>
     */
    public function add_column(array $columns): array {
        $new_columns = [];
        foreach ($columns as $key => $label) {
            $new_columns[$key] = $label;
            if ($key === 'order_status') {
                $new_columns[self::COLUMN_KEY] = __('Review Request Last Sent', 'yay-customer-reviews-woocommerce');
            }
        }

        if (!isset($new_columns[self::COLUMN_KEY])) {
            $new_columns[self::COLUMN_KEY] = __('Review Request Last Sent', 'yay-customer-reviews-woocommerce');
        }

        return $new_columns;
    }

    public function render_column_legacy(string $column, int $post_id): void {
        if ($column !== self::COLUMN_KEY) {
            return;
        }

        echo $this->format_last_sent($post_id); // phpcs:ignore WordPress.Security.EscapeOutput -- built via esc_html() internally
    }

    public function render_column_hpos(string $column, \WC_Order $order): void {
        if ($column !== self::COLUMN_KEY) {
            return;
        }

        echo $this->format_last_sent($order->get_id()); // phpcs:ignore WordPress.Security.EscapeOutput -- built via esc_html() internally
    }

    /**
     * Single lookup per row (order meta read + indexed queue query).
     * Bounded by the list table's items-per-page (default 20), not total
     * order volume, so this stays cheap without a page-wide batch query.
     *
     * @return string Escaped HTML (plain text or a color-tinted span).
     */
    private function format_last_sent(int $order_id): string {
        $sent_at = $this->email_service->get_review_request_last_sent_at($order_id);
        if (!empty($sent_at)) {
            return esc_html(date_i18n(
                get_option('date_format') . ' ' . get_option('time_format'),
                strtotime($sent_at)
            ));
        }

        if ($this->all_products_reviewed($order_id)) {
            // WP admin's standard "good"/success green, matching core's own
            // positive-status text color rather than inventing a new one.
            return '<span style="color:#008a20;font-weight:600;">'
                . esc_html__('All reviewed', 'yay-customer-reviews-woocommerce')
                . '</span>';
        }

        return '—';
    }

    /**
     * True when the order has at least one product and every product on it
     * already has a review from the billing customer — distinguishes "never
     * needed a review request" from "genuinely never sent" (both show empty
     * from get_review_request_last_sent_at(), but only the former should
     * read as "All reviewed" instead of the neutral em-dash).
     */
    private function all_products_reviewed(int $order_id): bool {
        $order = wc_get_order($order_id);
        if (!$order || empty($order->get_items())) {
            return false;
        }

        $customer_email = $order->get_billing_email();
        if (!$customer_email || !is_email($customer_email)) {
            return false;
        }

        return empty($this->email_service->get_unreviewed_product_ids($order_id, $customer_email));
    }
}
