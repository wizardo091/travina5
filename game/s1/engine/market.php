<?php

class Market {

    private function getOwner($wid) {
        global $engine;
        return $engine->account->getByVillage($wid);
    }

    private function getCarryByTribe($tribe) {
        if ($tribe == 1) {
            return 500;
        } elseif ($tribe == 2) {
            return 750;
        }
        return 1000;
    }

    private function getSpeedByTribe($tribe) {
        if ($tribe == 1) {
            return 16;
        } elseif ($tribe == 2) {
            return 24;
        }
        return 12;
    }

    private function getResourceColumn($resType) {
        if ($resType == 1) {
            return 'wood';
        } elseif ($resType == 2) {
            return 'clay';
        } elseif ($resType == 3) {
            return 'iron';
        } elseif ($resType == 4) {
            return 'crop';
        }
        return null;
    }

    private function getVillageResources($wid) {
        global $engine;
        $engine->auto->procRes($wid);
        return query("SELECT `wood`,`clay`,`iron`,`crop` FROM `{$engine->server->prefix}village` WHERE `wid`=?", [$wid])->fetch(PDO::FETCH_ASSOC);
    }

    private function getInOffers($wid) {
        global $engine;
        $row = query("SELECT COALESCE(SUM(`merchant`),0) AS total FROM `{$engine->server->prefix}market` WHERE `wid`=?", [$wid])->fetch(PDO::FETCH_ASSOC);
        return (int) $row['total'];
    }

    private function getInTransport($wid) {
        global $engine;
        $row = query("SELECT COUNT(*) AS total FROM `{$engine->server->prefix}troop_move` WHERE (`from`=? OR `to`=?) AND `merchant`>0 AND (`type`=7 OR `type`=33)", [$wid, $wid])->fetch(PDO::FETCH_ASSOC);
        return (int) $row['total'];
    }

    private function hasEnoughResource($wid, $type, $amount) {
        $column = $this->getResourceColumn($type);
        if ($column === null || $amount < 0) {
            return false;
        }
        $res = $this->getVillageResources($wid);
        return isset($res[$column]) && (int) $res[$column] >= (int) $amount;
    }

    private function assertTradeRouteTable() {
        global $engine;
        query("CREATE TABLE IF NOT EXISTS `{$engine->server->prefix}trade_route` (
            `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
            `wid` varchar(255) NOT NULL,
            `dest` varchar(255) NOT NULL,
            `resources` text NOT NULL,
            `times` int(11) unsigned NOT NULL DEFAULT '0',
            `lastExecuted` int(11) unsigned NOT NULL DEFAULT '0',
            `nextExecution` int(11) unsigned NOT NULL DEFAULT '0',
            `merchant` tinyint(2) unsigned NOT NULL DEFAULT '0',
            `duration` int(11) unsigned NOT NULL DEFAULT '0',
            `recurrences` tinyint(2) unsigned NOT NULL DEFAULT '1',
            `status` tinyint(1) unsigned NOT NULL DEFAULT '1',
            PRIMARY KEY (`id`),
            KEY `wid` (`wid`)
        ) ENGINE=MyISAM DEFAULT CHARSET=utf8;");
    }

    private function getNextExecution($times, $fromTs = null) {
        if ($fromTs === null) {
            $fromTs = time();
        }
        if ((int) $times === 0) {
            return 0;
        }
        for ($i = 1; $i <= 48; $i++) {
            $ts = strtotime("+{$i} hour", $fromTs);
            $hour = (int) date('G', $ts);
            if (($times & (1 << $hour)) > 0) {
                return $ts;
            }
        }
        return 0;
    }

    private function canSeeOffer($offer, $viewerKingdom, $ownerKingdom) {
        if ((int) $offer['kingdom'] === 0) {
            return true;
        }
        if ($viewerKingdom <= 0 || $ownerKingdom <= 0) {
            return false;
        }
        return (int) $offer['kingdom'] === (int) $viewerKingdom && (int) $ownerKingdom === (int) $viewerKingdom;
    }

    public function get($wid = null) {
        $owner = $this->getOwner($wid);
        $max = (int) $this->getBuildingMerchantCount($wid);
        $inOffers = $this->getInOffers($wid);
        $inTransport = $this->getInTransport($wid);

        $r = [
            "villageId" => $wid,
            "speed" => $this->getSpeedByTribe((int) $owner['tribe']),
            "max" => $max,
            "inTransport" => $inTransport,
            "inOffers" => $inOffers,
            "carry" => $this->getCarryByTribe((int) $owner['tribe']),
        ];
        return $r;
    }

    private function getBuildingMerchantCount($wid) {
        global $engine;
        return max(0, (int) $engine->building->getTypeLevel($wid, 17));
    }

    public function getOffer($wid, $option = ["own" => false, "search" => 0, "offer" => 0, "rate" => 0, "start" => 0, "count" => 8]) {
        global $engine;
        $option['own'] = isset($option['own']) ? $option['own'] : false;
        $option['search'] = isset($option['search']) ? (int) $option['search'] : 0;
        $option['offer'] = isset($option['offer']) ? (int) $option['offer'] : 0;
        $option['rate'] = isset($option['rate']) ? (int) $option['rate'] : 0;
        $option['start'] = isset($option['start']) ? (int) $option['start'] : 0;
        $option['count'] = isset($option['count']) ? (int) $option['count'] : 8;
        if ($option['count'] <= 0) {
            $option['count'] = 8;
        }
        if ($option['start'] < 0) {
            $option['start'] = 0;
        }

        $viewer = $this->getOwner($wid);
        $viewerKingdom = isset($viewer['kingdom']) ? (int) $viewer['kingdom'] : 0;
        $r = [];
        $allOffers = $option['own']
            ? query("SELECT * FROM `{$engine->server->prefix}market` WHERE `wid`=? ORDER BY `id` DESC", [$wid])->fetchAll(PDO::FETCH_ASSOC)
            : query("SELECT * FROM `{$engine->server->prefix}market` WHERE `wid`<>? ORDER BY `id` DESC", [$wid])->fetchAll(PDO::FETCH_ASSOC);

        $filtered = [];
        foreach ($allOffers as $offer) {
            $owner = $this->getOwner($offer['wid']);
            $ownerKingdom = isset($owner['kingdom']) ? (int) $owner['kingdom'] : 0;
            if (!$option['own'] && !$this->canSeeOffer($offer, $viewerKingdom, $ownerKingdom)) {
                continue;
            }
            if ($option['search'] > 0 && (int) $offer['wtype'] !== $option['search']) {
                continue;
            }
            if ($option['offer'] > 0 && (int) $offer['gtype'] !== $option['offer']) {
                continue;
            }
            if ((int) $offer['wamt'] <= 0 || (int) $offer['gamt'] <= 0) {
                continue;
            }
            $offerRate = ((float) $offer['wamt']) / ((float) $offer['gamt']);
            if ($option['rate'] === 1 && $offerRate > 1) {
                continue;
            }
            if ($option['rate'] === 2 && abs($offerRate - 1) > 0.00001) {
                continue;
            }
            if ($option['rate'] === 3 && $offerRate < 1) {
                continue;
            }
            $filtered[] = $offer;
        }

        $offer_count = count($filtered);
        $offers = array_slice($filtered, $option['start'], $option['count']);

        foreach ($offers as $offer) {
            $owner = $this->getOwner($offer['wid']);
            $duration = $engine->world->getDuration($this->getSpeedByTribe((int) $owner['tribe']), $wid, $offer['wid']);
            if ($option['own']) {
                array_push($r, [
                    "name" => "TradeOffer:{$offer['id']}",
                    "data" => [
                        "offerId" => $offer['id'],
                        "villageId" => $offer['wid'],
                        "playerId" => $owner['uid'],
                        "playerName" => $owner['username'],
                        "offeredAmount" => $offer['gamt'],
                        "offeredResource" => $offer['gtype'],
                        "searchedAmount" => $offer['wamt'],
                        "searchedResource" => $offer['wtype'],
                        "duration" => $duration,
                        "maximumDuration" => round(((int) $offer['maxtime']) / 3600),
                        "limitDuration" => $offer['maxtime'] == 0 ? false : true,
                        "blockedMerchants" => (string) ((int) $offer['merchant']),
                        "kingdomId" => $offer['kingdom'],
                        "limitKingdom" => $offer['kingdom'] == 0 ? false : true,
                    ]
                ]);
            } else {
                array_push($r, [
                    "offerId" => $offer['id'],
                    "villageId" => $offer['wid'],
                    "playerId" => $owner['uid'],
                    "playerName" => $owner['username'],
                    "offeredAmount" => $offer['gamt'],
                    "offeredResource" => $offer['gtype'],
                    "searchedAmount" => $offer['wamt'],
                    "searchedResource" => $offer['wtype'],
                    "duration" => $duration,
                    "maximumDuration" => round(((int) $offer['maxtime']) / 3600),
                    "limitDuration" => $offer['maxtime'] == 0 ? false : true,
                    "blockedMerchants" => (string) ((int) $offer['merchant']),
                    "kingdomId" => $offer['kingdom'],
                    "limitKingdom" => $offer['kingdom'] == 0 ? false : true,
                ]);
            }
        }

        if ($option['own']) {
            return $r;
        } else {
            return [
                "countEntries" => $offer_count,
                "data" => $r,
            ];
        }
    }

    public function createOffer($wid, $offerAmount = 1, $offerType = 1, $searchAmount = 1, $searchType = 2, $onlyKingdom = false, $maxtime = 0) {
        global $engine;
        $offerAmount = (int) $offerAmount;
        $searchAmount = (int) $searchAmount;
        $offerType = (int) $offerType;
        $searchType = (int) $searchType;
        $maxtime = (int) $maxtime;

        if ($offerAmount <= 0 || $searchAmount <= 0 || $offerType < 1 || $offerType > 4 || $searchType < 1 || $searchType > 4 || $offerType === $searchType) {
            return false;
        }

        $owner = $this->getOwner($wid);
        $market = $this->get($wid);
        $needMerchants = (int) ceil($offerAmount / max(1, (int) $market['carry']));
        $freeMerchants = max(0, (int) $market['max'] - (int) $market['inOffers'] - (int) $market['inTransport']);

        if ($needMerchants <= 0 || $needMerchants > $freeMerchants || !$this->hasEnoughResource($wid, $offerType, $offerAmount)) {
            return false;
        }

        $column = $this->getResourceColumn($offerType);
        query("UPDATE `{$engine->server->prefix}village` SET `{$column}`=`{$column}`-? WHERE `wid`=?", [$offerAmount, $wid]);
        $kingdom = 0;
        if ($onlyKingdom && isset($owner['kingdom']) && (int) $owner['kingdom'] > 0) {
            $kingdom = (int) $owner['kingdom'];
        }
        query("INSERT INTO `{$engine->server->prefix}market` (`wid`,`gtype`,`gamt`,`wtype`,`wamt`,`maxtime`,`kingdom`,`merchant`) VALUES (?,?,?,?,?,?,?,?);", [$wid, $offerType, $offerAmount, $searchType, $searchAmount, $maxtime, $kingdom, $needMerchants]);
        return true;
    }

    public function cancelOffer($id) {
        global $engine;
        $offer = query("SELECT * FROM `{$engine->server->prefix}market` WHERE `id`=?", [$id])->fetch(PDO::FETCH_ASSOC);
        $engine->auto->procRes($offer['wid']);
        if ($offer['gtype'] == 1)
            query("UPDATE `{$engine->server->prefix}village` SET `wood`=`wood`+? WHERE `wid`=?", [$offer['gamt'], $offer['wid']]);
        elseif ($offer['gtype'] == 2)
            query("UPDATE `{$engine->server->prefix}village` SET `clay`=`clay`+? WHERE `wid`=?", [$offer['gamt'], $offer['wid']]);
        elseif ($offer['gtype'] == 3)
            query("UPDATE `{$engine->server->prefix}village` SET `iron`=`iron`+? WHERE `wid`=?", [$offer['gamt'], $offer['wid']]);
        elseif ($offer['gtype'] == 4)
            query("UPDATE `{$engine->server->prefix}village` SET `crop`=`crop`+? WHERE `wid`=?", [$offer['gamt'], $offer['wid']]);
        query("DELETE FROM `{$engine->server->prefix}market` WHERE `id`=?", [$id]);
        return $offer['wid'];
    }

    public function acceptOffer($wid, $id) {
        global $engine;
        $offer = query("SELECT * FROM `{$engine->server->prefix}market` WHERE `id`=?", [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$offer || (int) $offer['wid'] === (int) $wid) {
            return false;
        }

        $seller = $this->getOwner($offer['wid']);
        $buyer = $this->getOwner($wid);
        $buyerKingdom = isset($buyer['kingdom']) ? (int) $buyer['kingdom'] : 0;
        $sellerKingdom = isset($seller['kingdom']) ? (int) $seller['kingdom'] : 0;
        if (!$this->canSeeOffer($offer, $buyerKingdom, $sellerKingdom)) {
            return false;
        }

        $buyerMarket = $this->get($wid);
        $sellerMarket = $this->get($offer['wid']);
        $merchantNeed = max(1, (int) $offer['merchant']);
        $buyerFree = max(0, (int) $buyerMarket['max'] - (int) $buyerMarket['inOffers'] - (int) $buyerMarket['inTransport']);
        $sellerFree = max(0, (int) $sellerMarket['max'] - (int) $sellerMarket['inOffers'] - (int) $sellerMarket['inTransport']);
        if ($buyerFree < $merchantNeed || $sellerFree < $merchantNeed) {
            return false;
        }

        if (!$this->hasEnoughResource($wid, (int) $offer['wtype'], (int) $offer['wamt'])) {
            return false;
        }

        $buyCol = $this->getResourceColumn((int) $offer['wtype']);
        query("UPDATE `{$engine->server->prefix}village` SET `{$buyCol}`=`{$buyCol}`-? WHERE `wid`=?", [(int) $offer['wamt'], $wid]);

        $buyerRes = [0, 0, 0, 0, 0];
        $buyerRes[(int) $offer['wtype']] = (int) $offer['wamt'];
        $sellerRes = [0, 0, 0, 0, 0];
        $sellerRes[(int) $offer['gtype']] = (int) $offer['gamt'];
        $this->insertTradeMove($wid, $offer['wid'], $buyerRes, $merchantNeed);
        $this->insertTradeMove($offer['wid'], $wid, $sellerRes, $merchantNeed);

        query("DELETE FROM `{$engine->server->prefix}market` WHERE `id`=?", [$id]);
        return [
            "sellerVillageId" => $offer['wid'],
            "buyerVillageId" => $wid
        ];
    }

    private function insertTradeMove($from, $to, $res, $merchantCount = 1) {
        global $engine;
        $tid = $engine->unit->createUnit($from, [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0, 7 => 0, 8 => 0, 9 => 0, 10 => 0, 11 => 0]);
        $owner = $this->getOwner($from);
        $duration = $engine->world->getDuration($this->getSpeedByTribe((int) $owner['tribe']), $from, $to);
        $start = time();
        $end = $start + $duration;
        $p = $engine->account->getByVillage($from, 'uid');
        $params = [$from, $p, $to, 7, 0, 0, $start, $end, $tid, max(1, (int) $merchantCount), json_encode($res)];
        query("INSERT INTO `" . $engine->server->prefix . "troop_move` (`from`,`owner`,`to`,`type`,`spy`,`redeployHero`,`start`,`end`,`unit`,`merchant`,`data`) VALUES (?,?,?,?,?,?,?,?,?,?,?);", $params);
        return $tid;
    }

    public function checkTarget($from, $to) {
        global $engine;

        $target = $engine->account->getByVillage($to);
        $owner = $engine->account->getByVillage($from);
        $duration = $engine->world->getDuration(($owner['tribe'] == 1) ? 16 : (($owner['tribe'] == 2) ? 24 : 12), $from, $to);
        $village = $engine->village->get($to, false);
        return [
            "playerId" => $target['uid'],
            "villageId" => $village['villageId'],
            "villageName" => $village['name'],
            "mayCreateRoute" => true,
            "duration" => $duration
        ];
    }

    public function send($from, $to, $recurrences, $res) {
        global $engine;
        $merchant = max(1, (int) ceil(((int) $res[1] + (int) $res[2] + (int) $res[3] + (int) $res[4]) / max(1, (int) $this->get($from)['carry'])));
        $tid = $this->insertTradeMove($from, $to, $res, $merchant);

        // Decrease resources from village
        $engine->auto->procRes($from);
        query("UPDATE `" . $engine->server->prefix . "village` SET `wood`=`wood`-?,`clay`=`clay`-?,`iron`=`iron`-?,`crop`=`crop`-? WHERE `wid`=?", array($res[1], $res[2], $res[3], $res[4], $from));
        $engine->auto->emitCache($p, $engine->village->get($from));

        // Send data to source
        $us = $engine->account->getByVillage($from, 'uid');
        $engine->auto->emitCache($us, $engine->move->get($from));

        //Send data to target
        $ut = $engine->account->getByVillage($to, 'uid');
        $engine->auto->emitCache($ut, $engine->move->get($to));

        //Send flash notification
        $engine->auto->emitEvent($us, array(
            "name" => "flashNotification",
            "data" => "50",
        ));

        return $tid;
    }

    public function getTradeRoutes($wid) {
        global $engine;
        $this->assertTradeRouteTable();
        $rows = query("SELECT * FROM `{$engine->server->prefix}trade_route` WHERE `wid`=? ORDER BY `id` DESC", [$wid])->fetchAll(PDO::FETCH_ASSOC);
        $r = [];
        foreach ($rows as $row) {
            $r[] = [
                "name" => "TradeRoute:" . $row['id'],
                "data" => [
                    "id" => (int) $row['id'],
                    "villageId" => (int) $row['wid'],
                    "destVillageId" => (int) $row['dest'],
                    "resources" => json_decode($row['resources'], true),
                    "times" => (int) $row['times'],
                    "lastExecuted" => (int) $row['lastExecuted'],
                    "nextExecution" => (int) $row['nextExecution'],
                    "merchants" => (int) $row['merchant'],
                    "duration" => (int) $row['duration'],
                    "recurrences" => (int) $row['recurrences'],
                    "status" => (int) $row['status'],
                ]
            ];
        }
        return $r;
    }

    public function createTradeRoute($wid, $dest, $resources, $times = 0, $recurrences = 1, $editId = null) {
        global $engine;
        $this->assertTradeRouteTable();
        if (!is_array($resources) || (int) $dest <= 0 || (int) $wid <= 0) {
            return false;
        }
        $sum = ((int) $resources[1]) + ((int) $resources[2]) + ((int) $resources[3]) + ((int) $resources[4]);
        if ($sum <= 0) {
            return false;
        }
        $carry = max(1, (int) $this->get($wid)['carry']);
        $merchant = (int) ceil($sum / $carry);
        $owner = $this->getOwner($wid);
        $duration = $engine->world->getDuration($this->getSpeedByTribe((int) $owner['tribe']), $wid, $dest);
        $times = (int) $times;
        $recurrences = max(1, (int) $recurrences);
        $nextExecution = $this->getNextExecution($times, time());

        if ($editId !== null && $editId !== "") {
            query("UPDATE `{$engine->server->prefix}trade_route` SET `dest`=?,`resources`=?,`times`=?,`merchant`=?,`duration`=?,`recurrences`=?,`nextExecution`=? WHERE `id`=? AND `wid`=?", [$dest, json_encode([1 => (int) $resources[1], 2 => (int) $resources[2], 3 => (int) $resources[3], 4 => (int) $resources[4]]), $times, $merchant, $duration, $recurrences, $nextExecution, (int) $editId, $wid]);
            return (int) $editId;
        }

        query("INSERT INTO `{$engine->server->prefix}trade_route` (`wid`,`dest`,`resources`,`times`,`lastExecuted`,`nextExecution`,`merchant`,`duration`,`recurrences`,`status`) VALUES (?,?,?,?,?,?,?,?,?,?)", [$wid, $dest, json_encode([1 => (int) $resources[1], 2 => (int) $resources[2], 3 => (int) $resources[3], 4 => (int) $resources[4]]), $times, 0, $nextExecution, $merchant, $duration, $recurrences, 1]);
        return (int) $engine->sql->lastInsertId();
    }

    public function changeTradeRouteStatus($id, $status, $wid) {
        global $engine;
        $this->assertTradeRouteTable();
        $status = ((int) $status) > 0 ? 1 : 0;
        query("UPDATE `{$engine->server->prefix}trade_route` SET `status`=? WHERE `id`=? AND `wid`=?", [$status, (int) $id, (int) $wid]);
    }

    public function deleteTradeRoute($id, $wid) {
        global $engine;
        $this->assertTradeRouteTable();
        query("DELETE FROM `{$engine->server->prefix}trade_route` WHERE `id`=? AND `wid`=?", [(int) $id, (int) $wid]);
    }

}
