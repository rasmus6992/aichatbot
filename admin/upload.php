<?php

declare(strict_types=1);

use App\Auth;
use App\Database;
use App\DocumentExtractor;
use App\Http;
use App\Security;

require dirname(__DIR__) . '/config/bootstrap.php';
require __DIR__ . '/_helpers.php';

Security::sendSecurityHeaders();
Auth::requireAuth();
$pdo = Database::connection();
$error = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Please try again.';
    } else {
        $categoryId = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$categoryId) {
            $error = 'Please select a valid category.';
        } else {
            $categoryCheck = $pdo->prepare('SELECT id FROM categories WHERE id = :id LIMIT 1');
            $categoryCheck->execute(['id' => $categoryId]);
            if (!$categoryCheck->fetch()) {
                $error = 'The selected category does not exist.';
            } else {
                try {
                    $document = (new DocumentExtractor())->extract(
                        $_FILES['document'] ?? [],
                        isset($_POST['client_extracted_text']) ? (string) $_POST['client_extracted_text'] : null
                    );
                    $insert = $pdo->prepare(
                        'INSERT INTO documents
                            (category_id, original_filename, mime_type, file_extension, file_size, file_sha256, file_text_content)
                         VALUES
                            (:category_id, :original_filename, :mime_type, :file_extension, :file_size, :file_sha256, :file_text_content)'
                    );
                    $insert->execute([
                        'category_id' => $categoryId,
                        'original_filename' => $document['original_name'],
                        'mime_type' => $document['mime_type'],
                        'file_extension' => $document['extension'],
                        'file_size' => $document['file_size'],
                        'file_sha256' => $document['sha256'],
                        'file_text_content' => $document['text'],
                    ]);
                    admin_flash('success', 'Document text extracted and saved successfully.');
                    Http::redirect('index.php');
                } catch (PDOException $exception) {
                    $error = $exception->getCode() === '23000'
                        ? 'This exact document has already been uploaded to the selected category.'
                        : 'The document could not be saved.';
                } catch (RuntimeException $exception) {
                    $error = $exception->getMessage();
                }
            }
        }
    }
}

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);
admin_header('Upload document');
?>
<main class="mx-auto max-w-3xl px-4 py-8 sm:px-6 lg:px-8">
    <div class="mb-6"><a href="index.php" class="text-sm font-semibold text-indigo-600 hover:text-indigo-800">← Back to dashboard</a></div>
    <div class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200 sm:p-8">
        <h1 class="text-3xl font-bold">Upload a document</h1>
        <p class="mt-2 text-slate-500">For PDFs, the browser extracts readable text before the form is submitted. The extracted text is stored directly in MySQL.</p>

        <?php if ($error): ?>
            <div class="mt-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"><?= Security::escape($error) ?></div>
        <?php endif; ?>

        <?php if (!$categories): ?>
            <div class="mt-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-4 text-amber-800">Create a category before uploading a document.</div>
        <?php else: ?>
            <form id="document-upload-form" method="post" enctype="multipart/form-data" class="mt-8 space-y-6">
                <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
                <textarea id="client_extracted_text" name="client_extracted_text" class="hidden" aria-hidden="true"></textarea>

                <div>
                    <label for="category_id" class="mb-1 block text-sm font-semibold">Category</label>
                    <select id="category_id" name="category_id" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 outline-none ring-indigo-200 focus:border-indigo-500 focus:ring-4">
                        <option value="">Select a category</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= (int) $category['id'] ?>" <?= ((string) ($_POST['category_id'] ?? '') === (string) $category['id']) ? 'selected' : '' ?>><?= Security::escape((string) $category['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="document" class="mb-1 block text-sm font-semibold">TXT or PDF file</label>
                    <input id="document" name="document" type="file" accept=".txt,.pdf,text/plain,application/pdf" required
                           class="block w-full rounded-lg border border-slate-300 bg-slate-50 px-3 py-3 text-sm file:mr-4 file:rounded-md file:border-0 file:bg-indigo-50 file:px-4 file:py-2 file:font-semibold file:text-indigo-700 hover:file:bg-indigo-100">
                    <p class="mt-2 text-xs text-slate-500">Image-only/scanned PDFs still need OCR. Plain TXT files are read directly by PHP.</p>
                </div>

                <div id="extract-status" class="hidden rounded-xl border px-4 py-3 text-sm" role="status" aria-live="polite"></div>

                <div id="preview-wrap" class="hidden">
                    <div class="mb-2 flex items-center justify-between">
                        <label for="text-preview" class="text-sm font-semibold">Extracted text preview</label>
                        <span id="character-count" class="text-xs text-slate-500"></span>
                    </div>
                    <textarea id="text-preview" readonly rows="8" class="w-full rounded-lg border border-slate-300 bg-slate-50 px-3 py-2 text-sm text-slate-700"></textarea>
                </div>

                <button id="upload-button" class="rounded-lg bg-indigo-600 px-5 py-3 font-semibold text-white hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-60">Extract and save document</button>
            </form>
        <?php endif; ?>
    </div>
</main>

<?php if ($categories): ?>
<script type="module">
const form = document.getElementById('document-upload-form');
const fileInput = document.getElementById('document');
const hiddenText = document.getElementById('client_extracted_text');
const statusBox = document.getElementById('extract-status');
const previewWrap = document.getElementById('preview-wrap');
const preview = document.getElementById('text-preview');
const characterCount = document.getElementById('character-count');
const button = document.getElementById('upload-button');
let alreadyPrepared = false;

function setStatus(message, type = 'info') {
    const styles = {
        info: 'border-indigo-200 bg-indigo-50 text-indigo-700',
        success: 'border-emerald-200 bg-emerald-50 text-emerald-700',
        error: 'border-red-200 bg-red-50 text-red-700'
    };
    statusBox.className = `rounded-xl border px-4 py-3 text-sm ${styles[type] || styles.info}`;
    statusBox.textContent = message;
}

function normalizeText(text) {
    return text
        .replace(/\r\n?/g, '\n')
        .replace(/[ \t]+/g, ' ')
        .replace(/ *\n */g, '\n')
        .replace(/\n{3,}/g, '\n\n')
        .trim();
}

function showPreview(text) {
    preview.value = text.slice(0, 12000);
    characterCount.textContent = `${text.length.toLocaleString()} characters extracted`;
    previewWrap.classList.remove('hidden');
}

async function loadPdfJs() {
    try {
        return await import('https://cdn.jsdelivr.net/npm/pdfjs-dist@5.4.624/build/pdf.mjs');
    } catch (firstError) {
        try {
            return await import('https://unpkg.com/pdfjs-dist@5.4.624/build/pdf.mjs');
        } catch (secondError) {
            throw new Error('PDF extraction library could not be loaded. Check your internet connection or upload a TXT version of the document.');
        }
    }
}

async function extractPageText(page) {
    const content = await page.getTextContent();
    const lines = [];
    let line = [];
    let previousY = null;

    for (const item of content.items) {
        if (!item || typeof item.str !== 'string') continue;
        const y = Array.isArray(item.transform) ? Math.round(item.transform[5]) : null;
        if (previousY !== null && y !== null && Math.abs(y - previousY) > 3 && line.length) {
            lines.push(line.join(' '));
            line = [];
        }
        if (item.str.trim() !== '') line.push(item.str.trim());
        previousY = y;
    }

    if (line.length) lines.push(line.join(' '));
    return lines.join('\n');
}

async function extractPdf(file) {
    const pdfjsLib = await loadPdfJs();
    pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdn.jsdelivr.net/npm/pdfjs-dist@5.4.624/build/pdf.worker.mjs';

    const data = new Uint8Array(await file.arrayBuffer());
    const loadingTask = pdfjsLib.getDocument({
        data,
        cMapUrl: 'https://cdn.jsdelivr.net/npm/pdfjs-dist@5.4.624/cmaps/',
        cMapPacked: true,
        standardFontDataUrl: 'https://cdn.jsdelivr.net/npm/pdfjs-dist@5.4.624/standard_fonts/',
        wasmUrl: 'https://cdn.jsdelivr.net/npm/pdfjs-dist@5.4.624/wasm/'
    });
    const pdf = await loadingTask.promise;
    const pages = [];

    for (let pageNumber = 1; pageNumber <= pdf.numPages; pageNumber += 1) {
        setStatus(`Extracting PDF page ${pageNumber} of ${pdf.numPages}…`);
        const page = await pdf.getPage(pageNumber);
        const text = await extractPageText(page);
        if (text) pages.push(`[Page ${pageNumber}]\n${text}`);
    }

    return normalizeText(pages.join('\n\n'));
}

fileInput.addEventListener('change', () => {
    alreadyPrepared = false;
    hiddenText.value = '';
    preview.value = '';
    previewWrap.classList.add('hidden');
    statusBox.classList.add('hidden');
});

form.addEventListener('submit', async (event) => {
    if (alreadyPrepared) return;

    const file = fileInput.files && fileInput.files[0];
    if (!file) return;

    const isPdf = file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf');
    if (!isPdf) {
        alreadyPrepared = true;
        return;
    }

    event.preventDefault();
    button.disabled = true;
    setStatus('Loading PDF extractor…');

    try {
        const text = await extractPdf(file);
        if (text.length < 20) {
            throw new Error('No readable text was found. This may be a scanned/image-only PDF and requires OCR.');
        }

        hiddenText.value = text;
        showPreview(text);
        setStatus('Readable PDF text extracted successfully. Saving to the database…', 'success');
        alreadyPrepared = true;
        form.requestSubmit();
    } catch (error) {
        button.disabled = false;
        setStatus(error instanceof Error ? error.message : 'PDF text extraction failed.', 'error');
    }
});
</script>
<?php endif; ?>

<?php admin_footer(); ?>
