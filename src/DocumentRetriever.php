<?php

declare(strict_types=1);

namespace App;

final class DocumentRetriever
{
    /**
     * @param list<array{id:int,original_filename:string,file_text_content:string}> $documents
     */
    public function buildContext(array $documents, string $question): string
    {
        $chunkSize = max(500, Config::int('RETRIEVAL_CHUNK_CHARS', 1800));
        $topChunks = max(1, Config::int('RETRIEVAL_TOP_CHUNKS', 18));
        $maxContext = max(2000, Config::int('MAX_CONTEXT_CHARS', 50000));
        $terms = $this->queryTerms($question);
        $chunks = [];
        $sequence = 0;

        foreach ($documents as $document) {
            $filename = (string) $document['original_filename'];
            foreach ($this->chunk((string) $document['file_text_content'], $chunkSize) as $index => $text) {
                $chunks[] = [
                    'filename' => $filename,
                    'index' => $index,
                    'text' => $text,
                    'score' => $this->score($text, $question, $terms),
                    'sequence' => $sequence++,
                ];
            }
        }

        usort($chunks, static function (array $a, array $b): int {
            $scoreComparison = $b['score'] <=> $a['score'];
            return $scoreComparison !== 0 ? $scoreComparison : ($a['sequence'] <=> $b['sequence']);
        });

        $selected = array_slice($chunks, 0, $topChunks);
        usort($selected, static fn(array $a, array $b): int => $a['sequence'] <=> $b['sequence']);

        $contextParts = [];
        $used = 0;
        foreach ($selected as $chunk) {
            $part = "[Source: {$chunk['filename']} | Part " . ((int) $chunk['index'] + 1) . "]\n{$chunk['text']}";
            $length = mb_strlen($part, 'UTF-8');

            if ($used + $length > $maxContext) {
                $remaining = $maxContext - $used;
                if ($remaining > 300) {
                    $contextParts[] = mb_substr($part, 0, $remaining, 'UTF-8');
                }
                break;
            }

            $contextParts[] = $part;
            $used += $length + 2;
        }

        return trim(implode("\n\n", $contextParts));
    }

    /** @return list<string> */
    private function chunk(string $text, int $maxChars): array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }

        $paragraphs = preg_split('/\n{2,}/u', $text) ?: [$text];
        $chunks = [];
        $current = '';

        foreach ($paragraphs as $paragraph) {
            $paragraph = trim($paragraph);
            if ($paragraph === '') {
                continue;
            }

            while (mb_strlen($paragraph, 'UTF-8') > $maxChars) {
                if ($current !== '') {
                    $chunks[] = $current;
                    $current = '';
                }

                $piece = mb_substr($paragraph, 0, $maxChars, 'UTF-8');
                $lastSpace = mb_strrpos($piece, ' ', 0, 'UTF-8');
                if ($lastSpace !== false && $lastSpace > (int) ($maxChars * 0.6)) {
                    $piece = mb_substr($piece, 0, $lastSpace, 'UTF-8');
                }
                $chunks[] = trim($piece);
                $paragraph = trim(mb_substr($paragraph, mb_strlen($piece, 'UTF-8'), null, 'UTF-8'));
            }

            $candidate = $current === '' ? $paragraph : $current . "\n\n" . $paragraph;
            if (mb_strlen($candidate, 'UTF-8') <= $maxChars) {
                $current = $candidate;
            } else {
                $chunks[] = $current;
                $current = $paragraph;
            }
        }

        if ($current !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }

    /** @param list<string> $terms */
    private function score(string $text, string $question, array $terms): float
    {
        $haystack = mb_strtolower($text, 'UTF-8');
        $score = 0.0;

        foreach ($terms as $term) {
            $count = mb_substr_count($haystack, $term, 'UTF-8');
            if ($count > 0) {
                $score += 2.0 + min($count, 5) + (mb_strlen($term, 'UTF-8') / 10);
            }
        }

        $normalizedQuestion = trim(mb_strtolower($question, 'UTF-8'));
        if (mb_strlen($normalizedQuestion, 'UTF-8') >= 8 && str_contains($haystack, $normalizedQuestion)) {
            $score += 20;
        }

        return $score;
    }

    /** @return list<string> */
    private function queryTerms(string $question): array
    {
        $stopWords = [
            'about', 'after', 'again', 'also', 'and', 'are', 'can', 'could', 'does', 'from', 'have',
            'how', 'into', 'is', 'it', 'may', 'more', 'of', 'on', 'please', 'that', 'the', 'their',
            'there', 'this', 'to', 'was', 'what', 'when', 'where', 'which', 'who', 'why', 'will', 'with',
            'would', 'you', 'your', 'tell', 'give', 'explain', 'summarize', 'summary',
        ];

        $normalized = mb_strtolower($question, 'UTF-8');
        preg_match_all('/[\p{L}\p{N}_-]{2,}/u', $normalized, $matches);
        $terms = [];

        foreach ($matches[0] ?? [] as $term) {
            if (mb_strlen($term, 'UTF-8') < 3 || in_array($term, $stopWords, true)) {
                continue;
            }
            $terms[$term] = true;
        }

        return array_slice(array_keys($terms), 0, 20);
    }
}
