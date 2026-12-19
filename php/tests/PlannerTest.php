<?php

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
