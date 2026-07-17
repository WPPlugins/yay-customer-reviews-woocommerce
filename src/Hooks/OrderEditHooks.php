<?php
namespace YayRev\Hooks;

use YayRev\Contracts\SettingsInterface;
use YayRev\Services\EmailService;

defined('ABSPATH') || exit;

/**
 * OrderEditHooks - Manual "Send Reminder" UI on the WC order edit screen.
 *
 * Adds a single order-level button (in the "Order actions" metabox) that
 * opens a two-step modal: pick an automation template OR compose a custom
 * email, then sends a reminder covering all currently-unreviewed products
 * in the order.
 */
class OrderEditHooks {
    /** Upgrade destination for the locked reminder button in the free build. */
    private const GO_PRO_URL = 'https://yaycommerce.com/yayreviews-advanced-customer-reviews-for-woocommerce/?utm_source=yayreviews-lite&utm_medium=order-manual-reminder';

    private EmailService $email_service;
    private SettingsInterface $settings;

    /** @var array<int,true> Guards against double-rendering the order-actions block when both registered hooks fire for the same order. */
    private array $rendered_for_order = [];

    public function __construct(EmailService $email_service, SettingsInterface $settings) {
        $this->email_service = $email_service;
        $this->settings      = $settings;
    }

    public function register(): void {
        add_action('woocommerce_order_actions_end',                    [$this, 'render_order_reminder_button'], 10, 1);
        add_action('woocommerce_admin_order_data_after_order_details', [$this, 'render_order_reminder_button_from_order'], 10, 1);
        add_action('admin_enqueue_scripts',                            [$this, 'enqueue_scripts']);
        add_action('admin_footer',                                     [$this, 'output_modal_html']);
        add_filter('woocommerce_order_note_class',                     [$this, 'highlight_yayrev_note'], 10, 2);
    }

    /**
     * Add a marker class to order notes authored by YayReviews (tagged with the
     * _yayrev_order_note comment meta in EmailService::log_order_note) so they
     * get a distinct background in the "Order notes" panel — otherwise they
     * render as generic WooCommerce system notes. Applies both on the order
     * screen and in the manual-reminder REST refresh.
     *
     * @param string[] $classes
     * @param object   $note     Order-note object from wc_get_order_notes().
     * @return string[]
     */
    public function highlight_yayrev_note(array $classes, $note): array {
        if (!empty($note->id) && get_comment_meta((int) $note->id, '_yayrev_order_note', true)) {
            $classes[] = 'yayrev-order-note';
        }
        return $classes;
    }

    /**
     * HPOS-safety fallback entry point for woocommerce_admin_order_data_after_order_details,
     * which fires inside the "Order data" box's <div class="order_data_column"> (a run of
     * <p> tags), not inside a <ul> like the primary woocommerce_order_actions_end hook —
     * so it needs its own wrapper markup rather than reusing the <li> variant.
     */
    public function render_order_reminder_button_from_order(\WC_Order $order): void {
        $content = $this->build_order_actions_content($order->get_id());
        if ($content === null) {
            return;
        }

        echo '<p class="form-field form-field-wide yayrev-reminder-wrap" data-order-id="' . esc_attr($order->get_id()) . '">';
        echo $content; // phpcs:ignore WordPress.Security.EscapeOutput -- already escaped in build_order_actions_content()
        echo '</p>';
    }

    public function render_order_reminder_button(int $order_id): void {
        $content = $this->build_order_actions_content($order_id);
        if ($content === null) {
            return;
        }

        echo '<li class="wide yayrev-reminder-wrap" data-order-id="' . esc_attr($order_id) . '">';
        echo $content; // phpcs:ignore WordPress.Security.EscapeOutput -- already escaped in build_order_actions_content()
        echo '</li>';
    }

    /**
     * Shared duplicate-render guard for both hook entry points. Combines the
     * button (only when eligible) with the review-request-last-sent line
     * (shown whenever either send path has a record, independent of button
     * eligibility, so it stays visible after an order becomes fully
     * reviewed). Returns escaped inner HTML, or null when there's nothing to
     * render for this order.
     */
    private function build_order_actions_content(int $order_id): ?string {
        if (isset($this->rendered_for_order[$order_id])) {
            return null;
        }
        $this->rendered_for_order[$order_id] = true;

        $order = wc_get_order($order_id);
        if (!$order instanceof \WC_Order) {
            return null;
        }

        $button_html      = $this->is_button_eligible($order) ? $this->build_button_markup($order) : '';
        $last_sent_html   = $this->build_review_request_last_sent_markup($order_id);

        if ($button_html === '' && $last_sent_html === '') {
            return null;
        }

        return $button_html . $last_sent_html;
    }

    /**
     * Button-only eligibility: order completed, has a billing email, and
     * still has at least one unreviewed product.
     */
    private function is_button_eligible(\WC_Order $order): bool {
        if (!$order->has_status('completed')) {
            return false;
        }

        $billing_email = $order->get_billing_email();
        if (!$billing_email) {
            return false;
        }

        return !empty($this->email_service->should_send_review_email($order->get_id(), $billing_email));
    }

    /**
     * Button + sticky "already sent" label markup shared by both hook entry points.
     *
     * The functional send button (and its modal/REST flow) is a premium feature.
     * In the free build the same eligible orders show a locked variant: a link
     * styled as a disabled button with a PRO badge that opens the upgrade page.
     */
    private function build_button_markup(\WC_Order $order): string {
        // Free build default: a locked link styled as a disabled button with a
        // PRO badge that opens the upgrade page. The premium block below overrides
        // it with the functional send button and is stripped from the free build.
        $html = '<a href="' . esc_url(self::GO_PRO_URL) . '" target="_blank" rel="noopener noreferrer"'
            . ' class="button yayrev-send-reminder yayrev-send-reminder--locked"'
            . ' title="' . esc_attr__('Available in YayReviews Pro', 'yay-customer-reviews-woocommerce') . '">'
            . esc_html__('Send Review Reminder', 'yay-customer-reviews-woocommerce')
            . '<span class="yayrev-pro-badge">' . esc_html__('PRO', 'yay-customer-reviews-woocommerce') . '</span>'
            . '</a>';

        return $html;
    }

    /**
     * "Review request last sent" line — most recent send for this order
     * across BOTH paths (manual button + automated rules), via
     * EmailService::get_review_request_last_sent_at().
     */
    private function build_review_request_last_sent_markup(int $order_id): string {
        $sent_at = $this->email_service->get_review_request_last_sent_at($order_id);
        if (empty($sent_at)) {
            return '';
        }

        $formatted = date_i18n(
            get_option('date_format') . ' ' . get_option('time_format'),
            strtotime($sent_at)
        );

        return '<span class="yayrev-review-request-last-sent"'
            . ' style="display:block;margin-top:4px;font-size:12px;color:#787c82;">'
            . esc_html__('Review request last sent:', 'yay-customer-reviews-woocommerce')
            . ' ' . esc_html($formatted)
            . '</span>';
    }

    public function enqueue_scripts(string $hook): void {
        if (!$this->is_order_edit_page($hook)) {
            return;
        }

        // Free build renders a locked link, not the interactive modal — no JS
        // needed, so the whole enqueue is stripped from the free build.
        }

    public function output_modal_html(): void {
        global $pagenow;
        $is_legacy_edit = $pagenow === 'post.php';
        $is_hpos_edit   = $pagenow === 'admin.php'
            && isset($_GET['page'], $_GET['action']) // phpcs:ignore
            && $_GET['page'] === 'wc-orders'         // phpcs:ignore
            && $_GET['action'] === 'edit';           // phpcs:ignore

        if (!$is_legacy_edit && !$is_hpos_edit) {
            return;
        }
        ?>
        <style>
            /* Distinct background for YayReviews-authored order notes (brand #3858e9).
               Kept in both builds — automated review-request notes exist in the free build. */
            #woocommerce-order-notes li.note.yayrev-order-note .note_content {
                background: #eef1fd;
                border-color: #c5cef7;
                border-left: 3px solid #3858e9;
            }
            /* Locked "Send Review Reminder" button + PRO badge (free build). */
            .yayrev-send-reminder--locked { opacity: .75; }
            .yayrev-send-reminder--locked .yayrev-pro-badge {
                display: inline-block;
                margin-left: 6px;
                padding: 0 6px;
                font-size: 10px;
                font-weight: 700;
                line-height: 18px;
                letter-spacing: .4px;
                color: #fff;
                background: #3858e9;
                border-radius: 3px;
                vertical-align: middle;
            }
        </style>
        <?php // Interactive modal + template picker are premium-only; the free
              // build ships the locked upgrade link, so the modal is stripped. ?>
        <?php ?>
        <?php
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function is_order_edit_page(string $hook): bool {
        if ($hook === 'post.php' && isset($_GET['post'])) { // phpcs:ignore
            $post = get_post((int) $_GET['post']); // phpcs:ignore
            return $post && $post->post_type === 'shop_order';
        }
        return $hook === 'woocommerce_page_wc-orders'
            && isset($_GET['action']) && $_GET['action'] === 'edit'; // phpcs:ignore
    }

    private function get_current_order_id(): int {
        if (isset($_GET['post'])) return (int) $_GET['post']; // phpcs:ignore
        if (isset($_GET['id']))   return (int) $_GET['id'];   // phpcs:ignore
        return 0;
    }
}
