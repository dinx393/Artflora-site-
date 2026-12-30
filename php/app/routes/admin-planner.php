<?php

function planner_uuid(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

function planner_money(?int $kop): string
{
    return $kop === null ? '' : rtrim(rtrim(number_format($kop / 100, 2, '.', ''), '0'), '.');
}

function planner_date(?string $ymd): string
{
    if (!$ymd || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd)) return 'Дата не указана';
    return date('d.m.Y', strtotime($ymd));
}

function planner_back_url(): string
{
    $back = Http::str('back', 1000);
    return preg_match('#^/admin/planner(?:\?|$)#', $back) ? $back : (Planner::isShop() ? '/admin/planner?view=all' : '/admin/planner?view=today');
}

function planner_post_data(): array
{
    $date = Http::str('executionDate', 10);
    if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = '';
    $shop = Http::str('shop', 40);
    if ($shop !== '' && !Planner::validShop($shop)) $shop = '';
    $method = Http::str('deliveryMethod', 20);
    if (!in_array($method, ['DELIVERY', 'PICKUP'], true)) $method = null;
    $total = str_replace(',', '.', Http::str('total', 30));
    $totalKop = $total !== '' && preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $total) ? (int) round((float) $total * 100) : null;
    $prepayment = str_replace(',', '.', Http::str('prepayment', 30));
    $prepaymentKop = $prepayment !== '' && preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $prepayment) ? (int) round((float) $prepayment * 100) : null;
    $deliveryPrice = str_replace(',', '.', Http::str('deliveryPrice', 30));
    $deliveryKop = $deliveryPrice !== '' && preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $deliveryPrice) ? (int) round((float) $deliveryPrice * 100) : null;
    if (($total !== '' && $totalKop === null) || ($prepayment !== '' && $prepaymentKop === null)) {
        Http::abort(400, 'Проверьте сумму сборки и предоплату.');
    }
    if ($method === 'PICKUP') {
        if ($totalKop === null) Http::abort(400, 'Укажите сумму, на которую собираем букет.');
        $deliveryKop = null;
    }
    $photos = Db::fromJson(Http::str('photos', 10000), []);
    if (!is_array($photos)) $photos = [];
    $photos = array_values(array_slice(array_unique(array_filter($photos, function ($photo) {
        return is_string($photo) && str_starts_with($photo, '/uploads/') && Uploads::safeName(substr($photo, 9)) !== null;
    })), 0, 10));
    return [
        'executionDate' => $date ?: null,
        'executionTime' => Http::str('executionTime', 40),
        'shop' => $shop,
        'deliveryMethod' => $method,
        'items' => Http::str('items', 10000),
        'customerName' => Http::str('customerName', 100),
        'customerPhone' => Http::str('customerPhone', 40),
        'recipientName' => Http::str('recipientName', 100),
        'recipientPhone' => Http::str('recipientPhone', 40),
        'address' => Http::str('address', 400),
        'totalKop' => $totalKop,
        'prepaymentKop' => $prepaymentKop,
        'deliveryKop' => $deliveryKop,
        'paid' => isset($_POST['paid']) ? 1 : 0,
        'cardText' => Http::str('cardText', 3000),
        'comment' => Http::str('comment', 5000),
        'sourceText' => Http::str('sourceText', 30000),
        'source' => Http::str('source', 100),
        'courier' => Http::str('courier', 100),
        'photo' => (string) ($photos[0] ?? ''),
        'photos' => Db::json($photos),
    ];
}

function planner_ready_photo_target(): array
{
    $type = strtoupper(Http::str('type', 10));
    $id = (int) Http::str('id');
    if (!in_array($type, ['SITE', 'MANUAL'], true) || $id < 1) Http::abort(400);
    $order = Planner::get($type, $id) ?? Http::abort(404); // Проверяет и доступ филиала.
    return [$type, $id, $order];
}

function planner_changed(array $old, array $new, array $labels): array
{
    $out = [];
    foreach ($labels as $key => $label) {
        $before = $old[$key] ?? null;
        $after = $new[$key] ?? null;
        if ((string) $before !== (string) $after) $out[$label] = ['before' => $before, 'after' => $after];
    }
    return $out;
}

Http::get('/admin/planner', function () {
    Auth::requireAdmin('planner');
    $today = new DateTimeImmutable('today', new DateTimeZone('Europe/Minsk'));
    $view = in_array($_GET['view'] ?? '', ['calendar', 'today', 'tomorrow', 'all', 'clarify', 'table'], true) ? $_GET['view'] : (Planner::isShop() ? 'all' : 'calendar');
    if ($view === 'table' && Planner::isShop()) Http::abort(403);
    $monthRaw = is_string($_GET['month'] ?? null) && preg_match('/^\d{4}-\d{2}$/', $_GET['month']) ? $_GET['month'] : $today->format('Y-m');
    $month = DateTimeImmutable::createFromFormat('!Y-m', $monthRaw, new DateTimeZone('Europe/Minsk')) ?: $today->modify('first day of this month');
    $date = is_string($_GET['date'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date']) ? $_GET['date'] : '';
    $shop = Http::str('shop', 40);
    if (Planner::shopScope() !== '') $shop = Planner::shopScope();
    if ($shop !== '' && !Planner::validShop($shop)) $shop = '';
    $status = array_key_exists($_GET['status'] ?? '', Planner::STATUS) ? $_GET['status'] : '';
    $method = in_array($_GET['method'] ?? '', ['DELIVERY', 'PICKUP'], true) ? $_GET['method'] : '';

    $tableFrom = is_string($_GET['from'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from']) ? $_GET['from'] : $today->format('Y-m-d');
    $tableTo = is_string($_GET['to'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to']) ? $_GET['to'] : $today->modify('+1 year')->format('Y-m-d');
    if ($tableFrom > $tableTo) [$tableFrom, $tableTo] = [$tableTo, $tableFrom];

    if ($view === 'today') $from = $to = $today->format('Y-m-d');
    elseif ($view === 'tomorrow') $from = $to = $today->modify('+1 day')->format('Y-m-d');
    elseif ($view === 'all') { $from = $today->format('Y-m-d'); $to = $today->modify('+1 year')->format('Y-m-d'); }
    elseif ($view === 'table') { $from = $tableFrom; $to = $tableTo; }
    elseif ($view === 'clarify') { $from = $to = null; }
    else {
        $from = $month->format('Y-m-01');
        $to = $month->modify('last day of this month')->format('Y-m-d');
        if ($date !== '') $from = $to = $date;
    }
    $cards = Planner::cards($from, $to, $shop, $status, $method, $view === 'clarify');
    $counts = [];
    if ($view === 'calendar' && $date === '') {
        foreach ($cards as $card) if ($card['status'] !== 'CANCELLED') $counts[$card['date']] = ($counts[$card['date']] ?? 0) + 1;
    }
    return admin_page('planner', [
        'title' => 'Планировщик', 'view' => $view, 'cards' => $cards, 'counts' => $counts, 'month' => $month,
        'selectedDate' => $date, 'shop' => $shop, 'status' => $status, 'method' => $method,
        'shops' => Settings::get('delivery')['shops'], 'today' => $today, 'canEdit' => Planner::canCreate(),
        'tableFrom' => $tableFrom, 'tableTo' => $tableTo,
        'scripts' => admin_scripts('planner-status.js'),
    ]);
});

Http::get('/admin/planner/new', function () {
    Auth::requireAdmin('planner');
    if (!Planner::canCreate()) Http::abort(403);
    $mode = in_array($_GET['mode'] ?? '', ['text', 'manual'], true) ? $_GET['mode'] : '';
    $draft = [
        'executionDate' => '', 'executionTime' => '', 'shop' => Planner::shopScope(), 'deliveryMethod' => '', 'items' => '',
        'customerName' => '', 'customerPhone' => '', 'recipientName' => '', 'recipientPhone' => '', 'address' => '',
        'total' => '', 'deliveryPrice' => '', 'prepayment' => '', 'paid' => false, 'cardText' => '', 'comment' => '', 'sourceText' => '',
        'source' => Planner::isShop() ? 'Заказ магазина' : '', 'courier' => '', 'photo' => '', 'photos' => [], 'readyPhoto' => '', 'unclear' => [],
    ];
    return admin_page('planner-edit', [
        'title' => 'Новый заказ', 'mode' => $mode, 'draft' => $draft, 'saveKey' => planner_uuid(),
        'shops' => Settings::get('delivery')['shops'], 'isNew' => true, 'type' => 'MANUAL', 'id' => 0,
        'history' => [], 'autoPhoto' => '', 'canEdit' => true,
        'scripts' => admin_scripts('planner-status.js', 'admin-planner.js'),
    ]);
});

Http::post('/admin/planner/parse', function () {
    Auth::requireAdmin('planner');
    if (!Planner::canCreate()) Http::abort(403);
    Auth::checkCsrf();
    $body = Http::jsonBody();
    $text = is_array($body) && is_string($body['text'] ?? null) ? mb_substr(trim($body['text']), 0, 30000) : '';
    if ($text === '') Http::json(['ok' => false, 'error' => 'Вставьте текст заказа.']);
    Http::json(['ok' => true, 'data' => Planner::parseText($text)]);
});

Http::post('/admin/planner/manual/save', function () {
    Auth::requireAdmin('planner');
    $id = (int) Http::str('id');
    if ($id > 0 && !Planner::canEdit()) Http::abort(403);
    Auth::checkCsrf();
    $data = planner_post_data();
    $data['pickupPayableKop'] = $data['deliveryMethod'] === 'PICKUP' && $data['totalKop'] !== null
        ? Planner::pickupPayable($data['totalKop']) : null;
    if (Planner::isShop()) {
        $data['shop'] = Planner::shopScope();
        $data['source'] = 'Заказ магазина';
        if ($data['shop'] === '') Http::abort(403);
        if (!$data['executionDate']) Http::abort(400, 'Магазину нужно указать дату исполнения заказа.');
        if ($data['deliveryMethod'] === 'DELIVERY' && $data['totalKop'] === null) Http::abort(400, 'Для доставки укажите сумму букета.');
    }
    if ($data['deliveryMethod'] === 'DELIVERY' && $data['totalKop'] !== null && $data['totalKop'] < 17000 && $data['deliveryKop'] === null) {
        Http::abort(400, 'Для букета дешевле 170 BYN укажите стоимость доставки.');
    }
    $saveKey = Http::str('saveKey', 36);
    if ($id === 0) {
        if (!preg_match('/^[0-9a-f-]{36}$/', $saveKey)) $saveKey = planner_uuid();
        if ($existing = Db::one('SELECT id FROM planner_orders WHERE saveKey = ?', [$saveKey])) Http::redirect('/admin/planner/manual/' . $existing['id']);
        $data['saveKey'] = $saveKey;
        $data['createdByUserId'] = Auth::user()['id'] ?? null;
        if (Planner::isShop()) {
            $data['shopAcceptedAt'] = date('Y-m-d H:i:s');
            $data['shopAcceptedByUserId'] = Auth::user()['id'] ?? null;
        }
        $data['unclear'] = Db::json(array_values(array_filter([
            !$data['executionDate'] ? 'executionDate' : null,
            !$data['shop'] ? 'shop' : null,
        ])));
        try {
            $id = Db::insert('planner_orders', $data);
        } catch (Throwable $e) {
            // Двойной тап на телефоне может отправить две одинаковые формы почти одновременно.
            // Уникальный saveKey оставляет один заказ; второй запрос открывает уже созданный.
            $existing = Db::one('SELECT id FROM planner_orders WHERE saveKey = ?', [$saveKey]);
            if (!$existing) throw $e;
            Http::redirect('/admin/planner/manual/' . $existing['id']);
        }
        Db::exec('UPDATE planner_orders SET number = 30000 + id WHERE id = ?', [$id]);
        Planner::history('MANUAL', $id, 'created', 'Заказ создан');
    } else {
        $old = Db::one('SELECT * FROM planner_orders WHERE id = ?', [$id]) ?? Http::abort(404);
        if ($data['deliveryMethod'] === 'PICKUP' && $old['deliveryMethod'] === 'PICKUP'
            && $data['totalKop'] === (int) $old['totalKop'] && $old['pickupPayableKop'] !== null) {
            $data['pickupPayableKop'] = $old['pickupPayableKop'];
        }
        if ($old['shop'] !== $data['shop']) {
            $data['shopAcceptedAt'] = null;
            $data['shopAcceptedByUserId'] = null;
        }
        $changes = planner_changed($old, $data, [
            'executionDate' => 'Дата', 'executionTime' => 'Время', 'shop' => 'Филиал', 'deliveryMethod' => 'Получение',
            'items' => 'Что собрать', 'address' => 'Адрес', 'photos' => 'Фото', 'totalKop' => 'Сумма букета', 'pickupPayableKop' => 'После скидки',
            'deliveryKop' => 'Стоимость доставки', 'prepaymentKop' => 'Предоплата', 'comment' => 'Комментарий',
            'source' => 'Источник заказа', 'courier' => 'Курьер / логист',
        ]);
        if ($changes) {
            $data['changedAt'] = date('Y-m-d H:i:s');
            $data['changedByUserId'] = Auth::user()['id'] ?? null;
        }
        $data['unclear'] = Db::json(array_values(array_filter([!$data['executionDate'] ? 'executionDate' : null, !$data['shop'] ? 'shop' : null])));
        Db::update('planner_orders', $id, $data);
        if ($changes) Planner::history('MANUAL', $id, 'changed', 'Условия заказа изменены', $changes);
    }
    Http::redirect('/admin/planner/manual/' . $id);
});

Http::get('/admin/planner/manual/{id}', function (string $id) {
    Auth::requireAdmin('planner');
    if (!ctype_digit($id)) Http::abort(404);
    $order = Planner::get('MANUAL', (int) $id) ?? Http::abort(404);
    $r = $order['row'];
    $draft = array_merge($r, ['total' => planner_money($r['totalKop']), 'prepayment' => planner_money($r['prepaymentKop'] ?? null), 'deliveryPrice' => planner_money($r['deliveryKop'] ?? null), 'photos' => Planner::referencePhotos($r, 'MANUAL'), 'unclear' => Db::fromJson($r['unclear'] ?? null, [])]);
    // В первых локальных черновиках пустой состав сохранялся служебной фразой.
    // Теперь это обычный стандартный заказ, поэтому показываем поле пустым.
    if ($draft['items'] === 'Что собрать — уточнить') $draft['items'] = '';
    return admin_page('planner-edit', [
        'title' => 'Заказ ' . $order['card']['number'], 'mode' => 'manual', 'draft' => $draft, 'saveKey' => $r['saveKey'],
        'shops' => Settings::get('delivery')['shops'], 'isNew' => false, 'type' => 'MANUAL', 'id' => (int) $id,
        'history' => Planner::historyRows('MANUAL', (int) $id), 'autoPhoto' => '', 'canEdit' => Planner::canEdit(),
        'card' => $order['card'], 'scripts' => admin_scripts('planner-status.js', 'admin-planner.js'), 'backUrl' => planner_back_url(),
    ]);
});

Http::get('/admin/planner/site/{id}', function (string $id) {
    Auth::requireAdmin('planner');
    if (!ctype_digit($id)) Http::abort(404);
    $order = Planner::get('SITE', (int) $id) ?? Http::abort(404);
    $r = $order['row'];
    $draft = [
        'executionDate' => $r['deliveryDate'], 'executionTime' => $r['deliverySlot'], 'shop' => $r['shop'],
        'deliveryMethod' => $r['deliveryMethod'], 'items' => $order['card']['items'], 'customerName' => $r['customerName'],
        'customerPhone' => $r['customerPhone'], 'recipientName' => $r['recipientName'], 'recipientPhone' => $r['recipientPhone'],
        'address' => $r['address'], 'total' => planner_money((int) $r['itemsKop']), 'deliveryPrice' => planner_money((int) $r['deliveryKop']), 'prepayment' => planner_money($r['prepaymentKop'] ?? null), 'paid' => (bool) $r['paid'],
        'cardText' => $r['cardText'], 'comment' => $r['comment'], 'sourceText' => '', 'photo' => $r['plannerPhoto'], 'photos' => Planner::referencePhotos($r, 'SITE'),
        'source' => $r['plannerSource'] ?? '', 'courier' => $r['plannerCourier'] ?? '',
        'readyPhoto' => $r['plannerReadyPhoto'] ?? '', 'unclear' => [],
    ];
    return admin_page('planner-edit', [
        'title' => 'Заказ № ' . $r['number'], 'mode' => 'manual', 'draft' => $draft, 'saveKey' => '',
        'shops' => Settings::get('delivery')['shops'], 'isNew' => false, 'type' => 'SITE', 'id' => (int) $id,
        'history' => Planner::historyRows('SITE', (int) $id), 'autoPhoto' => Planner::siteProductPhoto((int) $id),
        'canEdit' => Planner::canEdit(), 'card' => $order['card'], 'scripts' => admin_scripts('planner-status.js', 'admin-planner.js'), 'backUrl' => planner_back_url(),
    ]);
});

Http::post('/admin/planner/site/save', function () {
    Auth::requireAdmin('planner');
    if (!Planner::canEdit()) Http::abort(403);
    Auth::checkCsrf();
    $id = (int) Http::str('id');
    $old = Db::one('SELECT * FROM orders WHERE id = ?', [$id]) ?? Http::abort(404);
    $data = planner_post_data();
    if ($data['deliveryMethod'] === 'DELIVERY' && $data['totalKop'] !== null && $data['totalKop'] < 17000 && $data['deliveryKop'] === null) {
        Http::abort(400, 'Для букета дешевле 170 BYN укажите стоимость доставки.');
    }
    $new = [
        'deliveryDate' => $data['executionDate'] ?: $old['deliveryDate'],
        'deliverySlot' => $data['executionTime'],
        'shop' => $data['shop'],
        'plannerShopAssigned' => $data['shop'] !== '' ? 1 : 0,
        'deliveryMethod' => $data['deliveryMethod'] ?: $old['deliveryMethod'],
        'plannerItems' => $data['items'],
        'plannerPhoto' => $data['photo'],
        'plannerPhotos' => $data['photos'],
        'plannerSource' => $data['source'], 'plannerCourier' => $data['courier'],
        'customerName' => $data['customerName'], 'customerPhone' => $data['customerPhone'],
        'recipientName' => $data['recipientName'], 'recipientPhone' => $data['recipientPhone'], 'address' => $data['address'],
        'paid' => $data['paid'], 'prepaymentKop' => $data['prepaymentKop'], 'cardText' => $data['cardText'], 'comment' => $data['comment'],
    ];
    $pickup = $new['deliveryMethod'] === 'PICKUP';
    if ($data['totalKop'] !== null || $new['deliveryMethod'] !== $old['deliveryMethod']) {
        $new['itemsKop'] = $data['totalKop'] ?? (int) $old['itemsKop'];
        $new['deliveryKop'] = $pickup ? 0 : ($data['deliveryKop'] ?? 0);
        $unchanged = $old['deliveryMethod'] === $new['deliveryMethod'] && (int) $old['itemsKop'] === $new['itemsKop'];
        $new['discountKop'] = $unchanged ? (int) $old['discountKop']
            : ($pickup ? Delivery::pickupDiscountKop($new['itemsKop'], Settings::get('delivery')) : 0);
        $new['totalKop'] = max(0, $new['itemsKop'] - $new['discountKop']) + $new['deliveryKop'];
    }
    if ($old['shop'] !== $new['shop']) {
        $new['shopAcceptedAt'] = null;
        $new['shopAcceptedByUserId'] = null;
    }
    $changes = planner_changed($old, $new, [
        'deliveryDate' => 'Дата', 'deliverySlot' => 'Время', 'shop' => 'Филиал', 'deliveryMethod' => 'Получение',
        'plannerItems' => 'Что собрать', 'address' => 'Адрес', 'plannerPhotos' => 'Фото', 'itemsKop' => 'Сумма букета',
        'deliveryKop' => 'Стоимость доставки', 'prepaymentKop' => 'Предоплата', 'comment' => 'Комментарий',
        'plannerSource' => 'Источник заказа', 'plannerCourier' => 'Курьер / логист',
    ]);
    $wasInPlanner = (int) ($old['plannerShopAssigned'] ?? 0) === 1 && $old['status'] !== 'NEW';
    if ($changes && $wasInPlanner) {
        $new['plannerChangedAt'] = date('Y-m-d H:i:s');
        $new['plannerChangedByUserId'] = Auth::user()['id'] ?? null;
    }
    Db::update('orders', $id, $new);
    if ($changes) {
        Planner::history(
            'SITE',
            $id,
            $wasInPlanner ? 'changed' : 'added',
            $wasInPlanner ? 'Условия заказа изменены' : 'Заказ добавлен в планировщик',
            $changes
        );
    }
    Http::redirect('/admin/planner/site/' . $id);
});

Http::post('/admin/planner/status', function () {
    Auth::requireAdmin('planner');
    Auth::checkCsrf();
    $type = Http::str('type', 10);
    $id = (int) Http::str('id');
    $status = Http::str('status', 30);
    if (!in_array($type, ['SITE', 'MANUAL'], true) || !array_key_exists($status, Planner::STATUS)) Http::abort(400);
    $quick = isset($_POST['quick']);
    $updated = Db::tx(function () use ($type, $id, $status, $quick) {
        $table = $type === 'SITE' ? 'orders' : 'planner_orders';
        Db::value("SELECT id FROM $table WHERE id = ? FOR UPDATE", [$id]);
        $order = Planner::get($type, $id) ?? Http::abort(404);
        $card = $order['card'];
        if (Planner::isShop() && empty($card['acceptedAt'])) Http::abort(403);
        $old = $card['status'];
        if ($quick && Http::str('previous', 30) !== $old) {
            Http::json(['ok' => false, 'error' => 'Статус уже изменился. Обновите список.'], 409);
        }
        if ($old !== $status) {
            if ($type === 'SITE') {
                Db::exec("UPDATE orders SET status = ?, paid = IF(? = 'DONE', 1, paid) WHERE id = ?", [$status, $status, $id]);
                if ($status === 'DONE') $card['paid'] = true;
            } else {
                Db::exec('UPDATE planner_orders SET status = ? WHERE id = ?', [$status, $id]);
            }
            Planner::history($type, $id, 'status', 'Статус: ' . Planner::STATUS[$status], ['Статус' => ['before' => $old, 'after' => $status]]);
        }
        $card['status'] = $status;
        return $card;
    });
    if ($quick) Http::json([
        'ok' => true, 'status' => $status, 'sortKey' => Planner::queueKey($updated),
        'payment' => View::render('admin/_planner-payment', ['card' => $updated]),
    ]);
    Http::redirect(($type === 'SITE' ? '/admin/planner/site/' : '/admin/planner/manual/') . $id);
});

Http::post('/admin/planner/accept', function () {
    Auth::requireAdmin('planner');
    Auth::checkCsrf();
    if (!Planner::isShop()) Http::abort(403);
    $type = Http::str('type', 10);
    $id = (int) Http::str('id');
    if (!in_array($type, ['SITE', 'MANUAL'], true)) Http::abort(400);
    $order = Planner::get($type, $id) ?? Http::abort(404); // одновременно проверяет, что заказ принадлежит этому филиалу
    if ($order['row']['status'] === 'CANCELLED') Http::abort(400);
    if (empty($order['card']['acceptedAt'])) {
        $table = $type === 'SITE' ? 'orders' : 'planner_orders';
        Db::exec("UPDATE $table SET shopAcceptedAt = NOW(), shopAcceptedByUserId = ? WHERE id = ?", [Auth::user()['id'] ?? null, $id]);
        Planner::history($type, $id, 'accepted', 'Магазин принял заказ в работу');
    }
    $back = Http::str('back', 20);
    Http::redirect($back === 'card' ? ($type === 'SITE' ? '/admin/planner/site/' : '/admin/planner/manual/') . $id : '/admin/planner?view=all');
});

Http::post('/admin/planner/upload', function () {
    Auth::requireAdmin('planner');
    if (!Planner::canCreate()) Http::abort(403);
    Auth::checkCsrf();
    if (!isset($_FILES['file'])) Http::json(['ok' => false, 'error' => 'Файл не выбран']);
    Http::json(Uploads::save($_FILES['file']));
});

Http::post('/admin/planner/ready-photo', function () {
    Auth::requireAdmin('planner');
    Auth::checkCsrf();
    [$type, $id, $order] = planner_ready_photo_target();
    if (!isset($_FILES['file'])) Http::json(['ok' => false, 'error' => 'Фото не выбрано']);
    $saved = Uploads::save($_FILES['file']);
    if (empty($saved['ok'])) Http::json($saved);
    $field = $type === 'SITE' ? 'plannerReadyPhoto' : 'readyPhoto';
    $table = $type === 'SITE' ? 'orders' : 'planner_orders';
    $old = (string) ($order['row'][$field] ?? '');
    Db::exec("UPDATE $table SET $field = ? WHERE id = ?", [$saved['path'], $id]);
    Planner::history($type, $id, 'ready_photo', $old === '' ? 'Фото готового букета добавлено' : 'Фото готового букета заменено');
    Http::json(['ok' => true, 'path' => Uploads::url($saved['path'])]);
});

Http::post('/admin/planner/ready-photo/remove', function () {
    Auth::requireAdmin('planner');
    Auth::checkCsrf();
    [$type, $id, $order] = planner_ready_photo_target();
    $field = $type === 'SITE' ? 'plannerReadyPhoto' : 'readyPhoto';
    if ((string) ($order['row'][$field] ?? '') !== '') {
        $table = $type === 'SITE' ? 'orders' : 'planner_orders';
        Db::exec("UPDATE $table SET $field = '' WHERE id = ?", [$id]);
        Planner::history($type, $id, 'ready_photo', 'Фото готового букета удалено');
    }
    Http::json(['ok' => true]);
});
