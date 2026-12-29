<?php
group('интервалы доставки');
test('шапка показывает предупреждение с 29 по 31 декабря по минскому времени', function () {
    $days = ['2026-12-31' => ['inside' => 'paid', 'outside' => 'paid']];
    foreach (['2026-12-28' => false, '2026-12-29' => true, '2026-12-30' => true, '2026-12-31' => true, '2027-01-01' => false] as $date => $visible) {
        eq(str_contains(DeliveryDays::ribbonNotice($date, $days), '31 декабря доставка платная'), $visible, $date);
    }
    eq(DeliveryDays::ribbonNotice('2026-12-31', []), '');
});
$now = strtotime('2026-10-15T08:30:00Z'); // 11:30 по Минску
test('интервалы по часу каждые полчаса, с 9 до 21', function () {
    eq(count(Slots::ALL), 23);
    eq(Slots::ALL[0], '9:00–10:00');
    eq(Slots::ALL[1], '9:30–10:30');
    eq(Slots::ALL[22], '20:00–21:00');
});
test('начало интервала', fn () => eq([Slots::startHour('9:30–10:30'), Slots::startHour('14:00–15:00')], [9.5, 14.0]));
test('сегодня — не раньше чем через час', function () use ($now) {
    $s = Slots::available('2026-10-15', 1, $now);
    eq($s[0], '12:30–13:30');
    eq(count($s), 16);
    eq(Slots::available('2026-10-15', 1, strtotime('2026-10-15T08:40:00Z'))[0], '13:00–14:00'); // 11:40 → с 13:00
});
test('завтра — все интервалы', fn () => eq(count(Slots::available('2026-10-16', 1, $now)), 23));
test('вчера — ничего', fn () => eq(Slots::available('2026-10-14', 2, $now), []));
test('проверка интервала при оформлении', function () use ($now) {
    eq(Slots::isSlotAllowed('2026-10-15', '12:00–13:00', 1, $now), false);
    eq(Slots::isSlotAllowed('2026-10-15', '12:30–13:30', 1, $now), true);
    eq(Slots::isSlotAllowed('2026-10-16', '14–16', 1, $now), false); // старый формат больше не принимаем
});
test('день без точного времени (адрес уточним у получателя)', function () use ($now) {
    eq(Slots::isDateAllowed('2026-10-15', 2, $now), true);
    eq(Slots::isDateAllowed('2026-10-14', 2, $now), false);
    eq(Slots::isDateAllowed('2026-10-15', 1, strtotime('2026-10-15T16:30:00Z')), false); // 19:30 по Минску: 20:00 уже не успеть
});
test('следующий день', fn () => eq(Slots::addDays('2026-12-31', 1), '2027-01-01'));
test('плашка: сегодня до 21:00, а поздно вечером — завтра с 9:00', function () {
    $at = fn (string $hm) => strtotime("2026-10-23 $hm:00 UTC") - 3 * 3600; // минское время
    eq(Slots::nextDelivery(1, $at('10:00')), ['day' => 'сегодня', 'when' => 'до 21:00']);
    eq(Slots::nextDelivery(1, $at('19:00')), ['day' => 'сегодня', 'when' => 'до 21:00']);
    eq(Slots::nextDelivery(1, $at('19:01')), ['day' => 'завтра', 'when' => 'с 9:00']);
    eq(Slots::nextDelivery(1, $at('22:22')), ['day' => 'завтра', 'when' => 'с 9:00']);
    eq(Slots::nextDelivery(1, $at('03:00')), ['day' => 'сегодня', 'when' => 'до 21:00']);
});
test('воскресенье — доставка с 10:30 (салоны открываются в 10)', function () use ($now) {
    eq(Slots::forDate('2026-10-25')[0], '10:30–11:30'); // воскресенье: полчаса после открытия на сборку и дорогу
    eq(count(Slots::forDate('2026-10-25')), 20);
    eq(Slots::forDate('2026-10-24')[0], '9:00–10:00'); // суббота
    eq(Slots::isSlotAllowed('2026-10-25', '9:30–10:30', 1, $now), false);
    eq(Slots::isSlotAllowed('2026-10-25', '10:00–11:00', 1, $now), false);
    eq(Slots::isSlotAllowed('2026-10-25', '10:30–11:30', 1, $now), true);
    $at = fn (string $hm) => strtotime("2026-10-24 $hm:00 UTC") - 3 * 3600;
    eq(Slots::nextDelivery(1, $at('22:00')), ['day' => 'завтра', 'when' => 'с 10:30']); // суббота вечером
});
test('праздничный график: 1 января начинается с 12:30, 3 января с 10:30', function () {
    eq(Slots::forDate('2027-01-01')[0], '12:30–13:30');
    eq(Slots::forDate('2027-01-02')[0], '12:30–13:30');
    eq(Slots::forDate('2027-01-03')[0], '10:30–11:30');
    foreach (['2027-01-01' => '17:00–18:00', '2027-01-02' => '17:00–18:00', '2027-01-03' => '19:00–20:00'] as $date => $end) {
        $slots = Slots::forDate($date);
        eq(end($slots), $end);
    }
    $days = ['2027-01-01' => ['closed' => ['12:30–13:30']]];
    eq(Slots::forDate('2027-01-01', $days)[0], '13:00–14:00');
    eq(Slots::forDate('2027-01-01', $days, true)[0], '12:00–13:00');
    eq(Slots::nextDelivery(1, strtotime('2026-12-31T19:00:00Z'), $days)['when'], 'с 13:00');
});
