<?php

declare(strict_types=1);

namespace Chat\Auth;

final class GuestNames
{
    private const ADJECTIVES = [
        'Quiet', 'Gentle', 'Golden', 'Still', 'Kind', 'Morning', 'Little', 'Bright',
        'Steady', 'Patient', 'Humble', 'Faithful', 'Evening', 'Distant', 'Open', 'Warm',
    ];
    private const NOUNS = [
        'Cedar', 'River', 'Sparrow', 'Harbor', 'Lantern', 'Olive', 'Mustard', 'Vine',
        'Meadow', 'Anchor', 'Willow', 'Beacon', 'Thicket', 'Fountain', 'Almond', 'Shepherd',
    ];

    public static function random(): string
    {
        return self::ADJECTIVES[random_int(0, count(self::ADJECTIVES) - 1)]
            . self::NOUNS[random_int(0, count(self::NOUNS) - 1)];
    }
}
