<?php

declare(strict_types=1);

namespace Chat\Copy;

use RuntimeException;

/** A reason to stop before, or instead of, keeping a copy. */
final class CannotCopy extends RuntimeException
{
}
