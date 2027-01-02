<?php

declare(strict_types=1);

namespace Chat\Auth;

final class Passwords
{
    public const MINIMUM = 8;
    /** The hash of a random value nobody kept. */
    private const NOBODY = '$argon2id$v=19$m=65536,t=4,p=1$Yi9VWjgwWGRsT201TmxlQg$S5YqeCW4I0cPAuJk4z4JNkBGAzA5t5nk9fhxTKzDlOw';

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_ARGON2ID);
    }

    /**
     * Without a hash there is no account, and the answer is no. It is still
     * worked out in full, so a missing account is not quicker to refuse.
     */
    public static function verify(?string $hash, string $password): bool
    {
        return password_verify($password, self::inOrder($hash ?? self::NOBODY)) && $hash !== null;
    }

    /**
     * The Node library writes its settings as m,p,t and PHP reads only m,t,p.
     * Same hash, same password; without this every existing password fails.
     */
    private static function inOrder(string $hash): string
    {
        return (string) preg_replace('/\$m=(\d+),p=(\d+),t=(\d+)\$/', '$m=$1,t=$3,p=$2$', $hash);
    }
}
