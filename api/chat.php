<?php

declare(strict_types=1);

use App\Config;
use App\Cors;
use App\Database;
use App\DocumentRetriever;
use App\Http;
use App\OpenAIClient;
use App\RateLimiter;
use App\Security;

require dirname(__DIR__) . '/config/bootstrap.php';

Security::sendSecurityHeaders();
Cors::handle();

function getGeneralChatReply(string $question): ?string
{
    $message = mb_strtolower(trim($question), 'UTF-8');

    // Remove punctuation and extra spaces.
    $message = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $message) ?? $message;
    $message = preg_replace('/\s+/u', ' ', $message) ?? $message;
    $message = trim($message);

    $greetings = [
        'hi',
        'hii',
        'hiii',
        'hello',
        'hello there',
        'hey',
        'hey there',
        'hiya',
        'namaste',
        'good morning',
        'good afternoon',
        'good evening',
    ];

    if (in_array($message, $greetings, true)) {
        return 'Hello! I can share details and answer questions based on the documents uploaded under your selected category. Please ask me anything related to those documents.';
    }

    $capabilityPatterns = [
        '/^what can you do$/u',
        '/^what can you do for me$/u',
        '/^how can you help$/u',
        '/^how can you help me$/u',
        '/^what can you help me with$/u',
        '/^what can i ask$/u',
        '/^what can i ask you$/u',
        '/^tell me what you can do$/u',
        '/^who are you$/u',
        '/^what is this$/u',
        '/^what is this chatbot$/u',
        '/^help$/u',
    ];

    foreach ($capabilityPatterns as $pattern) {
        if (preg_match($pattern, $message) === 1) {
            return 'I can answer questions using the documents uploaded under your selected category. You can ask about policies, procedures, products, services, terms, instructions, or any other information available in those documents.';
        }
    }

    $thanks = [
        'thanks',
        'thank you',
        'thanks a lot',
        'thank you so much',
    ];

    if (in_array($message, $thanks, true)) {
        return 'You are welcome! You can ask another question related to the selected documents.';
    }

    $farewells = [
        'bye',
        'goodbye',
        'see you',
        'see you later',
    ];

    if (in_array($message, $farewells, true)) {
        return 'Goodbye! You can return anytime to ask questions about the available documents.';
    }

    return null;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST, OPTIONS');
    Http::json(['error' => 'Method not allowed.'], 405);
}

$contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
if (!str_starts_with($contentType, 'application/json')) {
    Http::json(['error' => 'Content-Type must be application/json.'], 415);
}

$input = Http::jsonInput();
$categoryId = filter_var($input['category_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$question = trim((string) ($input['message'] ?? ''));
$question = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $question) ?? '';

if (!$categoryId) {
    Http::json(['error' => 'Please select a valid category.'], 422);
}
if ($question === '') {
    Http::json(['error' => 'Please enter a question.'], 422);
}
if (mb_strlen($question, 'UTF-8') > 1000) {
    Http::json(['error' => 'Question must be 1000 characters or fewer.'], 422);
}

$pdo = null;
$rateLimiter = null;
$requestId = null;

try {
    $pdo = Database::connection();

    $categoryStatement = $pdo->prepare('SELECT id, name FROM categories WHERE id = :id LIMIT 1');
    $categoryStatement->execute(['id' => $categoryId]);
    $category = $categoryStatement->fetch(PDO::FETCH_ASSOC);
 if (!$category) {
    Http::json(['error' => 'The selected category does not exist.'], 404);
}

/*
|--------------------------------------------------------------------------
| Handle greetings and general chatbot questions locally
|--------------------------------------------------------------------------
| These messages do not require document retrieval or an OpenAI request.
*/
$generalReply = getGeneralChatReply($question);

if ($generalReply !== null) {
    Http::json([
        'answer' => $generalReply,
        'remaining' => null,
        'category' => (string) $category['name'],
    ]);
}

$documentCountStatement = $pdo->prepare('SELECT COUNT(*) FROM documents WHERE category_id = :category_id');
    $documentCountStatement->execute(['category_id' => $categoryId]);
    if ((int) $documentCountStatement->fetchColumn() === 0) {
        Http::json(['error' => 'No documents are available for this category.'], 422);
    }

    $ipAddress = Http::clientIp();
    $rateLimiter = new RateLimiter($pdo);
    $reservation = $rateLimiter->reserve($ipAddress, (int) $categoryId, $question);

    if (!$reservation['allowed']) {
        Http::json([
            'error' => 'Rate limit exceeded. Maximum ' . $reservation['limit'] . ' questions per day.',
            'remaining' => 0,
        ], 429);
    }

    $requestId = $reservation['request_id'];

    $documentStatement = $pdo->prepare(
        'SELECT id, original_filename, file_text_content
         FROM documents
         WHERE category_id = :category_id
         ORDER BY id ASC'
    );
    $documentStatement->execute(['category_id' => $categoryId]);
    $documents = $documentStatement->fetchAll(PDO::FETCH_ASSOC);

    $context = (new DocumentRetriever())->buildContext($documents, $question);
    $fallback = 'I am sorry, but I cannot find that information in the provided documents.';

    if ($context === '') {
        $rateLimiter->complete((int) $requestId, $fallback, null, []);
        Http::json([
            'answer' => $fallback,
            'remaining' => $reservation['remaining'],
            'category' => (string) $category['name'],
        ]);
    }

    $result = (new OpenAIClient())->answer($context, $question);
    $rateLimiter->complete(
        (int) $requestId,
        $result['answer'],
        $result['request_id'],
        $result['usage']
    );

    Http::json([
        'answer' => $result['answer'],
        'remaining' => $reservation['remaining'],
        'category' => (string) $category['name'],
    ]);
} catch (Throwable $exception) {
    if ($rateLimiter instanceof RateLimiter && is_int($requestId)) {
        try {
            $rateLimiter->fail($requestId);
        } catch (Throwable) {
            // Preserve the original exception.
        }
    }

    error_log('[chat.php] ' . $exception->getMessage());
    $message = Config::bool('APP_DEBUG', false)
        ? $exception->getMessage()
        : 'The chatbot is temporarily unavailable. Please try again.';
    Http::json(['error' => $message], 502);
}
