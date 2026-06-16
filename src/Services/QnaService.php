<?php
namespace YayRev\Services;

use YayRev\Contracts\SettingsInterface;
use YayRev\Models\QnaQuestion;
use YayRev\Repositories\QnaQuestionRepository;
use YayRev\Repositories\QnaAnswerRepository;

defined('ABSPATH') || exit;

class QnaService {
    private SettingsInterface      $settings;
    private QnaQuestionRepository  $question_repo;
    private QnaAnswerRepository    $answer_repo;

    public function __construct(
        SettingsInterface $settings,
        QnaQuestionRepository $question_repo,
        QnaAnswerRepository $answer_repo
    ) {
        $this->settings      = $settings;
        $this->question_repo = $question_repo;
        $this->answer_repo   = $answer_repo;
    }

    public function is_enabled(): bool {
        return (bool) $this->settings->get('qna.enable_qna', true);
    }

    public function allow_guest_questions(): bool {
        return (bool) $this->settings->get('qna.allow_guest_questions', true);
    }

    public function show_unanswered_questions(): bool {
        return (bool) $this->settings->get('qna.show_unanswered_questions', false);
    }

    public function email_customer_when_answered(): bool {
        return (bool) $this->settings->get('qna.email_customer_when_answered', true);
    }

    public function create_question(QnaQuestion $question): int {
        return $this->question_repo->create($question);
    }

    /**
     * Check if the given email belongs to a customer who purchased this product.
     */
    public function is_verified_owner(int $product_id, string $email): bool {
        if (empty($email) || !$product_id) {
            return false;
        }

        global $wpdb;

        $count = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}wc_order_product_lookup ol
                 INNER JOIN {$wpdb->prefix}wc_order_stats os ON ol.order_id = os.order_id
                 INNER JOIN {$wpdb->prefix}wc_customer_lookup cl ON os.customer_id = cl.customer_id
                 WHERE ol.product_id = %d
                   AND cl.email = %s
                   AND os.status IN ('wc-completed', 'completed')",
                $product_id,
                $email
            )
        );

        if ((int) $count > 0) {
            return true;
        }

        // Fallback: direct order meta lookup
        $count = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}woocommerce_order_items oi
                 INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta oim ON oi.order_item_id = oim.order_item_id
                 INNER JOIN {$wpdb->posts} p ON oi.order_id = p.ID
                 WHERE oim.meta_key = '_product_id'
                   AND oim.meta_value = %d
                   AND p.post_status = 'wc-completed'
                   AND EXISTS (
                       SELECT 1 FROM {$wpdb->postmeta} pm
                       WHERE pm.post_id = p.ID
                         AND pm.meta_key = '_billing_email'
                         AND pm.meta_value = %s
                   )",
                $product_id,
                $email
            )
        );

        return (int) $count > 0;
    }
}
