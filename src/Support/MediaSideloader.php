<?php
namespace YayRev\Support;

defined('ABSPATH') || exit;

/**
 * MediaSideloader - Shared "download a URL into the media library" helper
 * used by both product-review import (Services\ImportService) and
 * store-review import (Premium\StoreReviews\Hooks\StoreReviewCsvHooks).
 *
 * Shared so the size guard below only has to exist in one place.
 */
class MediaSideloader {
    /**
     * Hard cap on a single sideloaded file. `download_url()` has no
     * built-in size limit, so an import CSV pointing at an unexpectedly
     * huge (or malicious) URL would otherwise download it in full before
     * we get a chance to say no — this caps the damage after the fact.
     * Filterable since a store with legitimately large product videos may
     * want to raise it.
     */
    private const MAX_BYTES = 25 * 1024 * 1024; // 25MB

    /**
     * Download $url and sideload it into the media library.
     *
     * @return int|null Attachment ID, or null if the URL was invalid, the
     *                   download failed, it exceeded the size cap, or
     *                   WordPress rejected the file (e.g. wrong MIME type).
     */
    public static function sideload_from_url(string $url): ?int {
        if (empty($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $tmp = download_url($url, 30);

        if (is_wp_error($tmp)) {
            return null;
        }

        $max_bytes = (int) apply_filters('yayrev_media_sideload_max_bytes', self::MAX_BYTES);
        if ($max_bytes > 0 && filesize($tmp) > $max_bytes) {
            @unlink($tmp);
            return null;
        }

        $file_array = [
            'name' => basename(parse_url($url, PHP_URL_PATH)),
            'tmp_name' => $tmp,
        ];

        // Ensure it has an extension
        if (strpos($file_array['name'], '.') === false) {
            $file_array['name'] .= '.jpg';
        }

        $attachment_id = UploadFolder::run(static function () use ($file_array) {
            return media_handle_sideload($file_array, 0);
        });

        if (is_wp_error($attachment_id)) {
            @unlink($tmp);
            return null;
        }

        return $attachment_id;
    }
}
