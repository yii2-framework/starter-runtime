# Testing

This package ships no library code: what it distributes is `scaffold.json` and the files under `layers/`, among them the
entry scripts and configuration files of the worker layers. The suite checks them through the engine that applies them,
[`php-forge/scaffold`][scaffold], against the files of [`yii2-framework/starter`][starter].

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
- `php-forge/scaffold` is a development requirement with its Composer plugin disabled in `allow-plugins`: the tests use
  the console application only, and nothing is scaffolded into this repository.
- The PHP files of the layers are linted by the PHP that runs the suite, analysed by PHPStan and checked by ECS and
  Rector. PHPStan ignores only the missing files the entry scripts require, `vendor/autoload.php` and `config/web.php`
  of the project they are copied to.

## What is covered

| Tests          | Cover                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| -------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `LayerTest`    | For each layer, `add --layer=<name> --yes` writes exactly the documented files, in mode `replace`, with the bytes of their source; the files of the starter stay synced; `composer.json` records the selection and gains exactly the documented requirements, none for a classic layer. For each switch between two layers, the orphans are the files only the old layer ships, `prune --force` deletes them, the files of the new layer are in place and `public/index.php` is the one of the new layer or of the starter. Removing a worker layer gives `public/index.php` back to the starter and leaves the requirements in `composer.json`, named by `remove`. An edited `public/index.php` is kept as a `conflict` until `reapply --force`. An unknown layer, and a project that selects none, are stopped with the list of layers. |
| `ManifestTest` | `scaffold.json` declares only `layers`, the five documented ones, each with its `summary`, `requires-tools` and `extends`; every file under `layers/` is the source of a layer; every PHP file under `layers/` has a valid syntax; `composer.json` names the manifest, requires only PHP and the starter, and develops against the constraints the layers contribute.                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |

## What is not covered

The suite does not start the servers. Each layer is served by hand before a release:

1. Create an application from the starter, require this package and add the layer; after a worker layer, run
   `composer update`.
2. Run `./yii migrate`, then `docker compose up --detach --build`.
3. Expect 200 from `/`, `/site/about`, `/site/contact`, `/user/login` and a file under `public/images/`; 404 from Yii
   for a missing path; 403 for `/.env`, `/assets/.gitignore` and `/router.php` (404 from Yii under `road-runner`); the
   three security headers on every answer; and a login as the seeded administrator.
4. Under a worker layer, serve one worker (`num 1` in the `worker` block of the `Caddyfile`, or
   `rr serve -o http.pool.num_workers=1`) and interleave requests of the administrator and of a guest: the guest never
   sees the pages or the flash messages of the administrator, the contact form posts, and memory stays bounded over a
   few hundred requests. A changed class is served once the workers restart.
5. Run `docker compose down --rmi local`.

There is no coverage report and no mutation testing: the package has no library code to measure.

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
