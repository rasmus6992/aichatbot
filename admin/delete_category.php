<?php

declare(strict_types=1);

use App\Auth;
use App\Database;
use App\Http;
use App\Security;

require dirname(__DIR__) . '/config/bootstrap.php';
require __DIR__ . '/_helpers.php';

Security::sendSecurityHeaders();
Auth::requireAuth();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    admin_flash('error', 'Invalid delete request.');
    Http::redirect('index.php');
}

$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id) {
    $statement = Database::connection()->prepare('DELETE FROM categories WHERE id = :id');
    $statement->execute(['id' => $id]);
    admin_flash('success', $statement->rowCount() ? 'Category deleted.' : 'Category not found.');
}

Http::redirect('index.php');
