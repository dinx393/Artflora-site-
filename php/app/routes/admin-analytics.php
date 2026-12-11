<?php
// Собственная анонимная воронка: видны и оформившие заказ, и ушедшие на любом этапе.
function journey_stage(array $row): string
{
    if (!empty($row['orderNumber'])) return 'order';
    if ((int) $row['orderSubmits'] > 0) return 'submit';
    if ((int) $row['checkoutStarts'] > 0) return 'checkout';
    if ((int) $row['cartViews'] > 0) return 'cart';
    if ((int) $row['cartAdds'] > 0) return 'add';
    if ((int) $row['bouquetViews'] > 0) return 'bouquet';
    return 'browse';
}

function journey_stage_label(string $stage): string
{
    return [
        'order' => 'Заказ оформлен', 'submit' => 'Отправлял заказ', 'checkout' => 'Начал оформление',
        'cart' => 'Открыл корзину', 'add' => 'Добавил в корзину', 'bouquet' => 'Смотрел букеты', 'browse' => 'Смотрел сайт',
    ][$stage] ?? 'Смотрел сайт';
}

// В заказе район хранится перед двоеточием в строке адреса. Полный адрес в аналитику
// не передаём и не показываем: для сводки достаточно обезличенного названия района.
function analytics_district_label(string $address): string
{
    $colon = mb_strpos($address, ':');
    if ($colon === false) return '';
    $label = trim(mb_substr($address, 0, $colon));
    return mb_strlen($label) <= 100 ? $label : '';
}

Http::get('/admin/analytics', function () {
    Auth::requireAdmin('orders');
    $days = in_array((int) ($_GET['days'] ?? 7), [1, 7, 30, 60], true) ? (int) $_GET['days'] : 7;
    $stage = is_string($_GET['stage'] ?? null) ? $_GET['stage'] : '';
    // «Сегодня» совпадает с календарным днём Метрики. Остальные периоды включают
    // сегодняшний день и N-1 предыдущих календарных дней.
    $from = $days === 1 ? 'CURDATE()' : 'DATE_SUB(CURDATE(), INTERVAL ' . ($days - 1) . ' DAY)';
    $journeyPeriod = "lastAt >= $from";
    $eventPeriod = "e.occurredAt >= $from";
    $quality = "isInternal = 0 AND isRobot = 0 AND visitorId <> '' AND isEngaged = 1";
    $joinedQuality = "j.isInternal = 0 AND j.isRobot = 0 AND j.visitorId <> '' AND j.isEngaged = 1";
    $where = [$journeyPeriod, $quality];
    $params = [];
    $stageSql = [
        'order' => 'orderNumber IS NOT NULL',
        'submit' => 'orderNumber IS NULL AND orderSubmits > 0',
        'checkout' => 'orderNumber IS NULL AND orderSubmits = 0 AND checkoutStarts > 0',
        'cart' => 'orderNumber IS NULL AND checkoutStarts = 0 AND cartViews > 0',
        'add' => 'orderNumber IS NULL AND cartViews = 0 AND cartAdds > 0',
        'bouquet' => 'orderNumber IS NULL AND cartAdds = 0 AND bouquetViews > 0',
        'browse' => 'orderNumber IS NULL AND bouquetViews = 0',
    ];
    if (isset($stageSql[$stage])) $where[] = $stageSql[$stage];
    $sqlWhere = implode(' AND ', $where);
    $qualitySummary = Db::one("SELECT COUNT(*) AS rawSessions, "
        . "SUM(isInternal = 1) AS internalSessions, SUM(isInternal = 0 AND isRobot = 1) AS robotSessions, "
        . "SUM(isInternal = 0 AND isRobot = 0 AND visitorId = '') AS unidentifiedSessions, "
        . "SUM(isInternal = 0 AND isRobot = 0 AND visitorId <> '' AND isEngaged = 0) AS unengagedSessions "
        . "FROM visitor_journeys WHERE $journeyPeriod") ?: [];
    $summary = Db::one("SELECT COUNT(*) AS sessions, COUNT(DISTINCT visitorId) AS visitors, "
        . "SUM(bouquetViews > 0) AS bouquet, SUM(cartAdds > 0) AS added, SUM(cartViews > 0) AS cart, "
        . "SUM(checkoutStarts > 0) AS checkout, SUM(orderSubmits > 0) AS submitted, "
        . "SUM(orderNumber IS NOT NULL) AS ordered, SUM(validationErrors > 0) AS errors "
        . "FROM visitor_journeys WHERE $journeyPeriod AND $quality") ?: [];
    $summary = array_merge($qualitySummary, $summary);

    // Воронка — по уникальным анонимным браузерам, а не по вкладкам.
    $visitorStages = Db::one("SELECT COUNT(*) AS visitors, SUM(bouquet) AS bouquet, SUM(added) AS added, "
        . "SUM(cart) AS cart, SUM(checkout) AS checkout, SUM(submitted) AS submitted, SUM(ordered) AS ordered "
        . "FROM (SELECT j.visitorId, MAX(e.type = 'view_bouquet') AS bouquet, MAX(e.type = 'add_to_cart') AS added, "
        . "MAX(e.type = 'cart_view') AS cart, MAX(e.type = 'checkout_start') AS checkout, "
        . "MAX(e.type = 'order_submit') AS submitted, MAX(e.type = 'order_success') AS ordered "
        . "FROM visitor_journeys j LEFT JOIN visitor_journey_events e ON e.sessionId = j.sessionId AND e.occurredAt >= $from "
        . "WHERE j.lastAt >= $from AND j.isInternal = 0 AND j.isRobot = 0 AND j.visitorId <> '' AND j.isEngaged = 1 "
        . "GROUP BY j.visitorId) people") ?: [];
    foreach (['visitors', 'bouquet', 'added', 'cart', 'checkout', 'submitted', 'ordered'] as $key) {
        $summary[$key] = (int) ($visitorStages[$key] ?? 0);
    }

    $popularBouquets = Db::all("SELECT e.bouquetId, e.name, "
        . "SUM(e.type = 'view_bouquet') AS views, "
        . "COUNT(DISTINCT IF(e.type = 'view_bouquet', e.sessionId, NULL)) AS sessions, "
        . "COUNT(DISTINCT IF(e.type = 'view_bouquet', j.visitorId, NULL)) AS visitors, "
        . "SUM(e.type = 'add_to_cart') AS adds "
        . "FROM visitor_journey_events e JOIN visitor_journeys j ON j.sessionId = e.sessionId "
        . "WHERE $eventPeriod AND $joinedQuality "
        . "AND e.type IN ('view_bouquet', 'add_to_cart') AND e.name <> '' "
        . "GROUP BY e.bouquetId, e.name HAVING views > 0 ORDER BY views DESC, visitors DESC, e.name LIMIT 15");
    $popularPages = Db::all("SELECT e.path, e.name, COUNT(*) AS views, COUNT(DISTINCT e.sessionId) AS sessions, "
        . "COUNT(DISTINCT j.visitorId) AS visitors "
        . "FROM visitor_journey_events e JOIN visitor_journeys j ON j.sessionId = e.sessionId "
        . "WHERE $eventPeriod AND $joinedQuality "
        . "AND e.type = 'page' AND e.path <> '' GROUP BY e.path, e.name ORDER BY views DESC, visitors DESC, e.path, e.name LIMIT 20");

    // Отменённые заказы не должны улучшать или ухудшать коммерческую статистику.
    $orderSummary = Db::one("SELECT COUNT(*) AS orders, COALESCE(AVG(totalKop), 0) AS avgCheckKop, "
        . "COALESCE(SUM(totalKop), 0) AS revenueKop, "
        . "SUM(deliveryMethod = 'DELIVERY') AS deliveries, SUM(deliveryMethod = 'PICKUP') AS pickups, "
        . "COALESCE(AVG(IF(deliveryMethod = 'DELIVERY', deliveryKop, NULL)), 0) AS avgDeliveryKop, "
        . "SUM(deliveryMethod = 'DELIVERY' AND deliveryKop = 0) AS freeDeliveries "
        . "FROM orders WHERE status <> 'CANCELLED' AND createdAt >= $from") ?: [];
    $deliveryAddresses = Db::all("SELECT address FROM orders WHERE status <> 'CANCELLED' "
        . "AND deliveryMethod = 'DELIVERY' AND address <> '' AND createdAt >= $from");
    $districtCounts = [];
    foreach ($deliveryAddresses as $order) {
        $label = analytics_district_label((string) $order['address']);
        if ($label !== '') $districtCounts[$label] = ($districtCounts[$label] ?? 0) + 1;
    }
    arsort($districtCounts);
    $popularDistricts = array_slice($districtCounts, 0, 10, true);

    $hourly = array_fill(0, 24, ['sessions' => 0, 'actions' => 0, 'orders' => 0]);
    foreach (Db::all("SELECT HOUR(startedAt) AS hour, COUNT(*) AS amount FROM visitor_journeys "
        . "WHERE startedAt >= $from AND $quality GROUP BY HOUR(startedAt)") as $point) {
        $hourly[(int) $point['hour']]['sessions'] = (int) $point['amount'];
    }
    foreach (Db::all("SELECT HOUR(e.occurredAt) AS hour, COUNT(*) AS amount FROM visitor_journey_events e "
        . "JOIN visitor_journeys j ON j.sessionId = e.sessionId WHERE $eventPeriod AND $joinedQuality GROUP BY HOUR(e.occurredAt)") as $point) {
        $hourly[(int) $point['hour']]['actions'] = (int) $point['amount'];
    }
    foreach (Db::all("SELECT HOUR(createdAt) AS hour, COUNT(*) AS amount FROM orders WHERE status <> 'CANCELLED' "
        . "AND createdAt >= $from GROUP BY HOUR(createdAt)") as $point) {
        $hourly[(int) $point['hour']]['orders'] = (int) $point['amount'];
    }
    $peakHour = 0;
    foreach ($hourly as $hour => $point) {
        if ($point['sessions'] > $hourly[$peakHour]['sessions']) $peakHour = $hour;
    }

    $utmRows = Db::all("SELECT utmSource, utmCampaign, utmContent, COUNT(*) AS sessions, "
        . "COUNT(DISTINCT visitorId) AS visitors, "
        . "SUM(bouquetViews > 0) AS bouquet, SUM(cartAdds > 0) AS added, SUM(checkoutStarts > 0) AS checkout, "
        . "SUM(orderNumber IS NOT NULL) AS ordered FROM visitor_journeys "
        . "WHERE $journeyPeriod AND $quality AND (utmSource <> '' OR utmCampaign <> '') "
        . "GROUP BY utmSource, utmCampaign, utmContent ORDER BY sessions DESC, ordered DESC LIMIT 50");
    $rows = Db::all("SELECT v.*, o.id AS orderId FROM visitor_journeys v LEFT JOIN orders o ON o.number = v.orderNumber "
        . "WHERE $sqlWhere ORDER BY v.lastAt DESC LIMIT 200", $params);
    $sessionIds = array_column($rows, 'sessionId');
    $bouquets = [];
    if ($sessionIds) {
        $events = Db::all('SELECT sessionId, name FROM visitor_journey_events WHERE sessionId ' . Db::in($sessionIds)
            . " AND type IN ('view_bouquet','add_to_cart') AND name <> '' ORDER BY occurredAt", $sessionIds);
        foreach ($events as $event) {
            $list = $bouquets[$event['sessionId']] ?? [];
            if (!in_array($event['name'], $list, true)) $list[] = $event['name'];
            $bouquets[$event['sessionId']] = array_slice($list, -4);
        }
    }
    foreach ($rows as &$row) {
        $row['stage'] = journey_stage($row);
        $row['bouquets'] = $bouquets[$row['sessionId']] ?? [];
    }
    unset($row);
    return admin_page('analytics', [
        'title' => 'Поведение покупателей', 'days' => $days, 'stage' => $stage,
        'summary' => $summary ?: [], 'rows' => $rows, 'popularBouquets' => $popularBouquets,
        'popularPages' => $popularPages,
        'orderSummary' => $orderSummary, 'popularDistricts' => $popularDistricts,
        'hourly' => $hourly, 'peakHour' => $peakHour, 'utmRows' => $utmRows,
    ]);
});

Http::get('/admin/analytics/{sessionId}', function (string $sessionId) {
    Auth::requireAdmin('orders');
    if (!preg_match('/^[0-9a-f-]{36}$/i', $sessionId)) Http::abort(404);
    $journey = Db::one('SELECT v.*, o.id AS orderId FROM visitor_journeys v LEFT JOIN orders o ON o.number = v.orderNumber '
        . 'WHERE v.sessionId = ?', [$sessionId]) ?? Http::abort(404);
    $events = Db::all('SELECT * FROM visitor_journey_events WHERE sessionId = ? ORDER BY occurredAt, id', [$sessionId]);
    return admin_page('analytics-session', [
        'title' => 'Путь посетителя', 'journey' => $journey, 'events' => $events,
        'stage' => journey_stage($journey),
    ]);
});
