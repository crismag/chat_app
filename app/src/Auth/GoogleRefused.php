<?php

declare(strict_types=1);

namespace Chat\Auth;

use RuntimeException;

/** A Google credential that does not prove what it claims to. */
final class GoogleRefused extends RuntimeException
{
}
