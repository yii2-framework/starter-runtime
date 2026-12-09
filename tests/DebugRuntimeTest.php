<?php

declare(strict_types=1);

namespace yii2\framework\starter\runtime\tests;

use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use yii2\framework\starter\runtime\tests\Provider\DebugRuntimeProvider;
use yii2\framework\starter\runtime\tests\Support\{Json, ScaffoldProject};

use function define;
use function defined;
use function dirname;
use function get_defined_vars;
use function putenv;

/**
 * Tests for `layers/shared/project/config/modules/debug-runtime.php`, the configuration fragment every layer ships so
 * the debugger answers the requests Docker forwards from the default gateway of the container. The route table is a
 * fixture named by the `DEBUG_ROUTE_TABLE` variable, as `compose.yaml` names `/proc/net/route`.
 *
 * {@see DebugRuntimeProvider} for test case data providers.
 */
final class DebugRuntimeTest extends TestCase
{
    private const string FRAGMENT = 'layers/shared/project/config/modules/debug-runtime.php';

    /**
     * @param list<string> $allowed
     */
    #[DataProviderExternal(DebugRuntimeProvider::class, 'routeTables')]
    public function testAllowsLoopbackAndOnlyTheDefaultGatewayOfTheRouteTable(string $routeTable, array $allowed): void
    {
        putenv("DEBUG_ROUTE_TABLE={$routeTable}");

        self::assertSame(
            ['debug' => ['allowedIPs' => $allowed]],
            self::fragment(),
            'Addresses must be loopback and the gateway the table lists, if any.',
        );
    }

    public function testContributesNothingWithoutTheVariable(): void
    {
        putenv('DEBUG_ROUTE_TABLE');

        self::assertSame(
            [],
            self::fragment(),
            'Absent variable must add nothing.',
        );

        putenv('DEBUG_ROUTE_TABLE=');

        self::assertSame(
            [],
            self::fragment(),
            'Empty variable must add nothing.',
        );
    }

    public function testDefinesNoVariableInTheConfigurationThatRequiresIt(): void
    {
        // `config/web.php` requires the fragments inside its own loop over `$file`.
        $file = 'config/modules/debug-runtime.php';

        putenv('DEBUG_ROUTE_TABLE=' . dirname(__DIR__) . '/tests/Fixture/route/docker.txt');

        $before = get_defined_vars();

        $fragment = require dirname(__DIR__) . '/' . self::FRAGMENT;

        $after = get_defined_vars();

        unset($after['before'], $after['fragment']);

        self::assertSame(
            $before,
            $after,
            'Variables of the requiring scope must stay as they were.',
        );
    }

    public function testStarterConfigurationAllowsTheGatewayInTheDebugModule(): void
    {
        $project = ScaffoldProject::create('debug-runtime');

        self::assertSame(
            0,
            $project->run('add', ScaffoldProject::PACKAGE, '--layer=apache', '--yes')->exitCode,
            'Add must succeed.',
        );

        // `config/web.php` refuses an empty cookie validation key, which the installer generates in a real project.
        $project->write('config/params.php', "<?php\n\nreturn ['cookieValidationKey' => 'test'];\n");

        // the entry script of the starter defines both; nothing else in the suite does.
        defined('YII_ENV') || define('YII_ENV', 'dev');
        defined('YII_DEBUG') || define('YII_DEBUG', true);

        putenv('DEBUG_ROUTE_TABLE=' . dirname(__DIR__) . '/tests/Fixture/route/docker.txt');

        $config = require $project->path('config/web.php');

        self::assertIsArray(
            $config,
            'Configuration must be an array.',
        );
        self::assertSame(
            [
                'class' => 'yii\debug\Module',
                'allowedIPs' => [
                    '127.0.0.1',
                    '::1',
                    '172.22.0.1',
                ],
            ],
            Json::find($config, 'modules', 'debug'),
            'Module must keep its class and gain the addresses.',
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
    private static function fragment(): array
    {
        $fragment = require dirname(__DIR__) . '/' . self::FRAGMENT;

        self::assertIsArray(
            $fragment,
            'Fragment must return an array.',
        );

        return $fragment;
    }
}
