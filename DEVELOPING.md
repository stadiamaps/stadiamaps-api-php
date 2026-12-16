# Development Guide

## OpenAPI Code Generation

Run generation from the SDK root.
Set `OPENAPI_SPEC` to point ath the spec you're building for.
Both generation and the regression check default to the published spec.

```shell
openapi-generator generate -i "${OPENAPI_SPEC:-https://api.stadiamaps.com/openapi.yaml}" \
  -g php --strict-spec=true -o . \
  -p disallowAdditionalPropertiesIfNotPresent=false \
  -p composerPackageName=stadiamaps/api \
  --type-mappings speedLimit=mixed \
  --schema-mappings speedLimit=mixed \
  --global-property apiDocs=false,modelTests=false,modelDocs=false

php test/Generator/speed-limit.php .
```

### Speed-limit workaround

`TraceEdge::getSpeedLimit()` (trace attributes) and
`LocateEdgeInfo::getSpeedLimit()` (nearest roads) should return an integer or
the string `"unlimited"` when the field is present. Omitted limits should
return `null` and stay omitted on serialization. Nearest roads uses integer
`0` for an unknown limit.

The OpenAPI `speedLimit` schema is a named `oneOf` of integer and string enum.
The legacy `php` generator points both models' runtime type tables at an empty
`SpeedLimit` class. `ObjectSerializer::deserialize()` then replaces both
scalar values with an empty model, and JSON serialization emits
`"speed_limit": {}`. Upstream lists `oneOf` and unions as unsupported in this
generator. Issue #2011 tracks a related `oneOf` type-table problem for object
references. No upstream report specific to this scalar union was found.
[PHP generator feature support](https://openapi-generator.tech/docs/generators/php/#schema-support-feature)
· [OpenAPI Generator issue #2011](https://github.com/OpenAPITools/openapi-generator/issues/2011)

`--type-mappings speedLimit=mixed` makes the serializer preserve the input
scalar. `--schema-mappings speedLimit=mixed` suppresses the empty class. The
schema mapping alone leaves a reference to that class in both models. If
the class is absent, deserializing a present limit fails with a class-not-found
error. If regenerating over older output containing an unused `lib/Model/SpeedLimit.php`,
remove the stale generated file.

### When to remove the workaround

Before regenerating the SDK or upgrading the generator, download the CLI JAR
for the latest stable release. Run the check on that version and the spec you
plan to ship. Use the same local spec snapshot for both runs when recording a result.
It generates into a temporary directory and runs the same model-level regression
test as above using PHP 8.1 or newer. It needs neither Composer nor an API key.
[Latest stable release](https://github.com/OpenAPITools/openapi-generator/releases/latest)

```shell
sh scripts/check-php-speed-limit.sh java -jar /path/to/openapi-generator-cli.jar
sh scripts/check-php-speed-limit.sh --with-workaround java -jar /path/to/openapi-generator-cli.jar
```

The first command runs without either mapping. Exit status `0` means all
seven round trips passed. Remove both mappings from generation and the check
script, regenerate, and run the test on the generated SDK. Exit status `1`
reports the failing cases. Run the second command to verify the workaround
against the same version and spec. Exit status `2` indicates a setup or
generation problem, including a spec missing one of the affected models or
fields. Record the version and results here when rechecking.

On 2026-12-16, raw generation failed all five present-value cases and passed
both omission cases on 7.21.0 and [7.28.0](https://github.com/OpenAPITools/openapi-generator/releases/tag/v7.28.0),
the latest stable release at the time. Both versions passed all seven cases
with the mappings and the published Stadia Maps spec.

## Tests

Integration tests require a Stadia Maps API key.
They are run automatically by CI.

```bash
export STADIA_API_KEY=YOUR-API-KEY
composer install
vendor/bin/phpunit
```

## Release

Create a GitHub release with an appropriate semantic version, and the rest is automatic!
