<?php

declare(strict_types=1);

namespace Chat\Http;

use Chat\Env;

/** Switches that close one feature without taking private writing down. */
enum Capabilities: string
{
    case Registration = 'CHAT_DISABLE_REGISTRATION';
    case PublicSharing = 'CHAT_DISABLE_PUBLIC_SHARING';
    case CommunitySharing = 'CHAT_DISABLE_COMMUNITY_SHARING';
    case CommunityCreation = 'CHAT_DISABLE_COMMUNITY_CREATION';
    case CommunityJoining = 'CHAT_DISABLE_COMMUNITY_JOINING';
    case AiRequests = 'CHAT_DISABLE_AI_REQUESTS';
    case ImageGeneration = 'CHAT_DISABLE_IMAGE_GENERATION';

    public function enabled(Env $env): bool
    {
        return !$env->truthy($this->value);
    }

    public function reason(): string
    {
        return match ($this) {
            self::Registration => 'New accounts are paused for a short while. Nothing you have written is affected.',
            self::PublicSharing => 'Sharing publicly is paused for a short while. Your reflection is saved and unchanged.',
            self::CommunitySharing => 'Sharing to communities is paused for a short while. Your reflection is saved and unchanged.',
            self::CommunityCreation => 'Creating communities is paused for a short while.',
            self::CommunityJoining => 'Joining communities is paused for a short while.',
            self::AiRequests => 'Assistance is paused for a short while. You can keep writing without it.',
            self::ImageGeneration => 'Image creation is paused for a short while.',
        };
    }
}
