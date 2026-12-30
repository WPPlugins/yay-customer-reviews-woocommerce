<?php
namespace YayRev\Hooks;

use YayRev\Contracts\SettingsInterface;
use YayRev\Support\EmailText;

defined('ABSPATH') || exit;

/**
 * Sends admin email notification when a new review is submitted.
 */
class AdminReviewNotificationHooks {
    private SettingsInterface $settings;

    public function __construct(SettingsInterface $settings) {
        $this->settings = $settings;
    }

    public function register(): void {
        add_action('comment_post', [$this, 'notify_admin'], 50, 3);
    }

    /**
     * Email admin when a new product review is posted.
     *
     * @param int        $comment_id       New comment ID.
     * @param int|string $comment_approved Approval status.
     * @param array      $commentdata      Raw comment data.
     */
    public function notify_admin(int $comment_id, $comment_approved, array $commentdata): void {
        if ($comment_approved === 'spam' || $comment_approved === 'trash') {
            return;
        }

        if (!$this->settings->get('admin_notifications.enabled', false)) {
            return;
        }

        // Replies have a parent — skip them
        if (!empty($commentdata['comment_parent'])) {
            return;
        }

        $comment = get_comment($comment_id);
        if (!$comment || $comment->comment_type !== 'review') {
            return;
        }

        $product      = get_post((int) $comment->comment_post_ID);
        $to           = (string) $this->settings->get('admin_notifications.email', '');
        $to           = $to !== '' ? $to : (string) get_option('admin_email');
        $site_name    = EmailText::site_name();
        $rating       = (int) get_comment_meta($comment_id, 'rating', true);
        $product_name = $product ? $product->post_title : __('Unknown product', 'yay-customer-reviews-woocommerce');
        $review_text  = trim($comment->comment_content) ?: __('(no text)', 'yay-customer-reviews-woocommerce');
        $manage_url   = admin_url('comment.php?action=editcomment&c=' . $comment_id);

        $review_link  = SingleReviewHooks::get_review_url($comment_id);

        $placeholders = [
            '{site_name}'     => $site_name,
            '{product_name}'  => $product_name,
            '{reviewer_name}' => $comment->comment_author,
            '{rating}'        => (string) $rating,
            '{review_text}'   => $review_text,
            '{manage_url}'    => $manage_url,
            '{review_link}'   => $review_link,
        ];

        $default_subject = '[{site_name}] New review received for {product_name}';
        $default_body    = "A new review has been submitted on your store.\n\nProduct: {product_name}\n\nReviewer: {reviewer_name}\n\nRating: {rating} / 5\n\nReview: {review_text}\n\nView full review: {review_link}";

        $subject_tpl = (string) $this->settings->get('admin_notifications.subject', $default_subject);
        $body_tpl    = (string) $this->settings->get('admin_notifications.body', $default_body);

        $subject = EmailText::plain(str_replace(array_keys($placeholders), array_values($placeholders), $subject_tpl));
        $body_text = str_replace(array_keys($placeholders), array_values($placeholders), $body_tpl);

        $body    = $this->render_html_email($site_name, $rating, $body_text, $manage_url);
        $headers = ['Content-Type: text/html; charset=UTF-8'];

        wp_mail($to, $subject, $body, $headers);
    }

    private function render_stars(int $rating): string {
        $html = '';
        for ($i = 1; $i <= 5; $i++) {
            $html .= $i <= $rating ? '&#9733;' : '&#9734;';
        }
        return $html;
    }

    private function render_html_email(
        string $site_name,
        int    $rating,
        string $body_text,
        string $manage_url
    ): string {
        $stars        = $this->render_stars($rating);
        $escaped_site = esc_html($site_name);
        $escaped_body = nl2br(esc_html($body_text));
        // Make any URLs in the body clickable
        $escaped_body = preg_replace(
            '#(https?://[^\s<&]+)#',
            '<a href="$1" style="color:#6d28d9;word-break:break-all;">$1</a>',
            $escaped_body
        );
        $escaped_url  = esc_url($manage_url);

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"></head>
<body style="margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f5;padding:32px 16px;">
  <tr><td align="center">
    <table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 1px 3px rgba(0,0,0,.12);">

      <!-- Header -->
      <tr>
        <td style="background:#18181b;padding:24px 32px;">
          <p style="margin:0;color:#a78bfa;font-size:11px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;">New Review</p>
          <h1 style="margin:4px 0 0;color:#fff;font-size:20px;font-weight:700;">{$escaped_site}</h1>
        </td>
      </tr>

      <!-- Stars banner -->
      <tr>
        <td style="background:#fffbeb;padding:14px 32px;border-bottom:1px solid #fde68a;">
          <span style="font-size:26px;color:#f59e0b;letter-spacing:3px;">{$stars}</span>
          <span style="margin-left:10px;color:#92400e;font-size:13px;font-weight:600;">{$rating} / 5</span>
        </td>
      </tr>

      <!-- Email body -->
      <tr>
        <td style="padding:28px 32px 8px;">
          <p style="margin:0;font-size:14px;color:#374151;line-height:1.8;">{$escaped_body}</p>
        </td>
      </tr>

      <!-- CTA -->
      <tr>
        <td style="padding:20px 32px 28px;">
          <a href="{$escaped_url}" style="display:inline-block;background:#18181b;color:#fff;text-decoration:none;padding:11px 22px;border-radius:8px;font-size:13px;font-weight:600;">Manage Review &rarr;</a>
        </td>
      </tr>

      <!-- Footer -->
      <tr>
        <td style="background:#f9fafb;padding:14px 32px;border-top:1px solid #e5e7eb;">
          <p style="margin:0;font-size:11px;color:#9ca3af;">Sent by {$escaped_site} &middot; Adjust settings in your WordPress admin.</p>
        </td>
      </tr>

    </table>
  </td></tr>
</table>
</body>
</html>
HTML;
    }
}
