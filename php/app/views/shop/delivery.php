<?php
// Доставка и оплата (src/app/(shop)/delivery/page.tsx). Переменные: $shop, $d (настройки доставки)
$last = count($d['zones']) - 1;
?>
<div class="section stack" style="gap: 40px">
  <h1 class="h2">Доставка <span class="script">и оплата</span></h1>
  <div class="cards-4">
    <div class="info-card">
      <h3>График доставки</h3>
      <p>1 и 2 января работаем с 12:00 до 18:00, 3 января — с 10:00 до 20:00. В остальные дни — по обычному графику. Заказ на сегодня оформляйте хотя бы за <?= e($shop['leadHours']) ?> ч до нужного времени.</p>
    </div>
    <div class="info-card">
      <h3>Бесплатно от <?= e(Money::format($d['freeFromKop'])) ?></h3>
      <p>Если заказ (букеты и допы к ним) стоит <?= e(Money::format($d['freeFromKop'])) ?> или больше, доставка по Минску <span class="gift">в подарок</span>. Исключение — дальняя красная зона, когда выбранный букет есть только в одном филиале.</p>
      <?php foreach (DeliveryDays::rules() as $iso => $rule): ?>
        <?php if (DeliveryDays::note($iso, $rule) && $iso >= Slots::minskNow()['date']): ?>
          <p><?= e(date('d.m.Y', strtotime($iso))) ?> · <?= e(DeliveryDays::note($iso, $rule)) ?></p>
        <?php endif ?>
      <?php endforeach ?>
    </div>
    <div class="info-card">
      <h3>Самовывоз −<?= e($d['pickupDiscountPct']) ?>%</h3>
      <p><?= implode('. ', array_map(fn ($s) => e($s['name']) . ', ' . ShopView::mapLink($s, $s['address'], 'map-link') . ', ' . e($s['hours']), $d['shops'])) ?>.</p>
    </div>
    <div class="info-card info-accent">
      <h3><?= e(ShopView::GUARANTEE_TITLE) ?></h3>
      <p><?= e(ShopView::GUARANTEE_TEXT) ?></p>
    </div>
    <div class="info-card">
      <h3>Фото до отправки</h3>
      <p>Пришлём фото готового букета, и курьер выедет только после вашего «да».</p>
    </div>
  </div>

  <div class="panel stack" style="gap: 14px">
    <h2 style="font-size: 30px">Сколько стоит доставка</h2>
    <div class="stack" style="gap: 0">
      <?php foreach ($d['zones'] as $i => $z): ?>
        <div class="sum-row zone-row">
          <span><?= $i === $last ? 'Дальше, в пределах МКАД' : e("До {$z['maxKm']} км от магазина") ?></span>
          <b class="price" style="font-size: 22px"><?= ShopView::byn((int) $z['priceKop']) ?></b>
        </div>
      <?php endforeach ?>
      <div class="sum-row zone-row">
        <span>За МКАД</span>
        <b class="price" style="font-size: 22px"><?= ShopView::byn((int) $d['outsideMkadKop']) ?></b>
      </div>
      <?php foreach ($d['areas'] ?? [] as $a): if (!empty($a['noDelivery']) || count($a['points']) < 3) continue ?>
        <div class="sum-row zone-row">
          <span><i class="zone-dot" style="background: <?= e($a['color']) ?>; margin-right: 8px; vertical-align: -2px"></i><?= e($a['name']) ?> (зона на карте ниже)</span>
          <b class="price" style="font-size: 22px"><?= ShopView::byn((int) $a['priceKop']) ?></b>
        </div>
      <?php endforeach ?>
    </div>
    <p class="small muted">Цены — для заказа на сайте: везём из ближайшего к получателю магазина. Выберите район в корзине, и цена появится сразу. Нет вашего района в списке? Напишите нам, договоримся.</p>
  </div>

  <?= View::render('partials/zones-map', ['delivery' => $d, 'districts' => [], 'open' => true]) ?>

  <?php // Пояснение для заказов, оформленных прямо в филиале (решение владельца 2026-10-27): на корзину не влияет
  $so = $d['shopOrder'];
  $inShop = ['uruchye' => 'в Уручье', 'malinovka' => 'в Малиновке'];
  ?>
  <div class="panel stack" style="gap: 14px" id="v-magazine">
    <h2 style="font-size: 30px">Если оформляете доставку прямо в магазине</h2>
    <p>Цены выше считаются от ближайшего к получателю магазина. Если вы пришли в один из наших филиалов и просите отвезти букет в другой конец Минска, букет поедет из этого филиала. Путь у курьера получается длиннее, поэтому цена другая:</p>
    <div class="stack" style="gap: 0">
      <div class="sum-row zone-row"><span>До <?= e($so['farFromKm']) ?> км от филиала</span><b class="price" style="font-size: 22px">как на сайте</b></div>
      <div class="sum-row zone-row"><span>Дальше по Минску <span class="muted small">(бесплатная доставка от суммы не действует)</span></span><b class="price" style="font-size: 22px"><?= ShopView::byn((int) $so['farKop']) ?></b></div>
      <div class="sum-row zone-row"><span>За МКАД со стороны другого филиала</span><b class="price" style="font-size: 22px"><?= ShopView::byn((int) ($d['outsideMkadKop'] + $so['outsideExtraKop'])) ?></b></div>
      <?php $far = array_column(array_filter($d['areas'] ?? [], fn ($a) => empty($a['noDelivery']) && count($a['points']) >= 3), 'name');
      if ($far): ?>
        <div class="sum-row zone-row"><span><?= e(implode(', ', $far)) ?> — со стороны другого филиала</span><b class="price" style="font-size: 22px"><?= ShopView::byn((int) $so['areaFarKop']) ?></b></div>
      <?php endif ?>
    </div>
    <p class="small muted">Хотите по цене сайта? Оформите заказ на сайте, и букет соберут в ближайшем к получателю магазине.</p>
    <?php foreach ($d['shops'] as $s): ?>
      <?= View::render('partials/zones-map', ['delivery' => Delivery::fromShop($d, $s['code']), 'districts' => [],
        'heading' => 'Оформление доставки напрямую из филиала ' . ($inShop[$s['code']] ?? '«' . $s['name'] . '»')]) ?>
    <?php endforeach ?>
  </div>

  <div class="stack" style="gap: 14px">
    <h2 style="font-size: 30px">Оплата</h2>
    <p>Через ЕРИП или картой Visa, MasterCard, МИР через WebPay. В ЕРИП: код услуги <?= e($shop['eripCode']) ?> или путь <?= e($shop['eripPath']) ?>, дальше номер телефона заказчика и сумма. Для WebPay администратор свяжется с вами и пришлёт ссылку для оплаты.</p>
    <p>Для организаций — безналичный расчёт. В корзине выберите оплату «Безнал для организаций» и вставьте реквизиты компании одним текстом. Мы выставим счёт на организацию.</p>
  </div>

  <div class="stack" style="gap: 14px" id="vozvrat">
    <h2 style="font-size: 30px">Обмен и возврат</h2>
    <p>Живые цветы надлежащего качества обмену и возврату не подлежат (Перечень к постановлению Совета Министров Республики Беларусь от 14.06.2002 № 778). Претензии по качеству цветов принимаем при получении заказа или в течение 2 часов после покупки: позвоните по телефону <a href="tel:+<?= e(preg_replace('/\D/', '', $shop['phone'])) ?>"><?= e($shop['phone']) ?></a> или напишите нам.</p>
    <div class="row">
      <a href="/catalog" class="btn btn-lg">Выбрать букет</a>
      <a href="<?= e($shop['telegram']) ?>" class="btn btn-lg btn-outline" target="_blank" rel="noopener">Спросить в Telegram</a>
    </div>
  </div>
</div>
