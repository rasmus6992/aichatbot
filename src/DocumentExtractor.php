<?php

declare(strict_types=1);

namespace App;

use RuntimeException;
use Smalot\PdfParser\Parser;
use Throwable;

final class DocumentExtractor
{
    /**
     * @param array<string,mixed> $file
     * @return array{original_name:string,mime_type:string,extension:string,file_size:int,sha256:string,text:string}
     */
    public function extract(array $file, ?string $browserExtractedText = null): array
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw new RuntimeException($this->uploadErrorMessage($error));
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        $originalName = Security::cleanFileName((string) ($file['name'] ?? 'document'));
        $size = (int) ($file['size'] ?? 0);
        $maxBytes = Config::int('MAX_UPLOAD_BYTES', 10 * 1024 * 1024);

        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            throw new RuntimeException('The uploaded file could not be verified.');
        }
        if ($size < 1 || $size > $maxBytes) {
            throw new RuntimeException('The file must be between 1 byte and ' . $this->formatBytes($maxBytes) . '.');
        }

        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($extension, ['txt', 'pdf'], true)) {
            throw new RuntimeException('Only .txt and .pdf files are allowed.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) ($finfo->file($tmpPath) ?: 'application/octet-stream');
        $allowedMimes = $extension === 'pdf'
            ? ['application/pdf', 'application/x-pdf', 'application/octet-stream']
            : ['text/plain', 'text/x-plain', 'application/octet-stream'];

        if (!in_array($mime, $allowedMimes, true)) {
            throw new RuntimeException('The file content does not match its extension.');
        }

        if ($extension === 'txt') {
            $text = $this->extractTextFile($tmpPath);
        } else {
            $browserText = is_string($browserExtractedText) ? trim($browserExtractedText) : '';
            $text = $browserText !== ''
                ? $browserText
                : $this->extractPdfFile($tmpPath);
        }

        $text = $this->normalizeText($text);
        if ($text === '') {
            throw new RuntimeException('No readable text was found. Scanned PDFs require OCR before upload.');
        }

        $maxChars = Config::int('MAX_DOCUMENT_CHARS', 5_000_000);
        if (mb_strlen($text, 'UTF-8') > $maxChars) {
            throw new RuntimeException("Extracted text exceeds the configured {$maxChars}-character limit.");
        }

        if (!$this->looksLikeReadableText($text)) {
            throw new RuntimeException(
                'The PDF parser returned unreadable or compressed data instead of document text. '
                . 'Please re-upload using the browser extractor, or convert the PDF to TXT first.'
            );
        }

        return [
            'original_name' => $originalName,
            'mime_type' => $mime,
            'extension' => $extension,
            'file_size' => $size,
            'sha256' => hash_file('sha256', $tmpPath),
            'text' => $text,
        ];
    }

    private function extractTextFile(string $path): string
    {
        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('Unable to read the text file.');
        }
        if (str_contains($content, "\0")) {
            throw new RuntimeException('The uploaded text file appears to be binary.');
        }

        if (!mb_check_encoding($content, 'UTF-8')) {
            $encoding = mb_detect_encoding($content, ['Windows-1252', 'ISO-8859-1', 'ASCII'], true);
            if ($encoding !== false) {
                $content = mb_convert_encoding($content, 'UTF-8', $encoding);
            }
        }

        return $content;
    }

    private function extractPdfFile(string $path): string
    {
        // Prefer the operating-system utility when it is available. It handles
        // font maps and compressed PDF streams far more reliably than a tiny
        // dependency-free parser.
        $pdftotext = $this->extractWithPdftotext($path);
        if ($pdftotext !== null && trim($pdftotext) !== '') {
            return $pdftotext;
        }

        $parserError = null;
        try {
            $parser = new Parser();
            $text = $parser->parseFile($path)->getText();
            if (trim($text) !== '' && $this->looksLikeReadableText($this->normalizeText($text))) {
                return $text;
            }
        } catch (Throwable $exception) {
            $parserError = $exception;
        }

        throw new RuntimeException(
            'Server-side PDF text extraction failed.'
            . ($parserError ? ' The PDF may be encrypted, scanned, malformed, or use unsupported font encoding.' : '')
        );
    }

    private function extractWithPdftotext(string $path): ?string
    {
        if (!function_exists('exec')) {
            return null;
        }

        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        if (in_array('exec', $disabled, true)) {
            return null;
        }

        $checkOutput = [];
        $checkCode = 1;
        @exec('command -v pdftotext 2>/dev/null', $checkOutput, $checkCode);
        if ($checkCode !== 0 || empty($checkOutput[0])) {
            return null;
        }

        $outputPath = tempnam(sys_get_temp_dir(), 'chatbot_pdf_');
        if ($outputPath === false) {
            return null;
        }

        $command = escapeshellcmd((string) $checkOutput[0]) . ' -layout -enc UTF-8 '
            . escapeshellarg($path) . ' ' . escapeshellarg($outputPath) . ' 2>/dev/null';

        $code = 1;
        @exec($command, $unused, $code);
        $content = $code === 0 ? file_get_contents($outputPath) : false;
        @unlink($outputPath);

        return is_string($content) ? $content : null;
    }

    private function normalizeText(string $text): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        }

        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? $text;
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/ *\n */u', "\n", $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;
        return trim($text);
    }

    private function looksLikeReadableText(string $text): bool
    {
        $length = mb_strlen($text, 'UTF-8');
        if ($length < 20) {
            return false;
        }

        preg_match_all('/[\p{L}\p{N}]/u', $text, $alphaNumeric);
        preg_match_all('/\s/u', $text, $spaces);
        preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\p{M}\'’_-]{1,}/u', $text, $words);

        $alphaNumericCount = count($alphaNumeric[0] ?? []);
        $spaceCount = count($spaces[0] ?? []);
        $wordCount = count($words[0] ?? []);

        if ($alphaNumericCount < 10) {
            return false;
        }

        // Most readable documents have repeated word-like sequences. This
        // catches raw compressed stream bytes such as "ZZµº..." without
        // requiring the document to be English-only.
        if ($length >= 80 && $wordCount < 5) {
            return false;
        }

        $readableRatio = ($alphaNumericCount + $spaceCount) / max(1, $length);
        return $readableRatio >= 0.35;
    }

    private function uploadErrorMessage(int $error): string
    {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The uploaded file is too large.',
            UPLOAD_ERR_PARTIAL => 'The file was only partially uploaded.',
            UPLOAD_ERR_NO_FILE => 'Please select a file to upload.',
            UPLOAD_ERR_NO_TMP_DIR => 'The server upload directory is missing.',
            UPLOAD_ERR_CANT_WRITE => 'The server could not write the uploaded file.',
            UPLOAD_ERR_EXTENSION => 'A PHP extension blocked the upload.',
            default => 'The upload failed unexpectedly.',
        };
    }

    private function formatBytes(int $bytes): string
    {
        return number_format($bytes / 1024 / 1024, 1) . ' MB';
    }
}
