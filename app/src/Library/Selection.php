<?php

declare(strict_types=1);

namespace Chat\Library;

use Chat\Http\Ctx;
use InvalidArgumentException;
use stdClass;

/** Reflections, notes, or both. */
final class Selection
{
    private function __construct(public readonly bool $reflections, public readonly bool $notes)
    {
        if (!$reflections && !$notes) {
            throw new InvalidArgumentException('Choose reflections, notes, or both.');
        }
    }

    /** ?include=reflections,notes or ?reflections=1&notes=1. Nothing said means both. */
    public static function fromQuery(Ctx $c): self
    {
        $include = $c->query('include') ?? '';
        if ($include !== '') {
            $named = array_map(trim(...), explode(',', strtolower($include)));
            return new self(
                array_intersect(['reflections', 'reflection'], $named) !== [],
                array_intersect(['notes', 'note'], $named) !== [],
            );
        }
        $reflections = $c->query('reflections');
        $notes = $c->query('notes');
        $yes = ['1', 'true', 'yes'];
        return $reflections === null && $notes === null
            ? new self(true, true)
            : new self(in_array($reflections, $yes, true), in_array($notes, $yes, true));
    }

    /** The boxes ticked when importing. One that is not mentioned counts as ticked. */
    public static function fromBody(stdClass $body): self
    {
        $ticked = $body->include ?? $body;
        return $ticked instanceof stdClass
            ? new self(
                !property_exists($ticked, 'reflections') || $ticked->reflections === true,
                !property_exists($ticked, 'notes') || $ticked->notes === true,
            )
            : new self(false, false);
    }
}
