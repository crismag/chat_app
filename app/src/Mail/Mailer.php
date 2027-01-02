<?php

declare(strict_types=1);

namespace Chat\Mail;

interface Mailer
{
    public function send(Message $message): void;
}
