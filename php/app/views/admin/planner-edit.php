<?php
$fieldClass = fn (string $key) => in_array($key, $draft['unclear'] ?? [], true) ? ' planner-unclear' : '';
$photo = (string) ($draft['photo'] ?? '');
$shownPhoto = $photo ?: $autoPhoto;
$action = $type === 'SITE' ? '/admin/planner/site/save' : '/admin/planner/manual/save';
$selectedTime = (string) ($draft['executionTime'] ?? '');
$knownTime = in_array($selectedTime, Slots::ALL, true);
$readyPhoto = (string) ($draft['readyPhoto'] ?? '');
?>
<a href="/admin/planner?view=<?= Planner::isShop() ? 'all' : 'today' ?>" class="small">← Планировщик</a>

<?php if ($isNew && $mode === ''): ?>
  <h1>Создать заказ</h1>
  <div class="planner-create-options">
    <a class="card" href="/admin/planner/new?mode=text"><b>Вставить текст</b><span>Сообщение из Telegram или любой текст. Данные появятся в карточке для проверки.</span></a>
    <a class="card" href="/admin/planner/new?mode=manual"><b>Заполнить самостоятельно</b><span>Сразу открыть пустую карточку заказа.</span></a>
  </div>
<?php else: ?>
  <div class="planner-head">
    <div>
      <h1><?= e($title) ?></h1>
      <?php if (!$isNew && !empty($card['changedAt'])): ?><span class="planner-changed">Изменён <?= e(date('d.m.Y H:i', strtotime($card['changedAt']))) ?></span><?php endif ?>
    </div>
    <?php if (!$isNew && !empty($card)): ?><span class="planner-status-big status-<?= e($card['status']) ?>"><?= e(admin_order_status_label($card['status'], $card['shop'])) ?></span><?php endif ?>
  </div>

  <?php if ($isNew && $mode === 'text'): ?>
    <section class="card stack planner-source" style="gap: 10px">
      <b>Текст заказа</b>
      <textarea class="input" id="planner-source-text" rows="8" placeholder="Вставьте сюда сообщение из Telegram целиком"></textarea>
      <div class="row" style="gap: 10px; flex-wrap: wrap"><button type="button" class="btn" id="planner-parse">Заполнить карточку</button><span class="small muted" id="planner-parse-msg">Система переносит только явно указанные данные. Всё нужно проверить.</span></div>
    </section>
  <?php endif ?>

  <?php if ($canEdit): ?>
  <form method="post" action="<?= $action ?>" class="planner-edit-form" id="planner-order-form">
    <?= Auth::csrfField() ?>
    <input type="hidden" name="id" value="<?= (int) $id ?>">
    <input type="hidden" name="saveKey" value="<?= e($saveKey) ?>">
    <input type="hidden" name="photo" id="planner-photo-value" value="<?= e($photo) ?>">
    <textarea name="sourceText" id="planner-source-value" hidden><?= e($draft['sourceText'] ?? '') ?></textarea>

    <section class="card stack" style="gap: 14px">
      <div class="row between"><b>Главное</b><span class="small muted">Без даты или филиала заказ сохранится в «Требует уточнения»</span></div>
      <div class="planner-fields-3">
        <label class="field<?= $fieldClass('executionDate') ?>"><span>Дата исполнения</span><span class="planner-date-control"><input class="input" id="planner-date-display" value="<?= !empty($draft['executionDate']) ? e(date('d.m.Y', strtotime($draft['executionDate']))) : '' ?>" placeholder="дд.мм.гггг" inputmode="numeric" pattern="[0-9]{2}\.[0-9]{2}\.[0-9]{4}"><button type="button" class="planner-date-button" id="planner-date-button" aria-label="Выбрать дату">📅</button><input type="date" id="planner-date-picker" value="<?= e($draft['executionDate'] ?? '') ?>" tabindex="-1" aria-hidden="true"><input type="hidden" name="executionDate" id="planner-date-value" value="<?= e($draft['executionDate'] ?? '') ?>"></span><small>Нужно уточнить</small></label>
        <label class="field"><span>Время или интервал</span><select class="input" name="executionTime">
          <option value="">Уточняем</option>
          <?php if ($selectedTime !== '' && !$knownTime): ?><option value="<?= e($selectedTime) ?>" selected>Указано ранее: <?= e($selectedTime) ?></option><?php endif ?>
          <?php foreach (Slots::ALL as $slot): ?><option value="<?= e($slot) ?>" <?= $selectedTime === $slot ? 'selected' : '' ?>><?= e($slot) ?></option><?php endforeach ?>
        </select></label>
        <label class="field<?= $fieldClass('shop') ?>"><span>Филиал</span><select class="input" name="shop"><option value="">Не назначен</option><?php foreach ($shops as $s): ?><option value="<?= e($s['code']) ?>" <?= ($draft['shop'] ?? '') === $s['code'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach ?></select><small>Нужно уточнить</small></label>
      </div>
      <label class="field<?= $fieldClass('deliveryMethod') ?>"><span>Получение</span><select class="input" name="deliveryMethod"><option value="">Не указано</option><option value="DELIVERY" <?= ($draft['deliveryMethod'] ?? '') === 'DELIVERY' ? 'selected' : '' ?>>Доставка</option><option value="PICKUP" <?= ($draft['deliveryMethod'] ?? '') === 'PICKUP' ? 'selected' : '' ?>>Самовывоз</option></select><small>Нужно уточнить</small></label>
      <label class="field"><span>Что и в каком количестве собрать <small class="muted">· необязательно</small></span><textarea class="input" name="items" rows="5" placeholder="Оставьте пустым для стандартного заказа"><?= e($draft['items'] ?? '') ?></textarea></label>
    </section>

    <div class="<?= !$isNew ? 'planner-photo-pair' : '' ?>">
    <section class="card planner-photo-edit">
      <div><b>Что заказали</b><p class="small muted">Референс для магазина. Рядом будет фото готового букета.</p></div>
      <div class="planner-photo-preview" id="planner-photo-preview">
        <?php if ($shownPhoto): ?><a href="<?= e($shownPhoto) ?>" target="_blank"><img src="<?= e($shownPhoto) ?>" alt="Фото, что собираем"></a><?php else: ?><span>Фото не добавлено</span><?php endif ?>
      </div>
      <?php if ($type === 'SITE' && $autoPhoto): ?><p class="small muted" id="planner-auto-photo-note"><?= $photo ? 'Сейчас используется загруженный референс.' : 'Автоматически показано фото товара с сайта.' ?></p><?php endif ?>
      <div class="row" style="gap: 8px; flex-wrap: wrap">
        <label class="btn btn-outline planner-file-btn">Загрузить или заменить<input type="file" id="planner-photo-file" accept="image/jpeg,image/png,image/webp,image/heic,image/heif" hidden></label>
        <button type="button" class="btn-ghost" id="planner-photo-remove" <?= !$photo ? 'hidden' : '' ?>>Удалить загруженное фото</button>
        <span class="small" id="planner-photo-msg"></span>
      </div>
    </section>
    <?php if (!$isNew): ?>
      <?php require __DIR__ . '/_planner-ready-photo.php'; ?>
    <?php endif ?>
    </div>

    <details class="card planner-more" <?= !$isNew ? 'open' : '' ?>>
      <summary><b>Контакты, адрес, сумма и комментарии</b></summary>
      <div class="planner-fields-2">
        <label class="field"><span>Имя заказчика</span><input class="input" name="customerName" value="<?= e($draft['customerName'] ?? '') ?>"></label>
        <label class="field"><span>Телефон заказчика</span><input class="input" name="customerPhone" value="<?= e($draft['customerPhone'] ?? '') ?>" inputmode="tel"></label>
        <label class="field"><span>Имя получателя</span><input class="input" name="recipientName" value="<?= e($draft['recipientName'] ?? '') ?>"></label>
        <label class="field"><span>Телефон получателя</span><input class="input" name="recipientPhone" value="<?= e($draft['recipientPhone'] ?? '') ?>" inputmode="tel"></label>
      </div>
      <label class="field"><span>Адрес</span><input class="input" name="address" value="<?= e($draft['address'] ?? '') ?>"></label>
      <div class="planner-fields-2">
        <label class="field"><span>Сумма, BYN</span><input class="input" name="total" value="<?= e($draft['total'] ?? '') ?>" inputmode="decimal"></label>
        <label class="row" style="gap: 8px; align-self: end; min-height: 46px"><input type="checkbox" name="paid" value="1" <?= !empty($draft['paid']) ? 'checked' : '' ?>> Оплачен</label>
      </div>
      <label class="field"><span>Текст открытки</span><textarea class="input" name="cardText" rows="3"><?= e($draft['cardText'] ?? '') ?></textarea></label>
      <label class="field"><span>Комментарий</span><textarea class="input" name="comment" rows="4"><?= e($draft['comment'] ?? '') ?></textarea></label>
      <?php if (!empty($draft['sourceText'])): ?><label class="field"><span>Исходный текст</span><textarea class="input" rows="7" readonly><?= e($draft['sourceText']) ?></textarea></label><?php endif ?>
    </details>
    <button class="btn planner-save">Сохранить заказ</button>
  </form>
  <?php else: ?>
    <div class="planner-readonly">
      <section class="card stack" style="gap: 10px">
        <b><?= e(planner_date($card['date'])) ?><?= $card['time'] ? ', ' . e($card['time']) : ' · время не указано' ?></b>
        <span><?= $card['items'] !== '' ? nl2br(e($card['items'])) : 'Стандартный заказ' ?></span>
        <span><?= $card['method'] === 'PICKUP' ? 'Самовывоз' : 'Доставка' ?><?= $card['address'] ? ' · ' . e($card['address']) : '' ?></span>
        <?php if (!empty($draft['recipientName']) || !empty($draft['recipientPhone'])): ?><span><b>Получатель:</b> <?= e(trim(($draft['recipientName'] ?? '') . ' ' . ($draft['recipientPhone'] ?? ''))) ?></span><?php endif ?>
        <?php if (!empty($draft['customerName']) || !empty($draft['customerPhone'])): ?><span><b>Заказчик:</b> <?= e(trim(($draft['customerName'] ?? '') . ' ' . ($draft['customerPhone'] ?? ''))) ?></span><?php endif ?>
        <?php if (($draft['total'] ?? '') !== ''): ?><span><b>Сумма:</b> <?= e($draft['total']) ?> BYN · <?= !empty($draft['paid']) ? 'оплачено' : 'не оплачено' ?></span><?php endif ?>
        <?php if (!empty($draft['cardText'])): ?><span><b>Открытка:</b> <?= e($draft['cardText']) ?></span><?php endif ?>
        <?php if (!empty($draft['comment'])): ?><span><b>Комментарий:</b> <?= nl2br(e($draft['comment'])) ?></span><?php endif ?>
      </section>
      <div class="planner-photo-pair">
        <section class="card planner-ready-photo-card">
          <div><b>Что заказали</b><p class="small muted">Референс для сборки</p></div>
          <div class="planner-ready-preview"><?php if ($shownPhoto): ?><a href="<?= e($shownPhoto) ?>" target="_blank"><img src="<?= e($shownPhoto) ?>" alt="Что заказали"></a><?php else: ?><span>Фото не добавлено</span><?php endif ?></div>
        </section>
        <?php require __DIR__ . '/_planner-ready-photo.php'; ?>
      </div>
    </div>
  <?php endif ?>

  <?php if (!$isNew): ?>
    <?php if (Planner::isShop() && empty($card['acceptedAt']) && $card['status'] !== 'CANCELLED'): ?>
      <section class="planner-accept-alert planner-accept-detail">
        <b>Новый заказ — примите его</b><span>Подтвердите, что магазин сможет выполнить заказ.</span>
        <form method="post" action="/admin/planner/accept"><?= Auth::csrfField() ?><input type="hidden" name="type" value="<?= e($type) ?>"><input type="hidden" name="id" value="<?= (int) $id ?>"><input type="hidden" name="back" value="card"><button class="btn">Принять заказ</button></form>
      </section>
    <?php elseif (Planner::isShop() && !empty($card['acceptedAt'])): ?>
      <div class="pill ok" style="align-self: flex-start">Заказ принят магазином</div>
    <?php endif ?>
    <?php if (!Planner::isShop() || !empty($card['acceptedAt'])): ?>
    <section class="card stack planner-status-panel" style="gap: 10px">
      <b>Рабочий статус</b>
      <form method="post" action="/admin/planner/status" class="row" style="gap: 8px; flex-wrap: wrap">
        <?= Auth::csrfField() ?><input type="hidden" name="type" value="<?= e($type) ?>"><input type="hidden" name="id" value="<?= (int) $id ?>">
        <select class="input" name="status"><?php foreach (Planner::STATUS as $code => $label): ?><option value="<?= $code ?>" <?= ($card['status'] ?? '') === $code ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select>
        <button class="btn">Изменить статус</button>
      </form>
    </section>
    <?php endif ?>
    <section class="card stack" style="gap: 10px">
      <b>История</b>
      <?php if (!$history): ?><span class="small muted">Изменений пока нет.</span><?php endif ?>
      <?php foreach ($history as $h): ?><div class="planner-history"><span><?= e(date('d.m.Y H:i', strtotime($h['createdAt']))) ?></span><b><?= e($h['summary']) ?></b><span><?= e($h['userName'] ?: 'Основной пароль') ?></span></div><?php endforeach ?>
    </section>
  <?php endif ?>
<?php endif ?>
