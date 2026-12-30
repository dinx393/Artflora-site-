<?php
$balance = Planner::balance($card);
$settled = $balance === 0;
?>
<div class="planner-payment" data-payment>
  <div>Собрать на<b><?= $card['bouquetKop'] === null ? 'Уточнить' : e(Money::format($card['bouquetKop'])) ?></b></div>
  <?php if (!empty($card['prepaymentKop'])): ?>
    <div class="advance">Предоплата<b><?= e(Money::format($card['prepaymentKop'])) ?></b></div>
  <?php endif ?>
  <div class="<?= $settled ? 'settled' : 'collect' ?>">
    <?= $settled ? 'Оплачено' : ($card['status'] === 'CANCELLED' ? 'Заказ' : 'Взять с клиента') ?>
    <b><?= $balance === null ? ($card['status'] === 'CANCELLED' ? 'Отменён' : 'Уточнить') : e(Money::format($balance)) ?></b>
  </div>
</div>
