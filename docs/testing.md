# Testing

This package ships no library code: what it distributes is `scaffold.json` and the files under `layers/`, among them the
entry scripts and configuration files of the worker layers, the two PHP files every layer copies from
`layers/shared/project`, the Composer script `docker/host-user.php` and the configuration fragment
`config/modules/debug-runtime.php`, and the `.gitignore` stub every layer appends from `layers/shared/stubs`. The suite
checks the manifest through the engine that applies it, [`php-forge/scaffold`][scaffold], against the files of
[`yii2-framework/starter`][starter], and runs the two shared files directly.

## Run the checks

```bash
composer tests          # PHPUnit
composer static         # PHPStan on the tests and the PHP files of the layers
composer ecs-check      # coding standard of the tests and the PHP files of the layers
composer rector-check   # Rector, without changing files
```

On PHP 8.6 install the development requirements with `composer update --ignore-platform-req=php`. They include the
packages the worker layers require, so PHPStan analyses the entry scripts against them; `yii2-extensions/road-runner`
needs the `sockets` extension.

## How the suite works

- `tests/Support/ScaffoldProject.php` builds a project under `runtime/tests/<name>`. Its `composer.json` allows the
  starter, and its `vendor/composer/installed.php` names the starter Composer installed for this repository and a copy
  of what the package distributes: `composer.json`, `scaffold.json` and `layers/`. The starter is applied first, as in a
  new application.
- Each test then runs the `vendor/bin/scaffold` console application in a child process (`add`, `remove`, `prune`,
  `reapply`, `sync`, `status --format=json`), so the manifest is loaded, resolved and applied as in a real project.
  `COMPOSER` and `COMPOSER_VENDOR_DIR` are left out of the child environment.
- `tests/Provider/LayerProvider.php` holds the expected files and Composer requirements of each layer, the same tables
  as the [installation guide](installation.md#layers).
- `docker/host-user.php` returns its function when a test requires it, and runs only when it is the main script, as
  Composer runs it. The tests call the function with their own file under `runtime/tests/host-user` and their own ids,
  and run the file in a child process through `tests/Support/PhpProcess.php`, once with
  `-d disable_functions=posix_geteuid,posix_getegid` to stand for a PHP without the `posix` extension.
- `config/modules/debug-runtime.php` reads the route table that `DEBUG_ROUTE_TABLE` names; the tests set it to the files
  under `tests/Fixture/route`, one of them copied from a container of the `apache` layer, and load the fragment once
  through the real `config/web.php` of the starter.
- `php-forge/scaffold` `^0.6` is a development requirement with its Composer plugin disabled in `allow-plugins`: the
  tests use the console application only, and nothing is scaffolded into this repository.
- The PHP files of the layers are linted by the PHP that runs the suite, analysed by PHPStan and checked by ECS and
  Rector. PHPStan ignores only the missing files the entry scripts require, `vendor/autoload.php` and `config/web.php`
  of the project they are copied to.

## What is covered

| Tests                | Cover                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| -------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `LayerTest`          | For each layer, `add --layer=<name> --yes` writes exactly the documented files, the shared ones included, in mode `replace`, and `.gitignore` in mode `append`, with the bytes of their source; appended to the `.gitignore` of the installer, the stub follows its lines after a blank line, a file that already lists `.env` stays byte for byte, and a second run changes nothing; after `remove`, `prune` keeps a `.gitignore` that holds lines of the project, with the entry; the files of the starter stay synced; `composer.json` records the selection, gains exactly the documented requirements, none for a classic layer, and `@php docker/host-user.php` in `post-install-cmd` and `post-update-cmd`, after the scripts the project lists; a script the project writes as a string stays and `add` says so. For each switch between two layers, the orphans are the files only the old layer ships, `prune --force` deletes them, the files of the new layer are in place, `public/index.php` is the one of the new layer or of the starter, each script is listed once, and `require` holds only the packages of the new layer; between the two worker layers `remove` names `httpsoft/http-message` with the old runtime package in its closing `composer update` line and `add` requires it again. Removing a worker layer gives `public/index.php` back to the starter and `composer.json` back to its bytes before `add`, with no contribution named for review and a closing line on standard error that names the `composer update` to run; removing `apache` from a project with scripts of its own restores it byte for byte and asks only for `composer update --lock`; a constraint the project changed stays and is named, and a script entry it edited stays without a notice. An edited `public/index.php` is kept as a `conflict` until `reapply --force`. An unknown layer, and a project that selects none, are stopped with the list of layers.                                                                                                                                                                                                                                                              |
| `ManifestTest`       | `scaffold.json` declares only `composer`, `modes` and `layers`, so a project cannot take the package without a layer; `composer` holds only the two scripts and no layer replaces them; `modes` holds only `.gitignore` in `append`, every layer copies the stub to it and none names another mode for it; the five documented layers each have their `summary`, `requires-tools` and `extends`; every file under `layers/` is the source of a layer; every PHP file under `layers/` has a valid syntax; `composer.json` names the manifest, requires only PHP and the starter, and develops against the constraints the layers contribute.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| `PublishedImageTest` | The `compose.yaml` of `apache`, `franken-php`, `franken-php-worker` and `road-runner` runs `${APP_IMAGE:-...}` with the rolling `8.5-debian-dev` tag of its image and declares no `build`, `command` or `entrypoint` and nothing that needs `curl`; it mounts only the project at `/app`; its health check holds only the timings of the layers, so the check of the image stays; outside comments, it writes every variable as `${NAME:-default}`, and the `Caddyfile` of the FrankenPHP layers as `{$NAME:default}`. `apache` sets `APP_BASE_DIR` (`/app`), `APP_PUBLIC_DIR` (`public`), `APACHE_HTTP_PORT` (`8080`), `APACHE_SSL_ENABLED` (`false`), `APACHE_STATIC_CACHE_MAX_AGE` (`0`), `ENABLE_HEALTH_ENDPOINT` (`false`), `PHP_DISPLAY_ERRORS` (`1`), `SKIP_COMPOSER_INSTALL` (`true`), `XDEBUG_MODE` (`develop`), `HOME` and `COMPOSER_HOME`, and its `public/.htaccess` holds only `RewriteOptions Inherit`, `RewriteBase /` and the refusals of hidden paths and PHP files other than the entry script. `road-runner` sets `SKIP_COMPOSER_INSTALL` (`true`), `XDEBUG_MODE` (`off`), `HOME` and `COMPOSER_HOME`; its `.rr.yaml` reads `ROADRUNNER_HTTP_ADDRESS`, `ROADRUNNER_STATUS_ADDRESS`, `ROADRUNNER_RPC_ADDRESS`, `ROADRUNNER_GRACE_PERIOD`, `ROADRUNNER_LOG_MODE` and `APP_PUBLIC_DIR` at their keys, each with the default of the image (the log mode with `development`, where the image has `production`), and `compose.yaml` passes the first five and `HEALTHCHECK_PATH` with the same defaults. The FrankenPHP layers share one `Caddyfile`, which reads `FRANKENPHP_HTTP_PORT`, `FRANKENPHP_MODE`, `FRANKENPHP_WORKER_COUNT`, `FRANKENPHP_MAX_REQUESTS`, `FRANKENPHP_ADMIN_ADDRESS`, `HEALTHCHECK_PATH` and `APP_PUBLIC_DIR` with the defaults of the image and answers the health path to `127.0.0.1` and `::1`; their `compose.yaml` passes `FRANKENPHP_HTTP_PORT`, `FRANKENPHP_MAX_REQUESTS`, `FRANKENPHP_ADMIN_ADDRESS` (`off`, a Unix socket under `franken-php-worker`), `FRANKENPHP_STOP_TIMEOUT`, `HEALTHCHECK_PATH`, `PHP_DISPLAY_ERRORS` (`1`), `SKIP_COMPOSER_INSTALL` (`true`) and `XDEBUG_MODE` (`develop`, `off` under `franken-php-worker`), and the worker layer sets `FRANKENPHP_MODE` to `worker`. |
| `HostUserTest`       | `docker/host-user.php` creates the file, adds the two keys with their comment, replaces their values in place, keeps every other line, the line endings, `export`, quotes and trailing comments, writes nothing when the ids are current, leaves the file alone and exits with `0` when the ids are unknown, and exits with `1` on a read-only file, a directory or a missing directory. Run as a script, it writes the ids of the process, says why it changes nothing without `posix`, and reports a failure on standard error.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| `DebugRuntimeTest`   | `config/modules/debug-runtime.php` adds nothing without `DEBUG_ROUTE_TABLE` or with it empty; with a route table it allows loopback and the gateway of the default route with the lowest metric, and loopback only for a table that is missing, a directory, empty, malformed, without a default route, with a route that is down, without a gateway or with the gateway `0.0.0.0`; it defines no variable in the file that requires it; through the `config/web.php` of the starter, the `debug` module keeps its class and gains the addresses.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |

## What is not covered

The suite does not start the servers. Each layer is served by hand before a release:

1. Create an application from the starter, require this package and add the layer, then run `composer update --lock`, or
   `composer update` after a worker layer: the output shows `@php docker/host-user.php` writing `APP_UID` and `APP_GID`,
   and `docker compose config` shows them as the `user` of the PHP service. In a `git init` of the project, `git status`
   does not list `.env`, also with the `bootstrap` layer of `yii2-framework/starter-frontend` added before or after, and
   `vendor/bin/scaffold status --exit-code` answers `0`.
2. Run `./yii migrate`, then `docker compose up --detach --build --wait`: it returns within a few seconds of the start,
   and `docker compose ps --format json` shows the port published on `127.0.0.1` only, with every service `healthy`.
   Under every layer but `nginx` the first start pulls the image instead of building one. Under `franken-php` and
   `franken-php-worker`, update a project that has the layer of the previous release: Composer reports
   `docker/franken-php/Dockerfile` as an orphan, the next start runs the image, and `docker compose logs app` shows no
   warning of the entrypoint.
3. Expect 200 from `/`, `/site/about`, `/site/contact`, `/user/login` and a file under `public/images/`; 404 from Yii
   for a missing path; 403 for `/.env`, `/.healthz`, `/assets/.gitignore` and `/router.php` (404 from Yii under
   `road-runner`); the three security headers on every answer; and a login as the seeded administrator, after which
   `/user/index` answers 200.
4. Expect the debug toolbar on `/` and 200 from `/debug` from the host, 403 from `/debug` requested by another container
   on the network of the project, and no file under `runtime/` or `public/assets/` owned by another user than you.
5. Under a worker layer, serve one worker (`FRANKENPHP_WORKER_COUNT: 1` in the `environment` of `compose.override.yaml`,
   or `rr serve -o http.pool.num_workers=1`) and interleave requests of the administrator and of a guest: the guest
   never sees the pages or the flash messages of the administrator, the contact form posts, and memory stays bounded
   over a few hundred requests. A changed class is served once the workers restart.
6. Under `road-runner`, start it again with `ROADRUNNER_STATUS_ADDRESS` and `HEALTHCHECK_PATH` changed in the
   environment of the command: it turns healthy, and the status plugin answers only on the new address; with
   `ROADRUNNER_HTTP_ADDRESS` changed, RoadRunner listens there. Repeat steps 2 and 3 with `APP_IMAGE` set to the `prod`
   variant and to a frozen tag of the image, check that `docker compose logs app` shows no warning of the entrypoint and
   that `docker compose exec app rr reset` serves a changed class, and build the image locally as the installation guide
   describes. Update a project that has the layer of the previous release: Composer reports
   `docker/road-runner/Dockerfile` as an orphan, and the next start runs the image. Run `rr serve` from the project root
   on the host too, with no variable set, or only `ROADRUNNER_HTTP_ADDRESS` when port 8080 is taken.
7. Under `apache`, repeat steps 2 and 3 with `APP_IMAGE` set to the `prod` variant and to a frozen tag of the image;
   expect `/site/about/` redirected to `/site/about`, `/?GLOBALS=1` refused with 403, `/router.php` and a file under a
   hidden directory refused with 403, each security header once on a page, a static file and a refused path, and
   `/health` answered by the application. Expect `Cache-Control: max-age=0` on a stylesheet, an image and a font, and
   `max-age=31536000` with `APACHE_STATIC_CACHE_MAX_AGE=31536000` (from image `v2.9.0`); a PHP warning raised before the
   application in the answer, and none with `PHP_DISPLAY_ERRORS=0`; a changed class served on the next request in `dev`.
   Build the image locally as the installation guide describes, and update a project that has the layer of the previous
   release: Composer reports `docker/apache/Dockerfile` and `docker/apache/site.conf` as orphans, and the next start
   runs the image.
8. Run `docker compose down --rmi local`.

CI measures no coverage and runs no mutation testing: the package has no library code. Locally, PCOV measures the two
shared files:

```bash
php -d pcov.enabled=1 vendor/bin/phpunit --coverage-filter layers/shared --coverage-text
```

The lines it leaves uncovered are those `docker/host-user.php` runs only as the main script, which the tests run in a
child process, and the branch for a write that fails after the checks passed.

## Repository quality checks

CI runs actionlint, codespell, EditorConfig Checker, markdownlint-cli2, Prettier and yamllint through the shared
[yii2-framework/actions](https://github.com/yii2-framework/actions) quality workflow, and zizmor and Gitleaks through
its security workflow.

```bash
composer actionlint
composer zizmor -- --offline
```

[scaffold]: https://github.com/php-forge/scaffold
[starter]: https://github.com/yii2-framework/starter
