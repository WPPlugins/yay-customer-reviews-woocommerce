<?php
namespace YayRev\Http\Controllers;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use YayRev\Models\QnaQuestion;
use YayRev\Repositories\QnaAnswerRepository;
use YayRev\Repositories\QnaQuestionRepository;
use YayRev\Services\QnaEmailService;
use YayRev\Services\QnaService;
use YayRev\Services\QnaSpamService;
use YayRev\Services\ReviewDisplayService;
use YayRev\Support\RateLimiter;
use YayRev\Support\Capabilities;

defined('ABSPATH') || exit;

class QnaPublicController {
    private const NAMESPACE = 'yayrev/v1';

    private QnaService $qna_service;
    private QnaSpamService $spam_service;
    private QnaEmailService $email_service;
    private QnaQuestionRepository $question_repo;
    private QnaAnswerRepository $answer_repo;
    private ReviewDisplayService $display_service;

    public function __construct(
        QnaService $qna_service,
        QnaSpamService $spam_service,
        QnaEmailService $email_service,
        QnaQuestionRepository $question_repo,
        QnaAnswerRepository $answer_repo,
        ReviewDisplayService $display_service
    ) {
        $this->qna_service = $qna_service;
        $this->spam_service = $spam_service;
        $this->email_service = $email_service;
        $this->question_repo = $question_repo;
        $this->answer_repo = $answer_repo;
        $this->display_service = $display_service;
    }

    public function register_routes(): void {
        // Submit a question (public)
        register_rest_route(self::NAMESPACE, '/qna/questions', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'submit_question'],
            'permission_callback' => '__return_true',
            'args'                => [
                'product_id'    => ['type' => 'integer', 'required' => true,  'sanitize_callback' => 'absint'],
                'question_text' => ['type' => 'string',  'required' => true,  'sanitize_callback' => 'sanitize_textarea_field'],
                'author_name'   => ['type' => 'string',  'required' => false, 'sanitize_callback' => 'sanitize_text_field'],
                'author_email'  => ['type' => 'string',  'required' => false, 'sanitize_callback' => 'sanitize_email'],
                'notify_me'     => ['type' => 'boolean', 'required' => false, 'default' => true],
            ],
        ]);

        // List published questions for a product (public)
        register_rest_route(self::NAMESPACE, '/qna/public/questions', [
            'methods'             => 'GET',
            'callback'            => [$this, 'get_questions'],
            'permission_callback' => '__return_true',
            'args'                => [
                'product_id' => ['required' => true,  'validate_callback' => fn($v) => is_numeric($v)],
                'page'       => ['default' => 1,     'validate_callback' => fn($v) => is_numeric($v)],
                'per_page'   => ['default' => 10,    'validate_callback' => fn($v) => is_numeric($v)],
                'search'     => ['default' => '',    'sanitize_callback' => 'sanitize_text_field'],
                'filter'     => ['default' => 'all', 'sanitize_callback' => 'sanitize_key'],
                'orderby'    => ['default' => 'created_at', 'sanitize_callback' => 'sanitize_key'],
                'order'      => ['default' => 'desc', 'sanitize_callback' => 'sanitize_key'],
            ],
        ]);
    }

    /**
     * Q&A staff skip the question rate limit; administrators too, so a role
     * reset can never lock them out of their own storefront.
     */
    public function is_rate_limit_exempt(): bool {
        return Capabilities::can(Capabilities::MANAGE_QNA) || Capabilities::is_administrator();
    }

    public function submit_question(WP_REST_Request $request): WP_REST_Response {
        // 1. Q&A enabled
        if (!$this->qna_service->is_enabled()) {
            return new WP_REST_Response(['success' => false, 'error' => 'qna_disabled'], 403);
        }

        // 2. Honeypot — silent reject
        $hp = $request->get_param('yayrev_hp') ?? '';
        if (!empty($hp)) {
            return new WP_REST_Response(['success' => true], 200);
        }

        // 3. Rate limit (skip for Q&A staff and administrators)
        $user_ip = RateLimiter::get_client_ip();
        if (!$this->is_rate_limit_exempt() && $this->spam_service->is_rate_limited($user_ip)) {
            return new WP_REST_Response(['success' => false, 'error' => 'rate_limited'], 429);
        }

        // 4. Validate product
        $product_id = $request->get_param('product_id');
        if (!wc_get_product($product_id)) {
            return new WP_REST_Response(['success' => false, 'error' => 'invalid_product'], 400);
        }

        // 5. Guest / auth check
        $user     = wp_get_current_user();
        $is_guest = !$user->ID;

        if ($is_guest && !$this->qna_service->allow_guest_questions()) {
            return new WP_REST_Response(['success' => false, 'error' => 'guests_not_allowed'], 403);
        }

        if ($is_guest) {
            $author_name  = sanitize_text_field($request->get_param('author_name') ?? '');
            $author_email = sanitize_email($request->get_param('author_email') ?? '');
            if (empty($author_name) || !is_email($author_email)) {
                return new WP_REST_Response(['success' => false, 'error' => 'invalid_guest_fields'], 400);
            }
        } else {
            $author_name  = $user->display_name;
            $author_email = $user->user_email;
        }

        // 6. Question length
        $question_text = $request->get_param('question_text');
        if (empty($question_text) || mb_strlen($question_text) > 1000) {
            return new WP_REST_Response(['success' => false, 'error' => 'invalid_question'], 400);
        }

        // 7. Akismet
        $is_spam = $this->spam_service->check_akismet([
            'comment_content'      => $question_text,
            'comment_author'       => $author_name,
            'comment_author_email' => $author_email,
            'user_ip'              => $user_ip,
        ]);

        // 8. Build and persist
        $question                    = new QnaQuestion();
        $question->product_id        = $product_id;
        $question->author_user_id    = $user->ID ?: null;
        $question->author_name       = $author_name;
        $question->author_email      = $author_email;
        $question->author_email_hash = md5(strtolower(trim($author_email)));
        $question->question_text     = $question_text;
        $question->notify_me         = (bool) $request->get_param('notify_me');
        $question->status            = $is_spam ? QnaQuestion::STATUS_SPAM : QnaQuestion::STATUS_PENDING;
        $question->author_ip         = $user_ip;
        $question->is_verified_owner = $this->qna_service->is_verified_owner($product_id, $author_email);

        $question_id = $this->qna_service->create_question($question);

        // 9. Admin notification (skip for spam)
        if (!$is_spam) {
            $this->email_service->notify_admin_new_question($question_id);
        }

        return new WP_REST_Response(['success' => true, 'question_id' => $question_id], 201);
    }

    public function get_questions(WP_REST_Request $request): WP_REST_Response {
        if (!$this->qna_service->is_enabled()) {
            return new WP_REST_Response(['code' => 'feature_disabled'], 403);
        }

        $product_id = (int) $request->get_param('product_id');
        if (!get_post($product_id) || get_post_type($product_id) !== 'product') {
            return new WP_REST_Response(['code' => 'invalid_product'], 404);
        }

        $show_unanswered = $this->qna_service->show_unanswered_questions();
        $filter          = $request->get_param('filter');

        $args = [
            'product_id'               => $product_id,
            'status'                   => ['published'],
            'require_published_answer' => !$show_unanswered,
            'page'                     => (int) $request->get_param('page'),
            'per_page'                 => min((int) $request->get_param('per_page'), 50),
            'search'                   => $request->get_param('search'),
            'orderby'                  => $request->get_param('orderby'),
            'order'                    => $request->get_param('order'),
        ];

        if ($filter === 'answered') {
            $args['require_published_answer'] = true;
        } elseif ($filter === 'unanswered' && $show_unanswered) {
            $args['require_published_answer'] = false;
            $args['exclude_with_answer']      = true;
        }

        // When unanswered questions are hidden globally, still show the logged-in
        // user's own pending (unanswered) questions to them.
        $current_user_id = get_current_user_id();
        if ($current_user_id > 0 && !empty($args['require_published_answer']) && $filter !== 'answered') {
            $args['owner_user_id'] = $current_user_id;
        }

        // Always show the logged-in user's own rejected questions in the 'all' view.
        if ($current_user_id > 0 && $filter === 'all') {
            $args['include_owner_rejected'] = $current_user_id;
        }

        $result = $this->question_repo->paginate($args);

        $items = array_map(function ($question) use ($current_user_id) {
            $is_author   = $current_user_id > 0 && (int) $question->author_user_id === $current_user_id;
            $answers     = $this->answer_repo->find_all_visible_by_question($question->id, $is_author);
            $has_private = $this->answer_repo->has_private_answer($question->id);
            return $this->format_question($question, $answers, $has_private);
        }, $result['items']);

        $counts = $this->get_counts($product_id, $show_unanswered);

        return new WP_REST_Response(array_merge($result, ['items' => $items, 'counts' => $counts]), 200);
    }

    private function format_question(object $question, array $answers, bool $has_private_answer = false): array {
        $data = [
            'id'                  => $question->id,
            'question_text'       => $question->question_text,
            'author_name'         => $question->author_name,
            'is_verified_owner'   => $question->is_verified_owner,
            // Offset-ISO (Q&A rows store site-local): bare 'Y-m-d H:i:s' is
            // mis-parsed by new Date() and rejected outright by Safari.
            'created_at'          => yayrev_iso8601((string) $question->created_at, false),
            'status'              => $question->status,
            'has_private_answer'  => $has_private_answer,
            'avatar'              => $this->build_avatar_data($question->author_email_hash, $question->author_name),
            'answers'             => array_map([$this, 'format_answer'], $answers),
        ];

        // Allows the Premium Q&A vote feature to attach vote counts/state
        return apply_filters('yayrev_qna_vote_question_payload', $data, $question);
    }

    private function format_answer(object $answer): array {
        $data = [
            'id'          => $answer->id,
            'answer_text' => wp_kses_post($answer->answer_text),
            'is_official' => (bool) $answer->is_official,
            'is_private'  => $answer->status === 'private_sent',
            'published_at'=> yayrev_iso8601((string) $answer->published_at, false),
            'avatar'      => $this->store_avatar(),
        ];

        // Allows the Premium Q&A vote feature to attach vote counts/state without
        // this free-tier controller depending on any premium class (see Plugin.php).
        return apply_filters('yayrev_qna_vote_answer_payload', $data, $answer);
    }

    private function build_avatar_data(string $email_hash, string $name, int $size = 36): array {
        return yayrev_avatar_data([
            'email_hash' => $email_hash,
            'name'       => $name,
            'size'       => $size,
            'style'      => $this->display_service->get_avatar_style(),
        ]);
    }

    private function store_avatar(int $size = 32): array {
        $admin_email = get_option('admin_email');
        $hash        = md5(strtolower(trim($admin_email)));
        return $this->build_avatar_data($hash, get_bloginfo('name'), $size);
    }

    private function get_counts(int $product_id, bool $show_unanswered): array {
        $current_user_id = get_current_user_id();
        $answered   = $this->question_repo->count_published_with_answer($product_id);
        $unanswered = $show_unanswered
            ? $this->question_repo->count_published_without_answer($product_id)
            : 0;

        $all = $answered + $unanswered;

        if (!$show_unanswered) {
            if ($current_user_id > 0) {
                // count_published_for_product_with_user_unanswered already includes owner's rejected.
                $all = $this->question_repo->count_published_for_product_with_user_unanswered($product_id, $current_user_id);
            }
        } elseif ($current_user_id > 0) {
            $all += $this->question_repo->count_owner_rejected_for_product($product_id, $current_user_id);
        }

        return [
            'all'        => $all,
            'answered'   => $answered,
            'unanswered' => $unanswered,
        ];
    }
}
