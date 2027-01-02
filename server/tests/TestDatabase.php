<?php

declare(strict_types=1);

namespace Chat\Tests;

use Chat\Database;
use Chat\Env;
use RuntimeException;

/** One empty database for the whole run. It is emptied, so it must be a test one. */
final class TestDatabase
{
    private static ?Database $db = null;

    public static function env(): Env
    {
        $settings = [];
        foreach (['HOST' => '127.0.0.1', 'PORT' => '3306', 'USER' => 'chat_ci', 'PASSWORD' => 'ci-password', 'DATABASE' => 'chat_ci'] as $name => $default) {
            $settings["MYSQL_{$name}"] = getenv("MYSQL_{$name}") ?: $default;
        }
        return new Env($settings);
    }

    public static function reset(): void
    {
        $name = (string) self::env()->get('MYSQL_DATABASE');
        if (!preg_match('/_(ci|test)$/', $name)) {
            throw new RuntimeException("Refusing to empty \"{$name}\": tests only use a database ending in _ci or _test.");
        }
        $db = self::connection();
        $db->exec("DROP DATABASE `{$name}`");
        $db->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        self::$db = null;
    }

    public static function connection(): Database
    {
        return self::$db ??= Database::connect(self::env());
    }
}
