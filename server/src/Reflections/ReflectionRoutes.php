<?php

declare(strict_types=1);

namespace Chat\Reflections;

use Chat\Auth\Account;
use Chat\Http\Ctx;
use Chat\Http\Router;
use Chat\Services;
use Chat\Tags\TagCheck;
use Chat\Text;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;

final class ReflectionRoutes
{
    public static function register(Router $routes, Services $services): void
    {
        $self = new self($services);
        $routes->get('/api/reflections', $self->search(...));
        $routes->get('/api/conversations', $self->all(...));
        $routes->post('/api/conversations', $self->create(...));
        $routes->get('/api/conversations/{id}', $self->owned($self->show(...)));
        $routes->patch('/api/conversations/{id}', $self->owned($self->change(...)));
        $routes->delete('/api/conversations/{id}', $self->owned($self->delete(...)));
        $routes->post('/api/conversations/{id}/messages', $self->owned($self->say(...)));
        $routes->patch('/api/conversations/{id}/sections', $self->owned($self->write(...)));
        $routes->post('/api/conversations/{id}/share', $self->owned($self->share(...)));
        $routes->post('/api/conversations/{id}/make-private', $self->owned($self->makePrivate(...)));
    }

    private function __construct(private readonly Services $services)
    {
    }

    /**
     * Finds the caller's own reflection first. One that is missing and one
     * that is somebody else's get the same answer.
     *
     * @param callable(Ctx, Account, Reflection): ResponseInterface $work
     * @return callable(Ctx): ResponseInterface
     */
    private function owned(callable $work): callable
    {
        return function (Ctx $c) use ($work): ResponseInterface {
            $owner = $this->services->visitor()->account($c);
            $reflection = $owner === null ? null : $this->services->reflections()->find($owner, $c->param('id'));
            return $owner === null || $reflection === null
                ? $c->respond(['error' => 'Conversation not found.'], 404)
                : $work($c, $owner, $reflection);
        };
    }

    private function search(Ctx $c): ResponseInterface
    {
        $visitor = $this->services->visitor()->account($c);
        try {
            $filters = Filters::read($c);
        } catch (InvalidArgumentException $refused) {
            return $c->respond(['error' => $refused->getMessage()], 400);
        }
        return $c->respond((new Library($this->services->reflections()))->page($visitor, $filters));
    }

    private function all(Ctx $c): ResponseInterface
    {
        $owner = $this->services->visitor()->account($c);
        return $c->respond($owner === null ? [] : array_map(
            static fn (Reflection $reflection): array => $reflection->summary(),
            $this->services->reflections()->of($owner),
        ));
    }

    /** Nobody has to name a thing before they begin writing it. */
    private function create(Ctx $c): ResponseInterface
    {
        $owner = $this->services->visitor()->account($c);
        if ($owner === null) {
            return $c->accountRequired('REFLECTION_CREATE');
        }
        $reference = Text::trim($c->text('scriptureReference'));
        $title = Text::trim($c->text('title'));
        $made = $this->services->reflections()->create(
            $owner,
            $c->text('format') === Format::CONDENSED ? Format::CONDENSED : Format::FULL,
            match (true) {
                $title !== '' => $title,
                $reference !== '' => $reference,
                default => 'New reflection',
            },
            $reference === '' ? null : $reference,
        );
        return $c->respond($made->summary(), 201);
    }

    private function show(Ctx $c, Account $owner, Reflection $reflection): ResponseInterface
    {
        return $c->respond([
            ...$reflection->summary(),
            'messages' => $this->services->reflections()->messages($reflection),
            ...$reflection->drafts(),
        ]);
    }

    /**
     * Two changes at once wait for each other, and the second starts from what
     * the first saved. Otherwise a new tag could bring an old title back.
     */
    private function change(Ctx $c, Account $owner, Reflection $seen): ResponseInterface
    {
        return $this->services->db()->transaction(function () use ($c, $owner, $seen): ResponseInterface {
            $reflection = $this->services->reflections()->find($owner, $seen->id, true);
            return $reflection === null
                ? $c->respond(['error' => 'Conversation not found.'], 404)
                : $this->describe($c, $owner, $reflection);
        });
    }

    /** Rename, change the reference, the format or the tags. Nothing written is lost. */
    private function describe(Ctx $c, Account $owner, Reflection $reflection): ResponseInterface
    {
        $body = $c->json();
        $format = $body['format'] ?? $reflection->format;
        if (!Format::known($format)) {
            return $c->respond(['error' => 'Unknown format.'], 400);
        }
        $title = array_key_exists('title', $body) ? Text::trim($c->text('title')) : $reflection->title;
        $reference = array_key_exists('scriptureReference', $body)
            ? Text::trim($c->text('scriptureReference'))
            : $reflection->reference ?? '';
        foreach ([['title', 'title', $title], ['scriptureReference', 'Scripture reference', $reference]] as [$field, $name, $text]) {
            $over = Format::overflow($format, $field, $text);
            if ($over !== null) {
                $excess = $over['length'] - $over['hard'];
                return $c->respond([
                    'error' => "The {$name} is {$excess} characters over its maximum.",
                    'validation' => $over,
                ], 422);
            }
        }
        if (array_key_exists('title', $body) && $title === '') {
            return $c->respond(['error' => 'A title cannot be empty.'], 400);
        }

        $check = array_key_exists('tags', $body) ? TagCheck::of($body['tags']) : null;
        $this->services->reflections()->describe(
            $reflection,
            $format,
            $title,
            $reference === '' ? null : $reference,
            $check->accepted ?? $reflection->tags,
        );
        if ($check !== null) {
            $this->services->tags()->record($owner, $check->accepted, $reflection->isShared());
        }
        $refused = $check === null || $check->refused === []
            ? []
            : ['refusedTags' => $check->refused, 'tagError' => TagCheck::MESSAGE];
        return $c->respond([...$this->now($owner, $reflection)->summary(), ...$refused]);
    }

    private function delete(Ctx $c, Account $owner, Reflection $reflection): ResponseInterface
    {
        $this->services->reflections()->delete($reflection);
        return $c->respond(['id' => $reflection->id, 'deleted' => true, 'sharesRemoved' => 0]);
    }

    private function say(Ctx $c, Account $owner, Reflection $reflection): ResponseInterface
    {
        $text = Text::trim($c->text('content'));
        return $text === ''
            ? $c->respond(['error' => 'Message content is required.'], 400)
            : $c->respond($this->services->reflections()->say($reflection, 'user', $text, 'user'), 201);
    }

    private function write(Ctx $c, Account $owner, Reflection $reflection): ResponseInterface
    {
        $section = $c->text('type');
        if (!in_array($section, array_merge(...array_values(Format::SECTIONS)), true)) {
            return $c->respond(['error' => 'A known section type is required.'], 400);
        }
        $text = $c->text('content');
        $over = Format::overflow($reflection->format, $section, $text);
        if ($over !== null) {
            $excess = $over['length'] - $over['hard'];
            return $c->respond([
                'error' => "{$section} is {$excess} characters over its maximum of {$over['hard']}.",
                'validation' => $over,
            ], 422);
        }
        /* Who wrote it is said by the editor, and the card keeps saying it. */
        $origin = $c->text('authorOrigin');
        $this->services->reflections()->write(
            $reflection,
            $section,
            $text,
            in_array($origin, Reflection::ORIGINS, true) ? $origin : 'user',
        );
        return $c->respond($this->now($owner, $reflection)->drafts());
    }

    private function share(Ctx $c, Account $owner, Reflection $reflection): ResponseInterface
    {
        $check = Format::check(
            $reflection->format,
            $reflection->draft(),
            $c->query('acknowledgeExtension') === 'true',
        );
        if (!$check['shareable']) {
            return $c->respond(['error' => 'This reflection is not ready to share.', 'validation' => $check], 422);
        }
        $this->services->db()->transaction(function () use ($owner, $reflection): void {
            $this->services->reflections()->setVisibility($reflection, Reflection::SHARED);
            /* Now its tags may be suggested to others. Older ones were never checked. */
            $this->services->tags()->record($owner, TagCheck::of($reflection->tags)->accepted, true);
        });
        return $c->respond($this->now($owner, $reflection)->summary());
    }

    private function makePrivate(Ctx $c, Account $owner, Reflection $reflection): ResponseInterface
    {
        $this->services->reflections()->setVisibility($reflection, Reflection::PRIVATE);
        return $c->respond($this->now($owner, $reflection)->summary());
    }

    private function now(Account $owner, Reflection $reflection): Reflection
    {
        return $this->services->reflections()->find($owner, $reflection->id) ?? $reflection;
    }
}
