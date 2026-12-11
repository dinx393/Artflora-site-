<?php
$n = fn (string $key) => (int) ($summary[$key] ?? 0);
$visitors = max(1, $n('visitors'));
$pct = fn (int $value) => rtrim(rtrim(number_format($value * 100 / $visitors, 1, ',', ''), '0'), ',') . '%';
$stageCounts = [
    'bouquet' => $n('bouquet'), 'add' => $n('added'), 'cart' => $n('cart'),
    'checkout' => $n('checkout'), 'submit' => $n('submitted'), 'order' => $n('ordered'),
];
$short = fn (string $id) => mb_substr($id, 0, 8);
$orders = (int) ($orderSummary['orders'] ?? 0);
$deliveries = (int) ($orderSummary['deliveries'] ?? 0);
$pickups = (int) ($orderSummary['pickups'] ?? 0);
$methodTotal = max(1, $deliveries + $pickups);
$methodPct = fn (int $value) => rtrim(rtrim(number_format($value * 100 / $methodTotal, 1, ',', ''), '0'), ',') . '%';
$maxHourly = max(1, ...array_map(fn ($point) => (int) $point['sessions'], $hourly));
?>
<div class="row between" style="align-items: flex-end">
  <div><h1>Поведение покупателей</h1><p class="muted">Анонимные пути всех посетителей, включая брошенные корзины. Телефоны, имена, адреса и значения полей здесь не сохраняются.</p></div>
  <div class="tabs">
    <?php foreach ([1 => 'Сегодня', 7 => '7 дней', 30 => '30 дней', 60 => '60 дней'] as $value => $label): ?>
      <a class="chip <?= $days === $value ? 'on' : '' ?>" href="<?= e(Http::url(['days' => $value])) ?>"><?= e($label) ?></a>
    <?php endforeach ?>
  </div>
</div>

<div class="funnel-grid">
  <a class="card funnel-card <?= $stage === '' ? 'on' : '' ?>" href="/admin/analytics?days=<?= $days ?>"><span class="label">Реальные посетители</span><b><?= $n('visitors') ?></b><small><?= $n('sessions') ?> подтверждённых сессий</small></a>
  <?php $previous = $n('visitors'); foreach ($stageCounts as $key => $value):
    $stepPct = $previous ? rtrim(rtrim(number_format($value * 100 / $previous, 1, ',', ''), '0'), ',') . '%' : '—'; ?>
    <a class="card funnel-card <?= $stage === $key ? 'on' : '' ?>" href="/admin/analytics?days=<?= $days ?>&stage=<?= e($key) ?>">
      <span class="label"><?= e(journey_stage_label($key)) ?></span><b><?= $value ?></b><small><?= e($pct($value)) ?> от всех · <?= e($stepPct) ?> с прошлого шага</small>
    </a>
  <?php $previous = $value; endforeach ?>
</div>

<section class="card traffic-quality">
  <div><h2>Качество данных</h2><p class="muted small">В воронку входят анонимные браузеры, которые взаимодействовали с сайтом или читали видимую страницу не менее 10 секунд. Роботы, предпросмотры ссылок и наши служебные посещения отделены.</p></div>
  <div class="quality-grid">
    <div><span>Все технические сессии</span><b><?= $n('rawSessions') ?></b></div>
    <div><span>Подтверждённые сессии</span><b><?= $n('sessions') ?></b></div>
    <div><span>Роботы и предпросмотры</span><b><?= $n('robotSessions') ?></b></div>
    <div><span>Наши служебные заходы</span><b><?= $n('internalSessions') ?></b></div>
    <div><span>Без взаимодействия</span><b><?= $n('unengagedSessions') ?></b></div>
    <div><span>Не удалось связать браузер</span><b><?= $n('unidentifiedSessions') ?></b></div>
  </div>
</section>

<div class="analytics-report-grid">
  <section class="card activity-card">
    <div class="row between"><div><h2>Активность по часам</h2><p class="muted small">Минское время. Заход — новая сессия браузера, действия — просмотры, корзина и оформление.</p></div><span class="pill">Пик заходов <?= sprintf('%02d:00–%02d:00', $peakHour, ($peakHour + 1) % 24) ?></span></div>
    <div class="hour-chart" aria-label="Активность посетителей по часам">
      <?php foreach ($hourly as $hour => $point): ?>
        <div class="hour-column" title="<?= sprintf('%02d:00', $hour) ?>: заходов <?= (int) $point['sessions'] ?>, действий <?= (int) $point['actions'] ?>, заказов <?= (int) $point['orders'] ?>">
          <div class="hour-bars"><i style="height:<?= max(2, (int) round($point['sessions'] * 100 / $maxHourly)) ?>%"></i><?php if ($point['orders']): ?><b title="Заказы: <?= (int) $point['orders'] ?>"><?= (int) $point['orders'] ?></b><?php endif ?></div>
          <span><?= $hour % 2 === 0 ? sprintf('%02d', $hour) : '' ?></span>
        </div>
      <?php endforeach ?>
    </div>
    <div class="chart-legend"><span><i></i> Заходы</span><span><b></b> Число заказов</span></div>
  </section>

  <section class="card utm-card">
    <div><h2>Реклама по UTM-меткам</h2><p class="muted small">Отдельная строка для каждой кампании и варианта объявления.</p></div>
    <?php if (!$utmRows): ?><p class="muted">За выбранный период переходов с UTM-метками пока нет.</p><?php else: ?>
      <div class="table-wrap"><table class="table compact-table">
        <thead><tr><th>Кампания</th><th>Вариант</th><th>Заходы</th><th>Посетители</th><th>Букеты</th><th>Корзина</th><th>Оформление</th><th>Заказы</th></tr></thead>
        <tbody><?php foreach ($utmRows as $utm): ?>
          <tr>
            <td><b><?= e($utm['utmCampaign'] ?: 'без campaign') ?></b><br><span class="muted small"><?= e($utm['utmSource'] ?: 'источник не указан') ?></span></td>
            <td><?= e($utm['utmContent'] ?: '—') ?></td><td><?= (int) $utm['sessions'] ?></td><td><?= (int) $utm['visitors'] ?></td><td><?= (int) $utm['bouquet'] ?></td><td><?= (int) $utm['added'] ?></td><td><?= (int) $utm['checkout'] ?></td><td><b><?= (int) $utm['ordered'] ?></b></td>
          </tr>
        <?php endforeach ?></tbody>
      </table></div>
    <?php endif ?>
  </section>

  <section class="card pages-card">
    <div><h2>Топ просматриваемых страниц</h2><p class="muted small">Какие разделы и страницы сайта действительно открывают посетители.</p></div>
    <?php if (!$popularPages): ?><p class="muted">За выбранный период просмотров пока нет.</p><?php else: ?>
      <div class="table-wrap"><table class="table compact-table pages-table">
        <thead><tr><th>Страница</th><th>Адрес</th><th>Просмотры</th><th>Сессии</th><th>Посетители</th></tr></thead>
        <tbody><?php foreach ($popularPages as $page): ?>
          <tr><td><b><?= e($page['name'] ?: 'Без названия') ?></b></td><td><a href="<?= e($page['path']) ?>" target="_blank" rel="noreferrer"><?= e($page['path']) ?></a></td><td><?= (int) $page['views'] ?></td><td><?= (int) $page['sessions'] ?></td><td><?= (int) $page['visitors'] ?></td></tr>
        <?php endforeach ?></tbody>
      </table></div>
    <?php endif ?>
  </section>
</div>

<?php if ($n('errors')): ?><p class="error">В <?= $n('errors') ?> сессиях были ошибки формы или отправки. Откройте путь, чтобы увидеть этап и поле.</p><?php endif ?>

<h2>Что смотрят и что заказывают</h2>
<div class="analytics-summary-grid">
  <section class="card analytics-wide">
    <div class="row between"><div><h3>Топ просматриваемых букетов</h3><p class="muted small">Просмотры карточек всех посетителей за выбранный период.</p></div><span class="pill"><?= $days ?> дн.</span></div>
    <?php if (!$popularBouquets): ?>
      <p class="muted">Новые данные появятся после посещений сайта.</p>
    <?php else: ?>
      <div class="table-wrap"><table class="table compact-table">
        <thead><tr><th>Букет</th><th>Просмотры</th><th>Сессии</th><th>Посетители</th><th>В корзину</th><th>Интерес → корзина</th></tr></thead>
        <tbody><?php foreach ($popularBouquets as $bouquet):
          $views = (int) $bouquet['views']; $adds = (int) $bouquet['adds']; ?>
          <tr><td><b><?= e($bouquet['name']) ?></b></td><td><?= $views ?></td><td><?= (int) $bouquet['sessions'] ?></td><td><?= (int) $bouquet['visitors'] ?></td><td><?= $adds ?></td><td><?= $views ? e(rtrim(rtrim(number_format($adds * 100 / $views, 1, ',', ''), '0'), ',') . '%') : '—' ?></td></tr>
        <?php endforeach ?></tbody>
      </table></div>
    <?php endif ?>
  </section>

  <section class="card order-kpis">
    <h3>Заказы</h3>
    <?php if (!$orders): ?><p class="muted">За выбранный период заказов нет.</p><?php else: ?>
      <div class="kpi-list">
        <div><span>Заказов</span><b><?= $orders ?></b></div>
        <div><span>Средний чек</span><b><?= e(Money::format((int) round($orderSummary['avgCheckKop'] ?? 0))) ?></b></div>
        <div><span>Сумма заказов</span><b><?= e(Money::format((int) ($orderSummary['revenueKop'] ?? 0))) ?></b></div>
        <div><span>Средняя оплата доставки</span><b><?= e(Money::format((int) round($orderSummary['avgDeliveryKop'] ?? 0))) ?></b></div>
      </div>
      <p class="muted small">Без отменённых заказов. Бесплатная доставка учитывается как 0 BYN; таких заказов: <?= (int) ($orderSummary['freeDeliveries'] ?? 0) ?>.</p>
    <?php endif ?>
  </section>

  <section class="card">
    <h3>Как получают заказ</h3>
    <?php if (!$orders): ?><p class="muted">Пока нет данных.</p><?php else: ?>
      <div class="method-bar" aria-label="Доставка <?= e($methodPct($deliveries)) ?>, самовывоз <?= e($methodPct($pickups)) ?>"><span style="width:<?= $deliveries * 100 / $methodTotal ?>%"></span></div>
      <div class="method-row"><span>Доставка</span><b><?= $deliveries ?> · <?= e($methodPct($deliveries)) ?></b></div>
      <div class="method-row"><span>Самовывоз</span><b><?= $pickups ?> · <?= e($methodPct($pickups)) ?></b></div>
    <?php endif ?>
  </section>

  <section class="card">
    <h3>Популярные районы доставки</h3>
    <?php if (!$popularDistricts): ?><p class="muted">Район пока не удалось определить.</p><?php else: ?>
      <ol class="district-list"><?php foreach ($popularDistricts as $district => $count): ?><li><span><?= e($district) ?></span><b><?= (int) $count ?></b></li><?php endforeach ?></ol>
    <?php endif ?>
    <p class="muted small">Показываем только название выбранного района — без адресов клиентов.</p>
  </section>

  <section class="card">
    <h3>Пол покупателей</h3>
    <p class="muted">Сайт не спрашивает пол. Определять его по имени было бы неточно, поэтому сейчас такой статистики нет.</p>
    <p class="small">Если эта метрика действительно нужна, позже можно добавить необязательный вопрос после заказа.</p>
  </section>
</div>

<?php if (!$rows): ?>
  <p class="muted">За выбранный период таких сессий пока нет. Новые данные появятся после обновления сайта.</p>
<?php else: ?>
  <div class="table-wrap">
    <table class="table journey-table">
      <thead><tr><th>Последнее действие</th><th>Куда дошёл</th><th>Источник</th><th>Букеты</th><th>События</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $row): ?>
        <tr>
          <td class="small"><a href="/admin/analytics/<?= e($row['sessionId']) ?>"><b><?= e(date('d.m H:i', strtotime($row['lastAt']))) ?></b></a><br><span class="muted">сессия <?= e($short($row['sessionId'])) ?></span></td>
          <td><span class="pill stage-<?= e($row['stage']) ?>"><?= e(journey_stage_label($row['stage'])) ?></span><?php if ($row['orderNumber'] && $row['orderId']): ?><br><a class="small" href="/admin/orders/<?= e($row['orderId']) ?>">Заказ № <?= e($row['orderNumber']) ?></a><?php endif ?></td>
          <td class="small"><b><?= e($row['lastSource'] ?: 'Прямой заход') ?></b><?php if ($row['utmCampaign']): ?><br><span class="muted"><?= e($row['utmCampaign']) ?><?= $row['utmContent'] ? ' / ' . e($row['utmContent']) : '' ?></span><?php endif ?></td>
          <td class="small"><?= $row['bouquets'] ? e(implode(' · ', $row['bouquets'])) : '—' ?></td>
          <td class="small"><?= (int) $row['eventCount'] ?><br><a href="/admin/analytics/<?= e($row['sessionId']) ?>">Открыть путь →</a></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
<?php endif ?>

<style>
.funnel-grid{display:grid;grid-template-columns:repeat(7,minmax(120px,1fr));gap:10px;margin:18px 0}.funnel-card{text-decoration:none;color:inherit;display:flex;flex-direction:column;gap:4px;padding:14px}.funnel-card b{font:700 30px/1 var(--serif);color:var(--cherry)}.funnel-card small{color:var(--muted)}.funnel-card.on{outline:2px solid var(--cherry)}.journey-table td{vertical-align:top}.stage-order{background:#eef1e4;color:var(--olive)}.stage-submit,.stage-checkout{background:#fff0c9;color:#7a5000}.stage-cart,.stage-add{background:var(--blush)}
.analytics-summary-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin:14px 0 26px}.analytics-wide{grid-column:span 2;grid-row:span 2}.analytics-summary-grid .card{padding:18px}.analytics-summary-grid h3{margin-top:0}.compact-table th,.compact-table td{padding:9px 8px}.compact-table td:not(:first-child),.compact-table th:not(:first-child){text-align:right;white-space:nowrap}.kpi-list{display:grid;grid-template-columns:1fr 1fr;gap:12px}.kpi-list div{display:flex;flex-direction:column;gap:3px}.kpi-list span{color:var(--muted);font-size:13px}.kpi-list b{font-size:20px;color:var(--cherry)}.method-bar{height:10px;border-radius:10px;background:var(--blush);overflow:hidden;margin:14px 0}.method-bar span{display:block;height:100%;background:var(--cherry)}.method-row,.district-list li{display:flex;justify-content:space-between;gap:16px;padding:7px 0;border-bottom:1px solid var(--border)}.district-list{margin:6px 0;padding-left:22px}.district-list li span{padding-left:4px}
.traffic-quality{padding:18px;margin:0 0 18px}.traffic-quality h2{margin:0}.quality-grid{display:grid;grid-template-columns:repeat(6,minmax(120px,1fr));gap:12px;margin-top:14px}.quality-grid div{display:flex;flex-direction:column;gap:4px;padding:10px;border-radius:12px;background:var(--blush)}.quality-grid span{font-size:12px;color:var(--muted)}.quality-grid b{font-size:20px;color:var(--cherry)}
.analytics-report-grid{display:grid;grid-template-columns:1fr;gap:14px;margin:18px 0 26px}.analytics-report-grid .card{padding:18px}.activity-card h2,.utm-card h2{margin:0}.hour-chart{height:190px;display:grid;grid-template-columns:repeat(24,minmax(12px,1fr));gap:5px;align-items:end;margin-top:18px;border-bottom:1px solid var(--border)}.hour-column{height:100%;display:flex;flex-direction:column;justify-content:flex-end;align-items:center;min-width:0}.hour-bars{height:160px;width:100%;display:flex;align-items:end;justify-content:center;position:relative}.hour-bars i{display:block;width:min(18px,80%);min-height:2px;border-radius:5px 5px 0 0;background:var(--cherry);opacity:.82}.hour-bars b{position:absolute;top:2px;right:0;min-width:18px;height:18px;border-radius:9px;background:var(--olive);color:#fff;font:700 10px/18px sans-serif;text-align:center}.hour-column>span{font-size:11px;color:var(--muted);height:20px;padding-top:5px}.chart-legend{display:flex;gap:20px;margin-top:10px;font-size:12px;color:var(--muted)}.chart-legend i,.chart-legend b{display:inline-block;width:12px;height:8px;border-radius:3px;background:var(--cherry)}.chart-legend b{background:var(--olive)}
.pages-card h2{margin:0}.pages-table td:nth-child(2){text-align:left!important;max-width:420px;overflow-wrap:anywhere}.pages-table td:first-child{min-width:220px}
@media(max-width:1100px){.analytics-summary-grid{grid-template-columns:1fr 1fr}.analytics-wide{grid-column:span 2}.quality-grid{grid-template-columns:repeat(3,1fr)}}
@media(max-width:900px){.funnel-grid{grid-template-columns:repeat(2,minmax(130px,1fr))}.analytics-summary-grid{grid-template-columns:1fr}.analytics-wide{grid-column:auto}.kpi-list{grid-template-columns:1fr 1fr}.quality-grid{grid-template-columns:repeat(2,1fr)}.hour-chart{gap:2px}.hour-bars i{width:70%}}
</style>
