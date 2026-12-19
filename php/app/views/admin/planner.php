<?php
$shopNames = array_column($shops, 'name', 'code');
$q = fn (array $x) => Http::url($x, '/admin/planner');
$monthTitle = admin_date($month->format('Y-m-d'), true);
$monthTitle = preg_replace('/^[^,]+,\s*/u', '', $monthTitle);
$first = $month->modify('first day of this month');
$start = $first->modify('-' . ((int) $first->format('N') - 1) . ' days');
$cancelled = array_values(array_filter($cards, fn ($c) => $c['status'] === 'CANCELLED'));
$awaiting = Planner::isShop() ? array_values(array_filter($cards, fn ($c) => $c['status'] !== 'CANCELLED' && empty($c['acceptedAt']))) : [];
$working = array_values(array_filter($cards, fn ($c) => $c['status'] !== 'CANCELLED' && (!Planner::isShop() || !empty($c['acceptedAt']))));
?>
<div class="planner-head">
  <div>
    <h1>Планировщик</h1>
    <?php if (Planner::isShop()): ?><div class="planner-branch"><?= e($shopNames[Planner::shopScope()] ?? 'Ваш филиал') ?></div><?php endif ?>
  </div>
  <?php if ($canEdit): ?><a class="btn" href="/admin/planner/new">+ Создать заказ</a><?php endif ?>
</div>

<nav class="planner-periods" aria-label="Период">
  <a class="<?= $view === 'calendar' ? 'on' : '' ?>" href="<?= e($q(['view' => 'calendar', 'date' => null])) ?>">Календарь</a>
  <a class="<?= $view === 'today' ? 'on' : '' ?>" href="<?= e($q(['view' => 'today', 'date' => null])) ?>">Сегодня</a>
  <a class="<?= $view === 'tomorrow' ? 'on' : '' ?>" href="<?= e($q(['view' => 'tomorrow', 'date' => null])) ?>">Завтра</a>
  <a class="<?= $view === 'all' ? 'on' : '' ?>" href="<?= e($q(['view' => 'all', 'date' => null])) ?>">Все</a>
  <?php if (!Planner::isShop()): ?><a class="<?= $view === 'table' ? 'on' : '' ?>" href="<?= e($q(['view' => 'table', 'date' => null])) ?>">Таблица</a><?php endif ?>
  <?php if ($canEdit): ?><a class="<?= $view === 'clarify' ? 'on' : '' ?>" href="<?= e($q(['view' => 'clarify', 'date' => null])) ?>">Требует уточнения</a><?php endif ?>
</nav>

<form method="get" action="/admin/planner" class="planner-filters">
  <input type="hidden" name="view" value="<?= e($view) ?>">
  <?php if ($view === 'calendar'): ?><input type="hidden" name="month" value="<?= e($month->format('Y-m')) ?>"><?php endif ?>
  <?php if ($selectedDate): ?><input type="hidden" name="date" value="<?= e($selectedDate) ?>"><?php endif ?>
  <?php if ($view === 'table'): ?>
    <label class="planner-filter-date"><span>С</span><input class="input" type="date" name="from" value="<?= e($tableFrom) ?>"></label>
    <label class="planner-filter-date"><span>По</span><input class="input" type="date" name="to" value="<?= e($tableTo) ?>"></label>
  <?php endif ?>
  <?php if ($canEdit): ?>
    <select class="input" name="shop" aria-label="Филиал">
      <option value="">Оба филиала</option>
      <?php foreach ($shops as $s): ?><option value="<?= e($s['code']) ?>" <?= $shop === $s['code'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach ?>
    </select>
  <?php endif ?>
  <select class="input" name="status" aria-label="Статус">
    <option value="">Все статусы</option>
    <?php foreach (Planner::STATUS as $code => $label): ?><option value="<?= $code ?>" <?= $status === $code ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach ?>
  </select>
  <select class="input" name="method" aria-label="Способ получения">
    <option value="">Доставка и самовывоз</option>
    <option value="DELIVERY" <?= $method === 'DELIVERY' ? 'selected' : '' ?>>Доставка</option>
    <option value="PICKUP" <?= $method === 'PICKUP' ? 'selected' : '' ?>>Самовывоз</option>
  </select>
  <button class="btn btn-outline">Показать</button>
</form>

<?php if ($view === 'table'): ?>
  <?php require __DIR__ . '/_planner-table.php'; ?>
<?php elseif ($view === 'calendar' && $selectedDate === ''): ?>
  <div class="planner-month-nav">
    <a class="btn-ghost" href="<?= e($q(['month' => $month->modify('-1 month')->format('Y-m'), 'date' => null])) ?>">←</a>
    <h2><?= e(mb_strtoupper(mb_substr($monthTitle, 0, 1)) . mb_substr($monthTitle, 1)) ?></h2>
    <a class="btn-ghost" href="<?= e($q(['month' => $month->modify('+1 month')->format('Y-m'), 'date' => null])) ?>">→</a>
  </div>
  <div class="planner-calendar">
    <?php foreach (['Пн','Вт','Ср','Чт','Пт','Сб','Вс'] as $day): ?><div class="planner-weekday"><?= $day ?></div><?php endforeach ?>
    <?php for ($i = 0; $i < 42; $i++): $d = $start->modify("+$i days"); $ymd = $d->format('Y-m-d'); $n = $counts[$ymd] ?? 0; ?>
      <a href="<?= e($q(['date' => $ymd])) ?>" class="planner-day <?= $d->format('m') !== $month->format('m') ? 'outside' : '' ?> <?= $ymd === $today->format('Y-m-d') ? 'today' : '' ?>">
        <span><?= $d->format('j') ?></span>
        <?php if ($n): ?><b><?= $n ?></b><?php endif ?>
      </a>
    <?php endfor ?>
  </div>
  <p class="small muted">Число в дне — заказы в работе. Отменённые в счётчик не входят.</p>
<?php else: ?>
  <div class="planner-list-title">
    <h2><?= $view === 'clarify' ? 'Требует уточнения' : ($selectedDate ? e(planner_date($selectedDate)) : ($view === 'today' ? 'Сегодня · ' . e(planner_date($today->format('Y-m-d'))) : ($view === 'tomorrow' ? 'Завтра · ' . e(planner_date($today->modify('+1 day')->format('Y-m-d'))) : 'Предстоящие заказы'))) ?></h2>
    <?php $activeCount = count($working) + count($awaiting); ?><b><?= $activeCount ?> заказ<?= $activeCount === 1 ? '' : 'ов' ?></b>
  </div>
  <?php if ($selectedDate): ?><a class="small" href="<?= e($q(['date' => null])) ?>">← Вернуться к месяцу</a><?php endif ?>
  <?php if (!$working && !$awaiting): ?><div class="card muted">Заказов здесь пока нет.</div><?php endif ?>
  <?php if ($awaiting): ?>
    <h3 class="planner-waiting-title">Новые заказы · <?= count($awaiting) ?></h3>
    <div class="planner-cards planner-waiting-cards"><?php foreach ($awaiting as $card) include __DIR__ . '/_planner-card.php'; ?></div>
  <?php endif ?>
  <?php if (Planner::isShop() && $working): ?><h3 class="planner-queue-title">Очередь по времени</h3><?php endif ?>
  <div class="planner-cards">
    <?php $untimedShown = false; foreach ($working as $card): ?>
      <?php if (!$card['time'] && !$untimedShown): $untimedShown = true; ?><h3 class="planner-untimed">Без точного времени</h3><?php endif ?>
      <?php include __DIR__ . '/_planner-card.php'; ?>
    <?php endforeach ?>
  </div>
  <?php if ($cancelled): ?>
    <details class="planner-cancelled">
      <summary>Отменённые · <?= count($cancelled) ?></summary>
      <div class="planner-cards"><?php foreach ($cancelled as $card) include __DIR__ . '/_planner-card.php'; ?></div>
    </details>
  <?php endif ?>
<?php endif ?>
