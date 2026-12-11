<?php
$labels = [
  'page' => 'Просмотрел страницу', 'bouquet_click' => 'Кликнул по букету', 'view_bouquet' => 'Открыл букет',
  'phone_click' => 'Нажал телефон', 'messenger_click' => 'Открыл мессенджер', 'add_to_cart' => 'Добавил в корзину',
  'cart_view' => 'Открыл корзину', 'checkout_start' => 'Начал оформление', 'delivery_method' => 'Выбрал получение',
  'checkout_field' => 'Заполнил этап', 'validation_error' => 'Ошибка формы', 'order_submit' => 'Отправил заказ',
  'order_error' => 'Ошибка отправки', 'order_success' => 'Заказ оформлен', 'engaged' => 'Подтверждён живой визит',
];
$fields = [
  'address_unknown' => 'адрес уточнить у получателя', 'delivery_place' => 'место доставки', 'pickup_shop' => 'магазин самовывоза',
  'delivery_day' => 'день доставки', 'delivery_date' => 'дата доставки', 'delivery_slot' => 'время доставки',
  'payment' => 'способ оплаты', 'address' => 'адрес', 'customerName' => 'имя покупателя', 'customerPhone' => 'телефон покупателя',
  'recipientPhone' => 'телефон получателя', 'company' => 'реквизиты компании', 'consent' => 'согласие', 'network' => 'связь с сайтом',
];
$duration = max(0, strtotime($journey['lastAt']) - strtotime($journey['startedAt']));
$durationText = $duration < 60 ? $duration . ' сек' : floor($duration / 60) . ' мин ' . ($duration % 60) . ' сек';
?>
<a href="/admin/analytics" class="small">← Все пути</a>
<div class="row between"><h1>Путь посетителя</h1><span class="pill stage-<?= e($stage) ?>"><?= e(journey_stage_label($stage)) ?></span></div>
<div class="admin-grid">
  <div class="card stack" style="gap:8px">
    <span><b>Первый источник:</b> <?= e($journey['firstSource'] ?: 'Прямой заход') ?></span>
    <span><b>Последний источник:</b> <?= e($journey['lastSource'] ?: 'Прямой заход') ?></span>
    <?php if ($journey['utmCampaign']): ?><span><b>Кампания:</b> <?= e($journey['utmCampaign']) ?><?= $journey['utmContent'] ? ' / ' . e($journey['utmContent']) : '' ?></span><?php endif ?>
    <span class="small muted">Первая страница: <?= e($journey['firstPath'] ?: '/') ?></span>
    <span class="small muted">Начало: <?= e(date('d.m.Y H:i:s', strtotime($journey['startedAt']))) ?> · длительность <?= e($durationText) ?></span>
    <?php if ($journey['metrikaClientId']): ?><span class="small muted">ClientID Метрики: <?= e($journey['metrikaClientId']) ?></span><?php endif ?>
    <?php if ($journey['orderNumber'] && $journey['orderId']): ?><a href="/admin/orders/<?= e($journey['orderId']) ?>"><b>Открыть заказ № <?= e($journey['orderNumber']) ?> →</b></a><?php endif ?>
  </div>
  <div class="card stack" style="gap:6px">
    <span class="label">Сводка</span>
    <span>Карточки букетов: <b><?= (int) $journey['bouquetViews'] ?></b></span>
    <span>Добавления в корзину: <b><?= (int) $journey['cartAdds'] ?></b></span>
    <span>Открытия корзины: <b><?= (int) $journey['cartViews'] ?></b></span>
    <span>Начало оформления: <b><?= (int) $journey['checkoutStarts'] ?></b></span>
    <span>Ошибки: <b><?= (int) $journey['validationErrors'] ?></b></span>
  </div>
</div>

<div class="card stack" style="gap:8px;margin-top:16px">
  <span class="label">Все действия</span>
  <?php foreach ($events as $event): ?>
    <?php $detail = $event['name'] ?: ($fields[$event['field']] ?? $event['field']); if ($detail === '') $detail = $event['path']; ?>
    <div class="journey-event">
      <span class="small muted"><?= e(date('H:i:s', strtotime($event['occurredAt']))) ?></span>
      <span><b><?= e($labels[$event['type']] ?? $event['type']) ?></b><?= $detail ? ': ' . e($detail) : '' ?><?php if ($event['size']): ?>, <?= e($event['size']) ?><?php endif ?><?php if ($event['method']): ?> · <?= e($event['method'] === 'pickup' ? 'самовывоз' : 'доставка') ?><?php endif ?></span>
    </div>
  <?php endforeach ?>
</div>
<style>.journey-event{display:grid;grid-template-columns:72px minmax(0,1fr);gap:12px;padding:7px 0;border-bottom:1px solid var(--line-soft)}.stage-order{background:#eef1e4;color:var(--olive)}.stage-submit,.stage-checkout{background:#fff0c9;color:#7a5000}</style>
