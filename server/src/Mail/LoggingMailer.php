<?php

declare(strict_types=1);

namespace Chat\Mail;

/** Says that nothing was sent. The body stays out of the log: it holds a token. */
final class LoggingMailer implements Mailer
{
    /** @param callable(string): void $log */
    public function __construct(private readonly mixed $log)
    {
    }

    public function send(Message $message): void
    {
        ($this->log)(
            "MAIL NOT CONFIGURED: \"{$message->subject}\" was not sent. "
            . 'Set SMTP_HOST, SMTP_USER and SMTP_PASSWORD.',
        );
    }
}
