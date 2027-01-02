<?php

declare(strict_types=1);

namespace Chat\Library;

use RuntimeException;

/** Its message is written for the person who chose the file. */
final class FileRefused extends RuntimeException
{
}
