<?php

declare(strict_types=1);

use App\Database;

require dirname(__DIR__) . '/config/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$username = trim((string) ($argv[1] ?? ''));
$password = (string) ($argv[2] ?? '');

if ($username === '' || $password === '') {
    fwrite(STDERR, "Usage: php scripts/create_admin.php <username> <password>\n");
    exit(1);
}

if (mb_strlen($username) > 100) {
    fwrite(STDERR, "Username must be 100 characters or fewer.\n");
    exit(1);
}

if (strlen($password) < 12) {
    fwrite(STDERR, "Password must contain at least 12 characters.\n");
    exit(1);
}

$pdo = Database::connection();
$statement = $pdo->prepare(
    'INSERT INTO admin_users (username, password_hash, is_active)
     VALUES (:username, :password_hash, 1)
     ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), is_active = 1'
);
$statement->execute([
    'username' => $username,
    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
]);

fwrite(STDOUT, "Admin user created or updated successfully.\n");
