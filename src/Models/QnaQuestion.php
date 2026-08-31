<?php
namespace YayRev\Models;

defined('ABSPATH') || exit;

class QnaQuestion {
    public const STATUS_PENDING  = 'pending';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_SPAM     = 'spam';

    public int     $id                = 0;
    public int     $product_id        = 0;
    public ?int    $author_user_id    = null;
    public string  $author_name       = '';
    public string  $author_email      = '';
    public string  $author_email_hash = '';
    public string  $question_text     = '';
    public string  $status            = self::STATUS_PENDING;
    public bool    $notify_me         = true;
    public bool    $is_verified_owner = false;
    public string  $author_ip         = '';
    public string  $source            = 'product_page';
    public int     $helpful_yes       = 0;
    public int     $helpful_no        = 0;
    public string  $created_at        = '';
    public string  $updated_at        = '';
    public ?string $published_at      = null;

    public static function from_row(object $row): self {
        $q = new self();
        $q->id                = (int) $row->id;
        $q->product_id        = (int) $row->product_id;
        $q->author_user_id    = isset($row->author_user_id) && $row->author_user_id !== null
            ? (int) $row->author_user_id
            : null;
        $q->author_name       = $row->author_name ?? '';
        $q->author_email      = $row->author_email ?? '';
        $q->author_email_hash = $row->author_email_hash ?? '';
        $q->question_text     = $row->question_text ?? '';
        $q->status            = $row->status ?? self::STATUS_PENDING;
        $q->notify_me         = (bool) ($row->notify_me ?? true);
        $q->is_verified_owner = (bool) ($row->is_verified_owner ?? false);
        $q->author_ip         = $row->author_ip ?? '';
        $q->source            = $row->source ?? 'product_page';
        $q->helpful_yes       = (int) ($row->helpful_yes ?? 0);
        $q->helpful_no        = (int) ($row->helpful_no ?? 0);
        $q->created_at        = $row->created_at ?? '';
        $q->updated_at        = $row->updated_at ?? '';
        $q->published_at      = $row->published_at ?? null;
        return $q;
    }

    public function to_array(): array {
        return [
            'product_id'        => $this->product_id,
            'author_user_id'    => $this->author_user_id,
            'author_name'       => $this->author_name,
            'author_email'      => $this->author_email,
            'author_email_hash' => $this->author_email_hash,
            'question_text'     => $this->question_text,
            'status'            => $this->status,
            'notify_me'         => $this->notify_me ? 1 : 0,
            'is_verified_owner' => $this->is_verified_owner ? 1 : 0,
            'author_ip'         => $this->author_ip,
            'source'            => $this->source,
            'created_at'        => $this->created_at,
            'updated_at'        => $this->updated_at,
            'published_at'      => $this->published_at,
        ];
    }

    public function is_published(): bool {
        return $this->status === self::STATUS_PUBLISHED && $this->published_at !== null;
    }

    public function is_pending(): bool {
        return $this->status === self::STATUS_PENDING;
    }
}
