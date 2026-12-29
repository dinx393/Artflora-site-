<?php
// Корзина и оформление заказа на сервере (повторяет src/lib/checkout.ts).
// Цены из браузера не используем никогда: браузер присылает только id букетов, размеры и количество,
// всё остальное считаем здесь по текущим ценам из базы.
final class Checkout
{
    // ЕРИП, WebPay (код CARD: картой по ссылке от администратора), безнал (решение владельца 2026-10-25).
    // VIBER_LINK больше не предлагаем, он остался только в старых заказах.
    public const PAYMENTS = ['ERIP', 'CARD', 'INVOICE', 'SHOP']; // SHOP — в магазине при получении, только самовывоз

    // Корзина из браузера → ['lines' => [['bouquetId','size','qty']], 'addons' => [['addonId','qty']], 'cardText'].
    // Что-то не так (не те типы, слишком много строк) — null.
    public static function parseCart(mixed $c): ?array
    {
        if (!is_array($c) || !is_array($c['lines'] ?? null) || !is_array($c['addons'] ?? [])) return null;
        $text = $c['cardText'] ?? '';
        if (!is_string($text) || mb_strlen($text) > 500) return null;
        if (count($c['lines']) > 30 || count($c['addons'] ?? []) > 20) return null;
        $lines = [];
        foreach ($c['lines'] as $l) {
            if (!is_array($l) || !is_int($l['bouquetId'] ?? null) || !in_array($l['size'] ?? null, Pricing::SIZE_ORDER, true)) return null;
            if (!is_int($l['qty'] ?? null) || $l['qty'] < 1 || $l['qty'] > 20) return null;
            $lines[] = ['bouquetId' => $l['bouquetId'], 'size' => $l['size'], 'qty' => $l['qty']];
        }
        $addons = [];
        foreach ($c['addons'] ?? [] as $a) {
            if (!is_array($a) || !is_int($a['addonId'] ?? null) || !is_int($a['qty'] ?? null) || $a['qty'] < 1 || $a['qty'] > 10) return null;
            $addons[] = ['addonId' => $a['addonId'], 'qty' => $a['qty']];
        }
        return ['lines' => $lines, 'addons' => $addons, 'cardText' => $text];
    }

    // Пересчитываем корзину по текущим ценам из базы.
    // → ['lines' => [['bouquetId','slug','name','photo','size','sizes' => [['code','priceKop']],'qty','priceKop','composition','swaps']],
    //    'addons' => [['addonId','name','qty','priceKop']], 'removed' => [что пропало из наличия], 'bouquetsKop', 'addonsKop']
    // $shop — филиал, который собирает заказ: для флориста замены считаем с учётом цветов «только из другого филиала».
    public static function priceCart(array $cart, string $shop = ''): array
    {
        $shops = Settings::get('delivery')['shops'];
        $ids = array_values(array_unique(array_column($cart['lines'], 'bouquetId')));
        $rows = [];
        foreach ($ids ? Catalog::load('b.id ' . Db::in($ids), $ids) : [] as $b) $rows[$b['id']] = $b;
        $lines = [];
        $removed = [];
        foreach ($cart['lines'] as $l) {
            $b = $rows[$l['bouquetId']] ?? null;
            if (!$b || !Pricing::visibility($b)['visible']) {
                $removed[] = $b['name'] ?? 'Букет';
                continue;
            }
            $size = null;
            foreach ($b['sizes'] as $s) if ($s['code'] === $l['size']) $size = $s;
            if (!$size || !Pricing::sizeAvailable($size)) {
                $removed[] = "{$b['name']}, {$l['size']}";
                continue;
            }
            $lines[] = [
                'bouquetId' => $b['id'],
                'slug' => $b['slug'],
                'name' => $b['name'],
                'photo' => $b['photos'][0] ?? Catalog::PLACEHOLDER,
                'photoPos' => Catalog::focusCss($b['photoFocus'] ?? [], $b['photos'][0] ?? null),
                'size' => $size['code'],
                // размеры по порядку: XS, S, M, L, XL, XXL
                'sizes' => array_map(fn ($s) => ['code' => $s['code'], 'priceKop' => Pricing::sizePriceKop($s)], Pricing::availableSizes($b)),
                'qty' => max(1, min(20, (int) $l['qty'])),
                'priceKop' => Pricing::sizePriceKop($size),
                'composition' => Pricing::compositionText($size['items']),
                'swaps' => Pricing::swapsText($size['items'], $shop), // для флориста: что заменяем в этом заказе
                // «Только из Уручья» (решение 2026-11-15): код филиала, '' — из любого
                'onlyShop' => $only = Catalog::onlyShop($b, $size, $shops),
                'onlyShopLabel' => Text::onlyShop($only, $shops),
                'preorder' => !empty($b['preorder']), // свадебный — по предзаказу
            ];
        }

        $addonIds = array_column($cart['addons'], 'addonId');
        $addonRows = [];
        if ($addonIds) {
            foreach (Db::all('SELECT id, code, name, priceKop FROM addons WHERE active = 1 AND included = 0 AND id ' . Db::in($addonIds), $addonIds) as $r) {
                $addonRows[(int) $r['id']] = $r;
            }
        }
        $addons = [];
        foreach ($cart['addons'] as $a) {
            $r = $addonRows[$a['addonId']] ?? null;
            if ($r) $addons[] = ['addonId' => (int) $r['id'], 'code' => $r['code'], 'name' => $r['name'], 'qty' => max(1, min(10, $a['qty'])), 'priceKop' => (int) $r['priceKop']];
        }

        // Букеты, которые есть только в одном филиале: весь заказ едет оттуда. Если такие букеты из разных
        // филиалов — одним заказом не собрать (conflict).
        $need = array_values(array_unique(array_filter(array_column($lines, 'onlyShop'))));
        return [
            'lines' => $lines,
            'addons' => $addons,
            'removed' => $removed,
            'onlyShop' => count($need) === 1 ? $need[0] : '',
            'onlyShopFrom' => count($need) === 1 ? Text::onlyShop($need[0], $shops) : '',
            'conflict' => count($need) > 1 ? array_values(array_filter(array_map(fn ($c) => Text::onlyShop($c, $shops), $need))) : [],
            'bouquetsKop' => array_sum(array_map(fn ($l) => $l['priceKop'] * $l['qty'], $lines)),
            'addonsKop' => array_sum(array_map(fn ($a) => $a['priceKop'] * $a['qty'], $addons)),
        ];
    }

    // Итог корзины: ['priced', 'quote' (null при самовывозе или без выбора места), 'discountKop', 'deliveryKop', 'totalKop']
    // $place — см. Delivery::quotePlace (Checkout::parsePlace)
    // Есть букеты «только из Уручья» — доставка считается от этого филиала (Delivery::fromShop, как заказ, оформленный
    // в магазине: в дальний конец города дороже), самовывоз — только оттуда.
    public static function totals(array $cart, string $method, ?array $place, ?string $date = null): array
    {
        $priced = self::priceCart($cart);
        $cfg = self::deliveryConfig($priced['onlyShop'], $date);
        $goods = $priced['bouquetsKop'] + $priced['addonsKop'];
        $quote = null;
        $discountKop = 0;
        $deliveryKop = 0;
        if ($method === 'PICKUP') {
            // скидка за самовывоз — на всё, что в корзине: букеты и допы (решение владельца 2026-11-06)
            $discountKop = Delivery::pickupDiscountKop($goods, $cfg);
        } elseif ($place) {
            // бесплатная доставка — от суммы всей корзины: букеты и допы (решение владельца 2026-11-06)
            $quote = Delivery::quotePlace($place, $goods, $cfg);
            if ($quote['ok']) $deliveryKop = $quote['priceKop'];
        }
        return ['priced' => $priced, 'quote' => $quote, 'discountKop' => $discountKop, 'deliveryKop' => $deliveryKop, 'totalKop' => $goods - $discountKop + $deliveryKop];
    }

    // Настройки доставки для корзины: обычные или «доставка из одного филиала»
    public static function deliveryConfig(string $onlyShop, ?string $date = null): array
    {
        $cfg = Settings::get('delivery');
        if ($date && isset(DeliveryDays::rules()[$date])) {
            $cfg = DeliveryDays::apply($cfg, DeliveryDays::rules()[$date]);
        }
        if ($onlyShop === '') return $cfg;
        try {
            return Delivery::fromShop($cfg, $onlyShop);
        } catch (InvalidArgumentException) {
            return $cfg; // магазин убрали из настроек — считаем как обычно
        }
    }

    // Куда везти — из браузера: место на карте, кнопка зоны или участка. Старые страницы присылают
    // район по названию — его тоже понимаем. Цену всё равно считает сервер. Не понятно — null.
    public static function parsePlace(mixed $raw, mixed $district = ''): ?array
    {
        if (is_array($raw)) {
            $type = $raw['type'] ?? null;
            $num = fn ($v) => is_int($v) || is_float($v);
            if ($type === 'point' && $num($raw['lat'] ?? null) && $num($raw['lng'] ?? null)
                && $raw['lat'] > 50 && $raw['lat'] < 57 && $raw['lng'] > 22 && $raw['lng'] < 33) {
                return ['type' => 'point', 'lat' => round((float) $raw['lat'], 5), 'lng' => round((float) $raw['lng'], 5)];
            }
            if ($type === 'zone' && is_int($raw['zone'] ?? null) && $raw['zone'] >= 1 && $raw['zone'] <= 50) return ['type' => 'zone', 'zone' => $raw['zone']];
            // far — кнопки «со стороны другого филиала» на карте доставки из одного филиала (букеты «только из Уручья»)
            $far = ($raw['far'] ?? false) === true ? ['far' => true] : [];
            if ($type === 'outside') return ['type' => 'outside'] + $far;
            if ($type === 'area' && is_string($raw['name'] ?? null) && $raw['name'] !== '' && mb_strlen($raw['name']) <= 80) return ['type' => 'area', 'name' => $raw['name']] + $far;
            return null;
        }
        if (is_string($district) && $district !== '' && ($p = self::districtPoint($district))) return ['type' => 'point', 'district' => $district] + $p;
        return null;
    }

    // Точка района из списка в настройках или своего участка с карты; нет такого — null.
    public static function districtPoint(string $name): ?array
    {
        $districts = Settings::get('districts');
        foreach ([...$districts, ...Delivery::areaPlaces(Settings::get('delivery'), $districts)] as $d) {
            if ($d['name'] === $name) return ['lat' => (float) $d['lat'], 'lng' => (float) $d['lng']];
        }
        return null;
    }

    // Анонимная история до заказа. Браузер присылает только источник, ClientID Метрики и действия на сайте;
    // телефоны, адреса, значения форм и полный query string сюда не принимаем.
    public static function parseAttribution(mixed $raw): array
    {
        $cut = function (mixed $v, int $max): string {
            if (!is_string($v)) return '';
            return mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $v)), 0, $max);
        };
        $point = function (mixed $rawPoint) use ($cut): ?array {
            if (!is_array($rawPoint)) return null;
            $kind = $cut($rawPoint['kind'] ?? '', 20);
            if (!in_array($kind, ['utm', 'ad', 'referrer', 'direct', 'legacy'], true)) $kind = '';
            $at = $rawPoint['at'] ?? 0;
            return [
                'label' => $cut($rawPoint['label'] ?? '', 255) ?: 'Прямой заход',
                'kind' => $kind,
                'source' => $cut($rawPoint['source'] ?? '', 120),
                'medium' => $cut($rawPoint['medium'] ?? '', 120),
                'campaign' => $cut($rawPoint['campaign'] ?? '', 160),
                'content' => $cut($rawPoint['content'] ?? '', 160),
                'term' => $cut($rawPoint['term'] ?? '', 160),
                'clickId' => in_array($rawPoint['clickId'] ?? '', ['yclid', 'gclid', 'fbclid'], true) ? $rawPoint['clickId'] : '',
                'referrer' => $cut($rawPoint['referrer'] ?? '', 500),
                'landing' => $cut($rawPoint['landing'] ?? '', 300),
                'at' => is_int($at) && $at > 0 ? $at : 0,
            ];
        };
        if (!is_array($raw)) return ['first' => null, 'last' => null, 'clientId' => '', 'sessionId' => '', 'events' => []];
        $clientId = $cut($raw['clientId'] ?? '', 64);
        if ($clientId !== '' && !preg_match('/^[\w.-]+$/', $clientId)) $clientId = '';
        $sessionId = $cut($raw['sessionId'] ?? '', 36);
        if ($sessionId !== '' && !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $sessionId)) $sessionId = '';
        $events = [];
        $allowed = ['page', 'bouquet_click', 'view_bouquet', 'phone_click', 'messenger_click', 'add_to_cart', 'cart_view',
            'checkout_start', 'checkout', 'delivery_method', 'checkout_field', 'validation_error', 'order_submit', 'order_error'];
        foreach (array_slice(is_array($raw['events'] ?? null) ? $raw['events'] : [], -60) as $event) {
            if (!is_array($event) || !in_array($event['type'] ?? '', $allowed, true)) continue;
            $at = $event['at'] ?? 0;
            $e = [
                'type' => $event['type'],
                'path' => $cut($event['path'] ?? '', 300),
                'name' => $cut($event['name'] ?? '', 160),
                'at' => is_int($at) && $at > 0 ? $at : 0,
            ];
            $eventId = $cut($event['id'] ?? '', 36);
            if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $eventId)) $e['id'] = $eventId;
            if (isset($event['bouquetId']) && is_int($event['bouquetId']) && $event['bouquetId'] > 0) $e['bouquetId'] = $event['bouquetId'];
            foreach (['size', 'method', 'shop', 'field'] as $key) {
                if (($value = $cut($event[$key] ?? '', 160)) !== '') $e[$key] = $value;
            }
            $events[] = $e;
        }
        return ['first' => $point($raw['first'] ?? null), 'last' => $point($raw['last'] ?? null), 'clientId' => $clientId, 'sessionId' => $sessionId, 'events' => $events];
    }

    // Проверка заявки из браузера (как orderSchema в checkout.ts).
    // Удачно — ['ok' => true, 'order' => чистые данные]; иначе ['ok' => false, 'error', 'field'].
    public static function validate(mixed $raw): array
    {
        $bad = fn (string $error, string $field = '') => ['ok' => false, 'error' => $error, 'field' => $field];
        if (!is_array($raw)) return $bad('Не получилось прочитать заказ, обновите страницу');
        $bool = fn (string $key) => ($raw[$key] ?? false) === true;

        $cart = self::parseCart($raw['cart'] ?? null);
        if ($cart === null) return $bad('Корзина устарела, обновите страницу', 'cart');
        if (!$cart['lines']) return $bad('Корзина пуста', 'cart.lines');
        $method = $raw['method'] ?? null;
        if (!in_array($method, ['DELIVERY', 'PICKUP'], true)) return $bad('Выберите доставку или самовывоз', 'method');

        $fields = ['address' => 300, 'district' => 40, 'apartment' => 20, 'entrance' => 20, 'floor' => 20, 'shop' => 40,
            'slot' => 20, 'customerName' => 100, 'recipientName' => 100, 'recipientPhone' => 30, 'comment' => 1000, 'source' => 100, 'date' => 10, 'customerPhone' => 40];
        // Имена, район и части адреса — без пробелов по краям (как .trim() в схеме)
        $trimmed = ['district', 'apartment', 'entrance', 'floor', 'customerName', 'recipientName'];
        $o = ['cart' => $cart, 'method' => $method];
        foreach ($fields as $k => $max) {
            $v = $raw[$k] ?? '';
            if (!is_string($v)) return $bad('Обновите страницу и попробуйте ещё раз', $k);
            if (in_array($k, $trimmed, true)) $v = trim($v);
            if (mb_strlen($v) > $max) return $bad('Слишком длинный текст, сократите', $k);
            $o[$k] = $v;
        }
        $o['attribution'] = self::parseAttribution($raw['attribution'] ?? null);
        // Новая атрибуция надёжнее старого поля source. Для старых вкладок оставляем прежний fallback.
        $lastSource = $o['attribution']['last']['label'] ?? '';
        if ($lastSource !== '') $o['source'] = mb_substr($lastSource, 0, 100);
        if ($o['source'] === '') $o['source'] = 'Прямой заход';
        foreach (['addressUnknown', 'callRecipient', 'anonymous'] as $k) $o[$k] = $bool($k);

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $o['date'])) return $bad('Выберите дату', 'date');
        if ($o['customerName'] === '') return $bad('Укажите ваше имя', 'customerName');
        $o['customerPhone'] = preg_replace('/[^\d+]/', '', $o['customerPhone']);
        if (!preg_match('/^\+?\d{9,13}$/', $o['customerPhone'])) return $bad('Проверьте номер телефона', 'customerPhone');
        if (!in_array($raw['payment'] ?? null, self::PAYMENTS, true)) return $bad('Выберите способ оплаты', 'payment');
        $o['payment'] = $raw['payment'];
        if ($o['payment'] === 'SHOP' && $method !== 'PICKUP') return $bad('Оплата в магазине — только при самовывозе', 'payment');
        // Самовывоз забирает сам покупатель: получателю не звоним, «от кого» не скрываем (решение владельца 2026-10-25)
        if ($method === 'PICKUP') {
            $o['callRecipient'] = $o['anonymous'] = false;
            $o['recipientName'] = $o['recipientPhone'] = '';
        }
        $o['company'] = null;
        if ($o['payment'] === 'INVOICE') {
            $c = self::parseCompany($raw['company'] ?? null);
            if (!$c['ok']) return $c;
            $o['company'] = $c['company'];
        }
        // Согласие на обработку персональных данных (закон № 99-З), галочка в корзине. Сохранять отдельно не нужно: без него заказа нет.
        if (!$bool('consent')) return $bad('Отметьте согласие на обработку персональных данных', 'consent');

        // Один ключ на одно оформление: повтор запроса (двойной клик, обрыв связи) вернёт уже созданный заказ.
        $key = $raw['idempotencyKey'] ?? null;
        if ($key !== null && (!is_string($key) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $key))) {
            return $bad('Обновите страницу и попробуйте ещё раз');
        }
        $o['idempotencyKey'] = $key;

        if ($method === 'DELIVERY' && !$o['addressUnknown'] && mb_strlen(trim($o['address'])) <= 3) return $bad('Укажите адрес доставки', 'address');
        if ($method === 'DELIVERY' && $o['addressUnknown'] && strlen(preg_replace('/\D/', '', $o['recipientPhone'])) < 9) {
            return $bad('Укажите телефон получателя: по нему уточним адрес', 'recipientPhone');
        }
        return ['ok' => true, 'order' => $o];
    }

    // Реквизиты организации для безнала: одним текстом, как их обычно присылают (решение владельца 2026-10-25).
    // Проверяем только, что текст не пустой и в нём есть УНП (9 цифр подряд). → ['ok' => true, 'company' => ['text' => …]] | ошибка
    public static function parseCompany(mixed $raw): array
    {
        $bad = fn (string $error) => ['ok' => false, 'error' => $error, 'field' => 'company'];
        $text = is_array($raw) ? ($raw['text'] ?? '') : $raw;
        if (!is_string($text)) return $bad('Укажите реквизиты компании');
        $text = trim(preg_replace("/[ \t]+/u", ' ', str_replace("\r", '', $text)));
        if (mb_strlen($text) > 2000) return $bad('Слишком длинный текст, сократите');
        if (mb_strlen($text) < 20) return $bad('Укажите реквизиты компании: название, УНП, адрес, расчётный счёт и банк');
        if (!preg_match('/(?<!\d)\d{9}(?!\d)/', $text)) return $bad('В реквизитах не хватает УНП (9 цифр)');
        return ['ok' => true, 'company' => ['text' => $text]];
    }

    // Первая строка реквизитов (обычно название) — для списка заказов
    public static function companyTitle(?array $c): string
    {
        return mb_strimwidth(trim((string) strtok(($c['text'] ?? '') . "\n", "\n")), 0, 60, '…');
    }

    // Создать заказ. → ['ok' => true, 'number', 'token', 'id', 'new' (false — это повтор уже созданного)]
    //                 | ['ok' => false, 'error', 'field'?, 'removed'?]
    public static function createOrder(mixed $raw, ?int $now = null): array
    {
        $v = self::validate($raw);
        if (!$v['ok']) return $v;
        $o = $v['order'];
        if ($o['idempotencyKey'] && ($existing = self::byKey($o['idempotencyKey']))) return $existing;

        $shopSettings = Settings::get('shop');
        $cfg = Settings::get('delivery');
        $unknown = $o['method'] === 'DELIVERY' && $o['addressUnknown'];
        $lead = $shopSettings['leadHours'];
        $season = DeliveryDays::rules();
        if ($unknown ? !Slots::isDateAllowed($o['date'], $lead, $now, $season) : !Slots::isSlotAllowed($o['date'], $o['slot'], $lead, $now, $season, $o['method'] === 'PICKUP')) {
            return ['ok' => false, 'error' => $unknown ? 'На этот день уже не успеваем, выберите другой' : 'Это время уже недоступно, выберите другое', 'field' => 'slot'];
        }

        // Доставку считаем по месту, которое покупатель выбрал на карте или кнопкой зоны (решение владельца 2026-10-23).
        // Выбор и адрес вместе видны в заказе: при подтверждении их сверяют, а оплату покупатель вносит
        // только после подтверждения.
        $place = null;
        if ($o['method'] === 'DELIVERY' && !$unknown) {
            $place = self::parsePlace($raw['place'] ?? null, $o['district']);
            if (!$place) return ['ok' => false, 'error' => 'Выберите на карте, куда везти', 'field' => 'address'];
        }

        $t = self::totals($o['cart'], $o['method'], $place, $o['date']);
        if ($place && ($t['quote']['ok'] ?? false)) $o['district'] = Delivery::placeLabel($place, $t['quote'], self::deliveryConfig($t['priced']['onlyShop'], $o['date']));
        if ($t['priced']['removed']) {
            return ['ok' => false, 'error' => 'Часть букетов закончилась, корзина обновлена. Проверьте заказ ещё раз', 'removed' => $t['priced']['removed']];
        }
        if (!$t['priced']['lines']) return ['ok' => false, 'error' => 'Корзина пуста'];
        if ($t['priced']['conflict']) {
            return ['ok' => false, 'error' => 'В корзине букеты из разных магазинов (' . mb_strtolower(implode(' и ', $t['priced']['conflict'])) . '). Оформите их отдельными заказами или позвоните нам', 'field' => 'cart'];
        }
        if ($o['method'] === 'DELIVERY' && !$unknown && !($t['quote']['ok'] ?? false)) {
            return ['ok' => false, 'error' => 'Сюда мы не возим. Позвоните нам, что-нибудь придумаем', 'field' => 'address'];
        }

        $only = $t['priced']['onlyShop'];
        if ($only !== '' && in_array($only, array_column($cfg['shops'], 'code'), true)) {
            $shopCode = $only; // букет «только из Уручья»: и самовывоз, и доставка — оттуда
        } elseif ($o['method'] === 'PICKUP') {
            $shopCode = $cfg['shops'][0]['code'];
            foreach ($cfg['shops'] as $s) if ($s['code'] === $o['shop']) $shopCode = $s['code'];
        } else {
            // Кнопка зоны — без точки: магазин по умолчанию первый, флорист поменяет при подтверждении
            $shopCode = !empty($t['quote']['shop']) ? $t['quote']['shop']['code'] : $cfg['shops'][0]['code'];
        }
        $q = $t['quote'];
        // замены для флориста — уже зная, какой филиал собирает (цветок «только из Уручья» в Малиновке заменяют)
        $swaps = array_column(self::priceCart($o['cart'], $shopCode)['lines'], 'swaps');

        try {
            $id = Db::tx(function () use ($o, $t, $q, $unknown, $shopCode, $swaps) {
                $id = Db::insert('orders', [
                    'customerName' => $o['customerName'],
                    'customerPhone' => $o['customerPhone'],
                    'recipientName' => $o['recipientName'],
                    'recipientPhone' => $o['recipientPhone'],
                    'callRecipient' => (int) $o['callRecipient'],
                    'anonymous' => (int) $o['anonymous'],
                    // текст открытки — только если открытку добавили (она по желанию, решение 2026-11-06)
                    'cardText' => in_array('card', array_column($t['priced']['addons'], 'code'), true) ? $o['cart']['cardText'] : '',
                    'comment' => $o['comment'],
                    'source' => $o['source'],
                    'sourceFirst' => mb_substr($o['attribution']['first']['label'] ?? $o['source'], 0, 255),
                    'sourceLast' => mb_substr($o['attribution']['last']['label'] ?? $o['source'], 0, 255),
                    'metrikaClientId' => $o['attribution']['clientId'],
                    'journey' => Db::json($o['attribution']),
                    'deliveryMethod' => $o['method'],
                    'address' => $o['method'] === 'DELIVERY' && !$unknown ? Text::fullAddress($o) : '',
                    'addressUnknown' => (int) $unknown,
                    'shop' => $shopCode,
                    'deliveryZone' => ($q['ok'] ?? false) && !isset($q['area']) ? $q['zone'] : null,
                    'distanceKm' => ($q['ok'] ?? false) ? $q['km'] : null,
                    'deliveryDate' => $o['date'],
                    'deliverySlot' => $unknown ? '' : $o['slot'],
                    'paymentMethod' => $o['payment'],
                    'company' => $o['company'] ? json_encode($o['company'], JSON_UNESCAPED_UNICODE) : null,
                    'itemsKop' => $t['priced']['bouquetsKop'] + $t['priced']['addonsKop'],
                    'discountKop' => $t['discountKop'],
                    'deliveryKop' => $t['deliveryKop'],
                    'totalKop' => $t['totalKop'],
                    // Второй такой же запрос, пришедший одновременно, упрётся в уникальный ключ (см. catch ниже).
                    'idempotencyKey' => $o['idempotencyKey'],
                ]);
                Db::exec('UPDATE orders SET number = 10000 + id WHERE id = ?', [$id]);
                foreach ($t['priced']['lines'] as $n => $l) {
                    Db::insert('order_items', ['orderId' => $id, 'bouquetId' => $l['bouquetId'], 'name' => $l['name'], 'size' => $l['size'],
                        'composition' => $l['composition'], 'swaps' => mb_substr($swaps[$n] ?? $l['swaps'], 0, 500), 'onlyShop' => mb_substr(trim(($l['preorder'] ? 'По предзаказу. ' : '') . $l['onlyShopLabel']), 0, 80), 'qty' => $l['qty'], 'priceKop' => $l['priceKop']]);
                }
                foreach ($t['priced']['addons'] as $a) {
                    Db::insert('order_items', ['orderId' => $id, 'addonId' => $a['addonId'], 'name' => $a['name'], 'composition' => '',
                        'qty' => $a['qty'], 'priceKop' => $a['priceKop']]);
                }
                return $id;
            });
        } catch (Throwable $e) {
            if ($o['idempotencyKey'] && Db::isDuplicate($e) && ($existing = self::byKey($o['idempotencyKey']))) return $existing;
            throw $e;
        }
        $number = 10000 + $id;
        // Аналитика идёт только после фиксации заказа: даже недоступная таблица аналитики
        // не должна откатить или задержать реальный заказ покупателя.
        if (($o['attribution']['sessionId'] ?? '') !== '') {
            try {
                Journey::record($o['attribution']);
                Journey::markOrder($o['attribution']['sessionId'], $number);
            } catch (Throwable $e) {
                app_log('Не удалось связать путь посетителя с заказом: ' . $e->getMessage());
            }
        }
        return ['ok' => true, 'number' => $number, 'token' => Auth::orderToken($number), 'id' => $id, 'new' => true];
    }

    private static function byKey(string $key): ?array
    {
        $r = Db::one('SELECT id, number FROM orders WHERE idempotencyKey = ?', [$key]);
        if (!$r) return null;
        return ['ok' => true, 'number' => (int) $r['number'], 'token' => Auth::orderToken((int) $r['number']), 'id' => (int) $r['id'], 'new' => false];
    }

    // Заказ с позициями для страницы «Заказ принят», письма и Telegram. Нет — null.
    public static function order(string $where, array $params): ?array
    {
        $o = Db::one("SELECT * FROM orders WHERE $where", $params);
        if (!$o) return null;
        foreach (['id', 'number', 'itemsKop', 'discountKop', 'deliveryKop', 'totalKop', 'notifyAttempts', 'emailAttempts'] as $k) $o[$k] = (int) $o[$k];
        foreach (['callRecipient', 'anonymous', 'addressUnknown', 'paid'] as $k) $o[$k] = (bool) $o[$k];
        $o['company'] = isset($o['company']) ? Db::fromJson($o['company'], null) : null;
        $o['deliveryZone'] = $o['deliveryZone'] === null ? null : (int) $o['deliveryZone'];
        $o['items'] = array_map(fn ($i) => [
            'id' => (int) $i['id'], 'bouquetId' => $i['bouquetId'] === null ? null : (int) $i['bouquetId'], 'name' => $i['name'],
            'size' => $i['size'], 'composition' => $i['composition'], 'swaps' => $i['swaps'] ?? '', 'onlyShop' => $i['onlyShop'] ?? '', 'qty' => (int) $i['qty'], 'priceKop' => (int) $i['priceKop'],
        ], Db::all('SELECT * FROM order_items WHERE orderId = ? ORDER BY id', [$o['id']]));
        return $o;
    }
}
