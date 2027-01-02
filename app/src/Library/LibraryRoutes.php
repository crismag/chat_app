<?php

declare(strict_types=1);

namespace Chat\Library;

use Chat\Auth\Account;
use Chat\Http\Ctx;
use Chat\Http\RateLimiter;
use Chat\Http\Router;
use Chat\Services;
use Chat\Text;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use stdClass;

/** Downloading your own writing and putting it back. For accounts, not guests. */
final class LibraryRoutes
{
    public static function register(Router $routes, Services $services): void
    {
        $member = static fn (callable $work): callable => static function (Ctx $c) use ($services, $work): ResponseInterface {
            $who = $services->visitor()->account($c);
            if ($who === null) {
                return $c->respond(['error' => 'Unauthenticated.'], 401);
            }
            if (!$who->isRegistered()) {
                return $c->respond(['error' => 'Importing and exporting is available on a signed-in account.'], 403);
            }
            try {
                return $work($c, $who);
            } catch (InvalidArgumentException | FileRefused $refused) {
                return $c->respond(['error' => $refused->getMessage()], 400);
            }
        };

        $routes->get('/api/library/export', $member(static function (Ctx $c, Account $who) use ($services): ResponseInterface {
            $selection = Selection::fromQuery($c);
            $markdown = match ($c->query('format') ?: 'json') {
                'json' => false,
                'markdown', 'md' => true,
                default => throw new InvalidArgumentException('Format must be json or markdown.'),
            };
            $wait = $services->limits()->take('library-export', $who->id, 20, RateLimiter::HOUR);
            if ($wait !== null) {
                return $c->tooMany($wait, 'That is as many downloads as one account can make in an hour.');
            }
            $archive = $services->backup()->export($who, $selection);
            $name = match (true) {
                $selection->reflections && $selection->notes => 'chat-library',
                $selection->notes => 'chat-notes',
                default => 'chat-reflections',
            } . '-' . substr($archive['exportedAt'], 0, 10);
            return $markdown
                ? $c->download(ExportFile::markdown($archive), 'text/markdown', "{$name}.md")
                : $c->download(ExportFile::json($archive), 'application/json', "{$name}.json");
        }));

        $routes->post('/api/library/import', $member(static function (Ctx $c, Account $who) use ($services): ResponseInterface {
            $wait = $services->limits()->take('library-import', "{$who->id}:{$c->address()}", 10, RateLimiter::HOUR);
            if ($wait !== null) {
                return $c->tooMany($wait, 'That is as many imports as one account can make in an hour.');
            }
            $body = json_decode((string) $c->request->getBody());
            if (!$body instanceof stdClass) {
                return $c->respond(['error' => 'A JSON object with the file text is required.'], 400);
            }
            $text = is_string($body->text ?? null) ? $body->text : '';
            if (Text::trim($text) === '') {
                return $c->respond(['error' => 'That file was empty.'], 400);
            }
            if (strlen($text) > ImportFile::BYTES_MAXIMUM) {
                return $c->respond(['error' => 'That file is too large to import.'], 413);
            }
            $selection = Selection::fromBody($body);
            $result = $services->backup()->import($who, ImportFile::read($text), $selection);
            if ($result['imported'] === ['reflections' => 0, 'notes' => 0]) {
                return $c->respond([
                    'error' => $result['skipped'][0]['reason']
                        ?? 'Nothing in that file could be imported with the boxes you ticked.',
                    ...$result,
                ], 400);
            }
            return $c->respond($result, 201);
        }));
    }
}
