<?php

declare(strict_types=1);

namespace Chat\Tests;

use Chat\Mail\Mailer;
use Chat\Mail\Message;

final class Outbox implements Mailer
{
    /** @var list<Message> */
    public array $sent = [];

    public function send(Message $message): void
    {
        $this->sent[] = $message;
    }

    /** The token in the newest message to an address, or null when none was sent. */
    public function tokenFor(string $email): ?string
    {
        foreach (array_reverse($this->sent) as $message) {
            if ($message->to === $email && preg_match('/token=([A-Za-z0-9_-]+)/', $message->text, $found)) {
                return $found[1];
            }
        }
        return null;
    }
}
