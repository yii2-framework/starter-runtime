# Installation guide

This guide adds one runtime layer of `yii2-framework/starter-runtime`, and the PHP extensions it needs, to an
application created from [`yii2-framework/starter`][starter], and starts it.

## Requirements

- An application built from `yii2-framework/starter` `^0.2`, whose `config/web.php` reads the files of
  `config/extensions/`; see [Coming from version 0.1](#coming-from-version-01) for an older one. The starter requires
  [`php-forge/scaffold`][scaffold] `^0.7.2`: its `remove` takes back what `add` wrote into `composer.json` (see
  [Removing the layer](#removing-the-layer)), and it reads the groups of the layers.
- PHP `8.3` or later on the host, for Composer and the console commands. On PHP 8.6 add `--ignore-platform-req=php` to
  the Composer commands until `ezyang/htmlpurifier`, a requirement of Yii 22.0, allows it.
- For `rapira-worker`, PHP `8.4` or later on the host: `yii2-extensions/rapira` requires it, and Composer refuses the
  update on PHP 8.3. `rapira` adds no package and has no such limit, but its image has no PHP 8.3 either.
- For `road-runner`, the `sockets` extension in the PHP of the host as well: Composer checks it when it installs
  `yii2-extensions/road-runner` on the host, although the workers run in the image, which has it. Without it, add
  `--ignore-platform-req=ext-sockets` to the Composer commands.
- Docker Engine `25.0` or later with the Compose plugin (`docker compose`) `2.24.0` or later. The first start pulls a
  published image, `ghcr.io/yii2-extensions/apache`, `ghcr.io/yii2-extensions/fpm` (with `nginx:stable-alpine` from
  Docker Hub under `nginx`, and `docker.angie.software/angie:minimal` from the registry of Angie under `angie`),
  `ghcr.io/yii2-extensions/frankenphp`, `ghcr.io/yii2-extensions/rapira` or `ghcr.io/yii2-extensions/road-runner`, from
  the GitHub Container Registry, about 740, 610, 820, 700 and 720 MB unpacked, without an account, and builds the image
  of the project on it (see [Published images](#published-images)), so it needs the network once. The health checks of
  the layers probe once a second while the container starts (`start_interval`), which needs both versions: Docker Engine
  supports the setting from 25.0, Compose 2.24.0 is the first release that passes it to Docker, and Compose 2.24.0 to
  5.0 refuse to create the containers on an older engine. See [Health checks](#health-checks).

## 1. Require the package

```bash
composer require yii2-framework/starter-runtime:^0.2
```

The package requires only the starter. Nothing is written into the project until you add a layer.

## 2. Add a layer

```bash
vendor/bin/scaffold add yii2-framework/starter-runtime --layer=nginx          # shows the plan
vendor/bin/scaffold add yii2-framework/starter-runtime --layer=nginx --yes    # applies it
```

`add` lists the package in `extra.scaffold.allowed-packages` and records the layer in `extra.scaffold.layer`. Then it
writes the files of the layer, listed under [Layers](#layers). Every file but `.gitignore` and `docker/php/extensions`
is written in mode `replace`: a release of this package updates it on the next Composer run until you edit it; an edited
file is skipped and reported by `vendor/bin/scaffold status`.

The layers come in groups. A project takes one layer of `runtime`, the eight servers, any number of `extensions`, the
PHP extensions to build into the image (see [Extensions](#extensions)), at most one of `debug` (see
[Debugging every request](#debugging-every-request)), at most one of `ide` (see [IDE](#ide)) and at most one of `ai`
(see [Agent skills](#agent-skills)), in one `add`:

```bash
vendor/bin/scaffold add yii2-framework/starter-runtime --layer=nginx --layer=yaml --layer=soap --yes
```

Every runtime layer also appends `@php docker/host-user.php` to the `post-install-cmd` and `post-update-cmd` scripts of
`composer.json`, after the scripts the project already lists there; the layers of the other groups add no script. The
script writes your user and group ids into `.env`; see [The user PHP runs as](#the-user-php-runs-as). `add` never runs
Composer, so run it once before the first start. For a classic layer, `apache`, `nginx`, `angie`, `franken-php` or
`rapira`, the update `add` asks for refreshes `composer.lock` and runs the script:

```bash
composer update --lock
```

A worker layer, `franken-php-worker`, `rapira-worker` or `road-runner`, also adds its packages to the `require` section;
the entry script of the layer needs them, so run a full update before you start the application. It runs the script as
well:

```bash
vendor/bin/scaffold add yii2-framework/starter-runtime --layer=road-runner --yes
composer update
```

A project that writes one of the two scripts as a single string instead of a list keeps it: `add` reports
`composer.json keeps its own "scripts.post-update-cmd"; the value "yii2-framework/starter-runtime" contributes is not taken.`
Turn the string into a list and add `@php docker/host-user.php` to it by hand. Another provider that contributes to the
same scripts adds its entries after these, in the order the providers are added.

`add` records in `scaffold-lock.json`, under the key `composer`, exactly what it wrote into `composer.json`: the two
script entries, the requirements of a worker layer, and the sections it created for them. `remove` takes that back
later. Commit `scaffold-lock.json` with `composer.json`.

## 3. Start the application

```bash
docker compose up --detach --wait
```

Run `./yii migrate` first when the project or one of its extensions has migrations; the starter ships none. `--wait`
returns once the health check of every container passes, about a second after the server answers, and fails when a
container stops or turns unhealthy. The application then answers at `http://localhost:8080`. The starter ships no views,
so its pages answer 500 until a layer of [`starter-frontend`][starter-frontend], or the project, adds them.
`docker compose down` stops it.

- The project is mounted in the container at `/app`, so a change to a file is served on the next request. Under a worker
  layer that holds for static files and views only; see [Working with a worker layer](#working-with-a-worker-layer).
- The port is published on the loopback addresses of the host only, `127.0.0.1` and `[::1]`: other machines of the
  network cannot reach the application or its debugger. That holds from Docker Engine `28.0`; with Docker Engine `25` to
  `27` a machine on the same network segment as the host can still reach a port published on the loopback address, so
  use `28.0` or later on a network you do not trust. `APP_PORT` in `.env`, or in the environment, changes the port. To
  publish it elsewhere, replace the list in `compose.override.yaml` with `ports: !override [...]`, which needs Compose
  `2.24.4` or later (without the tag Compose adds the entries to the list instead), and read [Debugger](#debugger)
  first.
- PHP runs as the owner of the project, so it can write `runtime/` and `public/assets/`, and the files it creates there
  belong to you; see [The user PHP runs as](#the-user-php-runs-as).
- Keep other changes in `compose.override.yaml`, which Compose merges into `compose.yaml` and no layer ships.
- `docker compose exec app ./yii <command>` runs a console command inside the container.

### The address of the application

Open the application at `http://localhost:8080`, not at `http://127.0.0.1:8080`: a browser does not share the session
between the two, and the links the application sends by mail use `localhost`.

- `compose.yaml` passes `APP_URL` to PHP, `http://localhost:` with the port of `APP_PORT` by default, so a changed port
  changes the links too. The accounts layer of [`yii2-framework/starter-extensions`][starter-extensions] starts its
  confirmation and recovery links with it. Set `APP_URL` in `.env`, or in the environment, for another address, such as
  `https://app.example.com` behind a proxy; set it too when `compose.override.yaml` replaces the `ports`.
- `localhost` is `[::1]` or `127.0.0.1`, whichever a program tries first, so the port is published on both. When another
  program holds it on either address, for example `php yii serve` of another project, `docker compose up` fails with
  `failed to bind host port [::1]:8080/tcp: address already in use`: stop that program or change `APP_PORT`.
- On a host with IPv6 turned off there is no `[::1]`, and `docker compose up` fails with
  `cannot assign requested address`. Publish the IPv4 address alone in `compose.override.yaml`, on the service that
  declares `ports` in `compose.yaml`: `app`, or `web` under `nginx` and `angie`, whose container port is 80:

```yaml
services:
  app:
    ports: !override
      - "127.0.0.1:${APP_PORT:-8080}:8080"
```

## The user PHP runs as

`compose.yaml` runs PHP as `${APP_UID:-1000}:${APP_GID:-1000}`. `docker/host-user.php`, which Composer runs after every
install and update of the project, writes the user and group ids of whoever runs Composer into `.env` next to
`compose.yaml`, the file Compose reads these variables from:

```text
# User and group the containers run as, the owner of the project; docker/host-user.php keeps them current.
APP_UID=1000
APP_GID=1000
```

- It creates `.env` when it is missing. Afterwards it changes only the lines that assign `APP_UID` and `APP_GID`, an
  `export` prefix, quotes or a comment on the same line included; every other line stays byte for byte, and a file that
  already holds the right ids is not written again.
- Where PHP cannot tell the ids, on Windows or without the `posix` extension, it leaves `.env` as it is, says so, and
  the Composer run goes on: Compose then uses the values `.env` holds, or `1000`.
- A `.env` it cannot write, or a project directory it cannot create the file in, fails the Composer run with
  `Cannot update .../.env: make it readable and writable by this user, or its directory when it is missing.`
- Run it again by hand with `composer run-script post-update-cmd`, or `php docker/host-user.php`.
- The names are not `UID` and `GID` because shells do not export them, so Compose never saw them and used `1000` on
  every machine. A value set in the environment of the shell still takes precedence over `.env`.
- `.env` holds values of this machine, so every layer keeps it out of Git: it appends a `.env` entry, under a comment
  that names `docker/host-user.php`, to the `.gitignore` of the project, and creates the file when the project has none.
  The `append` mode adds the entry once, never changes or reorders your lines, and adds nothing when the file already
  lists `.env`; another provider that appends to `.gitignore`, such as a frontend layer, keeps its lines too, whichever
  is added first. The application of the starter does not read `.env`.

Docker Desktop (macOS, Windows), rootless Docker and Podman map users in their own way, and none of them was tried with
these layers.

## Layers

### Files every layer ships

Every layer copies `layers/shared/project` of this package into the project root and appends
`layers/shared/stubs/gitignore` to `.gitignore`, so a switch between two layers rewrites these files instead of leaving
them behind:

| Destination                           | Mode      | Note                                                                                                  |
| ------------------------------------- | --------- | ----------------------------------------------------------------------------------------------------- |
| `.gitignore`                          | `append`  | Adds `.env`; see [The user PHP runs as](#the-user-php-runs-as).                                       |
| `config/extensions/debug-runtime.php` | `replace` | Lets the debugger answer the default gateway of the container; see [Debugger](#debugger).             |
| `docker/host-user.php`                | `replace` | Writes `APP_UID` and `APP_GID` into `.env`; see [The user PHP runs as](#the-user-php-runs-as).        |
| `docker/php/Dockerfile`               | `replace` | Builds the published image with the extensions of the list; see [Extensions](#extensions).            |
| `docker/php/extensions`               | `append`  | The list of extensions, a comment and no entry; see [Extensions](#extensions).                        |
| `docker/xdebug.env`                   | `append`  | Variables of Xdebug, a comment and no entry; see [Debugging every request](#debugging-every-request). |

The `compose.yaml` of every layer builds the PHP service from `docker/php/Dockerfile`, runs PHP as `APP_UID:APP_GID`,
sets `DEBUG_ROUTE_TABLE` and [`APP_URL`](#the-address-of-the-application) in the PHP container, declares a
[health check](#health-checks), and maps `APP_PORT` on `127.0.0.1` and `[::1]` of the host to the port of the server.

### `apache`

Apache 2.4 with PHP-FPM, in one container of the published image [`ghcr.io/yii2-extensions/apache`][image]: Apache, with
the event MPM and HTTP/2 over plain HTTP, serves the files under `public/` and hands `public/index.php` to the PHP-FPM
workers, one PHP request per HTTP request; `supervisord` runs both. Every process runs as `APP_UID:APP_GID`.

| Destination        | Mode      | Note                                                                                                                                                                                             |
| ------------------ | --------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `compose.yaml`     | `replace` | Service `app`: runs the [image](#published-images) `APP_IMAGE` with its own start and health check, passes the [variables](#variables-of-apache) to the container, maps `APP_PORT` to port 8080. |
| `public/.htaccess` | `replace` | Refuses hidden paths and every PHP file but the entry script, on top of the rules of the image; see [What the server configuration does](#what-the-server-configuration-does).                   |

The image brings PHP and its extensions, intl among them, the virtual host and its rules: it sends every path that is
neither a file nor a directory to `public/index.php`, and adds the security headers. `public/.htaccess` keeps them with
`RewriteOptions Inherit` and adds only what they leave open. The project holds only the shared
[Dockerfile](#files-every-layer-ships) and no server configuration.

Without Docker, the `.htaccess` no longer routes the requests by itself: serve `public/` from an Apache 2.4 with
PHP-FPM, mod_rewrite enabled and `AllowOverride FileInfo` (or `All`) for the directory, and let the virtual host send
every path that is neither a file nor a directory to `index.php`, for example with `FallbackResource /index.php`, and
send the headers listed under [What the server configuration does](#what-the-server-configuration-does). Without
mod_rewrite, Apache answers 500 and its error log names the directive it does not know.

#### Variables of `apache`

`compose.yaml` passes these settings of the image to the container, from `.env` or from the environment of
`docker compose`. The defaults differ from those of the image where the layer serves development, as the column says:

| Variable                      | Default                                             | Image default | Read by                                                                                                                                                                                                                                                                           |
| ----------------------------- | --------------------------------------------------- | ------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `APP_IMAGE`                   | `ghcr.io/yii2-extensions/apache:8.5-debian-dev`     |               | `image` of `compose.yaml`; see [Published images](#published-images).                                                                                                                                                                                                             |
| `APP_URL`                     | `http://localhost:` and `APP_PORT`                  |               | The application: the address its links start with. See [The address of the application](#the-address-of-the-application).                                                                                                                                                         |
| `APACHE_HTTP_PORT`            | `8080`                                              | `80`          | The port Apache listens on and the health check asks, the port of the other layers. The `ports` entries keep port 8080 of the container: for another port, also replace them in `compose.override.yaml` with `ports: !override [...]`, which needs Compose `2.24.4` or later.     |
| `APACHE_SSL_ENABLED`          | `false`                                             | `true`        | `true` also serves HTTPS on `APACHE_HTTPS_PORT` (443), with a self-signed certificate the image generates at every start, until you mount your own (`SSL_CERT_FILE`, `SSL_KEY_FILE`); publish that port in `compose.override.yaml` too. With `false` no certificate is generated. |
| `APACHE_STATIC_CACHE_MAX_AGE` | `0`                                                 | `31536000`    | Seconds browsers may keep images, CSS and fonts without asking again. See [Cache of static files](#cache-of-static-files).                                                                                                                                                        |
| `ENABLE_HEALTH_ENDPOINT`      | `false`                                             | `true`        | `true` answers `HEALTHCHECK_PATH`, `/health` by default, with a JSON document of the image before the application; with `false` the path reaches the application, as the `/health` route of the frontend layers of `starter-frontend` needs.                                      |
| `PHP_DISPLAY_ERRORS`          | `1`                                                 | `0`           | PHP-FPM: PHP errors in the answer, as `php.ini-development` shows them. See [PHP settings](#php-settings-of-apache).                                                                                                                                                              |
| `SKIP_COMPOSER_INSTALL`       | `true`                                              | `false`       | The entrypoint of the image: `false` runs `composer install` in the container when `vendor/` is missing, with the scripts of the project.                                                                                                                                         |
| `XDEBUG_MODE`                 | `develop,debug`                                     |               | Xdebug, in the `dev` variant: `develop`, see [PHP settings](#php-settings-of-apache), and step debugging on a trigger, see [Published images](#published-images).                                                                                                                 |
| `XDEBUG_CONFIG`               | `client_host=host.docker.internal client_port=9003` |               | Xdebug: where the IDE listens.                                                                                                                                                                                                                                                    |
| `PHP_IDE_SERVER`              | `app`                                               |               | `PHP_IDE_CONFIG=serverName=...`: the server PhpStorm maps the paths with.                                                                                                                                                                                                         |

`compose.yaml` also sets `APP_BASE_DIR=/app` and `APP_PUBLIC_DIR=public` (the image defaults to `/var/www/app` and
`web`), where the project is mounted and the public directory of the starter; they are written as values, not variables,
because the mount and the starter fix them. The image stops the container with a remedy for an invalid port, cache
lifetime or path. They are settings: `.env` and the environment carry no key, password or token for the layers. Other
settings of the image, such as `PHP_MEMORY_LIMIT`, `PHP_DISABLE_FUNCTIONS` or `PHP_FPM_REQUEST_TIMEOUT`, are read only
when the `environment` of `compose.override.yaml` sets them; the [image documentation][image-configuration-apache] lists
them.

#### Cache of static files

The image gives images, CSS and fonts a lifetime of `APACHE_STATIC_CACHE_MAX_AGE` seconds (`Cache-Control: max-age` and
`Expires`), wherever they are under `public/`. The layer sets `0`: the stylesheets and scripts of the starter and of its
frontend layers keep their names when they change, as do the files Yii publishes under `public/assets/` when you edit
them in place, so browsers must ask again at every use to get a changed file at once. `31536000`, one year, suits file
names that change with their content.

- With `0`, an unchanged file is answered with `304 Not Modified` and no body, compressed files such as stylesheets and
  SVG images included.
- JavaScript files follow the variable like stylesheets.
- The image reads the variable from release `v2.9.0` of `yii2-extensions/docker-images`. An image built before that
  release, a tag frozen at `v2.8.0` or a rolling tag pulled before `v2.9.0` came out, ignores it and gives images, CSS
  and fonts one year, gives JavaScript files no lifetime and answers a compressed file in full when the browser asks
  again; `docker compose build --pull` fetches the current build of a rolling tag. The entrypoint logs
  `Browsers revalidate images, CSS and fonts on every use (APACHE_STATIC_CACHE_MAX_AGE=0)` when it reads the value.

#### PHP settings of `apache`

PHP-FPM takes its settings from the `PHP_*` variables of the image, which it reads at its start, not from
`php.ini-development` as the earlier `apache` layer did; the application may change them with `ini_set()`. Where they
differ:

| Setting                  | Image                                                                       | `php.ini-development`                |
| ------------------------ | --------------------------------------------------------------------------- | ------------------------------------ |
| `memory_limit`           | `256M` (`PHP_MEMORY_LIMIT`)                                                 | `128M`                               |
| `post_max_size`          | `50M` (`PHP_POST_MAX_SIZE`)                                                 | `8M`                                 |
| `upload_max_filesize`    | `50M` (`PHP_UPLOAD_MAX_FILESIZE`)                                           | `2M`                                 |
| `error_reporting`        | `E_ALL & ~E_DEPRECATED` (`PHP_ERROR_REPORTING`)                             | `E_ALL`                              |
| `display_startup_errors` | off (`PHP_DISPLAY_STARTUP_ERRORS`)                                          | on                                   |
| `allow_url_fopen`        | off (`PHP_ALLOW_URL_FOPEN`)                                                 | on                                   |
| `disable_functions`      | `exec,passthru,shell_exec,system,proc_open,popen` (`PHP_DISABLE_FUNCTIONS`) | none                                 |
| `expose_php`             | off, so no `X-Powered-By` (`PHP_EXPOSE`)                                    | on                                   |
| `session.save_path`      | `/run/yii2/sessions`, in the container                                      | the default, `/tmp` in the container |
| Time a request may run   | 30 seconds of wall time (`PHP_FPM_REQUEST_TIMEOUT`)                         | 30 seconds of CPU time only          |
| OPcache, `dev` variant   | checks the files at every request                                           | checks them every two seconds        |

- **Errors.** `PHP_DISPLAY_ERRORS=1` shows an error raised before the application handles errors, in `config/web.php`
  for example, in the answer, as before. Yii turns the display off once its error handler runs, so an error inside the
  application, a fatal one included, is shown once, by the error page of Yii, and answered with 500. An image built
  before release `v2.9.0` of `yii2-extensions/docker-images` does not let the application turn it off: there a fatal
  error is shown twice, by PHP and by Yii, and answered with 200, unless `PHP_DISPLAY_ERRORS=0`, with which an error
  raised before the error handler of Yii reaches only the log.
- **Xdebug.** The layer sets `develop`, the mode Xdebug takes when nothing sets it, with `debug` for the IDE; a page of
  the starter took about 10 ms instead of 6 ms with `develop`. `XDEBUG_MODE=off` turns Xdebug off and the error page of
  Yii keeps its stack trace: since release `v3.1.0` of `yii2-extensions/docker-images` the image sets `xdebug.mode` from
  the variable. An image built before it says `develop` whatever the variable says: with `off`, the error page of a PHP
  warning or notice loses the trace and the log gets
  `PHP Warning: Function must be enabled in php.ini by setting 'xdebug.mode' to 'develop'`. To debug, see
  [Published images](#published-images).
- **Deprecations.** `E_ALL & ~E_DEPRECATED` hides deprecation notices, which the earlier layer turned into the error
  page of Yii; `PHP_ERROR_REPORTING=E_ALL` shows them again.
- **Requests that take long.** PHP-FPM ends a request after 30 seconds of wall time and Apache answers 503; a request
  that waits, on a breakpoint of the step debugger for example, counts. `PHP_FPM_REQUEST_TIMEOUT=0` removes the bound.
  PHP-FPM also writes the stack of a request still running after 5 seconds into the log (`PHP_FPM_SLOWLOG_TIMEOUT`).
- **Disabled functions.** No request of the starter calls them; a mailer that sends through the `sendmail` binary needs
  `proc_open`: set `PHP_DISABLE_FUNCTIONS` to the list without it. Commands run with `docker compose exec app` are not
  affected: the command line has no disabled function; its `memory_limit` is `PHP_MEMORY_LIMIT` too, `256M`.

#### Coming from the `mod_php` layer

Releases of this package before the image built their own image from `docker/apache/Dockerfile` (`php:8.5-apache` with
mod_php and `php.ini-development`) and mounted `docker/apache/site.conf` as the virtual host. The Composer run that
updates the package rewrites `compose.yaml` and `public/.htaccess` and reports the two files the layer no longer ships:

```text
[scaffold] 2 orphaned files no allowed provider ships anymore; run "vendor/bin/scaffold prune" to review.
[scaffold]   docker/apache/Dockerfile (yii2-framework/starter-runtime)
[scaffold]   docker/apache/site.conf (yii2-framework/starter-runtime)
```

Stop the containers with `docker compose down --rmi local` first, which also removes the image Compose built from the
Dockerfile; the next `docker compose up --detach --wait` pulls the published image. `vendor/bin/scaffold prune --force`
deletes the two files and their directory, unless you edited them. An edited `compose.yaml` or `public/.htaccess` is not
rewritten (`vendor/bin/scaffold status` reports a `conflict`): take the new one with
`vendor/bin/scaffold reapply <file> --force` and move your changes to `compose.override.yaml`. An earlier
`public/.htaccess` still serves under the image, but its own routing replaces the rules of the image. To add to the
image, follow [Building the image locally](#building-the-image-locally).

What changes for the application, besides the [PHP settings](#php-settings-of-apache):

- **Answers.** An existing directory without an index file, such as `/assets/`, answers 403 instead of the 404 of Yii; a
  path after the entry script, such as `/index.php/site/about`, answers the page, as before (an image built before
  release `v2.9.0` of `yii2-extensions/docker-images` answers 403 there); a file named `composer.json`, `yii` or
  `*.bak`, among others the image refuses by name, answers 403 when it is under `public/`. Every other row of
  [What the server configuration does](#what-the-server-configuration-does) stays as it was.
- **Trailing slash.** A path that ends with `/` and is not a directory, such as `/site/about/`, is redirected with 301
  to the path without it, for `GET` and `HEAD`; any other method reaches the application as it was sent. An image built
  before release `v2.9.0` also redirects a `POST`, which a browser then repeats as a `GET`, without the form; the
  starter writes no such URL.
- **Query strings.** A query string that holds `<script` or `<iframe`, `GLOBALS=`, `_REQUEST=`, `base64_encode(...)` or
  `base64_decode(...)`, `proc/self/environ` or `mosConfig_` is refused with 403 before the application. The starter, the
  accounts of `starter-extensions` and the debugger use none of them.
- **Headers.** Besides the three headers of every layer, the image sends `Content-Security-Policy` (resources of the
  same origin only, inline scripts and styles allowed), `Cross-Origin-Embedder-Policy: require-corp`,
  `Cross-Origin-Opener-Policy`, `Cross-Origin-Resource-Policy: same-origin`, `Permissions-Policy`, `X-XSS-Protection`
  and `X-Request-ID`, and `Server: Apache` without a version and no `X-Powered-By`. The debugger and the `bootstrap`
  layer of `starter-frontend` load without a refused resource in Chromium; a script, style or font from another origin,
  such as a CDN, needs a `Content-Security-Policy` of the application, which the image then keeps. The application can
  now set its own `Referrer-Policy`; `X-Frame-Options` and `X-Content-Type-Options` stay those of the server.
- **Compression and cache.** HTML, CSS, JavaScript and SVG are compressed with Brotli or gzip; before, gzip compressed
  HTML, CSS and JavaScript. See [Cache of static files](#cache-of-static-files) for the lifetimes.
- **Logs.** `docker compose logs app` shows the access log of Apache as JSON lines, one more line of PHP-FPM for every
  request to PHP, and the errors of Apache, PHP-FPM and PHP; the probes of the health check are not logged.
- **Start and stop.** The entrypoint prints a banner, creates `runtime/` and `public/assets/` when they are missing, and
  starts `supervisord`. The container turns healthy about three seconds after `docker compose up`, and
  `docker compose down` stops it gracefully in about two seconds.
- **Health check.** `/.healthz` is gone with `site.conf`; it is a hidden path, refused with 403. The probe asks
  `/__health`, which the image answers to the container only, and 403 to any other client.

### `nginx`

nginx and PHP-FPM, in two containers: PHP-FPM in the published image [`ghcr.io/yii2-extensions/fpm`][image], nginx in
the official image. nginx starts once PHP-FPM answers its health check.

| Destination                 | Mode      | Note                                                                                                                                                                                                                                                                                                                |
| --------------------------- | --------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `compose.yaml`              | `replace` | Service `app`: runs the [image](#published-images) `APP_IMAGE` (PHP-FPM on port 9000 of the project network, not published) with its own start and health check. Service `web`: runs `WEB_IMAGE`, `nginx:stable-alpine` by default, sees only `public/`, read-only, maps `APP_PORT` to port 80, has a health check. |
| `docker/nginx/default.conf` | `replace` | Server block: root `/app/public`, the entry script to `app:9000` with a read timeout of an hour, refused paths, headers and the health route.                                                                                                                                                                       |

The image brings PHP and its extensions, intl among them, and the PHP-FPM pool, which passes the environment of the
container to PHP; the project holds only the shared [Dockerfile](#files-every-layer-ships). `compose.yaml` passes
`APP_URL`, `PHP_DISPLAY_ERRORS` (`1`), `SKIP_COMPOSER_INSTALL` (`true`), `XDEBUG_MODE` (`develop,debug`),
`XDEBUG_CONFIG` and `PHP_IDE_SERVER` to it, with the defaults and the reasons of [`apache`](#variables-of-apache); the
PHP settings are those of [PHP settings of `apache`](#php-settings-of-apache). `WEB_IMAGE` names another nginx image or
tag; the server block listens on port 80, as the official image does.

Releases of this package before the image built PHP-FPM from `docker/php-fpm/Dockerfile` (`php:8.5-fpm` with intl and
`php.ini-development`). The Composer run that updates the package rewrites `compose.yaml` and reports
`docker/php-fpm/Dockerfile (yii2-framework/starter-runtime)` as an orphan; stop the containers with
`docker compose down --rmi local` first, then `vendor/bin/scaffold prune --force` deletes it, and the next
`docker compose up --detach --wait` pulls the image. `docker/nginx/default.conf` stays as it was.

Without Docker, include the server block in the nginx configuration, then point `root` at the `public/` directory of the
project and `fastcgi_pass` at your PHP-FPM. PHP-FPM must find the project under the same path as nginx, because nginx
sends it the path of the entry script.

### `angie`

[Angie][angie], a fork of nginx, and PHP-FPM, in two containers, as under [`nginx`](#nginx): the same service `app`, the
same variables and the same server block, with the official Angie image in place of nginx. Angie starts once PHP-FPM
answers its health check.

| Destination                 | Mode      | Note                                                                                                                                                                                                                      |
| --------------------------- | --------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `compose.yaml`              | `replace` | Service `app`: as under `nginx`. Service `web`: runs `WEB_IMAGE`, `docker.angie.software/angie:minimal` by default, sees only `public/`, read-only, maps `APP_PORT` to port 80, has a health check, stops with `SIGQUIT`. |
| `docker/angie/default.conf` | `replace` | Server block: the one of `nginx`, mounted at `/etc/angie/http.d/default.conf`.                                                                                                                                            |

What differs from `nginx`:

- **Image.** `docker.angie.software/angie:minimal` comes from the registry of Angie, not from Docker Hub, without an
  account, for `linux/amd64` and `linux/arm64`, about 29 MB unpacked. The tag follows the releases of Angie;
  `docker compose pull web` fetches a newer one, and a version tag such as `1.12.7-minimal` stays fixed. `WEB_IMAGE`
  names another tag, such as `docker.angie.software/angie:alpine-latest`, which installs the loadable modules of Angie
  and Console Light as well, about 480 MB unpacked.
- **Server block.** Angie reads `/etc/angie/http.d/`, not `conf.d`; the directives are those of `nginx`.
  `include fastcgi_params` reads the file of Angie, which passes `SERVER_SOFTWARE` as `Angie/<version>` to PHP.
- **Health check.** `wget --quiet --spider http://127.0.0.1/.healthz`, with the BusyBox `wget` of the image: `minimal`
  has no `curl`.
- **Stop.** The image declares no stop signal, so `docker compose down` would send `SIGTERM`, on which Angie cuts a
  request in flight; `stop_signal: SIGQUIT` lets it finish the request, as nginx does on the signal its image declares.
  Compose ends the container ten seconds after the signal: a request that takes longer needs `stop_grace_period` on
  `web`, in `compose.override.yaml`.

Without Docker, include the server block in the Angie configuration, as under [`nginx`](#nginx).

### `franken-php`

FrankenPHP in classic mode, in one container of the published image [`ghcr.io/yii2-extensions/frankenphp`][image]: every
request runs `public/index.php` from the start, as under PHP-FPM.

| Destination    | Mode      | Note                                                                                                                                                                                                  |
| -------------- | --------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Caddyfile`    | `replace` | `public/` over plain HTTP, refused paths, headers, the health route and an access log, in the mode `FRANKENPHP_MODE` names; port, paths and mode from [variables](#variables-of-franken-php).         |
| `compose.yaml` | `replace` | Service `app`: runs the [image](#published-images) `APP_IMAGE` with its own start and health check, passes the [variables](#variables-of-franken-php) to the container, maps `APP_PORT` to port 8080. |

The image brings PHP and its extensions, intl among them, and starts `frankenphp run` with the `Caddyfile` of the
project, from the project root; the project holds only the shared [Dockerfile](#files-every-layer-ships). Caddy keeps
its state under `/tmp/frankenphp` in the container, and its admin API is off.

Without Docker, a FrankenPHP build with the intl extension serves the project with `frankenphp run --config Caddyfile`,
run from the project root: every variable the `Caddyfile` reads has the default of the image.

### `franken-php-worker`

FrankenPHP in worker mode, in one container of the same image: `FRANKENPHP_MODE=worker` makes the `Caddyfile` declare
`public/index.php` as the worker script, so each worker thread builds the application once and then answers request
after request with it. FrankenPHP starts two worker threads per CPU core; `FRANKENPHP_WORKER_COUNT` in the `environment`
of `compose.override.yaml` sets another number.

| Destination                     | Mode      | Note                                                                                                                                                                            |
| ------------------------------- | --------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Caddyfile`                     | `replace` | The one of `franken-php`.                                                                                                                                                       |
| `compose.yaml`                  | `replace` | The service of `franken-php` with `FRANKENPHP_MODE=worker` and the admin API on a socket of the container.                                                                      |
| `config/extensions/runtime.php` | `replace` | The PSR-17 factories of `httpsoft/http-message`, with which the PSR bridge builds the requests and the responses; `config/web.php` merges them into `container`.                |
| `public/index.php`              | `replace` | Takes the place of the entry script of the starter: builds `yii2\extensions\psrbridge\http\Application` from `config/web.php` and runs `yii2\extensions\frankenphp\FrankenPHP`. |

`add` writes `yii2-extensions/franken-php` `^0.6.2` and `httpsoft/http-message` `^1.1` into `require`; Composer installs
`yii2-extensions/psr-bridge` with them. `compose.yaml` turns the admin API on at `unix//tmp/frankenphp-admin.sock`,
which only processes of the container reach, so the workers can be restarted after a change (see
[Working with a worker layer](#working-with-a-worker-layer)).

Without Docker, run `FRANKENPHP_MODE=worker frankenphp run --config Caddyfile` from the project root, with a FrankenPHP
build that has the intl extension. Nothing sets `FRANKENPHP_ADMIN_ADDRESS` there, so the admin API is off and a changed
class is served once that process is restarted; started with `FRANKENPHP_ADMIN_ADDRESS=unix//tmp/frankenphp-admin.sock`
too, the workers restart with the `curl` command of [Working with a worker layer](#working-with-a-worker-layer), run on
the host without `docker compose exec app`.

#### Updating a project that used the local build of FrankenPHP

Releases of this package before the image built their own image from `docker/franken-php/Dockerfile`
(`dunglas/frankenphp:1-php8.5` with intl and `php.ini-development`) and ran `frankenphp run` with a `curl` health check.
The Composer run that updates the package rewrites `Caddyfile` and `compose.yaml` and reports the Dockerfile, which the
layer no longer ships:

```text
[scaffold] 1 orphaned file no allowed provider ships anymore; run "vendor/bin/scaffold prune" to review.
[scaffold]   docker/franken-php/Dockerfile (yii2-framework/starter-runtime)
```

Stop the containers with `docker compose down --rmi local` first, which also removes the image Compose built from the
Dockerfile; the next `docker compose up --detach --wait` pulls the published image. `vendor/bin/scaffold prune --force`
deletes the Dockerfile and its directory, unless you edited it. An edited `Caddyfile` or `compose.yaml` is not rewritten
(`vendor/bin/scaffold status` reports a `conflict`): take the new one with `vendor/bin/scaffold reapply <file> --force`
and move your changes to `compose.override.yaml`. An earlier `Caddyfile` does not read the variables of the image, and
the entrypoint warns about it at every start (`/app/Caddyfile does not read FRANKENPHP_HTTP_PORT HEALTHCHECK_PATH`).

What changes for the application:

- **PHP settings.** The `PHP_*` variables of the image replace `php.ini-development`, as under `apache` (see
  [PHP settings of `apache`](#php-settings-of-apache)): `memory_limit` is `256M`, the shell functions are disabled,
  `display_errors` follows `PHP_DISPLAY_ERRORS`, which the layer turns on, and `max_execution_time` counts wall-clock
  time. The image runs without the JIT and with Xdebug in `dev`.
- **Admin API.** The admin API of Caddy is off under `franken-php` and on a Unix socket of the container under
  `franken-php-worker`, where it was `localhost:2019`.
- **Health check.** The `healthcheck` command of the image asks `/.healthz`, which the `Caddyfile` answers with 204 to
  the container only, as before; it needs no `curl`.

#### Variables of `franken-php`

`Caddyfile` reads its port, mode, workers, restart count, admin address, health path and public directory from
environment variables, written as `{$NAME:default}`, which Caddy expands. They carry the names of the image and its
defaults, and the entrypoint of the image always sets them, so the file agrees with the image and serves unchanged where
nothing sets them, as with `frankenphp run` on the host. `compose.yaml` of both FrankenPHP layers passes these to the
container, from `.env` or from the environment of `docker compose`:

| Variable                                         | Default                                                                                                        | Read by                                                                                                                                                                                                                                         |
| ------------------------------------------------ | -------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `APP_IMAGE`                                      | `ghcr.io/yii2-extensions/frankenphp:8.5-debian-dev`                                                            | `image` of `compose.yaml`; see [Published images](#published-images).                                                                                                                                                                           |
| `APP_URL`                                        | `http://localhost:` and `APP_PORT`                                                                             | The application: the address its links start with. See [The address of the application](#the-address-of-the-application).                                                                                                                       |
| `FRANKENPHP_HTTP_PORT`                           | `8080`                                                                                                         | The site address of `Caddyfile` and the health check. The `ports` entries keep port 8080 of the container: for another port, also replace them in `compose.override.yaml` with `ports: !override [...]`, which needs Compose `2.24.4` or later. |
| `FRANKENPHP_MAX_REQUESTS`                        | `0`                                                                                                            | `max_requests`: the requests after which FrankenPHP restarts a PHP thread, a worker included; `0` never restarts one.                                                                                                                           |
| `FRANKENPHP_ADMIN_ADDRESS`                       | `off`; `unix//tmp/frankenphp-admin.sock` under `franken-php-worker`                                            | `admin`: off, a Unix socket or a loopback `host:port` of the container.                                                                                                                                                                         |
| `FRANKENPHP_STOP_TIMEOUT`                        | `7`                                                                                                            | The image: seconds a stop may take before the requests still running are cut; keep it below the 10-second stop timeout of Compose.                                                                                                              |
| `HEALTHCHECK_PATH`                               | `/.healthz`                                                                                                    | The `@health` matcher of `Caddyfile` and the health check. See [Health checks](#health-checks).                                                                                                                                                 |
| `PHP_DISPLAY_ERRORS`                             | `1`                                                                                                            | PHP errors in the answer, as `php.ini-development` shows them; the image defaults to `0`.                                                                                                                                                       |
| `SKIP_COMPOSER_INSTALL`                          | `true`                                                                                                         | The entrypoint of the image: `false` runs `composer install` in the container when `vendor/` is missing, with the scripts of the project.                                                                                                       |
| `XDEBUG_MODE`, `XDEBUG_CONFIG`, `PHP_IDE_SERVER` | `develop,debug` (`off` under `franken-php-worker`), `client_host=host.docker.internal client_port=9003`, `app` | Xdebug, in the `dev` variant, as under [`apache`](#variables-of-apache); off under `franken-php-worker`, where step debugging applies to the boot of each worker only: `develop,debug` turns it on.                                             |

`franken-php-worker` also sets `FRANKENPHP_MODE=worker`, which `Caddyfile` reads to import the worker; `franken-php`
leaves the default, `classic`. `FRANKENPHP_WORKER_COUNT` and `APP_PUBLIC_DIR` are not passed: the image sets two workers
per CPU and `public`, and `compose.override.yaml` can set them. The image stops the container with a remedy for an
invalid port, restart count, admin address, stop bound or health path.

### `rapira`

[Rapira][rapira] in classic mode, in one container of the published image [`ghcr.io/yii2-extensions/rapira`][image]:
Rapira serves the files under `public/`, and every other request runs `public/index.php` from the start, as under
PHP-FPM. Rapira is one process that runs PHP in threads, one worker per CPU core; `RAPIRA_WORKER_COUNT` in the
`environment` of `compose.override.yaml` sets another number.

| Destination    | Mode      | Note                                                                                                                                                                                             |
| -------------- | --------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `compose.yaml` | `replace` | Service `app`: runs the [image](#published-images) `APP_IMAGE` with its own start and health check, passes the [variables](#variables-of-rapira) to the container, maps `APP_PORT` to port 8080. |

The image brings PHP and its extensions, intl among them, and starts `rapira serve`; the project holds only the shared
[Dockerfile](#files-every-layer-ships) and no server configuration. Rapira reads no variable itself, so the image writes
`/run/yii2/rapira/rapira.toml` in the container from the variables at every start. A `rapira.toml` in the project root
takes its place, and then `RAPIRA_HTTP_PORT`, `RAPIRA_MODE`, `RAPIRA_WORKER_COUNT`, `RAPIRA_MAX_REQUESTS` and
`RAPIRA_LOG_LEVEL` have no effect; the [image documentation][image-rapira] lists what such a file needs.

Rapira does less than the other servers: it adds no security header and refuses no path by itself (see
[What the server configuration does](#what-the-server-configuration-does)), and writes no access log.

Without Docker, use a `rapira.toml` of your own: the [installation guide][rapira-install] of `yii2-extensions/rapira`
covers the binary, and its `http.pool.mode` must be `classic`, because Rapira defaults to `dispatcher`.

### `rapira-worker`

Rapira in worker mode, in one container of the same image: with `RAPIRA_MODE=worker` each worker runs `public/index.php`
once, which builds the application, and then answers request after request with it. The number of workers is the one of
`rapira`.

| Destination                     | Mode      | Note                                                                                                                                                                    |
| ------------------------------- | --------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `compose.yaml`                  | `replace` | The service of `rapira` with `RAPIRA_MODE=worker`.                                                                                                                      |
| `config/extensions/runtime.php` | `replace` | The PSR-17 factories of `httpsoft/http-message`, with which the PSR bridge builds the requests and the responses; `config/web.php` merges them into `container`.        |
| `public/index.php`              | `replace` | Takes the place of the entry script of the starter: builds `yii2\extensions\psrbridge\http\Application` from `config/web.php` and runs `yii2\extensions\rapira\Rapira`. |

`add` writes `yii2-extensions/rapira` `^0.1.3` and `httpsoft/http-message` `^1.1` into `require`; Composer installs
`yii2-extensions/psr-bridge` with them. `yii2-extensions/rapira` requires PHP 8.4.

A PHP error raised before the application handles errors, while the configuration loads for example, goes to
`docker compose logs app` and never into an answer, whatever `PHP_DISPLAY_ERRORS` says, so the layer does not pass that
variable. A fatal error such as an exhausted memory limit is answered with 500 and no body, and is in that log only.

#### Dispatcher mode

Rapira has a third mode, `dispatcher`, which hands each request to the application as an object instead of through the
PHP superglobals. It has no layer: it is a value of `RAPIRA_MODE` for a project that has `rapira-worker`, whose
`public/index.php` and `config/extensions/runtime.php` serve it too. Set it in `compose.override.yaml`:

```yaml
services:
  app:
    environment:
      RAPIRA_MODE: dispatcher
```

It needs an application that:

- reads the request through `Yii::$app->request`: `$_GET`, `$_POST`, `$_COOKIE` and `$_FILES` stay empty;
- takes uploads from `yii2\extensions\psrbridge\http\UploadedFile` instead of `yii\web\UploadedFile`;
- uses pretty URLs without the script name, as the starter does: `/index.php` answers 404 in this mode;
- returns its output through the response: what it writes with `echo` is discarded and logged.

Under `rapira` the mode does not work: the entry script of the starter does not ask Rapira for requests, and the
container stops with exit code 70. The [configuration guide][rapira-dispatcher] of `yii2-extensions/rapira` compares the
modes.

#### Variables of `rapira`

`compose.yaml` of both Rapira layers passes these to the container, from `.env` or from the environment of
`docker compose`, with the defaults of the image, except `PHP_DISPLAY_ERRORS` and `SKIP_COMPOSER_INSTALL`:

| Variable                                         | Default                                                                                                   | Read by                                                                                                                                                                                                  |
| ------------------------------------------------ | --------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `APP_IMAGE`                                      | `ghcr.io/yii2-extensions/rapira:8.5-debian-dev`                                                           | `image` of `compose.yaml`; see [Published images](#published-images).                                                                                                                                    |
| `APP_URL`                                        | `http://localhost:` and `APP_PORT`                                                                        | The application: the address its links start with. See [The address of the application](#the-address-of-the-application).                                                                                |
| `RAPIRA_HTTP_PORT`                               | `8080`                                                                                                    | `http.listen`. The `ports` entries keep port 8080 of the container: for another port, also replace them in `compose.override.yaml` with `ports: !override [...]`, which needs Compose `2.24.4` or later. |
| `RAPIRA_STATUS_ADDRESS`                          | `127.0.0.1:2114`                                                                                          | `observability.listen`, the probes of Rapira, and the health check: a loopback IP address and a port.                                                                                                    |
| `RAPIRA_MAX_REQUESTS`                            | `0`                                                                                                       | `rapira-worker` only. `http.pool.max_requests`: the requests after which a worker boots the application again, to which Rapira adds up to half of the number; `0` never does.                            |
| `RAPIRA_STOP_TIMEOUT`                            | `7`                                                                                                       | The image: seconds a stop may take before the requests still running are cut; keep it at least two seconds below the 10-second stop timeout of Compose.                                                  |
| `RAPIRA_LOG_LEVEL`                               | `info`                                                                                                    | `log.level`, the log of Rapira itself: `error`, `warn`, `info`, `debug` or `trace`. PHP errors are logged at every level.                                                                                |
| `PHP_DISPLAY_ERRORS`                             | `1`                                                                                                       | `rapira` only. PHP errors in the answer, as `php.ini-development` shows them; the image defaults to `0`.                                                                                                 |
| `SKIP_COMPOSER_INSTALL`                          | `true`                                                                                                    | The entrypoint of the image: `false` runs `composer install` in the container when `vendor/` is missing, with the scripts of the project.                                                                |
| `XDEBUG_MODE`, `XDEBUG_CONFIG`, `PHP_IDE_SERVER` | `develop,debug` (`off` under `rapira-worker`), `client_host=host.docker.internal client_port=9003`, `app` | Xdebug, in the `dev` variant, as under [`apache`](#variables-of-apache); off under `rapira-worker`, where step debugging applies to the boot of each worker only: `develop,debug` turns it on.           |

`rapira-worker` also sets `RAPIRA_MODE=worker`; `rapira` leaves the default, `classic`. `RAPIRA_WORKER_COUNT`,
`RAPIRA_CONFIG` and `APP_PUBLIC_DIR` are not passed: the image sets one worker per CPU, `rapira.toml` and `public`, and
`compose.override.yaml` can set them. The image stops the container with a remedy for a value Rapira would not accept.

A stop ends with status 0 when every request in flight finished, and with 143 when one still ran after
`RAPIRA_STOP_TIMEOUT` seconds and was cut.

### `road-runner`

RoadRunner with PHP CLI, in one container of the published image [`ghcr.io/yii2-extensions/road-runner`][image]:
RoadRunner serves the files under `public/` and hands every other request to its workers, PHP processes that run
`public/index.php`; each one builds the application once and then answers request after request with it. RoadRunner
starts one worker per CPU core.

| Destination                     | Mode      | Note                                                                                                                                                                                                                                                                                         |
| ------------------------------- | --------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `.rr.yaml`                      | `replace` | HTTP with the `headers`, `static` and `compression` middleware and an access log, workers that run `php -f public/index.php` over pipes, `max_jobs: 1000`, RPC, the status plugin, a stop period and a text log; addresses, period and log mode from [variables](#variables-of-road-runner). |
| `compose.yaml`                  | `replace` | Service `app`: runs the [image](#published-images) `APP_IMAGE` with its own start and health check, passes the [variables](#variables-of-road-runner) to the container, maps `APP_PORT` to port 8080.                                                                                        |
| `config/extensions/runtime.php` | `replace` | The PSR-17 factories of `httpsoft/http-message` and the RoadRunner worker, created by a closure when the runner asks for it; `config/web.php` merges them into `container`.                                                                                                                  |
| `public/index.php`              | `replace` | Takes the place of the entry script of the starter: builds `yii2\extensions\psrbridge\http\Application` from `config/web.php` and runs `yii2\extensions\roadrunner\RoadRunner`.                                                                                                              |

`add` writes `yii2-extensions/road-runner` `^0.6.3` and `httpsoft/http-message` `^1.1` into `require`; Composer installs
`yii2-extensions/psr-bridge` and the PHP side of RoadRunner with them. The `rr` binary, PHP and its extensions, intl and
sockets among them, come with the image; the project holds only the shared [Dockerfile](#files-every-layer-ships) and no
binary.

A worker writes PHP errors to standard error, where RoadRunner logs them: standard output carries the protocol between
RoadRunner and the worker, and a notice written there before the application handles errors, while the configuration
loads for example, stops RoadRunner with `validation failed on the message sent to STDOUT`. The image keeps
`display_errors` off in the workers, whatever `PHP_DISPLAY_ERRORS` says, and PHP logs each error to standard error
(`PHP_LOG_ERRORS`): a warning raised in `public/index.php` before the application starts shows in
`docker compose logs app` as `PHP Warning: ...`, and the page answers.

Without Docker, obtain the `rr` binary as the [installation guide][road-runner-install] of `yii2-extensions/road-runner`
describes, and run `rr serve` from the project root with a PHP that has the intl and sockets extensions.

#### Updating a project that used the local build

Releases of this package before the image built their own image from `docker/road-runner/Dockerfile` (`php:8.5-cli` with
`php.ini-development`, no OPcache and no Xdebug in the workers) and ran `rr serve` with a `curl` health check. The
Composer run that updates the package rewrites `compose.yaml` and reports the Dockerfile, which the layer no longer
ships:

```text
[scaffold] 1 orphaned file no allowed provider ships anymore; run "vendor/bin/scaffold prune" to review.
[scaffold]   docker/road-runner/Dockerfile (yii2-framework/starter-runtime)
```

The new `compose.yaml` does not read it: the next `docker compose up --detach --wait` pulls the image and starts it.
`vendor/bin/scaffold prune --force` deletes the Dockerfile and its directory, unless you edited it, and
`docker compose down --rmi local` removes the image Compose built from it. An edited `compose.yaml` is not rewritten
(`vendor/bin/scaffold status` reports a `conflict`): take the new one with
`vendor/bin/scaffold reapply compose.yaml --force` and move your changes to `compose.override.yaml`. To keep a local
build, follow [Building the image locally](#building-the-image-locally).

#### Variables of `road-runner`

`.rr.yaml` reads its addresses, its stop period, the mode of its log and the public directory from environment
variables, written as `${NAME:-default}`, which RoadRunner expands. They carry the names of the image and its defaults,
except the mode of the log, and the entrypoint of the image always sets them, so the file agrees with the image and
serves unchanged where nothing sets them, as with `rr serve` on the host. `compose.yaml` passes the image, the first six
and the settings below them to the container, from `.env` or from the environment of `docker compose`; the health check
of the image reads the same two RoadRunner reads for the status plugin, so a changed value moves both:

| Variable                                         | Default                                                           | Read by                                                                                                                                                                                                                                                                                                                                           |
| ------------------------------------------------ | ----------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `APP_IMAGE`                                      | `ghcr.io/yii2-extensions/road-runner:8.5-debian-dev`              | `image` of `compose.yaml`; see [Published images](#published-images).                                                                                                                                                                                                                                                                             |
| `APP_URL`                                        | `http://localhost:` and `APP_PORT`                                | The application: the address its links start with. See [The address of the application](#the-address-of-the-application).                                                                                                                                                                                                                         |
| `ROADRUNNER_HTTP_ADDRESS`                        | `0.0.0.0:8080`                                                    | `http.address`. The `ports` entries keep port 8080 of the container: for another port, also replace them in `compose.override.yaml` with `ports: !override [...]`, which needs Compose `2.24.4` or later.                                                                                                                                         |
| `ROADRUNNER_STATUS_ADDRESS`                      | `127.0.0.1:2114`                                                  | `status.address` and the health check, which asks a wildcard host such as `0.0.0.0` on loopback.                                                                                                                                                                                                                                                  |
| `ROADRUNNER_RPC_ADDRESS`                         | `tcp://127.0.0.1:6001`                                            | `rpc.listen`, which the workers, `rr reset` and `rr workers` use.                                                                                                                                                                                                                                                                                 |
| `ROADRUNNER_GRACE_PERIOD`                        | `5`                                                               | `endure.grace_period`, in seconds. A request in flight still gets its answer when it takes longer, and RoadRunner then exits with `1`; keep it below the 10-second stop timeout.                                                                                                                                                                  |
| `ROADRUNNER_LOG_MODE`                            | `development`                                                     | `logs.mode`: text lines; `production` writes JSON lines, the default of the image.                                                                                                                                                                                                                                                                |
| `HEALTHCHECK_PATH`                               | `/health?plugin=http`                                             | The health check: what it asks the status plugin for. See [Health checks](#health-checks).                                                                                                                                                                                                                                                        |
| `SKIP_COMPOSER_INSTALL`                          | `true`                                                            | The entrypoint of the image: `false` runs `composer install` in the container when `vendor/` is missing, with the scripts of the project.                                                                                                                                                                                                         |
| `XDEBUG_MODE`, `XDEBUG_CONFIG`, `PHP_IDE_SERVER` | `off`, `client_host=host.docker.internal client_port=9003`, `app` | Xdebug, in the `dev` variant, as under [`apache`](#variables-of-apache), off: step debugging applies to the boot of each worker only; `develop,debug` turns it on.                                                                                                                                                                                |
| `ROADRUNNER_STOP_TIMEOUT`                        | `ROADRUNNER_GRACE_PERIOD` plus `2`                                | The image, not `.rr.yaml`: seconds after the stop signal at which the image ends RoadRunner and cuts the requests still running. `compose.yaml` does not pass it, so the image computes it from the grace period; `compose.override.yaml` can set it, at least `ROADRUNNER_GRACE_PERIOD`, keeping the stop timeout of Compose two seconds longer. |
| `APP_PUBLIC_DIR`                                 | `public`                                                          | `server.command` and `http.static.dir` of `.rr.yaml`. `compose.yaml` does not pass it: the layer writes `public/index.php` and the starter `public/`, so it stays `public`.                                                                                                                                                                       |

The image checks the RoadRunner variables at the start and stops the container with a remedy for an address that is not
`host:port`, the same address for HTTP and the status plugin, a grace period that is not a positive number of seconds,
an unknown log mode, or a `HEALTHCHECK_PATH` with other characters than letters, digits and `/ _ . ~ -` (in its query
also `= & , %`). They are settings: `.env` and the environment carry no key, password or token for the layers. Keep one
`${NAME:-default}` in a value you write into `.rr.yaml`: RoadRunner 3.4 expands a value that also holds a plain
`${NAME}` to an empty string.

### Extensions

The layers of the group `extensions` each add one line, the name of a PHP extension the images do not load, to
`docker/php/extensions`:

| Layer       | What it ships                                                           |
| ----------- | ----------------------------------------------------------------------- |
| `memcached` | The memcached extension, a client of Memcached, built into the image.   |
| `mongodb`   | The mongodb extension, the driver of MongoDB, built into the image.     |
| `soap`      | The soap extension, for SOAP clients and servers, built into the image. |
| `yaml`      | The yaml extension, to parse and write YAML, built into the image.      |

- Each needs a runtime layer: `add` of an extension alone stops with
  `The layer "yaml" requires a layer of the group "runtime"; select one of: angie, apache, franken-php, franken-php-worker, nginx, rapira, rapira-worker, road-runner.`
- The file is merged as a list: the lines of the selected layers follow the comment of the runtime layer, each after a
  blank line, and a line of your own stays. `add --layer=<name> --yes` takes one more and keeps the others;
  `remove yii2-framework/starter-runtime --layer=<name> --yes` takes its line out.
- `docker/php/Dockerfile` builds `APP_IMAGE` and runs the `install-extensions` command of the image, as root, with the
  entries of the list, skipping comments and blank lines; without an entry it adds nothing. Compose builds it on every
  `docker compose up --detach --wait` (`pull_policy: build`): from the cache in about a second while the list is the
  same, and again after a change of the list, which compiles the extensions in tens of seconds.
- An extension that does not build on a version of PHP fails the build of the image: that is a limit of the image, which
  lists them under [Optional extensions][image-extensions].

### Debugging every request

The layer `xdebug-request` of the group `debug` adds `PHP_XDEBUG_START_WITH_REQUEST=yes` to `docker/xdebug.env`, which
every runtime layer ships with a comment and no entry. The PHP service reads that file when it exists (`env_file` with
`required: false`, so a project updated from an earlier release starts before its next Composer run writes it), and a
variable of its `environment` wins over it. Xdebug then connects to the IDE at every request and command, without a
trigger:

```bash
vendor/bin/scaffold add yii2-framework/starter-runtime --layer=xdebug-request --yes
docker compose up --detach --wait
```

- Without an IDE listening, a request still answers, after the connection timeout: under `apache` a page of the starter
  took 212 ms instead of 11 ms, and every request logs `Time-out connecting to debugging client`. Take the layer while
  you debug.
- `vendor/bin/scaffold remove yii2-framework/starter-runtime --layer=xdebug-request --yes` takes the line out and leaves
  the comment, and the next `docker compose up --detach --wait` recreates the container without the variable.
- Under the worker layers, `XDEBUG_MODE` stays `off`, so the layer alone changes nothing there: set
  `XDEBUG_MODE=develop,debug` in `.env` as well. Xdebug then connects when a worker boots, not at each request (see
  [Published images](#published-images), Xdebug).

### IDE

The layers of the group `ide` configure the IDE that listens to Xdebug on port 9003 and maps `/app` to the project:

| Layer      | Files                                            | Mode       |
| ---------- | ------------------------------------------------ | ---------- |
| `vscode`   | `.vscode/launch.json`, `.vscode/extensions.json` | `append`   |
| `phpstorm` | `.idea/php.xml`                                  | `preserve` |

- `vscode` adds the configuration `Listen for Xdebug` (`type` `php`, `port` 9003, `pathMappings` from `/app` to
  `${workspaceFolder}`) and recommends the extension `xdebug.php-debug`. Both files are merged as JSON: the
  configurations and recommendations of the project stay, the ones of the layer follow them. A file with comments, which
  Visual Studio Code accepts, is not JSON and fails the merge.
- `phpstorm` writes the server `app`, the name `PHP_IDE_CONFIG` gives PhpStorm, at `localhost:8080`, mapping the project
  to `/app`. A project that already has `.idea/php.xml` keeps it, because PhpStorm stores other settings there and the
  file is not merged: add the server `app` with the mapping to `/app` under Settings, PHP, Servers.
- Neither layer changes `.gitignore`: commit the files to share them, or ignore the directory.

### Agent skills

The layer `skills` of the group `ai` gives the application the agent skills of Yii and of the packages it installs,
synchronized by the Composer plugin [`llm/skills`][llm-skills]. It needs no runtime layer, and the installer offers it
already selected:

| Destination                   | Mode       | Note                                                                    |
| ----------------------------- | ---------- | ----------------------------------------------------------------------- |
| `skills.json`                 | `preserve` | Configuration of the synchronizer; yours to edit once written.          |
| `.gitignore`                  | `append`   | Adds `/.agents/skills` and `/.claude/skills`, under a comment.          |
| `composer.json` `require-dev` |            | `llm/skills` `1.15.0` and [`yii2-extensions/skill`][skill] `^0.1`.      |
| `composer.json` `config`      |            | `allow-plugins.llm/skills` `true`, so Composer runs the plugin unasked. |

`skills.json` writes the skills into `.agents/skills`, links `.claude/skills` to it, synchronizes on every
`composer install` and `composer update`, ignores the external sources that installed packages declare, and trusts, in
place of the built-in list of the plugin, the installed packages of four organizations:

```json
{
    "target": ".agents/skills",
    "aliases": [".claude/skills"],
    "auto-sync": true,
    "vendor-sources": false,
    "dependencies": {
        "composer": {
            "trusted-replace": true,
            "trusted": ["php-forge/*", "ui-awesome/*", "yii2-extensions/*", "yii2-framework/*"]
        }
    }
}
```

Add it to an existing project, then let Composer install the plugin, which synchronizes at the end of the same run. The
layer ships since version 0.1.4 of this package, so update it first; with an older one `add` answers
`The provider has no layer "skills"`:

```bash
composer update yii2-framework/starter-runtime
vendor/bin/scaffold add yii2-framework/starter-runtime --layer=skills --yes
composer update
```

- `composer skills:show` lists the skills of the trusted packages, by package, with their state;
  `composer skills:update` synchronizes by hand. The automatic synchronization reports a failure without failing
  Composer, while `composer skills:update` ends with an error code, so run that one in a build that must fail on it.
- To take the skills of another package, add its name, or a pattern such as `acme/*`, to `trusted` in `skills.json` and
  run `composer skills:update`. A trusted name that is not installed gives nothing and does no harm. The file is
  `preserve`: a release of this package never rewrites it, and `vendor/bin/scaffold status --exit-code` does not count
  your edit as drift.
- A `skills.json` the project already has is kept as it is, with its `auto-sync` and its trusted packages. Review both
  after adding the layer; with `auto-sync` set to `false`, run `composer skills:update` to synchronize.
- `.agents/skills` and `.claude/skills` are generated, and the alias is a symbolic link to an absolute path of your
  machine, so both stay out of Git. Commit `skills.json`.
- `vendor/bin/scaffold remove yii2-framework/starter-runtime --layer=skills --yes` takes back the two requirements, the
  plugin permission and the lines of `.gitignore`, and names the `composer update llm/skills yii2-extensions/skill` that
  uninstalls them; `skills.json` becomes an orphan that `prune --force` deletes. Delete `.agents/skills` and
  `.claude/skills` yourself.

## Published images

The layers build the image of the project on a published image of [`yii2-extensions/docker-images`][image], which
`APP_IMAGE` passes to `docker/php/Dockerfile` as a build argument,
`${APP_IMAGE:-ghcr.io/yii2-extensions/apache:8.5-debian-dev}`,
`${APP_IMAGE:-ghcr.io/yii2-extensions/frankenphp:8.5-debian-dev}`,
`${APP_IMAGE:-ghcr.io/yii2-extensions/rapira:8.5-debian-dev}` or
`${APP_IMAGE:-ghcr.io/yii2-extensions/road-runner:8.5-debian-dev}`, and the PHP-FPM service of `nginx` and `angie`
`${APP_IMAGE:-ghcr.io/yii2-extensions/fpm:8.5-debian-dev}`: PHP 8.5, in the `dev` variant of the image, which has
Composer, Xdebug and Node.js and the development settings of the image in place of `php.ini-development`. The images are
public: Docker pulls them without an account on the first start, for `linux/amd64` and `linux/arm64`. Set `APP_IMAGE` in
`.env`, or in the environment, to build on another tag or image:

- **Rolling and frozen tags.** `8.5-debian-dev` is rebuilt every week from the latest release of the image, with the
  security fixes of PHP and Debian. The build pulls it only when it is missing, so a project keeps the build it has
  until `docker compose build --pull` (and `docker compose pull web` for `nginx` and `angie`). A tag with the release,
  such as `8.5-debian-dev-v3.0.0`, never changes: use it when every machine must run the same image. The tags and
  releases are listed in the [image documentation][image-tags]; PHP `8.3`, `8.4` and `8.6` and the variant `prod` have
  the same tags, except that the `rapira` image has none for PHP `8.3` and starts with release `v3.4.0`.
- **What the image does at the start.** Its entrypoint prints a banner, creates `runtime/` and `public/assets/` in the
  project when they are missing, checks the variables of its server and stops with a remedy for an invalid one, and
  starts the server: `supervisord` with Apache and PHP-FPM under `apache`, `rr serve -c /app/.rr.yaml -w /app` under
  `tini` under `road-runner`, `frankenphp run --config /app/Caddyfile` under `tini` under the FrankenPHP layers, and
  `rapira serve` with the file the image writes, under `tini`, under the Rapira layers. It does not run Composer:
  `SKIP_COMPOSER_INSTALL` is `true`, because Composer runs on the host, where `docker/host-user.php` writes `.env`.
  Without `vendor/`, `road-runner` stops the container, and `--wait` fails, within a few seconds, with
  `Failed opening required '/app/public/../vendor/autoload.php'` in `docker compose logs app`; `rapira-worker` does the
  same with exit code 70; `apache` and `rapira` turn healthy and show that error on every page.
- **Environment.** The banner shows `YII_ENV` and `YII_DEBUG` of the container, `not set` when they are unset, as the
  layers leave them; the entry script then runs the application in `dev`, with the debugger when the project has it. Set
  `YII_ENV` in the `environment` of `compose.override.yaml` to change it, as under the other layers.
- **PHP settings.** OPcache runs in every variant. In `dev` it checks the files for changes, so a changed file shows on
  the next request (under a worker layer, a changed view; a class needs a
  [reload of the workers](#working-with-a-worker-layer)); in `prod` it does not, and a changed file is served only after
  a restart of the container (`rr reset` under `road-runner`, `SIGHUP` under `rapira-worker`). `prod` has no Composer
  and no Xdebug, and marks the session cookie `secure` and `SameSite=Strict`. The settings of PHP in the requests come
  from the `PHP_*` variables of the image, under every layer; see [PHP settings of `apache`](#php-settings-of-apache).
  Under `road-runner` and `rapira-worker` the workers never display errors; they log them.
- **Xdebug** is loaded in `dev`, ready for an IDE in every layer: `XDEBUG_MODE=develop,debug` (`off` under the worker
  layers), the IDE as the client at `host.docker.internal:9003` (`XDEBUG_CONFIG`; `extra_hosts` gives the name the
  address of the host, which Docker Engine on Linux does not define by itself), and the server name `app` for PhpStorm
  (`PHP_IDE_CONFIG`, from `PHP_IDE_SERVER`). Let the IDE listen on port 9003 and map `/app` to the project root. Xdebug
  connects only for a request that carries `XDEBUG_TRIGGER` (or `XDEBUG_SESSION`) as a query parameter or a cookie, as
  the browser extensions of the IDEs set it; without it a request makes no connection attempt, and a page of the starter
  took one to two milliseconds more than with `develop` alone. `XDEBUG_MODE=off` makes a page faster: under
  `road-runner` about 2.3 ms instead of 4.7 ms, under `franken-php-worker` about 3.8 ms instead of 9 ms, so the worker
  layers start with it, and `.env` can set it for the others.
  - Under the worker layers the trigger of a request does nothing: a worker is a PHP process that serves many requests,
    and Xdebug connects when it starts. `XDEBUG_MODE=develop,debug` in `.env` and `XDEBUG_TRIGGER: 1` in the
    `environment` of `compose.override.yaml` connect every worker at its boot, and every command run in the container;
    remove both after the session. Debug a request through `franken-php`, or `rapira` for a project of `rapira-worker`.
  - Never set `XDEBUG_TRIGGER` or `XDEBUG_SESSION` in the environment of a classic layer: present, even empty, they
    connect at every request, and with no IDE listening each request waits the connection timeout, 200 ms.
  - A firewall of the host must let the containers reach port 9003; when it drops the connection, as `ufw` does by
    default, a request with the trigger waits the same 200 ms and no session starts.
  - A request held on a breakpoint meets the time limit of the server: set `PHP_FPM_REQUEST_TIMEOUT: 0` under `apache`,
    `nginx` and `angie`, and `PHP_MAX_EXECUTION_TIME: 0` under the FrankenPHP and Rapira layers, in the `environment` of
    `compose.override.yaml`. Under `nginx` and `angie` the server block waits an hour for PHP-FPM
    (`fastcgi_read_timeout 1h`), so that variable is the only limit.

- **Home and Composer.** The layers run the image as `APP_UID:APP_GID`, which cannot write the home directories of the
  image; Composer, npm and npx run with `docker compose exec app` get the private home `/run/yii2/home/<uid>` from the
  image, for their configuration and cache, until the container is removed.
- **Other settings of the image**, such as `WAIT_FOR_SERVICES` or `YII_RUN_MIGRATIONS`, and `ROADRUNNER_CONFIG` or the
  `PHP_*` settings of each server, are read only when the `environment` of `compose.override.yaml` sets them; the [image
  documentation][image-configuration] lists them.

### Building the image locally

The layers build the image of the project already. A PHP extension is one more line in `docker/php/extensions`, a layer
of [Extensions](#extensions) or a line of your own with a name `install-extensions` of the image accepts, such as `gmp`.
Anything else, such as a system package, is a step you add to `docker/php/Dockerfile` between `USER root` and
`USER www-data`; the file is then yours, `vendor/bin/scaffold status` reports it as edited, and a release of this
package no longer updates it. `docker compose down --rmi local` removes the image Compose built. An image `APP_IMAGE`
names from another base must do what the published one does for the layer: start the server with the variables
`compose.yaml` passes, run as any `APP_UID:APP_GID`, provide the user `www-data`, `install-extensions` for a list with
an entry, and the `healthcheck` command the health check runs, or set `healthcheck.test` in `compose.override.yaml`.
Under `apache` it must also bring the rules of the virtual host that `public/.htaccess` inherits.

## What the server configuration does

`apache`, `nginx`, `angie` and both FrankenPHP layers answer the same way:

| Request                                                             | Answer                                                                                                                                                         |
| ------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| A file that exists under `public/`                                  | Served as it is.                                                                                                                                               |
| Any other path, directories included                                | Sent to `public/index.php`; Yii answers, a 404 included. Under `apache`, an existing directory without an index file, such as `/assets/`, answers 403.         |
| A hidden file or directory, such as `/.env` or `/assets/.gitignore` | 403. `/.well-known/` is not refused.                                                                                                                           |
| A PHP file other than `/index.php`, such as `public/router.php`     | 403. Under nginx and Angie, a path after such a file name, as in `/router.php/x`, goes to the entry script.                                                    |
| `/.healthz`, the path of the health check                           | 204 from the server itself to the container; 403, as any hidden path, to every other client. Under `apache` the path is not answered: 403, as any hidden path. |

Under `apache` the rules of the image also apply: a path that ends with `/` and is not a directory is redirected with
301 to the path without it, some query strings are refused with 403, and some file names, such as `composer.json`, `yii`
or `*.bak`, are refused with 403; see [Coming from the `mod_php` layer](#coming-from-the-mod_php-layer).

RoadRunner filters the files it serves by extension only, so `road-runner` answers some of them differently:

| Request                                                                        | Answer under `road-runner`                                                                                                        |
| ------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------- |
| A file that exists under `public/`                                             | Served as it is, unless its extension is one of `.ds_store`, `.env`, `.gitignore`, `.htaccess` and `.php`, or it has none.        |
| Any other path, `/index.php` and directories included                          | Sent to the workers; Yii answers, a 404 included. RoadRunner passes no script name, so `/index.php` is a route Yii does not know. |
| A file with a refused extension, such as `/assets/.gitignore` or `/router.php` | 404 from Yii: the request goes to the workers, which never send the file.                                                         |
| Another hidden file, such as `/.git/config` or `/.hidden.css`                  | 404 from Yii when it has no extension; served when its extension is not refused. Keep no other hidden file under `public/`.       |

Rapira refuses nothing itself, but serves no hidden file and runs no other PHP file, so both Rapira layers answer:

| Request                                                             | Answer under `rapira` and `rapira-worker`                                                                               |
| ------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| A file that exists under `public/`                                  | Served as it is, with an `ETag` and no `Cache-Control`.                                                                 |
| Any other path, directories included                                | Sent to `public/index.php`; Yii answers, a 404 included.                                                                |
| A hidden file or directory, such as `/.env` or `/assets/.gitignore` | 404 from Yii: Rapira never sends the file. That includes `/.well-known/`, which the application or a proxy must answer. |
| A PHP file other than `/index.php`, such as `public/router.php`     | 404 from Yii: Rapira neither sends nor runs the file.                                                                   |

Except under the Rapira layers, every answer, a refused one included, carries `X-Content-Type-Options: nosniff`,
`X-Frame-Options: SAMEORIGIN` and `Referrer-Policy: strict-origin-when-cross-origin`, each once; under `apache` the
image sends them, with the other headers it adds. Rapira has no setting for response headers: add the three in the
application, or in the proxy in front of it, before you publish the site. `public/router.php`, the router of the PHP
built-in server that the starter ships, stays where it is and is never served or run, like any other PHP file.

Left to you:

- **TLS.** The layers serve plain HTTP and ship no certificate or key. Terminate TLS in front of the container, or
  configure it in the server with a certificate and key you mount through `compose.override.yaml`.
- **Production.** The images serve development: the `dev` variant of the image, the project mounted from the host, and
  no `YII_ENV`, so the entry script runs in `dev`, with the debugger when the project has it. A production image copies
  the application, uses `php.ini-production` (or the `prod` variant) and sets `YII_ENV=prod` in the environment of the
  container; every image passes it to PHP. A PHP-FPM outside them passes it only when its pool sets `clear_env = no` or
  names it with `env[...]`. Also set `PHP_DISPLAY_ERRORS=0` under the layers that turn it on, all but `road-runner` and
  `rapira-worker`.
- **Version headers.** `Server` and `X-Powered-By` stay at the defaults of each image; the `apache` image sends
  `Server: Apache` without a version and no `X-Powered-By`, the FrankenPHP image `Server: FrankenPHP Caddy` and no
  `X-Powered-By`, the Rapira image neither.

## Health checks

Every `compose.yaml` declares a health check, so `docker compose up --detach --wait` returns once the server answers and
`docker compose ps` shows `healthy`. The probe runs inside the container and never reaches the application:

| Layer                               | Probe                                                                                                                                                                                                                                                                   |
| ----------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `angie`                             | Service `web`: `wget` asks `http://127.0.0.1/.healthz`, answered with 204 by Angie. Service `app`: as under `nginx`.                                                                                                                                                    |
| `apache`                            | The `healthcheck` command of the image asks `http://127.0.0.1:${APACHE_HTTP_PORT}/__health`, which Apache answers to the container only, through PHP-FPM, with a script of the image, outside the access log; 403 to any other client.                                  |
| `franken-php`, `franken-php-worker` | The `healthcheck` command of the image asks `HEALTHCHECK_PATH` on `FRANKENPHP_HTTP_PORT`, by default `http://127.0.0.1:8080/.healthz`, which `Caddyfile` answers with 204 itself, without PHP, on the port that serves the application.                                 |
| `nginx`                             | Service `web`: `http://127.0.0.1/.healthz`, answered with 204 by nginx. Service `app`: the `healthcheck` command of the image asks PHP-FPM for its ping page over FastCGI on port 9000, as nginx talks to it, and fails unless a worker answers `pong`.                 |
| `rapira`, `rapira-worker`           | The `healthcheck` command of the image asks the readiness probe of Rapira, `/readyz` on `RAPIRA_STATUS_ADDRESS`, by default `http://127.0.0.1:2114/readyz`, without PHP: 200 while at least one worker serves or waits for a request. `HEALTHCHECK_PATH` has no effect. |
| `road-runner`                       | The `healthcheck` command of the image asks `HEALTHCHECK_PATH` on `ROADRUNNER_STATUS_ADDRESS`, by default `http://127.0.0.1:2114/health?plugin=http`, the status plugin of RoadRunner: 200 once a worker is ready, also while every worker is busy.                     |

- A request through `public/index.php` would run the application for every probe: in `dev` the debugger, when the
  project has it, keeps a record of each request and only the last 50, so a probe every ten seconds would push your own
  requests out of its history.
- The server answers the route only to the container itself (`127.0.0.1`), before its other rules and outside its access
  log. Any other client gets the 403 of a hidden path, or under `road-runner` and the Rapira layers, which have no such
  route, the 404 of Yii. Under `apache` the probe also checks that PHP-FPM answers; `/health` stays a path of the
  application (`ENABLE_HEALTH_ENDPOINT=false`).
- Under `road-runner` and `rapira-worker` the probe reports ready once a worker is, so an entry script that fails while
  it starts stops the container and `--wait` fails within seconds. Under `franken-php-worker` Caddy answers the probe
  while the workers still boot: `--wait` returns, and a worker that fails at its boot ends the container with status 1
  about three seconds after the start (`docker compose ps --all` shows `Exited (1)`, `docker compose logs app` the
  error).
- Under `road-runner`, `/health?plugin=http` answers 503 while no worker can serve, for example when the workers fail
  after a restart. `HEALTHCHECK_PATH=/ready?plugin=http` asks for an idle worker instead and answers 503 whenever every
  worker is busy, so a container whose workers stay busy through three probes in a row turns unhealthy; the layer does
  not ask for it.
- The published images ship the checks above; the layers keep them and set only the timings below, which replace the
  image's (every 30 seconds, 5 seconds per probe, failures counted after 40 seconds). The `web` services of `nginx` and
  `angie` declare their own.
- Timings, the same in every layer: the first probe runs one second after the start and then every second
  (`start_interval: 1s`) for up to 30 seconds (`start_period`), where failures do not count; afterwards every ten
  seconds (`interval`), with three failures in a row (`retries`) making the container unhealthy, and three seconds per
  probe (`timeout`). A server that never answers is reported unhealthy about 50 seconds after the start, and `--wait`
  fails then.
- `start_interval` needs Docker Engine 25.0 and Compose 2.24.0; see [Requirements](#requirements).

## Debugger

The starter has no debugger: a project adds it with the package [`yii2-extensions/debug`][debug] and a file under
`config/extensions/` that declares the `debug` module with its class and lists `debug` in `bootstrap`. The debugger
answers only the addresses in `allowedIPs` of that module, by default `127.0.0.1` and `::1`. In a container, a request
to the published port comes from the default gateway of the network Compose creates for the project, not from
`127.0.0.1`, so the debugger would refuse every request from your browser.

`config/extensions/debug-runtime.php`, which every runtime layer ships, sets `allowedIPs` to `127.0.0.1`, `::1` and that
one gateway address. It reads the address when the configuration loads, from the route table that `DEBUG_ROUTE_TABLE`
names, `/proc/net/route` in the container:

- A missing, unreadable or unparsable table leaves loopback only; the file never allows a range or a wildcard.
- Outside the container, where `compose.yaml` does not set `DEBUG_ROUTE_TABLE`, and in a project without the package,
  the file adds nothing. With the package installed and no file that declares the module, Yii throws an
  `InvalidConfigException` when something asks for the `debug` module: declare it, or remove the package.
- `config/web.php` drops the module outside `dev`, whatever a file declares.
- Under a worker layer each worker reads the address once, when it starts.
- Another container on the same network comes from its own address and is refused, and with the port published on
  loopback no other machine reaches the debugger from Docker Engine `28.0`; before that release a machine on the same
  network segment as the host can reach the published port, and its request may arrive from the gateway too. With the
  port published on another address, a request of another machine may also arrive from the gateway, depending on how
  Docker forwards it on that platform: keep the loopback binding while `YII_ENV` is `dev`.

`config/web.php` merges the files with `ArrayHelper::merge()`, which appends the items of a list. To allow another
address in a project that has the debugger, add it in a file of your own, such as `config/extensions/local.php`; the
addresses of both files apply:

```php
return ['modules' => ['debug' => ['allowedIPs' => ['192.168.1.20']]]];
```

A file can therefore add addresses but not remove one by listing fewer. To replace the whole list, set `allowedIPs` to
`new yii\helpers\ReplaceArrayValue([...])` in a file whose name sorts after the others that configure the module.

## Working with a worker layer

Under `franken-php-worker`, `rapira-worker` and `road-runner` the application is built once per worker, not once per
request. [`yii2-extensions/psr-bridge`][psr-bridge] builds the request, the response, the session, the user and the
other components again for every request, and keeps `db` and `cache`; the configuration and the classes stay loaded.

- **Changes during development.** A view is read again on every render, so a changed view shows on the next request. A
  changed class, configuration file or other file the worker already loaded is served once the workers restart:

  ```bash
  docker compose exec app curl --unix-socket /tmp/frankenphp-admin.sock --request POST \
      http://localhost/frankenphp/workers/restart    # franken-php-worker
  docker compose kill --signal HUP app                # rapira-worker
  docker compose exec app rr reset                    # road-runner
  ```

  `docker compose restart app` restarts the container, which works for all. Under `rapira-worker` Compose prints
  `Killed`, although the container keeps running. When the changed code does not boot, for example with a syntax error,
  every request answers 503 and `docker compose logs app` has the error: fix it and send the signal again.

- **Recycling.** Under `franken-php-worker` the worker script returns after 1000 requests, or when memory reaches 90% of
  `memory_limit` (`256M`, `PHP_MEMORY_LIMIT` of the images), and FrankenPHP starts it again; `MAX_REQUESTS` in the
  environment of the container, set in `compose.override.yaml`, changes the number of requests. Under `road-runner`,
  `max_jobs` in `.rr.yaml` replaces a worker after 1000 requests, and at 90% of `memory_limit` the worker declines new
  requests, so RoadRunner hands them to a new one. Under `rapira-worker` a worker boots the application again when
  memory reaches 90% of `memory_limit`, and after `RAPIRA_MAX_REQUESTS` requests when that is set.
- **Sessions.** The entry script turns off `session.use_cookies`: the bridge sends the session cookie, signed with the
  cookie validation key, in the response. A request opens the session only when the application reads it, as under a
  classic server.
- **Request state.** Code that keeps data of a visitor in a static property or a container singleton hands it to the
  next request. The bridge guide covers `resetters` and `requestScopedSingletons` for such state.
- **Debugger.** The debugger works under all of them, reached from the host as described in [Debugger](#debugger): each
  request gets its own record, timings and peak memory are those of the request, and the history keeps its 50 records.
- **Runtime panel.** The runner of every worker layer registers an application component named `runtime`, from which a
  release of `yii2-extensions/debug` that has the Runtime panel reads the server, its version, the mode, the requests
  the worker has handled and its memory, with the request limits under `franken-php-worker` and the table of the HTTP
  workers under `road-runner`. It needs no configuration; keep the component ID `runtime` free in the configuration of
  the application.
- **PHP built-in server.** With a worker layer `public/index.php` runs only under its server: `./yii serve`, or
  `php -S localhost:8080 -t public public/router.php`, stops on the first request with a fatal error. Remove the layer
  to serve the application with the built-in server again.

## Switching to another layer

A project takes one runtime layer at a time, so a switch removes the package and adds it again, with the extension
layers it takes, and `skills` when it takes it:

```bash
docker compose down
vendor/bin/scaffold remove yii2-framework/starter-runtime --yes
vendor/bin/scaffold add yii2-framework/starter-runtime --layer=franken-php --layer=yaml --yes
vendor/bin/scaffold prune --force
docker compose up --detach --build --wait
```

- Stop the containers first, while `compose.yaml` still describes them.
- Every runtime layer ships `compose.yaml`, `config/extensions/debug-runtime.php`, `docker/host-user.php` and
  `docker/php/`, so the new layer rewrites them, and appends the same `.env` entry to `.gitignore`, which therefore
  stays as it is. The other files of the old layer become orphans, and `prune --force` deletes the ones you did not
  edit. Until then nothing serves them: `public/.htaccess` is a hidden file that the other servers refuse, and the new
  `compose.yaml` does not use the Docker files of the old layer. `franken-php` and `franken-php-worker` share
  `Caddyfile`, and the worker layers share `config/extensions/runtime.php` and `public/index.php`: the new layer
  rewrites them.
- `remove` takes the two `@php docker/host-user.php` entries out of `composer.json` and the new layer writes them back,
  so each script lists the entry once. `.env` stays as it is.
- An edited `compose.yaml` is not rewritten: `add` reports it as user-modified and `vendor/bin/scaffold status` as a
  `conflict`, and the old services would start. Take the new file with
  `vendor/bin/scaffold reapply compose.yaml --force` and move your changes to `compose.override.yaml`.

When a worker layer comes or goes:

- After adding a worker layer, run `composer update` before `docker compose up --detach --build`.
- When the worker layer goes, `public/index.php` becomes the entry script of the starter again, and
  `config/extensions/runtime.php` an orphan that `prune --force` deletes.
- `remove` takes the packages of the worker layer out of `require`, and its last line, on standard error, names the
  update that uninstalls them:
  `[scaffold] composer.json no longer requires httpsoft/http-message, yii2-extensions/franken-php; run "composer update httpsoft/http-message yii2-extensions/franken-php" so Composer uninstalls what nothing else requires.`
  For a switch to a classic layer, run that update. For a switch between two worker layers, run one `composer update`
  after the `add` instead: `httpsoft/http-message` goes with the old layer and comes back with the new one, so
  `composer.json` requires it again, and the update uninstalls the old runtime package and installs the new one.

- `public/index.php` is `replace` both ways, so an edited one is not rewritten: `add` and `remove` report
  `User-modified file skipped: "public/index.php".`, `vendor/bin/scaffold status` reports a `conflict`, and the server
  runs the wrong entry script. Take the new one with `vendor/bin/scaffold reapply public/index.php --force`, then carry
  your changes over.

## Coming from version 0.1

Version 0.2 requires `yii2-framework/starter` `^0.2`, and `config/web.php` of that starter reads one file per extension
from `config/extensions/` instead of a directory per section. The layers moved with it:

| Version 0.1                        | Version 0.2                           |
| ---------------------------------- | ------------------------------------- |
| `config/container/runtime.php`     | `config/extensions/runtime.php`       |
| `config/modules/debug-runtime.php` | `config/extensions/debug-runtime.php` |

The starter writes its `config/*.php` once and never updates them, so a project created with version 0.1 keeps a
`config/web.php` that reads only the old paths. The update leaves the two old files in place as orphans; once
`vendor/bin/scaffold prune --force` deletes them, a worker layer has no PSR-17 factories and the debugger refuses the
host. Stay on `^0.1` of both packages, or take the new `config/web.php` before you prune.

## Coming from version 0.2.1 with a worker layer

`franken-php-worker` and `road-runner` moved from `^0.5` to `^0.6` of their runner, which installs
`yii2-extensions/psr-bridge` `0.6`. `composer update` rewrites `public/index.php`, unless you edited it, but never
changes a constraint of your `composer.json`, so raise it yourself:

1. Update the runner and this package together:

   ```bash
   # franken-php-worker
   composer require yii2-extensions/franken-php:^0.6.2 yii2-framework/starter-runtime:^0.2.2 --with-all-dependencies
   # road-runner
   composer require yii2-extensions/road-runner:^0.6.3 yii2-framework/starter-runtime:^0.2.2 --with-all-dependencies
   # rapira-worker
   composer require yii2-extensions/rapira:^0.1.3 yii2-framework/starter-runtime:^0.2.2 --with-all-dependencies
   ```

2. If you edited `public/index.php`, delete the line `$config['useSession'] = false;` and its comment. The bridge `0.6`
   has no such property, and with the line every request answers 500 with
   `Setting unknown property: yii2\extensions\psrbridge\http\Application::useSession`. Delete `syncCookieValidation`
   too, and `cookieValidationKey` and `enableCookieValidation` of the `response` component, if you set them.
3. Restart the container with `docker compose restart app`.

Until you raise the constraint the project keeps the bridge `0.5` and still answers, but the new `public/index.php` no
longer sets `useSession`, so that bridge opens a session, and sends its cookie, for every request. The upgrade guides of
[`psr-bridge`][psr-bridge-upgrade], [`franken-php`][franken-php-upgrade] and [`road-runner`][road-runner-upgrade] list
the changes that only some applications meet, such as code that reads `$_SESSION` directly or an RBAC manager with a
cache.

`vendor/bin/scaffold remove` leaves the constraint you raised in `composer.json` and names it; see
[Removing the layer](#removing-the-layer).

## Removing the layer

```bash
docker compose down --rmi local
vendor/bin/scaffold remove yii2-framework/starter-runtime --yes
vendor/bin/scaffold prune --force
composer update httpsoft/http-message yii2-extensions/franken-php    # a worker layer: the update `remove` names
composer remove yii2-framework/starter-runtime
```

`--rmi local` also removes the image Compose built for the project from `docker/php/Dockerfile`; the published images
the layer pulled stay in Docker for other projects, and `docker image rm` with their names removes them. `remove` takes
the package out of `allowed-packages` and the layer out of `extra.scaffold.layer`; the files of the layer become
orphans, and `prune --force` deletes the ones you did not edit. A worker layer gives `public/index.php` back to the
starter. The application then runs with the PHP built-in server: `php -S localhost:8080 -t public public/router.php`.

`remove` also takes back what `add` wrote into `composer.json`, as `scaffold-lock.json` records it: the two
`@php docker/host-user.php` entries, the requirements of a worker layer, and the sections and lists `add` created for
them once they are empty. When the project left them as they were, `composer.json` is again the file it was before the
`add`. What the project changed is left alone:

- A value at a key that you changed, such as a constraint you raised, stays and is named:
  `[scaffold] composer.json still holds "require.yii2-extensions/franken-php", which "yii2-framework/starter-runtime" contributes; review it by hand.`
- A script entry that you changed, such as `@php docker/host-user.php compose.env`, is yours: it stays without a notice.
  Delete it before the next Composer run, because `prune` deletes `docker/host-user.php`.

The requirements `remove` takes back leave their packages installed, so it prints `[scaffold] Updated composer.json.`
without asking for `composer update --lock`, and its last line, on standard error, names the update that uninstalls
them, as in the command block above.

A layer added with `php-forge/scaffold` 0.5.1 has no record in `scaffold-lock.json`, so the first `remove` after the
upgrade leaves its contributions and names each one with `... review it by hand.` Take them out by hand that once,
before a Composer run and before you `add` a layer again (an `add` does not record what `composer.json` already holds):
delete `@php docker/host-user.php` from `post-install-cmd` and `post-update-cmd`, and for a worker layer
`composer remove httpsoft/http-message yii2-extensions/franken-php` (or `yii2-extensions/rapira`,
`yii2-extensions/road-runner`). Otherwise, once `prune` has deleted `docker/host-user.php`, every `composer install` and
`composer update` ends with the code `1` and `Could not open input file: docker/host-user.php`.

`.gitignore` keeps the `.env` entry: `prune` deletes `.gitignore` only when it holds nothing but the lines of the layer,
and keeps it otherwise (`Kept ".gitignore" (merged); it is yours now and no longer tracked.`). Delete `.env` and its
entry too, unless you keep other settings in it.

[psr-bridge]: https://github.com/yii2-extensions/psr-bridge
[psr-bridge-upgrade]: https://github.com/yii2-extensions/psr-bridge/blob/main/UPGRADE.md#060
[angie]: https://en.angie.software/
[debug]: https://github.com/yii2-extensions/debug
[franken-php-upgrade]: https://github.com/yii2-extensions/franken-php/blob/main/UPGRADE.md#060
[image]: https://github.com/yii2-extensions/docker-images
[image-configuration]: https://github.com/yii2-extensions/docker-images/blob/main/docs/configuration.md
[image-configuration-apache]: https://github.com/yii2-extensions/docker-images/blob/main/docs/php.md#php-settings
[image-extensions]: https://github.com/yii2-extensions/docker-images/blob/main/docs/extensions.md#optional-extensions
[image-rapira]: https://github.com/yii2-extensions/docker-images/blob/main/docs/rapira.md#an-applications-own-file
[image-tags]: https://github.com/yii2-extensions/docker-images/blob/main/docs/tags.md#tags
[llm-skills]: https://packagist.org/packages/llm/skills
[rapira]: https://rapira.rs/
[rapira-dispatcher]: https://github.com/yii2-extensions/rapira/blob/main/docs/configuration.md#dispatcher-mode
[rapira-install]: https://github.com/yii2-extensions/rapira/blob/main/docs/installation.md
[road-runner-install]: https://github.com/yii2-extensions/road-runner/blob/main/docs/installation.md
[road-runner-upgrade]: https://github.com/yii2-extensions/road-runner/blob/main/UPGRADE.md#060
[scaffold]: https://github.com/php-forge/scaffold
[skill]: https://packagist.org/packages/yii2-extensions/skill
[starter]: https://github.com/yii2-framework/starter
[starter-extensions]: https://github.com/yii2-framework/starter-extensions
[starter-frontend]: https://github.com/yii2-framework/starter-frontend
