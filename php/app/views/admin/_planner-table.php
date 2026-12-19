<?php
$money = static fn ($kop) => $kop === null ? '—' : number_format(((int) $kop) / 100, 2, ',', ' ') . ' BYN';
?>
<div class="planner-list-title">
  <div><h2>Сводная таблица</h2><span class="small muted"><?= e(planner_date($tableFrom)) ?> — <?= e(planner_date($tableTo)) ?></span></div>
  <b><?= count($cards) ?> заказ<?= count($cards) === 1 ? '' : 'ов' ?></b>
</div>
<?php if (!$cards): ?><div class="card muted">Заказов по выбранным фильтрам пока нет.</div><?php else: ?>
<div class="planner-table-wrap">
  <table class="planner-dispatch-table">
    <thead><tr><th>№</th><th>Источник</th><th>Дата и время</th><th>Адрес / получение</th><th>Статус</th><th>Филиал</th><th>Принятие</th><th>Курьер / логист</th><th>Получатель</th><th>Что собираем</th><th>Фото</th><th>Суммы</th></tr></thead>
    <tbody>
    <?php foreach ($cards as $card): ?>
      <tr class="status-<?= e($card['status']) ?>" data-href="<?= e($card['href']) ?>" tabindex="0">
        <td><a href="<?= e($card['href']) ?>"><b><?= e($card['number']) ?></b></a></td>
        <td><span class="planner-table-tag source"><?= e($card['source']) ?></span></td>
        <td><b><?= e(planner_date($card['date'])) ?></b><br><span><?= $card['time'] ? e($card['time']) : 'Без точного времени' ?></span></td>
        <td><span class="planner-table-tag method"><?= $card['method'] === 'PICKUP' ? 'Самовывоз' : 'Доставка' ?></span><br><?= $card['address'] ? nl2br(e($card['address'])) : '—' ?></td>
        <td><span class="planner-table-tag status"><?= e(admin_order_status_label($card['status'], $card['shop'])) ?></span></td>
        <td><?= e($shopNames[$card['shop']] ?? 'Не назначен') ?></td>
        <td><span class="planner-table-accept <?= $card['acceptedAt'] ? 'yes' : 'no' ?>"><?= $card['acceptedAt'] ? 'Принят' : 'Не принят' ?></span></td>
        <td><?= $card['courier'] ? e($card['courier']) : '—' ?></td>
        <td><?php $recipient = trim($card['recipientName'] . ' ' . $card['recipientPhone']); ?><?= $recipient ? e($recipient) : e(trim($card['customerName'] . ' ' . $card['customerPhone'])) ?></td>
        <td class="planner-table-items"><?= $card['items'] ? nl2br(e($card['items'])) : 'Стандартный заказ' ?></td>
        <td><?php if ($card['photos']): ?><span class="planner-table-photo"><img src="<?= e(Uploads::url($card['photos'][0])) ?>" alt="Фото заказа"><?php if (count($card['photos']) > 1): ?><b>+<?= count($card['photos']) - 1 ?></b><?php endif ?></span><?php else: ?>—<?php endif ?></td>
        <td><b>Букет: <?= e($money($card['bouquetKop'])) ?></b><br>Доставка: <?= e($money($card['deliveryKop'])) ?><br>Предоплата: <?= e($money($card['prepaymentKop'])) ?><?php if ($card['paid']): ?><br><span class="planner-table-paid">Оплачено</span><?php endif ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
</div>
<script>
document.querySelectorAll('.planner-dispatch-table tbody tr[data-href]').forEach(function (row) {
  row.addEventListener('click', function (event) { if (!event.target.closest('a')) location.href = row.dataset.href; });
  row.addEventListener('keydown', function (event) { if (event.key === 'Enter') location.href = row.dataset.href; });
});
</script>
<?php endif ?>
