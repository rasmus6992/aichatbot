<?php

declare(strict_types=1);

namespace Dotenv;

use RuntimeException;

/**
 * Small Dotenv-compatible loader used by this project when Composer is not
 * available. It supports KEY=value, quoted values, comments and ${VAR}
 * interpolation, which covers the supplied .env.example format.
 */
final class Dotenv
{
    /** @var list<string> */
    private array $paths;
    private string $filename;

    /** @param string|list<string> $paths */
    private function __construct(string|array $paths, string $filename = '.env')
    {
        $this->paths = is_array($paths) ? array_values($paths) : [$paths];
        $this->filename = $filename;
    }

    /** @param string|list<string> $paths */
    public static function createImmutable(string|array $paths, string $name = '.env'): self
    {
        return new self($paths, $name);
    }

    /** @return array<string,string> */
    public function load(): array
    {
        $file = $this->findFile();
        if ($file === null) {
            throw new RuntimeException('Unable to read the environment file.');
        }

        return $this->loadFile($file);
    }

    /** @return array<string,string> */
    public function safeLoad(): array
    {
        $file = $this->findFile();
        return $file === null ? [] : $this->loadFile($file);
    }

    private function findFile(): ?string
    {
        foreach ($this->paths as $path) {
            $candidate = rtrim($path, '/\\') . DIRECTORY_SEPARATOR . $this->filename;
            if (is_file($candidate) && is_readable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /** @return array<string,string> */
    private function loadFile(string $file): array
    {
        $lines = file($file, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new RuntimeException('Unable to read the environment file.');
        }

        $loaded = [];
        foreach ($lines as $lineNumber => $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (str_starts_with($line, 'export ')) {
                $line = trim(substr($line, 7));
            }

            $equals = strpos($line, '=');
            if ($equals === false) {
                continue;
            }

            $key = trim(substr($line, 0, $equals));
            $raw = trim(substr($line, $equals + 1));

            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
                throw new RuntimeException('Invalid environment key on line ' . ($lineNumber + 1) . '.');
            }

            $value = $this->parseValue($raw);
            $value = preg_replace_callback('/\$\{([A-Za-z_][A-Za-z0-9_]*)\}/', static function (array $match) use ($loaded): string {
                $name = $match[1];
                $existing = $_ENV[$name] ?? $_SERVER[$name] ?? $loaded[$name] ?? '';
                return is_scalar($existing) ? (string) $existing : '';
            }, $value) ?? $value;

            // Immutable behaviour: do not replace existing server variables.
            if (!array_key_exists($key, $_ENV) && !array_key_exists($key, $_SERVER) && getenv($key) === false) {
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }

            $loaded[$key] = $value;
        }

        return $loaded;
    }

    private function parseValue(string $raw): string
    {
        if ($raw === '') {
            return '';
        }

        $first = $raw[0];
        if ($first === '"' || $first === "'") {
            $quote = $first;
            $value = '';
            $escaped = false;
            $length = strlen($raw);

            for ($i = 1; $i < $length; $i++) {
                $char = $raw[$i];
                if ($quote === '"' && $escaped) {
                    $value .= match ($char) {
                        'n' => "\n",
                        'r' => "\r",
                        't' => "\t",
                        '"' => '"',
                        '\\' => '\\',
                        default => '\\' . $char,
                    };
                    $escaped = false;
                    continue;
                }

                if ($quote === '"' && $char === '\\') {
                    $escaped = true;
                    continue;
                }

                if ($char === $quote) {
                    return $value;
                }

                $value .= $char;
            }

            return $value;
        }

        // Remove an inline comment only when it is preceded by whitespace.
        $raw = preg_replace('/\s+#.*$/', '', $raw) ?? $raw;
        return trim($raw);
    }
}
