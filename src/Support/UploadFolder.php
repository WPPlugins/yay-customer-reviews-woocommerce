<?php
namespace YayRev\Support;

use YayRev\Contracts\SettingsInterface;

defined('ABSPATH') || exit;

/**
 * UploadFolder - the merchant's own folder for customer uploads.
 *
 * With Settings → Media → "Upload folder" set to e.g. `yay-photos`, review,
 * store-review, survey and imported media land in
 * wp-content/uploads/yay-photos/<year>/<month>/ instead of the site-wide
 * uploads/<year>/<month>/. Only the upload itself runs under the folder: the
 * `upload_dir` filter is added around it and removed straight after, so the
 * rest of the site is untouched. Empty setting = WordPress's default folder.
 */
class UploadFolder {
    /**
     * One folder name, lowercase letters, digits, - and _ only: never a path,
     * so the setting cannot point outside the uploads directory.
     */
    public static function sanitize($value): string {
        if (!is_string($value)) {
            return '';
        }

        return trim((string) preg_replace('/[^a-z0-9_-]+/', '-', strtolower(trim($value))), '-');
    }

    /** The configured folder, or '' for WordPress's default. */
    public static function get(): string {
        $settings = yayrev_container()->get(SettingsInterface::class);

        return self::sanitize($settings->get('media.upload_folder', ''));
    }

    /**
     * Run an upload (wp_handle_upload(), media_handle_sideload() …) with the
     * merchant's folder in effect, and return what it returns.
     *
     * @param callable $upload
     * @return mixed
     */
    public static function run(callable $upload) {
        $folder = self::get();
        if ($folder === '') {
            return $upload();
        }

        $filter = static function (array $dirs) use ($folder): array {
            // subdir is '/2026/11', or '' when year/month folders are off.
            $dirs['subdir'] = '/' . $folder . $dirs['subdir'];
            $dirs['path']   = $dirs['basedir'] . $dirs['subdir'];
            $dirs['url']    = $dirs['baseurl'] . $dirs['subdir'];

            return $dirs;
        };

        add_filter('upload_dir', $filter);
        try {
            return $upload();
        } finally {
            remove_filter('upload_dir', $filter);
        }
    }
}
