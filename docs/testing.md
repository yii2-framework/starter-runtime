# Testing

This package ships no PHP code: what it distributes is `scaffold.json` and the files under `layers/`. The suite checks
both through the engine that applies them, [`php-forge/scaffold`][scaffold], against the files of
[`yii2-framework/starter`][starter].

## Run the checks

```bash
composer tests          # PHPUnit
composer static         # PHPStan on the tests
composer ecs-check      # coding standard of the tests
composer rector-check   # Rector, without changing files
```

On PHP 8.6 install the development requirements with `composer update --ignore-platform-req=php`.

## How the suite works

- `tests/Support/ScaffoldProject.php` builds a project under `runtime/tests/<name>`. Its `composer.json` allows the
  starter, and its `vendor/composer/installed.php` names the starter Composer installed for this repository and a copy
  of what the package distributes: `composer.json`, `scaffold.json` and `layers/`. The starter is applied first, as in a
  new application.
- Each test then runs the `vendor/bin/scaffold` console application in a child process (`add`, `remove`, `prune`,
  `sync`, `status --format=json`), so the manifest is loaded, resolved and applied as in a real project. `COMPOSER` and
  `COMPOSER_VENDOR_DIR` are left out of the child environment.
- `tests/Provider/LayerProvider.php` holds the expected files of each layer, the same tables as the
  [installation guide](installation.md#layers).
- `php-forge/scaffold` is a development requirement with its Composer plugin disabled in `allow-plugins`: the tests use
  the console application only, and nothing is scaffolded into this repository.

## What is covered

| Tests          | Cover                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| -------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `LayerTest`    | For each layer, `add --layer=<name> --yes` writes exactly the documented files, in mode `replace`, with the bytes of their source; the files of the starter stay synced; `composer.json` records the selection and gains no requirement. For each switch between two layers, the orphans are the files only the old layer ships, `prune --force` deletes them and `compose.yaml` holds the new layer's. An unknown layer, and a project that selects none, are stopped with the list of layers. |
| `ManifestTest` | `scaffold.json` declares only `layers`, the three documented ones, each with its `summary`, `requires-tools` and `extends`; every file under `layers/` is the source of a layer; `composer.json` names the manifest and requires only PHP and the starter.                                                                                                                                                                                                                                      |

## What is not covered

The suite does not start the servers. Each layer is served by hand before a release:

1. Create an application from the starter, require this package and add the layer.
2. Run `./yii migrate`, then `docker compose up --detach --build`.
3. Expect 200 from `/`, `/site/about`, `/site/contact`, `/user/login` and a file under `public/images/`; 404 from Yii
   for a missing path; 403 for `/.env`, `/assets/.gitignore` and `/router.php`; the three security headers on every
   answer; and a login as the seeded administrator.
4. Run `docker compose down --rmi local`.

There is no coverage report and no mutation testing: the package has no PHP code to measure.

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
