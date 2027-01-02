<?php

declare(strict_types=1);

namespace Chat;

use Chat\Auth\Accounts;
use Chat\Auth\DomainLists;
use Chat\Auth\GoogleTokens;
use Chat\Auth\GoogleVerifier;
use Chat\Auth\GuestMerge;
use Chat\Auth\MailDomains;
use Chat\Auth\Sessions;
use Chat\Auth\Visitor;
use Chat\Bible\Lookup;
use Chat\Bible\SavedPassages;
use Chat\Http\Fetch;
use Chat\Http\Origins;
use Chat\Http\RateLimiter;
use Chat\Library\Backup;
use Chat\Mail\LoggingMailer;
use Chat\Mail\Mailer;
use Chat\Mail\SmtpMailer;
use Chat\Notes\Notes;
use Chat\Reflections\Reflections;
use Chat\Tags\TagRegistry;
use Throwable;

/**
 * The parts one request may need, each made the first time it is asked for.
 * Nothing connects to the database until something reads from it, so the
 * liveness check still answers while the database is away.
 */
final class Services
{
    private ?Database $db = null;
    /** @var list<callable(): void> */
    private array $later = [];

    /**
     * @param (callable(): Database)|null $connect
     * @param (callable(string, int): (list<array<string, mixed>>|false))|null $dns
     * @param (callable(string): void)|null $log
     * @param (callable(): int)|null $clock
     * @param (callable(array<array-key, string>, list<string>, int): array<array-key, array{status: int, body: string, timedOut: bool}>)|null $fetch
     */
    public function __construct(
        public readonly Env $env,
        private readonly mixed $connect = null,
        private readonly ?Mailer $mailer = null,
        private readonly ?GoogleVerifier $google = null,
        private readonly mixed $dns = null,
        private readonly mixed $log = null,
        private readonly mixed $clock = null,
        private readonly mixed $fetch = null,
    ) {
    }

    public function db(): Database
    {
        if ($this->db === null) {
            $db = $this->connect === null ? Database::connect($this->env) : ($this->connect)();
            (new Migrator($db))->migrate();
            $this->db = $db;
        }
        return $this->db;
    }

    public function accounts(): Accounts
    {
        return new Accounts($this->db());
    }

    public function sessions(): Sessions
    {
        return new Sessions($this->db(), $this->accounts());
    }

    public function visitor(): Visitor
    {
        return new Visitor($this->sessions(), $this->env);
    }

    public function guestMerge(): GuestMerge
    {
        return new GuestMerge($this->db(), $this->sessions());
    }

    public function reflections(): Reflections
    {
        return new Reflections($this->db());
    }

    public function tags(): TagRegistry
    {
        return new TagRegistry($this->db());
    }

    public function notes(): Notes
    {
        return new Notes($this->db());
    }

    public function passages(): SavedPassages
    {
        return new SavedPassages($this->db());
    }

    public function bible(): Lookup
    {
        return new Lookup($this->env, $this->db(), $this->limits(), $this->fetch ?? Fetch::all(...));
    }

    public function backup(): Backup
    {
        return new Backup($this->db(), $this->reflections(), $this->passages(), $this->notes(), $this->tags());
    }

    public function limits(): RateLimiter
    {
        return new RateLimiter($this->db(), $this->clock);
    }

    public function origins(): Origins
    {
        return new Origins($this->env);
    }

    public function domainLists(): DomainLists
    {
        return new DomainLists($this->env->get('EMAIL_DOMAIN_LIST_DIR'));
    }

    public function mailDomains(): MailDomains
    {
        return new MailDomains(new Cache($this->db()), $this->dns);
    }

    public function mailer(): Mailer
    {
        return $this->mailer ?? SmtpMailer::fromEnv($this->env) ?? new LoggingMailer($this->log(...));
    }

    public function googleClientId(): ?string
    {
        return $this->env->get('GOOGLE_CLIENT_ID');
    }

    /** Null when signing in with Google is not set up. */
    public function google(): ?GoogleVerifier
    {
        $clientId = $this->googleClientId();
        return $this->google
            ?? ($clientId === null ? null : new GoogleTokens($clientId, new Cache($this->db())));
    }

    public function log(string $line): void
    {
        $this->log === null ? error_log($line) : ($this->log)($line);
    }

    /**
     * Work for after the answer has gone. Sending mail takes a second or two;
     * doing it first would make people wait, and would let a stopwatch tell an
     * address with an account from one without.
     *
     * @param callable(): void $work
     */
    public function later(callable $work): void
    {
        $this->later[] = $work;
    }

    public function runLater(): void
    {
        while (($work = array_shift($this->later)) !== null) {
            try {
                $work();
            } catch (Throwable $error) {
                $this->log('after the answer: ' . $error::class . ': ' . $error->getMessage());
            }
        }
    }
}
