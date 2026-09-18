<?php
namespace YayRev\Http\Controllers;

use YayRev\Contracts\SettingsInterface;
use YayRev\Services\QnaService;
use YayRev\Services\QnaEmailService;
use YayRev\Repositories\QnaQuestionRepository;
use YayRev\Repositories\QnaAnswerRepository;
use YayRev\Models\QnaQuestion;
use YayRev\Models\QnaAnswer;
use YayRev\Models\EmailQueue;
use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use YayRev\Support\Capabilities;

defined('ABSPATH') || exit;

class QnaAdminController {
    private const NAMESPACE = 'yayrev/v1';

    private array $settings_defaults = [
        'enable_qna'                   => true,
        'allow_guest_questions'        => true,
        'show_unanswered_questions'    => false,
        'email_admin_on_new_question'  => true,
        'email_customer_when_answered' => true,
        'spam_protection'              => true,
        'enable_qna_vote'              => false,
        'qna_vote_downvote'            => false,
    ];

    private array $email_template_defaults = [
        'answer_published' => [
            'subject'            => '[{site_name}] Your question has been answered',
            'heading'            => 'Your question has been answered',
            'additional_message' => '',
        ],
        'answer_private' => [
            'subject'            => '[{site_name}] A reply to your question',
            'heading'            => 'A reply to your question',
            'additional_message' => '',
        ],
    ];

    private SettingsInterface $settings;
    private QnaService $qna_service;
    private QnaEmailService $email_service;
    private QnaQuestionRepository $question_repo;
    private QnaAnswerRepository $answer_repo;

    public function __construct(
        SettingsInterface $settings,
        QnaService $qna_service,
        QnaEmailService $email_service,
        QnaQuestionRepository $question_repo,
        QnaAnswerRepository $answer_repo
    ) {
        $this->settings = $settings;
        $this->qna_service = $qna_service;
        $this->email_service = $email_service;
        $this->question_repo = $question_repo;
        $this->answer_repo = $answer_repo;
    }

    public function register_routes(): void {
        register_rest_route(self::NAMESPACE, '/qna/settings', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'get_settings'],
                'permission_callback' => [$this, 'view_permission'],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'save_settings'],
                'permission_callback' => [$this, 'check_permission'],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/qna/questions', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_questions'],
            'permission_callback' => [$this, 'admin_permission'],
            'args'                => [
                'status'     => ['type' => 'string',  'default' => 'all',        'sanitize_callback' => 'sanitize_text_field'],
                'product_id' => ['type' => 'integer', 'default' => 0,            'sanitize_callback' => 'absint'],
                'search'     => ['type' => 'string',  'default' => '',           'sanitize_callback' => 'sanitize_text_field'],
                'page'       => ['type' => 'integer', 'default' => 1,            'sanitize_callback' => 'absint'],
                'per_page'   => ['type' => 'integer', 'default' => 20,           'sanitize_callback' => 'absint'],
                'orderby'    => ['type' => 'string',  'default' => 'created_at', 'sanitize_callback' => 'sanitize_text_field'],
                'order'      => ['type' => 'string',  'default' => 'DESC',       'sanitize_callback' => 'sanitize_text_field'],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/qna/questions/(?P<id>\d+)', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_question'],
            'permission_callback' => [$this, 'admin_permission'],
        ]);

        register_rest_route(self::NAMESPACE, '/qna/questions/(?P<id>\d+)/answer', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'save_answer'],
            'permission_callback' => [$this, 'admin_permission'],
            'args'                => [
                'answer_text'   => ['type' => 'string', 'required' => true,  'sanitize_callback' => 'wp_kses_post'],
                'internal_note' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_textarea_field'],
                'status'        => [
                    'type'              => 'string',
                    'required'          => false,
                    'default'           => QnaAnswer::STATUS_PUBLISHED,
                    'enum'              => [QnaAnswer::STATUS_PUBLISHED, QnaAnswer::STATUS_PRIVATE_SENT, QnaAnswer::STATUS_HIDDEN],
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/qna/questions/(?P<id>\d+)/action', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'handle_question_action'],
            'permission_callback' => [$this, 'admin_permission'],
            'args'                => [
                'action' => [
                    'type'              => 'string',
                    'required'          => true,
                    'enum'              => ['reject', 'mark_spam', 'publish_question_only'],
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);

        register_rest_route(self::NAMESPACE, '/qna/answers/(?P<id>\d+)', [
            'methods'             => WP_REST_Server::DELETABLE,
            'callback'            => [$this, 'delete_answer'],
            'permission_callback' => [$this, 'admin_permission'],
        ]);

        register_rest_route(self::NAMESPACE, '/qna/answers/(?P<id>\d+)/action', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'handle_answer_action'],
            'permission_callback' => [$this, 'admin_permission'],
            'args'                => [
                'action' => [
                    'type'              => 'string',
                    'required'          => true,
                    'enum'              => ['publish', 'send_privately', 'hide'],
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);
    }

    public function admin_permission(): bool {
        return Capabilities::can(Capabilities::MANAGE_QNA);
    }

    /**
     * Config reads an operational screen fetches on mount: any YayReviews viewer.
     */
    public function view_permission(): bool {
        return Capabilities::can(Capabilities::VIEW);
    }

    public function check_permission(): bool {
        return Capabilities::can(Capabilities::MANAGE_SETTINGS);
    }

    public function get_settings(WP_REST_Request $request): WP_REST_Response {
        $stored = $this->settings->get('qna', []);
        $merged = array_merge($this->settings_defaults, is_array($stored) ? $stored : []);

        return new WP_REST_Response(['success' => true, 'settings' => $merged]);
    }

    public function save_settings(WP_REST_Request $request): WP_REST_Response {
        $body     = $request->get_json_params();
        $filtered = [];
        foreach (array_keys($this->settings_defaults) as $key) {
            if (array_key_exists($key, $body)) {
                $filtered[$key] = (bool) $body[$key];
            }
        }

        if (isset($body['email_templates']) && is_array($body['email_templates'])) {
            $filtered['email_templates'] = $this->sanitize_email_templates($body['email_templates']);
        }

        $this->settings->update(['qna' => array_merge($this->settings_defaults, $filtered)]);

        $stored = $this->settings->get('qna', []);
        $merged = array_merge($this->settings_defaults, is_array($stored) ? $stored : []);

        return new WP_REST_Response(['success' => true, 'settings' => $merged]);
    }

    private function sanitize_email_templates(array $raw): array {
        $sanitized = [];
        foreach (array_keys($this->email_template_defaults) as $type) {
            if (!isset($raw[$type]) || !is_array($raw[$type])) {
                continue;
            }
            $sanitized[$type] = [
                'subject'            => sanitize_text_field($raw[$type]['subject'] ?? ''),
                'heading'            => sanitize_text_field($raw[$type]['heading'] ?? ''),
                'additional_message' => sanitize_textarea_field($raw[$type]['additional_message'] ?? ''),
            ];
        }
        return $sanitized;
    }

    public function get_questions(WP_REST_Request $request): WP_REST_Response {
        $status   = $request->get_param('status');
        $per_page = min(100, max(1, (int) $request->get_param('per_page')));
        $filters  = [
            'product_id' => (int) $request->get_param('product_id'),
            'search'     => $request->get_param('search'),
            'page'       => max(1, (int) $request->get_param('page')),
            'per_page'   => $per_page,
            'orderby'    => in_array($request->get_param('orderby'), ['created_at', 'updated_at'], true) ? $request->get_param('orderby') : 'created_at',
            'order'      => strtoupper($request->get_param('order')) === 'ASC' ? 'ASC' : 'DESC',
        ];

        if ($status !== 'all') {
            $filters['status'] = $status;
        }

        $result = $this->question_repo->paginate($filters);
        $counts = $this->question_repo->count_by_status((int) $filters['product_id']);
        $items  = array_map(fn($q) => $this->format_question($q), $result['items']);

        return new WP_REST_Response(array_merge($result, ['items' => $items, 'counts' => $counts]), 200);
    }

    public function get_question(WP_REST_Request $request): WP_REST_Response {
        $question = $this->question_repo->find((int) $request->get_param('id'));

        if (!$question) {
            return new WP_REST_Response(['success' => false, 'error' => 'not_found'], 404);
        }

        return new WP_REST_Response($this->format_question($question, true), 200);
    }

    public function handle_question_action(WP_REST_Request $request): WP_REST_Response {
        $question_id = (int) $request->get_param('id');
        $action      = $request->get_param('action');
        $question    = $this->question_repo->find($question_id);

        if (!$question) {
            return new WP_REST_Response(['success' => false, 'error' => 'not_found'], 404);
        }

        switch ($action) {
            case 'reject':
                $question->status = QnaQuestion::STATUS_REJECTED;
                $this->question_repo->update($question);
                break;

            case 'mark_spam':
                $question->status = QnaQuestion::STATUS_SPAM;
                $this->question_repo->update($question);
                break;

            case 'publish_question_only':
                $question->status       = QnaQuestion::STATUS_PUBLISHED;
                $question->published_at = current_time('mysql');
                $this->question_repo->update($question);
                break;

        }

        $updated = $this->question_repo->find($question_id);
        $counts  = $this->question_repo->count_by_status((int) $updated->product_id);
        return new WP_REST_Response(['success' => true, 'question' => $this->format_question($updated), 'counts' => $counts], 200);
    }

    public function save_answer(WP_REST_Request $request): WP_REST_Response {
        $question_id = (int) $request->get_param('id');
        $question    = $this->question_repo->find($question_id);

        if (!$question) {
            return new WP_REST_Response(['success' => false, 'error' => 'not_found'], 404);
        }

        $status = $request->get_param('status') ?? QnaAnswer::STATUS_PUBLISHED;
        $now    = current_time('mysql');

        $answer                 = new QnaAnswer();
        $answer->question_id    = $question_id;
        $answer->product_id     = $question->product_id;
        $answer->author_user_id = get_current_user_id();
        $answer->answer_text    = $request->get_param('answer_text');
        $answer->status         = $status;
        $answer->is_official    = true;
        $answer->internal_note  = $request->get_param('internal_note') ?: null;
        $answer->published_at = $now;

        $this->answer_repo->create($answer);

        if (in_array($status, [QnaAnswer::STATUS_PUBLISHED, QnaAnswer::STATUS_PRIVATE_SENT], true)) {
            if ($question->status === QnaQuestion::STATUS_PENDING) {
                $question->status       = QnaQuestion::STATUS_PUBLISHED;
                $question->published_at = $now;
                $this->question_repo->update($question);
            }

            $email_type = ($status === QnaAnswer::STATUS_PUBLISHED)
                ? EmailQueue::TYPE_QNA_ANSWER_PUBLISHED
                : EmailQueue::TYPE_QNA_ANSWER_PRIVATE;
            $this->email_service->notify_customer_answer($question_id, $email_type);
        }

        $updated = $this->question_repo->find($question_id);
        return new WP_REST_Response(['success' => true, 'question' => $this->format_question($updated, true)], 200);
    }

        public function handle_answer_action(WP_REST_Request $request): WP_REST_Response {
        $answer = $this->answer_repo->find((int) $request->get_param('id'));

        if (!$answer) {
            return new WP_REST_Response(['success' => false, 'error' => 'not_found'], 404);
        }

        $question = $this->question_repo->find($answer->question_id);

        if (!$question) {
            return new WP_REST_Response(['success' => false, 'error' => 'question_not_found'], 404);
        }

        $action = $request->get_param('action');
        $now    = current_time('mysql');

        switch ($action) {
            case 'publish':
                $answer->status = QnaAnswer::STATUS_PUBLISHED;
                $this->answer_repo->update($answer);
                break;

            case 'send_privately':
                $answer->status = QnaAnswer::STATUS_PRIVATE_SENT;
                $this->answer_repo->update($answer);
                break;

            case 'hide':
                $answer->status = QnaAnswer::STATUS_HIDDEN;
                $this->answer_repo->update($answer);
                break;
        }

        $updated_question = $this->question_repo->find($question->id);

        return new WP_REST_Response([
            'success'  => true,
            'answer'   => $this->format_answer($answer),
            'question' => $this->format_question($updated_question),
        ], 200);
    }

    public function delete_answer(WP_REST_Request $request): WP_REST_Response {
        $id = (int) $request->get_param('id');

        if (!$this->answer_repo->find($id)) {
            return new WP_REST_Response(['success' => false, 'error' => 'not_found'], 404);
        }

        $this->answer_repo->delete($id);

        return new WP_REST_Response(['success' => true], 200);
    }

    private function format_question(QnaQuestion $q, bool $include_detail = false): array {
        $product = wc_get_product($q->product_id);
        $answers = $this->answer_repo->find_all_by_question($q->id);

        $data = [
            'id'                => $q->id,
            'product_id'        => $q->product_id,
            'product'           => $product ? [
                'id'        => $product->get_id(),
                'name'      => $product->get_name(),
                'sku'       => $product->get_sku(),
                'price'     => wc_price($product->get_price()),
                'permalink' => $product->get_permalink(),
                'image'     => get_the_post_thumbnail_url($product->get_id(), 'thumbnail') ?: null,
            ] : null,
            'author_name'       => $q->author_name,
            'author_email'      => $q->author_email,
            'author_user_id'    => $q->author_user_id,
            'is_verified_owner' => $q->is_verified_owner,
            'question_text'     => $q->question_text,
            'status'            => $q->status,
            'source'            => $q->source,
            'author_ip'         => $q->author_ip,
            'created_at'        => yayrev_iso8601((string) $q->created_at, false),
            'answers'           => array_map(fn($a) => $this->format_answer($a), $answers),
        ];

        if ($include_detail) {
            $data['asker'] = [
                'user_id'          => $q->author_user_id,
                'name'             => $q->author_name,
                'email'            => $q->author_email,
                'is_verified_owner'=> $q->is_verified_owner,
            ];
            $data['meta'] = [
                'ip_address'  => $q->author_ip,
                'source'      => $q->source,
                'question_id' => $q->id,
            ];
        }

        return $data;
    }

    private function format_answer(QnaAnswer $a): array {
        $user = $a->author_user_id ? get_userdata($a->author_user_id) : null;
        return [
            'id'            => $a->id,
            'question_id'   => $a->question_id,
            'answer_text'   => $a->answer_text,
            'status'        => $a->status,
            'is_official'   => $a->is_official,
            'internal_note' => $a->internal_note,
            'created_at'    => yayrev_iso8601((string) $a->created_at, false),
            'published_at'  => yayrev_iso8601((string) $a->published_at, false),
            'author_name'   => $user ? $user->display_name : '',
        ];
    }
}
