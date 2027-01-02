<?php

/*
 * Copies everything the Node API holds into an empty database for the PHP API.
 * It only reads the old ones. Stop the Node API first when the copy is the real
 * one, so that nothing is written after it.
 *
 *   php copy-live.php <chat.sqlite> <old .env> <new .env> [--leave-out]
 *
 * Give it the SQLite file where it is: part of its content is in the -wal file
 * beside it. The .env files say where each MariaDB is.
 */

declare(strict_types=1);

use Chat\Copy\CannotCopy;
use Chat\Copy\LiveCopy;
use Chat\Database;
use Chat\Env;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
/* Whole tables are compared at once, pictures included. */
ini_set('memory_limit', '-1');
require __DIR__ . '/../vendor/autoload.php';

$files = array_values(array_filter(array_slice($argv, 1), static fn (string $word): bool => !str_starts_with($word, '--')));
$options = array_diff(array_slice($argv, 1), $files);
if (count($files) !== 3 || array_diff($options, ['--leave-out']) !== []) {
    fwrite(STDERR, "Usage: php copy-live.php <chat.sqlite> <old .env> <new .env> [--leave-out]\n");
    exit(2);
}
/* Only what the file says: a setting on this shell would point both at one place. */
$connect = static fn (string $file): Database => is_file($file)
    ? Database::connect(new Env(Env::parse((string) file_get_contents($file))))
    : throw new CannotCopy("There is no file at {$file}.");

try {
    $report = (new LiveCopy($files[0], $connect($files[1]), $connect($files[2])))->run($options !== []);
} catch (CannotCopy $reason) {
    fwrite(STDERR, $reason->getMessage() . "\n");
    exit(1);
}
foreach ($report as $table) {
    printf("%-26s %6d found %6d copied\n", $table->name, $table->found, $table->copied);
    foreach ($table->leftOut as $row) {
        echo "    left out: {$row}\n";
    }
    foreach ($table->emptied as $row) {
        echo "    kept without: {$row}\n";
    }
}
echo "Every copied row was read back and is exactly as it was.\n";
