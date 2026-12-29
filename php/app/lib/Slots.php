<?php
// Интервалы доставки и самовывоза. Время — минское (UTC+3, без перехода на летнее).
final class Slots
{
    // Интервал — час, новый начинается каждые полчаса: 9:00–10:00, 9:30–10:30 … 20:00–21:00 (решение владельца 2026-10-23)
    public const ALL = [
        '9:00–10:00', '9:30–10:30', '10:00–11:00', '10:30–11:30', '11:00–12:00', '11:30–12:30',
        '12:00–13:00', '12:30–13:30', '13:00–14:00', '13:30–14:30', '14:00–15:00', '14:30–15:30',
        '15:00–16:00', '15:30–16:30', '16:00–17:00', '16:30–17:30', '17:00–18:00', '17:30–18:30',
        '18:00–19:00', '18:30–19:30', '19:00–20:00', '19:30–20:30', '20:00–21:00',
    ];

    // В воскресенье салоны открываются в 10:00. На сборку и дорогу закладываем полчаса,
    // поэтому первый обещанный клиенту интервал — 10:30–11:30 (уточнение владельца 2026-11-29).
    public const SUNDAY_FROM = 10.5;

    public const HOURS = ['2027-01-01' => [12, 18], '2027-01-02' => [12, 18], '2027-01-03' => [10, 20]];
    public const PAID_NOTE = '31 декабря доставка платная из-за праздничных тарифов курьеров.';

    public static function forDate(string $isoDate, ?array $days = null, bool $pickup = false): array
    {
        $sunday = gmdate('N', strtotime($isoDate . ' 00:00:00 UTC')) === '7';
        [$open, $end] = self::HOURS[$isoDate] ?? [$sunday ? self::SUNDAY_FROM : 9, 21];
        $first = $open + (!$pickup && isset(self::HOURS[$isoDate]) ? 0.5 : 0);
        $closed = $pickup ? [] : ($days[$isoDate]['closed'] ?? []);
        return array_values(array_filter(self::ALL, static function ($slot) use ($first, $end, $closed) {
            $start = self::startHour($slot);
            return $start >= $first && $start + 1 <= $end && !in_array($slot, $closed, true);
        }));
    }

    public static function calendar(string $today, array $days, bool $pickup): array
    {
        $calendar = [];
        for ($i = 0; $i <= 90; $i++) {
            $date = self::addDays($today, $i);
            $calendar[$date] = self::forDate($date, $days, $pickup);
        }
        return $calendar;
    }

    // ['date' => 'YYYY-MM-DD', 'hour' => 11, 'minute' => 30]; $now — метка времени (секунды)
    public static function minskNow(?int $now = null): array
    {
        $t = ($now ?? time()) + 3 * 3600;
        return ['date' => gmdate('Y-m-d', $t), 'hour' => (int) gmdate('G', $t), 'minute' => (int) gmdate('i', $t)];
    }

    // «9:30–10:30» → 9.5
    public static function startHour(string $slot): float
    {
        [$h, $m] = array_map('intval', explode(':', explode('–', $slot)[0]) + [1 => 0]);
        return $h + $m / 60;
    }

    public static function addDays(string $isoDate, int $days): string
    {
        return gmdate('Y-m-d', strtotime($isoDate . ' 00:00:00 UTC') + $days * 86400);
    }

    // Какие интервалы ещё можно выбрать на дату. Сегодня — только те,
    // что начинаются не раньше чем через leadHours (время собрать букет и довезти).
    public static function available(string $isoDate, int|float $leadHours, ?int $now = null, ?array $days = null, bool $pickup = false): array
    {
        $m = self::minskNow($now);
        if ($isoDate < $m['date']) return [];
        if ($isoDate > $m['date']) return self::forDate($isoDate, $days, $pickup);
        $ready = $m['hour'] + $m['minute'] / 60 + $leadHours;
        return array_values(array_filter(self::forDate($isoDate, $days, $pickup), fn ($s) => self::startHour($s) >= $ready));
    }

    // Можно ли ещё привезти в этот день хоть в какой-то интервал (когда время уточним у получателя).
    public static function isDateAllowed(string $isoDate, int|float $leadHours, ?int $now = null, ?array $days = null, bool $pickup = false): bool
    {
        return (bool) self::available($isoDate, $leadHours, $now, $days, $pickup);
    }

    // Для плашки вверху: успеем ли ещё сегодня. ['day' => 'сегодня', 'when' => 'до 21:00'] или ['day' => 'завтра', 'when' => 'с 9:00']
    public static function nextDelivery(int|float $leadHours, ?int $now = null, array $days = []): ?array
    {
        $today = self::minskNow($now)['date'];
        for ($i = 0; $i <= 90; $i++) {
            $date = self::addDays($today, $i);
            $slots = self::available($date, $leadHours, $now, $days);
            if (!$slots) continue;
            if (!$i) return ['day' => 'сегодня', 'when' => 'до ' . explode('–', end($slots))[1]];
            return ['day' => $i === 1 ? 'завтра' : substr($date, 8) . '.' . substr($date, 5, 2),
                'when' => 'с ' . explode('–', $slots[0])[0]];
        }
        return null;
    }

    public static function isSlotAllowed(string $isoDate, string $slot, int|float $leadHours, ?int $now = null, ?array $days = null, bool $pickup = false): bool
    {
        return in_array($slot, self::available($isoDate, $leadHours, $now, $days, $pickup), true);
    }
}
