<?php

declare(strict_types=1);

namespace Smalot\PdfParser;

final class Document
{
    public function __construct(private readonly string $text)
    {
    }

    public function getText(): string
    {
        return $this->text;
    }
}
