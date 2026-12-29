<?php
final class DeliveryDays
{
    public static function rules(): array
    {
        $days = Settings::get('deliveryDays');
        ksort($days);
        return $days;
    }

    public static function policy(array $rule, string $side): string|int
    {
        return $rule[$side] ?? 'normal';
    }

    public static function ribbonNotice(string $today, array $days): string
    {
        $dates = [$today, Slots::addDays($today, 1)];
        if ($today === '2026-12-29') $dates[] = '2026-12-31';
        foreach ($dates as $date) {
            if (!isset($days[$date])) continue;
            $note = self::note($date, $days[$date]);
            if (!$note) continue;
            if ($note === Slots::PAID_NOTE) return '31 декабря доставка платная при любой сумме заказа';
            return date('d.m', strtotime($date)) . ' · ' . $note;
        }
        return '';
    }

    public static function note(string $date, array $rule): string
    {
        $inside = self::policy($rule, 'inside');
        $outside = self::policy($rule, 'outside');
        if ($inside === 'paid' && !is_int($outside)) {
            return $date === '2026-12-31' ? Slots::PAID_NOTE : 'В этот день доставка платная при любой сумме заказа.';
        }
        $text = [];
        foreach (['По Минску' => $inside, 'За МКАД' => $outside] as $name => $value) {
            if ($value === 'normal') continue;
            $text[] = $name . ($value === 'paid' ? ' — платно при любой сумме.' : ' — бесплатно от ' . Money::format($value) . '.');
        }
        return implode(' ', $text);
    }

    public static function fields(array $cfg): array
    {
        $fields = [];
        foreach ($cfg['zones'] as $i => $zone) {
            $range = $i === count($cfg['zones']) - 1 ? 'до МКАД' : 'до ' . $zone['maxKm'] . ' км';
            $fields["zone$i"] = ['Зона ' . ($i + 1) . ' · ' . $range, $zone['priceKop']];
        }
        $fields['outside'] = ['За МКАД', $cfg['outsideMkadKop']];
        foreach ($cfg['areas'] ?? [] as $area) {
            if (empty($area['noDelivery'])) $fields['area' . sha1($area['name'])] = [$area['name'], $area['priceKop']];
        }
        $fields['farKop'] = ['Дальняя зона одного филиала', $cfg['shopOrder']['farKop']];
        $fields['outsideExtraKop'] = ['Доплата за МКАД со стороны другого филиала', $cfg['shopOrder']['outsideExtraKop']];
        $fields['areaFarKop'] = ['Дальний участок одного филиала', $cfg['shopOrder']['areaFarKop']];
        return $fields;
    }

    public static function apply(array $cfg, array $rule): array
    {
        $prices = $rule['prices'] ?? [];
        $inside = self::policy($rule, 'inside');
        $outside = self::policy($rule, 'outside');
        if (is_int($inside)) {
            $cfg['insideOverride'] = true;
            $cfg['freeFromKop'] = $inside;
        }
        if (is_int($outside)) $cfg['outsideFreeKop'] = $outside;
        foreach ($cfg['zones'] as $i => $zone) {
            $cfg['zones'][$i]['priceKop'] = $prices["zone$i"] ?? $zone['priceKop'];
            if ($inside === 'paid') $cfg['zones'][$i]['noFree'] = true;
        }
        $cfg['outsideMkadKop'] = $prices['outside'] ?? $cfg['outsideMkadKop'];
        foreach ($cfg['areas'] ?? [] as $i => $area) {
            $cfg['areas'][$i]['priceKop'] = $prices['area' . sha1($area['name'])] ?? $area['priceKop'];
        }
        foreach (['farKop', 'outsideExtraKop', 'areaFarKop'] as $key) {
            if (isset($prices[$key])) $cfg['shopOrder'][$key] = $prices[$key];
        }
        return $cfg;
    }

    // Только тарифы для карты. Координаты остаются общими для всех дат.
    public static function mapPrices(array $cfg, array $rule, string $shop): array
    {
        $day = self::apply($cfg, $rule);
        if ($shop !== '') $day = Delivery::fromShop($day, $shop);
        return [
            'freeFromKop' => $day['freeFromKop'], 'outsideFreeKop' => $day['outsideFreeKop'] ?? null,
            'zones' => $day['zones'], 'outsideMkadKop' => $day['outsideMkadKop'],
            'shopOrder' => $day['shopOrder'],
            'areas' => array_map(fn ($a) => array_intersect_key($a, ['priceKop' => true, 'farExtraKop' => true]), $day['areas'] ?? []),
        ];
    }
}
