<?php

declare(strict_types=1);

namespace Chat\Notes;

use Chat\Auth\Account;
use Chat\Http\Ctx;
use Chat\Http\Router;
use Chat\Services;
use Chat\Text;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;

final class NoteRoutes
{
    public static function register(Router $routes, Services $services): void
    {
        $owned = static fn (callable $work): callable => static function (Ctx $c) use ($services, $work): ResponseInterface {
            $owner = $services->visitor()->account($c);
            if ($owner === null) {
                return $c->accountRequired('OTHER_PERSISTENT_ACTION');
            }
            try {
                $note = $work($c, $owner, $services->notes());
            } catch (InvalidArgumentException $refused) {
                return $c->respond(['error' => $refused->getMessage()], 400);
            }
            return $note === null ? self::missing($c) : $c->respond($note);
        };

        $routes->get('/api/notes', static function (Ctx $c) use ($services): ResponseInterface {
            $owner = $services->visitor()->account($c);
            $view = $c->query('view') ?: 'active';
            if (!in_array($view, Notes::VIEWS, true)) {
                return $c->respond(['error' => 'View must be active, archived or trash.'], 400);
            }
            $items = $owner === null
                ? []
                : $services->notes()->search($owner, $view, Text::trim($c->query('q') ?? ''));
            return $c->respond(['items' => $items, 'view' => $view]);
        });

        $routes->post('/api/notes', static function (Ctx $c) use ($services): ResponseInterface {
            $owner = $services->visitor()->account($c);
            if ($owner === null) {
                return $c->accountRequired('OTHER_PERSISTENT_ACTION');
            }
            try {
                return $c->respond($services->notes()->create($owner, NoteInput::read($c->json())), 201);
            } catch (InvalidArgumentException $refused) {
                return $c->respond(['error' => $refused->getMessage()], 400);
            }
        });

        $routes->get('/api/notes/{id}', static function (Ctx $c) use ($services): ResponseInterface {
            $owner = $services->visitor()->account($c);
            $note = $owner === null ? null : $services->notes()->get($owner, $c->param('id'));
            return $note === null ? self::missing($c) : $c->respond($note);
        });

        $routes->patch('/api/notes/{id}', $owned(
            static fn (Ctx $c, Account $owner, Notes $notes): ?array
                => $notes->update($owner, $c->param('id'), NoteInput::read($c->json())),
        ));
        $routes->delete('/api/notes/{id}', $owned(
            static fn (Ctx $c, Account $owner, Notes $notes): ?array => $notes->trash($owner, $c->param('id')),
        ));
        $routes->post('/api/notes/{id}/restore', $owned(
            static fn (Ctx $c, Account $owner, Notes $notes): ?array => $notes->restore($owner, $c->param('id')),
        ));
    }

    /** The same words whether it never existed or belongs to somebody else. */
    private static function missing(Ctx $c): ResponseInterface
    {
        return $c->respond(['error' => 'Note not found.'], 404);
    }
}
