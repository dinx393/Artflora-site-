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
    $where = ['lastAt >= NOW() - INTERVAL ' . $days . ' DAY'];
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
    $summary = Db::one('SELECT COUNT(*) AS sessions, COUNT(DISTINCT COALESCE(NULLIF(visitorId, \'\'), sessionId)) AS visitors, SUM(bouquetViews > 0) AS bouquet, SUM(cartAdds > 0) AS added, '
        . 'SUM(cartViews > 0) AS cart, SUM(checkoutStarts > 0) AS checkout, SUM(orderSubmits > 0) AS submitted, '
        . 'SUM(orderNumber IS NOT NULL) AS ordered, SUM(validationErrors > 0) AS errors '
        . 'FROM visitor_journeys WHERE lastAt >= NOW() - INTERVAL ' . $days . ' DAY');

    $popularBouquets = Db::all("SELECT e.bouquetId, e.name, "
        . "SUM(e.type = 'view_bouquet') AS views, "
        . "COUNT(DISTINCT IF(e.type = 'view_bouquet', e.sessionId, NULL)) AS sessions, "
        . "COUNT(DISTINCT IF(e.type = 'view_bouquet', COALESCE(NULLIF(j.visitorId, ''), e.sessionId), NULL)) AS visitors, "
        . "SUM(e.type = 'add_to_cart') AS adds "
        . "FROM visitor_journey_events e JOIN visitor_journeys j ON j.sessionId = e.sessionId "
        . "WHERE e.occurredAt >= NOW() - INTERVAL $days DAY "
        . "AND e.type IN ('view_bouquet', 'add_to_cart') AND e.name <> '' "
        . "GROUP BY e.bouquetId, e.name HAVING views > 0 ORDER BY views DESC, visitors DESC, e.name LIMIT 15");
    $popularPages = Db::all("SELECT e.path, e.name, COUNT(*) AS views, COUNT(DISTINCT e.sessionId) AS sessions, "
        . "COUNT(DISTINCT COALESCE(NULLIF(j.visitorId, ''), e.sessionId)) AS visitors "
        . "FROM visitor_journey_events e JOIN visitor_journeys j ON j.sessionId = e.sessionId "
        . "WHERE e.occurredAt >= NOW() - INTERVAL $days DAY "
        . "AND e.type = 'page' AND e.path <> '' GROUP BY e.path, e.name ORDER BY views DESC, visitors DESC, e.path, e.name LIMIT 20");

    // Отменённые заказы не должны улучшать или ухудшать коммерческую статистику.
    $orderSummary = Db::one("SELECT COUNT(*) AS orders, COALESCE(AVG(totalKop), 0) AS avgCheckKop, "
        . "COALESCE(SUM(totalKop), 0) AS revenueKop, "
        . "SUM(deliveryMethod = 'DELIVERY') AS deliveries, SUM(deliveryMethod = 'PICKUP') AS pickups, "
        . "COALESCE(AVG(IF(deliveryMethod = 'DELIVERY', deliveryKop, NULL)), 0) AS avgDeliveryKop, "
        . "SUM(deliveryMethod = 'DELIVERY' AND deliveryKop = 0) AS freeDeliveries "
        . "FROM orders WHERE status <> 'CANCELLED' AND createdAt >= NOW() - INTERVAL $days DAY") ?: [];
    $deliveryAddresses = Db::all("SELECT address FROM orders WHERE status <> 'CANCELLED' "
        . "AND deliveryMethod = 'DELIVERY' AND address <> '' AND createdAt >= NOW() - INTERVAL $days DAY");
    $districtCounts = [];
    foreach ($deliveryAddresses as $order) {
        $label = analytics_district_label((string) $order['address']);
        if ($label !== '') $districtCounts[$label] = ($districtCounts[$label] ?? 0) + 1;
    }
    arsort($districtCounts);
    $popularDistricts = array_slice($districtCounts, 0, 10, true);

    $hourly = array_fill(0, 24, ['sessions' => 0, 'actions' => 0, 'orders' => 0]);
    foreach (Db::all("SELECT HOUR(startedAt) AS hour, COUNT(*) AS amount FROM visitor_journeys "
        . "WHERE startedAt >= NOW() - INTERVAL $days DAY GROUP BY HOUR(startedAt)") as $point) {
        $hourly[(int) $point['hour']]['sessions'] = (int) $point['amount'];
    }
    foreach (Db::all("SELECT HOUR(occurredAt) AS hour, COUNT(*) AS amount FROM visitor_journey_events "
        . "WHERE occurredAt >= NOW() - INTERVAL $days DAY GROUP BY HOUR(occurredAt)") as $point) {
        $hourly[(int) $point['hour']]['actions'] = (int) $point['amount'];
    }
    foreach (Db::all("SELECT HOUR(createdAt) AS hour, COUNT(*) AS amount FROM orders WHERE status <> 'CANCELLED' "
        . "AND createdAt >= NOW() - INTERVAL $days DAY GROUP BY HOUR(createdAt)") as $point) {
        $hourly[(int) $point['hour']]['orders'] = (int) $point['amount'];
    }
    $peakHour = 0;
    foreach ($hourly as $hour => $point) {
        if ($point['sessions'] > $hourly[$peakHour]['sessions']) $peakHour = $hour;
    }

    $utmRows = Db::all("SELECT utmSource, utmCampaign, utmContent, COUNT(*) AS sessions, "
        . "COUNT(DISTINCT COALESCE(NULLIF(visitorId, ''), sessionId)) AS visitors, "
        . "SUM(bouquetViews > 0) AS bouquet, SUM(cartAdds > 0) AS added, SUM(checkoutStarts > 0) AS checkout, "
        . "SUM(orderNumber IS NOT NULL) AS ordered FROM visitor_journeys "
        . "WHERE lastAt >= NOW() - INTERVAL $days DAY AND (utmSource <> '' OR utmCampaign <> '') "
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
