<?php

test('в оплате показываем внесённую сумму, а не нулевой остаток', function () {
    $order = ['status' => 'CONFIRMED', 'paid' => true, 'bouquetKop' => 30000, 'payableKop' => 27000, 'prepaymentKop' => 30000];
    $summary = fn ($changes) => View::render('admin/_planner-payment', ['card' => $changes + $order]);
    contains($summary([]), 'Оплачено<b>300 BYN</b>Доплата не нужна');
    ok(!str_contains($summary([]), 'Оплачено<b>0 BYN</b>'));
    contains($summary(['prepaymentKop' => null]), 'Оплачено<b>270 BYN</b>');
    contains($summary(['paid' => false, 'prepaymentKop' => 5000]), 'Взять с клиента<b>220 BYN</b>');
    contains($summary(['paid' => false, 'prepaymentKop' => 27000]), 'Оплачено<b>270 BYN</b>');
});
test('срок сборки по Минску берётся из начала интервала, без времени нет таймера', function () {
    $day = ['date' => '2027-01-01'];
    eq(Planner::startsAt($day + ['time' => '12:30–13:30']), strtotime('2027-01-01T09:30:00Z'));
    eq(Planner::startsAt($day + ['time' => 'к 9.05']), strtotime('2027-01-01T06:05:00Z'));
    eq(Planner::startsAt($day + ['time' => 'уточнить']), null);
    eq(Planner::startsAt(['date' => null, 'time' => '12:00']), null);
});
test('очередь: сначала к сборке по началу интервала, затем собранные, в конце доставленные', function () {
    $cases = [
        ['DONE', '8:30', '2026-12-29'], ['ASSEMBLED', '9:30', '2026-12-29'],
        ['CONFIRMED', '10:00–11:00', '2026-12-29'], ['CONFIRMED', '9:00–10:00', '2026-12-29'],
        ['CONFIRMED', '', '2026-12-29'], ['CONFIRMED', '9:00', '2026-12-30'],
        ['CONFIRMED', 'к 9.30', '2026-12-29'], ['ON_THE_WAY', '10:30', '2026-12-29'],
    ];
    $keys = [];
    foreach ($cases as $id => [$status, $time, $date]) {
        $type = $id % 2 ? 'SITE' : 'MANUAL';
        $keys[$id] = Planner::queueKey(compact('id', 'status', 'time', 'date', 'type'));
    }
    asort($keys);
    eq(array_keys($keys), [3, 6, 2, 4, 5, 1, 7, 0]);
});
test('остаток к оплате учитывает предоплату и оплату целиком', function () {
    $order = ['status' => 'CONFIRMED', 'paid' => false, 'payableKop' => 18000, 'prepaymentKop' => 5000];
    eq(Planner::balance($order), 13000);
    eq(Planner::balance(['paid' => true] + $order), 0);
    eq(Planner::balance(['prepaymentKop' => 20000] + $order), 0);
    eq(Planner::balance(['payableKop' => null] + $order), null);
    eq(Planner::balance(['status' => 'CANCELLED'] + $order), null);
});
group('Планировщик');
test('заказ магазина определяется отдельно от ручного заказа администратора', function () {
    ok(Planner::isShopOrder(['type' => 'MANUAL', 'source' => 'Заказ магазина']));
    eq(Planner::isShopOrder(['type' => 'MANUAL', 'source' => 'Instagram']), false);
    eq(Planner::isShopOrder(['type' => 'SITE', 'source' => 'Заказ магазина']), false);
});

test('разбирает однострочное сообщение и не смешивает состав с адресом', function () {
    $now = new DateTimeImmutable('2026-12-18 12:00:00', new DateTimeZone('Europe/Minsk'));
    $text = 'Заказ на завтра 19:30–20:00, Уручье, доставка. 25 красных роз. '
        . 'Адрес: ул. Сурганова, 37. Телефон +375 29 111-22-33. Сумма 150 BYN';
    $r = Planner::parseText($text, $now);

    eq($r['executionDate'], '2026-12-19');
    eq($r['executionTime'], '19:30–20:00');
    eq($r['shop'], 'uruchye');
    eq($r['deliveryMethod'], 'DELIVERY');
    eq($r['items'], '25 красных роз');
    eq($r['address'], 'ул. Сурганова, 37');
    eq($r['customerPhone'], '+375 29 111-22-33');
    eq($r['total'], '150');
    eq($r['unclear'], []);
});

test('не придумывает отсутствующие дату и филиал', function () {
    $r = Planner::parseText('Нужен букет из 15 белых роз, самовывоз', new DateTimeImmutable('2026-12-18'));

    eq($r['executionDate'], '');
    eq($r['shop'], '');
    eq($r['items'], 'Нужен букет из 15 белых роз, самовывоз');
    eq($r['deliveryMethod'], 'PICKUP');
    ok(in_array('executionDate', $r['unclear'], true));
    ok(in_array('shop', $r['unclear'], true));
});

test('пустой состав допустим и не требует уточнения', function () {
    $r = Planner::parseText('Завтра, Уручье, самовывоз', new DateTimeImmutable('2026-12-18'));

    eq($r['items'], '');
    ok(!in_array('items', $r['unclear'], true));
});

test('распознаёт отдельно сумму заказа и предоплату', function () {
    $r = Planner::parseText('Завтра, Уручье, доставка. Сумма 150 BYN. Предоплата 50 BYN', new DateTimeImmutable('2026-12-18'));

    eq($r['total'], '150');
    eq($r['prepayment'], '50');
});

test('использует утверждённые статусы в заданном порядке', function () {
    eq(Planner::STATUS, [
        'CONFIRMED' => 'Передан филиалу',
        'ASSEMBLED' => 'Собран',
        'PHOTO_SENT' => 'Согласован',
        'ON_THE_WAY' => 'В пути',
        'DONE' => 'Доставлен',
        'CANCELLED' => 'Отменён',
    ]);
});
