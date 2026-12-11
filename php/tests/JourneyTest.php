<?php
group('анонимные пути посетителей');

test('сессия принимает только безопасные события без содержимого форм', function () {
    $raw = [
        'sessionId' => '123e4567-e89b-42d3-a456-426614174000',
        'visitorId' => '223e4567-e89b-42d3-a456-426614174000',
        'first' => ['label' => 'Instagram', 'source' => 'instagram', 'campaign' => 'winter', 'landing' => '/catalog/'],
        'last' => ['label' => 'Instagram / winter', 'source' => 'instagram', 'campaign' => 'winter'],
        'clientId' => '123456.7890',
        'storageOk' => true,
        'webdriver' => false,
        'events' => [
            ['id' => '123e4567-e89b-42d3-a456-426614174001', 'type' => 'view_bouquet', 'path' => '/bouquet/radost',
                'name' => 'Радость моя', 'bouquetId' => 12, 'phone' => '+375291112233'],
            ['id' => '123e4567-e89b-42d3-a456-426614174002', 'type' => 'checkout', 'field' => 'customerPhone',
                'value' => '+375291112233'],
            ['id' => '123e4567-e89b-42d3-a456-426614174003', 'type' => 'unknown', 'name' => 'не сохранять'],
        ],
    ];
    $data = Journey::parse($raw);
    eq($data['sessionId'], $raw['sessionId']);
    eq($data['visitorId'], $raw['visitorId']);
    eq($data['first']['campaign'], 'winter');
    eq($data['storageOk'], true);
    eq($data['webdriver'], false);
    eq(count($data['events']), 2);
    eq($data['events'][1]['type'], 'checkout_start');
    eq($data['events'][1]['field'], 'customerPhone');
    eq(isset($data['events'][0]['phone']), false);
    eq(isset($data['events'][1]['value']), false);
});

test('без валидного случайного идентификатора данные не принимаются', function () {
    eq(Journey::parse(['sessionId' => 'visitor-1', 'events' => []]), null);
    eq(Journey::parse(null), null);
});
