<?php

declare(strict_types=1);

namespace Chat\Bible;

use RuntimeException;

/** Its message is written for the person who typed the reference. */
final class ReferenceRefused extends RuntimeException
{
}
