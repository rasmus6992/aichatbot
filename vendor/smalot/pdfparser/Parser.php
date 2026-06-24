<?php

declare(strict_types=1);

namespace Smalot\PdfParser;

use RuntimeException;

/**
 * Lightweight, dependency-free PDF text extractor for common text-based PDFs.
 * It supports uncompressed and Flate/ASCIIHex/ASCII85 streams and the common
 * Tj/TJ text operators. Scanned/image-only, encrypted and heavily custom-font
 * PDFs still require OCR or the optional pdftotext fallback in the app.
 */
final class Parser
{
    public function parseFile(string $filename): Document
    {
        if (!is_file($filename) || !is_readable($filename)) {
            throw new RuntimeException('The PDF file is not readable.');
        }

        $data = file_get_contents($filename);
        if ($data === false || !str_starts_with($data, '%PDF-')) {
            throw new RuntimeException('The uploaded file is not a valid PDF.');
        }

        return new Document($this->extractText($data));
    }

    private function extractText(string $pdf): string
    {
        $parts = [];

        foreach ($this->extractStreams($pdf) as $stream) {
            $decoded = $this->decodeStream($stream['dictionary'], $stream['data']);
            if ($decoded === null || $decoded === '') {
                continue;
            }

            $text = $this->extractTextOperators($decoded);
            if ($text !== '') {
                $parts[] = $text;
            }
        }

        if ($parts === []) {
            $fallback = $this->extractVisibleStrings($pdf);
            if ($fallback !== '') {
                $parts[] = $fallback;
            }
        }

        $text = implode("\n", $parts);
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/ *\n */u', "\n", $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;

        return trim($text);
    }

    /** @return list<array{dictionary:string,data:string}> */
    private function extractStreams(string $pdf): array
    {
        $streams = [];
        $offset = 0;
        $length = strlen($pdf);

        while ($offset < $length && preg_match('/stream(?:\r\n|\r|\n)/', $pdf, $match, PREG_OFFSET_CAPTURE, $offset)) {
            $streamKeywordPos = $match[0][1];
            $dataStart = $streamKeywordPos + strlen($match[0][0]);
            $dictEnd = strrpos(substr($pdf, 0, $streamKeywordPos), '>>');
            $dictStart = $dictEnd === false ? false : strrpos(substr($pdf, 0, $dictEnd), '<<');
            $dictionary = ($dictStart !== false && $dictEnd !== false)
                ? substr($pdf, $dictStart, ($dictEnd + 2) - $dictStart)
                : '';

            $dataEnd = strpos($pdf, 'endstream', $dataStart);
            if ($dataEnd === false) {
                break;
            }

            $data = substr($pdf, $dataStart, $dataEnd - $dataStart);
            $data = preg_replace('/(?:\r\n|\r|\n)$/', '', $data, 1) ?? $data;

            $streams[] = ['dictionary' => $dictionary, 'data' => $data];
            $offset = $dataEnd + 9;
        }

        return $streams;
    }

    private function decodeStream(string $dictionary, string $data): ?string
    {
        $filters = [];
        if (preg_match('/\/Filter\s*\[(.*?)\]/s', $dictionary, $match)) {
            preg_match_all('/\/([A-Za-z0-9]+)/', $match[1], $names);
            $filters = $names[1] ?? [];
        } elseif (preg_match('/\/Filter\s*\/([A-Za-z0-9]+)/', $dictionary, $match)) {
            $filters = [$match[1]];
        }

        foreach ($filters as $filter) {
            $data = match ($filter) {
                'FlateDecode', 'Fl' => $this->flateDecode($data),
                'ASCIIHexDecode', 'AHx' => $this->asciiHexDecode($data),
                'ASCII85Decode', 'A85' => $this->ascii85Decode($data),
                default => null,
            };

            if ($data === null) {
                return null;
            }
        }

        return $data;
    }

    private function flateDecode(string $data): ?string
    {
        foreach ([
            static fn () => @gzuncompress($data),
            static fn () => @gzinflate($data),
            static fn () => strlen($data) > 2 ? @gzinflate(substr($data, 2)) : false,
            static fn () => function_exists('zlib_decode') ? @zlib_decode($data) : false,
        ] as $decoder) {
            $decoded = $decoder();
            if (is_string($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    private function asciiHexDecode(string $data): ?string
    {
        $data = preg_replace('/\s+/', '', $data) ?? $data;
        $data = rtrim($data, '>');
        if ($data === '' || preg_match('/[^0-9A-Fa-f]/', $data)) {
            return null;
        }
        if (strlen($data) % 2 === 1) {
            $data .= '0';
        }

        $decoded = hex2bin($data);
        return $decoded === false ? null : $decoded;
    }

    private function ascii85Decode(string $data): ?string
    {
        $data = preg_replace('/\s+/', '', $data) ?? $data;
        $data = preg_replace('/^<~/', '', $data) ?? $data;
        $data = preg_replace('/~>$/', '', $data) ?? $data;
        $output = '';
        $group = [];
        $length = strlen($data);

        for ($i = 0; $i < $length; $i++) {
            $char = $data[$i];
            if ($char === 'z' && $group === []) {
                $output .= "\0\0\0\0";
                continue;
            }

            $ord = ord($char);
            if ($ord < 33 || $ord > 117) {
                continue;
            }

            $group[] = $ord - 33;
            if (count($group) === 5) {
                $value = 0;
                foreach ($group as $digit) {
                    $value = ($value * 85) + $digit;
                }
                $output .= pack('N', $value);
                $group = [];
            }
        }

        if ($group !== []) {
            $originalCount = count($group);
            while (count($group) < 5) {
                $group[] = 84;
            }
            $value = 0;
            foreach ($group as $digit) {
                $value = ($value * 85) + $digit;
            }
            $output .= substr(pack('N', $value), 0, $originalCount - 1);
        }

        return $output;
    }

    private function extractTextOperators(string $content): string
    {
        $blocks = [];
        if (preg_match_all('/BT(.*?)ET/s', $content, $matches)) {
            $blocks = $matches[1];
        } elseif (str_contains($content, ' Tj') || str_contains($content, ' TJ')) {
            $blocks = [$content];
        }

        $output = [];
        foreach ($blocks as $block) {
            $line = '';
            $index = 0;
            $length = strlen($block);

            while ($index < $length) {
                $char = $block[$index];

                if ($char === '(') {
                    [$value, $index] = $this->parseLiteralString($block, $index);
                    $operator = $this->nextOperator($block, $index);
                    if (in_array($operator, ['Tj', "'", '"'], true)) {
                        $line .= $this->decodePdfString($value);
                        if ($operator !== 'Tj') {
                            $line .= "\n";
                        }
                    }
                    continue;
                }

                if ($char === '<' && ($index + 1 >= $length || $block[$index + 1] !== '<')) {
                    $end = strpos($block, '>', $index + 1);
                    if ($end !== false) {
                        $hex = preg_replace('/\s+/', '', substr($block, $index + 1, $end - $index - 1)) ?? '';
                        if ($hex !== '') {
                            if (strlen($hex) % 2 === 1) {
                                $hex .= '0';
                            }
                            $binary = hex2bin($hex);
                            if ($binary !== false && $this->nextOperator($block, $end + 1) === 'Tj') {
                                $line .= $this->decodePdfString($binary);
                            }
                        }
                        $index = $end + 1;
                        continue;
                    }
                }

                if ($char === '[') {
                    $end = $this->findArrayEnd($block, $index);
                    if ($end !== null && $this->nextOperator($block, $end + 1) === 'TJ') {
                        $arrayBody = substr($block, $index + 1, $end - $index - 1);
                        $line .= $this->extractArrayStrings($arrayBody);
                        $index = $end + 1;
                        continue;
                    }
                }

                if (substr($block, $index, 2) === 'Td' || substr($block, $index, 2) === 'TD' || substr($block, $index, 2) === 'T*') {
                    if ($line !== '' && !str_ends_with($line, "\n")) {
                        $line .= "\n";
                    }
                }

                $index++;
            }

            $line = trim($line);
            if ($line !== '') {
                $output[] = $line;
            }
        }

        return implode("\n", $output);
    }

    /** @return array{0:string,1:int} */
    private function parseLiteralString(string $content, int $start): array
    {
        $result = '';
        $depth = 1;
        $escaped = false;
        $length = strlen($content);

        for ($i = $start + 1; $i < $length; $i++) {
            $char = $content[$i];

            if ($escaped) {
                if (preg_match('/[0-7]/', $char)) {
                    $octal = $char;
                    for ($j = 0; $j < 2 && $i + 1 < $length && preg_match('/[0-7]/', $content[$i + 1]); $j++) {
                        $octal .= $content[++$i];
                    }
                    $result .= chr(octdec($octal));
                } else {
                    $result .= match ($char) {
                        'n' => "\n",
                        'r' => "\r",
                        't' => "\t",
                        'b' => "\x08",
                        'f' => "\x0C",
                        "\n" => '',
                        "\r" => '',
                        default => $char,
                    };
                }
                $escaped = false;
                continue;
            }

            if ($char === '\\') {
                $escaped = true;
                continue;
            }
            if ($char === '(') {
                $depth++;
                $result .= $char;
                continue;
            }
            if ($char === ')') {
                $depth--;
                if ($depth === 0) {
                    return [$result, $i + 1];
                }
                $result .= $char;
                continue;
            }

            $result .= $char;
        }

        return [$result, $length];
    }

    private function findArrayEnd(string $content, int $start): ?int
    {
        $depth = 1;
        $literalDepth = 0;
        $escaped = false;
        $length = strlen($content);

        for ($i = $start + 1; $i < $length; $i++) {
            $char = $content[$i];
            if ($literalDepth > 0) {
                if ($escaped) {
                    $escaped = false;
                } elseif ($char === '\\') {
                    $escaped = true;
                } elseif ($char === '(') {
                    $literalDepth++;
                } elseif ($char === ')') {
                    $literalDepth--;
                }
                continue;
            }

            if ($char === '(') {
                $literalDepth = 1;
            } elseif ($char === '[') {
                $depth++;
            } elseif ($char === ']') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }

        return null;
    }

    private function extractArrayStrings(string $arrayBody): string
    {
        $result = '';
        $index = 0;
        $length = strlen($arrayBody);

        while ($index < $length) {
            if ($arrayBody[$index] === '(') {
                [$value, $index] = $this->parseLiteralString($arrayBody, $index);
                $result .= $this->decodePdfString($value);
                continue;
            }

            if ($arrayBody[$index] === '<') {
                $end = strpos($arrayBody, '>', $index + 1);
                if ($end !== false) {
                    $hex = preg_replace('/\s+/', '', substr($arrayBody, $index + 1, $end - $index - 1)) ?? '';
                    if ($hex !== '') {
                        if (strlen($hex) % 2 === 1) {
                            $hex .= '0';
                        }
                        $binary = hex2bin($hex);
                        if ($binary !== false) {
                            $result .= $this->decodePdfString($binary);
                        }
                    }
                    $index = $end + 1;
                    continue;
                }
            }

            // Large positive kerning values often indicate a visual word gap.
            if (preg_match('/\G\s*(-?\d+(?:\.\d+)?)/A', $arrayBody, $number, 0, $index)) {
                if ((float) $number[1] < -180 && $result !== '' && !str_ends_with($result, ' ')) {
                    $result .= ' ';
                }
                $index += strlen($number[0]);
                continue;
            }

            $index++;
        }

        return $result;
    }

    private function nextOperator(string $content, int $offset): string
    {
        if (preg_match('/\G\s*(Tj|TJ|\'|")/A', $content, $match, 0, $offset)) {
            return $match[1];
        }

        return '';
    }

    private function decodePdfString(string $value): string
    {
        if (str_starts_with($value, "\xFE\xFF")) {
            $converted = $this->convertEncoding(substr($value, 2), 'UTF-8', 'UTF-16BE');
            return $converted ?? '';
        }
        if (str_starts_with($value, "\xFF\xFE")) {
            $converted = $this->convertEncoding(substr($value, 2), 'UTF-8', 'UTF-16LE');
            return $converted ?? '';
        }

        if ($this->isUtf8($value)) {
            return $value;
        }

        return $this->convertEncoding($value, 'UTF-8', 'Windows-1252') ?? $value;
    }

    private function isUtf8(string $value): bool
    {
        if (function_exists('mb_check_encoding')) {
            return mb_check_encoding($value, 'UTF-8');
        }

        return preg_match('//u', $value) === 1;
    }

    private function convertEncoding(string $value, string $to, string $from): ?string
    {
        if (function_exists('mb_convert_encoding')) {
            $converted = @mb_convert_encoding($value, $to, $from);
            return is_string($converted) ? $converted : null;
        }
        if (function_exists('iconv')) {
            $converted = @iconv($from, $to . '//IGNORE', $value);
            return is_string($converted) ? $converted : null;
        }

        return null;
    }

    private function textLength(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }

    private function extractVisibleStrings(string $pdf): string
    {
        $result = [];
        $index = 0;
        $length = strlen($pdf);

        while ($index < $length) {
            if ($pdf[$index] !== '(') {
                $index++;
                continue;
            }

            [$value, $index] = $this->parseLiteralString($pdf, $index);
            $decoded = trim($this->decodePdfString($value));
            if ($this->textLength($decoded) >= 2 && preg_match('/[\p{L}\p{N}]/u', $decoded)) {
                $result[] = $decoded;
            }
        }

        return implode("\n", array_values(array_unique($result)));
    }
}
