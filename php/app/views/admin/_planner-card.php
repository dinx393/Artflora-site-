<?php $dateLabel = planner_date($card['date']); $awaitingAcceptance = Planner::isShop() && empty($card['acceptedAt']) && $card['status'] === 'CONFIRMED'; ?>
<article data-queue="<?= e(Planner::queueKey($card)) ?>" data-start="<?= e(Planner::startsAt($card)) ?>" class="planner-card status-<?= e($card['status']) ?> <?= $card['changedAt'] ? 'changed' : '' ?> <?= $awaitingAcceptance ? 'awaiting-acceptance' : '' ?>">
  <a href="<?= e($card['href']) ?>" class="planner-card-photo" aria-label="Открыть заказ <?= e($card['number']) ?>">
    <?php if ($card['photo']): ?><img src="<?= e(Uploads::url($card['photo'])) ?>" alt="Фото, что собираем"><?php else: ?><span>Фото<br>не добавлено</span><?php endif ?>
  </a>
  <div class="planner-card-body">
    <?php if ($awaitingAcceptance): ?>
      <div class="planner-accept-alert">
        <b>Новый заказ — примите его</b>
        <span>Подтвердите, что магазин сможет выполнить заказ.</span>
        <form method="post" action="/admin/planner/accept"><?= Auth::csrfField() ?><input type="hidden" name="type" value="<?= e($card['type']) ?>"><input type="hidden" name="id" value="<?= (int) $card['id'] ?>"><button class="btn">Принять заказ</button></form>
      </div>
    <?php endif ?>
    <div class="planner-card-top">
      <a href="<?= e($card['href']) ?>"><span>№<?= e($card['number']) ?></span><strong><?= e($card['time'] ?: 'Без времени') ?></strong><small class="planner-deadline" hidden></small></a>
      <?php require __DIR__ . '/_planner-status.php'; ?>
      <?php if ($card['changedAt']): ?><span class="planner-changed">Изменён</span><?php endif ?>
    </div>
    <?php require __DIR__ . '/_planner-payment.php'; ?>
    <?php if (Planner::isShopOrder($card)): ?><div class="planner-shop-order">Заказ магазина · <?= e($shopNames[$card['shop']] ?? 'Филиал') ?></div><?php endif ?>
    <?php if (!Planner::isShop()): ?><div class="planner-acceptance-state <?= empty($card['acceptedAt']) ? 'waiting' : 'accepted' ?>"><?= empty($card['acceptedAt']) ? 'Магазин ещё не принял' : 'Принят магазином' ?></div><?php endif ?>
    <a href="<?= e($card['href']) ?>" class="planner-card-main">
      <b><?= e($dateLabel) ?></b>
      <span class="planner-items"><?= $card['items'] !== '' ? nl2br(e($card['items'])) : 'Стандартный заказ' ?></span>
      <?php if ($card['method']): ?><span><?= $card['method'] === 'PICKUP' ? 'Самовывоз' : 'Доставка' ?><?= $card['address'] ? ' · ' . e($card['address']) : '' ?></span><?php endif ?>
      <?php if (!Planner::isShop()): ?><span class="small muted"><?= e($shopNames[$card['shop']] ?? 'Филиал не назначен') ?> · <?= $card['type'] === 'SITE' ? 'с сайта' : (Planner::isShopOrder($card) ? 'заказ магазина' : 'внесён администратором') ?></span><?php endif ?>
    </a>
  </div>
</article>
