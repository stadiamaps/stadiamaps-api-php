#!/bin/sh
set -eu

root=$(CDPATH='' cd -- "$(dirname -- "$0")/.." && pwd)
mode=raw
if [ "${1:-}" = "--with-workaround" ]; then
    mode=mapped
    shift
fi
if [ "$#" -eq 0 ]; then
    set -- openapi-generator
fi

command -v php >/dev/null || { echo "PHP 8.1 or newer is required." >&2; exit 2; }
sdk=$(mktemp -d)
trap 'rm -rf "$sdk"' EXIT

version=$("$@" version) || exit 2
printf 'OpenAPI Generator %s (%s)\n' "$version" "$mode"
set -- "$@" generate -i "${OPENAPI_SPEC:-https://api.stadiamaps.com/openapi.yaml}" \
    -g php --strict-spec=true -o "$sdk" \
    -p disallowAdditionalPropertiesIfNotPresent=false \
    -p composerPackageName=stadiamaps/api \
    --global-property apiDocs=false,modelTests=false,modelDocs=false
if [ "$mode" = mapped ]; then
    set -- "$@" --type-mappings speedLimit=mixed --schema-mappings speedLimit=mixed
fi
if ! "$@" > "$sdk/generate.log" 2>&1; then
    cat "$sdk/generate.log" >&2
    exit 2
fi

php "$root/test/Generator/speed-limit.php" "$sdk"
