<?php

declare(strict_types=1);

namespace App;

final class Cors
{
    public static function handle(): void
    {
        $origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
        $allowed = Config::csv('ALLOWED_ORIGINS');
        $appOrigin = self::appOrigin();

        if ($appOrigin !== null && !in_array($appOrigin, $allowed, true)) {
            $allowed[] = $appOrigin;
        }

        if ($origin !== '') {
            if (in_array('*', $allowed, true)) {
                header('Access-Control-Allow-Origin: *');
            } elseif (in_array($origin, $allowed, true)) {
                header('Access-Control-Allow-Origin: ' . $origin);
                header('Vary: Origin');
            } else {
                Http::json(['error' => 'Origin is not allowed.'], 403);
            }
        }

        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
        header('Access-Control-Max-Age: 86400');

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
    }

    private static function appOrigin(): ?string
    {
        $url = Config::get('APP_URL');
        if (!$url) {
            return null;
        }

        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        $origin = strtolower((string) $parts['scheme']) . '://' . strtolower((string) $parts['host']);
        if (isset($parts['port'])) {
            $origin .= ':' . (int) $parts['port'];
        }

        return $origin;
    }
}
