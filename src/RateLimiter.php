<?php

declare(strict_types=1);

namespace App;

use PDO;
use RuntimeException;
use Throwable;

final class RateLimiter
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array{allowed:bool,request_id:?int,remaining:int,limit:int} */
    public function reserve(string $ipAddress, int $categoryId, string $question): array
    {
        $limit = max(1, Config::int('RATE_LIMIT_MAX', 30));
        $hours = max(1, Config::int('RATE_LIMIT_WINDOW_HOURS', 24));
        $cutoff = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->modify('-' . $hours . ' hours')
            ->format('Y-m-d H:i:s');
        $lockName = 'chat_rate_' . substr(hash('sha256', $ipAddress), 0, 40);
        $locked = false;

        try {
            $lock = $this->pdo->prepare('SELECT GET_LOCK(:lock_name, 5)');
            $lock->execute(['lock_name' => $lockName]);
            $locked = (int) $lock->fetchColumn() === 1;
            if (!$locked) {
                throw new RuntimeException('Unable to obtain a rate-limit lock.');
            }

            $countStatement = $this->pdo->prepare(
                'SELECT COUNT(*) FROM chat_requests
                 WHERE ip_address = :ip
                   AND requested_at >= :cutoff'
            );
            $countStatement->execute([
                'ip' => $ipAddress,
                'cutoff' => $cutoff,
            ]);
            $count = (int) $countStatement->fetchColumn();

            if ($count >= $limit) {
                return ['allowed' => false, 'request_id' => null, 'remaining' => 0, 'limit' => $limit];
            }

            $insert = $this->pdo->prepare(
                'INSERT INTO chat_requests
                    (ip_address, category_id, question_hash, status, requested_at)
                 VALUES (:ip, :category_id, :question_hash, \'pending\', UTC_TIMESTAMP())'
            );
            $insert->execute([
                'ip' => $ipAddress,
                'category_id' => $categoryId,
                'question_hash' => hash('sha256', $question),
            ]);

            return [
                'allowed' => true,
                'request_id' => (int) $this->pdo->lastInsertId(),
                'remaining' => max(0, $limit - $count - 1),
                'limit' => $limit,
            ];
        } finally {
            if ($locked) {
                try {
                    $release = $this->pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
                    $release->execute(['lock_name' => $lockName]);
                } catch (Throwable) {
                    // The MySQL connection will release the named lock if this cleanup fails.
                }
            }
        }
    }

    /** @param array<string,mixed> $usage */
    public function complete(int $requestId, string $answer, ?string $openAiRequestId, array $usage): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE chat_requests SET
                status = \'completed\',
                answer_chars = :answer_chars,
                openai_request_id = :openai_request_id,
                prompt_tokens = :prompt_tokens,
                completion_tokens = :completion_tokens,
                completed_at = UTC_TIMESTAMP()
             WHERE id = :id'
        );
        $statement->execute([
            'answer_chars' => mb_strlen($answer, 'UTF-8'),
            'openai_request_id' => $openAiRequestId,
            'prompt_tokens' => isset($usage['prompt_tokens']) ? (int) $usage['prompt_tokens'] : null,
            'completion_tokens' => isset($usage['completion_tokens']) ? (int) $usage['completion_tokens'] : null,
            'id' => $requestId,
        ]);
    }

    public function fail(int $requestId): void
    {
        $statement = $this->pdo->prepare(
            "UPDATE chat_requests SET status = 'failed', completed_at = UTC_TIMESTAMP() WHERE id = :id"
        );
        $statement->execute(['id' => $requestId]);
    }
}
