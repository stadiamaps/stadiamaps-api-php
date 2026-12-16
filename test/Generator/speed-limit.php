<?php

use OpenAPI\Client\Model\LocateEdgeInfo;
use OpenAPI\Client\Model\TraceEdge;
use OpenAPI\Client\ObjectSerializer;

if ($argc !== 2 || !is_file($argv[1] . '/lib/ObjectSerializer.php')) {
    fwrite(STDERR, "Usage: php test/Generator/speed-limit.php GENERATED_SDK\n");
    exit(2);
}

$lib = $argv[1] . '/lib';
spl_autoload_register(static function (string $class) use ($lib): void {
    $prefix = 'OpenAPI\\Client\\';
    if (str_starts_with($class, $prefix)) {
        $file = $lib . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

$cases = [
    TraceEdge::class => [
        ['{"speed_limit":80}', 80],
        ['{"speed_limit":"unlimited"}', 'unlimited'],
        ['{}', null],
    ],
    LocateEdgeInfo::class => [
        ['{"way_id":1,"shape":"??","speed_limit":80}', 80],
        ['{"way_id":1,"shape":"??","speed_limit":"unlimited"}', 'unlimited'],
        ['{"way_id":1,"shape":"??"}', null],
        ['{"way_id":1,"shape":"??","speed_limit":0}', 0],
    ],
];
$failed = false;
foreach ($cases as $model => $fixtures) {
    if (!class_exists($model) || !array_key_exists('speed_limit', $model::openAPITypes())) {
        fwrite(STDERR, "Generated SDK is missing the speed_limit property on $model\n");
        exit(2);
    }

    foreach ($fixtures as [$json, $limit]) {
        $label = $model . ' / ' . $json;
        try {
            $edge = ObjectSerializer::deserialize(json_decode($json, false, 512, JSON_THROW_ON_ERROR), $model);
            $actual = $edge->getSpeedLimit();
            $encoded = json_decode(json_encode($edge, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);
            $hasLimit = property_exists($encoded, 'speed_limit');
            if ($actual !== $limit
                || $hasLimit !== ($limit !== null)
                || ($encoded->speed_limit ?? null) !== $limit
            ) {
                throw new RuntimeException('Getter returned ' . get_debug_type($actual)
                    . ' and serialized speed_limit as '
                    . ($hasLimit ? json_encode($encoded->speed_limit) : 'omitted'));
            }

            fwrite(STDOUT, "PASS $label\n");
        } catch (Throwable $error) {
            fwrite(STDERR, "FAIL $label: {$error->getMessage()}\n");
            $failed = true;
        }
    }
}

exit($failed ? 1 : 0);
