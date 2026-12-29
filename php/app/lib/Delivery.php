<?php
// Расчёт доставки. Чистые функции, без базы и сети, чтобы их легко проверять тестами.
//
// Правила (из макетов):
//  - везём из ближайшего магазина;
//  - зоны по расстоянию от магазина: 6 / 10 / 14 / 18 BYN;
//  - за МКАД: одна цена outsideMkadKop (решение владельца 2026-10-23, без доплаты за км), бесплатной доставки там нет;
//  - бесплатно от суммы freeFromKop (внутри МКАД);
//  - самовывоз: скидка pickupDiscountPct на букеты и допы (всё в корзине);
//  - свои участки (нарисованы в админке на карте) важнее кругов: там своя цена или «не возим».
//
// Настройки — массив как Defaults::DELIVERY: shops, zones, mkadCenter, mkadRadiusKm, outsideMkadKop,
// freeFromKop, pickupDiscountPct, outsideColor?, areas?.
// Если limitToDeliveryAreas включён и есть платные участки, их внешний контур ограничивает доставку:
// за ним не возим. Точка — ['lat' => .., 'lng' => ..].
final class Delivery
{
    // Точка внутри многоугольника (луч вправо, считаем пересечения). Для участков в пару десятков км плоской карты хватает.
    public static function insidePolygon(array $p, array $poly): bool
    {
        $inside = false;
        $n = count($poly);
        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            $a = $poly[$i];
            $b = $poly[$j];
            if ((($a['lat'] > $p['lat']) !== ($b['lat'] > $p['lat']))
                && $p['lng'] < ($b['lng'] - $a['lng']) * ($p['lat'] - $a['lat']) / ($b['lat'] - $a['lat']) + $a['lng']) {
                $inside = !$inside;
            }
        }
        return $inside;
    }

    public static function areaAt(array $point, array $cfg): ?array
    {
        foreach ($cfg['areas'] ?? [] as $a) {
            if (count($a['points']) >= 3 && self::insidePolygon($point, $a['points'])) return $a;
        }
        return null;
    }

    // Внешняя оболочка МКАД и всех платных участков. Она закрывает бесконечную неявную зону «За МКАД»:
    // нарисованные участки остаются доступными, промежуток от МКАД до них — тоже, а дальше оболочки не возим.
    public static function deliveryBoundary(array $cfg): array
    {
        if (empty($cfg['limitToDeliveryAreas'])) return [];
        // После первого редактирования администратор управляет границей прямо на карте.
        // Для старых настроек без этого поля сохраняем прежнее поведение и строим контур автоматически.
        if (count($cfg['outsideBoundary'] ?? []) >= 3) return $cfg['outsideBoundary'];
        $points = [];
        foreach ($cfg['areas'] ?? [] as $a) {
            if (!empty($a['noDelivery']) || count($a['points'] ?? []) < 3) continue;
            foreach ($a['points'] as $p) $points[] = $p;
        }
        if (!$points) return [];

        // Добавляем МКАД, чтобы внутри внешнего контура всегда оставались Минск и ближайшее «за МКАД».
        $c = $cfg['mkadCenter'];
        $radius = (float) $cfg['mkadRadiusKm'];
        for ($i = 0; $i < 36; $i++) {
            $angle = deg2rad($i * 10);
            $points[] = [
                'lat' => $c['lat'] + ($radius / 111.0) * cos($angle),
                'lng' => $c['lng'] + ($radius / (111.0 * cos(deg2rad($c['lat'])))) * sin($angle),
            ];
        }

        usort($points, fn ($a, $b) => ($a['lng'] <=> $b['lng']) ?: ($a['lat'] <=> $b['lat']));
        $cross = fn ($o, $a, $b) => ($a['lng'] - $o['lng']) * ($b['lat'] - $o['lat']) - ($a['lat'] - $o['lat']) * ($b['lng'] - $o['lng']);
        $half = function (array $list) use ($cross): array {
            $out = [];
            foreach ($list as $p) {
                while (count($out) >= 2 && $cross($out[count($out) - 2], $out[count($out) - 1], $p) <= 0) array_pop($out);
                $out[] = $p;
            }
            array_pop($out);
            return $out;
        };
        return array_merge($half($points), $half(array_reverse($points)));
    }

    public static function distanceKm(array $a, array $b): float
    {
        $r = 6371;
        $dLat = deg2rad($b['lat'] - $a['lat']);
        $dLng = deg2rad($b['lng'] - $a['lng']);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($a['lat'])) * cos(deg2rad($b['lat'])) * sin($dLng / 2) ** 2;
        return 2 * $r * asin(sqrt($h));
    }

    // ['shop' => магазин, 'km' => до него]
    public static function nearestShop(array $point, array $shops): array
    {
        $best = null;
        foreach ($shops as $shop) {
            $km = self::distanceKm($point, $shop['location']);
            if ($best === null || $km < $best['km']) $best = ['shop' => $shop, 'km' => $km];
        }
        return $best;
    }

    // Удачно: ['ok' => true, 'shop', 'km' (до магазина), 'zone' (1..N, за МКАД — последняя; 0 — свой участок),
    //          'outsideMkadKm', 'baseKop' (без бесплатной), 'priceKop' (к оплате), 'free', 'leftToFreeKop', 'area'? => ['name','color']]
    // Не возим (участок «не возим»): ['ok' => false, 'reason' => 'too-far', 'km' => 0, 'area']
    public static function quote(array $point, int $subtotalKop, array $cfg): array
    {
        ['shop' => $shop, 'km' => $km] = self::nearestShop($point, $cfg['shops']);
        $area = self::areaAt($point, $cfg);
        if ($area) {
            $tag = ['name' => $area['name'], 'color' => $area['color']];
            if (!empty($area['noDelivery'])) return ['ok' => false, 'reason' => 'too-far', 'km' => 0, 'area' => $tag];
            // Цена участка фиксированная; бесплатная доставка от суммы на участки не действует (они обычно за городом).
            // Карта «из филиала» (fromShop): со стороны другого филиала дороже на farExtraKop.
            $far = !empty($area['farExtraKop']) && self::farSide($point, $km, $cfg);
            $kop = (int) $area['priceKop'] + ($far ? (int) $area['farExtraKop'] : 0);
            return [
                'ok' => true, 'shop' => $shop, 'km' => round($km, 1), 'zone' => 0, 'outsideMkadKm' => 0,
                ...self::outsidePrice($kop, $subtotalKop, $cfg),
                'area' => $tag + ($far ? ['farSide' => true] : []),
            ];
        }
        $fromCenter = self::distanceKm($point, $cfg['mkadCenter']);
        $customMkad = count($cfg['mkadBoundary'] ?? []) >= 3;
        $isOutside = $customMkad
            ? !self::insidePolygon($point, $cfg['mkadBoundary'])
            : $fromCenter > $cfg['mkadRadiusKm'];
        $outside = $isOutside ? (int) max(1, ceil($fromCenter - $cfg['mkadRadiusKm'])) : 0;
        $boundary = self::deliveryBoundary($cfg);
        if ($outside > 0 && $boundary && !self::insidePolygon($point, $boundary)) {
            return ['ok' => false, 'reason' => 'too-far', 'km' => round($km, 1)];
        }
        $last = count($cfg['zones']) - 1;

        $zoneIdx = -1;
        foreach ($cfg['zones'] as $i => $z) {
            if ($km <= $z['maxKm']) { $zoneIdx = $i; break; }
        }
        if ($zoneIdx === -1 || $outside > 0) $zoneIdx = $last;

        if ($outside > 0) return self::outsideQuote($subtotalKop, $shop, round($km, 1), $outside, $cfg, self::farSide($point, $km, $cfg));
        $zone = $cfg['zones'][$zoneIdx];
        $baseKop = (int) $zone['priceKop'];
        // Для букета «только из одного филиала» дальний конец города — отдельная красная зона.
        // Бесплатная доставка от суммы там не действует: заказ везут через весь город именно из нужного филиала.
        $freeEligible = empty($zone['noFree']);
        $free = $freeEligible && $subtotalKop >= $cfg['freeFromKop'];
        return [
            'ok' => true, 'shop' => $shop, 'km' => round($km, 1), 'zone' => $zoneIdx + 1, 'outsideMkadKm' => 0,
            'baseKop' => $baseKop, 'priceKop' => $free ? 0 : $baseKop, 'free' => $free, 'freeEligible' => $freeEligible,
            'leftToFreeKop' => $freeEligible ? max(0, $cfg['freeFromKop'] - $subtotalKop) : 0,
        ];
    }

    // За МКАД — отдельный тариф. outsideMkadKm — сколько км за МКАД (для флориста), на цену не влияет.
    // farSide — заказ оформлен в филиале (fromShop), а точка ближе к другому филиалу: дороже на outsideExtraKop.
    private static function outsidePrice(int $kop, int $subtotalKop, array $cfg): array
    {
        $threshold = $cfg['outsideFreeKop'] ?? null;
        $free = $threshold !== null && $subtotalKop >= $threshold;
        return [
            'baseKop' => $kop, 'priceKop' => $free ? 0 : $kop, 'free' => $free,
            'freeEligible' => $threshold !== null, 'leftToFreeKop' => $threshold === null ? 0 : max(0, $threshold - $subtotalKop),
        ];
    }

    private static function outsideQuote(int $subtotalKop, ?array $shop, ?float $km, int $outsideKm, array $cfg, bool $farSide = false): array
    {
        $kop = (int) $cfg['outsideMkadKop'] + ($farSide ? (int) $cfg['shopOrder']['outsideExtraKop'] : 0);
        return [
            'ok' => true, 'shop' => $shop, 'km' => $km, 'zone' => count($cfg['zones']), 'outsideMkadKm' => $outsideKm, 'outside' => true,
            ...self::outsidePrice($kop, $subtotalKop, $cfg), 'farSide' => $farSide,
        ];
    }

    private static function farSide(array $point, float $km, array $cfg): bool
    {
        foreach ($cfg['otherShops'] ?? [] as $loc) {
            if (self::distanceKm($point, $loc) < $km) return true;
        }
        return false;
    }

    // Доставка, оформленная прямо в филиале $code (решение владельца 2026-10-27). Только для пояснения на странице
    // «Доставка и оплата»: корзина по-прежнему считает от ближайшего магазина. Букет едет из этого филиала, поэтому
    // до shopOrder.farFromKm — зоны сайта, дальше по Минску — farKop без бесплатной доставки от суммы;
    // со стороны другого филиала за МКАД дороже на outsideExtraKop, на своих участках — цена areaFarKop.
    // Ответ — настройки доставки, как для quote(): с одним магазином и otherShops. У участков — farExtraKop и
    // sides: [near, far] — есть ли у участка часть со стороны этого / другого филиала (для подписей под картой).
    public static function fromShop(array $cfg, string $code): array
    {
        $o = $cfg['shopOrder'];
        $shop = null;
        $others = [];
        foreach ($cfg['shops'] as $s) {
            if ($s['code'] === $code) $shop = $s;
            else $others[] = $s['location'];
        }
        if (!$shop) throw new InvalidArgumentException("Нет магазина $code");
        $zones = $cfg['zones'];
        $last = array_pop($zones);
        $zones = array_values(array_filter($zones, fn ($z) => $z['maxKm'] < $o['farFromKm']));
        $zones[] = ['maxKm' => $o['farFromKm']] + $last;
        $zones[] = ['maxKm' => 999, 'priceKop' => $o['farKop'], 'color' => $o['farColor'], 'noFree' => empty($cfg['insideOverride'])];
        $areas = [];
        foreach ($cfg['areas'] ?? [] as $a) {
            if (empty($a['noDelivery']) && count($a['points']) >= 3) {
                $a['farExtraKop'] = max(0, (int) $o['areaFarKop'] - (int) $a['priceKop']);
                $sides = [false => false, true => false];
                foreach ($a['points'] as $p) $sides[self::farSide($p, self::distanceKm($p, $shop['location']), ['otherShops' => $others])] = true;
                $a['sides'] = [$sides[false], $sides[true]];
            }
            $areas[] = $a;
        }
        return ['shops' => [$shop], 'otherShops' => $others, 'zones' => $zones, 'areas' => $areas] + $cfg;
    }

    // Цена по выбору покупателя в корзине (решение владельца 2026-10-23: без длинного списка районов).
    // place: ['type' => 'point', 'lat', 'lng'] — место, отмеченное на карте (считаем как обычно, по точке);
    //        ['type' => 'zone', 'zone' => N]  — кнопка цветной зоны: её цена, магазин выберет флорист;
    //        ['type' => 'outside']             — кнопка «За МКАД»;
    //        ['type' => 'area', 'name']        — кнопка своего участка с карты.
    // Ответ как у quote(); у зоны и участка 'shop' => null и 'km' => null.
    public static function quotePlace(array $place, int $subtotalKop, array $cfg): array
    {
        $far = ['ok' => false, 'reason' => 'too-far', 'km' => 0];
        switch ($place['type']) {
            case 'point':
                return self::quote($place, $subtotalKop, $cfg);
            case 'zone':
                $z = $cfg['zones'][$place['zone'] - 1] ?? null;
                if (!$z) return $far;
                $base = (int) $z['priceKop'];
                $freeEligible = empty($z['noFree']);
                $free = $freeEligible && $subtotalKop >= $cfg['freeFromKop'];
                return [
                    'ok' => true, 'shop' => null, 'km' => null, 'zone' => $place['zone'], 'outsideMkadKm' => 0,
                    'baseKop' => $base, 'priceKop' => $free ? 0 : $base, 'free' => $free, 'freeEligible' => $freeEligible,
                    'leftToFreeKop' => $freeEligible ? max(0, $cfg['freeFromKop'] - $subtotalKop) : 0,
                ];
            case 'outside':
                // far — кнопка «За МКАД со стороны другого филиала» на карте «из филиала»
                return self::outsideQuote($subtotalKop, null, null, 0, $cfg, !empty($place['far']) && isset($cfg['otherShops']));
            case 'area':
                foreach ($cfg['areas'] ?? [] as $a) {
                    if ($a['name'] !== $place['name'] || count($a['points']) < 3) continue;
                    $tag = ['name' => $a['name'], 'color' => $a['color']];
                    if (!empty($a['noDelivery'])) return $far + ['area' => $tag];
                    $farSide = !empty($place['far']) && !empty($a['farExtraKop']);
                    $kop = (int) $a['priceKop'] + ($farSide ? (int) $a['farExtraKop'] : 0);
                    return [
                        'ok' => true, 'shop' => null, 'km' => null, 'zone' => 0, 'outsideMkadKm' => 0,
                        ...self::outsidePrice($kop, $subtotalKop, $cfg), 'area' => $tag + ($farSide ? ['farSide' => true] : []),
                    ];
                }
                return $far;
        }
        return $far;
    }

    // Подпись зоны для покупателя: «до 3 км от магазина», последняя — «дальше, до МКАД»
    public static function zoneTitle(int $zone, array $cfg): string
    {
        $last = count($cfg['zones']);
        if ($zone === $last) return isset($cfg['otherShops']) ? 'дальше по Минску' : 'дальше, до МКАД';
        return 'до ' . $cfg['zones'][$zone - 1]['maxKm'] . ' км от магазина';
    }

    // Как выбор покупателя видят флорист и курьер в адресе заказа
    public static function placeLabel(array $place, array $quote, array $cfg): string
    {
        if (!empty($place['district'])) return $place['district'];
        if ($place['type'] === 'zone') return 'Зона ' . $place['zone'] . ' (' . self::zoneTitle($place['zone'], $cfg) . ')';
        $farText = ', со стороны другого филиала';
        if ($place['type'] === 'area') return $place['name'] . (!empty($quote['area']['farSide']) ? $farText : '');
        if ($place['type'] === 'outside') return 'За МКАД' . (!empty($quote['farSide']) ? $farText : '');
        $at = sprintf('точка на карте %.5f, %.5f', $place['lat'], $place['lng']);
        if (isset($quote['area'])) return $quote['area']['name'] . ', ' . $at;
        if (!empty($quote['outside'])) return "За МКАД ({$quote['outsideMkadKm']} км), $at";
        return 'Зона ' . ($quote['zone'] ?? '?') . ', ' . $at;
    }

    public static function pickupDiscountKop(int $goodsKop, array $cfg): int
    {
        // После применения скидки округляем конечную цену до целого BYN
        // по обычным математическим правилам: 238,49 → 238, 238,50 → 239.
        $totalByn = (int) round(
            $goodsKop * (100 - (float) $cfg['pickupDiscountPct']) / 10000,
            0,
            PHP_ROUND_HALF_UP
        );
        $totalKop = min($goodsKop, max(0, $totalByn * 100));
        return $goodsKop - $totalKop;
    }

    // Минимальная цена доставки — для надписи «Доставка от 6 BYN».
    public static function minKop(array $cfg): int
    {
        return min(array_map(fn ($z) => (int) $z['priceKop'], $cfg['zones']));
    }

    // Свои участки как пункты списка «куда везти» (решение владельца 2026-10-23: например, жёлтая «Удалённая доставка»
    // с Логойском — в списке районов его нет, а выбрать надо). Точка — любая внутри участка, по ней считается цена.
    // Участки «не возим» и участки, у которых имя совпало с районом, пропускаем.
    public static function areaPlaces(array $cfg, array $districts = []): array
    {
        $taken = array_map(fn ($d) => $d['name'], $districts);
        $out = [];
        foreach ($cfg['areas'] ?? [] as $a) {
            if (!empty($a['noDelivery']) || count($a['points']) < 3 || in_array($a['name'], $taken, true)) continue;
            $p = self::pointInArea($a, $cfg);
            if ($p) $out[] = ['name' => $a['name'], 'lat' => $p['lat'], 'lng' => $p['lng']];
        }
        return $out;
    }

    // Точка внутри участка, где действует именно его цена: центр, иначе середины от первой вершины к остальным
    private static function pointInArea(array $area, array $cfg): ?array
    {
        $pts = $area['points'];
        $n = count($pts);
        $cands = [['lat' => array_sum(array_column($pts, 'lat')) / $n, 'lng' => array_sum(array_column($pts, 'lng')) / $n]];
        for ($i = 2; $i < $n; $i++) {
            $cands[] = ['lat' => ($pts[0]['lat'] + $pts[$i - 1]['lat'] + $pts[$i]['lat']) / 3, 'lng' => ($pts[0]['lng'] + $pts[$i - 1]['lng'] + $pts[$i]['lng']) / 3];
        }
        foreach ($cands as $p) {
            $hit = self::areaAt($p, $cfg);
            if ($hit && $hit['name'] === $area['name']) return ['lat' => round($p['lat'], 5), 'lng' => round($p['lng'], 5)];
        }
        return null;
    }

    // Район доставки с ценой для списка в корзине и на странице букета:
    // ['name','lat','lng','zone','priceKop','shopName','area'?, 'isArea'?]. Районы дальше разрешённого не показываем.
    // После районов (по алфавиту) идут свои участки с карты, с пометкой isArea.
    // В корзине цена — обычная (subtotalKop = 0), бесплатную доставку от суммы корзина покажет сама.
    public static function districtOptions(array $list, array $cfg, int $subtotalKop = 0): array
    {
        $out = [];
        foreach ($list as $d) {
            $q = self::quote($d, $subtotalKop, $cfg);
            if (!$q['ok']) continue;
            $o = ['name' => $d['name'], 'lat' => $d['lat'], 'lng' => $d['lng'], 'zone' => $q['zone'], 'priceKop' => $q['priceKop'], 'shopName' => $q['shop']['name']];
            if (isset($q['area'])) $o['area'] = $q['area']['name'];
            $out[] = $o;
        }
        $coll = class_exists('Collator') ? new Collator('ru_RU') : null;
        usort($out, fn ($a, $b) => $coll ? $coll->compare($a['name'], $b['name']) : strcmp(self::sortKey($a['name']), self::sortKey($b['name'])));
        foreach (self::areaPlaces($cfg, $list) as $p) {
            $q = self::quote($p, $subtotalKop, $cfg);
            if ($q['ok']) $out[] = ['name' => $p['name'], 'lat' => $p['lat'], 'lng' => $p['lng'], 'zone' => 0, 'priceKop' => $q['priceKop'], 'shopName' => $q['shop']['name'], 'area' => $p['name'], 'isArea' => true];
        }
        return $out;
    }

    // Без расширения intl: «ё» сортируем как «е», регистр не важен.
    private static function sortKey(string $s): string
    {
        return str_replace(['ё', 'Ё'], ['е', 'е'], mb_strtolower($s));
    }
}
