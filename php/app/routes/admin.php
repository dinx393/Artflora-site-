<?php
// Админка: букеты, цветы, коллекции, заказы, доставка, настройки. Повторяет src/app/admin (версия на Node.js).
// Каждый обработчик начинается с Auth::requireAdmin('раздел'); POST — ещё и с Auth::checkCsrf().
// Разделы: catalog (букеты, цветы, коллекции, дополнительные товары), orders — и старшему, и обычному администратору; delivery, settings, users — только старшему.
// Редакторы (цветы, букет, доставка, настройки) работают в браузере (assets/js/admin-*.js)
// и сохраняют JSON-запросом; простые действия — обычными формами с переходом обратно.

// Ошибка с понятным текстом для админки
final class AdminError extends RuntimeException {}

// В админку можно зайти с нескольких устройств сразу. Редактор (букет, цветы, доставка, настройки) получает
// «отпечаток» данных на момент открытия и присылает его при сохранении. Отпечаток другой — значит, кто-то
// уже сохранил эту страницу с другого устройства или из другой вкладки: не затираем его правки молча.
const ADMIN_CONFLICT = 'Пока страница была открыта, здесь уже сохранили изменения с другого устройства или из другой вкладки. '
    . 'Чтобы не стереть их, ваши правки не сохранены. Обновите страницу (F5) и внесите их ещё раз.';

function admin_stamp(string $what, int $id = 0): string
{
    $setting = fn (string $k) => Db::value('SELECT value FROM settings WHERE `key` = ?', [$k]);
    $data = match ($what) {
        'bouquet' => [
            Db::one('SELECT name, slug, description, format, enabled, hideAt, isHit, isExclusive, onlyShop, photoSize, packagingKop, colors, occasions, sections, photos, video, photoFocus, collectionId FROM bouquets WHERE id = ?', [$id]),
            Db::all('SELECT s.code, s.note, s.packagingKop, s.widthCm, s.heightCm, i.flowerId, i.qty FROM bouquet_sizes s LEFT JOIN bouquet_items i ON i.sizeId = s.id WHERE s.bouquetId = ? ORDER BY s.code, i.id', [$id]),
            Db::all('SELECT flowerId, substituteId, sortOrder FROM bouquet_swaps WHERE bouquetId = ? ORDER BY flowerId, sortOrder, substituteId', [$id]),
        ],
        'flowers' => [
            Db::all('SELECT id, name, kind, unit, priceKop, inStock, inFilter, onlyShop, sortOrder FROM flowers ORDER BY id'),
            Db::all('SELECT flowerId, substituteId FROM flower_substitutes ORDER BY flowerId, substituteId'),
        ],
        'settings' => [$setting('shop'), $setting('colors')],
        'addons' => Db::all('SELECT id, code, name, priceKop, included, active, sortOrder FROM addons ORDER BY id'),
        'delivery' => [$setting('delivery'), $setting('districts')],
    };
    return substr(hash('sha256', json_encode($data, JSON_UNESCAPED_UNICODE)), 0, 20);
}

// Вызывать внутри Db::tx, после блокировки строк (FOR UPDATE): два сохранения в одну секунду не проскочат оба.
function admin_check_stamp(mixed $stamp, string $what, int $id = 0): void
{
    if (!is_string($stamp) || !hash_equals(admin_stamp($what, $id), $stamp)) throw new AdminError(ADMIN_CONFLICT);
}

const ADMIN_STATUS_LABEL = [
    'NEW' => 'Новый',
    'CONFIRMED' => 'Передан филиалу',
    'ASSEMBLED' => 'Собран',
    'PHOTO_SENT' => 'Согласован',
    'ON_THE_WAY' => 'В пути',
    'DONE' => 'Доставлен',
    'CANCELLED' => 'Отменён',
];
const ADMIN_PAY_LABEL = ['CARD' => 'Картой Visa, MasterCard, МИР (WebPay, по ссылке)', 'ERIP' => 'ЕРИП', 'VIBER_LINK' => 'Ссылкой в Viber', 'INVOICE' => 'Безнал (счёт организации)', 'SHOP' => 'В магазине при получении (карта/наличные)'];

function admin_shop_dative(string $shop): string
{
    return ['uruchye' => 'Уручью', 'malinovka' => 'Малиновке'][$shop] ?? $shop;
}

function admin_order_status_label(string $status, string $shop = ''): string
{
    if ($status === 'CONFIRMED' && Planner::validShop($shop)) return 'Передан ' . admin_shop_dative($shop);
    return ADMIN_STATUS_LABEL[$status] ?? $status;
}

function admin_page(string $template, array $data): string
{
    return View::page("admin/$template", $data, 'admin');
}

// Данные для скрипта страницы: <script type="application/json">…</script>
function admin_json(mixed $v): string
{
    return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
}

// Скрипты редактора: общие помощники + свой файл
function admin_scripts(string ...$files): string
{
    $out = '';
    foreach (['admin-ui.js', ...$files] as $f) $out .= '<script src="' . View::asset("js/$f") . '"></script>';
    return $out;
}

function admin_fail(string $error): never
{
    Http::json(['ok' => false, 'error' => $error]);
}

// Тело JSON-запроса из редактора; не то — ошибка
function admin_body(): array
{
    $b = Http::jsonBody();
    if (!is_array($b)) admin_fail('Страница устарела. Обновите её (F5) и попробуйте ещё раз');
    return $b;
}

function admin_norm(string $t): string
{
    return trim(str_replace('ё', 'е', mb_strtolower($t)));
}

function admin_is_int(mixed $v, int $min = PHP_INT_MIN, int $max = PHP_INT_MAX): bool
{
    return is_int($v) && $v >= $min && $v <= $max;
}

function admin_is_num(mixed $v): bool
{
    return (is_int($v) || is_float($v)) && is_finite((float) $v);
}

function admin_str(mixed $v, int $max): ?string
{
    return is_string($v) && mb_strlen($v) <= $max ? $v : null;
}

// «Букет «Rose»» → buket-rose
function admin_slugify(string $name): string
{
    $map = [
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e', 'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y',
        'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f',
        'х' => 'h', 'ц' => 'c', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch', 'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
        'і' => 'i', 'ў' => 'u',
    ];
    $s = strtr(mb_strtolower($name), $map);
    $s = trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');
    return substr($s, 0, 60) ?: 'buket';
}

function admin_free_slug(string $table, string $base): string
{
    $slug = $base;
    for ($n = 2; Db::value("SELECT 1 FROM `$table` WHERE slug = ?", [$slug]); $n++) $slug = "$base-$n";
    return $slug;
}

// «23 окт.», «пятница, 23 октября» — без расширения intl, его может не быть на хостинге
function admin_date(string $ymd, bool $long = false): string
{
    $t = strtotime($ymd);
    $day = (int) date('j', $t);
    $m = (int) date('n', $t) - 1;
    if (!$long) {
        $short = ['янв.', 'февр.', 'мар.', 'апр.', 'мая', 'июн.', 'июл.', 'авг.', 'сент.', 'окт.', 'нояб.', 'дек.'];
        return "$day {$short[$m]}";
    }
    $months = ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];
    $days = ['воскресенье', 'понедельник', 'вторник', 'среда', 'четверг', 'пятница', 'суббота'];
    return $days[(int) date('w', $t)] . ", $day {$months[$m]}";
}

function admin_byn(int $kop): string
{
    return e(preg_replace('/ BYN$/', '', Money::format($kop))) . '<small class="cur">BYN</small>';
}

function admin_smtp_ready(): bool
{
    if (class_exists('Notify') && method_exists('Notify', 'smtpConfigured')) return Notify::smtpConfigured();
    return Config::get('smtp_host') && Config::get('smtp_user') && Config::get('smtp_pass');
}

function admin_telegram_ready(): bool
{
    if (class_exists('Notify') && method_exists('Notify', 'telegramConfigured')) return Notify::telegramConfigured();
    return Config::get('telegram_bot_token') && Config::get('telegram_chat_id');
}

// ---------- Букеты ----------

// Замены цветов в букете: {цветок: [замена, …]} по порядку (первая в наличии и пойдёт в букет)
function admin_bouquet_swaps(?int $bouquetId = null): array
{
    $out = [];
    $rows = $bouquetId === null
        ? Db::all('SELECT bouquetId, flowerId, substituteId FROM bouquet_swaps ORDER BY bouquetId, flowerId, sortOrder, substituteId')
        : Db::all('SELECT bouquetId, flowerId, substituteId FROM bouquet_swaps WHERE bouquetId = ? ORDER BY flowerId, sortOrder, substituteId', [$bouquetId]);
    foreach ($rows as $r) {
        if ($bouquetId === null) $out[$r['bouquetId']][$r['flowerId']][] = (int) $r['substituteId'];
        else $out[$r['flowerId']][] = (int) $r['substituteId'];
    }
    return $out;
}

Http::get('/admin/bouquets', function () {
    Auth::requireAdmin('catalog');
    $tab = in_array($_GET['tab'] ?? '', ['all', 'on', 'off', 'missing', 'swap', 'shop', 'timer'], true) ? $_GET['tab'] : 'all';
    $shops = Settings::get('delivery')['shops'];
    $list = array_map(function ($b) use ($shops) {
        $vis = Pricing::visibility($b);
        $main = Pricing::defaultSize($b);
        if (!$main) {
            foreach (Pricing::sortSizes($b['sizes']) as $s) if ($s['code'] === 'M') $main = $s;
            $main ??= $b['sizes'][0] ?? null;
        }
        // «будет замена»: цветка нет, но в этом букете для него указана замена в наличии — букет на сайте
        $swaps = $vis['visible'] ? Pricing::bouquetSwaps($b) : [];
        // «Только из Уручья»: размеры, которые можно заказать только из одного филиала (галочка букета или цветы без замены)
        $only = [];
        if ($vis['visible']) {
            foreach (Pricing::availableSizes($b) as $s) {
                $label = Text::onlyShop(Catalog::onlyShop($b, $s, $shops), $shops);
                if ($label !== '') $only[$label][] = $s['code'];
            }
        }
        return ['b' => $b, 'vis' => $vis, 'main' => $main, 'price' => $main ? Pricing::sizePriceKop($main) : 0, 'swaps' => $swaps, 'only' => $only];
    }, Catalog::load());
    $is = [
        'all' => fn ($x) => true,
        'on' => fn ($x) => $x['vis']['visible'],
        'off' => fn ($x) => !$x['vis']['visible'] && $x['vis']['reason'] === 'disabled',
        'missing' => fn ($x) => !$x['vis']['visible'] && $x['vis']['reason'] === 'no-flowers',
        'swap' => fn ($x) => (bool) $x['swaps'],
        'shop' => fn ($x) => (bool) $x['only'],
        // таймер «собран сегодня»: идёт или уже сработал и букет так и не включили обратно
        'timer' => fn ($x) => $x['b']['hideAt'] !== null || ($x['b']['hiddenByTimerAt'] !== null && !$x['b']['enabled']),
    ];
    $counts = array_map(fn ($f) => count(array_filter($list, $f)), $is);
    // Сколько раз букет заказывали за 2 месяца (отменённые не считаем) — подсказка, что ставить в избранные
    $sold = array_map('intval', array_column(Db::all("SELECT i.bouquetId, SUM(i.qty) AS n FROM order_items i JOIN orders o ON o.id = i.orderId
        WHERE i.bouquetId IS NOT NULL AND o.status <> 'CANCELLED' AND o.createdAt >= NOW() - INTERVAL 60 DAY GROUP BY i.bouquetId"), 'n', 'bouquetId'));
    return admin_page('bouquets', [
        'sold' => $sold,
        'daySlug' => Settings::get('shop')['dayBouquet'],
        'catalogCfg' => Settings::get('catalog'),
        'title' => 'Букеты',
        'tab' => $tab,
        'counts' => $counts,
        'shown' => array_values(array_filter($list, $is[$tab])),
        'all' => $list,
        'scripts' => '<script src="' . View::asset('js/admin-bouquets.js') . '"></script>',
    ]);
});

// Переключатель «Показывать» в списке
Http::post('/admin/bouquets/toggle', function () {
    Auth::requireAdmin('catalog');
    Auth::checkCsrf();
    $b = admin_body();
    if (!admin_is_int($b['id'] ?? null) || !is_bool($b['enabled'] ?? null)) admin_fail('Ошибка');
    // включили вручную — пометка «скрыт по таймеру» больше не нужна; таймер заново не запускается
    Db::exec('UPDATE bouquets SET enabled = ?, hiddenByTimerAt = IF(? = 1, NULL, hiddenByTimerAt) WHERE id = ?', [(int) $b['enabled'], (int) $b['enabled'], $b['id']]);
    Http::json(['ok' => true]);
});

// Массовые действия: галочки у букетов в списке → скрыть/показать, в раздел/из раздела, повод, ⭐, хит (Catalog::bulkPatch)
Http::post('/admin/bouquets/bulk', function () {
    Auth::requireAdmin('catalog');
    Auth::checkCsrf();
    $in = admin_body();
    $ids = $in['ids'] ?? null;
    $action = $in['action'] ?? null;
    if (!Season::editingOn() && in_array($action, ['section-add:' . Season::SECTION, 'section-remove:' . Season::SECTION], true)) {
        admin_fail('Зимняя тема выключена: сезонный список сохранён и временно закрыт для изменений');
    }
    if (!is_array($ids) || !$ids || !array_is_list($ids) || count($ids) > 2000 || array_filter($ids, fn ($x) => !admin_is_int($x))
        || !is_string($action) || Catalog::bulkPatch(['enabled' => 0, 'isPinned' => 0, 'isHit' => 0, 'sections' => '[]', 'occasions' => '[]'], $action) === null) {
        admin_fail('Ошибка, обновите страницу');
    }
    $changed = 0;
    Db::tx(function () use ($ids, $action, &$changed) {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        foreach (Db::all("SELECT id, enabled, isPinned, isHit, sections, occasions FROM bouquets WHERE id IN ($marks) FOR UPDATE", array_map('intval', $ids)) as $b) {
            $patch = Catalog::bulkPatch($b, $action);
            if (!$patch) continue;
            Db::update('bouquets', (int) $b['id'], $patch);
            $changed++;
        }
    });
    Http::json(['ok' => true, 'changed' => $changed]);
});

// Порядок букетов на сайте (перетаскивание в списке). ids — букеты вкладки в новом порядке: они меняются
// местами между собой, остальные стоят где стояли.
Http::post('/admin/bouquets/order', function () {
    Auth::requireAdmin('catalog');
    Auth::checkCsrf();
    $ids = admin_body()['ids'] ?? null;
    if (!is_array($ids) || !array_is_list($ids) || count($ids) > 2000 || array_filter($ids, fn ($x) => !admin_is_int($x))
        || count(array_unique($ids)) !== count($ids)) admin_fail('Ошибка, обновите страницу');
    try {
        Db::tx(function () use ($ids) {
            $all = array_map('intval', array_column(Db::all('SELECT id FROM bouquets ORDER BY sortOrder, id FOR UPDATE'), 'id'));
            if (array_diff($ids, $all)) throw new AdminError('Список букетов изменился, обновите страницу (F5)');
            $slots = array_keys(array_intersect($all, $ids)); // места, которые занимают эти букеты
            foreach ($slots as $n => $pos) $all[$pos] = $ids[$n];
            foreach ($all as $i => $id) Db::exec('UPDATE bouquets SET sortOrder = ? WHERE id = ?', [$i, $id]);
        });
    } catch (AdminError $e) {
        admin_fail($e->getMessage());
    }
    Http::json(['ok' => true]);
});

// «🔀 Перемешать остальные»: букеты без значков — в случайном порядке (Букет дня, ⭐, хиты и эксклюзивы на местах)
Http::post('/admin/bouquets/shuffle', function () {
    Auth::requireAdmin('catalog');
    Auth::checkCsrf();
    Catalog::shuffleRest();
    Http::redirect('/admin/bouquets' . (($t = $_POST['tab'] ?? '') && preg_match('/^[a-z]+$/', $t) ? "?tab=$t" : ''));
});

// Галочка «Перемешивать каждый день»
Http::post('/admin/bouquets/shuffle-daily', function () {
    Auth::requireAdmin('catalog');
    Auth::checkCsrf();
    $on = admin_body()['on'] ?? null;
    if (!is_bool($on)) admin_fail('Ошибка');
    // включили — сегодня уже не перемешиваем сами (хозяйка видит текущий порядок), начнём с завтра
    Settings::save('catalog', ['shuffleDaily' => $on, 'shuffledOn' => date('Y-m-d')] + Settings::get('catalog'));
    Http::json(['ok' => true]);
});

// «+ Собран сегодня»: тот же новый букет, но в карточке сразу отмечены «Букет дня», «На сайте» и таймер (сохраняются кнопкой «Сохранить»)
Http::post('/admin/bouquets/new', function () {
    Auth::requireAdmin('catalog');
    Auth::checkCsrf();
    $today = ($_POST['today'] ?? '') === '1';
    $id = Db::insert('bouquets', [
        // новый — в конец «остальных»: наверху остаются Букет дня, ⭐ избранные и хиты (решение владельца 2026-10-31)
        'sortOrder' => (int) Db::value('SELECT COALESCE(MAX(sortOrder), 0) + 1 FROM bouquets'),
        'name' => 'Новый букет', 'slug' => admin_free_slug('bouquets', 'novyy-buket'), 'description' => '',
        'enabled' => 0, 'packagingKop' => 800, 'colors' => '[]', 'occasions' => '[]', 'sections' => '[]', 'photos' => '[]',
    ]);
    Http::redirect("/admin/bouquets/$id" . ($today ? '?today=1' : ''));
});

Http::get('/admin/bouquets/{id}', function (string $id) {
    Auth::requireAdmin('catalog');
    if (!ctype_digit($id)) Http::abort(404);
    Catalog::hideExpired(); // вдруг таймер уже вышел, а cron не успел
    $b = Db::one('SELECT * FROM bouquets WHERE id = ?', [(int) $id]) ?? Http::abort(404);
    $sizes = Db::all('SELECT * FROM bouquet_sizes WHERE bouquetId = ?', [$b['id']]);
    $items = $sizes ? Db::all('SELECT sizeId, flowerId, qty FROM bouquet_items WHERE sizeId ' . Db::in(array_column($sizes, 'id')) . ' ORDER BY id', array_column($sizes, 'id')) : [];
    $initial = [
        'id' => (int) $b['id'], 'name' => $b['name'], 'slug' => $b['slug'], 'description' => $b['description'], 'format' => $b['format'],
        'enabled' => (bool) $b['enabled'], 'isHit' => (bool) $b['isHit'], 'isExclusive' => (bool) $b['isExclusive'], 'photoSize' => $b['photoSize'],
        'isPinned' => (bool) $b['isPinned'], 'weddingOnly' => (bool) $b['weddingOnly'], 'onlyShop' => (string) $b['onlyShop'],
        'isDayBouquet' => Settings::get('shop')['dayBouquet'] === $b['slug'],
        'colors' => Db::fromJson($b['colors']), 'occasions' => Db::fromJson($b['occasions']), 'photos' => Db::fromJson($b['photos']), 'video' => (string) ($b['video'] ?? ''),
        'photoFocus' => (object) Catalog::focusMap($b['photoFocus'] ?? null),
        'sections' => Db::fromJson($b['sections']),
        'hideAt' => $b['hideAt'], 'hiddenByTimerAt' => $b['hiddenByTimerAt'], 'timer' => 'keep',
        'collectionId' => $b['collectionId'] === null ? null : (int) $b['collectionId'],
        'sizes' => array_map(function ($code) use ($sizes, $items, $b) {
            $s = null;
            foreach ($sizes as $x) if ($x['code'] === $code) $s = $x;
            $its = $s ? array_values(array_filter($items, fn ($i) => $i['sizeId'] === $s['id'])) : [];
            return [
                'code' => $code, 'note' => $s['note'] ?? '', 'packagingKop' => (int) ($s['packagingKop'] ?? $b['packagingKop']),
                'widthCm' => (int) ($s['widthCm'] ?? 0), 'heightCm' => (int) ($s['heightCm'] ?? 0),
                'items' => array_map(fn ($i) => ['flowerId' => (int) $i['flowerId'], 'qty' => (float) $i['qty']], $its),
            ];
        }, Pricing::SIZE_ORDER),
        'swaps' => (object) admin_bouquet_swaps((int) $b['id']),
    ];
    $subs = [];
    foreach (Db::all('SELECT flowerId, substituteId FROM flower_substitutes ORDER BY substituteId') as $s) $subs[$s['flowerId']][] = (int) $s['substituteId'];
    $flowers = array_map(fn ($f) => [
        'id' => (int) $f['id'], 'name' => $f['name'], 'kind' => $f['kind'], 'unit' => $f['unit'], 'priceKop' => (int) $f['priceKop'],
        'inStock' => (bool) $f['inStock'], 'onlyShop' => (string) $f['onlyShop'], 'substitutes' => $subs[$f['id']] ?? [],
    ], Db::all('SELECT * FROM flowers ORDER BY kind, sortOrder, name'));
    $collections = array_map(fn ($c) => ['id' => (int) $c['id'], 'name' => $c['name']], Db::all('SELECT id, name FROM collections ORDER BY name'));
    $siblings = $b['collectionId'] === null ? [] : array_map(
        fn ($s) => ['id' => (int) $s['id'], 'name' => $s['name'], 'format' => $s['format']],
        Db::all('SELECT id, name, format FROM bouquets WHERE collectionId = ? ORDER BY id', [$b['collectionId']]),
    );
    return admin_page('bouquet', [
        'title' => $b['name'],
        'editor' => [
            'stamp' => admin_stamp('bouquet', (int) $b['id']),
            'initial' => $initial, 'flowers' => $flowers, 'collections' => $collections, 'siblings' => $siblings,
            'colors' => Settings::get('colors'), 'occasions' => Occasions::LIST, 'formats' => Occasions::FORMATS,
            'sections' => array_filter(Occasions::SECTIONS, fn ($_label, $key) => $key !== Season::SECTION || Season::editingOn(), ARRAY_FILTER_USE_BOTH),
            'shops' => admin_shops(),
            'roundBouquetPrices' => (bool) Settings::get('shop')['roundBouquetPrices'],
            'timerHours' => Catalog::TIMER_HOURS, 'now' => date('Y-m-d H:i:s'), 'today' => ($_GET['today'] ?? '') === '1',
        ],
        'scripts' => admin_scripts('admin-bouquet.js'),
    ]);
});

Http::post('/admin/bouquets/save', function () {
    Auth::requireAdmin('catalog');
    Auth::checkCsrf();
    $in = admin_body();
    $bad = 'Проверьте поля букета';
    $name = is_string($in['name'] ?? null) ? trim($in['name']) : '';
    if ($name === '') admin_fail('Введите название');
    if (mb_strlen($name) > 120) admin_fail($bad);
    $slug = is_string($in['slug'] ?? null) ? trim($in['slug']) : '';
    if (!preg_match('/^[a-z0-9-]+$/', $slug)) admin_fail('Адрес страницы: только латиница, цифры и дефис');
    if (strlen($slug) > 100) admin_fail($bad);
    $id = $in['id'] ?? null;
    $photoSize = $in['photoSize'] ?? 'M';
    $lists = ['colors' => [10, 20], 'occasions' => [10, 30], 'photos' => [12, 300]];
    if (!admin_is_int($id) || admin_str($in['description'] ?? null, 2000) === null
        || !array_key_exists($in['format'] ?? '', Occasions::FORMATS) || !in_array($photoSize, Pricing::SIZE_ORDER, true)
        || !is_bool($in['enabled'] ?? null) || !is_bool($in['isHit'] ?? null) || !is_bool($in['isExclusive'] ?? null) || !is_bool($in['weddingOnly'] ?? true) || !is_bool($in['isPinned'] ?? false)
        || !admin_shop_code($in['onlyShop'] ?? '')
        || !(($in['collectionId'] ?? null) === null || admin_is_int($in['collectionId']))
        || !is_array($in['sizes'] ?? null) || count($in['sizes']) > count(Pricing::SIZE_ORDER)) admin_fail($bad);
    // таймер «собран сегодня»: keep — не трогать, off — снять, число — скрыть через столько часов от сохранения
    $timer = $in['timer'] ?? 'keep';
    if (!in_array($timer, ['keep', 'off'], true) && !admin_is_int($timer, 1, 24 * 30)) admin_fail('Таймер: от 1 часа до 30 дней');
    $sections = $in['sections'] ?? [];
    if (!is_array($sections) || !array_is_list($sections) || array_diff($sections, Occasions::STORED_SECTIONS)) admin_fail($bad);
    $storedSections = Db::fromJson((string) Db::value('SELECT sections FROM bouquets WHERE id = ?', [$id])) ?: [];
    $sections = Season::protectSections($sections, $storedSections);
    foreach ($lists as $k => [$max, $len]) {
        $l = $in[$k] ?? null;
        if (!is_array($l) || !array_is_list($l) || count($l) > $max) admin_fail($bad);
        foreach ($l as $v) if (admin_str($v, $len) === null) admin_fail($bad);
    }
    $video = $in['video'] ?? '';
    if (!is_string($video) || strlen($video) > 300 || ($video !== '' && !Uploads::isVideoPath($video))) admin_fail($bad);
    // Кадр фото: {путь: [x, y]} — только для фото этого букета, по центру (50, 50) не храним
    if (!is_array($in['photoFocus'] ?? []) || count($in['photoFocus'] ?? []) > 12) admin_fail($bad);
    $focus = array_filter(Catalog::focusMap($in['photoFocus'] ?? []), fn ($xy, $p) => in_array($p, $in['photos'], true) && $xy !== [50, 50], ARRAY_FILTER_USE_BOTH);
    $sizes = [];
    foreach ($in['sizes'] as $s) {
        if (!is_array($s) || !in_array($s['code'] ?? '', Pricing::SIZE_ORDER, true) || admin_str($s['note'] ?? null, 120) === null
            || !admin_is_int($s['packagingKop'] ?? null, 0, 1_000_000) || !is_array($s['items'] ?? null) || count($s['items']) > 40
            || !admin_is_int($s['widthCm'] ?? 0, 0, 500) || !admin_is_int($s['heightCm'] ?? 0, 0, 500)) admin_fail($bad);
        // одинаковые цветы в одном размере складываем
        $merged = [];
        foreach ($s['items'] as $i) {
            $q = $i['qty'] ?? null;
            if (!admin_is_int($i['flowerId'] ?? null) || !admin_is_num($q) || $q <= 0 || $q > 500) admin_fail($bad);
            $merged[$i['flowerId']] = ($merged[$i['flowerId']] ?? 0) + round($q * 100) / 100;
        }
        if ($merged) $sizes[] = ['code' => $s['code'], 'note' => $s['note'], 'packagingKop' => $s['packagingKop'], 'widthCm' => $s['widthCm'] ?? 0, 'heightCm' => $s['heightCm'] ?? 0, 'items' => $merged];
    }
    if (!$sizes) admin_fail('Добавьте цветы хотя бы в один размер');
    // Замены в этом букете: {цветок: [замена, …]} по порядку. Только для цветов из состава; пусто — без замены.
    $swapsIn = $in['swaps'] ?? [];
    if (!is_array($swapsIn) || count($swapsIn) > 200) admin_fail($bad);
    $inBouquet = [];
    foreach ($sizes as $s) foreach ($s['items'] as $flowerId => $_) $inBouquet[$flowerId] = true;
    $swaps = [];
    foreach ($swapsIn as $flowerId => $list) {
        if (!admin_is_int($flowerId) || !is_array($list) || !array_is_list($list) || count($list) > 20 || array_filter($list, fn ($x) => !admin_is_int($x))) admin_fail($bad);
        $list = array_values(array_unique(array_filter($list, fn ($x) => (int) $x !== (int) $flowerId)));
        if (isset($inBouquet[(int) $flowerId]) && $list) $swaps[(int) $flowerId] = array_map('intval', $list);
    }
    $known = array_merge(array_keys($swaps), ...array_values($swaps));
    if ($known && (int) Db::value('SELECT COUNT(*) FROM flowers WHERE id ' . Db::in(array_values(array_unique($known))), array_values(array_unique($known))) !== count(array_unique($known))) {
        admin_fail('Какого-то цветка из замен уже нет в справочнике. Обновите страницу (F5).');
    }
    if (Db::value('SELECT 1 FROM bouquets WHERE slug = ? AND id <> ?', [$slug, $id])) admin_fail('Такой адрес страницы уже занят другим букетом');
    // упаковка размера «на фото» — её же подставляем новым размерам
    $photo = $sizes[0];
    foreach ($sizes as $s) if ($s['code'] === $photoSize) $photo = $s;
    $oldSlug = Db::value('SELECT slug FROM bouquets WHERE id = ?', [$id]);
    try {
        Db::tx(function () use ($in, $id, $name, $slug, $photoSize, $photo, $sizes, $sections, $timer, $swaps, $focus, $video) {
            Db::all('SELECT id FROM bouquets WHERE id = ? FOR UPDATE', [$id]);
            admin_check_stamp($in['stamp'] ?? null, 'bouquet', $id);
            Db::update('bouquets', $id, [
                'name' => $name, 'slug' => $slug, 'description' => $in['description'], 'format' => $in['format'],
                'packagingKop' => $photo['packagingKop'], 'enabled' => (int) $in['enabled'], 'isHit' => (int) $in['isHit'],
                'isExclusive' => (int) $in['isExclusive'], 'isPinned' => (int) ($in['isPinned'] ?? false), 'weddingOnly' => (int) ($in['weddingOnly'] ?? true), 'onlyShop' => $in['onlyShop'] ?? '', 'photoSize' => $photoSize, 'colors' => Db::json($in['colors']),
                'occasions' => Db::json($in['occasions']), 'sections' => Db::json(array_values(array_unique($sections))),
                'photos' => Db::json($in['photos']), 'video' => $video, 'collectionId' => $in['collectionId'],
                'photoFocus' => $focus ? Db::json($focus) : null,
            ]);
            if ($in['enabled']) Db::exec('UPDATE bouquets SET hiddenByTimerAt = NULL WHERE id = ?', [$id]); // включили вручную
            if ($timer === 'off') Db::exec('UPDATE bouquets SET hideAt = NULL WHERE id = ?', [$id]);
            elseif ($timer !== 'keep') Db::exec('UPDATE bouquets SET hideAt = DATE_ADD(NOW(), INTERVAL ? HOUR), hiddenByTimerAt = NULL WHERE id = ?', [$timer, $id]);
            Db::exec('DELETE FROM bouquet_sizes WHERE bouquetId = ?', [$id]);
            foreach ($sizes as $s) {
                $sizeId = Db::insert('bouquet_sizes', ['bouquetId' => $id, 'code' => $s['code'], 'note' => $s['note'], 'packagingKop' => $s['packagingKop'], 'widthCm' => $s['widthCm'], 'heightCm' => $s['heightCm']]);
                foreach ($s['items'] as $flowerId => $qty) Db::insert('bouquet_items', ['sizeId' => $sizeId, 'flowerId' => $flowerId, 'qty' => $qty]);
            }
            Db::exec('DELETE FROM bouquet_swaps WHERE bouquetId = ?', [$id]);
            foreach ($swaps as $flowerId => $list) {
                foreach ($list as $n => $sub) Db::insert('bouquet_swaps', ['bouquetId' => $id, 'flowerId' => $flowerId, 'substituteId' => $sub, 'sortOrder' => $n]);
            }
        });
        // «Букет дня» на главной — один на весь сайт (галочка в карточке букета, решение владельца 2026-10-25)
        $shop = Settings::get('shop');
        $wasDay = $shop['dayBouquet'] !== '' && ($shop['dayBouquet'] === $slug || $shop['dayBouquet'] === $oldSlug);
        $isDay = ($in['isDayBouquet'] ?? $wasDay) === true;
        if ($isDay !== $wasDay || ($isDay && $shop['dayBouquet'] !== $slug)) Settings::save('shop', ['dayBouquet' => $isDay ? $slug : ''] + $shop);
    } catch (AdminError $e) {
        admin_fail($e->getMessage());
    } catch (Throwable $e) {
        app_log('saveBouquet: ' . $e->getMessage());
        admin_fail('Не удалось сохранить букет, ничего не изменилось. Обновите страницу (F5) и попробуйте ещё раз.');
    }
    $t = Db::one('SELECT hideAt, hiddenByTimerAt FROM bouquets WHERE id = ?', [$id]);
    Http::json(['ok' => true, 'stamp' => admin_stamp('bouquet', $id), 'hideAt' => $t['hideAt'], 'hiddenByTimerAt' => $t['hiddenByTimerAt'], 'now' => date('Y-m-d H:i:s')]);
});

// «+ Создать с этим составом»: копия букета в другом формате, в той же коллекции.
Http::post('/admin/bouquets/{id}/clone', function (string $id) {
    Auth::requireAdmin('catalog');
    Auth::checkCsrf();
    $format = (string) ($_POST['format'] ?? '');
    $src = Db::one('SELECT * FROM bouquets WHERE id = ?', [(int) $id]);
    if (!$src || !array_key_exists($format, Occasions::FORMATS)) Http::abort(404);
    $copyId = Db::tx(function () use ($src, $format) {
        $collectionId = $src['collectionId'];
        if ($collectionId === null) {
            $cname = preg_replace('/^(Букет|Сумка с цветами)\s*/iu', '', $src['name']) ?: $src['name'];
            $collectionId = Db::insert('collections', ['slug' => admin_free_slug('collections', admin_slugify($src['name'])), 'name' => $cname]);
            Db::update('bouquets', (int) $src['id'], ['collectionId' => $collectionId]);
        }
        $collection = Db::value('SELECT name FROM collections WHERE id = ?', [$collectionId]);
        $name = Occasions::FORMATS[$format]['label'] . ' «' . str_replace(['«', '»'], '', $collection) . '»';
        $copySections = Db::fromJson($src['sections'] ?? '[]') ?: [];
        if (!Season::editingOn()) $copySections = array_values(array_diff($copySections, [Season::SECTION]));
        $copyId = Db::insert('bouquets', [
            'name' => $name, 'slug' => admin_free_slug('bouquets', admin_slugify($name)), 'description' => $src['description'],
            'format' => $format, 'packagingKop' => $src['packagingKop'], 'sortOrder' => (int) Db::value('SELECT COALESCE(MAX(sortOrder), 0) + 1 FROM bouquets'),
            'enabled' => 0, // включите, когда добавите фото
            'colors' => '[]', 'occasions' => $src['occasions'], 'sections' => Db::json($copySections), 'photos' => '[]', 'collectionId' => $collectionId,
        ]);
        foreach (Db::all('SELECT * FROM bouquet_sizes WHERE bouquetId = ?', [$src['id']]) as $s) {
            $sizeId = Db::insert('bouquet_sizes', ['bouquetId' => $copyId, 'code' => $s['code'], 'note' => $s['note'], 'packagingKop' => $s['packagingKop']]);
            Db::exec('INSERT INTO bouquet_items (sizeId, flowerId, qty) SELECT ?, flowerId, qty FROM bouquet_items WHERE sizeId = ? ORDER BY id', [$sizeId, $s['id']]);
        }
        // тот же состав — те же замены
        Db::exec('INSERT INTO bouquet_swaps (bouquetId, flowerId, substituteId, sortOrder) SELECT ?, flowerId, substituteId, sortOrder FROM bouquet_swaps WHERE bouquetId = ?', [$copyId, $src['id']]);
        return $copyId;
    });
    Http::redirect("/admin/bouquets/$copyId");
});

Http::post('/admin/bouquets/{id}/delete', function (string $id) {
    Auth::requireAdmin('catalog');
    Auth::checkCsrf();
    Db::exec('DELETE FROM bouquets WHERE id = ?', [(int) $id]); // заказы хранят копию названия и цены
    Http::redirect('/admin/bouquets');
});

Http::post('/admin/upload', function () {
    Auth::requireAdmin('catalog');
    Auth::checkCsrf();
    if (!isset($_FILES['file'])) {
        // файл больше post_max_size — PHP молча выбрасывает всю форму
        $len = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        admin_fail($len > Uploads::phpLimit() ? 'Фото больше ' . Uploads::mb(Uploads::phpLimit()) . ' — столько разрешает хостинг' : 'Файл не выбран');
    }
    Http::json(Uploads::save($_FILES['file']));
});

Http::post('/admin/upload-video', function () {
    Auth::requireAdmin('catalog');
    Auth::checkCsrf();
    if (!isset($_FILES['file'])) {
        $len = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        admin_fail($len > Uploads::phpLimit() ? 'Видео больше ' . Uploads::mb(Uploads::phpLimit()) . ' — столько разрешает хостинг' : 'Видео не выбрано');
    }
    Http::json(Uploads::saveVideo($_FILES['file']));
});

// ---------- Цветы ----------

// Филиалы для выбора «Только из филиала» (у цветка и букета): [['code','name','label' => 'Только из Уручья']]
function admin_shops(): array
{
    $shops = Settings::get('delivery')['shops'];
    return array_map(fn ($s) => ['code' => $s['code'], 'name' => $s['name'], 'label' => Text::onlyShop($s['code'], $shops)], $shops);
}

// '' (везде) или код магазина из настроек
function admin_shop_code(mixed $v): bool
{
    return $v === '' || (is_string($v) && in_array($v, array_column(Settings::get('delivery')['shops'], 'code'), true));
}

// Справочник в порядке, который задаёт владелец перетаскиванием; новые цветки (за Catalog::NEW_FLOWER_DAYS дней) — сверху
function admin_flowers(): array
{
    $subs = [];
    foreach (Db::all('SELECT flowerId, substituteId FROM flower_substitutes ORDER BY substituteId') as $s) $subs[$s['flowerId']][] = (int) $s['substituteId'];
    return array_map(fn ($f) => [
        'id' => (int) $f['id'], 'name' => $f['name'], 'kind' => $f['kind'], 'unit' => $f['unit'], 'priceKop' => (int) $f['priceKop'],
        'prevPriceKop' => $f['prevPriceKop'] === null ? null : (int) $f['prevPriceKop'], 'inStock' => (bool) $f['inStock'],
        'inFilter' => (bool) $f['inFilter'], 'onlyShop' => (string) $f['onlyShop'], 'substitutes' => $subs[$f['id']] ?? [], 'isNew' => (bool) $f['fresh'],
    ], Catalog::adminFlowerOrder(admin_flowers_rows()));
}

// Все цветки + fresh: добавлен за последние Catalog::NEW_FLOWER_DAYS дней (время считает база, как и createdAt)
function admin_flowers_rows(): array
{
    return Db::all('SELECT *, createdAt >= NOW() - INTERVAL ' . Catalog::NEW_FLOWER_DAYS . ' DAY AS fresh FROM flowers ORDER BY sortOrder, name');
}

Http::get('/admin/flowers', function () {
    Auth::requireAdmin('catalog');
    $sizes = Db::all('SELECT s.id, s.bouquetId, s.code, s.packagingKop FROM bouquet_sizes s ORDER BY s.id');
    $items = Db::all('SELECT sizeId, flowerId, qty FROM bouquet_items ORDER BY id');
    $swaps = admin_bouquet_swaps();
    $bouquets = array_map(fn ($b) => [
        'id' => (int) $b['id'], 'name' => $b['name'], 'enabled' => (bool) $b['enabled'], 'onlyShop' => (string) $b['onlyShop'], 'preorder' => Catalog::isPreorder(['occasions' => Db::fromJson($b['occasions'])]), 'swaps' => (object) ($swaps[$b['id']] ?? []),
        'sizes' => array_values(array_map(fn ($s) => [
            'code' => $s['code'], 'packagingKop' => (int) $s['packagingKop'],
            'items' => array_values(array_map(
                fn ($i) => ['flowerId' => (int) $i['flowerId'], 'qty' => (float) $i['qty']],
                array_filter($items, fn ($i) => $i['sizeId'] === $s['id']),
            )),
        ], array_filter($sizes, fn ($s) => $s['bouquetId'] === $b['id']))),
    ], Db::all('SELECT id, name, enabled, onlyShop, occasions FROM bouquets ORDER BY id'));
    return admin_page('flowers', [
        'title' => 'Цветы',
        'editor' => [
            'initial' => admin_flowers(), 'bouquets' => $bouquets, 'shops' => admin_shops(),
            'roundBouquetPrices' => (bool) Settings::get('shop')['roundBouquetPrices'],
            'stamp' => admin_stamp('flowers'),
        ],
        'scripts' => admin_scripts('admin-flowers.js'),
    ]);
});

Http::post('/admin/flowers/save', function () {
    Auth::requireAdmin('catalog');
    Auth::checkCsrf();
    $in = admin_body();
    $rows = $in['rows'] ?? null;
    $bad = 'Проверьте названия и цены';
    if (!is_array($rows) || !array_is_list($rows) || count($rows) > 500) admin_fail($bad);
    $clean = [];
    foreach ($rows as $r) {
        $name = is_array($r) && is_string($r['name'] ?? null) ? trim($r['name']) : '';
        $subs = $r['substitutes'] ?? [];
        if ($name === '' || mb_strlen($name) > 80 || !in_array($r['kind'] ?? '', ['FLOWER', 'GREEN', 'DECOR'], true)
            || !in_array($r['unit'] ?? '', ['STEM', 'PIECE'], true) || !admin_is_int($r['priceKop'] ?? null, 0, 1_000_000)
            || !is_bool($r['inStock'] ?? null) || !is_bool($r['inFilter'] ?? true) || !(($r['id'] ?? null) === null || admin_is_int($r['id']))
            || !is_array($subs) || count($subs) > 20 || array_filter($subs, fn ($s) => !is_int($s)) || !admin_shop_code($r['onlyShop'] ?? '')) admin_fail($bad);
        $clean[] = ['id' => $r['id'] ?? null, 'name' => $name, 'kind' => $r['kind'], 'unit' => $r['unit'], 'priceKop' => $r['priceKop'], 'inStock' => $r['inStock'], 'inFilter' => $r['inFilter'] ?? true, 'onlyShop' => $r['onlyShop'] ?? '', 'substitutes' => array_values($subs)];
    }
    $names = array_map(fn ($r) => admin_norm($r['name']), $clean);
    foreach ($names as $i => $n) {
        if (array_search($n, $names, true) !== $i) admin_fail('Два цветка с одинаковым названием: ' . $clean[array_search($n, $names, true)]['name']);
    }

    try {
        Db::tx(function () use ($clean, $names, $in) {
            Db::all('SELECT id FROM flowers FOR UPDATE');
            admin_check_stamp($in['stamp'] ?? null, 'flowers');
            $existing = [];
            foreach (admin_flowers_rows() as $f) $existing[(int) $f['id']] = $f;
            // Строка без id, но с названием уже существующего цветка (например, страницу не обновили
            // после прошлого сохранения) — это тот же цветок, обновляем его, а не создаём второй.
            $plan = [];
            foreach ($clean as $i => $r) {
                $old = $r['id'] !== null ? ($existing[$r['id']] ?? null) : null;
                if ($r['id'] === null) {
                    foreach ($existing as $f) if (admin_norm($f['name']) === $names[$i]) $old = $f;
                }
                $plan[] = [$r, $i, $old];
            }
            // новые цветки (и только что добавленные) — в конце sortOrder, см. Catalog::flowerSortOrders
            $orders = Catalog::flowerSortOrders(array_map(fn ($p) => !$p[2] || (bool) $p[2]['fresh'], $plan));
            $planned = array_filter(array_map(fn ($p) => $p[2] ? (int) $p[2]['id'] : null, $plan));
            // Цветок, которого нет в списке (удалён в другой вкладке и т.п.), но с тем же названием, что у строки, — мешает.
            foreach ($existing as $f) {
                if (!in_array((int) $f['id'], $planned, true) && in_array(admin_norm($f['name']), $names, true)) {
                    throw new AdminError("Цветок «{$f['name']}» уже есть в базе. Обновите страницу (F5) и попробуйте ещё раз.");
                }
            }
            // Сначала временные названия: так можно поменять двум цветкам названия местами.
            foreach ($plan as [, , $old]) if ($old) Db::update('flowers', (int) $old['id'], ['name' => "__tmp_{$old['id']}"]);
            foreach ($plan as [$r, $i, $old]) {
                $row = ['name' => $r['name'], 'kind' => $r['kind'], 'unit' => $r['unit'], 'priceKop' => $r['priceKop'], 'inStock' => (int) $r['inStock'], 'inFilter' => (int) $r['inFilter'], 'onlyShop' => $r['onlyShop'], 'sortOrder' => $orders[$i]];
                if ($old) {
                    $id = (int) $old['id'];
                    $row['prevPriceKop'] = (int) $old['priceKop'] !== $r['priceKop'] ? (int) $old['priceKop'] : $old['prevPriceKop'];
                    Db::update('flowers', $id, $row);
                    Db::exec('DELETE FROM flower_substitutes WHERE flowerId = ?', [$id]);
                } else {
                    $id = Db::insert('flowers', $row);
                }
                // история розничных цен — для «Финансов» (Stock::retailAt)
                if (!$old || (int) $old['priceKop'] !== $r['priceKop']) {
                    Db::exec('INSERT INTO flower_prices (flowerId, fromDate, priceKop) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE priceKop = VALUES(priceKop)', [$id, $old ? date('Y-m-d') : '2000-01-01', $r['priceKop']]);
                }
                foreach (array_unique($r['substitutes']) as $sub) {
                    if ($sub !== $id && isset($existing[$sub])) Db::insert('flower_substitutes', ['flowerId' => $id, 'substituteId' => $sub]);
                }
            }
        });
    } catch (AdminError $e) {
        admin_fail($e->getMessage());
    } catch (Throwable $e) {
        app_log('saveFlowers: ' . $e->getMessage());
        admin_fail('Не удалось сохранить, ничего не изменилось. Обновите страницу (F5) и попробуйте ещё раз.');
    }
    Http::json(['ok' => true, 'flowers' => admin_flowers(), 'stamp' => admin_stamp('flowers')]);
});

Http::post('/admin/flowers/delete', function () {
    Auth::requireAdmin('catalog');
    Auth::checkCsrf();
    $b = admin_body();
    $id = $b['id'] ?? null;
    if (!admin_is_int($id)) admin_fail('Ошибка');
    if (Db::value('SELECT COUNT(*) FROM bouquet_items WHERE flowerId = ?', [$id]) > 0) {
        admin_fail('Цветок есть в букетах. Сначала уберите его из состава или просто отметьте «Нет».');
    }
    $before = admin_stamp('flowers');
    try {
        Db::exec('DELETE FROM flowers WHERE id = ?', [$id]);
    } catch (Throwable $e) {
        app_log('deleteFlower: ' . $e->getMessage());
        admin_fail('Не удалось удалить цветок. Обновите страницу (F5) и попробуйте ещё раз.');
    }
    // Новый отпечаток — только если до удаления список был тот же, что на странице: иначе чужие правки
    // в нём остались бы незамеченными.
    Http::json(['ok' => true, 'stamp' => ($b['stamp'] ?? null) === $before ? admin_stamp('flowers') : null]);
});

// ---------- Коллекции ----------

Http::get('/admin/collections', function () {
    Auth::requireAdmin('catalog');
    $list = Db::all('SELECT * FROM collections ORDER BY name');
    $bouquets = Db::all('SELECT id, name, format, enabled, collectionId FROM bouquets WHERE collectionId IS NOT NULL ORDER BY id');
    foreach ($list as &$c) $c['bouquets'] = array_values(array_filter($bouquets, fn ($b) => $b['collectionId'] === $c['id']));
    return admin_page('collections', ['title' => 'Коллекции', 'list' => $list]);
});

Http::post('/admin/collections/create', function () {
    Auth::requireAdmin('catalog');
    Auth::checkCsrf();
    $name = Http::str('name', 120);
    if ($name !== '') Db::insert('collections', ['name' => $name, 'slug' => admin_free_slug('collections', admin_slugify($name))]);
    Http::redirect('/admin/collections');
});

Http::post('/admin/collections/rename', function () {
    Auth::requireAdmin('catalog');
    Auth::checkCsrf();
    $name = Http::str('name', 120);
    if ($name !== '') Db::exec('UPDATE collections SET name = ? WHERE id = ?', [$name, (int) Http::str('id')]);
    Http::redirect('/admin/collections');
});

Http::post('/admin/collections/delete', function () {
    Auth::requireAdmin('catalog');
    Auth::checkCsrf();
    Db::exec('DELETE FROM collections WHERE id = ?', [(int) Http::str('id')]); // букеты останутся, просто без коллекции
    Http::redirect('/admin/collections');
});

// ---------- Заказы ----------

Http::get('/admin/orders', function () {
    Auth::requireAdmin('orders');
    $status = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : null;
    $active = !$status || $status === 'active';
    if ($active) {
        [$where, $params] = ["status IN ('NEW', 'CONFIRMED', 'ASSEMBLED', 'PHOTO_SENT', 'ON_THE_WAY')", []];
    } elseif ($status === 'all') {
        [$where, $params] = ['1', []];
    } else {
        [$where, $params] = ['status = ?', [$status]];
    }
    // Самые новые заказы сверху, старые внизу (решение владельца 2026-11-15; раньше — по дате доставки)
    $orders = Db::all("SELECT * FROM orders WHERE $where ORDER BY id DESC LIMIT 200", $params);
    $ids = array_column($orders, 'id');
    $items = $ids ? Db::all('SELECT * FROM order_items WHERE orderId ' . Db::in($ids) . ' ORDER BY id', $ids) : [];
    foreach ($orders as &$o) $o['items'] = array_values(array_filter($items, fn ($i) => $i['orderId'] === $o['id']));
    unset($o);
    $counts = [];
    foreach (Db::all('SELECT status, COUNT(*) AS n FROM orders GROUP BY status') as $c) $counts[$c['status']] = (int) $c['n'];
    // Заказы, о которых не пришло уведомление в Telegram или письмо: их нужно посмотреть здесь.
    return admin_page('orders', [
        'title' => 'Заказы',
        'status' => $status,
        'active' => $active,
        'orders' => $orders,
        'counts' => $counts,
        'unnotified' => admin_telegram_ready() ? (int) Db::value('SELECT COUNT(*) FROM orders WHERE notifiedAt IS NULL AND notifyAttempts > 0') : 0,
        'unemailed' => admin_smtp_ready() ? (int) Db::value('SELECT COUNT(*) FROM orders WHERE emailedAt IS NULL AND emailAttempts > 0') : 0,
    ]);
});

Http::get('/admin/orders/{id}', function (string $id) {
    Auth::requireAdmin('orders');
    if (!ctype_digit($id)) Http::abort(404);
    $o = Db::one('SELECT * FROM orders WHERE id = ?', [(int) $id]) ?? Http::abort(404);
    $o['items'] = Db::all('SELECT * FROM order_items WHERE orderId = ? ORDER BY id', [$o['id']]);
    $o['company'] = Db::fromJson($o['company'] ?? null, null);
    $o['journey'] = Db::fromJson($o['journey'] ?? null, []);
    $shop = null;
    foreach (Settings::get('delivery')['shops'] as $s) if ($s['code'] === $o['shop']) $shop = $s;
    return admin_page('order', ['title' => "Заказ № {$o['number']}", 'o' => $o, 'shop' => $shop]);
});

Http::post('/admin/orders/update', function () {
    Auth::requireAdmin('orders');
    Auth::checkCsrf();
    $id = (int) Http::str('id');
    $statusValue = Http::str('status', 80);
    $assignShop = '';
    if (preg_match('/^CONFIRMED:([a-z0-9_-]+)$/', $statusValue, $m) && Planner::validShop($m[1])) {
        $status = 'CONFIRMED';
        $assignShop = $m[1];
    } else {
        $status = $statusValue;
    }
    if (array_key_exists($status, ADMIN_STATUS_LABEL)) {
        $o = Db::one('SELECT status, shop, plannerShopAssigned FROM orders WHERE id = ?', [$id]);
        if ($o) {
            $targetShop = $assignShop !== '' ? $assignShop : (string) $o['shop'];
            $activatePlanner = $status === 'CONFIRMED' && Planner::validShop($targetShop);
            Db::exec('UPDATE orders SET status = ?, shop = IF(? <> \'\', ?, shop), plannerShopAssigned = IF(?, 1, plannerShopAssigned) WHERE id = ?', [$status, $assignShop, $assignShop, $activatePlanner ? 1 : 0, $id]);
            if ($activatePlanner && ((int) $o['plannerShopAssigned'] !== 1 || $o['status'] !== 'CONFIRMED' || $o['shop'] !== $targetShop)) {
                $wasVisible = (int) $o['plannerShopAssigned'] === 1 && $o['status'] !== 'NEW';
                Db::exec('UPDATE orders SET shopAcceptedAt = NULL, shopAcceptedByUserId = NULL WHERE id = ?', [$id]);
                if ($wasVisible && $o['shop'] !== $targetShop) {
                    Db::exec('UPDATE orders SET plannerChangedAt = NOW(), plannerChangedByUserId = ? WHERE id = ?', [Auth::user()['id'] ?? null, $id]);
                }
                Planner::history('SITE', $id, $wasVisible ? 'changed' : 'added', $wasVisible ? 'Заказ передан другому филиалу' : 'Заказ передан филиалу и добавлен в планировщик', [
                    'Филиал' => ['before' => (int) $o['plannerShopAssigned'] === 1 ? $o['shop'] : '', 'after' => $targetShop],
                    'Статус' => ['before' => $o['status'], 'after' => 'CONFIRMED'],
                ]);
            }
        }
    }
    if (isset($_POST['paid'])) Db::exec('UPDATE orders SET paid = ? WHERE id = ?', [(int) ($_POST['paid'] === '1'), $id]);
    // «Выполнен» = заказ и оплачен (решение владельца 2026-11-15)
    if ($status === 'DONE') Db::exec('UPDATE orders SET paid = 1 WHERE id = ?', [$id]);
    // Статус из списка заказов (выпадающий список на месте значка): без перехода в заказ
    if (Http::str('ajax') === '1') {
        $o = Db::one('SELECT status, shop, paid FROM orders WHERE id = ?', [$id]);
        $selection = ($o['status'] ?? '') === 'CONFIRMED' && Planner::validShop((string) ($o['shop'] ?? '')) ? 'CONFIRMED:' . $o['shop'] : ($o['status'] ?? null);
        Http::json(['ok' => array_key_exists($status, ADMIN_STATUS_LABEL), 'status' => $o['status'] ?? null, 'selection' => $selection, 'paid' => (bool) ($o['paid'] ?? false)]);
    }
    Http::redirect("/admin/orders/$id");
});

Http::post('/admin/orders/assign-shop', function () {
    Auth::requireAdmin('orders');
    Auth::checkCsrf();
    $id = (int) Http::str('id');
    $shop = Http::str('shop', 40);
    if (!Planner::validShop($shop)) Http::abort(400);
    $o = Db::one('SELECT id, status, shop, plannerShopAssigned FROM orders WHERE id = ?', [$id]) ?? Http::abort(404);
    $status = in_array($o['status'], ['NEW', 'CONFIRMED'], true) ? 'CONFIRMED' : $o['status'];
    $alreadyVisible = (int) $o['plannerShopAssigned'] === 1 && $o['status'] !== 'NEW';
    Db::exec('UPDATE orders SET shop = ?, plannerShopAssigned = 1, status = ? WHERE id = ?', [$shop, $status, $id]);
    if ($o['shop'] !== $shop || !$alreadyVisible) Db::exec('UPDATE orders SET shopAcceptedAt = NULL, shopAcceptedByUserId = NULL WHERE id = ?', [$id]);
    if ($o['shop'] !== $shop || !$alreadyVisible || $o['status'] !== $status) {
        Planner::history('SITE', $id, $alreadyVisible ? 'changed' : 'added', $alreadyVisible ? 'Заказ передан другому филиалу' : 'Заказ передан филиалу и добавлен в планировщик', [
            'Филиал' => ['before' => $alreadyVisible ? $o['shop'] : '', 'after' => $shop],
            'Статус' => ['before' => $o['status'], 'after' => $status],
        ]);
        if ($alreadyVisible && $o['shop'] !== $shop) {
            Db::exec('UPDATE orders SET plannerChangedAt = NOW(), plannerChangedByUserId = ? WHERE id = ?', [Auth::user()['id'] ?? null, $id]);
        }
    }
    $back = Http::str('back', 20);
    Http::redirect($back === 'list' ? '/admin/orders' : "/admin/orders/$id");
});

// Заказ «уточнить адрес у получателя»: флорист вписывает адрес, время и доплату за доставку.
Http::post('/admin/orders/address', function () {
    Auth::requireAdmin('orders');
    Auth::checkCsrf();
    $id = (int) Http::str('id');
    $address = trim((string) ($_POST['address'] ?? ''));
    $slot = (string) ($_POST['slot'] ?? '');
    $delivery = trim((string) ($_POST['delivery'] ?? ''));
    $o = Db::one('SELECT * FROM orders WHERE id = ?', [$id]);
    if ($o && $o['addressUnknown'] && mb_strlen($address) <= 300 && mb_strlen($slot) <= 20 && preg_match('/^\d{1,4}([.,]\d{1,2})?$/', $delivery)) {
        $deliveryKop = (int) round((float) str_replace(',', '.', $delivery) * 100);
        Db::update('orders', $id, [
            'address' => $address, 'deliverySlot' => $slot, 'deliveryKop' => $deliveryKop,
            'totalKop' => $o['itemsKop'] - $o['discountKop'] + $deliveryKop,
        ]);
    }
    Http::redirect("/admin/orders/$id");
});

// ---------- Доставка ----------

function delivery_day_date(mixed $date): string
{
    if (!is_string($date) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $match)
        || !checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
        Http::redirect('/admin/delivery');
    }
    return $date;
}

Http::post('/admin/delivery/day', function () {
    Auth::requireAdmin('delivery');
    Auth::checkCsrf();
    $date = delivery_day_date($_POST['day'] ?? '');
    $target = '/admin/delivery?day=' . $date;
    $cfg = Settings::get('delivery');
    $policy = [];
    foreach (['inside', 'outside'] as $side) {
        $mode = $_POST[$side] ?? 'normal';
        if (!in_array($mode, ['normal', 'paid', 'threshold'], true)) Http::redirect($target . '&invalid=1');
        if ($mode === 'threshold') {
            $sum = str_replace(',', '.', trim($_POST[$side . 'Sum'] ?? ''));
            if (!preg_match('/^\d{1,6}(?:\.\d{1,2})?$/D', $sum) || (float) $sum <= 0) Http::redirect($target . '&invalid=1');
            $mode = (int) round((float) $sum * 100);
        }
        $policy[$side] = $mode;
    }
    $prices = [];
    $closed = $_POST['closed'] ?? [];
    if (!is_array($closed) || array_filter($closed, fn ($slot) => !is_string($slot)) || array_diff($closed, Slots::forDate($date))) Http::redirect($target . '&invalid=1');
    foreach (DeliveryDays::fields($cfg) as $key => $field) {
        $value = str_replace(',', '.', trim($_POST['prices'][$key] ?? ''));
        if ($value === '') continue;
        if (!preg_match('/^\d{1,4}(?:\.\d{1,2})?$/D', $value) || ($key !== 'outsideExtraKop' && (float) $value <= 0)) {
            Http::redirect($target . '&invalid=1');
        }
        $prices[$key] = (int) round((float) $value * 100);
    }
    Db::tx(function () use ($date, $prices, $closed, $target, $policy) {
        Db::value('SELECT value FROM settings WHERE `key` = ? FOR UPDATE', ['deliveryDays']);
        $days = DeliveryDays::rules();
        if (($_POST['version'] ?? '') !== hash('sha256', Db::json($days[$date] ?? null))) {
            Http::redirect($target . '&conflict=1');
        }
        if (isset($_POST['remove'])) unset($days[$date]);
        else $days[$date] = $policy + ['prices' => $prices, 'closed' => array_values($closed)];
        Settings::save('deliveryDays', $days);
    });
    Http::redirect($target . '&saved=1');
});

Http::get('/admin/delivery', function () {
    Auth::requireAdmin('delivery');
    $days = DeliveryDays::rules();
    $today = Slots::minskNow()['date'];
    $future = array_filter(array_keys($days), fn ($iso) => $iso >= $today);
    return admin_page('delivery', [
        'title' => 'Доставка',
        'days' => $days,
        'date' => delivery_day_date($_GET['day'] ?? (reset($future) ?: $today)),
        'editor' => ['delivery' => Settings::get('delivery'), 'districts' => Settings::get('districts'), 'stamp' => admin_stamp('delivery')],
        'head' => '<link rel="stylesheet" href="' . View::asset('vendor/leaflet/leaflet.css') . '">',
        'scripts' => '<script src="' . View::asset('vendor/leaflet/leaflet.js') . '"></script>' . admin_scripts('delivery-zones.js', 'admin-delivery.js'),
    ]);
});

function admin_latlng(mixed $p): ?array
{
    if (!is_array($p) || !admin_is_num($p['lat'] ?? null) || !admin_is_num($p['lng'] ?? null)) return null;
    if (abs($p['lat']) > 90 || abs($p['lng']) > 180) return null;
    return ['lat' => (float) $p['lat'], 'lng' => (float) $p['lng']];
}

function admin_hex(mixed $c): bool
{
    return is_string($c) && preg_match('/^#[0-9a-f]{6}$/i', $c);
}

// Раздел «Доставка»: зоны, магазины и районы с карты.
Http::post('/admin/delivery/save', function () {
    Auth::requireAdmin('delivery');
    Auth::checkCsrf();
    $in = admin_body();
    $d = $in['delivery'] ?? null;
    $bad = fn (string $what) => admin_fail("Проверьте поля: $what");
    if (!is_array($d)) $bad('доставка');

    $shops = [];
    if (!is_array($d['shops'] ?? null) || !$d['shops']) $bad('магазины');
    foreach ($d['shops'] as $s) {
        $loc = admin_latlng($s['location'] ?? null);
        if (!is_string($s['code'] ?? null) || !preg_match('/^[a-z0-9-]+$/', $s['code']) || !is_string($s['name'] ?? null) || $s['name'] === ''
            || mb_strlen($s['name']) > 60 || admin_str($s['address'] ?? null, 200) === null || admin_str($s['hours'] ?? null, 60) === null || !$loc) $bad('магазины');
        $mapUrl = trim((string) ($s['mapUrl'] ?? ''));
        if ($mapUrl !== '' && (mb_strlen($mapUrl) > 300 || !preg_match('~^https://~', $mapUrl))) admin_fail('Ссылка на карту должна начинаться с https://');
        $shops[] = ['code' => $s['code'], 'name' => $s['name'], 'address' => $s['address'], 'hours' => $s['hours'], 'mapUrl' => $mapUrl, 'location' => $loc];
    }

    $zones = [];
    if (!is_array($d['zones'] ?? null) || !$d['zones'] || count($d['zones']) > 10) $bad('зоны');
    foreach ($d['zones'] as $z) {
        if (!admin_is_num($z['maxKm'] ?? null) || $z['maxKm'] <= 0) admin_fail('Проверьте расстояние у зон');
        if (!admin_is_int($z['priceKop'] ?? null, 0) || (isset($z['color']) && !admin_hex($z['color']))) $bad('зоны');
        $zones[] = ['maxKm' => $z['maxKm'], 'priceKop' => $z['priceKop']] + (isset($z['color']) ? ['color' => $z['color']] : []);
    }
    usort($zones, fn ($a, $b) => $a['maxKm'] <=> $b['maxKm']);

    $areas = [];
    $rawAreas = $d['areas'] ?? [];
    if (!is_array($rawAreas) || count($rawAreas) > 40) $bad('участки');
    foreach ($rawAreas as $a) {
        $name = is_string($a['name'] ?? null) ? trim($a['name']) : '';
        if ($name === '' || mb_strlen($name) > 40) admin_fail('Проверьте названия участков');
        if (!admin_hex($a['color'] ?? null) || !admin_is_int($a['priceKop'] ?? null, 0) || !is_bool($a['noDelivery'] ?? null) || !is_array($a['points'] ?? null)) $bad('участки');
        if (count($a['points']) < 3) admin_fail('Проверьте участки: нужно хотя бы 3 точки');
        if (count($a['points']) > 300) $bad('участки');
        $points = array_map('admin_latlng', $a['points']);
        if (in_array(null, $points, true)) $bad('участки');
        $areas[] = ['name' => $name, 'color' => $a['color'], 'priceKop' => $a['priceKop'], 'noDelivery' => $a['noDelivery'], 'points' => $points];
    }

    $center = admin_latlng($d['mkadCenter'] ?? null);
    $mkadBoundary = [];
    if (!is_array($d['mkadBoundary'] ?? null) || count($d['mkadBoundary']) > 200) $bad('контур МКАД');
    if ($d['mkadBoundary']) {
        if (count($d['mkadBoundary']) < 3) $bad('контур МКАД');
        $mkadBoundary = array_map('admin_latlng', $d['mkadBoundary']);
        if (in_array(null, $mkadBoundary, true)) $bad('контур МКАД');
    }
    $num = fn ($k, $min, $max) => admin_is_num($d[$k] ?? null) && $d[$k] >= $min && $d[$k] <= $max;
    if (!$center || !$num('mkadRadiusKm', 0.001, 50) || !admin_is_int($d['outsideMkadKop'] ?? null, 0) || !is_bool($d['limitToDeliveryAreas'] ?? null) || !admin_is_int($d['freeFromKop'] ?? null, 0)
        || !$num('pickupDiscountPct', 0, 50) || (isset($d['outsideColor']) && !admin_hex($d['outsideColor']))) $bad('доставка');

    $districts = [];
    $rawDistricts = $in['districts'] ?? null;
    if (!is_array($rawDistricts) || count($rawDistricts) > 80) $bad('районы');
    foreach ($rawDistricts as $x) {
        $name = is_string($x['name'] ?? null) ? trim($x['name']) : '';
        if ($name === '' || mb_strlen($name) > 40) admin_fail('Проверьте названия районов');
        if (!admin_is_num($x['lat'] ?? null) || !admin_is_num($x['lng'] ?? null)) $bad('районы');
        $districts[] = ['name' => $name, 'lat' => $x['lat'], 'lng' => $x['lng']];
    }
    if (count(array_unique(array_column($districts, 'name'))) !== count($districts)) admin_fail('Проверьте районы: два с одинаковым названием');

    $cfg = [
        'shops' => $shops, 'zones' => $zones, 'areas' => $areas, 'mkadCenter' => $center, 'mkadRadiusKm' => $d['mkadRadiusKm'], 'mkadBoundary' => $mkadBoundary,
        'outsideMkadKop' => $d['outsideMkadKop'], 'freeFromKop' => $d['freeFromKop'], 'pickupDiscountPct' => $d['pickupDiscountPct'],
        'limitToDeliveryAreas' => $d['limitToDeliveryAreas'],
    ];
    if (isset($d['outsideColor'])) $cfg['outsideColor'] = $d['outsideColor'];
    try {
        Db::tx(function () use ($in, $cfg, $districts) {
            Db::all("SELECT `key` FROM settings WHERE `key` IN ('delivery', 'districts') FOR UPDATE");
            admin_check_stamp($in['stamp'] ?? null, 'delivery');
            Settings::save('delivery', $cfg);
            Settings::save('districts', $districts);
        });
    } catch (AdminError $e) {
        admin_fail($e->getMessage());
    }
    Http::json(['ok' => true, 'stamp' => admin_stamp('delivery')]);
});

// ---------- Дополнительные товары (конфеты, ваза…) ----------
// Отдельный раздел, доступен и обычному администратору: закончились конфеты — выключил, они пропали с сайта.
// Выключенный товар не показывается и не считается в заказе, даже если уже лежал у покупателя в корзине (Checkout::price).

function admin_addons(): array
{
    return array_map(fn ($a) => [
        'id' => (int) $a['id'], 'code' => $a['code'], 'name' => $a['name'], 'priceKop' => (int) $a['priceKop'],
        'included' => (bool) $a['included'], 'active' => (bool) $a['active'],
    ], Db::all('SELECT * FROM addons ORDER BY sortOrder'));
}

Http::get('/admin/addons', function () {
    Auth::requireAdmin('catalog');
    return admin_page('addons', [
        'title' => 'Дополнительные товары',
        'editor' => ['addons' => admin_addons(), 'stamp' => admin_stamp('addons')],
        'scripts' => admin_scripts('admin-addons.js'),
    ]);
});

Http::post('/admin/addons/save', function () {
    Auth::requireAdmin('catalog');
    Auth::checkCsrf();
    $in = admin_body();
    $addons = $in['addons'] ?? null;
    if (!is_array($addons) || count($addons) > 50) admin_fail('Проверьте дополнительные товары');
    foreach ($addons as $a) {
        $name = is_string($a['name'] ?? null) ? trim($a['name']) : '';
        if ($name === '') admin_fail('У каждого товара должно быть название');
        if (mb_strlen($name) > 80 || !is_string($a['code'] ?? null) || !preg_match('/^[a-z0-9-]{1,40}$/', $a['code'])
            || !admin_is_int($a['priceKop'] ?? null, 0) || $a['priceKop'] > 10000000 || !is_bool($a['included'] ?? null) || !is_bool($a['active'] ?? null)
            || !(($a['id'] ?? null) === null || admin_is_int($a['id']))) admin_fail('Проверьте дополнительные товары');
        // цена 0 без «В подарок» — бесплатно, но по желанию покупателя (открытка, решение 2026-11-06)
    }

    try {
        // по code (он уникальный): новый товар, сохранённый второй раз без обновления страницы, не создаётся дважды
        Db::tx(function () use ($in, $addons) {
            Db::all('SELECT id FROM addons FOR UPDATE');
            admin_check_stamp($in['stamp'] ?? null, 'addons');
            foreach (array_values($addons) as $i => $a) {
                $row = ['code' => $a['code'], 'name' => trim($a['name']), 'priceKop' => $a['priceKop'], 'included' => (int) $a['included'], 'active' => (int) $a['active'], 'sortOrder' => $i];
                if (isset($a['id'])) {
                    Db::update('addons', $a['id'], $row);
                } else {
                    Db::exec('INSERT INTO addons (code, name, priceKop, included, active, sortOrder) VALUES (?, ?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE name = VALUES(name), priceKop = VALUES(priceKop), included = VALUES(included), active = VALUES(active), sortOrder = VALUES(sortOrder)', array_values($row));
                }
            }
        });
    } catch (AdminError $e) {
        admin_fail($e->getMessage());
    } catch (Throwable $e) {
        app_log('saveAddons: ' . $e->getMessage());
        admin_fail('Не удалось сохранить, ничего не изменилось. Обновите страницу (F5) и попробуйте ещё раз.');
    }
    Http::json(['ok' => true, 'addons' => admin_addons(), 'stamp' => admin_stamp('addons')]);
});

// ---------- Настройки ----------

function admin_emails_ok(string $list): bool
{
    foreach (explode(',', $list) as $e) {
        if (trim($e) !== '' && !filter_var(trim($e), FILTER_VALIDATE_EMAIL)) return false;
    }
    return true;
}

Http::get('/admin/settings', function () {
    Auth::requireAdmin('settings');
    return admin_page('settings', [
        'title' => 'Настройки',
        'editor' => [
            'shop' => Settings::get('shop'),
            'colors' => Settings::get('colors'),
            'bouquets' => Db::all('SELECT slug, name FROM bouquets WHERE enabled = 1 ORDER BY name'),
            'smtpReady' => admin_smtp_ready(),
            'stamp' => admin_stamp('settings'),
        ],
        'backup' => Backup::status(),
        'scripts' => admin_scripts('admin-settings.js'),
    ]);
});

Http::post('/admin/settings/save', function () {
    Auth::requireAdmin('settings');
    Auth::checkCsrf();
    $in = admin_body();
    $s = $in['shop'] ?? null;
    if (!is_array($s)) admin_fail('Проверьте поля: shop');
    $limits = ['phone' => 40, 'viber' => 300, 'telegram' => 300, 'whatsapp' => 300, 'instagram' => 300, 'sellerDetails' => 1000, 'promoLine' => 300, 'orderEmail' => 300, 'dayBouquet' => 200, 'email' => 200, 'complaints' => 300, 'authority' => 300, 'eripCode' => 40, 'eripPath' => 300];
    $shop = [];
    foreach ($limits as $k => $max) {
        $v = $s[$k] ?? (in_array($k, ['whatsapp', 'orderEmail', 'dayBouquet', 'email', 'complaints', 'authority', 'eripCode', 'eripPath'], true) ? '' : null);
        if (admin_str($v, $max) === null) admin_fail("Проверьте поля: shop → $k");
        $shop[$k] = $v;
    }
    if (!admin_is_num($s['leadHours'] ?? null) || $s['leadHours'] < 0 || $s['leadHours'] > 24) admin_fail('Проверьте поля: shop → leadHours');
    $shop['leadHours'] = $s['leadHours'];
    if (!is_bool($s['roundBouquetPrices'] ?? null)) admin_fail('Проверьте поля: shop → roundBouquetPrices');
    $shop['roundBouquetPrices'] = $s['roundBouquetPrices'];
    if (!admin_emails_ok($shop['orderEmail'])) admin_fail('Проверьте почту для заказов');

    $colors = [];
    $raw = $in['colors'] ?? null;
    if (!is_array($raw) || !$raw || count($raw) > 40) admin_fail('Проверьте поля: colors');
    foreach ($raw as $c) {
        $label = is_string($c['label'] ?? null) ? trim($c['label']) : '';
        if ($label === '' || mb_strlen($label) > 30) admin_fail('Проверьте названия цветов');
        // свой цвет — #rrggbb из палитры; «Микс» — разноцветный кружок
        if (!is_string($c['slug'] ?? null) || !preg_match('/^[a-z0-9-]{1,30}$/', $c['slug']) || !is_string($c['swatch'] ?? null) || strlen($c['swatch']) > 200
            || !preg_match('/^#[0-9a-f]{6}$|^conic-gradient\([#0-9a-f, ]+\)$/i', $c['swatch'])) admin_fail('Проверьте поля: colors');
        $colors[] = ['slug' => $c['slug'], 'label' => $label, 'swatch' => $c['swatch']];
    }
    if (count(array_unique(array_column($colors, 'slug'))) !== count($colors)) admin_fail('Проверьте поля: colors');

    try {
        Db::tx(function () use ($in, $shop, $colors) {
            Db::all("SELECT `key` FROM settings WHERE `key` IN ('shop', 'colors') FOR UPDATE");
            admin_check_stamp($in['stamp'] ?? null, 'settings');
            Settings::save('shop', $shop);
            Settings::save('colors', $colors);
        });
    } catch (AdminError $e) {
        admin_fail($e->getMessage());
    } catch (Throwable $e) {
        app_log('saveSettings: ' . $e->getMessage());
        admin_fail('Не удалось сохранить настройки, ничего не изменилось. Обновите страницу (F5) и попробуйте ещё раз.');
    }
    Http::json(['ok' => true, 'stamp' => admin_stamp('settings')]);
});

// Кнопка «Отправить пробное письмо»: шлём на адреса из поля (даже если ещё не сохранены).
Http::post('/admin/settings/test-email', function () {
    Auth::requireAdmin('settings');
    Auth::checkCsrf();
    $to = admin_body()['to'] ?? '';
    $list = array_values(array_filter(array_map('trim', explode(',', is_string($to) ? $to : ''))));
    if (count($list) > 5 || array_filter($list, fn ($e) => !filter_var($e, FILTER_VALIDATE_EMAIL))) {
        admin_fail('Проверьте почту для заказов: адреса через запятую, не больше пяти');
    }
    if (!admin_smtp_ready()) admin_fail('Почта-отправитель не настроена: в app/config.php нет smtp_host, smtp_user или smtp_pass');
    if (!$list) admin_fail('Впишите выше, на какую почту присылать письма о заказах');
    // Само письмо отправляет Notify (часть «Корзина и заказ»)
    if (!class_exists('Notify') || !method_exists('Notify', 'sendTestEmail')) admin_fail('Отправка писем ещё не подключена');
    Http::json(Notify::sendTestEmail(implode(', ', $list)));
});

// Единый переключатель тем и подборок.
Http::get('/admin/season', function () {
    Auth::requireAdmin('settings');
    $marked = array_values(array_filter(Db::all("SELECT id, name, enabled, sections, photos, photoFocus FROM bouquets ORDER BY sortOrder, name"),
        fn ($b) => in_array(Season::SECTION, Db::fromJson($b['sections']) ?: [], true)));
    $marked = array_map(function ($b) {
        $photos = Db::fromJson($b['photos']) ?: [];
        $photo = $photos[0] ?? null;
        return $b + [
            'photo' => $photo ? Uploads::url($photo) : Catalog::PLACEHOLDER,
            'photoPos' => $photo ? Catalog::focusCss(Catalog::focusMap($b['photoFocus'] ?? null), $photo) : null,
        ];
    }, Season::orderBouquets($marked));
    return admin_page('season', [
        'title' => 'Оформление сайта', 'cfg' => Season::cfg(),
        'choices' => Catalog::general(Catalog::visible()), 'marked' => $marked, 'saved' => isset($_GET['saved']),
        'scripts' => admin_scripts('admin-season.js'),
    ]);
});

Http::post('/admin/season', function () {
    Auth::requireAdmin('settings');
    Auth::checkCsrf();
    $cfg = Season::cfg();
    $design = Http::str('design', 32);
    if (!isset(Season::DESIGNS[$design])) Http::abort(400, 'Выберите оформление сайта.');
    $cfg['design'] = $design;
    $cfg['theme'] = $design === 'newyear';
    if (isset(Season::EDITIONS[$design])) {
        $mode = Http::str('selection', 12);
        if ($mode === 'auto') {
            unset($cfg['picks'][$design]);
        } elseif ($mode === 'manual') {
            $ids = Db::fromJson(Http::str('picks', 50000), null);
            if (!is_array($ids) || !array_is_list($ids) || !$ids || array_filter($ids, fn ($id) => !is_int($id) || $id < 1)) {
                Http::abort(400, 'Выберите хотя бы один букет или включите автоматический подбор.');
            }
            $valid = array_map('intval', array_column(Db::all('SELECT id FROM bouquets'), 'id'));
            $selected = array_values(array_unique(array_intersect($ids, $valid)));
            if (!$selected) Http::abort(400, 'Букеты удалены. Обновите страницу и выберите заново.');
            $cfg['picks'][$design] = $selected;
        } else {
            Http::abort(400, 'Проверьте способ подбора букетов.');
        }
    }
    if ($cfg['theme']) {
        foreach (['snow', 'garland', 'section'] as $k) $cfg[$k] = !empty($_POST[$k]);
        // Дата смены «Зимнее настроение» → «Новый год»: из поля даты (2026-12-25) берём месяц и день
        $d = (string) ($_POST['switchDate'] ?? '');
        if (preg_match('/^\d{4}-(\d\d-\d\d)$/', $d, $m)) $cfg['switchDate'] = $m[1];
        foreach (['hours31', 'hours1'] as $k) $cfg[$k] = mb_substr(trim((string) ($_POST[$k] ?? '')), 0, 40);
    }
    Settings::save('season', $cfg);
    Http::redirect('/admin/season?saved=1');
});

Http::post('/admin/season/order', function () {
    Auth::requireAdmin('settings');
    Auth::checkCsrf();
    if (!Season::editingOn()) admin_fail('Зимняя тема выключена: порядок сохранён и временно закрыт для изменений');
    $ids = admin_body()['ids'] ?? null;
    if (!is_array($ids) || !array_is_list($ids) || count($ids) > 2000
        || array_filter($ids, fn ($id) => !admin_is_int($id)) || count(array_unique($ids)) !== count($ids)) {
        admin_fail('Ошибка, обновите страницу');
    }
    $marked = array_map('intval', array_column(array_filter(Db::all('SELECT id, sections FROM bouquets ORDER BY id'),
        fn ($b) => in_array(Season::SECTION, Db::fromJson($b['sections']) ?: [], true)), 'id'));
    $clean = array_map('intval', $ids);
    sort($marked);
    $check = $clean;
    sort($check);
    if ($marked !== $check) admin_fail('Список букетов изменился, обновите страницу (F5)');
    $cfg = Season::cfg();
    $cfg['bouquetOrder'] = $clean;
    Settings::save('season', $cfg);
    Http::json(['ok' => true]);
});
