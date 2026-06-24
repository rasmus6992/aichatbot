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
$pdo = Database::connection();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
        admin_flash('error', 'Your session expired. Please try again.');
        Http::redirect('index.php');
    }

    $name = trim((string) ($_POST['name'] ?? ''));
    if ($name === '' || mb_strlen($name, 'UTF-8') > 150) {
        admin_flash('error', 'Category name is required and must be 150 characters or fewer.');
        Http::redirect('index.php');
    }

    $baseSlug = admin_slugify($name);
    $slug = $baseSlug;
    $counter = 2;
    while (true) {
        $check = $pdo->prepare('SELECT id FROM categories WHERE slug = :slug LIMIT 1');
        $check->execute(['slug' => $slug]);
        if (!$check->fetch()) {
            break;
        }
        $slug = mb_substr($baseSlug, 0, 140) . '-' . $counter++;
    }

    try {
        $statement = $pdo->prepare('INSERT INTO categories (name, slug) VALUES (:name, :slug)');
        $statement->execute(['name' => $name, 'slug' => $slug]);
        admin_flash('success', 'Category created successfully.');
    } catch (PDOException $exception) {
        admin_flash('error', $exception->getCode() === '23000' ? 'That category already exists.' : 'Unable to create the category.');
    }

    Http::redirect('index.php');
}

$categories = $pdo->query(
    'SELECT c.id, c.name, c.slug, c.created_at, COUNT(d.id) AS document_count
     FROM categories c
     LEFT JOIN documents d ON d.category_id = c.id
     GROUP BY c.id, c.name, c.slug, c.created_at
     ORDER BY c.name ASC'
)->fetchAll(PDO::FETCH_ASSOC);

$documents = $pdo->query(
    'SELECT d.id, d.original_filename, d.file_extension, d.file_size,
            CHAR_LENGTH(d.file_text_content) AS text_characters, d.created_at, c.name AS category_name
     FROM documents d
     INNER JOIN categories c ON c.id = d.category_id
     ORDER BY d.created_at DESC
     LIMIT 100'
)->fetchAll(PDO::FETCH_ASSOC);

$stats = [
    'categories' => (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn(),
    'documents' => (int) $pdo->query('SELECT COUNT(*) FROM documents')->fetchColumn(),
    'requests' => (int) $pdo->query("SELECT COUNT(*) FROM chat_requests WHERE requested_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 24 HOUR)")->fetchColumn(),
];
$flash = admin_pull_flash();

admin_header('Dashboard');
?>
<main class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
    <?php if ($flash): ?>
        <?php $isSuccess = $flash['type'] === 'success'; ?>
        <div class="mb-6 rounded-xl border px-4 py-3 text-sm <?= $isSuccess ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-red-200 bg-red-50 text-red-700' ?>">
            <?= Security::escape($flash['message']) ?>
        </div>
    <?php endif; ?>

    <div class="mb-8 flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-3xl font-bold tracking-tight">Knowledge dashboard</h1>
            <p class="mt-1 text-slate-500">Manage document categories and monitor chatbot usage.</p>
        </div>
        <a href="upload.php" class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-4 py-2.5 font-semibold text-white hover:bg-indigo-700">Upload document</a>
    </div>

    <section class="mb-8 grid gap-4 sm:grid-cols-3">
        <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200"><p class="text-sm text-slate-500">Categories</p><p class="mt-2 text-3xl font-bold"><?= $stats['categories'] ?></p></div>
        <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200"><p class="text-sm text-slate-500">Documents</p><p class="mt-2 text-3xl font-bold"><?= $stats['documents'] ?></p></div>
        <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200"><p class="text-sm text-slate-500">Questions in 24 hours</p><p class="mt-2 text-3xl font-bold"><?= $stats['requests'] ?></p></div>
    </section>

    <section class="mb-8 grid gap-6 lg:grid-cols-[360px_1fr]">
        <div class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <h2 class="text-xl font-bold">Create category</h2>
            <p class="mt-1 text-sm text-slate-500">Users select a category before asking a question.</p>
            <form method="post" class="mt-5 space-y-4">
                <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
                <div>
                    <label for="name" class="mb-1 block text-sm font-semibold">Category name</label>
                    <input id="name" name="name" type="text" maxlength="150" required placeholder="e.g. HR Policies"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2.5 outline-none ring-indigo-200 focus:border-indigo-500 focus:ring-4">
                </div>
                <button class="w-full rounded-lg bg-slate-900 px-4 py-2.5 font-semibold text-white hover:bg-slate-800">Create category</button>
            </form>
        </div>

        <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
            <div class="border-b border-slate-200 px-6 py-4"><h2 class="text-xl font-bold">Categories</h2></div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-6 py-3">Name</th><th class="px-6 py-3">Documents</th><th class="px-6 py-3">Created</th><th class="px-6 py-3 text-right">Action</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                    <?php if (!$categories): ?>
                        <tr><td colspan="4" class="px-6 py-10 text-center text-slate-500">No categories yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($categories as $category): ?>
                        <tr>
                            <td class="px-6 py-4"><div class="font-semibold"><?= Security::escape((string) $category['name']) ?></div><div class="text-xs text-slate-400"><?= Security::escape((string) $category['slug']) ?></div></td>
                            <td class="px-6 py-4"><?= (int) $category['document_count'] ?></td>
                            <td class="px-6 py-4 text-slate-500"><?= Security::escape((string) $category['created_at']) ?> UTC</td>
                            <td class="px-6 py-4 text-right">
                                <form action="delete_category.php" method="post" onsubmit="return confirm('Delete this category and all its documents?');">
                                    <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
                                    <input type="hidden" name="id" value="<?= (int) $category['id'] ?>">
                                    <button class="font-semibold text-red-600 hover:text-red-800">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <section class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
        <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4"><h2 class="text-xl font-bold">Uploaded documents</h2><span class="text-sm text-slate-500">Latest 100</span></div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-6 py-3">File</th><th class="px-6 py-3">Category</th><th class="px-6 py-3">Size</th><th class="px-6 py-3">Extracted text</th><th class="px-6 py-3">Uploaded</th><th class="px-6 py-3 text-right">Action</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                <?php if (!$documents): ?><tr><td colspan="6" class="px-6 py-10 text-center text-slate-500">No documents uploaded.</td></tr><?php endif; ?>
                <?php foreach ($documents as $document): ?>
                    <tr>
                        <td class="px-6 py-4"><a href="view_document.php?id=<?= (int) $document['id'] ?>" class="font-semibold text-indigo-700 hover:text-indigo-900 hover:underline"><?= Security::escape((string) $document['original_filename']) ?></a><span class="ml-2 rounded bg-slate-100 px-2 py-1 text-xs uppercase text-slate-500"><?= Security::escape((string) $document['file_extension']) ?></span></td>
                        <td class="px-6 py-4"><?= Security::escape((string) $document['category_name']) ?></td>
                        <td class="px-6 py-4 text-slate-500"><?= number_format(((int) $document['file_size']) / 1024, 1) ?> KB</td>
                        <td class="px-6 py-4 text-slate-500"><?= number_format((int) $document['text_characters']) ?> chars</td>
                        <td class="px-6 py-4 text-slate-500"><?= Security::escape((string) $document['created_at']) ?> UTC</td>
                        <td class="px-6 py-4 text-right">
                            <form action="delete_document.php" method="post" onsubmit="return confirm('Delete this document?');">
                                <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
                                <input type="hidden" name="id" value="<?= (int) $document['id'] ?>">
                                <button class="font-semibold text-red-600 hover:text-red-800">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>
<?php admin_footer(); ?>
