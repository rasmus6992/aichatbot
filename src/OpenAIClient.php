<?php

declare(strict_types=1);

namespace App;

use RuntimeException;

final class OpenAIClient
{
    private const SYSTEM_PROMPT = "You are a strict assistant. Answer the user's question ONLY using the provided context. If the answer cannot be found in the context, reply exactly with: 'I am sorry, but I cannot find that information in the provided documents.' Do not use any outside knowledge.";

    /** @return array{answer:string,request_id:?string,usage:array<string,mixed>} */
    public function answer(string $context, string $question): array
    {
        $apiKey = Config::get('OPENAI_API_KEY');
        if (!$apiKey) {
            throw new RuntimeException('OPENAI_API_KEY is not configured.');
        }

        $payload = [
            'model' => Config::get('OPENAI_MODEL', 'gpt-4o-mini'),
            'messages' => [
                ['role' => 'system', 'content' => self::SYSTEM_PROMPT],
                [
                    'role' => 'user',
                    'content' => "<context>\n{$context}\n</context>\n\n<question>\n{$question}\n</question>",
                ],
            ],
            'temperature' => 0.1,
            'max_completion_tokens' => Config::int('OPENAI_MAX_OUTPUT_TOKENS', 500),
        ];

        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        if ($ch === false) {
            throw new RuntimeException('Unable to initialize the OpenAI request.');
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => Config::int('OPENAI_TIMEOUT_SECONDS', 45),
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $apiKey,
                'Content-Type: application/json',
                'Accept: application/json',
                'User-Agent: PHP-AI-Document-Chatbot/1.0',
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);

        $body = curl_exec($ch);
        $curlError = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $requestId = null;
        curl_close($ch);

        if ($body === false) {
            throw new RuntimeException('OpenAI network request failed: ' . $curlError);
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('OpenAI returned an invalid JSON response.');
        }

        if ($status < 200 || $status >= 300) {
            $message = (string) ($decoded['error']['message'] ?? 'OpenAI request failed.');
            throw new RuntimeException($message);
        }

        $answer = trim((string) ($decoded['choices'][0]['message']['content'] ?? ''));
        if ($answer === '') {
            throw new RuntimeException('OpenAI returned an empty answer.');
        }

        return [
            'answer' => $answer,
            'request_id' => isset($decoded['id']) ? (string) $decoded['id'] : $requestId,
            'usage' => is_array($decoded['usage'] ?? null) ? $decoded['usage'] : [],
        ];
    }
}
