<?php

declare(strict_types=1);

use App\Config;
use App\Security;

require __DIR__ . '/config/bootstrap.php';
Security::sendSecurityHeaders();
$appUrl = rtrim((string) Config::get('APP_URL', ''), '/');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>AI Document Chatbot Demo</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px; box-sizing: border-box; background: #f8fafc; color: #0f172a; font-family: Inter, system-ui, sans-serif; }
        main { max-width: 720px; padding: 42px; border: 1px solid #e2e8f0; border-radius: 24px; background: white; box-shadow: 0 20px 60px rgba(15,23,42,.08); }
        h1 { margin-top: 0; font-size: clamp(2rem, 6vw, 3.5rem); line-height: 1.05; }
        p { color: #475569; font-size: 1.05rem; line-height: 1.7; }
        a { color: #4f46e5; font-weight: 700; }
    </style>
</head>
<body>
<main>
    <h1>Grounded AI document chatbot</h1>
    <p>Use the floating icon to test the widget. Add categories and upload TXT or text-based PDF files from the <a href="admin/login.php">admin panel</a>.</p>
</main>
<script src="<?= Security::escape(($appUrl !== '' ? $appUrl : '.') . '/assets/js/widget.js') ?>" data-base-url="<?= Security::escape($appUrl !== '' ? $appUrl : '.') ?>" defer></script>
</body>
</html>
