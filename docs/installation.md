# Installation guide

This guide adds one runtime layer of `yii2-framework/starter-runtime` to an application created from
[`yii2-framework/starter`][starter], and starts it.

## Requirements

- An application built from `yii2-framework/starter`, with [`php-forge/scaffold`][scaffold] `^0.5`: layers need that
  version.
- PHP `8.3` or later on the host, for Composer and the console commands. On PHP 8.6 add `--ignore-platform-req=php` to
  the Composer commands until `ezyang/htmlpurifier`, a requirement of Yii 22.0, allows it.
- For `road-runner`, the `sockets` extension in the PHP of the host as well: Composer checks it for
  `yii2-extensions/road-runner`. Without it, add `--ignore-platform-req=ext-sockets` to the Composer commands; the image
  of the layer has the extension.
- Docker with the Compose plugin (`docker compose`). The first start pulls the base image of the layer and builds the
  image of the application.

## 1. Require the package

```bash
composer require yii2-framework/starter-runtime:^0.1@dev
```

The package requires only the starter. Nothing is written into the project until you add a layer.

## 2. Add a layer

```bash
vendor/bin/scaffold add yii2-framework/starter-runtime --layer=nginx          # shows the plan
vendor/bin/scaffold add yii2-framework/starter-runtime --layer=nginx --yes    # applies it
```

`add` lists the package in `extra.scaffold.allowed-packages` and records the layer in `extra.scaffold.layer`. Then it
writes the files of the layer, listed under [Layers](#layers). Every file is written in mode `replace`: a release of
this package updates it on the next Composer run until you edit it; an edited file is skipped and reported by
`vendor/bin/scaffold status`.

The classic layers, `apache`, `nginx` and `franken-php`, contribute nothing else to `composer.json`, so no
`composer update` is needed. A worker layer, `franken-php-worker` or `road-runner`, also adds its packages to the
`require` section and asks for an update; `add` never runs Composer, and the entry script of the layer needs those
packages, so run the update before you start the application:

```bash
vendor/bin/scaffold add yii2-framework/starter-runtime --layer=road-runner --yes
composer update
```

## 3. Start the application

```bash
./yii migrate
docker compose up --detach
```

The application answers at `http://localhost:8080`. `docker compose down` stops it.

- The project is mounted in the container at `/app`, so a change to a file is served on the next request. Under a worker
  layer that holds for static files and views only; see [Working with a worker layer](#working-with-a-worker-layer).
- PHP runs as the user and group `1000`, so it can write `runtime/` and `public/assets/`, and the files it creates
  belong to you. When `id -u` or `id -g` prints another number, write both into a `.env` file next to `compose.yaml`;
  Compose reads it:

  ```bash
  printf 'UID=%s\nGID=%s\n' "$(id -u)" "$(id -g)" > .env
  ```

- `APP_PORT` in the same file, or in the environment, changes the port on the host.
- Keep other changes in `compose.override.yaml`, which Compose merges into `compose.yaml` and no layer ships.
- `docker compose exec app ./yii <command>` runs a console command inside the container.

## Layers

### `apache`

Apache 2.4 with mod_php, in one container.

| Destination                | Mode      | Note                                                                                                               |
| -------------------------- | --------- | ------------------------------------------------------------------------------------------------------------------ |
| `compose.yaml`             | `replace` | Service `app`: builds `docker/apache`, runs as `UID:GID`, maps `APP_PORT` to port 8080 of the container.           |
| `docker/apache/Dockerfile` | `replace` | `php:8.5-apache` with intl, mod_rewrite, mod_headers and `php.ini-development`; Apache listens on 8080.            |
| `docker/apache/site.conf`  | `replace` | Virtual host mounted over the default site: document root `/app/public`, `AllowOverride FileInfo`.                 |
| `public/.htaccess`         | `replace` | Routing, refused paths and headers; see [What the server configuration does](#what-the-server-configuration-does). |

Without Docker, any Apache 2.4 serves the project with `public/` as the document root, `AllowOverride FileInfo` (or
`All`) for it, and mod_rewrite and mod_headers enabled; `public/.htaccess` does the rest. When a module is missing,
Apache answers 500 and its error log names the directive it does not know.

### `nginx`

nginx and PHP-FPM, in two containers.

| Destination                 | Mode      | Note                                                                                                                                                    |
| --------------------------- | --------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `compose.yaml`              | `replace` | Service `app` (PHP-FPM, runs as `UID:GID`) and service `web` (`nginx:stable-alpine`, maps `APP_PORT` to port 80); `web` sees only `public/`, read-only. |
| `docker/nginx/default.conf` | `replace` | Server block: root `/app/public`, the entry script to `app:9000`, refused paths and headers.                                                            |
| `docker/php-fpm/Dockerfile` | `replace` | `php:8.5-fpm` with intl and `php.ini-development`.                                                                                                      |

Without Docker, include the server block in the nginx configuration, then point `root` at the `public/` directory of the
project and `fastcgi_pass` at your PHP-FPM. PHP-FPM must find the project under the same path as nginx, because nginx
sends it the path of the entry script.

### `franken-php`

FrankenPHP in classic mode, in one container: the `Caddyfile` declares no worker, so every request runs
`public/index.php` from the start, as under PHP-FPM.

| Destination                     | Mode      | Note                                                                                                                                  |
| ------------------------------- | --------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| `Caddyfile`                     | `replace` | `public/` over plain HTTP on port 8080, refused paths, headers and an access log.                                                     |
| `compose.yaml`                  | `replace` | Service `app`: builds `docker/franken-php`, runs `frankenphp run --config /app/Caddyfile` as `UID:GID`, maps `APP_PORT` to port 8080. |
| `docker/franken-php/Dockerfile` | `replace` | `dunglas/frankenphp:1-php8.5` with intl and `php.ini-development`.                                                                    |

Caddy keeps its state under `/tmp/caddy` in the container (`XDG_CONFIG_HOME`, `XDG_DATA_HOME`): the directories the
image sets belong to root. Its admin endpoint stays at the Caddy default, `localhost:2019` inside the container, where
the health check of the image reads it; `compose.yaml` does not publish it.

Without Docker, a FrankenPHP build with the intl extension serves the project with `frankenphp run --config Caddyfile`,
run from the project root.

### `franken-php-worker`

FrankenPHP in worker mode, in one container: the `Caddyfile` declares `public/index.php` as the worker script, so each
worker thread builds the application once and then answers request after request with it. FrankenPHP starts two worker
threads per CPU core.

| Destination                     | Mode      | Note                                                                                                                                                                            |
| ------------------------------- | --------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Caddyfile`                     | `replace` | The one of `franken-php` with `worker public/index.php` in the `frankenphp` global option.                                                                                      |
| `compose.yaml`                  | `replace` | The service of `franken-php`.                                                                                                                                                   |
| `config/container/runtime.php`  | `replace` | The PSR-17 factories of `httpsoft/http-message`, with which the PSR bridge builds the requests and the responses; `config/web.php` merges them into `container`.                |
| `docker/franken-php/Dockerfile` | `replace` | `dunglas/frankenphp:1-php8.5` with intl and `php.ini-development`.                                                                                                              |
| `public/index.php`              | `replace` | Takes the place of the entry script of the starter: builds `yii2\extensions\psrbridge\http\Application` from `config/web.php` and runs `yii2\extensions\frankenphp\FrankenPHP`. |

`add` writes `yii2-extensions/franken-php` `^0.5` and `httpsoft/http-message` `^1.1` into `require`; Composer installs
`yii2-extensions/psr-bridge` with them. The admin endpoint and the state directories of Caddy are those of
`franken-php`.

Without Docker, a FrankenPHP build with the intl extension serves the project with `frankenphp run --config Caddyfile`,
run from the project root.

### `road-runner`

RoadRunner with PHP CLI, in one container: RoadRunner serves the files under `public/` and hands every other request to
its workers, PHP processes that run `public/index.php`; each one builds the application once and then answers request
after request with it. RoadRunner starts one worker per CPU core.

| Destination                     | Mode      | Note                                                                                                                                                                            |
| ------------------------------- | --------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `.rr.yaml`                      | `replace` | HTTP on port 8080 with the `headers` and `static` middleware and an access log, workers that run `php public/index.php` over pipes, `max_jobs: 1000`, RPC on `127.0.0.1:6001`.  |
| `compose.yaml`                  | `replace` | Service `app`: builds `docker/road-runner`, runs `rr serve` as `UID:GID`, maps `APP_PORT` to port 8080.                                                                         |
| `config/container/runtime.php`  | `replace` | The PSR-17 factories of `httpsoft/http-message` and the RoadRunner worker, created by a closure when the runner asks for it; `config/web.php` merges them into `container`.     |
| `docker/road-runner/Dockerfile` | `replace` | `php:8.5-cli` with the `rr` binary of `ghcr.io/roadrunner-server/roadrunner:3`, intl, sockets, `php.ini-development`, and `display_errors = stderr`.                            |
| `public/index.php`              | `replace` | Takes the place of the entry script of the starter: builds `yii2\extensions\psrbridge\http\Application` from `config/web.php` and runs `yii2\extensions\roadrunner\RoadRunner`. |

`add` writes `yii2-extensions/road-runner` `^0.5` and `httpsoft/http-message` `^1.1` into `require`; Composer installs
`yii2-extensions/psr-bridge` and the PHP side of RoadRunner with them. The `rr` binary comes from the official
RoadRunner image when the image of the layer is built; the project holds none.

A worker writes PHP errors to standard error, where RoadRunner logs them: standard output carries the protocol between
RoadRunner and the worker, and a notice written there before the application handles errors, while the configuration
loads for example, stops RoadRunner with `validation failed on the message sent to STDOUT`.

Without Docker, obtain the `rr` binary as the [installation guide][road-runner-install] of `yii2-extensions/road-runner`
describes, and run `rr serve` from the project root with a PHP that has the intl and sockets extensions.

## What the server configuration does

The classic layers and `franken-php-worker` answer the same way:

| Request                                                             | Answer                                                                                            |
| ------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------- |
| A file that exists under `public/`                                  | Served as it is.                                                                                  |
| Any other path, directories included                                | Sent to `public/index.php`; Yii answers, a 404 included.                                          |
| A hidden file or directory, such as `/.env` or `/assets/.gitignore` | 403. `/.well-known/` is not refused.                                                              |
| A PHP file other than `/index.php`, such as `public/router.php`     | 403. Under nginx, a path after such a file name, as in `/router.php/x`, goes to the entry script. |

RoadRunner filters the files it serves by extension only, so `road-runner` answers some of them differently:

| Request                                                                        | Answer under `road-runner`                                                                                                        |
| ------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------- |
| A file that exists under `public/`                                             | Served as it is, unless its extension is one of `.ds_store`, `.env`, `.gitignore`, `.htaccess` and `.php`, or it has none.        |
| Any other path, `/index.php` and directories included                          | Sent to the workers; Yii answers, a 404 included. RoadRunner passes no script name, so `/index.php` is a route Yii does not know. |
| A file with a refused extension, such as `/assets/.gitignore` or `/router.php` | 404 from Yii: the request goes to the workers, which never send the file.                                                         |
| Another hidden file, such as `/.git/config` or `/.hidden.css`                  | 404 from Yii when it has no extension; served when its extension is not refused. Keep no other hidden file under `public/`.       |

Every answer, a refused one included, carries `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN` and
`Referrer-Policy: strict-origin-when-cross-origin`. `public/router.php`, the router of the PHP built-in server that the
starter ships, stays where it is and is refused like any other PHP file.

Left to you:

- **TLS.** The layers serve plain HTTP and ship no certificate or key. Terminate TLS in front of the container, or
  configure it in the server with a certificate and key you mount through `compose.override.yaml`.
- **Production.** The images serve development: `php.ini-development`, the project mounted from the host, and no
  `YII_ENV`, so the entry script runs in `dev` with the debugger. A production image copies the application, uses
  `php.ini-production` and sets `YII_ENV=prod` in the environment of the container; every image passes it to PHP. A
  PHP-FPM outside them passes it only when its pool sets `clear_env = no` or names it with `env[...]`.
- **Version headers.** `Server` and `X-Powered-By` stay at the defaults of each image.
- **Debugger.** In a container the requests come from the address of the Docker network gateway, not from `127.0.0.1`,
  so the debugger of the starter refuses them and logs a warning on each request. Allow the address it logs in a
  `config/modules/debug.php` file, which `config/web.php` reads in `dev` only:

  ```php
  <?php

  declare(strict_types=1);

  return [
      'debug' => [
          'allowedIPs' => ['127.0.0.1', '::1', '172.18.0.1'],
      ],
  ];
  ```

## Working with a worker layer

Under `franken-php-worker` and `road-runner` the application is built once per worker, not once per request.
[`yii2-extensions/psr-bridge`][psr-bridge] builds the request, the response, the session, the user and the other
components again for every request, and keeps `db` and `cache`; the configuration and the classes stay loaded.

- **Changes during development.** A view is read again on every render, so a changed view shows on the next request. A
  changed class, configuration file or other file the worker already loaded is served once the workers restart:

  ```bash
  docker compose exec app curl --request POST http://localhost:2019/frankenphp/workers/restart    # franken-php-worker
  docker compose exec app rr reset                                                                  # road-runner
  ```

  `docker compose restart app` restarts the container, which works for both.

- **Recycling.** Under `franken-php-worker` the worker script returns after 1000 requests, or when memory reaches 90% of
  `memory_limit` (128M in `php.ini-development`), and FrankenPHP starts it again; `MAX_REQUESTS` in the environment of
  the container, set in `compose.override.yaml`, changes the number of requests. Under `road-runner`, `max_jobs` in
  `.rr.yaml` replaces a worker after 1000 requests, and at 90% of `memory_limit` the worker declines new requests, so
  RoadRunner hands them to a new one.
- **Sessions.** The entry script turns off `session.use_cookies`: the bridge sends the session cookie, signed with the
  cookie validation key, in the response. It also sets the `useSession` property of the application to `false`, so a
  request opens the session only when the application reads it, as under a classic server.
- **Request state.** Code that keeps data of a visitor in a static property or a container singleton hands it to the
  next request. The bridge guide covers `resetters` and `requestScopedSingletons` for such state.
- **Debugger.** The debugger of the starter works under both: each request gets its own record, timings and peak memory
  are those of the request, and the history keeps its 50 records. Under `road-runner` the Request panel shows `$_GET`,
  `$_POST` and `$_FILES` empty, because RoadRunner does not fill those variables; the request body and the headers in
  the same panel are right.
- **PHP built-in server.** With a worker layer `public/index.php` runs only under its server: `./yii serve`, or
  `php -S localhost:8080 -t public public/router.php`, stops on the first request with a fatal error. Remove the layer
  to serve the application with the built-in server again.

## Switching to another layer

A project takes one layer of the package at a time, so a switch removes the package and adds it again:

```bash
docker compose down
vendor/bin/scaffold remove yii2-framework/starter-runtime --yes
vendor/bin/scaffold add yii2-framework/starter-runtime --layer=franken-php --yes
vendor/bin/scaffold prune --force
docker compose up --detach --build
```

- Stop the containers first, while `compose.yaml` still describes them.
- Every layer ships `compose.yaml`, so the new layer rewrites it. The other files of the old layer become orphans, and
  `prune --force` deletes the ones you did not edit. Until then nothing serves them: `public/.htaccess` is a hidden file
  that the other servers refuse, and the new `compose.yaml` does not use the Docker files of the old layer.
  `franken-php` and `franken-php-worker` share `Caddyfile` and `docker/franken-php/Dockerfile`, and the two worker
  layers share `config/container/runtime.php` and `public/index.php`: the new layer rewrites them.
- An edited `compose.yaml` is not rewritten: `add` reports it as user-modified and `vendor/bin/scaffold status` as a
  `conflict`, and the old services would start. Take the new file with
  `vendor/bin/scaffold reapply compose.yaml --force` and move your changes to `compose.override.yaml`.

When a worker layer comes or goes:

- After adding a worker layer, run `composer update` before `docker compose up --detach --build`.
- When the worker layer goes, `public/index.php` becomes the entry script of the starter again, and
  `config/container/runtime.php` an orphan that `prune --force` deletes.
- `remove` leaves the packages of the worker layer in `require` and names each one:
  `composer.json still holds "require.yii2-extensions/franken-php", which "yii2-framework/starter-runtime" contributes; review it by hand.`
  Take out the ones the new layer and the application do not use; the two worker layers share `httpsoft/http-message`:

  ```bash
  composer remove yii2-extensions/franken-php httpsoft/http-message    # after franken-php-worker
  composer remove yii2-extensions/road-runner httpsoft/http-message    # after road-runner
  ```

- `public/index.php` is `replace` both ways, so an edited one is not rewritten: `add` and `remove` report
  `User-modified file skipped: "public/index.php".`, `vendor/bin/scaffold status` reports a `conflict`, and the server
  runs the wrong entry script. Take the new one with `vendor/bin/scaffold reapply public/index.php --force`, then carry
  your changes over.

## Removing the layer

```bash
docker compose down --rmi local
vendor/bin/scaffold remove yii2-framework/starter-runtime --yes
vendor/bin/scaffold prune --force
composer remove yii2-framework/starter-runtime
```

`--rmi local` also removes the image Compose built for the project. `remove` takes the package out of `allowed-packages`
and the layer out of `extra.scaffold.layer`; the files of the layer become orphans, and `prune --force` deletes the ones
you did not edit. A worker layer gives `public/index.php` back to the starter and leaves its packages in `require`: take
them out as in [Switching to another layer](#switching-to-another-layer). The application then runs with the PHP
built-in server: `php -S localhost:8080 -t public public/router.php`.

[psr-bridge]: https://github.com/yii2-extensions/psr-bridge
[road-runner-install]: https://github.com/yii2-extensions/road-runner/blob/main/docs/installation.md
[scaffold]: https://github.com/php-forge/scaffold
[starter]: https://github.com/yii2-framework/starter
