# Development Guide

## OpenAPI client generation

Run generation from the SDK root.
Set `OPENAPI_SPEC` to the spec you're building for.
Both generation and the regression check default to the published spec.

```shell
openapi-generator generate -i "${OPENAPI_SPEC:-https://api.stadiamaps.com/openapi.yaml}" \
  -g php --strict-spec=true -o . \
  -p disallowAdditionalPropertiesIfNotPresent=false \
  -p composerPackageName=stadiamaps/api \
  --type-mappings speedLimit=mixed \
  --schema-mappings speedLimit=mixed \
  --global-property apiDocs=false,modelTests=false,modelDocs=false
```

Run these checks on fresh output before editing the generated models.
Install dependencies with `composer install` if needed. Neither check
requires an API key.

```shell
php test/Generator/speed-limit.php .
vendor/bin/phpunit --testsuite unit
```

If a check fails, compare the failure with the [current workarounds](#current-workarounds).
Apply only the fixes still needed for this spec and generator version,
then rerun both checks. Investigate any remaining failures before shipping.

### Current workarounds

#### Scalar speed limits

The `php` generator emits an empty `SpeedLimit` class for the scalar
`oneOf` referenced by `TraceEdge` and `LocateEdgeInfo`. Both models
deserialize `"speed_limit":80` and `"speed_limit":"unlimited"` as empty
objects and serialize them as `"speed_limit":{}`. The same happens to
`"speed_limit":0` in nearest roads, where zero means the limit is unknown.
Upstream lists `oneOf` as unsupported. Issue #2011 covers a related type-table
problem for object references. The scalar case has no known dedicated report.
[PHP generator feature support](https://openapi-generator.tech/docs/generators/php/#schema-support-feature) · [OpenAPI Generator #2011](https://github.com/OpenAPITools/openapi-generator/issues/2011)

`--type-mappings speedLimit=mixed` preserves the scalar.
`--schema-mappings speedLimit=mixed` suppresses the empty class.
The schema mapping alone leaves a dangling class reference. Remove any stale
`lib/Model/SpeedLimit.php` left by an earlier regeneration.

The [model-level regression test](test/Generator/speed-limit.php) checks each
scalar and omission on both models using minimal JSON fixtures. Nearest-roads
fixtures include the required `way_id` and encoded `shape` fields.

**Removal criteria.** Remove both mappings and the check script's
`--with-workaround` option once a clean generation with the stock `php`
generator passes all seven cases against the spec being shipped. Both
models must return and reserialize the original scalar with its JSON type
intact. Omitted limits must return `null` and stay omitted. Keep the
regression test and rerun it on the regenerated SDK.

#### Object union validation

OpenAPI Generator 7.28.0 combines the fields of object `oneOf` variants into
one PHP model and requires the fields of every variant in `valid()`.
For example, it reports a missing `trip` for an OSRM map match with
`code`, `tracepoints`, and `matchings`. It also requires `type` and
`geometry` when a linear cost factor supplies an encoded `shape`.
[PHP generator feature support](https://openapi-generator.tech/docs/generators/php/#schema-support-feature)

If the [routing model tests](test/Unit/RoutingModelsTest.php) fail because
the generator requires every variant, replace the unconditional required-field
checks in `listInvalidProperties()` with a check for exactly one complete
variant. A variant is complete when all its required fields are non-null.
Empty arrays count as present.

| Model | First variant | Second variant |
| --- | --- | --- |
| `MapMatch200Response` | `trip` | `code`, `tracepoints`, and `matchings` |
| `LinearCostFactorsInner` | `shape` | `type` and `geometry` |

Use `isset()` on each group of container entries. Report a validation error
if both groups are complete or neither is complete. Preserve the generated
enum and range checks, including the lower bound on `factor`.

**Removal criteria.** Retire this workaround when fresh generator output
passes both object union tests without edits. Keep the tests to catch
regressions.

### Upgrading the generator

Before regenerating the SDK or upgrading the generator, use the CLI JAR
from the latest stable release. The check generates into a temporary
directory and runs the regression test with PHP 8.1 or newer. It needs
neither Composer nor an API key. [Latest stable release](https://github.com/OpenAPITools/openapi-generator/releases/latest)

```sh
sh scripts/check-php-speed-limit.sh java -jar /path/to/openapi-generator-cli.jar
sh scripts/check-php-speed-limit.sh --with-workaround java -jar /path/to/openapi-generator-cli.jar
```

The first command tests clean output without the mappings. Exit status `0`
meets the test criteria for removal. Exit status `1` reports failing cases.
Use the second command to verify the workaround with the same CLI JAR and
local `OPENAPI_SPEC` snapshot. Exit status `2` indicates a setup or generation
problem. Record the version and results here when rechecking.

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
