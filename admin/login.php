<?php

declare(strict_types=1);

use App\Auth;
use App\Http;
use App\Security;

require dirname(__DIR__) . '/config/bootstrap.php';
require __DIR__ . '/_helpers.php';

Security::sendSecurityHeaders();
Security::startSession();

if (Auth::check()) {
    Http::redirect('index.php');
}

$error = null;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Please try again.';
    } elseif (Auth::attempt((string) ($_POST['username'] ?? ''), (string) ($_POST['password'] ?? ''))) {
        Http::redirect('index.php');
    } else {
        $error = 'Invalid username or password.';
    }
}

admin_header('Admin login', false);
?>
<div class="flex min-h-screen items-center justify-center px-4 py-12">
    <div class="w-full max-w-md rounded-2xl bg-white p-8 shadow-xl ring-1 ring-slate-200">
        <div class="mb-8">
            <p class="text-sm font-semibold uppercase tracking-wider text-indigo-600">Secure administration</p>
            <h1 class="mt-2 text-3xl font-bold">Sign in</h1>
            <p class="mt-2 text-sm text-slate-500">Manage categories and grounded chatbot documents.</p>
        </div>

        <?php if ($error): ?>
            <div class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                <?= Security::escape($error) ?>
            </div>
        <?php endif; ?>

        <form method="post" class="space-y-5" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
            <div>
                <label for="username" class="mb-1 block text-sm font-semibold">Username</label>
                <input id="username" name="username" type="text" maxlength="100" required autocomplete="username"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2.5 outline-none ring-indigo-200 focus:border-indigo-500 focus:ring-4">
            </div>
            <div>
                <label for="password" class="mb-1 block text-sm font-semibold">Password</label>
                <input id="password" name="password" type="password" required autocomplete="current-password"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2.5 outline-none ring-indigo-200 focus:border-indigo-500 focus:ring-4">
            </div>
            <button class="w-full rounded-lg bg-indigo-600 px-4 py-3 font-semibold text-white hover:bg-indigo-700 focus:outline-none focus:ring-4 focus:ring-indigo-200">
                Sign in
            </button>
        </form>
    </div>
</div>
<?php admin_footer(); ?>
