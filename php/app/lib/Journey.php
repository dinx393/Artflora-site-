<?php
// Собственная анонимная аналитика воронки. В отличие от Метрики работает и без согласия на
// сторонние cookie. Не принимает IP, user-agent, имена, телефоны, адреса и значения полей.
final class Journey
{
    public const DAYS = 60;
    public const MAX_EVENTS = 200;
    private const TYPES = [
        'page', 'bouquet_click', 'view_bouquet', 'phone_click', 'messenger_click',
        'add_to_cart', 'cart_view', 'checkout_start', 'checkout', 'delivery_method',
        'checkout_field', 'validation_error', 'order_submit', 'order_error', 'order_success',
        'engaged',
    ];

    private static function cut(mixed $value, int $max): string
    {
        if (!is_string($value)) return '';
        return mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', $value)), 0, $max);
    }

    private static function uuid(mixed $value): string
    {
        if (!is_string($value)) return '';
        $value = strtolower(trim($value));
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $value) ? $value : '';
    }

    private static function point(mixed $raw): ?array
    {
        if (!is_array($raw)) return null;
        return [
            'label' => self::cut($raw['label'] ?? '', 255) ?: 'Прямой заход',
            'source' => self::cut($raw['source'] ?? '', 120),
            'campaign' => self::cut($raw['campaign'] ?? '', 160),
            'content' => self::cut($raw['content'] ?? '', 160),
            'landing' => self::cut($raw['landing'] ?? '', 300),
        ];
    }

    // Чистые данные API или null. Публично для тестов и обработчика заказа.
    public static function parse(mixed $raw): ?array
    {
        if (!is_array($raw) || !($sessionId = self::uuid($raw['sessionId'] ?? null))) return null;
        $clientId = self::cut($raw['clientId'] ?? '', 64);
        if ($clientId !== '' && !preg_match('/^[\w.-]+$/', $clientId)) $clientId = '';
        $events = [];
        foreach (array_slice(is_array($raw['events'] ?? null) ? $raw['events'] : [], -20) as $rawEvent) {
            if (!is_array($rawEvent) || !in_array($rawEvent['type'] ?? '', self::TYPES, true)) continue;
            $eventKey = self::uuid($rawEvent['id'] ?? null);
            if ($eventKey === '') continue;
            $type = $rawEvent['type'] === 'checkout' ? 'checkout_start' : $rawEvent['type'];
            $event = [
                'id' => $eventKey,
                'type' => $type,
                'path' => self::cut($rawEvent['path'] ?? '', 300),
                'name' => self::cut($rawEvent['name'] ?? '', 200),
                'size' => self::cut($rawEvent['size'] ?? '', 20),
                'method' => self::cut($rawEvent['method'] ?? '', 30),
                'shop' => self::cut($rawEvent['shop'] ?? '', 40),
                'field' => self::cut($rawEvent['field'] ?? '', 60),
                'at' => is_int($rawEvent['at'] ?? null) ? $rawEvent['at'] : 0,
            ];
            $bouquetId = $rawEvent['bouquetId'] ?? null;
            $event['bouquetId'] = is_int($bouquetId) && $bouquetId > 0 ? $bouquetId : null;
            $events[] = $event;
        }
        return [
            'sessionId' => $sessionId,
            'visitorId' => self::uuid($raw['visitorId'] ?? null),
            'first' => self::point($raw['first'] ?? null),
            'last' => self::point($raw['last'] ?? null),
            'clientId' => $clientId,
            'storageOk' => !empty($raw['storageOk']),
            'webdriver' => !empty($raw['webdriver']),
            'events' => $events,
        ];
    }

    private static function robotReason(bool $webdriver): string
    {
        if ($webdriver) return 'webdriver';
        $ua = mb_strtolower((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        if ($ua === '') return 'empty_user_agent';
        return preg_match('/bot|crawler|spider|slurp|preview|facebookexternalhit|meta-externalagent|telegrambot|whatsapp|headlesschrome|lighthouse|pagespeed|yandeximages|google-inspectiontool/u', $ua)
            ? 'known_robot' : '';
    }

    public static function record(mixed $raw): bool
    {
        $data = self::parse($raw);
        if ($data === null) return false;
        $first = $data['first'] ?? ['label' => 'Прямой заход', 'landing' => ''];
        $last = $data['last'] ?? $first;
        $robotReason = self::robotReason($data['webdriver']);
        $isInternal = Auth::isAdmin();
        Db::tx(function () use ($data, $first, $last, $robotReason, $isInternal): void {
            Db::exec(
                'INSERT INTO visitor_journeys (sessionId, visitorId, firstSource, lastSource, firstPath, utmSource, utmCampaign, utmContent, metrikaClientId, isRobot, isInternal, storageOk, qualityReason, startedAt, lastAt) '
                . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW()) ON DUPLICATE KEY UPDATE '
                . 'visitorId = IF(VALUES(visitorId) = \'\', visitorId, VALUES(visitorId)), '
                . 'lastSource = VALUES(lastSource), utmSource = VALUES(utmSource), utmCampaign = VALUES(utmCampaign), '
                . 'utmContent = VALUES(utmContent), metrikaClientId = IF(VALUES(metrikaClientId) = \'\', metrikaClientId, VALUES(metrikaClientId)), '
                . 'isRobot = GREATEST(isRobot, VALUES(isRobot)), isInternal = GREATEST(isInternal, VALUES(isInternal)), '
                . 'storageOk = GREATEST(storageOk, VALUES(storageOk)), qualityReason = IF(VALUES(qualityReason) = \'\', qualityReason, VALUES(qualityReason)), lastAt = NOW()',
                [$data['sessionId'], $data['visitorId'], $first['label'] ?? 'Прямой заход', $last['label'] ?? 'Прямой заход', $first['landing'] ?? '',
                    $last['source'] ?? '', $last['campaign'] ?? '', $last['content'] ?? '', $data['clientId'],
                    $robotReason !== '' ? 1 : 0, $isInternal ? 1 : 0, $data['storageOk'] ? 1 : 0, $isInternal ? 'admin' : $robotReason]
            );
            $existing = (int) Db::value('SELECT eventCount FROM visitor_journeys WHERE sessionId = ?', [$data['sessionId']]);
            foreach ($data['events'] as $event) {
                if ($existing >= self::MAX_EVENTS) break;
                $at = time();
                if ($event['at'] > 0) {
                    $candidate = (int) floor($event['at'] / 1000);
                    if ($candidate >= time() - 30 * 86400 && $candidate <= time() + 3600) $at = $candidate;
                }
                $inserted = Db::exec(
                    'INSERT IGNORE INTO visitor_journey_events (eventKey, sessionId, type, path, name, bouquetId, size, method, shop, field, occurredAt) '
                    . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$event['id'], $data['sessionId'], $event['type'], $event['path'], $event['name'], $event['bouquetId'],
                        $event['size'], $event['method'], $event['shop'], $event['field'], date('Y-m-d H:i:s', $at)]
                );
                if (!$inserted) continue;
                $existing++;
                $column = match ($event['type']) {
                    'view_bouquet' => 'bouquetViews', 'bouquet_click' => 'bouquetClicks', 'add_to_cart' => 'cartAdds',
                    'cart_view' => 'cartViews', 'checkout_start' => 'checkoutStarts', 'checkout_field' => 'checkoutFields',
                    'validation_error', 'order_error' => 'validationErrors', 'order_submit' => 'orderSubmits', default => null,
                };
                $counter = $column ? ", `$column` = `$column` + 1" : '';
                $meaningful = in_array($event['type'], ['engaged', 'phone_click', 'messenger_click', 'add_to_cart', 'cart_view', 'checkout_start', 'checkout_field', 'validation_error', 'order_submit', 'order_error', 'order_success'], true);
                $engagement = $meaningful ? ', isEngaged = 1, engagedAt = COALESCE(engagedAt, ?)' : '';
                $values = [$event['type'], $event['name'] ?: $event['field'], date('Y-m-d H:i:s', $at)];
                if ($meaningful) $values[] = date('Y-m-d H:i:s', $at);
                $values[] = $data['sessionId'];
                Db::exec("UPDATE visitor_journeys SET eventCount = eventCount + 1, lastEventType = ?, lastEventName = ?, lastAt = GREATEST(lastAt, ?)$counter$engagement WHERE sessionId = ?", $values);
            }
        });
        return true;
    }

    public static function markOrder(string $sessionId, int $number): void
    {
        if (!self::uuid($sessionId) || $number <= 0) return;
        $key = substr(hash('sha256', "order:$sessionId:$number"), 0, 8) . '-0000-4000-8000-' . substr(hash('sha256', "$number:$sessionId"), 0, 12);
        $inserted = Db::exec('INSERT IGNORE INTO visitor_journey_events (eventKey, sessionId, type, name, occurredAt) VALUES (?, ?, \'order_success\', ?, NOW())',
            [$key, $sessionId, "Заказ № $number"]);
        Db::exec('UPDATE visitor_journeys SET orderNumber = ?, eventCount = eventCount + ?, isEngaged = 1, engagedAt = COALESCE(engagedAt, NOW()), lastEventType = \'order_success\', lastEventName = ?, lastAt = NOW() WHERE sessionId = ?',
            [$number, $inserted, "Заказ № $number", $sessionId]);
    }

    public static function purge(): int
    {
        return Db::exec('DELETE FROM visitor_journeys WHERE lastAt < NOW() - INTERVAL ' . self::DAYS . ' DAY');
    }
}
