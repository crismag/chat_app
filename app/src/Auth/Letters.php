<?php

declare(strict_types=1);

namespace Chat\Auth;

use Chat\Mail\Message;

/** The two messages this application sends. */
final class Letters
{
    public static function reset(string $to, string $origin, string $token): Message
    {
        $link = "{$origin}/reset-password?token=" . rawurlencode($token);
        return new Message($to, 'Set a new C.H.A.T. password', implode("\n", [
            'Somebody asked to set a new password for your C.H.A.T. account.',
            '',
            'Open this link within the hour to choose one:',
            $link,
            '',
            'If that was not you, you can ignore this. Nothing has changed, and your',
            'password still works.',
            '',
            'C.H.A.T. — reflections.crishub.com',
        ]), implode("\n", [
            '<p>Somebody asked to set a new password for your C.H.A.T. account.</p>',
            '<p><a href="' . self::escape($link) . '">Choose a new password</a></p>',
            '<p>The link works for one hour.</p>',
            '<p>If that was not you, you can ignore this. Nothing has changed, and your password still works.</p>',
            '<p>C.H.A.T. — reflections.crishub.com</p>',
        ]));
    }

    public static function verification(string $to, string $origin, string $token): Message
    {
        $link = "{$origin}/verify-email?token=" . rawurlencode($token);
        return new Message($to, 'Confirm your C.H.A.T. email address', implode("\n", [
            'Confirm this address so you can share reflections with other people.',
            '',
            'Open this link within a day:',
            $link,
            '',
            'Until you do, everything still works for writing privately — this only',
            'affects sharing, where other people see your name beside your words.',
            '',
            'If you did not create a C.H.A.T. account, you can ignore this. Nothing',
            'will happen and the address will not be used again.',
            '',
            'C.H.A.T. — reflections.crishub.com',
        ]), implode("\n", [
            '<p>Confirm this address so you can share reflections with other people.</p>',
            '<p><a href="' . self::escape($link) . '">Confirm my email address</a></p>',
            '<p>The link works for a day.</p>',
            '<p>Until you use it everything still works for writing privately — this only affects sharing, where other people see your name beside your words.</p>',
            '<p>If you did not create a C.H.A.T. account, you can ignore this. Nothing will happen and the address will not be used again.</p>',
            '<p>C.H.A.T. — reflections.crishub.com</p>',
        ]));
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE);
    }
}
