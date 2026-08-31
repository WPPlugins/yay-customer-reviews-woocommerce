<?php
namespace YayRev\Models;

defined('ABSPATH') || exit;

class QnaAnswer {
    public const STATUS_PUBLISHED    = 'published';
    public const STATUS_PRIVATE_SENT = 'private_sent';
    public const STATUS_HIDDEN       = 'hidden';

    public int     $id              = 0;
    public int     $question_id     = 0;
    public int     $product_id      = 0;
    public int     $author_user_id  = 0;
    public string  $answer_text     = '';
    public string  $status          = self::STATUS_HIDDEN;
    public bool    $is_official     = true;
    public ?string $internal_note   = null;
    public int     $helpful_yes     = 0;
    public int     $helpful_no      = 0;
    public string  $created_at      = '';
    public string  $updated_at      = '';
    public ?string $published_at    = null;

    public static function from_row(object $row): self {
        $a = new self();
        $a->id              = (int) $row->id;
        $a->question_id     = (int) $row->question_id;
        $a->product_id      = (int) $row->product_id;
        $a->author_user_id  = (int) $row->author_user_id;
        $a->answer_text     = $row->answer_text ?? '';
        $a->status          = $row->status ?? self::STATUS_HIDDEN;
        $a->is_official     = (bool) ($row->is_official ?? true);
        $a->internal_note   = $row->internal_note ?? null;
        $a->helpful_yes     = (int) ($row->helpful_yes ?? 0);
        $a->helpful_no      = (int) ($row->helpful_no ?? 0);
        $a->created_at      = $row->created_at ?? '';
        $a->updated_at      = $row->updated_at ?? '';
        $a->published_at    = $row->published_at ?? null;
        return $a;
    }

    public function to_array(): array {
        return [
            'question_id'     => $this->question_id,
            'product_id'      => $this->product_id,
            'author_user_id'  => $this->author_user_id,
            'answer_text'     => $this->answer_text,
            'status'          => $this->status,
            'is_official'     => $this->is_official ? 1 : 0,
            'internal_note'   => $this->internal_note,
            'created_at'      => $this->created_at,
            'updated_at'      => $this->updated_at,
            'published_at'    => $this->published_at,
        ];
    }

    public function is_published(): bool {
        return $this->status === self::STATUS_PUBLISHED;
    }

    public function is_visible_to_public(): bool {
        return in_array($this->status, [self::STATUS_PUBLISHED, self::STATUS_PRIVATE_SENT], true);
    }
}
