<section class="card planner-ready-photo-card" id="planner-ready-photo" data-type="<?= e($type) ?>" data-id="<?= (int) $id ?>">
  <div><b>Что собрали</b><p class="small muted">Фото готового букета для этого заказа</p></div>
  <div class="planner-ready-preview" id="planner-ready-preview">
    <?php if ($readyPhoto): ?><a href="<?= e(Uploads::url($readyPhoto)) ?>" target="_blank"><img src="<?= e(Uploads::url($readyPhoto)) ?>" alt="Готовый букет"></a><?php else: ?><span>Фото ещё не добавлено</span><?php endif ?>
  </div>
  <div class="planner-ready-actions">
    <label class="btn btn-outline planner-file-btn">Из галереи<input type="file" id="planner-ready-file" accept="image/jpeg,image/png,image/webp,image/heic,image/heif" hidden></label>
    <button type="button" class="btn btn-outline" id="planner-ready-paste">Вставить фото</button>
    <button type="button" class="btn-ghost" id="planner-ready-copy" <?= !$readyPhoto ? 'hidden' : '' ?>>Копировать фото</button>
    <button type="button" class="btn-ghost" id="planner-ready-save" data-filename="готовый-букет-заказ-<?= e((string) ($card['number'] ?? $id)) ?>.jpg" <?= !$readyPhoto ? 'hidden' : '' ?>>Сохранить в галерею</button>
    <button type="button" class="btn-ghost" id="planner-ready-remove" <?= !$readyPhoto ? 'hidden' : '' ?>>Удалить</button>
  </div>
  <p class="small muted planner-paste-hint">На iPhone «Сохранить в галерею» откроет системное меню — выберите «Сохранить изображение».</p>
  <span class="small" id="planner-ready-msg"></span>
</section>
