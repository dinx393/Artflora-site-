<?php
$money = static fn ($kop) => $kop === null ? '—' : number_format(((int) $kop) / 100, 2, ',', ' ') . ' BYN';
$splitAddress = static function (string $address): array {
    $address = trim($address);
    $apartment = '';
    if (preg_match('/(?:^|,\s*)кв(?:артира)?\.?\s*([^,]+)/ui', $address, $match)) {
        $apartment = trim($match[1]);
        $address = trim(preg_replace('/(?:^|,\s*)кв(?:артира)?\.?\s*[^,]+/ui', '', $address, 1), " \t\n\r\0\x0B,");
    }
    return [$address, $apartment];
};
$tableReturnUrl = $_SERVER['REQUEST_URI'] ?? '/admin/planner?view=table';
$cardHref = static fn (array $card) => $card['href'] . '?back=' . rawurlencode($tableReturnUrl);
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
      <?php
      $recipientName = trim((string) $card['recipientName']) ?: trim((string) $card['customerName']);
      $recipientPhone = trim((string) $card['recipientPhone']) ?: trim((string) $card['customerPhone']);
      [$deliveryAddress, $apartment] = $splitAddress((string) $card['address']);
      ?>
      <tr data-queue="<?= e(Planner::queueKey($card)) ?>" data-start="<?= e(Planner::startsAt($card)) ?>" class="status-<?= e($card['status']) ?>" data-href="<?= e($cardHref($card)) ?>" tabindex="0">
        <td><a href="<?= e($cardHref($card)) ?>"><b><?= e($card['number']) ?></b></a></td>
        <td><span class="planner-table-tag source<?= Planner::isShopOrder($card) ? ' shop-order' : '' ?>"><?= e($card['source']) ?></span></td>
        <td><b><?= e(planner_date($card['date'])) ?></b><br><span><?= $card['time'] ? e($card['time']) : 'Без точного времени' ?></span><small class="planner-deadline" hidden></small></td>
        <td>
          <span class="planner-table-tag method"><?= $card['method'] === 'PICKUP' ? 'Самовывоз' : 'Доставка' ?></span>
          <?php if ($card['method'] === 'DELIVERY'): ?>
            <div class="planner-copy-field<?= $deliveryAddress ? ' can-copy' : '' ?>"<?= $deliveryAddress ? ' data-copy-text="' . e($deliveryAddress) . '" tabindex="0"' : '' ?>><span><small>Адрес</small><?= $deliveryAddress ? e($deliveryAddress) : '—' ?></span><?php if ($deliveryAddress): ?><button type="button" class="planner-copy-value" aria-label="Скопировать адрес">Копировать</button><?php endif ?></div>
            <div class="planner-copy-field<?= $apartment ? ' can-copy' : '' ?>"<?= $apartment ? ' data-copy-text="' . e($apartment) . '" tabindex="0"' : '' ?>><span><small>Квартира</small><?= $apartment ? e($apartment) : '—' ?></span><?php if ($apartment): ?><button type="button" class="planner-copy-value" aria-label="Скопировать квартиру">Копировать</button><?php endif ?></div>
          <?php endif ?>
        </td>
        <td><?php require __DIR__ . '/_planner-status.php'; ?></td>
        <td><?= e($shopNames[$card['shop']] ?? 'Не назначен') ?></td>
        <td><span class="planner-table-accept <?= $card['acceptedAt'] ? 'yes' : 'no' ?>"><?= $card['acceptedAt'] ? 'Принят' : 'Не принят' ?></span></td>
        <td><?= $card['courier'] ? e($card['courier']) : '—' ?></td>
        <td>
          <div class="planner-copy-field<?= $recipientName ? ' can-copy' : '' ?>"<?= $recipientName ? ' data-copy-text="' . e($recipientName) . '" tabindex="0"' : '' ?>><span><small>Имя</small><?= $recipientName ? e($recipientName) : '—' ?></span><?php if ($recipientName): ?><button type="button" class="planner-copy-value" aria-label="Скопировать имя">Копировать</button><?php endif ?></div>
          <div class="planner-copy-field<?= $recipientPhone ? ' can-copy' : '' ?>"<?= $recipientPhone ? ' data-copy-text="' . e($recipientPhone) . '" tabindex="0"' : '' ?>><span><small>Телефон</small><?= $recipientPhone ? e($recipientPhone) : '—' ?></span><?php if ($recipientPhone): ?><button type="button" class="planner-copy-value" aria-label="Скопировать телефон">Копировать</button><?php endif ?></div>
        </td>
        <td class="planner-table-items"><?= $card['items'] ? nl2br(e($card['items'])) : 'Стандартный заказ' ?></td>
        <td><?php if ($card['photos']): ?><span class="planner-table-photo"><img src="<?= e(Uploads::url($card['photos'][0])) ?>" alt="Фото заказа"><?php if (count($card['photos']) > 1): ?><b>+<?= count($card['photos']) - 1 ?></b><?php endif ?></span><?php else: ?>—<?php endif ?></td>
        <td><?php require __DIR__ . '/_planner-payment.php'; ?>
          <?php if ($card['method'] === 'DELIVERY'): ?>Доставка: <?= e($money($card['deliveryKop'])) ?><br><?php endif ?>
        </td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
</div>
<script>
document.querySelectorAll('.planner-dispatch-table tbody tr[data-href]').forEach(function (row) {
  row.addEventListener('click', function (event) {
    if (event.target.closest('a, button, form, .planner-copy-field')) return;
    if (String(window.getSelection && window.getSelection()).trim()) return;
    location.href = row.dataset.href;
  });
  row.addEventListener('keydown', function (event) { if (event.target === row && event.key === 'Enter') location.href = row.dataset.href; });
});
document.querySelectorAll('.planner-copy-field.can-copy').forEach(function (field) {
  var copy = function () {
    var button = field.querySelector('.planner-copy-value');
    var text = field.dataset.copyText || '';
    var done = function () {
      button.textContent = 'Скопировано ✓';
      button.classList.add('copied');
      setTimeout(function () { button.textContent = 'Копировать'; button.classList.remove('copied'); }, 1500);
    };
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(done);
    else {
      var area = document.createElement('textarea'); area.value = text; area.style.position = 'fixed'; area.style.opacity = '0';
      document.body.appendChild(area); area.select(); document.execCommand('copy'); area.remove(); done();
    }
  };
  field.addEventListener('click', copy);
  field.addEventListener('keydown', function (event) { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); copy(); } });
});
</script>
<?php endif ?>
