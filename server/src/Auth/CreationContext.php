<?php

declare(strict_types=1);

namespace Chat\Auth;

/** Where an account came from. Arrives from a client, so nothing is trusted. */
final class CreationContext
{
    private const SOURCES = [
        'REFLECTION_CREATE', 'REFLECTION_SAVE', 'CHAT_START',
        'IMAGE_CREATE', 'PASSAGE_SAVE', 'OTHER_PERSISTENT_ACTION',
    ];
    private const PLATFORMS = ['WEB', 'ANDROID', 'IOS'];

    private function __construct(
        public readonly string $source,
        public readonly string $platform,
        public readonly string $deviceClass,
    ) {
    }

    /** @param array<mixed> $body */
    public static function read(array $body, string $deviceClass): self
    {
        $source = $body['creationSource'] ?? null;
        $platform = $body['platform'] ?? null;
        return new self(
            in_array($source, self::SOURCES, true) ? $source : 'OTHER_PERSISTENT_ACTION',
            in_array($platform, self::PLATFORMS, true) ? $platform : 'WEB',
            $deviceClass,
        );
    }
}
