<?php
// Букеты из базы для витрины, корзины и админки.
final class Catalog
{
    public const PLACEHOLDER = '/demo/placeholder.svg';
    public const TIMER_HOURS = 36; // таймер «собран сегодня» по умолчанию: полтора суток (владелец, 2026-10-28)
    private static bool $timersChecked = false;
    private static bool $shuffleChecked = false;

    // Группы порядка на сайте (решение владельца 2026-10-31): 0 — Букет дня, 1 — ⭐ избранные,
    // 2 — хит или эксклюзив недели, 3 — все остальные. Внутри группы — как расставили в админке.
    public const RANK_NAMES = ['Букет дня', '⭐ Избранные', 'Хиты и эксклюзивы недели', 'Остальные'];

    public static function rank(array $b, string $daySlug): int
    {
        if ($daySlug !== '' && $b['slug'] === $daySlug) return 0;
        if (!empty($b['isPinned'])) return 1;
        if (!empty($b['isHit']) || !empty($b['isExclusive'])) return 2;
        return 3;
    }

    // Справочник «Цветы» (решение владельца 2026-11-04): цветок, добавленный за последние NEW_FLOWER_DAYS дней,
    // в админке стоит вверху (самый свежий первым), потом сам уходит в конец обычного списка.
    // В базе новые всегда в конце sortOrder, поэтому в фильтре «Цветок» на сайте они идут последними.
    public const NEW_FLOWER_DAYS = 7;

    // Порядок в админке: строки с 'fresh' (новые) — сверху по убыванию sortOrder, остальные — по sortOrder
    public static function adminFlowerOrder(array $rows): array
    {
        usort($rows, function ($a, $b) {
            $fa = (bool) $a['fresh'];
            $fb = (bool) $b['fresh'];
            if ($fa !== $fb) return $fa ? -1 : 1;
            $c = $fa ? (int) $b['sortOrder'] <=> (int) $a['sortOrder'] : (int) $a['sortOrder'] <=> (int) $b['sortOrder'];
            return $c ?: strcmp((string) $a['name'], (string) $b['name']);
        });
        return $rows;
    }

    // sortOrder при сохранении списка, пришедшего в порядке админки: обычные — 0, 1, 2…, новые — после них,
    // причём верхний (самый свежий) получает самый большой номер. Так порядок на экране сохраняется,
    // а через NEW_FLOWER_DAYS дней новые оказываются в конце списка в порядке добавления.
    public static function flowerSortOrders(array $fresh): array
    {
        $regular = count(array_filter($fresh, fn ($f) => !$f));
        $newLeft = count($fresh) - $regular;
        $out = [];
        $i = 0;
        foreach ($fresh as $f) $out[] = $f ? $regular + --$newLeft : $i++;
        return $out;
    }

    // Список, уже идущий в порядке из админки, — по группам; внутри группы порядок не меняется
    public static function ranked(array $list, string $daySlug): array
    {
        $n = 0;
        $keyed = array_map(function ($b) use (&$n, $daySlug) { return [self::rank($b, $daySlug), $n++, $b]; }, $list);
        usort($keyed, fn ($x, $y) => [$x[0], $x[1]] <=> [$y[0], $y[1]]);
        return array_column($keyed, 2);
    }

    // «🔀 Перемешать остальные»: букеты без значков (группа 3) меняются местами случайно, между собой.
    // Букет дня, избранные, хиты и эксклюзивы остаются, где были. Возвращает, сколько букетов перемешано.
    public static function shuffleRest(): int
    {
        $day = Settings::get('shop')['dayBouquet'];
        return Db::tx(function () use ($day) {
            $rows = Db::all('SELECT id, slug, isPinned, isHit, isExclusive FROM bouquets ORDER BY sortOrder, id FOR UPDATE');
            $ids = array_map('intval', array_column($rows, 'id'));
            $slots = array_keys(array_filter($rows, fn ($b) => self::rank($b, $day) === 3));
            $rest = array_map(fn ($i) => $ids[$i], $slots);
            shuffle($rest);
            foreach ($slots as $n => $pos) $ids[$pos] = $rest[$n];
            foreach ($ids as $i => $id) Db::exec('UPDATE bouquets SET sortOrder = ? WHERE id = ?', [$i, $id]);
            return count($rest);
        });
    }

    // Галочка «Перемешивать каждый день»: первый раз за сутки (cron или первая загрузка каталога) — перемешать
    public static function shuffleIfDue(): bool
    {
        self::$shuffleChecked = true;
        $c = Settings::get('catalog');
        $today = date('Y-m-d');
        if (!$c['shuffleDaily'] || $c['shuffledOn'] === $today) return false;
        Settings::save('catalog', ['shuffledOn' => $today] + $c);
        self::shuffleRest();
        return true;
    }

    // Таймер «собран сегодня»: букеты, у которых вышел срок, выключаются (не удаляются) и помечаются «скрыт по таймеру».
    // Вызывает cron раз в 5 минут, а на случай, если cron не настроен, — и любая загрузка букетов (раз за запрос).
    // Если скрытый букет был «Букетом дня», галочка снимается: включённый вручную, он уже не «собран сегодня».
    public static function hideExpired(): int
    {
        self::$timersChecked = true;
        $due = Db::all('SELECT id, slug FROM bouquets WHERE hideAt IS NOT NULL AND hideAt <= NOW()');
        if (!$due) return 0;
        $ids = array_map('intval', array_column($due, 'id'));
        Db::exec('UPDATE bouquets SET hiddenByTimerAt = IF(enabled = 1, hideAt, hiddenByTimerAt), enabled = 0, hideAt = NULL WHERE id ' . Db::in($ids), $ids);
        $shop = Settings::get('shop');
        if (in_array($shop['dayBouquet'], array_column($due, 'slug'), true)) Settings::save('shop', ['dayBouquet' => ''] + $shop);
        return count($due);
    }

    // Сколько осталось до срабатывания таймера: «1 д 4 ч», «5 ч 20 мин», «12 мин» (для админки)
    public static function timerLeft(string $hideAt, ?int $now = null): string
    {
        $min = max(0, intdiv(strtotime($hideAt) - ($now ?? time()) + 59, 60));
        [$d, $h, $m] = [intdiv($min, 1440), intdiv($min % 1440, 60), $min % 60];
        if ($d) return "$d д" . ($h ? " $h ч" : '');
        if ($h) return "$h ч" . ($m ? " $m мин" : '');
        return max(1, $m) . ' мин';
    }

    // «29.10 в 15:30»
    public static function timerDate(string $at): string
    {
        return date('d.m в H:i', strtotime($at));
    }

    // Букеты целиком: с размерами, составом, цветами и их заменами — в форме, которую понимает Pricing.
    // $where — условие на таблицу bouquets (алиас b), например 'b.id IN (?, ?)'.
    public static function load(string $where = '1', array $params = []): array
    {
        if (!self::$shuffleChecked) {
            try {
                self::shuffleIfDue();
            } catch (Throwable $e) {
                app_log('shuffleIfDue: ' . $e->getMessage()); // не мешаем показать каталог
            }
        }
        $rows = Db::all("SELECT b.*, c.slug AS collectionSlug, c.name AS collectionName
            FROM bouquets b LEFT JOIN collections c ON c.id = b.collectionId
            WHERE $where ORDER BY b.sortOrder, b.id", $params);
        if (!$rows) return [];
        if (!self::$timersChecked && array_filter($rows, fn ($b) => $b['hideAt'] !== null && strtotime($b['hideAt']) <= time())) {
            self::hideExpired();
            return self::load($where, $params);
        }
        $ids = array_column($rows, 'id');
        $sizes = Db::all('SELECT * FROM bouquet_sizes WHERE bouquetId ' . Db::in($ids) . ' ORDER BY id', $ids);
        $sizeIds = array_column($sizes, 'id');
        $items = $sizeIds ? Db::all('SELECT i.sizeId, i.qty, f.id, f.name, f.kind, f.unit, f.priceKop, f.inStock, f.onlyShop
            FROM bouquet_items i JOIN flowers f ON f.id = i.flowerId
            WHERE i.sizeId ' . Db::in($sizeIds) . ' ORDER BY i.id', $sizeIds) : [];
        // Замены — свои в каждом букете (bouquet_swaps), по порядку, который задали в карточке букета
        $subs = [];
        foreach (Db::all('SELECT w.bouquetId, w.flowerId, f.name, f.inStock, f.onlyShop FROM bouquet_swaps w JOIN flowers f ON f.id = w.substituteId
            WHERE w.bouquetId ' . Db::in($ids) . ' ORDER BY w.sortOrder, f.sortOrder, f.id', $ids) as $s) {
            $subs[$s['bouquetId']][$s['flowerId']][] = ['name' => $s['name'], 'inStock' => (bool) $s['inStock'], 'onlyShop' => (string) ($s['onlyShop'] ?? '')];
        }
        $sizeBouquet = array_column($sizes, 'bouquetId', 'id');
        $bySize = [];
        foreach ($items as $i) {
            $bySize[$i['sizeId']][] = [
                'qty' => (float) $i['qty'],
                'flower' => [
                    'id' => (int) $i['id'], 'name' => $i['name'], 'kind' => $i['kind'], 'unit' => $i['unit'],
                    'priceKop' => (int) $i['priceKop'], 'inStock' => (bool) $i['inStock'], 'onlyShop' => (string) ($i['onlyShop'] ?? ''), 'substitutes' => $subs[$sizeBouquet[$i['sizeId']]][$i['id']] ?? [],
                ],
            ];
        }
        $byBouquet = [];
        foreach ($sizes as $s) {
            $byBouquet[$s['bouquetId']][] = [
                'id' => (int) $s['id'], 'code' => $s['code'], 'note' => $s['note'], 'packagingKop' => (int) $s['packagingKop'],
                'widthCm' => (int) ($s['widthCm'] ?? 0), 'heightCm' => (int) ($s['heightCm'] ?? 0),
                'items' => $bySize[$s['id']] ?? [],
            ];
        }
        $rows = self::ranked($rows, Settings::get('shop')['dayBouquet']);
        return array_map(fn ($b) => self::preorder([
            'id' => (int) $b['id'], 'slug' => $b['slug'], 'name' => $b['name'], 'description' => $b['description'],
            'format' => $b['format'], 'enabled' => (bool) $b['enabled'], 'hideAt' => $b['hideAt'], 'hiddenByTimerAt' => $b['hiddenByTimerAt'], 'isHit' => (bool) $b['isHit'], 'isExclusive' => (bool) $b['isExclusive'],
            'isPinned' => (bool) $b['isPinned'], 'weddingOnly' => (bool) $b['weddingOnly'], 'onlyShop' => (string) ($b['onlyShop'] ?? ''),
            'photoSize' => $b['photoSize'], 'colors' => Db::fromJson($b['colors']), 'occasions' => Db::fromJson($b['occasions']),
            'sections' => Db::fromJson($b['sections']), 'photos' => Db::fromJson($b['photos']), 'sortOrder' => (int) $b['sortOrder'],
            'video' => (string) ($b['video'] ?? ''),
            'photoFocus' => self::focusMap($b['photoFocus'] ?? null),
            'collectionId' => $b['collectionId'] === null ? null : (int) $b['collectionId'],
            'collectionSlug' => $b['collectionSlug'], 'collectionName' => $b['collectionName'],
            'sizes' => $byBouquet[$b['id']] ?? [],
        ]), $rows);
    }

    // Свадебные букеты (повод «Для невест») собираем только по предзаказу: цветы под них заказывают отдельно,
    // поэтому «нет в наличии» их не скрывает и замен не включает (решение владельца 2026-11-15).
    // Цветы такого букета для расчёта считаются в наличии; 'preorder' => true — для пометки на сайте и в заказе.
    public static function isPreorder(array $b): bool
    {
        return in_array('wedding', $b['occasions'] ?? [], true);
    }

    public static function preorder(array $b): array
    {
        $b['preorder'] = self::isPreorder($b);
        if (!$b['preorder']) return $b;
        foreach ($b['sizes'] as &$s) foreach ($s['items'] as &$i) $i['flower']['inStock'] = true;
        return $b;
    }

    // Кадр фото (миграция 015): {"/uploads/a.jpg": [x, y]} в процентах. Чужое и кривое отбрасываем.
    public static function focusMap(mixed $json): array
    {
        $map = is_array($json) ? $json : Db::fromJson(is_string($json) ? $json : null);
        $out = [];
        if (!is_array($map)) return $out;
        foreach ($map as $path => $xy) {
            if (!is_string($path) || !is_array($xy) || count($xy) !== 2 || !array_is_list($xy)) continue;
            [$x, $y] = $xy;
            if (!is_int($x) && !is_float($x) || !is_int($y) && !is_float($y)) continue;
            $out[$path] = [(int) round(max(0, min(100, $x))), (int) round(max(0, min(100, $y)))];
        }
        return $out;
    }

    // «35% 20%» для style="object-position: …"; по центру (50/50) или не задан — null
    public static function focusCss(array $focus, ?string $path): ?string
    {
        $xy = $path !== null ? ($focus[$path] ?? null) : null;
        return $xy && $xy !== [50, 50] ? "{$xy[0]}% {$xy[1]}%" : null;
    }

    // Букет для витрины. Невидимые (выключены или не из чего собрать) → null.
    // sizes — только доступные, по порядку XS…XXL: ['code','note','priceKop','composition','flowers'].
    public static function toView(array $b): ?array
    {
        if (!Pricing::visibility($b)['visible']) return null;
        $shops = Settings::get('delivery')['shops'];
        $only = fn (array $s) => self::onlyShop($b, $s, $shops);
        $sizes = array_map(fn ($s) => [
            'code' => $s['code'],
            'note' => $s['note'],
            'priceKop' => Pricing::sizePriceKop($s),
            'composition' => Pricing::compositionText($s['items']),
            'flowers' => Pricing::flowerCount($s['items']),
            'widthCm' => $s['widthCm'] ?? 0, 'heightCm' => $s['heightCm'] ?? 0, // в см, 0 — не указано
            // «Только из Уручья»: код филиала и подпись; '' — из любого
            'onlyShop' => $only($s),
            'onlyShopLabel' => Text::onlyShop($only($s), $shops),
        ], Pricing::availableSizes($b));
        $def = Pricing::defaultSize($b);
        $names = [];
        foreach (Pricing::sortSizes($b['sizes']) as $s) foreach ($s['items'] as $i) $names[$i['flower']['name']] = true;
        $sections = $b['sections'];
        if (!in_array('mono', $sections, true) && !in_array('nomono', $sections, true) && self::isMono($b)) $sections[] = 'mono';
        return [
            'id' => $b['id'], 'slug' => $b['slug'], 'name' => $b['name'], 'description' => $b['description'],
            'format' => $b['format'], 'isHit' => $b['isHit'], 'isExclusive' => $b['isExclusive'], 'isPinned' => $b['isPinned'], 'hideAt' => $b['hideAt'],
            'weddingOnly' => $b['weddingOnly'] && in_array('wedding', $b['occasions'], true),
            'preorder' => !empty($b['preorder']), // свадебный — по предзаказу
            'colors' => $b['colors'], 'occasions' => $b['occasions'], 'sections' => $sections,
            'photos' => $b['photos'] ? array_map([Uploads::class, 'url'], $b['photos']) : [self::PLACEHOLDER],
            'video' => !empty($b['video']) && Uploads::isVideoPath($b['video']) ? Uploads::url($b['video']) : '',
            // кадр каждого фото для CSS object-position («50% 30%») или null — по центру
            'photoPos' => $b['photos'] ? array_map(fn ($p) => self::focusCss($b['photoFocus'] ?? [], $p), $b['photos']) : [null],
            'collectionId' => $b['collectionId'], 'collectionSlug' => $b['collectionSlug'], 'collectionName' => $b['collectionName'],
            'flowerNames' => array_keys($names),
            'sizes' => $sizes,
            'defaultSize' => $def['code'],
            'priceKop' => Pricing::sizePriceKop($def),
            // пометка на карточке — по размеру, который там продаётся (по умолчанию)
            'onlyShop' => $only($def),
            'onlyShopLabel' => Text::onlyShop($only($def), $shops),
        ];
    }

    // Из какого одного филиала можно заказать этот размер букета: галочка у букета или цветы только оттуда без замены.
    // '' — из любого. Код несуществующего магазина (удалили в настройках) не считается.
    public static function onlyShop(array $b, array $size, array $shops): string
    {
        $codes = array_column($shops, 'code');
        $code = Pricing::sizeOnlyShop($size, (string) ($b['onlyShop'] ?? ''), $codes);
        return in_array($code, $codes, true) ? $code : '';
    }

    // Монобукет — во всех размерах один вид цветов (зелень и декор не считаются). Вид = первое слово названия:
    // «Роза Кения» и «Роза кустовая» — обе розы. Такие букеты сами попадают в раздел «Монобукеты».
    public static function isMono(array $b): bool
    {
        $kinds = [];
        foreach ($b['sizes'] as $s) foreach ($s['items'] as $i) {
            if (($i['flower']['kind'] ?? 'FLOWER') !== 'FLOWER') continue; // зелень и декор
            $kinds[mb_strtolower(preg_split('/[\s,]+/u', trim($i['flower']['name']))[0])] = true;
        }
        return count($kinds) === 1;
    }

    // Все видимые букеты для витрины
    public static function visible(string $where = '1', array $params = []): array
    {
        return array_values(array_filter(array_map([self::class, 'toView'], self::load("b.enabled = 1 AND ($where)", $params))));
    }

    public static function bySlug(string $slug): ?array
    {
        $b = self::load('b.slug = ?', [$slug])[0] ?? null;
        return $b ? self::toView($b) : null;
    }

    // Свадебный букет с галочкой «Только в свадебном разделе» виден лишь в разделе «Свадебные букеты» (повод wedding):
    // главная, общий каталог, поиск, другие разделы и «Похожие» его не показывают. Прямая ссылка и корзина работают.
    public static function general(array $list): array
    {
        return array_values(array_filter($list, fn ($b) => empty($b['weddingOnly'])));
    }

    // Фильтр каталога: occasion, price ['min','max'], flower, colors [...] (хотя бы один), format, section (раздел, отмеченный в админке: «Авторские», «Монобукеты» (+ сами), «Вау-букеты»), collection, q (поиск)
    public static function filter(array $list, array $f): array
    {
        $q = mb_strtolower(trim($f['q'] ?? ''));
        if (($f['occasion'] ?? null) !== 'wedding') $list = self::general($list);
        $section = $f['section'] ?? '';
        if (isset(Season::EDITIONS[$section])) {
            if (Season::design() !== $section) return [];
            $ids = Season::cfg()['picks'][$section] ?? null;
            $selection = $ids === null ? null : array_flip($ids);
            $list = array_filter($list, fn ($b) => Season::matches($b, $section, $selection));
            unset($f['section']);
        }
        return array_values(array_filter($list, function ($b) use ($f, $q) {
            if (!empty($f['occasion']) && !in_array($f['occasion'], $b['occasions'], true)) return false;
            if (!empty($f['colors']) && !array_intersect($f['colors'], $b['colors'])) return false;
            if (!empty($f['price']) && ($b['priceKop'] < $f['price']['min'] || $b['priceKop'] >= $f['price']['max'])) return false;
            if (!empty($f['flower'])) {
                $needle = mb_strtolower($f['flower']);
                // раздел «Розы» (flower=Роза): ещё и букеты, отмеченные в админке
                $marked = $needle === 'роза' && in_array('roses', $b['sections'] ?? [], true);
                if (!$marked && !array_filter($b['flowerNames'], fn ($n) => str_contains(mb_strtolower($n), $needle))) return false;
            }
            if (!empty($f['format']) && $b['format'] !== $f['format'] && !in_array($f['format'], $b['sections'] ?? [], true)) return false;
            if (!empty($f['section']) && !in_array($f['section'], $b['sections'] ?? [], true)) return false;
            if (!empty($f['collection']) && $b['collectionSlug'] !== $f['collection']) return false;
            if ($q !== '') {
                $hay = mb_strtolower(implode(' ', [$b['name'], $b['description'], ...$b['flowerNames']]));
                // «розы» должно находить «роза»: сравниваем по основе слова
                foreach (preg_split('/\s+/u', $q) as $w) {
                    if (mb_strlen($w) > 4) $w = mb_substr($w, 0, -1);
                    if (!str_contains($hay, $w)) return false;
                }
            }
            return true;
        }));
    }

    // Массовые действия в списке букетов (галочки у букетов → «Применить»). Возвращает, какие поля поменять у букета,
    // [] — менять нечего, null — такого действия нет. $b — строка из bouquets (occasions и sections — JSON).
    // Действия: show, hide, pin, unpin, hit, unhit, section-add:<раздел>, section-remove:<раздел>, occasion-add:<повод>, occasion-remove:<повод>.
    public static function bulkPatch(array $b, string $action): ?array
    {
        [$verb, $arg] = array_pad(explode(':', $action, 2), 2, '');
        $flag = ['show' => ['enabled', 1], 'hide' => ['enabled', 0], 'pin' => ['isPinned', 1], 'unpin' => ['isPinned', 0], 'hit' => ['isHit', 1], 'unhit' => ['isHit', 0]];
        if (isset($flag[$verb]) && $arg === '') {
            [$col, $v] = $flag[$verb];
            if ((int) $b[$col] === $v) return [];
            // включили вручную — пометка «скрыт по таймеру» больше не нужна (как у переключателя «Показывать»)
            return $verb === 'show' ? ['enabled' => 1, 'hiddenByTimerAt' => null] : [$col => $v];
        }
        // «Экзотика» среди разделов — это повод exotic
        if (($verb === 'section-add' || $verb === 'section-remove') && $arg === 'exotic') $verb = str_replace('section', 'occasion', $verb);
        if ($verb === 'section-add' || $verb === 'section-remove') {
            if (!in_array($arg, Occasions::STORED_SECTIONS, true)) return null;
            $col = 'sections';
        } elseif ($verb === 'occasion-add' || $verb === 'occasion-remove') {
            if (!in_array($arg, array_column(Occasions::LIST, 'slug'), true)) return null;
            $col = 'occasions';
        } else {
            return null;
        }
        $list = Db::fromJson($b[$col] ?? '[]') ?: [];
        $has = in_array($arg, $list, true);
        if (str_ends_with($verb, '-add') === $has && !($verb === 'section-add' && $arg === 'mono' && in_array('nomono', $list, true))) return [];
        $list = str_ends_with($verb, '-add') ? [...$list, $arg] : array_values(array_diff($list, [$arg]));
        // «+ Монобукеты» отменяет и «не монобукет», снятый в карточке
        if ($verb === 'section-add' && $arg === 'mono') $list = array_values(array_diff($list, ['nomono']));
        return [$col => Db::json($list)];
    }
}
