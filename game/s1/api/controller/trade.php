<?php

if ($data['action'] == "getOfferList") {
    echo json_encode([
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => $engine->market->getOffer($data['params']['villageId'], $data['params']),
    ]);
} elseif ($data['action'] == "createOffer") {
    $maxDuration = isset($data['params']['maximumDuration']) ? ((int) $data['params']['maximumDuration'] * 3600) : 0;
    $engine->market->createOffer($data['params']['villageId'], $data['params']['offeredAmount'], $data['params']['offeredResource'], $data['params']['searchedAmount'], $data['params']['searchedResource'], $data['params']['kingdomOnly'], $maxDuration);

    echo json_encode([
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => [],
        "cache" => [
            $engine->village->get($data['params']['villageId']),
            [
                "name" => "Merchant:{$data['params']['villageId']}",
                "data" => $engine->market->get($data['params']['villageId']),
            ],
            [
                "name" => "Collection:TradeOffer:own:{$data['params']['villageId']}",
                "data" => [
                    "operation" => 1,
                    "cache" => $engine->market->getOffer($data['params']['villageId'], ['own' => true]),
                ]
            ],
            [
                "name" => "Collection:TradeOffer:all:{$data['params']['villageId']}",
                "data" => [
                    "operation" => 1,
                    "cache" => $engine->market->getOffer($data['params']['villageId'], ['own' => false])['data'],
                ]
            ]
        ],
    ]);
} elseif ($data['action'] == "cancelOffer") {
    $wid = $engine->market->cancelOffer($data['params']['offerId']);

    echo json_encode([
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => [],
        "cache" => [
            $engine->village->get($wid),
            [
                "name" => "Merchant:{$wid}",
                "data" => $engine->market->get($wid),
            ],
            [
                "name" => "Collection:TradeOffer:own:{$wid}",
                "data" => [
                    "operation" => 1,
                    "cache" => $engine->market->getOffer($wid, ['own' => true]),
                ]
            ],
            [
                "name" => "Collection:TradeOffer:all:{$wid}",
                "data" => [
                    "operation" => 1,
                    "cache" => $engine->market->getOffer($wid, ['own' => false])['data'],
                ]
            ]
        ],
    ]);
} elseif ($data['action'] == "acceptOffer") {
    $accepted = $engine->market->acceptOffer($data['params']['villageId'], $data['params']['offerId']);

    echo json_encode([
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => [],
        "cache" => $accepted ? [
            $engine->village->get($data['params']['villageId']),
            [
                "name" => "Merchant:{$data['params']['villageId']}",
                "data" => $engine->market->get($data['params']['villageId']),
            ],
            [
                "name" => "Collection:TradeOffer:all:{$data['params']['villageId']}",
                "data" => [
                    "operation" => 1,
                    "cache" => $engine->market->getOffer($data['params']['villageId'], ['own' => false])['data'],
                ]
            ]
        ] : [],
    ]);
} elseif ($data['action'] == "checkTarget") {
    echo json_encode([
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => $engine->market->checkTarget($data['params']['sourceVillageId'], $data['params']['destVillageId']),
    ]);
} elseif ($data['action'] == "sendResources") {
    $unit = $engine->market->send($data['params']['sourceVillageId'],$data['params']['destVillageId'],$data['params']['recurrences'],$data['params']['resources']);

    echo json_encode([
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => [
            'troopId' => $unit,
        ],
        "cache" => [
            $engine->unit->getUnit($unit),
            $engine->village->get($data['params']['sourceVillageId']),
            [
                "name" => "Merchant:{$data['params']['sourceVillageId']}",
                "data" => $engine->market->get($data['params']['sourceVillageId']),
            ],
        ],
    ]);
} elseif ($data['action'] == "createTradeRoute") {
    $routeId = $engine->market->createTradeRoute(
        $data['params']['sourceVillageId'],
        $data['params']['destVillageId'],
        $data['params']['resources'],
        isset($data['params']['times']) ? $data['params']['times'] : 0,
        isset($data['params']['recurrences']) ? $data['params']['recurrences'] : 1,
        isset($data['params']['editId']) ? $data['params']['editId'] : null
    );

    echo json_encode([
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => ["id" => $routeId],
        "cache" => [
            [
                "name" => "Collection:TradeRoute:{$data['params']['sourceVillageId']}",
                "data" => [
                    "operation" => 1,
                    "cache" => $engine->market->getTradeRoutes($data['params']['sourceVillageId']),
                ]
            ]
        ],
    ]);
} elseif ($data['action'] == "changeTradeRouteStatus") {
    $wid = $engine->session->data->village;
    $engine->market->changeTradeRouteStatus($data['params']['id'], $data['params']['status'], $wid);
    echo json_encode([
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => [],
        "cache" => [
            [
                "name" => "Collection:TradeRoute:{$wid}",
                "data" => [
                    "operation" => 1,
                    "cache" => $engine->market->getTradeRoutes($wid),
                ]
            ]
        ],
    ]);
} elseif ($data['action'] == "deleteTradeRoute") {
    $wid = $engine->session->data->village;
    $engine->market->deleteTradeRoute($data['params']['id'], $wid);
    echo json_encode([
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => [],
        "cache" => [
            [
                "name" => "Collection:TradeRoute:{$wid}",
                "data" => [
                    "operation" => 1,
                    "cache" => $engine->market->getTradeRoutes($wid),
                ]
            ]
        ],
    ]);
}