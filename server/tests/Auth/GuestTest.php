<?php

declare(strict_types=1);

namespace Chat\Tests\Auth;

use Chat\Auth\GuestMerge;
use Chat\Ids;
use Chat\Tests\ApiTestCase;

final class GuestTest extends ApiTestCase
{
    public function testContinuingAsAGuestMakesOneAccountForOneBrowser(): void
    {
        $browser = $this->browser();
        $first = $browser->post('/api/auth/guest', ['creationSource' => 'CHAT_START', 'platform' => 'PHONE'], ['Sec-CH-UA-Mobile' => '?1']);
        self::assertSame(201, $first->status);
        self::assertSame('ANONYMOUS', $first->json['accountType']);
        self::assertNull($first->json['email']);
        self::assertMatchesRegularExpression('/^[A-Z][a-z]+[A-Z][a-z]+-\d+$/', $first->json['guestName']);

        $again = $browser->post('/api/auth/guest');
        self::assertSame(200, $again->status);
        self::assertSame($first->json, $again->json);

        $row = $this->db->one('SELECT creation_source, platform, device_class FROM users WHERE public_uuid = ?', [$first->json['id']]);
        self::assertSame(['creation_source' => 'CHAT_START', 'platform' => 'WEB', 'device_class' => 'MOBILE'], $row);
    }

    public function testAGuestIsRecognisedAfterTheSessionEnds(): void
    {
        [$browser, $id] = $this->guest();
        unset($browser->cookies['chat_session']);
        self::assertSame($id, $browser->get('/api/auth/me')->json['id']);
        self::assertArrayHasKey('chat_session', $browser->cookies);
    }

    public function testRegisteringKeepsTheGuestsAccountAndReflections(): void
    {
        [$browser, $id] = $this->guest();
        $this->writeReflection($id);
        $reply = $browser->post('/api/auth/register', ['email' => $this->email(), 'password' => self::PASSWORD]);

        self::assertSame(201, $reply->status);
        self::assertSame($id, $reply->json['id']);
        self::assertSame('REGISTERED', $reply->json['accountType']);
        self::assertNotNull($reply->json['guestName']);
        self::assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM conversations WHERE user_id = ?', [$this->keyOf($id)]));
    }

    public function testSigningInBringsTheGuestsWorkAlong(): void
    {
        [, $email, $accountId] = $this->registered();
        [$browser, $guestId] = $this->guest();
        $this->writeReflection($guestId);
        $this->writeReflection($guestId);
        $guestCookies = $browser->cookies;
        $this->db->run("INSERT INTO notes (public_uuid, user_id, body) VALUES (?, ?, 'kept')", [Ids::uuid(), $this->keyOf($guestId)]);

        $reply = $this->login($browser, $email);
        self::assertSame(2, $reply->json['merged']);
        self::assertSame($accountId, $reply->json['id']);
        self::assertSame(2, (int) $this->db->value('SELECT COUNT(*) FROM conversations WHERE user_id = ?', [$this->keyOf($accountId)]));
        self::assertSame('kept', $this->db->value('SELECT body FROM notes WHERE user_id = ?', [$this->keyOf($accountId)]));

        $old = $this->browser();
        $old->cookies = $guestCookies;
        self::assertSame(401, $old->get('/api/auth/me')->status, 'The guest account is closed.');
        self::assertArrayNotHasKey('merged', $this->login($this->browser(), $email)->json);
    }

    public function testWhatBothDidIsKeptOnceAndTheAccountsOwnProfileWins(): void
    {
        [, $email, $accountId] = $this->registered();
        [, , $otherId] = $this->registered();
        [$browser, $guestId] = $this->guest();
        [$account, $guest, $other] = [$this->keyOf($accountId), $this->keyOf($guestId), $this->keyOf($otherId)];
        foreach ([[$account, $other], [$guest, $other], [$guest, $account]] as $pair) {
            $this->db->run('INSERT INTO author_mutes (user_id, muted_user_id) VALUES (?, ?)', $pair);
        }
        foreach ([[$account, 'Account'], [$guest, 'Guest']] as [$key, $name]) {
            $this->db->run('INSERT INTO profiles (user_id, username, display_name) VALUES (?, ?, ?)', [$key, "{$name}{$key}", $name]);
        }
        $this->db->run("INSERT INTO profile_preferences (user_id, preferences_json) VALUES (?, '{}')", [$guest]);
        $tag = $this->db->insert("INSERT INTO tags (public_uuid, normalized_name, display_name) VALUES (?, ?, 'x')", [Ids::uuid(), "tag{$key}"]);
        foreach ([[$account, 2], [$guest, 3]] as [$key, $count]) {
            $this->db->run('INSERT INTO user_tag_usage (user_id, tag_id, usage_count) VALUES (?, ?, ?)', [$key, $tag, $count]);
        }

        self::assertSame(200, $this->login($browser, $email)->status);
        self::assertSame(
            [['user_id' => $account, 'muted_user_id' => $other]],
            $this->db->all('SELECT user_id, muted_user_id FROM author_mutes WHERE user_id IN (?, ?)', [$account, $guest]),
        );
        self::assertSame('Account', $browser->get('/api/auth/me')->json['displayName']);
        self::assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM profile_preferences WHERE user_id = ?', [$account]));
        self::assertSame(5, (int) $this->db->value('SELECT usage_count FROM user_tag_usage WHERE user_id = ?', [$account]));
    }

    public function testNothingAGuestCanOwnIsForgottenByTheMerge(): void
    {
        $handled = ['user_tag_usage.user_id', 'ai_usage_daily.user_id', 'community_members.invited_by_user_id'];
        /* How they sign in, which closes with the guest rather than moving. */
        $left = [
            'user_identities.user_id', 'local_credentials.user_id', 'user_sessions.user_id',
            'account_installations.user_id', 'password_resets.user_id', 'email_verifications.user_id',
            'users.merged_into_user_id',
        ];
        foreach (GuestMerge::MOVE as $table => $columns) {
            foreach ($columns as $column) {
                $handled[] = "{$table}.{$column}";
            }
        }
        foreach (GuestMerge::MOVE_ONCE as $table => $pairs) {
            foreach ($pairs as [$owner]) {
                $handled[] = "{$table}.{$owner}";
            }
        }
        foreach (GuestMerge::ONE_EACH as $table) {
            $handled[] = "{$table}.user_id";
        }
        $owned = array_column($this->db->all(
            "SELECT CONCAT(table_name, '.', column_name) AS name FROM information_schema.columns
              WHERE table_schema = DATABASE()
                AND (column_name LIKE '%user\\_id' AND column_name <> 'provider_user_id' OR table_name = 'users' AND column_name = 'merged_into_user_id')",
        ), 'name');
        self::assertEqualsCanonicalizing($owned, [...$handled, ...$left]);
    }

    public function testMakingGuestsIsSlowedDown(): void
    {
        $browser = $this->browser();
        for ($i = 0; $i < 10; $i++) {
            $browser->cookies = [];
            self::assertSame(201, $browser->post('/api/auth/guest')->status);
        }
        $browser->cookies = [];
        self::assertSame(429, $browser->post('/api/auth/guest')->status);
    }
}
