<?php

declare(strict_types=1);

namespace yii2\framework\starter\runtime\tests\Support;

use JsonException;
use RuntimeException;

use function array_key_exists;
use function file_get_contents;
use function is_array;
use function is_file;
use function json_decode;
use function json_encode;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

/**
 * Reads the JSON documents the tests inspect: `scaffold.json`, `composer.json` and the report of
 * `vendor/bin/scaffold status --format=json`, and writes the `composer.json` a test edits.
 */
final class Json
{
    /**
     * @throws RuntimeException if the document is not valid JSON or not an object.
     *
     * @return array<mixed>
     */
    public static function decode(string $json): array
    {
        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException(
                "Invalid JSON: {$json}",
                0,
                $exception,
            );
        }

        if (!is_array($data)) {
            throw new RuntimeException(
                "Expected a JSON object: {$json}",
            );
        }

        return $data;
    }

    /**
     * @throws RuntimeException if the file cannot be read or does not hold a JSON object.
     *
     * @return array<mixed>
     */
    public static function decodeFile(string $file): array
    {
        $content = is_file($file) ? file_get_contents($file) : false;

        if ($content === false) {
            throw new RuntimeException(
                "Unable to read '{$file}'.",
            );
        }

        return self::decode($content);
    }

    /**
     * Encodes a document with four spaces of indentation and a final line ending, as Composer writes `composer.json`.
     *
     * @param array<mixed> $data
     *
     * @throws JsonException if the data cannot be encoded.
     */
    public static function encode(array $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    }

    /**
     * Returns the value at a path of keys, or `null` when one of them is missing.
     *
     * @param array<mixed> $data
     */
    public static function find(array $data, string ...$keys): mixed
    {
        $value = $data;

        foreach ($keys as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return null;
            }

            $value = $value[$key];
        }

        return $value;
    }
}
