<?php
namespace YayRev\Hooks;

use YayRev\Contracts\SettingsInterface;
use YayRev\Repositories\QnaQuestionRepository;

defined('ABSPATH') || exit;

class QnaTabHooks {
    private SettingsInterface $settings;
    private QnaQuestionRepository $question_repo;

    public function __construct(
        SettingsInterface $settings,
        QnaQuestionRepository $question_repo
    ) {
        $this->settings      = $settings;
        $this->question_repo = $question_repo;
    }

    public function register(): void {
        if (!$this->settings->get('qna.enable_qna', true)) {
            return;
        }
        add_filter('woocommerce_product_tabs', [$this, 'add_qna_tab']);
    }

    public function add_qna_tab(array $tabs): array {
        global $product;
        $product_id = $product ? $product->get_id() : get_the_ID();

        $include_unanswered = (bool) $this->settings->get('qna.show_unanswered_questions', false);
        $current_user_id    = get_current_user_id();

        if (!$include_unanswered && $current_user_id > 0) {
            // count_published_for_product_with_user_unanswered already includes owner's rejected.
            $count = $this->question_repo->count_published_for_product_with_user_unanswered($product_id, $current_user_id);
        } else {
            $count = $this->question_repo->count_published_for_product($product_id, $include_unanswered);
            if ($current_user_id > 0) {
                $count += $this->question_repo->count_owner_rejected_for_product($product_id, $current_user_id);
            }
        }

        $label = $count > 0
            ? sprintf(__('Q&A (%d)', 'yay-customer-reviews-woocommerce'), $count)
            : __('Q&A', 'yay-customer-reviews-woocommerce');

        $tabs['qna'] = [
            'title'    => $label,
            'priority' => 50,
            'callback' => [$this, 'render_qna_tab'],
        ];

        return $tabs;
    }

    public function render_qna_tab(): void {
        \wc_get_template(
            'qna/qna-tab.php',
            ['show_unanswered' => (bool) $this->settings->get('qna.show_unanswered_questions', false)],
            '',
            YAYREV_PLUGIN_DIR . 'templates/'
        );
    }
}
