<?php

declare(strict_types=1);

namespace Chat\Bible;

final class Book
{
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly int $chapters,
    ) {
    }
}
