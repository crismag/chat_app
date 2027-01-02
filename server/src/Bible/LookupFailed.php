<?php

declare(strict_types=1);

namespace Chat\Bible;

use RuntimeException;

/**
 * Its message is our own diagnosis, for the log. What the person reads is
 * $shown, or the outcome's sentence; nothing the provider said is repeated.
 */
final class LookupFailed extends RuntimeException
{
    public function __construct(
        public readonly Outcome $outcome,
        string $diagnosis = '',
        public readonly ?string $shown = null,
        public readonly ?int $retryAfterSeconds = null,
        public readonly bool $worthRetrying = false,
    ) {
        parent::__construct($diagnosis);
    }
}
