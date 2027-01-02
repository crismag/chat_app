<?php

declare(strict_types=1);

namespace Chat\Bible;

use Chat\Http\Ctx;
use Chat\Http\Router;
use Chat\Reflections\Reflection;
use Chat\Services;
use Psr\Http\Message\ResponseInterface;

/** Looking something up needs no account. Keeping it with a reflection does. */
final class BibleRoutes
{
    public static function register(Router $routes, Services $services): void
    {
        $routes->get('/api/bible/status', static fn (Ctx $c): ResponseInterface
            => $c->respond(Lookup::status($services->env)));

        $lookup = static fn (callable $work): callable => static function (Ctx $c) use ($services, $work): ResponseInterface {
            try {
                return $c->respond($work($c, $services->visitor()->account($c)));
            } catch (LookupFailed $failed) {
                /* Never the reference: it is a small part of what somebody is working through. */
                if ($failed->getMessage() !== '') {
                    $services->log("bible lookup: {$failed->outcome->value}: {$failed->getMessage()}");
                }
                return self::refuse($c, $failed->outcome, $failed->shown, $failed->retryAfterSeconds);
            }
        };

        $routes->get('/api/bible/translations', $lookup(static function (Ctx $c, mixed $who) use ($services): array {
            $asked = array_values(array_filter(
                array_map(trim(...), explode(',', strtolower($c->query('language') ?? ''))),
                static fn (string $tag): bool => $tag !== '',
            ));
            foreach ($asked as $tag) {
                if (preg_match(Lookup::LANGUAGE, $tag) !== 1) {
                    throw new LookupFailed(Outcome::InvalidRequest, shown: 'That is not a language we can look up.');
                }
            }
            $found = $services->bible()->translations($who, $c->address(), $asked);
            return [
                'translations' => array_map(static fn (Translation $one): array => $one->shown(), $found),
                'defaultTranslationId' => Translation::preferred($found)?->id,
            ];
        }));

        $routes->get('/api/bible/passages', $lookup(static function (Ctx $c, mixed $who) use ($services): array {
            $translation = (int) ($c->query('translationId') ?? '');
            if ($translation <= 0) {
                throw new LookupFailed(
                    Outcome::InvalidRequest,
                    shown: 'Choose a translation before looking up a passage.',
                );
            }
            return $services->bible()->passage($who, $c->address(), $translation, $c->query('reference') ?? '');
        }));

        $owned = static fn (callable $work): callable => static function (Ctx $c) use ($services, $work): ResponseInterface {
            $owner = $services->visitor()->account($c);
            $reflection = $owner === null ? null : $services->reflections()->find($owner, $c->param('id'));
            return $reflection === null
                ? $c->respond(['error' => 'Reflection not found.'], 404)
                : $work($c, $reflection, $services->passages());
        };
        $path = '/api/bible/reflections/{id}/passage';
        $routes->get($path, $owned(static fn (Ctx $c, Reflection $reflection, SavedPassages $saved): ResponseInterface
            => $c->respond(['passage' => $saved->of($reflection)?->shown()])));
        $routes->put($path, $owned(static function (Ctx $c, Reflection $reflection, SavedPassages $saved): ResponseInterface {
            $passage = SavedPassage::read($c->json());
            if ($passage === null) {
                return self::refuse($c, Outcome::InvalidRequest, 'That passage could not be saved.');
            }
            $saved->save($reflection, $passage);
            return $c->respond(['passage' => $passage->shown()]);
        }));
        $routes->delete($path, $owned(static function (Ctx $c, Reflection $reflection, SavedPassages $saved): ResponseInterface {
            $saved->remove($reflection);
            return $c->nothing();
        }));
    }

    private static function refuse(Ctx $c, Outcome $outcome, ?string $shown, ?int $wait = null): ResponseInterface
    {
        return $c->respond([
            'error' => $shown ?? $outcome->message(),
            'outcome' => $outcome->value,
            ...($wait === null ? [] : ['retryAfterSeconds' => $wait]),
        ], $outcome->status());
    }
}
