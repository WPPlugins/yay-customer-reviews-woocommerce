<?php
namespace YayRev\Support;

defined('ABSPATH') || exit;

/**
 * ReviewCsvSchema - Canonical CSV column schema shared by product and store
 * review export/import.
 *
 * One normalized row shape covers both review types so the export and import
 * code paths branch by `review_type` at the data layer instead of maintaining
 * two CSV formats. Column order here is also the order written to file.
 */
class ReviewCsvSchema {
    public const TYPE_PRODUCT = 'product';
    public const TYPE_STORE = 'store';

    /**
     * Canonical column list (also the exact header row written on export).
     *
     * No product_id: a numeric post ID is local to the site that produced
     * the CSV, so import matches on SKU then slug only. Files exported before
     * the column was dropped still import — extra columns are ignored.
     */
    public const COLUMNS = [
        'review_type',
        'review_id',
        'source_id',
        'product_sku',
        'product_slug',
        'vendor_id',
        'author_name',
        'author_email',
        'rating',
        'title',
        'content',
        'status',
        'date',
        'verified_purchase',
        'recommend',
        'images',
        'videos',
        'badges',
        'replies',
        'helpful_yes',
        'helpful_no',
    ];

    /**
     * Characters that make a spreadsheet treat a cell as a formula. A
     * customer-authored value starting with one of these must be neutralised
     * before export or opening the CSV in Excel/Sheets executes it.
     */
    private const FORMULA_TRIGGERS = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * Build a blank row (all columns present, empty) so callers only need to
     * set the fields relevant to their review type.
     */
    public static function blank_row(): array {
        return array_fill_keys(self::COLUMNS, '');
    }

    /**
     * Convert an associative row (keyed by COLUMNS) into the ordered array
     * expected by write_line().
     */
    public static function to_csv_line(array $row): array {
        $line = [];
        foreach (self::COLUMNS as $column) {
            $line[] = $row[$column] ?? '';
        }
        return $line;
    }

    /**
     * fputcsv()/fgetcsv() with an empty escape character. PHP's default
     * escape (`\`) is not RFC 4180: a `"` preceded by a backslash isn't
     * doubled, and the `replies` column is JSON where every embedded quote
     * is `\"` — so non-PHP readers (Excel, Sheets, pandas) would see the
     * field end early and shift the rest of the row. Both sides must agree
     * on the escape or PHP itself misreads its own output.
     *
     * @param resource $handle
     */
    public static function write_line($handle, array $fields): void {
        fputcsv($handle, $fields, ',', '"', '');
    }

    /**
     * @param resource $handle
     * @return array|false
     */
    public static function read_line($handle) {
        return fgetcsv($handle, 0, ',', '"', '');
    }

    /**
     * Prefix a formula-looking value with a single quote so spreadsheet
     * tools render it as text. strip_formula_guard() reverses it on import
     * so a round-trip is lossless.
     */
    public static function neutralize_formula(string $value): string {
        if ($value !== '' && in_array($value[0], self::FORMULA_TRIGGERS, true)) {
            return "'" . $value;
        }
        return $value;
    }

    public static function strip_formula_guard(string $value): string {
        if (strlen($value) >= 2 && $value[0] === "'" && in_array($value[1], self::FORMULA_TRIGGERS, true)) {
            return substr($value, 1);
        }
        return $value;
    }

    /**
     * Join a list of URLs/values for a multi-value cell (images, videos,
     * badges). Values are escaped so a literal `|` inside one of them
     * (technically legal in a URL) can't be mistaken for the delimiter on
     * split_list().
     */
    public static function join_list(array $values): string {
        $escaped = array_map(
            fn($v) => self::escape_list_value((string) $v),
            array_filter(array_map('strval', $values), fn($v) => $v !== '')
        );
        return implode('|', $escaped);
    }

    /**
     * Split a multi-value cell back into a list. Scans char-by-char instead
     * of a regex split so an escaped pipe (`\|`, from join_list()) is never
     * treated as a separator.
     */
    public static function split_list(string $value): array {
        if (trim($value) === '') {
            return [];
        }

        $parts = [];
        $current = '';
        $escaped = false;

        foreach (preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY) as $char) {
            if ($escaped) {
                $current .= $char;
                $escaped = false;
            } elseif ($char === '\\') {
                $escaped = true;
            } elseif ($char === '|') {
                $parts[] = $current;
                $current = '';
            } else {
                $current .= $char;
            }
        }
        $parts[] = $current;

        return array_values(array_filter(array_map('trim', $parts), fn($v) => $v !== ''));
    }

    /** Escapes `\` and `|` so join_list()'s delimiter can't collide with the value itself. */
    private static function escape_list_value(string $value): string {
        return str_replace(['\\', '|'], ['\\\\', '\\|'], $value);
    }

    /**
     * `recommend` (StoreReview's "would you recommend this store?") is a
     * tri-state — true/false/never-answered — unlike verified_purchase's
     * plain boolean. Shared here so export/import agree on the encoding.
     */
    public static function tristate_to_string(?bool $value): string {
        if ($value === null) {
            return '';
        }
        return $value ? 'true' : 'false';
    }

    public static function string_to_tristate(string $value): ?bool {
        $value = strtolower(trim($value));
        if ($value === '') {
            return null;
        }
        return in_array($value, ['1', 'true', 'yes', 'y'], true);
    }

    /**
     * Build the `source_id` value used for cross-run/cross-site de-duplication.
     */
    public static function make_source_id(string $review_type, int $review_id): string {
        return $review_type . '-' . $review_id;
    }
}
