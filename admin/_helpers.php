<?php

declare(strict_types=1);

use App\Auth;
use App\Security;

function admin_flash(string $type, string $message): void
{
    Security::startSession();
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

/** @return array{type:string,message:string}|null */
function admin_pull_flash(): ?array
{
    Security::startSession();
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : null;
}

function admin_slugify(string $value): string
{
    $value = trim(mb_strtolower($value, 'UTF-8'));
    $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
    $value = is_string($ascii) ? $ascii : $value;
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    $value = trim($value, '-');
    return mb_substr($value !== '' ? $value : 'category', 0, 150);
}

function admin_header(string $title, bool $showNavigation = true): void
{
    $safeTitle = Security::escape($title);
    $username = Security::escape(Auth::username());
    $csrf = Security::escape(Security::csrfToken());
    echo <<<HTML
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>{$safeTitle} | AI Document Chatbot</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-100 text-slate-900">
HTML;

    if ($showNavigation) {
        echo <<<HTML
<nav class="border-b border-slate-200 bg-white shadow-sm">
    <div class="mx-auto flex max-w-7xl items-center justify-between px-4 py-3 sm:px-6 lg:px-8">
        <div class="flex items-center gap-6">
            <a href="index.php" class="text-lg font-bold text-indigo-700">AI Document Chatbot</a>
            <a href="index.php" class="text-sm font-medium text-slate-600 hover:text-indigo-700">Dashboard</a>
            <a href="upload.php" class="text-sm font-medium text-slate-600 hover:text-indigo-700">Upload document</a>
        </div>
        <div class="flex items-center gap-3">
            <span class="hidden text-sm text-slate-500 sm:inline">{$username}</span>
            <form action="logout.php" method="post">
                <input type="hidden" name="csrf_token" value="{$csrf}">
                <button class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Log out</button>
            </form>
        </div>
    </div>
</nav>
HTML;
    }
}

function admin_footer(): void
{
    echo '</body></html>';
}
