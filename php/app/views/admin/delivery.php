
<details class="card" id="days" <?= isset($_GET['day']) ? 'open' : '' ?>>
  <summary style="cursor:pointer;font-weight:700">Тарифы и интервалы по датам</summary>
  <div class="stack" style="gap:16px;margin-top:16px">
    <div class="row" style="flex-wrap:wrap;gap:8px">
      <?php foreach ($days as $iso => $rule): ?>
        <a class="chip <?= $iso === $date ? 'on' : '' ?>" href="?day=<?= e($iso) ?>#days"><?= e(date('d.m.Y', strtotime($iso))) ?></a>
      <?php endforeach ?>
    </div>
    <form method="get" action="/admin/delivery#days" class="row" style="gap:10px;flex-wrap:wrap">
      <label>Дата доставки <input type="date" class="input" style="width:auto" required name="day" value="<?= e($date) ?>"></label>
      <button class="btn btn-outline">Открыть дату</button>
    </form>
    <?php if (isset($_GET['saved'])): ?><b role="status">Настройки сохранены</b><?php endif ?>
    <?php if (isset($_GET['invalid'])): ?><b role="alert">Проверьте цены и интервалы. Цена должна быть больше нуля.</b><?php endif ?>
    <?php if (isset($_GET['conflict'])): ?><b role="alert">Настройки уже изменились. Проверьте данные и сохраните ещё раз.</b><?php endif ?>
    <?php $day = $days[$date] ?? []; $label = date('d.m.Y', strtotime($date)); ?>
    <form method="post" action="/admin/delivery/day" class="stack" style="gap:14px">
      <?= Auth::csrfField() ?>
      <input type="hidden" name="day" value="<?= e($date) ?>">
      <input type="hidden" name="version" value="<?= e(hash('sha256', Db::json($days[$date] ?? null))) ?>">
      <b>Тарифы только на <?= e($label) ?> · BYN</b>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(280px,100%),1fr));gap:16px">
        <?php foreach (['inside' => 'В пределах МКАД', 'outside' => 'За МКАД и отдельные участки'] as $side => $title): ?>
          <?php $mode = DeliveryDays::policy($day, $side); ?>
          <fieldset class="card stack" style="gap:10px;min-width:0">
            <legend><b><?= e($title) ?></b></legend>
            <label><input type="radio" name="<?= $side ?>" value="normal" <?= $mode === 'normal' ? 'checked' : '' ?>> Обычные условия <?= $side === 'inside' ? '(бесплатно от ' . e(Money::format($editor['delivery']['freeFromKop'])) . ')' : '(платно)' ?></label>
            <label><input type="radio" name="<?= $side ?>" value="paid" <?= $mode === 'paid' ? 'checked' : '' ?>> Платно при любой сумме</label>
            <label><input type="radio" name="<?= $side ?>" value="threshold" <?= is_int($mode) ? 'checked' : '' ?>> Бесплатно от
              <input class="input" style="width:105px" name="<?= $side ?>Sum" type="number" min="0.01" max="999999.99" step="0.01" placeholder="Сумма" value="<?= is_int($mode) ? e($mode / 100) : '' ?>"> BYN
            </label>
          </fieldset>
        <?php endforeach ?>
      </div>
      <b>Стоимость доставки по зонам · BYN</b>
      <span class="small muted">В пустых полях действует обычный тариф, он указан серым.</span>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(220px,100%),1fr));gap:12px">
        <?php foreach (DeliveryDays::fields($editor['delivery']) as $key => [$name, $base]): ?>
          <label class="stack" style="gap:4px"><?= e($name) ?>
            <input class="input" type="number" step="0.01" min="<?= $key === 'outsideExtraKop' ? '0' : '0.01' ?>" max="9999.99" name="prices[<?= e($key) ?>]" placeholder="<?= e($base / 100) ?>" value="<?= isset($day['prices'][$key]) ? e($day['prices'][$key] / 100) : '' ?>">
          </label>
        <?php endforeach ?>
      </div>
      <b>Закрыть интервалы доставки на <?= e($label) ?></b>
      <span class="small muted">Отметьте занятые интервалы. Чтобы открыть их снова, снимите галочки и сохраните.</span>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(145px,1fr));gap:8px">
        <?php foreach (Slots::forDate($date) as $slot): ?>
          <label style="padding:8px"><input type="checkbox" name="closed[]" value="<?= e($slot) ?>" <?= in_array($slot, $day['closed'] ?? [], true) ? 'checked' : '' ?>> <?= e($slot) ?></label>
        <?php endforeach ?>
      </div>
      <div class="row" style="gap:12px;flex-wrap:wrap">
        <button class="btn">Сохранить на <?= e($label) ?></button>
        <?php if (isset($days[$date])): ?><button class="btn btn-outline" name="remove" value="1">Вернуть обычные тарифы и открыть интервалы на <?= e($label) ?></button><?php endif ?>
      </div>
    </form>
  </div>
</details>
<?php // Раздел «Доставка»: редактор работает в браузере (assets/js/admin-delivery.js), карта — Leaflet из assets/vendor ?>
<script type="application/json" id="admin-data"><?= admin_json($editor) ?></script>
<div id="dl-head" class="row between"></div>
<div class="delivery-grid">
  <div id="dl-left" class="stack" style="gap: 16px; min-width: 0"></div>
  <div class="delivery-map-wrap">
    <div id="dl-map" class="delivery-map"></div>
    <div id="dl-legend" class="map-legend"></div>
  </div>
</div>
