<?php

declare(strict_types=1);

namespace yii2\framework\starter\runtime\tests;

use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use yii\debug\Module;
use yii2\framework\starter\runtime\tests\Provider\DebugRuntimeProvider;
use yii2\framework\starter\runtime\tests\Support\{Json, PhpProcess, ScaffoldProject};

use function dirname;
use function get_defined_vars;
use function putenv;

/**
 * Tests for `layers/shared/project/config/extensions/debug-runtime.php`, the configuration file every runtime layer
 * ships so the debugger answers the requests Docker forwards from the default gateway of the container. The route table
 * is a fixture named by the `DEBUG_ROUTE_TABLE` variable, as `compose.yaml` names `/proc/net/route`.
 *
 * {@see DebugRuntimeProvider} for test case data providers.
 */
final class DebugRuntimeTest extends TestCase
{
    private const string EXTENSION = 'layers/shared/project/config/extensions/debug-runtime.php';

    /**
     * @param list<string> $allowed
     */
    #[DataProviderExternal(DebugRuntimeProvider::class, 'routeTables')]
    public function testAllowsLoopbackAndOnlyTheDefaultGatewayOfTheRouteTable(string $routeTable, array $allowed): void
    {
        putenv("DEBUG_ROUTE_TABLE={$routeTable}");

        self::assertSame(
            ['modules' => ['debug' => ['allowedIPs' => $allowed]]],
            self::extension(),
            'Addresses must be loopback and the gateway the table lists, if any.',
        );
    }

    public function testContributesNothingWithoutTheDebugger(): void
    {
        putenv('DEBUG_ROUTE_TABLE=' . dirname(__DIR__) . '/tests/Fixture/route/docker.txt');

        // the child process has no autoloader, so the class of the debugger does not exist there.
        $result = PhpProcess::run(
            ScaffoldProject::create('debug-absent')->path('runtime'),
            '-r',
            'echo json_encode(require $argv[1]);',
            dirname(__DIR__) . '/' . self::EXTENSION,
        );

        self::assertSame(
            0,
            $result->exitCode,
            'File must load.',
        );
        self::assertSame(
            '[]',
            $result->output,
            'Options without a class would make Yii throw.',
        );
    }

    public function testContributesNothingWithoutTheVariable(): void
    {
        putenv('DEBUG_ROUTE_TABLE');

        self::assertSame(
            [],
            self::extension(),
            'Absent variable must add nothing.',
        );

        putenv('DEBUG_ROUTE_TABLE=');

        self::assertSame(
            [],
            self::extension(),
            'Empty variable must add nothing.',
        );
    }

    public function testDefinesNoVariableInTheConfigurationThatRequiresIt(): void
    {
        // `config/web.php` requires the files through a function whose parameter is `$file`.
        $file = 'config/extensions/debug-runtime.php';

        putenv('DEBUG_ROUTE_TABLE=' . dirname(__DIR__) . '/tests/Fixture/route/docker.txt');

        $before = get_defined_vars();

        $extension = require dirname(__DIR__) . '/' . self::EXTENSION;

        $after = get_defined_vars();

        unset($after['before'], $after['extension']);

        self::assertSame(
            $before,
            $after,
            'Variables of the requiring scope must stay as they were.',
        );
    }

    public function testStarterConfigurationAddsTheAddressesOfAnotherFile(): void
    {
        putenv('DEBUG_ROUTE_TABLE=' . dirname(__DIR__) . '/tests/Fixture/route/docker.txt');

        $project = self::projectWithDebugger("'allowedIPs' => ['192.168.1.20']");

        self::assertSame(
            ['127.0.0.1', '::1', '172.22.0.1', '192.168.1.20'],
            Json::find($project->webConfiguration(), 'modules', 'debug', 'allowedIPs'),
            'Lists must be appended.',
        );
    }

    public function testStarterConfigurationAllowsTheGatewayInTheDebugModule(): void
    {
        putenv('DEBUG_ROUTE_TABLE=' . dirname(__DIR__) . '/tests/Fixture/route/docker.txt');

        $config = self::projectWithDebugger()->webConfiguration();

        self::assertSame(
            Module::class,
            Json::find($config, 'modules', 'debug', 'class'),
            'Module must keep its class.',
        );
        self::assertSame(
            ['127.0.0.1', '::1', '172.22.0.1'],
            Json::find($config, 'modules', 'debug', 'allowedIPs'),
            'Module must gain the addresses.',
        );
    }

    protected function tearDown(): void
    {
        putenv('DEBUG_ROUTE_TABLE');

        parent::tearDown();
    }

    /**
     * @return array<mixed>
     */
    private static function extension(): array
    {
        $extension = require dirname(__DIR__) . '/' . self::EXTENSION;

        self::assertIsArray(
            $extension,
            'File must return an array.',
        );

        return $extension;
    }

    /**
     * Creates a project with a runtime layer and the file a debugger layer adds.
     */
    private static function projectWithDebugger(string $options = ''): ScaffoldProject
    {
        $project = ScaffoldProject::create('debug-runtime');

        self::assertSame(
            0,
            $project->run('add', ScaffoldProject::PACKAGE, '--layer=apache', '--yes')->exitCode,
            'Add must succeed.',
        );

        $project->write(
            'config/extensions/debug.php',
            "<?php\n\nreturn ['modules' => ['debug' => ['class' => \\yii\\debug\\Module::class, {$options}]]];\n",
        );

        return $project;
    }
}
