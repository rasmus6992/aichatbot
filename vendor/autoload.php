<?php

declare(strict_types=1);

/**
 * Self-contained project autoloader.
 *
 * This file is intentionally bundled so the application can run on hosting
 * where Composer cannot be executed. It loads the application's PSR-4 classes
 * plus small compatibility implementations for Dotenv and PDF extraction.
 */

$prefixes = [
    'App\\' => dirname(__DIR__) . '/src/',
    'Dotenv\\' => __DIR__ . '/dotenv/',
    'Smalot\\PdfParser\\' => __DIR__ . '/smalot/pdfparser/',
];

spl_autoload_register(static function (string $class) use ($prefixes): void {
    foreach ($prefixes as $prefix => $baseDir) {
        if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
            continue;
        }

        $relative = substr($class, strlen($prefix));
        $file = $baseDir . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';

        if (is_file($file)) {
            require $file;
        }

        return;
    }
});

return true;
