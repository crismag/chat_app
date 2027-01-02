<?php

declare(strict_types=1);

namespace Chat\Auth;

final class Account
{
    public const GUEST = 'ANONYMOUS';
    public const REGISTERED = 'REGISTERED';

    public function __construct(
        /** The database's own key. Never leaves the server. */
        public readonly int $key,
        public readonly string $id,
        public readonly string $type,
        public readonly ?string $email,
        public readonly ?string $guestName,
        public readonly bool $emailVerified,
        public readonly string $createdAt,
    ) {
    }

    public function isGuest(): bool
    {
        return $this->type === self::GUEST;
    }

    public function isRegistered(): bool
    {
        return $this->type === self::REGISTERED;
    }
}
