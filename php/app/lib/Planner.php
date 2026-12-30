<?php
// Единый слой планировщика: заказы сайта не копируются, а читаются из orders;
// ручные заказы из Telegram хранятся в planner_orders. На экране они выглядят одинаково.
final class Planner
{
    public const STATUS = [
        'CONFIRMED' => 'Передан филиалу',
        'ASSEMBLED' => 'Собран',
        'PHOTO_SENT' => 'Согласован',
        'ON_THE_WAY' => 'В пути',
        'DONE' => 'Доставлен',
        'CANCELLED' => 'Отменён',
    ];

    public static function pickupPayable(int $goodsKop): int
    {
        return $goodsKop - Delivery::pickupDiscountKop($goodsKop, Settings::get('delivery'));
    }

    public static function balance(array $card): ?int
    {
        if ($card['status'] === 'CANCELLED') return null;
        if ($card['paid']) return 0;
        if ($card['payableKop'] === null) return null;
        return max(0, $card['payableKop'] - (int) $card['prepaymentKop']);
    }

    public static function isShop(): bool
    {
        return (Auth::user()['role'] ?? '') === 'shop';
    }

    public static function shopScope(): string
    {
        return self::isShop() ? (string) (Auth::user()['shop'] ?? '') : '';
    }

    public static function canEdit(): bool
    {
        return !self::isShop();
    }

    public static function canCreate(): bool
    {
        return self::isShop() || self::canEdit();
    }

    public static function isShopOrder(array $card): bool
    {
        return $card['type'] === 'MANUAL' && ($card['source'] ?? '') === 'Заказ магазина';
    }

    public static function referencePhotos(array $row, string $type): array
    {
        $json = $type === 'SITE' ? ($row['plannerPhotos'] ?? null) : ($row['photos'] ?? null);
        $legacy = (string) ($type === 'SITE' ? ($row['plannerPhoto'] ?? '') : ($row['photo'] ?? ''));
        $photos = Db::fromJson($json, []);
        if (!is_array($photos)) $photos = [];
        if (!$photos && $legacy !== '') $photos[] = $legacy;
        return array_values(array_unique(array_filter($photos, fn ($p) => is_string($p) && $p !== '')));
    }

    public static function validShop(string $shop): bool
    {
        return in_array($shop, array_column(Settings::get('delivery')['shops'], 'code'), true);
    }

    public static function history(string $type, int $id, string $action, string $summary, array $changes = []): void
    {
        $u = Auth::user() ?? [];
        Db::insert('planner_history', [
            'orderType' => $type,
            'orderId' => $id,
            'action' => $action,
            'summary' => mb_substr($summary, 0, 500),
            'changes' => $changes ? Db::json($changes) : null,
            'userId' => $u['id'] ?? null,
            'userName' => (string) ($u['name'] ?? 'Основной пароль'),
        ]);
    }

    public static function historyRows(string $type, int $id): array
    {
        return Db::all('SELECT * FROM planner_history WHERE orderType = ? AND orderId = ? ORDER BY id DESC', [$type, $id]);
    }

    public static function siteItems(int $orderId): string
    {
        $items = Db::all('SELECT name, size, qty, composition, swaps, onlyShop FROM order_items WHERE orderId = ? ORDER BY id', [$orderId]);
        $out = [];
        foreach ($items as $i) {
            $line = $i['name'] . ($i['size'] ? ', ' . $i['size'] : '') . ((int) $i['qty'] > 1 ? ' × ' . $i['qty'] : '');
            if ($i['composition']) $line .= "\n" . $i['composition'];
            if (!empty($i['swaps'])) $line .= "\nЗамена: " . $i['swaps'];
            if (!empty($i['onlyShop'])) $line .= "\n" . $i['onlyShop'];
            $out[] = $line;
        }
        return implode("\n\n", $out);
    }

    public static function siteProductPhoto(int $orderId): string
    {
        $rows = Db::all('SELECT b.photos FROM order_items i JOIN bouquets b ON b.id = i.bouquetId WHERE i.orderId = ? AND i.bouquetId IS NOT NULL ORDER BY i.id', [$orderId]);
        foreach ($rows as $row) {
            $photos = Db::fromJson($row['photos'] ?? null, []);
            if (is_array($photos) && !empty($photos[0]) && is_string($photos[0])) return Uploads::url($photos[0]);
        }
        return '';
    }

    private static function siteCard(array $o): array
    {
        $items = trim((string) ($o['plannerItems'] ?? '')) ?: self::siteItems((int) $o['id']);
        $autoPhoto = self::siteProductPhoto((int) $o['id']);
        $photos = self::referencePhotos($o, 'SITE');
        return [
            'type' => 'SITE', 'id' => (int) $o['id'], 'number' => (string) $o['number'], 'status' => $o['status'],
            'date' => $o['deliveryDate'], 'time' => $o['deliverySlot'], 'shop' => $o['shop'], 'method' => $o['deliveryMethod'],
            'items' => $items, 'address' => $o['address'], 'customerName' => $o['customerName'], 'customerPhone' => $o['customerPhone'],
            'recipientName' => $o['recipientName'], 'recipientPhone' => $o['recipientPhone'],
            'source' => trim((string) ($o['plannerSource'] ?? '')) ?: (trim((string) ($o['sourceLast'] ?? '')) ?: (trim((string) ($o['source'] ?? '')) ?: 'Сайт')),
            'payableKop' => (int) $o['totalKop'],
            'courier' => (string) ($o['plannerCourier'] ?? ''), 'bouquetKop' => (int) $o['itemsKop'],
            'deliveryKop' => (int) $o['deliveryKop'], 'prepaymentKop' => $o['prepaymentKop'] ?? null, 'paid' => (bool) $o['paid'],
            'comment' => (string) ($o['comment'] ?? ''),
            'photo' => ($photos[0] ?? '') ?: $autoPhoto, 'photos' => $photos ?: ($autoPhoto ? [$autoPhoto] : []), 'customPhoto' => (string) ($photos[0] ?? ''),
            'changedAt' => $o['plannerChangedAt'], 'needsClarification' => false,
            'acceptedAt' => $o['shopAcceptedAt'] ?? null,
            'href' => '/admin/planner/site/' . $o['id'], 'siteOrderId' => (int) $o['id'],
        ];
    }

    private static function manualCard(array $o): array
    {
        $items = $o['items'] === 'Что собрать — уточнить' ? '' : $o['items'];
        $photos = self::referencePhotos($o, 'MANUAL');
        return [
            'type' => 'MANUAL', 'id' => (int) $o['id'], 'number' => 'Р-' . $o['number'], 'status' => $o['status'],
            'date' => $o['executionDate'], 'time' => $o['executionTime'], 'shop' => $o['shop'], 'method' => $o['deliveryMethod'],
            'items' => $items, 'address' => $o['address'], 'customerName' => $o['customerName'], 'customerPhone' => $o['customerPhone'],
            'recipientName' => $o['recipientName'], 'recipientPhone' => $o['recipientPhone'],
            'source' => trim((string) ($o['source'] ?? '')) ?: 'Вручную', 'courier' => (string) ($o['courier'] ?? ''),
            'payableKop' => ($o['deliveryMethod'] ?? '') === 'PICKUP'
                ? ($o['pickupPayableKop'] ?? null)
                : (isset($o['totalKop']) ? (int) $o['totalKop'] + (int) ($o['deliveryKop'] ?? 0) : null),
            'bouquetKop' => $o['totalKop'] ?? null, 'deliveryKop' => $o['deliveryKop'] ?? null,
            'prepaymentKop' => $o['prepaymentKop'] ?? null, 'paid' => (bool) $o['paid'],
            'comment' => (string) ($o['comment'] ?? ''),
            'photo' => (string) ($photos[0] ?? ''), 'photos' => $photos, 'customPhoto' => (string) ($photos[0] ?? ''), 'changedAt' => $o['changedAt'],
            'acceptedAt' => $o['shopAcceptedAt'] ?? null,
            'needsClarification' => !$o['executionDate'] || !$o['shop'], 'href' => '/admin/planner/manual/' . $o['id'], 'siteOrderId' => null,
        ];
    }

    public static function cards(?string $from, ?string $to, string $shop = '', string $status = '', string $method = '', bool $clarify = false): array
    {
        $scope = self::shopScope();
        if ($scope !== '') $shop = $scope;
        $cards = [];
        $where = ["status <> 'NEW'"];
        $params = [];
        if (!$clarify) {
            $where[] = 'plannerShopAssigned = 1';
            if ($from !== null) { $where[] = 'deliveryDate >= ?'; $params[] = $from; }
            if ($to !== null) { $where[] = 'deliveryDate <= ?'; $params[] = $to; }
        } else {
            $where[] = '0'; // заказы сайта всегда имеют дату; уточнение филиала остаётся в обычном списке сайта
        }
        if ($shop !== '') { $where[] = 'shop = ?'; $params[] = $shop; }
        if ($status !== '') { $where[] = 'status = ?'; $params[] = $status; }
        if ($method !== '') { $where[] = 'deliveryMethod = ?'; $params[] = $method; }
        foreach (Db::all('SELECT * FROM orders WHERE ' . implode(' AND ', $where), $params) as $o) $cards[] = self::siteCard($o);

        $where = [];
        $params = [];
        if ($clarify) {
            $where[] = '(executionDate IS NULL OR shop = \'\')';
        } else {
            $where[] = 'executionDate IS NOT NULL';
            $where[] = "shop <> ''";
            if ($from !== null) { $where[] = 'executionDate >= ?'; $params[] = $from; }
            if ($to !== null) { $where[] = 'executionDate <= ?'; $params[] = $to; }
        }
        if ($shop !== '') { $where[] = 'shop = ?'; $params[] = $shop; }
        if ($status !== '') { $where[] = 'status = ?'; $params[] = $status; }
        if ($method !== '') { $where[] = 'deliveryMethod = ?'; $params[] = $method; }
        foreach (Db::all('SELECT * FROM planner_orders WHERE ' . implode(' AND ', $where ?: ['1']), $params) as $o) $cards[] = self::manualCard($o);

        usort($cards, fn ($a, $b) => self::queueKey($a) <=> self::queueKey($b));
        return $cards;
    }

    private static function startTime(?string $slot): ?string
    {
        if (!preg_match('/(?<!\d)([01]?\d|2[0-3])[:.]([0-5]\d)(?!\d)/u', (string) $slot, $match)) return null;
        return sprintf('%02d:%02d', $match[1], $match[2]);
    }

    public static function startsAt(array $card): ?int
    {
        $time = self::startTime($card['time']);
        if (!$card['date'] || !$time) return null;
        return (new DateTimeImmutable($card['date'] . ' ' . $time, new DateTimeZone('Europe/Minsk')))->getTimestamp();
    }

    public static function queueKey(array $card): string
    {
        $priority = match ($card['status']) {
            'DONE' => 2,
            'CANCELLED' => 3,
            'ASSEMBLED', 'PHOTO_SENT', 'ON_THE_WAY' => 1,
            default => 0,
        };
        $time = self::startTime($card['time']) ?? '99:99';
        return implode('|', [$priority, $card['date'] ?: '9999-12-31', $time, $card['type'], sprintf('%010d', $card['id'])]);
    }

    public static function get(string $type, int $id): ?array
    {
        $row = $type === 'SITE' ? Db::one('SELECT * FROM orders WHERE id = ?', [$id]) : Db::one('SELECT * FROM planner_orders WHERE id = ?', [$id]);
        if (!$row) return null;
        $card = $type === 'SITE' ? self::siteCard($row) : self::manualCard($row);
        if (self::isShop()) {
            $allowed = $card['shop'] === self::shopScope()
                && !empty($card['date'])
                && ($type === 'MANUAL' || ((int) ($row['plannerShopAssigned'] ?? 0) === 1 && $row['status'] !== 'NEW'));
            if (!$allowed) Http::abort(403, 'Этот заказ назначен другому филиалу.');
        }
        return ['row' => $row, 'card' => $card];
    }

    // Без внешних сервисов: достаём только явно написанные факты. Администратор всегда проверяет черновик.
    public static function parseText(string $source, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable('now', new DateTimeZone('Europe/Minsk'));
        $text = trim(preg_replace('/\r\n?/', "\n", $source));
        $low = mb_strtolower($text);
        $out = ['executionDate' => '', 'executionTime' => '', 'shop' => '', 'deliveryMethod' => '', 'items' => '',
            'customerName' => '', 'customerPhone' => '', 'recipientName' => '', 'recipientPhone' => '', 'address' => '',
            'total' => '', 'prepayment' => '', 'paid' => false, 'cardText' => '', 'comment' => '', 'sourceText' => $text,
            'source' => '', 'courier' => '', 'unclear' => []];

        if (preg_match('/\bсегодня\b/u', $low)) $out['executionDate'] = $now->format('Y-m-d');
        elseif (preg_match('/\bзавтра\b/u', $low)) $out['executionDate'] = $now->modify('+1 day')->format('Y-m-d');
        elseif (preg_match('/\b(\d{1,2})[.\/-](\d{1,2})(?:[.\/-](\d{2,4}))?\b/u', $low, $m)) {
            $year = empty($m[3]) ? (int) $now->format('Y') : (int) $m[3];
            if ($year < 100) $year += 2000;
            if (checkdate((int) $m[2], (int) $m[1], $year)) $out['executionDate'] = sprintf('%04d-%02d-%02d', $year, $m[2], $m[1]);
        } else {
            $months = ['январ' => 1, 'феврал' => 2, 'март' => 3, 'апрел' => 4, 'мая' => 5, 'май' => 5, 'июн' => 6,
                'июл' => 7, 'август' => 8, 'сентябр' => 9, 'октябр' => 10, 'ноябр' => 11, 'декабр' => 12];
            foreach ($months as $word => $month) if (preg_match('/\b(\d{1,2})\s+' . $word . '[а-я]*\b/u', $low, $m)) {
                $year = (int) $now->format('Y');
                if (checkdate($month, (int) $m[1], $year)) $out['executionDate'] = sprintf('%04d-%02d-%02d', $year, $month, $m[1]);
                break;
            }
        }
        if (preg_match('/\b(?:с\s*)?(\d{1,2})[:.](\d{2})\s*(?:[-–—]|до)\s*(\d{1,2})[:.](\d{2})\b/u', $low, $m)) {
            $out['executionTime'] = sprintf('%02d:%02d–%02d:%02d', $m[1], $m[2], $m[3], $m[4]);
        } elseif (preg_match('/\b(?:к|на|в)\s*(\d{1,2})(?::(\d{2}))?\b/u', $low, $m)) {
            $out['executionTime'] = sprintf('%02d:%02d', $m[1], $m[2] ?? 0);
        }
        if (preg_match('/\b(уруч|независимости|168\/1|ур\b)/u', $low)) $out['shop'] = 'uruchye';
        elseif (preg_match('/\b(малинов|чечота|чечета|малина)\b/u', $low)) $out['shop'] = 'malinovka';
        if (str_contains($low, 'самовывоз')) $out['deliveryMethod'] = 'PICKUP';
        elseif (str_contains($low, 'достав') || str_contains($low, 'курьер')) $out['deliveryMethod'] = 'DELIVERY';
        if (preg_match('/(?:\+?375|80)\s*\(?\d{2}\)?(?:[\s-]*\d){7}/u', $text, $m)) $out['customerPhone'] = trim($m[0]);
        if (preg_match('/адрес\s*[:\-]?\s*(.+?)(?=\s+(?:телефон|тел\.?|сумма|итого|стоимость|открытка)\s*[:\-]?|$)/ui', $text, $m)) {
            $out['address'] = trim($m[1], " \t\n\r\0\x0B.;");
        } elseif (preg_match('/((?:ул\.|улица|проспект|пр\.|переулок|пер\.)\s*[^\n.;]+(?:,\s*\d+[а-яa-z\/-]*)?)/ui', $text, $m)) {
            $out['address'] = trim($m[1]);
        }
        if (preg_match('/(?:сумма|итого|стоимость)\s*[:\-]?\s*(\d+(?:[.,]\d{1,2})?)/ui', $text, $m)) $out['total'] = str_replace(',', '.', $m[1]);
        if (preg_match('/(?:предоплата|аванс)\s*[:\-]?\s*(\d+(?:[.,]\d{1,2})?)/ui', $text, $m)) $out['prepayment'] = str_replace(',', '.', $m[1]);
        if (preg_match('/(?:открытка|текст открытки)\s*[:\-]\s*([^\n]+)/ui', $text, $m)) $out['cardText'] = trim($m[1]);

        // Telegram-сообщения часто приходят одной строкой. Делим её на смысловые
        // фразы, чтобы в поле состава не попадали адрес, телефон и сумма.
        $lines = preg_split('/(?:\n+|(?<=[.!?;])\s+)/u', $text) ?: [];
        $itemLines = array_values(array_filter(array_map(function ($line) {
            return trim($line, " \t\n\r\0\x0B.;");
        }, $lines), function ($line) {
            $l = mb_strtolower($line);
            return preg_match('/(букет|роз|цвет|композиц|корзин|пион|тюльпан|гортенз|хризант|эустом|альстромер|\d+\s*шт)/u', $l)
                && !preg_match('/^(адрес|телефон|тел\.?|дата|время|доставка|самовывоз|сумма|итого|стоимость)/u', $l);
        }));
        $out['items'] = implode("\n", $itemLines);
        // Состав можно не указывать: пустое поле означает обычный стандартный заказ.
        foreach (['executionDate' => 'Дата', 'shop' => 'Филиал'] as $key => $label) if ($out[$key] === '') $out['unclear'][] = $key;
        if ($out['deliveryMethod'] === '') $out['unclear'][] = 'deliveryMethod';
        return $out;
    }
}
