<?php if (Planner::isShop() && empty($card['acceptedAt'])): ?>
  <strong><?= e(admin_order_status_label($card['status'], $card['shop'])) ?></strong>
<?php else: ?>
  <form class="planner-quick" action="/admin/planner/status" method="post" data-previous="<?= e($card['status']) ?>">
    <?= Auth::csrfField() ?>
    <input type="hidden" name="type" value="<?= e($card['type']) ?>">
    <input type="hidden" name="id" value="<?= (int) $card['id'] ?>">
    <select name="status" aria-label="Статус заказа №<?= e($card['number']) ?>">
      <?php foreach (Planner::STATUS as $code => $label): ?>
        <option value="<?= $code ?>" <?= $card['status'] === $code ? 'selected' : '' ?>><?= e($card['method'] === 'PICKUP' && $code === 'DONE' ? 'Выдан' : admin_order_status_label($code, $card['shop'])) ?></option>
      <?php endforeach ?>
    </select>
    <small role="status"></small>
    <noscript><button class="btn">Изменить статус</button></noscript>
  </form>
<?php endif ?>
