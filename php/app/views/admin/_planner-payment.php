<?php
$balance = Planner::balance($card);
$settled = $balance === 0;
$advance = (int) $card['prepaymentKop'];
$price = $card['payableKop'];
// При полной оплате предоплата уже входит в итог. Больший фактический взнос сохраняем.
$received = max($advance, (int) $price);
?>
<div class="planner-payment" data-payment>
  <div>Собрать на<b><?= $card['bouquetKop'] === null ? 'Уточнить' : e(Money::format($card['bouquetKop'])) ?></b></div>
  <?php if (!empty($card['prepaymentKop'])): ?>
    <div class="advance">Предоплата<b><?= e(Money::format($card['prepaymentKop'])) ?></b></div>
  <?php endif ?>
  <?php if ($settled): ?>
    <div class="settled">Оплачено<b><?= $received ? e(Money::format($received)) : 'Полностью' ?></b>Доплата не нужна</div>
  <?php elseif ($card['status'] === 'CANCELLED'): ?>
    <div>Заказ<b>Отменён</b></div>
  <?php else: ?>
    <div class="collect">Взять с клиента<b><?= $balance === null ? 'Уточнить' : e(Money::format($balance)) ?></b></div>
  <?php endif ?>
</div>
