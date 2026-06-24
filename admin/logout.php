<?php

declare(strict_types=1);

use App\Auth;
use App\Http;
use App\Security;

require dirname(__DIR__) . '/config/bootstrap.php';

Security::sendSecurityHeaders();
Security::startSession();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    Auth::logout();
}

Http::redirect('login.php');
