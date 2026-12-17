<?php

namespace OpenAPI\Client\Test\Unit;

use OpenAPI\Client\Model\Contour;
use OpenAPI\Client\Model\Coordinate;
use OpenAPI\Client\Model\IsochroneRequest;
use OpenAPI\Client\Model\LinearCostFactorsInner;
use OpenAPI\Client\Model\LinearCostFactorsInnerOneOf1Geometry;
use OpenAPI\Client\Model\MapMatch200Response;
use OpenAPI\Client\Model\MatrixResponse;
use OpenAPI\Client\Model\RouteSummary;
use OpenAPI\Client\ObjectSerializer;
use PHPUnit\Framework\TestCase;

final class RoutingModelsTest extends TestCase
{
    public function testReverseIsochroneRequestSerializesReverse(): void
    {
        $request = new IsochroneRequest([
            'locations' => [new Coordinate(['lat' => 59.437, 'lon' => 24.744])],
            'costing' => 'pedestrian',
            'contours' => [new Contour(['time' => 5])],
            'reverse' => true,
        ]);

        $body = json_decode(json_encode($request, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($body['reverse']);
    }

    public function testMatrixResponseDecodesNamedWaypointsAndCost(): void
    {
        $json = file_get_contents(__DIR__ . '/../fixtures/named-matrix.json');
        $data = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        $response = ObjectSerializer::deserialize($data, MatrixResponse::class);

        self::assertSame('from', $response->getSources()[0]->getName());
        self::assertSame('to', $response->getTargets()[0]->getName());
        self::assertSame(202.205, $response->getSourcesToTargets()[0][0]->getCost());
        self::assertEquals($data, json_decode(json_encode($response, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR));
    }

    public function testRouteSummaryPreservesShapeIndexAndFloorLevel(): void
    {
        $data = (object) [
            'time' => 0,
            'length' => 0,
            'min_lat' => 59.437,
            'max_lat' => 59.437,
            'min_lon' => 24.744,
            'max_lon' => 24.744,
            'cost' => 0,
            'has_time_restrictions' => false,
            'has_toll' => false,
            'has_highway' => false,
            'has_ferry' => false,
            'level_changes' => [[0, -0.5]],
        ];
        $summary = ObjectSerializer::deserialize($data, RouteSummary::class);

        self::assertSame($data->level_changes, $summary->getLevelChanges());
        $body = json_decode(json_encode($summary, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($data->level_changes, $body['level_changes']);
    }

    public function testOsrmMapMatchPreservesUnmatchedTracepoints(): void
    {
        $json = file_get_contents(__DIR__ . '/../fixtures/osrm-map-match.json');
        $data = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        $response = ObjectSerializer::deserialize($data, MapMatch200Response::class);

        self::assertSame([24.743996, 59.43701], $response->getTracepoints()[0]->getLocation());
        self::assertNull($response->getTracepoints()[1]);
        self::assertEquals($data, json_decode(json_encode($response, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR));
    }

    public function testMapMatchRequiresExactlyOneCompleteResponseVariant(): void
    {
        $json = file_get_contents(__DIR__ . '/../fixtures/json-map-match.json');
        $jsonResponse = ObjectSerializer::deserialize(json_decode($json, false, 512, JSON_THROW_ON_ERROR), MapMatch200Response::class);
        $osrm = file_get_contents(__DIR__ . '/../fixtures/osrm-map-match.json');
        $osrmResponse = ObjectSerializer::deserialize(json_decode($osrm, false, 512, JSON_THROW_ON_ERROR), MapMatch200Response::class);

        self::assertTrue($jsonResponse->valid());
        self::assertTrue($osrmResponse->valid());
        self::assertFalse((new MapMatch200Response())->valid());
        self::assertFalse((new MapMatch200Response(['code' => 'Ok', 'tracepoints' => []]))->valid());
        self::assertFalse($osrmResponse->setTrip($jsonResponse->getTrip())->valid());
    }

    public function testLinearCostFactorRequiresExactlyOneCompleteShapeVariant(): void
    {
        $shape = ['shape' => 'c|vjpBwbgen@}@wR', 'factor' => 2];
        $feature = [
            'type' => 'Feature',
            'geometry' => new LinearCostFactorsInnerOneOf1Geometry([
                'type' => 'LineString',
                'coordinates' => [[24.744, 59.437], [24.748, 59.438]],
            ]),
        ];

        self::assertTrue((new LinearCostFactorsInner($shape))->valid());
        self::assertTrue((new LinearCostFactorsInner($feature))->valid());
        self::assertFalse((new LinearCostFactorsInner())->valid());
        self::assertFalse((new LinearCostFactorsInner(['type' => 'Feature']))->valid());
        self::assertFalse((new LinearCostFactorsInner($shape + $feature))->valid());
        self::assertFalse((new LinearCostFactorsInner(['factor' => -1] + $shape))->valid());
    }
}
