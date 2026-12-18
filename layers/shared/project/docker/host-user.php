<?php

declare(strict_types=1);

// Shipped by every layer of `yii2-framework/starter-runtime` and run by Composer after each install and update of the
// project: `vendor/bin/scaffold add` writes `@php docker/host-user.php` into `post-install-cmd` and `post-update-cmd`.
//
// It writes the user and group ids of whoever runs Composer into `.env` of the project root as `APP_UID` and `APP_GID`.
// Docker Compose reads that file, and `compose.yaml` runs PHP with those ids, so PHP can write `runtime/` and
// `public/assets/`, and the files it creates there belong to the owner of the project. The file is created when it is
// missing; only the lines that assign those two keys change, every other line stays byte for byte. Where PHP cannot
// tell the ids, on Windows or without the `posix` extension, nothing changes and the run says so: Docker Compose then
// uses the values the file already holds, or `1000`. A file that cannot be written fails the Composer run.
//
// `php docker/host-user.php <file>` writes another file instead of `.env`.

/**
 * Writes `APP_UID` and `APP_GID` into an environment file.
 *
 * @param string $file Environment file; created when it is missing.
 * @param int|null $uid User id to write; `null` when it cannot be known.
 * @param int|null $gid Group id to write; `null` when it cannot be known.
 *
 * @return array{int, string} Exit code, `0` also when nothing changes, and the line that reports what happened.
 */
$write = static function (string $file, int|null $uid, int|null $gid): array {
    if ($uid === null || $gid === null) {
        return [
            0,
            "Left {$file} as it is: without the posix extension PHP cannot tell the user and group ids here, so Docker "
            . 'Compose uses the APP_UID and APP_GID the file holds, or 1000.',
        ];
    }

    $failed = [
        1,
        "Cannot update {$file}: make it readable and writable by this user, or its directory when it is missing.",
    ];

    $exists = file_exists($file);
    $content = '';

    if ($exists) {
        $content = is_file($file) && is_readable($file) && is_writable($file) ? file_get_contents($file) : false;
    } elseif (!is_writable(dirname($file))) {
        $content = false;
    }

    if ($content === false) {
        return $failed;
    }

    // whether the text after an opening quote holds the quote that closes the value; a backslash escapes a double quote.
    $closes = static fn(string $quote, string $text): bool => $quote === "'"
        ? str_contains($text, "'")
        : preg_match('/^(?:[^"\\\\]|\\\\.)*"/', $text) === 1;

    $values = [
        'APP_UID' => (string) $uid,
        'APP_GID' => (string) $gid,
    ];
    $found = [];
    // every line keeps its own line ending, `\n` or `\r\n`, and the last one may have none.
    $split = preg_split('/(?<=\n)/', $content, -1, PREG_SPLIT_NO_EMPTY);
    $lines = $split === false ? [] : $split;

    // quote that opened a value on an earlier line and has not been closed yet; Docker Compose reads such a value over
    // several lines, so a line inside it is text of that value, not an assignment.
    $open = null;

    foreach ($lines as $index => $line) {
        $body = rtrim($line, "\r\n");

        if ($open !== null) {
            if ($closes($open, $body)) {
                $open = null;
            }

            continue;
        }

        // `KEY=value`, `export KEY=value`, a quoted value and a trailing comment are all kept in their place.
        if (
            preg_match(
                '/^([ \t]*(?:export[ \t]+)?(APP_UID|APP_GID)[ \t]*=[ \t]*)("[^"]*"|\'[^\']*\'|[^\s#]*)(.*)$/',
                $body,
                $match,
            ) !== 1
        ) {
            // another key whose quoted value does not end on its line opens a value of several lines.
            if (
                preg_match('/^[ \t]*(?:export[ \t]+)?[A-Za-z_][\w.-]*[ \t]*=[ \t]*(["\'])(.*)$/', $body, $other) === 1
                && !$closes($other[1], $other[2])
            ) {
                $open = $other[1];
            }

            continue;
        }

        [, $prefix, $key, $value, $rest] = $match;

        $found[$key] = true;

        if (trim($value, '"\'') !== $values[$key]) {
            // a quoted value keeps its quotes: without them a comment that follows with no space would join the value.
            $quote = $value !== '' && ($value[0] === '"' || $value[0] === "'") ? $value[0] : '';

            $lines[$index] = $prefix . $quote . $values[$key] . $quote . $rest . substr($line, strlen($body));
        }
    }

    $updated = implode('', $lines);
    $missing = array_diff_key($values, $found);

    if ($missing !== []) {
        $eol = str_contains($content, "\r\n") ? "\r\n" : "\n";
        $comment = '# User and group the containers run as, the owner of the project; docker/host-user.php keeps them '
            . 'current.';

        if ($updated !== '' && !str_ends_with($updated, "\n")) {
            $updated .= $eol;
        }

        if (count($missing) === count($values) && !str_contains($updated, $comment)) {
            $updated .= $comment . $eol;
        }

        foreach ($missing as $key => $value) {
            $updated .= "{$key}={$value}{$eol}";
        }
    }

    if ($exists && $updated === $content) {
        return [0, "{$file} already holds APP_UID={$uid} and APP_GID={$gid}."];
    }

    if (file_put_contents($file, $updated, LOCK_EX) === false) {
        return $failed;
    }

    return [0, "Wrote APP_UID={$uid} and APP_GID={$gid} into {$file}: the containers run as the owner of the project."];
};

// a test requires this file and calls the function with its own file and ids; Composer runs it as the main script,
// which `SCRIPT_FILENAME` names also when the binary of the installer is the PHP that runs it.
$main = $_SERVER['SCRIPT_FILENAME'] ?? null;

if (!is_string($main) || realpath($main) !== __FILE__) {
    return $write;
}

$posix = function_exists('posix_geteuid') && function_exists('posix_getegid');

[$exitCode, $message] = $write(
    is_string($argv[1] ?? null) ? $argv[1] : dirname(__DIR__) . '/.env',
    $posix ? posix_geteuid() : null,
    $posix ? posix_getegid() : null,
);

fwrite($exitCode === 0 ? STDOUT : STDERR, $message . PHP_EOL);

exit($exitCode);
