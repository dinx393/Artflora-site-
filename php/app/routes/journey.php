<?php
// Анонимные события воронки для всех посетителей. Значения полей формы и IP не сохраняем.
Http::post('/api/journey', function () {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $host = parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
    if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== $host) Http::json(['ok' => false], 403);
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 65536) Http::json(['ok' => false], 413);
    $type = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
    // sendBeacon с Blob присылает application/json, fetch — то же самое.
    if (!str_starts_with($type, 'application/json')) Http::json(['ok' => false], 400);
    Http::json(['ok' => Journey::record(Http::jsonBody())]);
});
