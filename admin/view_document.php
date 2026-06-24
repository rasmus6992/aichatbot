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

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) {
    Http::redirect('index.php');
}

$statement = Database::connection()->prepare(
    'SELECT d.id, d.original_filename, d.file_extension, d.file_size, d.file_text_content, d.created_at,
            c.name AS category_name
     FROM documents d
     INNER JOIN categories c ON c.id = d.category_id
     WHERE d.id = :id
     LIMIT 1'
);
$statement->execute(['id' => $id]);
$document = $statement->fetch(PDO::FETCH_ASSOC);
if (!$document) {
    Http::redirect('index.php');
}

$text = (string) $document['file_text_content'];
$previewLimit = 100000;
$isTruncated = mb_strlen($text, 'UTF-8') > $previewLimit;
$preview = $isTruncated ? mb_substr($text, 0, $previewLimit, 'UTF-8') : $text;

admin_header('Document text preview');
?>
<main class="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
    <div class="mb-6"><a href="index.php" class="text-sm font-semibold text-indigo-600 hover:text-indigo-800">← Back to dashboard</a></div>
    <div class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200 sm:p-8">
        <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
            <div>
                <h1 class="break-all text-2xl font-bold"><?= Security::escape((string) $document['original_filename']) ?></h1>
                <p class="mt-1 text-sm text-slate-500">
                    Category: <?= Security::escape((string) $document['category_name']) ?> ·
                    <?= number_format(mb_strlen($text, 'UTF-8')) ?> text characters
                </p>
            </div>
        </div>

        <?php if ($isTruncated): ?>
            <div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">Preview is limited to the first <?= number_format($previewLimit) ?> characters.</div>
        <?php endif; ?>

        <pre class="mt-6 max-h-[70vh] overflow-auto whitespace-pre-wrap break-words rounded-xl border border-slate-200 bg-slate-950 p-5 text-sm leading-6 text-slate-100"><?= Security::escape($preview) ?></pre>
    </div>
</main>
<?php admin_footer(); ?>
