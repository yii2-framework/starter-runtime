<?php

declare(strict_types=1);

namespace yii2\framework\starter\runtime\tests;

use Closure;
use PHPUnit\Framework\Attributes\{DataProviderExternal, RequiresFunction};
use PHPUnit\Framework\TestCase;
use RuntimeException;
use yii2\framework\starter\runtime\tests\Provider\HostUserProvider;
use yii2\framework\starter\runtime\tests\Support\{FileTree, PhpProcess};

use function chmod;
use function clearstatcache;
use function dirname;
use function file_get_contents;
use function file_put_contents;
use function filemtime;
use function is_file;
use function is_writable;
use function mkdir;
use function posix_getegid;
use function posix_geteuid;
use function time;
use function touch;

use const PHP_EOL;

/**
 * Tests for `layers/shared/project/docker/host-user.php`, which Composer runs after each install and update to write
 * `APP_UID` and `APP_GID` into the environment file Docker Compose reads. The tests call the function the file returns
 * when it is required, with their own file and ids, and run the file in a child process as Composer runs it.
 *
 * {@see HostUserProvider} for test case data providers.
 */
final class HostUserTest extends TestCase
{
    private const string SCRIPT = 'layers/shared/project/docker/host-user.php';

    private string $directory = '';

    public function testFailsOnAFileItCannotWrite(): void
    {
        $file = "{$this->directory}/compose.env";

        file_put_contents($file, "APP_UID=1000\n");
        chmod($file, 0o444);

        try {
            if (is_writable($file)) {
                self::markTestSkipped(
                    'The user that runs the suite can write a read-only file.',
                );
            }

            self::assertSame(
                [
                    1,
                    "Cannot update {$file}: make it readable and writable by this user, or its directory when it is "
                    . 'missing.',
                ],
                self::write($file, 1001, 1002),
                "Exit code must be '1' with the reason.",
            );
            self::assertSame(
                "APP_UID=1000\n",
                self::contents($file),
                'File must be left as it was.',
            );
        } finally {
            chmod($file, 0o644);
        }
    }

    public function testFailsWhenTheDirectoryOfAMissingFileDoesNotExist(): void
    {
        $file = "{$this->directory}/missing/compose.env";

        self::assertSame(
            1,
            self::write($file, 1001, 1002)[0],
            "Exit code must be '1'.",
        );
        self::assertDirectoryDoesNotExist(
            dirname($file),
            'Directory must not be created.',
        );
    }

    public function testFailsWhenThePathIsADirectory(): void
    {
        self::assertSame(
            1,
            self::write($this->directory, 1001, 1002)[0],
            "Exit code must be '1'.",
        );
    }

    public function testLeavesCurrentIdsAsTheyAreWrittenQuotesIncluded(): void
    {
        $file = "{$this->directory}/compose.env";

        file_put_contents($file, "APP_UID=\"1001\"\nAPP_GID='1002' # mine\n");

        self::assertSame(
            [0, "{$file} already holds APP_UID=1001 and APP_GID=1002."],
            self::write($file, 1001, 1002),
            'Result must report that nothing changes.',
        );
        self::assertSame(
            "APP_UID=\"1001\"\nAPP_GID='1002' # mine\n",
            self::contents($file),
            'Quoted values must stay as they are written.',
        );
    }

    public function testLeavesTheFileAsItIsWhenTheIdsAreUnknown(): void
    {
        $file = "{$this->directory}/compose.env";
        $missing = "{$this->directory}/missing.env";

        file_put_contents($file, "APP_UID=1000\n");

        self::assertSame(
            [
                0,
                "Left {$file} as it is: without the posix extension PHP cannot tell the user and group ids here, so "
                . 'Docker Compose uses the APP_UID and APP_GID the file holds, or 1000.',
            ],
            self::write($file, null, 1002),
            "Exit code must be '0' with the reason.",
        );
        self::assertSame(
            "APP_UID=1000\n",
            self::contents($file),
            'File must be left as it was.',
        );
        self::assertSame(
            0,
            self::write($missing, 1001, null)[0],
            "Exit code must be '0'.",
        );
        self::assertFileDoesNotExist(
            $missing,
            'Missing file must not be created.',
        );
    }

    #[RequiresFunction('posix_geteuid')]
    public function testRunAsAScriptExitsWithOneOnAFileItCannotWrite(): void
    {
        // the directory of the test stands for a file that cannot be written; without the posix extension the script
        // would stop before it looks at the file.
        $result = PhpProcess::run($this->directory, dirname(__DIR__) . '/' . self::SCRIPT, $this->directory);

        self::assertSame(
            1,
            $result->exitCode,
            "Exit code must be '1', so the Composer run fails.",
        );
        self::assertSame(
            '',
            $result->output,
            'Standard output must stay empty.',
        );
        self::assertSame(
            "Cannot update {$this->directory}: make it readable and writable by this user, or its directory when it is "
            . 'missing.' . PHP_EOL,
            $result->errorOutput,
            'Standard error must give the reason.',
        );
    }

    public function testRunAsAScriptWithoutPosixLeavesTheFileAndExitsWithZero(): void
    {
        $file = "{$this->directory}/compose.env";

        $result = PhpProcess::run(
            $this->directory,
            '-d',
            'disable_functions=posix_geteuid,posix_getegid',
            dirname(__DIR__) . '/' . self::SCRIPT,
            $file,
        );

        self::assertSame(
            0,
            $result->exitCode,
            "Exit code must be '0', so the Composer run goes on.",
        );
        self::assertStringStartsWith(
            "Left {$file} as it is: without the posix extension",
            $result->output,
            'Standard output must say why nothing changed.',
        );
        self::assertFileDoesNotExist(
            $file,
            'File must not be created.',
        );
    }

    #[RequiresFunction('posix_geteuid')]
    public function testRunAsAScriptWritesTheIdsOfTheUserThatRunsIt(): void
    {
        $file = "{$this->directory}/compose.env";

        $uid = posix_geteuid();
        $gid = posix_getegid();

        $result = PhpProcess::run($this->directory, dirname(__DIR__) . '/' . self::SCRIPT, $file);

        self::assertSame(
            0,
            $result->exitCode,
            "Exit code must be '0'.",
        );
        self::assertSame(
            "Wrote APP_UID={$uid} and APP_GID={$gid} into {$file}: the containers run as the owner of the project."
            . PHP_EOL,
            $result->output,
            'Standard output must report the ids.',
        );
        self::assertSame(
            '',
            $result->errorOutput,
            'Standard error must stay empty.',
        );
        self::assertSame(
            HostUserProvider::COMMENT . "\nAPP_UID={$uid}\nAPP_GID={$gid}\n",
            self::contents($file),
            'File must hold the ids of the process.',
        );
    }

    #[RequiresFunction('posix_geteuid')]
    public function testRunByAProgramThatRequiresItAsItsScriptWritesTheIds(): void
    {
        $file = "{$this->directory}/compose.env";
        $runner = "{$this->directory}/runner.php";

        // what the static binary of the installer does to run a script: it names it in `SCRIPT_FILENAME` and requires it.
        file_put_contents(
            $runner,
            '<?php $_SERVER["argv"] = $argv = [$argv[1], $argv[2]]; $_SERVER["SCRIPT_FILENAME"] = $argv[0]; '
            . 'require $argv[0];',
        );

        $result = PhpProcess::run($this->directory, $runner, dirname(__DIR__) . '/' . self::SCRIPT, $file);

        self::assertSame(
            0,
            $result->exitCode,
            "Exit code must be '0'.",
        );
        self::assertSame(
            HostUserProvider::COMMENT . "\nAPP_UID=" . posix_geteuid() . "\nAPP_GID=" . posix_getegid() . "\n",
            self::contents($file),
            'File must hold the ids of the process.',
        );
    }

    public function testSecondRunChangesNothing(): void
    {
        $file = "{$this->directory}/compose.env";

        self::write($file, 1001, 1002);

        $written = self::contents($file);

        touch($file, time() - 3600);
        clearstatcache();

        $modified = filemtime($file);

        self::assertSame(
            [0, "{$file} already holds APP_UID=1001 and APP_GID=1002."],
            self::write($file, 1001, 1002),
            'Second run must report that nothing changes.',
        );

        clearstatcache();

        self::assertSame(
            $written,
            self::contents($file),
            'Content must stay the same.',
        );
        self::assertSame(
            $modified,
            filemtime($file),
            'File must not be written again.',
        );
    }

    #[DataProviderExternal(HostUserProvider::class, 'updates')]
    public function testWritesTheIdsAndKeepsEveryOtherLine(string|null $content, string $expected): void
    {
        $file = "{$this->directory}/compose.env";

        if ($content !== null) {
            file_put_contents($file, $content);
        }

        self::assertSame(
            [0, "Wrote APP_UID=1001 and APP_GID=1002 into {$file}: the containers run as the owner of the project."],
            self::write($file, 1001, 1002),
            'Result must report the ids.',
        );
        self::assertSame(
            $expected,
            self::contents($file),
            'Only the lines of the two keys may change.',
        );
    }

    protected function setUp(): void
    {
        parent::setUp();

        // one directory, emptied before every test.
        $this->directory = dirname(__DIR__) . '/runtime/tests/host-user';

        FileTree::remove($this->directory);

        if (!mkdir($this->directory, 0o777, true)) {
            throw new RuntimeException(
                "Unable to create '{$this->directory}'.",
            );
        }
    }

    private static function contents(string $file): string
    {
        $content = is_file($file) ? file_get_contents($file) : false;

        if ($content === false) {
            throw new RuntimeException(
                "Unable to read '{$file}'.",
            );
        }

        return $content;
    }

    /**
     * Requires the script, as a test does, and calls the function it returns.
     *
     * @return array{int, string} Exit code and message.
     */
    private static function write(string $file, int|null $uid, int|null $gid): array
    {
        $write = require dirname(__DIR__) . '/' . self::SCRIPT;

        self::assertInstanceOf(
            Closure::class,
            $write,
            'Required script must return its function.',
        );

        $result = $write($file, $uid, $gid);

        self::assertIsArray(
            $result,
            'Function must return an array.',
        );
        self::assertIsInt(
            $result[0] ?? null,
            'Exit code must be an integer.',
        );
        self::assertIsString(
            $result[1] ?? null,
            'Message must be a string.',
        );

        return [$result[0], $result[1]];
    }
}
