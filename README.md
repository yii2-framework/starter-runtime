<!-- markdownlint-disable MD041 -->
<p align="center">
    <picture>
        <source media="(prefers-color-scheme: dark)" srcset="https://www.yiiframework.com/image/design/logo/yii3_full_for_dark.svg">
        <source media="(prefers-color-scheme: light)" srcset="https://www.yiiframework.com/image/design/logo/yii3_full_for_light.svg">
        <img src="https://www.yiiframework.com/image/design/logo/yii3_full_for_light.svg" alt="Yii Framework" width="80%">
    </picture>
    <h1 align="center">Starter Runtime</h1>
    <br>
</p>
<!-- markdownlint-enable MD041 -->

<p align="center">
    <a href="https://github.com/yii2-framework/starter-runtime/actions/workflows/build.yml" target="_blank">
        <img src="https://img.shields.io/github/actions/workflow/status/yii2-framework/starter-runtime/build.yml?style=for-the-badge&label=PHPUnit&logo=github" alt="PHPUnit">
    </a>
    <a href="https://github.com/yii2-framework/starter-runtime/actions/workflows/static.yml" target="_blank">
        <img src="https://img.shields.io/github/actions/workflow/status/yii2-framework/starter-runtime/static.yml?style=for-the-badge&label=PHPStan&logo=github" alt="PHPStan">
    </a>
</p>

<p align="center">
    <strong>Runtime layers for applications built from <code>yii2-framework/starter</code></strong><br>
    <em>Pick one layer: Apache, nginx or Angie with PHP-FPM, FrankenPHP or Rapira in classic or worker mode, or RoadRunner, each started with Docker Compose</em>
</p>

## How it works

This package is a [`php-forge/scaffold`][scaffold] provider for the runtime of an application built from
[`yii2-framework/starter`][starter]: the server that answers the HTTP requests. It ships its files only through named
layers, and a project takes one layer of the group `runtime`:

| Layer                | What it ships                                        | Needs    |
| -------------------- | ---------------------------------------------------- | -------- |
| `apache`             | Apache with PHP-FPM, run with Docker Compose.        | `docker` |
| `nginx`              | nginx with PHP-FPM, run with Docker Compose.         | `docker` |
| `angie`              | Angie with PHP-FPM, run with Docker Compose.         | `docker` |
| `franken-php`        | FrankenPHP in classic mode, run with Docker Compose. | `docker` |
| `franken-php-worker` | FrankenPHP in worker mode, run with Docker Compose.  | `docker` |
| `rapira`             | Rapira in classic mode, run with Docker Compose.     | `docker` |
| `rapira-worker`      | Rapira in worker mode, run with Docker Compose.      | `docker` |
| `road-runner`        | RoadRunner, run with Docker Compose.                 | `docker` |

and any number of the group `extensions`, the PHP extensions the images do not load, built into the image of the
project: `memcached`, `mongodb`, `soap` and `yaml`; and at most one of the group `debug`: `xdebug-request`, which makes
Xdebug connect to the IDE at every request, without a trigger; and at most one of the group `ide`: `vscode` or
`phpstorm`, which configure the IDE to listen to Xdebug.

The group `ai` holds one layer, `skills`, which needs no runtime layer: it requires the Composer plugin
[`llm/skills`][llm-skills] and [`yii2-extensions/skill`][skill] in `require-dev` and writes a `skills.json` that trusts
the packages of `php-forge`, `ui-awesome`, `yii2-extensions` and `yii2-framework`, so every Composer install and update
synchronizes the agent skills of Yii and of the installed packages into `.agents/skills`, linked from `.claude/skills`.
The installer offers it already selected.

`scaffold.json` declares everything a layer brings, so nothing about it is written anywhere else. Every runtime layer:

- extends the starter, so it is applied after the base application;
- writes the server configuration and a `compose.yaml` that serves the application at `http://localhost:8080`, published
  on the loopback addresses of the host only, with the project mounted in the container, in an image built on a
  published image of [`docker-images`][image] that `APP_IMAGE` can replace: `ghcr.io/yii2-extensions/apache`,
  `ghcr.io/yii2-extensions/frankenphp` for both FrankenPHP layers, `ghcr.io/yii2-extensions/rapira` for both Rapira
  layers, which has PHP 8.4 and newer only, `ghcr.io/yii2-extensions/road-runner`, and `ghcr.io/yii2-extensions/fpm`
  behind the official nginx image under `nginx` and the official Angie image under `angie`;
- builds into that image, with `docker/php/Dockerfile`, the PHP extensions `docker/php/extensions` lists, on the first
  `docker compose up --detach --wait` after the list changes;
- declares a health check that turns the container healthy about a second after the server answers, so
  `docker compose up --detach --wait` returns once the application can be opened;
- runs PHP as the owner of the project: `docker/host-user.php`, which Composer runs after every install and update,
  writes the user and group ids into `.env`, where Compose reads them, and the layer appends `.env` to `.gitignore`;
- lets the debugger, in a project that has [`yii2-extensions/debug`][debug], answer the host:
  `config/extensions/debug-runtime.php` allows loopback and the default gateway of the container network, the address
  Docker forwards the requests from, and nothing wider;
- serves the files under `public/`, sends every other request to the application, refuses hidden files and every other
  PHP file, and adds the `X-Content-Type-Options`, `X-Frame-Options` and `Referrer-Policy` headers. Under `apache` the
  image adds its own rules and headers; under `road-runner` the application answers a refused path with its 404 page,
  and a hidden file is refused by its extension; under the Rapira layers the application answers a refused path too, and
  Rapira adds none of the headers.

The classic layers, `apache`, `nginx`, `angie`, `franken-php` and `rapira`, ship no file of the starter: the application
keeps running the starter's `public/index.php` unchanged, one PHP request per HTTP request, and needs no Composer
package.

The worker layers, `franken-php-worker`, `rapira-worker` and `road-runner`, keep the application in memory and answer
request after request with it, through [`yii2-extensions/psr-bridge`][psr-bridge]. Each one ships its own
`public/index.php` over the starter's, binds the PSR-17 factories in `config/extensions/runtime.php`, an extension point
of the starter, and adds its runtime package and `httpsoft/http-message` to the `require` section of the project, so
`composer update` follows the `add`. `rapira-worker` needs PHP 8.4 or later for Composer, and serves the third mode of
Rapira too: `dispatcher` is a
[value of `RAPIRA_MODE`](https://github.com/yii2-framework/starter-runtime/blob/main/docs/installation.md#dispatcher-mode),
not a layer.

## Quick start

Start from an application created with `yii2-framework/starter` `^0.2`, which requires `php-forge/scaffold` `^0.7.2`,
then add a layer and start it:

```bash
composer require yii2-framework/starter-runtime:^0.2
vendor/bin/scaffold add yii2-framework/starter-runtime --layer=nginx          # shows the plan
vendor/bin/scaffold add yii2-framework/starter-runtime --layer=nginx --yes    # applies it and writes the files
composer update --lock                                                        # writes your ids into .env
docker compose up --detach --wait
```

The application answers at `http://localhost:8080`; its pages need the views of a frontend layer, such as one of
[`starter-frontend`][starter-frontend]. Replace `nginx` with `apache`, `angie`, `franken-php` or `rapira` for another
server, and add `--layer=yaml` and the other extensions you need to the same `add`. A worker layer also needs its
Composer packages before the start, and the same `composer update` writes `.env`:

```bash
vendor/bin/scaffold add yii2-framework/starter-runtime --layer=franken-php-worker --yes    # or rapira-worker, road-runner
composer update
docker compose up --detach --wait
```

The [installation guide](https://github.com/yii2-framework/starter-runtime/blob/main/docs/installation.md) lists the
files of each layer, the Docker versions the health checks need, the published images the layers run, the settings the
layers give them and how to build your own, how to change the port and the user, how the debugger is reached, how to
work with a worker during development, and how to switch to another layer or take it out again;
`vendor/bin/scaffold remove` takes back what `add` wrote into `composer.json`.

## Documentation

- 📚 [Installation Guide](https://github.com/yii2-framework/starter-runtime/blob/main/docs/installation.md)
- 🧪 [Testing Guide](https://github.com/yii2-framework/starter-runtime/blob/main/docs/testing.md)

## AI assistance

AI agents: read the [documentation index](https://yii2-framework.github.io/docs/llms.txt) and fetch the Markdown version
of a page by appending `index.md` to its URL. The
[AI agents guide](https://yii2-framework.github.io/docs/project/ai-agents/) covers skill installation, client setup and
verification.

- 🧭 [`yii2-framework` skill](https://yii2-framework.github.io/docs/guide/skills/yii2-framework/): Yii 22.0 application
  conventions.

The hosted documentation covers Yii 22.0. If it does not match the installed revision or is unavailable, use the
[repository guides](#documentation), the files under `layers/` and the [changelog](CHANGELOG.md).

## Package information

[![PHP](https://img.shields.io/badge/%3E%3D8.3-777BB4.svg?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net/releases/8.3/en.php)
[![Yii 22.0.x](https://img.shields.io/badge/22.0.x-0073AA.svg?style=for-the-badge&logo=yii&logoColor=white)](https://github.com/yiisoft/yii2/tree/22.0)

## Project status

[![PHPStan Level Max](https://img.shields.io/badge/PHPStan-Level%20Max-4F5D95.svg?style=for-the-badge&logo=github&logoColor=white)](https://github.com/yii2-framework/starter-runtime/actions/workflows/static.yml)
[![Quality](https://img.shields.io/github/actions/workflow/status/yii2-framework/starter-runtime/quality.yml?style=for-the-badge&label=Quality&logo=github)](https://github.com/yii2-framework/starter-runtime/actions/workflows/quality.yml)

## Security

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/yii2-framework/starter-runtime/badge?style=for-the-badge)](https://scorecard.dev/viewer/?uri=github.com/yii2-framework/starter-runtime)
[![Zizmor](https://img.shields.io/github/actions/workflow/status/yii2-framework/starter-runtime/security.yml?style=for-the-badge&label=Zizmor&logo=github)](https://github.com/yii2-framework/starter-runtime/actions/workflows/security.yml)

## Built with AI

[![Built with Claude Code](https://img.shields.io/badge/Built%20with-Claude%20Code-D97757.svg?style=for-the-badge&logo=claude&logoColor=white)](https://claude.com/claude-code)
[![Built with Codex](https://img.shields.io/badge/Built%20with-Codex-10A37F.svg?style=for-the-badge&logo=openaigym&logoColor=white)](https://openai.com/codex)
[![Reviewed by CodeRabbit](https://img.shields.io/badge/Reviewed%20by-CodeRabbit-FF570A.svg?style=for-the-badge&logo=coderabbit&logoColor=white)](https://www.coderabbit.ai)

## Our social networks

[![Follow on X](https://img.shields.io/badge/-Follow%20on%20X-1DA1F2.svg?style=for-the-badge&logo=x&logoColor=white&labelColor=000000)](https://x.com/Terabytesoftw)
[![Follow on Facebook](https://img.shields.io/badge/-Follow%20on%20Facebook-1877F2.svg?style=for-the-badge&logo=facebook&logoColor=white&labelColor=000000)](https://www.facebook.com/wilmer.arambula.9)
[![Join our Subreddit](https://img.shields.io/badge/-Join%20our%20Subreddit-FF4500.svg?style=for-the-badge&logo=reddit&logoColor=white&labelColor=000000)](https://www.reddit.com/r/Yii2/)
[![Join on Telegram](https://img.shields.io/badge/-Join%20on%20Telegram-26A5E4.svg?style=for-the-badge&logo=telegram&logoColor=white&labelColor=000000)](https://t.me/yii_framework_in_english)

## License

[![License](https://img.shields.io/badge/License-BSD--3--Clause-brightgreen.svg?style=for-the-badge&logo=opensourceinitiative&logoColor=white&labelColor=555555)](LICENSE)

[debug]: https://github.com/yii2-extensions/debug
[image]: https://github.com/yii2-extensions/docker-images
[llm-skills]: https://packagist.org/packages/llm/skills
[psr-bridge]: https://github.com/yii2-extensions/psr-bridge
[scaffold]: https://github.com/php-forge/scaffold
[skill]: https://packagist.org/packages/yii2-extensions/skill
[starter]: https://github.com/yii2-framework/starter
[starter-frontend]: https://github.com/yii2-framework/starter-frontend
