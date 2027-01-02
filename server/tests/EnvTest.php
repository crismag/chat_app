<?php

declare(strict_types=1);

namespace Chat\Tests;

use Chat\Env;
use Chat\Http\Capabilities;
use Chat\Http\Origins;
use PHPUnit\Framework\TestCase;

final class EnvTest extends TestCase
{
    public function testItReadsTheHostsOwnFileAndItsNames(): void
    {
        $env = new Env(Env::parse(
            "# comment\r\nDB_NAME=\"chat_database\"\r\nDB_USER='someone'\nMYSQL_USER=first\nDB_PASSWORD=a=b#c\n\nBLANK=\n",
        ));
        self::assertSame('chat_database', $env->get('MYSQL_DATABASE'));
        self::assertSame('first', $env->get('MYSQL_USER'));
        self::assertSame('a=b#c', $env->get('MYSQL_PASSWORD'));
        self::assertNull($env->get('BLANK'));

        $spaced = new Env(Env::parse("SMTP_PASSWORD=\" kept \"\nSMTP_HOST=\" mail.test \"\nEMPTY=\"  \"\n"));
        self::assertSame(' kept ', $spaced->secret('SMTP_PASSWORD'));
        self::assertSame('mail.test', $spaced->get('SMTP_HOST'));
        self::assertNull($spaced->secret('EMPTY'));
    }

    public function testAReleaseIsProductionEvenIfItsFileLeavesThatOut(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($file, "NODE_ENV=\nSMTP_HOST=mail.test\n");
        $env = Env::load($file, ['NODE_ENV' => 'production', 'SMTP_HOST' => 'unused']);
        unlink($file);
        self::assertTrue($env->isProduction());
        self::assertSame('mail.test', $env->get('SMTP_HOST'));
    }

    public function testAMissingSwitchNeverTurnsAnythingOff(): void
    {
        self::assertTrue(Capabilities::Registration->enabled(new Env([])));
        self::assertTrue(Capabilities::Registration->enabled(new Env(['CHAT_DISABLE_REGISTRATION' => 'maybe'])));
        self::assertFalse(Capabilities::Registration->enabled(new Env(['CHAT_DISABLE_REGISTRATION' => ' TRUE '])));
    }

    public function testLinksInMailPointAtTheConfiguredSiteOrNowhere(): void
    {
        $origin = static fn (array $settings): ?string => (new Origins(new Env($settings)))->publicWeb();
        self::assertSame('https://chat.test', $origin(['CHAT_PUBLIC_WEB_ORIGIN' => 'https://chat.test/']));
        self::assertSame(
            'https://chat.test',
            $origin(['CHAT_WEB_ORIGINS' => 'https://localhost,https://chat.test', 'NODE_ENV' => 'production']),
        );
        self::assertNull($origin(['NODE_ENV' => 'production']));
        self::assertSame('http://localhost:5173', $origin([]));
    }
}
