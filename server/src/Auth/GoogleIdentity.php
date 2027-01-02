<?php

declare(strict_types=1);

namespace Chat\Auth;

final class GoogleIdentity
{
    public function __construct(
        public readonly string $subject,
        public readonly ?string $email,
        public readonly bool $emailVerified,
    ) {
    }
}
