<?php
// Поиск (SEO): адреса разделов каталога, перенаправления со старого сайта, canonical, разметка schema.org.
// Старый сайт artflora.by (Simpla) прочитан 2026-10-24: 43 статьи /blog/…, 51 раздел /catalog/…, 147 букетов /products/….
// Разделы, у которых были позиции в поиске, остаются по старым адресам (LANDINGS), остальные — 301 на похожий раздел.
final class Seo
{
    // Ключ IndexNow (не секрет: он и так лежит на сайте по адресу /<ключ>.txt)
    public const INDEXNOW_KEY = '577b1ea505881c525cdd56e78147d1a6';

    // Основной домен. На других адресах (test.artflora.by) сайт закрыт от поисковиков, чтобы не было копий.
    public const MAIN_HOST = 'artflora.by';

    // Разделы каталога с понятными адресами: /catalog/<адрес> = каталог с готовым фильтром.
    // h1 — [обычные слова, рукописное слово]. Первые адреса взяты со старого сайта как есть.
    // Текст внизу общего каталога (/catalog без фильтров) — для поиска «букеты Минск», «купить цветы Минск»
    public const CATALOG_TEXT = [
        'В каталоге «Артфлора.by» — букеты из роз, хризантем, пионовидных роз и сезонных цветов, композиции в шляпных коробках и корзинах, свадебные букеты и цветы поштучно. Цены указаны сразу за готовый букет, без доплат за упаковку.',
        'Купить цветы в Минске с доставкой можно прямо здесь: выберите букет и размер, укажите адрес, удобную дату и время. Привезём из ближайшего салона — в Уручье или Малиновке, а перед отправкой пришлём фото именно вашего букета.',
    ];

    public const LANDINGS = [
        'ranunkulyusy' => [
            'filter' => ['section' => 'ranunculus'], 'h1' => ['Букеты с', 'ранункулюсами'],
            'title' => 'Ранункулюсы в Минске — букеты с доставкой',
            'description' => 'Букеты с ранункулюсами в Минске. Выберите оттенок и размер, получите фото букета перед отправкой.',
        ],
        '14-fevralya' => [
            'filter' => ['section' => 'valentine'], 'h1' => ['Букеты к', '14 февраля'],
            'title' => 'Букеты на 14 февраля с доставкой по Минску',
            'description' => 'Цветы ко Дню влюблённых с доставкой по Минску. Подпишем открытку от руки и пришлём фото букета.',
        ],
        // Сезонный раздел (Season, решение владельца 2026-11-12): до 25 декабря — «Зимнее настроение», потом — «Новый год».
        // Букеты одни и те же (sections = 'newyear'), второй адрес на это время ведёт на первый (routes/seo.php).
        'zimnee-nastroenie' => [
            'filter' => ['section' => 'newyear'], 'h1' => ['Зимнее', 'настроение'],
            'title' => 'Зимние букеты от 45 BYN с доставкой по Минску',
            'description' => 'Зимние букеты и новогодние композиции от 45 BYN. Доставка по Минску, фото готового букета перед отправкой, гарантия свежести и самовывоз −10%.',
        ],
        'novyj-god' => [
            'filter' => ['section' => 'newyear'], 'h1' => ['Новогодние', 'букеты'],
            'title' => 'Новогодние букеты и композиции с доставкой по Минску',
            'description' => 'Новогодние букеты, композиции на праздничный стол и подарки коллегам. Доставка по Минску, фото букета до отправки.',
        ],
        // Решение владельца 2026-11-03. Букеты отмечают в админке: «Разделы каталога» → «Авторские букеты».
        'avtorskie-bukety' => [
            'filter' => ['section' => 'author'], 'h1' => ['Авторские', 'букеты'],
            'title' => 'Авторские букеты с доставкой по Минску',
            'description' => 'Авторские букеты от флористов «Артфлора.by»: необычные сочетания цветов, собранные с душой. Доставка по Минску в день заказа, фото букета до отправки.',
        ],
        // Адрес со старого сайта. Сюда сами попадают букеты из одного вида цветов, остальные можно отметить в админке.
        'monobukety' => [
            'filter' => ['section' => 'mono'], 'h1' => ['Моно', 'букеты'],
            'title' => 'Монобукеты из роз, тюльпанов, хризантем с доставкой по Минску',
            'description' => 'Монобукеты из одного вида цветов: розы, тюльпаны, хризантемы, гортензии, пионы. Доставка по Минску в день заказа, фото букета до отправки.',
        ],
        // Адрес со старого сайта. Букеты в раздел отмечают в админке: «Разделы каталога» → «Вау-букеты».
        'vau--bukety-' => [
            'filter' => ['section' => 'wow'], 'h1' => ['Вау-', 'букеты'],
            'title' => 'Вау-букеты: большие и роскошные букеты с доставкой по Минску',
            'description' => 'Большие букеты, от которых говорят «вау»: 51, 101 роза, пышные сборные букеты и композиции. Доставка по Минску в день заказа, фото букета до отправки.',
        ],
        // Страницы районов (2026-11-02, SEO под «цветы Уручье», «цветы Малиновка»): все букеты, свой заголовок и текст.
        'tsvety-uruchye' => [
            'filter' => [], 'district' => true, 'shop' => 'uruchye', 'h1' => ['Цветы', 'в Уручье'],
            'title' => 'Цветы в Уручье: салон цветов на Независимости 168/1 и доставка',
            'description' => 'Салон цветов «Артфлора.by» в Уручье на пр. Независимости, 168/1: букеты, розы, корзины. Доставка по Уручью, Боровой, Копищу и всему Минску, самовывоз −{{pickupPct}}%.',
            'areas' => ['Уручье', 'Боровая', 'Новая Боровая', 'Копище', 'Зелёный Луг', 'Восток', 'Степянка'],
            'text' => [
                'Наш салон в Уручье работает на пр. Независимости, 168/1. Здесь всегда есть свежие розы, хризантемы, сезонные цветы и готовые букеты, а флорист соберёт букет под ваш повод и бюджет.',
                'Из этого салона мы быстрее всего доставляем цветы по Уручью, Боровой, Новой Боровой, Копищу, Зелёному Лугу, Востоку и Степянке, а также в соседние районы Минска и Минского района. Забрать букет самому можно со скидкой на самовывоз.',
            ],
        ],
        'tsvety-malinovka' => [
            'filter' => [], 'district' => true, 'shop' => 'malinovka', 'h1' => ['Цветы', 'в Малиновке'],
            'title' => 'Цветы в Малиновке: салон цветов на Яна Чечота 7 и доставка',
            'description' => 'Салон цветов «Артфлора.by» в Малиновке на ул. Яна Чечота, 7: букеты, розы, корзины. Доставка по Малиновке, Михалово, Брилевичам и всему Минску, самовывоз −{{pickupPct}}%.',
            'areas' => ['Малиновка', 'Михалово', 'Брилевичи', 'Курасовщина', 'Юго-Запад', 'Сухарево'],
            'text' => [
                'Наш салон в Малиновке работает на ул. Яна Чечота, 7. Здесь всегда есть свежие розы, хризантемы, сезонные цветы и готовые букеты, а флорист соберёт букет под ваш повод и бюджет.',
                'Из этого салона мы быстрее всего доставляем цветы по Малиновке, Михалово, Брилевичам, Курасовщине, Юго-Западу и Сухарево, а также в соседние районы Минска и Минского района. Забрать букет самому можно со скидкой на самовывоз.',
            ],
        ],
        'svadebnye-bukety' => [
            'filter' => ['occasion' => 'wedding'], 'h1' => ['Свадебные', 'букеты'],
            'title' => 'Букет невесты и свадебные букеты в Минске с доставкой',
            'description' => 'Букет невесты и свадебные букеты в Минске: соберём под платье и цветотип, привезём к нужному часу. Салоны в Уручье и Малиновке, фото букета до отправки.',
            'text' => [
                'Букет невесты собираем под платье, образ и цветотип: нежные пионовидные розы, классические белые букеты, яркие сезонные композиции. Флорист поможет выбрать форму и размер, чтобы букет было удобно держать весь день.',
                'Сделаем бутоньерку жениху и букеты для подружек невесты в одном стиле. Привезём к нужному часу по Минску, а накануне пришлём фото готового букета.',
            ],
        ],
        'den-materi' => [
            'filter' => ['occasion' => 'mom'], 'h1' => ['Цветы', 'маме'],
            'title' => 'Цветы маме и на День матери с доставкой по Минску',
            'description' => 'Букеты для мамы и на День матери (14 октября) с доставкой по Минску в день заказа. Пришлём фото букета до отправки, открытка бесплатно по желанию.',
        ],
        'lyubimoj' => [
            'filter' => ['occasion' => 'love'], 'h1' => ['Цветы', 'любимой'],
            'title' => 'Цветы любимой девушке с доставкой по Минску',
            'description' => 'Букеты любимой: розы, пионовидные розы, нежные сборные букеты. Доставка по Минску в день заказа, фото букета перед отправкой.',
        ],
        'na-den-rozhdeniya' => [
            'filter' => ['occasion' => 'birthday'], 'h1' => ['Цветы на', 'день рождения'],
            'title' => 'Цветы на день рождения с доставкой по Минску',
            'description' => 'Букеты на день рождения и юбилей с доставкой по Минску. Соберём к нужному часу, пришлём фото до отправки, подкормка в подарок, открытка бесплатно по желанию.',
        ],
        'kollege' => [
            'filter' => ['occasion' => 'colleague'], 'h1' => ['Цветы', 'коллеге'],
            'title' => 'Цветы коллеге и руководителю с доставкой по Минску',
            'description' => 'Сдержанные и красивые букеты коллеге, руководителю, учителю. Доставка в офис по Минску, оплата через ЕРИП, картой Visa, MasterCard, МИР (WebPay) или безнал для организаций.',
        ],
        'bez-povoda' => [
            'filter' => ['occasion' => 'nothing'], 'h1' => ['Цветы', 'без повода'],
            'title' => 'Букеты без повода с доставкой по Минску',
            'description' => 'Небольшие букеты и знаки внимания без повода. Доставка по Минску в день заказа, самовывоз из салонов в Уручье и Малиновке −10%.',
        ],
        'sbornye-bukety-iz-ekzoticheskih-tsvetov' => [
            'filter' => ['occasion' => 'exotic'], 'h1' => ['Букеты с', 'экзотикой'],
            'title' => 'Сборные букеты из экзотических цветов в Минске',
            'description' => 'Сборные букеты с экзотическими цветами: протеи, орхидеи, калла. Купить в Минске с доставкой на дом, фото букета до отправки.',
        ],
        'kompozitsii-v-shlyapnyh-korobkah' => [
            'filter' => ['format' => 'HATBOX'], 'h1' => ['Цветы в', 'шляпной коробке'],
            'title' => 'Цветы в шляпной коробке купить в Минске с доставкой',
            'description' => 'Композиции из живых цветов в шляпных коробках с доставкой по Минску. Стоят долго, не нужна ваза. Фото до отправки.',
            'text' => [
                'Цветы в шляпной коробке выглядят стильно и не требуют вазы: композиция собрана во флористической губке, которую достаточно иногда поливать. Коробку удобно везти, дарить и ставить на стол.',
                'Доставим цветы в коробке по Минску в удобное время, а перед отправкой пришлём фото. Можно забрать самому в салонах в Уручье и Малиновке со скидкой на самовывоз.',
            ],
        ],
        'korziny-s-tsvetami' => [
            'filter' => ['format' => 'BASKET'], 'h1' => ['Корзины', 'с цветами'],
            'title' => 'Корзины с цветами купить в Минске с доставкой',
            'description' => 'Цветочные композиции в корзинах с доставкой по Минску: на юбилей, свадьбу, для коллег. Соберём к нужному часу.',
            'text' => [
                'Корзина с цветами — подарок, который не нужно ставить в вазу: цветы стоят во флористической губке с водой и долго остаются свежими. Такие композиции дарят на юбилей, руководителю, коллегам и на свадьбу.',
                'Соберём корзину с розами, хризантемами, гортензией или сезонными цветами и привезём по Минску к нужному часу. Организациям выставим счёт для безналичной оплаты.',
            ],
        ],
        'sumochki-s-tsvetami' => [
            'filter' => ['format' => 'BAG'], 'h1' => ['Сумочки', 'с цветами'],
            'title' => 'Сумочки с цветами с доставкой по Минску',
            'description' => 'Цветы в сумочке: удобно нести и дарить, не нужна ваза. Доставка по Минску в день заказа.',
        ],
        'rozy' => [
            'filter' => ['flower' => 'Роза'], 'h1' => ['Букеты из', 'роз'],
            'title' => 'Розы в Минске купить с доставкой: букеты из роз',
            'description' => 'Букеты из роз с доставкой по Минску: эквадорские, кенийские, кустовые и пионовидные розы, 25, 51 и 101 роза. Всегда свежие, фото до отправки.',
            'text' => [
                'Розы — самые популярные цветы в Минске, и у нас их всегда много: эквадорские с крупным бутоном, кенийские, кустовые и пионовидные. Собираем монобукеты из 15, 25, 51 и 101 розы, а также сборные букеты, где розы сочетаются с эвкалиптом, гортензией и альстромерией.',
                'Букет из роз можно заказать с доставкой по Минску и Минскому району в удобную для вас дату и время или забрать самому в Уручье или Малиновке со скидкой. Перед отправкой пришлём фото именно вашего букета, а подкормка в пакетике поможет розам простоять дольше.',
            ],
        ],
        'gortenzii' => [
            'filter' => ['flower' => 'Гортензия'], 'h1' => ['Букеты с', 'гортензией'],
            'title' => 'Гортензии и букеты с гортензией с доставкой по Минску',
            'description' => 'Букеты с гортензией с доставкой по Минску. Свежие гортензии в салонах «Artflora.by» в Уручье и Малиновке.',
        ],
        'alstromeriya-' => [
            'filter' => ['flower' => 'Альстромерия'], 'h1' => ['Букеты с', 'альстромерией'],
            'title' => 'Альстромерия и букеты с альстромерией в Минске',
            'description' => 'Букеты с альстромерией с доставкой по Минску: стоят до двух недель. Фото букета до отправки, самовывоз −10%.',
        ],
        'hrizantemy' => [
            'filter' => ['flower' => 'Хризантема'], 'h1' => ['Букеты с', 'хризантемами'],
            'title' => 'Хризантемы и букеты с хризантемами в Минске',
            'description' => 'Букеты с хризантемами с доставкой по Минску. Кустовые и одноголовые хризантемы, стоят долго.',
        ],
        'buketykompozitsii-do-150-rublej-' => [
            'filter' => ['price' => 'to100'], 'h1' => ['Букеты', 'до 100 BYN'],
            'title' => 'Недорогие букеты до 100 рублей с доставкой по Минску',
            'description' => 'Красивые букеты и композиции до 100 BYN с доставкой по Минску. Пришлём фото букета до отправки.',
        ],
        'buketykompozitsii-ot-150-rublej' => [
            'filter' => ['price' => 'from150'], 'h1' => ['Большие', 'букеты'],
            'title' => 'Большие и премиум букеты от 150 рублей в Минске',
            'description' => 'Большие букеты и премиальные композиции от 150 BYN с доставкой по Минску. Бесплатная доставка от {{freeFrom}}.' /* сумма из админки, подставляет routes/shop.php */,
        ],
    ];

    // Старые разделы без пары → похожий новый раздел. Всё остальное из /catalog/… → /catalog.
    public const OLD_CATALOG = [
        'bukety-s-rozami-' => 'rozy', '51roza--ekvador-' => 'rozy', '101-roza-ekvador-' => 'rozy', 'rozy-' => 'rozy',
        'kustovye-rozy-buketykompozitsii-' => 'rozy', 'rozy-k-14-fevralya-' => 'rozy', 'rozy-k-8-marta-' => 'rozy',
        'svadebnye-bukety-do-120-rublej-' => 'svadebnye-bukety', 'svadebnye-bukety-ot-120-do-160-rublej-' => 'svadebnye-bukety',
        'svadebnye-bukety-ot-160-do-300-rublej-' => 'svadebnye-bukety', 'stojkie-svadebnye-bukety-' => 'svadebnye-bukety',
        'svadba' => 'svadebnye-bukety',
        'shlyapnye-korobki-ot-100-do-150-rublej' => 'kompozitsii-v-shlyapnyh-korobkah',
        'shlyapnye-korobki-ot-150-rublej' => 'kompozitsii-v-shlyapnyh-korobkah',
        'shlyapnye-korobki-k-14-fevralya-' => 'kompozitsii-v-shlyapnyh-korobkah',
        'shlyapnye-korobki-k-8-marta-' => 'kompozitsii-v-shlyapnyh-korobkah',
        'korziny-k-14-fevralya-' => 'korziny-s-tsvetami', 'korziny-ot-klassa-' => 'korziny-s-tsvetami',
        'sumochki-k-14-fevralya' => 'sumochki-s-tsvetami',
        'hrizantemy-' => 'hrizantemy',
        'den-rozhdeniya' => 'na-den-rozhdeniya', 'yubilej' => 'na-den-rozhdeniya',
        'svidanie' => 'lyubimoj', 'bukety-k-14-fevralya' => 'lyubimoj', 'bukety-k-8-marta-' => 'lyubimoj',
        'znak-vnimaniya' => 'bez-povoda',
        'novogodnie-kompozitsii-so-svechami-' => 'novyj-god', 'novogodnie-venki-' => 'novyj-god', 'yaschiki-v-novogodnem-stile-' => 'novyj-god',
    ];

    // Старые страницы магазина → новые адреса
    public const OLD_PAGES = [
        '/dostavka' => '/delivery', '/oplata' => '/delivery', '/obmen-i-vozvrat-tovara-' => '/delivery#vozvrat',
        '/actions' => '/catalog', '/products' => '/catalog', '/catalog/katalog' => '/catalog',
    ];

    // Старая карточка букета: слова в адресе → раздел. Порядок важен: свадебный букет из роз — свадебный.
    public const PRODUCT_WORDS = [
        'svadeb' => 'svadebnye-bukety', 'nevest' => 'svadebnye-bukety',
        'shlyapn' => 'kompozitsii-v-shlyapnyh-korobkah', 'korob' => 'kompozitsii-v-shlyapnyh-korobkah',
        'korzin' => 'korziny-s-tsvetami', 'sumk' => 'sumochki-s-tsvetami', 'sumoch' => 'sumochki-s-tsvetami',
        'gortenz' => 'gortenzii', 'alstromer' => 'alstromeriya-', 'hrizantem' => 'hrizantemy',
        'roz' => 'rozy',
    ];

    public static function isMainSite(): bool
    {
        $host = strtolower((string) parse_url(Config::siteUrl(), PHP_URL_HOST));
        return $host === self::MAIN_HOST || $host === 'www.' . self::MAIN_HOST;
    }

    public static function absUrl(string $path): string
    {
        if (preg_match('#^https?://#', $path)) return $path;
        return Config::siteUrl() . '/' . ltrim($path, '/');
    }

    // Адрес раздела по фильтру каталога, если ровно такой раздел есть: ['occasion' => 'wedding'] → /catalog/svadebnye-bukety
    public static function landingFor(array $filter): ?string
    {
        if ($filter == ['section' => Season::SECTION]) return Season::PHASES[Season::phase()]['slug'];
        foreach (self::LANDINGS as $slug => $l) if ($l['filter'] == $filter) return $slug;
        return null;
    }

    // Ссылка на каталог с фильтром: есть такой раздел — его понятный адрес, иначе /catalog?…
    public static function catalogUrl(array $filter): string
    {
        $filter = array_filter($filter, fn ($v) => $v !== null && $v !== '');
        if (!$filter) return '/catalog';
        $slug = self::landingFor($filter);
        return $slug ? "/catalog/$slug" : '/catalog?' . http_build_query($filter);
    }

    // canonical каталога: фильтр «повод / формат / цветок / цена» по одному → адрес раздела;
    // сортировка, «показать ещё» и цвет на адрес не влияют. Поиск и сложные сочетания → null (их не индексируем).
    public static function catalogCanonical(array $sp): ?string
    {
        if (($sp['q'] ?? '') !== '') return null;
        $main = array_intersect_key($sp, array_flip(['occasion', 'format', 'section', 'flower', 'price', 'collection']));
        return count($main) > 1 ? null : self::catalogUrl($main);
    }

    // «Зимнее настроение» и «Новый год» — один раздел под двумя названиями: адрес, который сейчас не действует, ведёт на действующий
    public static function seasonRedirect(string $slug): ?string
    {
        $section = self::LANDINGS[$slug]['filter']['section'] ?? '';
        if (isset(Season::EDITIONS[$section])) return Season::design() === $section ? null : '/catalog';
        if (!in_array($slug, [Season::WINTER_SLUG, Season::NEWYEAR_SLUG], true)) return null;
        $now = Season::PHASES[Season::phase()]['slug'];
        return $slug === $now ? null : "/catalog/$now";
    }

    // Куда вести старый адрес /catalog/<slug>
    public static function oldCatalogTarget(string $slug): string
    {
        if (isset(self::LANDINGS[$slug])) return "/catalog/$slug";
        return isset(self::OLD_CATALOG[$slug]) ? '/catalog/' . self::OLD_CATALOG[$slug] : '/catalog';
    }

    // Куда вести старый адрес /products/<slug>, если такого букета на новом сайте нет
    public static function oldProductTarget(string $slug): string
    {
        foreach (self::PRODUCT_WORDS as $word => $landing) if (str_contains($slug, $word)) return "/catalog/$landing";
        return '/catalog';
    }

    // Вопросы и ответы внизу главной (решение 2026-11-01, SEO под «доставка цветов Минск»): цены берём из настроек,
    // тот же список уходит в разметку FAQPage, чтобы Яндекс и Google могли показать ответы прямо в поиске.
    public static function homeFaq(array $shop, array $delivery): array
    {
        $shops = implode(' и ', array_map(fn ($s) => "{$s['name']} ({$s['address']})", $delivery['shops']));
        $zones = array_map(fn ($z) => Money::format((int) $z['priceKop']), $delivery['zones']);
        return [
            ['Сколько стоит доставка цветов по Минску?',
                'Доставка по Минску стоит от ' . Money::format(Delivery::minKop($delivery)) . ' до ' . end($zones) . ' — зависит от того, как далеко адрес от ближайшего нашего магазина. За МКАД — ' . Money::format($delivery['outsideMkadKop']) . '. При заказе от ' . Money::format($delivery['freeFromKop']) . ' доставка по Минску бесплатная, кроме дат с праздничным тарифом, а самовывоз дешевле на ' . $delivery['pickupDiscountPct'] . '%.'],
            ['Можно ли заказать букет с доставкой сегодня?',
                'Да. Букет можно заказать на сегодня, если до доставки осталось ' . Text::fromHours($shop['leadHours']) . '. Мы везём цветы из ближайшего салона, поэтому доставка по Минску в день заказа — обычное дело.'],
            ['Как убедиться, что букет будет как на фото?',
                'Перед отправкой флорист присылает фото именно вашего букета в Viber или Telegram. Если что-то не нравится, поправим до того, как курьер выедет.'],
            ['Где можно забрать букет самому?',
                "В наших салонах: $shops. Самовывоз со скидкой {$delivery['pickupDiscountPct']}%, оплатить можно на месте картой или наличными."],
            ['Как оплатить заказ?',
                'Через ЕРИП, картой Visa, MasterCard или МИР по ссылке WebPay, а организации — безналичным расчётом по счёту. При самовывозе — в магазине.'],
            ['Что положить к букету?',
                'К каждому букету кладём в подарок подкормку для цветов. Открытку с вашим текстом подпишем бесплатно, если она нужна: добавьте её к букету при заказе. Свежесть гарантируем 24 часа: если с букетом что-то не так, заменим.'],
        ];
    }

    public static function faqLd(array $faq): array
    {
        return ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn ($q) => [
            '@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $q[1]],
        ], $faq)];
    }

    // Каталог как понятная поисковику коллекция товаров. На странице оставляем только ссылки,
    // названия и изображения: полная Product-разметка с ценами живёт в карточке каждого букета.
    public static function collection(string $name, string $path, array $bouquets): array
    {
        $items = [];
        foreach (array_slice(array_values($bouquets), 0, 24) as $i => $b) {
            $items[] = array_filter([
                '@type' => 'ListItem',
                'position' => $i + 1,
                'url' => self::absUrl('/bouquet/' . rawurlencode($b['slug'])),
                'name' => $b['name'],
                'image' => isset($b['photos'][0]) ? self::absUrl($b['photos'][0]) : null,
            ], fn ($v) => $v !== null);
        }
        return [
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            '@id' => self::absUrl($path) . '#collection',
            'name' => $name,
            'url' => self::absUrl($path),
            'inLanguage' => 'ru',
            'isPartOf' => ['@id' => Config::siteUrl() . '/#site'],
            'mainEntity' => [
                '@type' => 'ItemList',
                'numberOfItems' => count($bouquets),
                'itemListElement' => $items,
            ],
        ];
    }

    public static function districtShop(array $landing, array $delivery): ?array
    {
        $code = $landing['shop'] ?? '';
        foreach ($delivery['shops'] ?? [] as $s) if (($s['code'] ?? '') === $code) return $s;
        return null;
    }

    // Ответы видны человеку и дословно дублируются в FAQPage: это полезнее и для обычного поиска,
    // и для ответов поисковых ИИ, чем скрытая «SEO-разметка» без текста на странице.
    public static function districtFaq(array $landing, array $shop, array $delivery): array
    {
        $areas = implode(', ', $landing['areas'] ?? [$shop['name']]);
        return [
            ["Где находится магазин цветов в {$shop['name']}?",
                "Салон «Artflora.by» находится по адресу: {$shop['address']}. Время работы: {$shop['hours']}.",],
            ["Можно ли заказать доставку цветов в {$shop['name']} сегодня?",
                "Да. Выберите букет на сайте и доступное время. Перед отправкой флорист пришлёт фото готового букета, а курьер доставит заказ по адресу.",],
            ['В какие районы вы доставляете из этого салона?',
                "Ближайшие районы: $areas. Также доставляем цветы по всему Минску и в доступные зоны Минского района.",],
            ['Есть ли скидка на самовывоз?',
                'Да, при самовывозе из салона действует скидка ' . (int) $delivery['pickupDiscountPct'] . '%.',],
        ];
    }

    // Отдельный филиал на его районной странице. Адрес, координаты, часы и зона обслуживания
    // совпадают с видимым текстом страницы и настройками доставки.
    public static function districtBusiness(array $landing, array $shop, string $path): array
    {
        $site = Config::siteUrl();
        $phone = '+' . preg_replace('/\D/', '', Settings::get('shop')['phone']);
        $hours = self::openingHours($shop['hours'] ?? '');
        return ['@context' => 'https://schema.org'] + array_filter([
            '@type' => 'Florist',
            '@id' => "$site/#shop-{$shop['code']}",
            'name' => "Artflora.by, {$shop['name']}",
            'url' => self::absUrl($path),
            'telephone' => $phone,
            'image' => self::absUrl('/assets/img/og.jpg'),
            'priceRange' => 'BYN',
            'parentOrganization' => ['@id' => "$site/#org"],
            'address' => ['@type' => 'PostalAddress', 'streetAddress' => $shop['address'], 'addressLocality' => 'Минск', 'addressCountry' => 'BY'],
            'geo' => isset($shop['location']) ? ['@type' => 'GeoCoordinates', 'latitude' => $shop['location']['lat'], 'longitude' => $shop['location']['lng']] : null,
            'hasMap' => $shop['mapUrl'] ?? null,
            'openingHoursSpecification' => $hours ?: null,
            'areaServed' => array_map(fn ($name) => ['@type' => 'Place', 'name' => $name],
                array_values(array_unique(array_merge(['Минск'], $landing['areas'] ?? [])))),
        ], fn ($v) => $v !== null);
    }

    // <script type="application/ld+json"> для разметки schema.org
    public static function jsonLd(array $data): string
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
        return '<script type="application/ld+json">' . $json . "</script>\n";
    }

    // «8:00–21:00» → «08:00», «21:00»
    public static function hours(string $s): ?array
    {
        if (!preg_match('/(\d{1,2})[:.](\d{2})\D+(\d{1,2})[:.](\d{2})/u', $s, $m)) return null;
        return [sprintf('%02d:%s', $m[1], $m[2]), sprintf('%02d:%s', $m[3], $m[4])];
    }

    // «пн–сб 8:00–21:00, вс 10:00–21:00» → OpeningHoursSpecification по дням; без дней недели — каждый день
    public static function openingHours(string $s): array
    {
        $days = ['пн' => 'Monday', 'вт' => 'Tuesday', 'ср' => 'Wednesday', 'чт' => 'Thursday', 'пт' => 'Friday', 'сб' => 'Saturday', 'вс' => 'Sunday'];
        $keys = array_keys($days);
        $out = [];
        foreach (preg_split('/[,;]/u', $s) as $part) {
            $h = self::hours($part);
            if (!$h) continue;
            $list = array_values($days);
            if (preg_match('/(пн|вт|ср|чт|пт|сб|вс)(?:\s*[–-]\s*(пн|вт|ср|чт|пт|сб|вс))?/u', mb_strtolower($part), $m)) {
                $from = array_search($m[1], $keys, true);
                $to = isset($m[2]) && $m[2] !== '' ? array_search($m[2], $keys, true) : $from;
                $list = array_slice(array_values($days), $from, $to - $from + 1);
            }
            $out[] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $list, 'opens' => $h[0], 'closes' => $h[1]];
        }
        return $out;
    }

    // Магазин и салоны для поиска и карт (Яндекс, Google): тип Florist = цветочный магазин
    public static function business(array $shop, array $delivery): array
    {
        $site = Config::siteUrl();
        $phone = '+' . preg_replace('/\D/', '', $shop['phone']);
        $graph = [[
            '@type' => 'Organization', '@id' => "$site/#org", 'name' => 'Artflora.by', 'url' => "$site/",
            'logo' => self::absUrl('/assets/img/og.jpg'), 'telephone' => $phone,
            'sameAs' => array_values(array_filter([$shop['instagram'] ?? ''])),
        ], [
            '@type' => 'WebSite', '@id' => "$site/#site", 'name' => 'Artflora.by', 'url' => "$site/", 'inLanguage' => 'ru',
            'publisher' => ['@id' => "$site/#org"],
            'potentialAction' => ['@type' => 'SearchAction', 'target' => "$site/catalog?q={q}", 'query-input' => 'required name=q'],
        ]];
        foreach ($delivery['shops'] as $s) {
            $h = self::openingHours($s['hours'] ?? '');
            $landingSlug = 'tsvety-' . ($s['code'] ?? '');
            $graph[] = array_filter([
                '@type' => 'Florist', '@id' => "$site/#shop-{$s['code']}",
                'name' => "Artflora.by, {$s['name']}",
                'url' => isset(self::LANDINGS[$landingSlug]) ? "$site/catalog/$landingSlug" : "$site/",
                'telephone' => $phone,
                'image' => self::absUrl('/assets/img/og.jpg'), 'priceRange' => 'BYN',
                'parentOrganization' => ['@id' => "$site/#org"],
                'address' => ['@type' => 'PostalAddress', 'streetAddress' => $s['address'], 'addressLocality' => 'Минск', 'addressCountry' => 'BY'],
                'geo' => isset($s['location']) ? ['@type' => 'GeoCoordinates', 'latitude' => $s['location']['lat'], 'longitude' => $s['location']['lng']] : null,
                'hasMap' => $s['mapUrl'] ?? null,
                'openingHoursSpecification' => $h ?: null,
                'areaServed' => 'Минск',
            ], fn ($v) => $v !== null);
        }
        return ['@context' => 'https://schema.org', '@graph' => $graph];
    }

    // Букет как товар: цены всех размеров, есть в наличии (скрытые букеты на сайт не попадают)
    public static function product(array $b, string $url): array
    {
        $prices = array_column($b['sizes'], 'priceKop');
        $num = fn (int $kop) => number_format($kop / 100, 2, '.', ''); // schema.org: точка, не запятая
        $offer = count($prices) > 1
            ? ['@type' => 'AggregateOffer', 'lowPrice' => $num(min($prices)), 'highPrice' => $num(max($prices)), 'offerCount' => count($prices)]
            : ['@type' => 'Offer', 'price' => $num($b['priceKop']), 'url' => $url];
        return [
            '@context' => 'https://schema.org', '@type' => 'Product',
            'name' => $b['name'],
            'description' => $b['description'] ?: null,
            'image' => array_map([self::class, 'absUrl'], $b['photos']),
            'brand' => ['@type' => 'Brand', 'name' => 'Artflora.by'],
            'offers' => $offer + ['priceCurrency' => 'BYN', 'availability' => 'https://schema.org/InStock', 'seller' => ['@id' => Config::siteUrl() . '/#org']],
        ];
    }

    // Хлебные крошки: [['Главная', '/'], ['Каталог', '/catalog'], ['Букет', null]]
    public static function breadcrumbs(array $items): array
    {
        $list = [];
        foreach (array_values($items) as $i => [$name, $path]) {
            $list[] = array_filter(['@type' => 'ListItem', 'position' => $i + 1, 'name' => $name, 'item' => $path !== null ? self::absUrl($path) : null]);
        }
        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $list];
    }
}
