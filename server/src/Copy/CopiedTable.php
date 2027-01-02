<?php

declare(strict_types=1);

namespace Chat\Copy;

/** What became of one table. */
final class CopiedTable
{
    public int $copied = 0;
    /** @var list<string> Rows that were not copied, and why. */
    public array $leftOut = [];
    /** @var list<string> Rows that were copied without a detail that no longer exists. */
    public array $emptied = [];

    public function __construct(public readonly string $name, public readonly int $found)
    {
    }
}
