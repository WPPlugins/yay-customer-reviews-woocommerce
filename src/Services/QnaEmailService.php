<?php
namespace YayRev\Services;

use YayRev\Contracts\SettingsInterface;
use YayRev\Models\EmailQueue;
use YayRev\Models\QnaQuestion;
use YayRev\Repositories\EmailQueueRepository;
use YayRev\Repositories\QnaAnswerRepository;
use YayRev\Repositories\QnaQuestionRepository;

defined('ABSPATH') || exit;

class QnaEmailService {
    private SettingsInterface $settings;
    private EmailQueueRepository $queue_repo;
    private QnaQuestionRepository $question_repo;
    private QnaAnswerRepository $answer_repo;

    public function __construct(
        SettingsInterface $settings,
        EmailQueueRepository $queue_repo,
        QnaQuestionRepository $question_repo,
        QnaAnswerRepository $answer_repo
    ) {
        $this->settings      = $settings;
        $this->queue_repo    = $queue_repo;
        $this->question_repo = $question_repo;
        $this->answer_repo   = $answer_repo;
    }

    /**
     * Queue an immediate email to admin when a new question is submitted.
     */
    public function notify_admin_new_question(int $question_id): void {
        if (!$this->settings->get('qna.email_admin_on_new_question', true)) {
            return;
        }

        $email                  = new EmailQueue();
        $email->order_id        = 0;
        $email->customer_email  = get_option('admin_email');
        $email->customer_name   = get_bloginfo('name');
        $email->product_ids     = [$question_id];
        $email->email_type      = EmailQueue::TYPE_QNA_NEW_QUESTION;
        $email->status          = EmailQueue::STATUS_SCHEDULED;
        $email->scheduled_at    = current_time('mysql');

        $queue_id = $this->queue_repo->create($email);

        if ($queue_id && function_exists('as_schedule_single_action')) {
            as_schedule_single_action(time(), 'yayrev_send_email', ['queue_id' => $queue_id], 'yayrev');
        }
    }

    /**
     * Queue an email to the question author when an answer is published or sent privately.
     */
    public function notify_customer_answer(int $question_id, string $email_type): void {
        $question = $this->question_repo->find($question_id);
        if (!$question || empty($question->author_email)) {
            return;
        }

        // guards only apply to published answers; private answer bypasses all of them
        if ($email_type !== EmailQueue::TYPE_QNA_ANSWER_PRIVATE) {
            // store master switch
            if (!$this->settings->get('qna.email_customer_when_answered', true)) {
                return;
            }

            // customer consent at question submission (null/missing = opted in)
            if (!$question->notify_me) {
                return;
            }
        }

        $email                 = new EmailQueue();
        $email->order_id       = 0;
        $email->customer_email = $question->author_email;
        $email->customer_name  = $question->author_name;
        $email->product_ids    = [$question_id];
        $email->email_type     = $email_type;
        $email->status         = EmailQueue::STATUS_SCHEDULED;
        $email->scheduled_at   = current_time('mysql');

        $queue_id = $this->queue_repo->create($email);

        if ($queue_id && function_exists('as_schedule_single_action')) {
            as_schedule_single_action(time(), 'yayrev_send_email', ['queue_id' => $queue_id], 'yayrev');
        }
    }

    /**
     * Dispatch email content — called by EmailSchedulerHooks when yayrev_send_email fires.
     */
    public function dispatch(int $queue_id): bool {
        $email = $this->queue_repo->find($queue_id);
        if (!$email) {
            return false;
        }

        $question_id = $email->product_ids[0] ?? 0;
        $question    = $this->question_repo->find($question_id);
        if (!$question) {
            return false;
        }

        switch ($email->email_type) {
            case EmailQueue::TYPE_QNA_NEW_QUESTION:
                [$subject, $body] = $this->build_admin_notification($question);
                break;
            case EmailQueue::TYPE_QNA_ANSWER_PUBLISHED:
                [$subject, $body] = $this->build_customer_answer_notification($question);
                break;
            case EmailQueue::TYPE_QNA_ANSWER_PRIVATE:
                [$subject, $body] = $this->build_customer_private_answer($question);
                break;
            default:
                [$subject, $body] = [null, null];
                break;
        }

        if (!$subject || !$body) {
            return false;
        }

        $mailer  = \WC()->mailer();
        $headers = ['Content-Type: text/html; charset=UTF-8'];
        return $mailer->send($email->customer_email, $subject, $body, $headers);
    }

    private function build_admin_notification(QnaQuestion $question): array {
        $subject = sprintf(
            __('[%s] New product question submitted', 'yay-customer-reviews-woocommerce'),
            $this->site_name()
        );
        $heading = sprintf(
            __('New question from %s', 'yay-customer-reviews-woocommerce'),
            $question->author_name
        );
        $product = wc_get_product($question->product_id);
        $content = sprintf(
            '<p>%s asked: <em>%s</em></p><p>Product: %s</p><p><a href="%s">View in Q&amp;A Inbox &rarr;</a></p>',
            esc_html($question->author_name),
            esc_html($question->question_text),
            $product ? esc_html($product->get_name()) : '#' . $question->product_id,
            admin_url('admin.php?page=yayreviews#/qna')
        );
        $body = \WC()->mailer()->wrap_message($heading, $content);
        return [$subject, $body];
    }

    private function build_customer_answer_notification(QnaQuestion $question): array {
        $tpl     = $this->settings->get('qna.email_templates.answer_published', []);
        $subject = $this->apply_template(
            $tpl['subject'] ?? '',
            sprintf('[%s] Your question has been answered', $this->site_name())
        );
        $heading = $this->apply_template(
            $tpl['heading'] ?? '',
            __('Your question has been answered', 'yay-customer-reviews-woocommerce')
        );

        $product = wc_get_product($question->product_id);
        $link    = $product ? esc_url($product->get_permalink() . '#yayrev-qna-tab') : home_url();

        $content  = '<p>' . sprintf(__('Hi %s,', 'yay-customer-reviews-woocommerce'), esc_html($question->author_name)) . '</p>';
        $content .= '<p>' . sprintf(__('Your question <em>&ldquo;%s&rdquo;</em> has been answered.', 'yay-customer-reviews-woocommerce'), esc_html($question->question_text)) . '</p>';
        $content .= '<p><a href="' . $link . '">' . __('View the answer &rarr;', 'yay-customer-reviews-woocommerce') . '</a></p>';

        $additional = trim($tpl['additional_message'] ?? '');
        if ($additional !== '') {
            $content .= '<p>' . wp_kses_post($additional) . '</p>';
        }

        $body = \WC()->mailer()->wrap_message($heading, $content);
        return [$subject, $body];
    }

    private function build_customer_private_answer(QnaQuestion $question): array {
        $tpl     = $this->settings->get('qna.email_templates.answer_private', []);
        $subject = $this->apply_template(
            $tpl['subject'] ?? '',
            sprintf('[%s] A reply to your question', $this->site_name())
        );
        $heading = $this->apply_template(
            $tpl['heading'] ?? '',
            __('A reply to your question', 'yay-customer-reviews-woocommerce')
        );

        $answer = $this->answer_repo->find_latest_by_question_and_status($question->id, 'private_sent');

        $content  = '<p>' . sprintf(__('Hi %s,', 'yay-customer-reviews-woocommerce'), esc_html($question->author_name)) . '</p>';
        $content .= '<p>' . sprintf(__('You asked: <em>&ldquo;%s&rdquo;</em>', 'yay-customer-reviews-woocommerce'), esc_html($question->question_text)) . '</p>';

        if ($answer) {
            $content .= '<blockquote style="border-left:4px solid #ddd;margin:1em 0;padding:.5em 1em;">'
                      . wp_kses_post($answer->answer_text)
                      . '</blockquote>';
        }

        $additional = trim($tpl['additional_message'] ?? '');
        if ($additional !== '') {
            $content .= '<p>' . wp_kses_post($additional) . '</p>';
        }

        $body = \WC()->mailer()->wrap_message($heading, $content);
        return [$subject, $body];
    }

    /**
     * Replace {site_name} placeholder and fall back to default when value is empty.
     */
    private function apply_template(string $value, string $default): string {
        $text = $value !== '' ? $value : $default;
        return str_replace('{site_name}', $this->site_name(), $text);
    }

    /**
     * Site name decoded to plain text — get_bloginfo('name') returns HTML entities
     */
    private function site_name(): string {
        return wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
    }
}
