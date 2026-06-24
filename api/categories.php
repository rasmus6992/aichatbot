<?php

declare(strict_types=1);

use App\Cors;
use App\Database;
use App\Http;
use App\Security;

require dirname(__DIR__) . '/config/bootstrap.php';

Security::sendSecurityHeaders();
Cors::handle();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET, OPTIONS');
    Http::json(['error' => 'Method not allowed.'], 405);
}

try {
    $statement = Database::connection()->query(
        'SELECT c.id, c.name, COUNT(d.id) AS document_count
         FROM categories c
         INNER JOIN documents d ON d.category_id = c.id
         GROUP BY c.id, c.name
         HAVING COUNT(d.id) > 0
         ORDER BY c.name ASC'
    );

    $categories = array_map(
        static fn(array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'document_count' => (int) $row['document_count'],
        ],
        $statement->fetchAll(PDO::FETCH_ASSOC)
    );

    Http::json(['categories' => $categories]);
} catch (Throwable $exception) {
    error_log('[categories.php] ' . $exception->getMessage());
    Http::json(['error' => 'Unable to load categories.'], 500);
}
