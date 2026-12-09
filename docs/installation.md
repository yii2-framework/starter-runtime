# Installation guide

This guide adds one runtime layer of `yii2-framework/starter-runtime` to an application created from
[`yii2-framework/starter`][starter], and starts it.

## Requirements

- An application built from `yii2-framework/starter`, with [`php-forge/scaffold`][scaffold] `^0.5`: layers need that
  version.
- PHP `8.3` or later on the host, for Composer and the console commands. On PHP 8.6 add `--ignore-platform-req=php` to
  the Composer commands until `ezyang/htmlpurifier`, a requirement of Yii 22.0, allows it.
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

`add` lists the package in `extra.scaffold.allowed-packages` and records the layer in `extra.scaffold.layer`. The layers
contribute nothing else to `composer.json`, so no `composer update` is needed. Then it writes the files of the layer,
listed under [Layers](#layers). Every file is written in mode `replace`: a release of this package updates it on the
next Composer run until you edit it; an edited file is skipped and reported by `vendor/bin/scaffold status`.

## 3. Start the application

```bash
./yii migrate
docker compose up --detach
```

The application answers at `http://localhost:8080`. `docker compose down` stops it.

- The project is mounted in the container at `/app`, so a change to a file is served on the next request.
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

## What the server configuration does

The three layers answer the same way:

| Request                                                             | Answer                                                                                            |
| ------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------- |
| A file that exists under `public/`                                  | Served as it is.                                                                                  |
| Any other path, directories included                                | Sent to `public/index.php`; Yii answers, a 404 included.                                          |
| A hidden file or directory, such as `/.env` or `/assets/.gitignore` | 403. `/.well-known/` is not refused.                                                              |
| A PHP file other than `/index.php`, such as `public/router.php`     | 403. Under nginx, a path after such a file name, as in `/router.php/x`, goes to the entry script. |

Every answer, a refused one included, carries `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN` and
`Referrer-Policy: strict-origin-when-cross-origin`. `public/router.php`, the router of the PHP built-in server that the
starter ships, stays where it is and is refused like any other PHP file.

Left to you:

- **TLS.** The layers serve plain HTTP and ship no certificate or key. Terminate TLS in front of the container, or
  configure it in the server with a certificate and key you mount through `compose.override.yaml`.
- **Production.** The images serve development: `php.ini-development`, the project mounted from the host, and no
  `YII_ENV`, so the entry script of the starter runs in `dev` with the debugger. A production image copies the
  application, uses `php.ini-production` and sets `YII_ENV=prod` in the environment of the container; the three images
  pass it to PHP. A PHP-FPM outside them passes it only when its pool sets `clear_env = no` or names it with `env[...]`.
- **Version headers.** `Server` and `X-Powered-By` stay at the defaults of each image.
- **Debugger.** In a container the requests come from the address of the Docker network gateway, not from `127.0.0.1`,
  so the debugger of the starter refuses them and logs a warning on each request. Add the address it logs to
  `allowedIPs` of the `debug` module in `config/web.php` to use it.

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
  that nginx and FrankenPHP refuse, and the new `compose.yaml` does not use the Docker files of the old layer.
- An edited `compose.yaml` is not rewritten: `add` reports it as user-modified and `vendor/bin/scaffold status` as a
  `conflict`, and the old services would start. Take the new file with
  `vendor/bin/scaffold reapply compose.yaml --force` and move your changes to `compose.override.yaml`.

## Removing the layer

```bash
docker compose down --rmi local
vendor/bin/scaffold remove yii2-framework/starter-runtime --yes
vendor/bin/scaffold prune --force
composer remove yii2-framework/starter-runtime
```

`--rmi local` also removes the image Compose built for the project. `remove` takes the package out of `allowed-packages`
and the layer out of `extra.scaffold.layer`; the files of the layer become orphans, and `prune --force` deletes the ones
you did not edit. The layers added nothing else to `composer.json`. The application still runs with the PHP built-in
server: `php -S localhost:8080 -t public public/router.php`.

[scaffold]: https://github.com/php-forge/scaffold
[starter]: https://github.com/yii2-framework/starter
