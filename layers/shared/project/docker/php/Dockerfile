# check=skip=InvalidDefaultArgInFrom

# The image of the layer, with the PHP extensions `extensions` lists compiled in by `install-extensions` of the image.
# `compose.yaml` always passes APP_IMAGE; it has no default here on purpose, so the build check above is skipped.
ARG APP_IMAGE
FROM ${APP_IMAGE}

COPY extensions /tmp/extensions

# comments and blank lines are skipped; with no entry the image stays as it is.
USER root
RUN set -eu; \
    list="$(grep -v -e '^[[:space:]]*#' -e '^[[:space:]]*$' /tmp/extensions || true)"; \
    if [ -n "$list" ]; then install-extensions $list; fi; \
    rm -f /tmp/extensions
USER www-data
