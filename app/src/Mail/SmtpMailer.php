<?php

declare(strict_types=1);

namespace Chat\Mail;

use Chat\Env;
use PHPMailer\PHPMailer\PHPMailer;

final class SmtpMailer implements Mailer
{
    private function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $user,
        private readonly string $password,
        private readonly string $from,
        private readonly bool $implicitTls,
    ) {
    }

    /** Null unless host, user and password are all set. */
    public static function fromEnv(Env $env): ?self
    {
        $host = $env->get('SMTP_HOST');
        $user = $env->get('SMTP_USER');
        $password = $env->secret('SMTP_PASSWORD');
        if ($host === null || $user === null || $password === null) {
            return null;
        }
        $port = (int) ($env->get('SMTP_PORT') ?? 465);
        $port = $port > 0 ? $port : 465;
        return new self(
            $host,
            $port,
            $user,
            $password,
            $env->get('SMTP_FROM') ?? $user,
            $port === 465 && !$env->falsy('SMTP_SECURE'),
        );
    }

    public function send(Message $message): void
    {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $this->host;
        $mail->Port = $this->port;
        $mail->SMTPAuth = true;
        $mail->Username = $this->user;
        $mail->Password = $this->password;
        $mail->SMTPSecure = $this->implicitTls ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Timeout = 15;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        /* SMTP_FROM may be a bare address or "Name <address>". */
        if (preg_match('/^\s*"?(.*?)"?\s*<([^<>]+)>\s*$/', $this->from, $named)) {
            $mail->setFrom($named[2], $named[1]);
        } else {
            $mail->setFrom($this->from);
        }
        $mail->addAddress($message->to);
        $mail->Subject = $message->subject;
        $mail->isHTML();
        $mail->Body = $message->html;
        $mail->AltBody = $message->text;
        $mail->send();
    }
}
