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

    // Интервалы дня без учёта «сейчас»: в воскресенье — с 10:30
    public static function forDate(string $isoDate, ?array $season = null): array
    {
        $md = substr($isoDate, 5);
        $from = $md === '01-01' || $md === '01-02' ? 12 : ($md === '01-03' ? 10 : null);
        if ($from === null && gmdate('N', strtotime($isoDate . ' 00:00:00 UTC')) === '7') $from = self::SUNDAY_FROM;
        $out = $from === null ? self::ALL : array_values(array_filter(self::ALL, fn ($s) => self::startHour($s) >= $from));
        $closed = (array) (($season['holidayClosedSlots'][$isoDate] ?? $season['holidayClosedSlots'][$md] ?? []));
        return array_values(array_filter($out, fn ($s) => !in_array($s, $closed, true)));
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
    public static function available(string $isoDate, int|float $leadHours, ?int $now = null, ?array $season = null): array
    {
        $m = self::minskNow($now);
        if ($isoDate < $m['date']) return [];
        if ($isoDate > $m['date']) return self::forDate($isoDate, $season);
        $ready = $m['hour'] + $m['minute'] / 60 + $leadHours;
        return array_values(array_filter(self::forDate($isoDate, $season), fn ($s) => self::startHour($s) >= $ready));
    }

    // Можно ли ещё привезти в этот день хоть в какой-то интервал (когда время уточним у получателя).
    public static function isDateAllowed(string $isoDate, int|float $leadHours, ?int $now = null, ?array $season = null): bool
    {
        return (bool) self::available($isoDate, $leadHours, $now, $season);
    }

    // Для плашки вверху: успеем ли ещё сегодня. ['day' => 'сегодня', 'when' => 'до 21:00'] или ['day' => 'завтра', 'when' => 'с 9:00']
    public static function nextDelivery(int|float $leadHours, ?int $now = null): array
    {
        $date = self::minskNow($now)['date'];
        $today = self::available($date, $leadHours, $now);
        return $today
            ? ['day' => 'сегодня', 'when' => 'до ' . explode('–', end($today))[1]]
            : ['day' => 'завтра', 'when' => 'с ' . explode('–', self::forDate(self::addDays($date, 1))[0])[0]];
    }

    public static function isSlotAllowed(string $isoDate, string $slot, int|float $leadHours, ?int $now = null, ?array $season = null): bool
    {
        return in_array($slot, self::available($isoDate, $leadHours, $now, $season), true);
    }
}
