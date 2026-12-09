<?php

declare(strict_types=1);

namespace yii2\framework\starter\runtime\tests\Provider;

use yii2\framework\starter\runtime\tests\HostUserTest;

/**
 * Data provider for {@see HostUserTest} test cases.
 *
 * Provides environment files before and after `docker/host-user.php` writes the user id `1001` and the group id `1002`;
 * `null` stands for a file that does not exist yet.
 */
final class HostUserProvider
{
    /**
     * Comment the script writes above the two keys when it adds both.
     */
    public const string COMMENT = '# User and group the containers run as, the owner of the project; '
        . 'docker/host-user.php keeps them current.';

    /**
     * @return array<string, array{string|null, string}>
     */
    public static function updates(): array
    {
        $added = self::COMMENT . "\nAPP_UID=1001\nAPP_GID=1002\n";

        return [
            'comment already there' => [
                self::COMMENT . "\n",
                $added,
            ],
            'empty file' => [
                '',
                $added,
            ],
            'export, quotes, spaces and trailing comments' => [
                "export APP_UID=\"1000\" # mine\n  APP_GID = '1000'\n",
                "export APP_UID=\"1001\" # mine\n  APP_GID = '1002'\n",
            ],
            'key assigned twice' => [
                "APP_UID=1\nAPP_GID=2\nAPP_UID=3\n",
                "APP_UID=1001\nAPP_GID=1002\nAPP_UID=1001\n",
            ],
            'last line without line ending' => [
                'APP_PORT=9090',
                "APP_PORT=9090\n{$added}",
            ],
            'line endings of every line kept' => [
                "A=1\r\nB=2\nAPP_UID=0\r\n",
                "A=1\r\nB=2\nAPP_UID=1001\r\nAPP_GID=1002\r\n",
            ],
            'missing file' => [
                null,
                $added,
            ],
            'one key missing' => [
                "APP_UID=1000\n",
                "APP_UID=1001\nAPP_GID=1002\n",
            ],
            'other settings and comments' => [
                "# local settings\nAPP_PORT=9090\n\nYII_ENV=prod\n",
                "# local settings\nAPP_PORT=9090\n\nYII_ENV=prod\n{$added}",
            ],
            'quoted id followed by a comment without a space' => [
                "APP_UID=\"1000\"# host\nAPP_GID='1000'# host\n",
                "APP_UID=\"1001\"# host\nAPP_GID='1002'# host\n",
            ],
            'quoted value of several lines left alone, double quotes' => [
                "BANNER=\"settings \\\" quoted\nAPP_UID=7\nend\"\nAPP_GID=1002\n",
                "BANNER=\"settings \\\" quoted\nAPP_UID=7\nend\"\nAPP_GID=1002\nAPP_UID=1001\n",
            ],
            'quoted value of several lines left alone, single quotes' => [
                "BANNER='settings\nAPP_UID=7\nend'\nAPP_GID=1002\n",
                "BANNER='settings\nAPP_UID=7\nend'\nAPP_GID=1002\nAPP_UID=1001\n",
            ],
            'quoted value that ends on its line opens nothing' => [
                "NAME='shop' # one line\nAPP_UID=7\nAPP_GID=7\n",
                "NAME='shop' # one line\nAPP_UID=1001\nAPP_GID=1002\n",
            ],
            'similar names left alone' => [
                "APP_UIDS=7\n# APP_UID=7\nMY_APP_GID=7\n",
                "APP_UIDS=7\n# APP_UID=7\nMY_APP_GID=7\n{$added}",
            ],
            'stale ids replaced in place' => [
                "APP_PORT=9090\nAPP_UID=1000\n# keep me\nAPP_GID=1000\nYII_ENV=prod\n",
                "APP_PORT=9090\nAPP_UID=1001\n# keep me\nAPP_GID=1002\nYII_ENV=prod\n",
            ],
            'windows line endings' => [
                "# local settings\r\nAPP_PORT=9090\r\n",
                "# local settings\r\nAPP_PORT=9090\r\n" . self::COMMENT . "\r\nAPP_UID=1001\r\nAPP_GID=1002\r\n",
            ],
        ];
    }
}
