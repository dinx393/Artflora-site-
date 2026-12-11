<?php
$n = fn (string $key) => (int) ($summary[$key] ?? 0);
$sessions = max(1, $n('sessions'));
$pct = fn (int $value) => rtrim(rtrim(number_format($value * 100 / $sessions, 1, ',', ''), '0'), ',') . '%';
$stageCounts = [
    'bouquet' => $n('bouquet'), 'add' => $n('added'), 'cart' => $n('cart'),
    'checkout' => $n('checkout'), 'submit' => $n('submitted'), 'order' => $n('ordered'),
];
$short = fn (string $id) => mb_substr($id, 0, 8);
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
  <a class="card funnel-card <?= $stage === '' ? 'on' : '' ?>" href="/admin/analytics?days=<?= $days ?>"><span class="label">Все сессии</span><b><?= $n('sessions') ?></b><small>100%</small></a>
  <?php foreach ($stageCounts as $key => $value): ?>
    <a class="card funnel-card <?= $stage === $key ? 'on' : '' ?>" href="/admin/analytics?days=<?= $days ?>&stage=<?= e($key) ?>">
      <span class="label"><?= e(journey_stage_label($key)) ?></span><b><?= $value ?></b><small><?= e($pct($value)) ?></small>
    </a>
  <?php endforeach ?>
</div>

<?php if ($n('errors')): ?><p class="error">В <?= $n('errors') ?> сессиях были ошибки формы или отправки. Откройте путь, чтобы увидеть этап и поле.</p><?php endif ?>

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
@media(max-width:900px){.funnel-grid{grid-template-columns:repeat(2,minmax(130px,1fr))}}
</style>
