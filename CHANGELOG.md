# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Conventional Commits](https://www.conventionalcommits.org/en/v1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 0.2.2 Under development

- feat: raise the worker layers to the PSR bridge `0.6`, whose runners describe the worker to the Runtime panel of the debugger.

## 0.2.1 December 26, 2026

- feat: add the `rapira` and `rapira-worker` layers: Rapira in classic or worker mode, run with Docker Compose, on PHP `8.4` and newer.

## 0.2.0 December 25, 2026

- feat: publish the port on both loopback addresses and pass `APP_URL`, by default `http://localhost:<APP_PORT>`, to PHP in every runtime layer.
- feat!: move the layer configuration to `config/extensions`, which needs `yii2-framework/starter` `^0.2`; the debugger is optional.

## 0.1.5 December 20, 2026

- docs: update installation instructions for skills layer and version requirements.
- feat: add the `angie` layer of the group `runtime`: Angie with PHP-FPM, run with Docker Compose.

## 0.1.4 December 20, 2026

- feat: add the `skills` layer of the new group `ai`, which synchronizes agent skills with `llm/skills`.

## 0.1.3 December 19, 2026

- feat: compress what the workers of the `road-runner` layer answer with the `compression` middleware of RoadRunner `3.5`.

## 0.1.2 December 19, 2026

- fix: skip BuildKit's `InvalidDefaultArgInFrom` check in `docker/php/Dockerfile`: its image argument has no default on purpose.

## 0.1.1 December 17, 2026

- fix: write `APP_UID` and `APP_GID` also when the static binary of the installer runs `docker/host-user.php`.

## 0.1.0 December 17, 2026

- feat: initial development release.
