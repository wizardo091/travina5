<?php

$offers = $engine->market->getOffer($action[3], ['own' => ($action[2] == 'own')]);
if ($action[2] == 'own') {
    $cache = $offers;
} else {
    $cache = $offers['data'];
}

$r = [
    "name" => "Collection:TradeOffer:{$action[2]}:{$action[3]}",
    "data" => [
        "operation" => 1,
        "cache" => $cache,
    ]
];
