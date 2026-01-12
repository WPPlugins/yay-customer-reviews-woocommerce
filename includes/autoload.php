<?php
/**
 * PSR-4 Autoloader for YayRev namespace
 */

defined('ABSPATH') || exit;

spl_autoload_register(function ($class) {
    $prefix = 'YayRev\\';
    $base_dir = YAYREV_PLUGIN_DIR . 'src/';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relative_class = substr($class, $len);
    $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';

    if (file_exists($file)) {
        require $file;
    }
});
