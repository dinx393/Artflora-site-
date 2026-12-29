// Корзина и оформление заказа (повторяет src/components/Checkout.tsx). Разметка — app/views/shop/cart.php.
// Цены считает сервер (/api/cart): браузер присылает только id букетов, размеры, количество и район.
(function () {
  var root = document.querySelector("[data-co]");
  if (!root) return;
  var cfg = JSON.parse(document.getElementById("checkout-config").textContent);
  var Cart = window.ArtfloraCart;
  var $ = function (sel) { return root.querySelector(sel); };
  var $$ = function (sel) { return Array.prototype.slice.call(root.querySelectorAll(sel)); };

  // UUID v4. crypto.randomUUID есть не везде (например, сайт открыт по адресу в домашней сети без https).
  function newKey() {
    var b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    var h = Array.prototype.map.call(b, function (x) { return (x < 16 ? "0" : "") + x.toString(16); }).join("");
    return h.slice(0, 8) + "-" + h.slice(8, 12) + "-" + h.slice(12, 16) + "-" + h.slice(16, 20) + "-" + h.slice(20);
  }

  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]; });
  }

  // 17250 → «172,50 BYN», 13000 → «130 BYN» (как Money::format)
  function formatByn(kop) {
    var sign = kop < 0 ? "−" : "";
    var abs = Math.abs(Math.round(kop));
    var rub = String(Math.floor(abs / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, " ");
    var k = abs % 100;
    return sign + rub + (k ? "," + (k < 10 ? "0" : "") + k : "") + " BYN";
  }
  // Цифры шрифтом заголовков, «BYN» мельче и светлее
  function byn(kop) {
    return esc(formatByn(kop).replace(/ BYN$/, "")) + '<small class="cur">BYN</small>';
  }

  // Время по Минску (UTC+3) и интервалы, как Slots.php
  function minskNow() {
    var d = new Date(Date.now() + 3 * 3600 * 1000);
    return { date: d.toISOString().slice(0, 10), hour: d.getUTCHours(), minute: d.getUTCMinutes() };
  }
  function addDays(iso, n) {
    return new Date(Date.parse(iso + "T00:00:00Z") + n * 86400000).toISOString().slice(0, 10);
  }
  function startHour(s) {
    var hm = s.split("–")[0].split(":"); // «9:30–10:30» → 9.5
    return parseInt(hm[0], 10) + (parseInt(hm[1] || "0", 10) / 60);
  }
  // В воскресенье — с 10:00 (Slots::forDate)
  function slotsForDate(date) {
    var md = date.slice(5), from = md === "01-01" || md === "01-02" ? 12 : (md === "01-03" ? 10 : null);
    if (from === null && new Date(Date.parse(date + "T00:00:00Z")).getUTCDay() === 0) from = cfg.sundayFrom;
    var out = from === null ? cfg.slots.slice() : cfg.slots.filter(function (s) { return startHour(s) >= from; });
    var closed = (cfg.holidayClosedSlots || {})[date] || (cfg.holidayClosedSlots || {})[md] || [];
    return out.filter(function (s) { return closed.indexOf(s) < 0; });
  }
  function holidayNote(date) { return date.slice(5) === "12-31" ? (cfg.holidayNote31 || "31 декабря доставка платная из-за праздничной загрузки и тарифов курьеров.") : ""; }
  function availableSlots(date, lead) {
    var m = minskNow();
    if (date < m.date) return [];
    if (date > m.date) return slotsForDate(date);
    var ready = m.hour + m.minute / 60 + lead;
    return slotsForDate(date).filter(function (s) { return startHour(s) >= ready; });
  }

  var today = minskNow().date;
  var st = {
    step: 1,
    method: "DELIVERY",
    unknown: false,
    place: null, // куда везти: выбирают на карте или кнопкой зоны (delivery-map.js)
    shop: cfg.shops[0] ? cfg.shops[0].code : "",
    variant: "", // букеты «Только из Уручья» в корзине: код филиала, доставка считается от него
    dayMode: "today",
    otherDate: addDays(today, 2),
    slot: "",
    payment: "ERIP",
    totals: null,
    error: null, // { text, field }
    sending: false,
    key: newKey(), // ключ этого оформления: повтор запроса вернёт тот же заказ, а не создаст второй
  };

  var inputs = {
    card: $("[data-co-card]"),
    address: $("[data-co-address]"),
    apartment: $("[data-co-apartment]"),
    entrance: $("[data-co-entrance]"),
    floor: $("[data-co-floor]"),
    customerName: $("[data-co-customer-name]"),
    customerPhone: $("[data-co-customer-phone]"),
    recipientName: $("[data-co-recipient-name]"),
    recipientPhone: $("[data-co-recipient-phone]"),
    call: $("[data-co-call]"),
    anonymous: $("[data-co-anonymous]"),
    comment: $("[data-co-comment]"),
    consent: $("[data-co-consent]"),
    date: $("[data-co-date]"),
  };
  // Реквизиты для безнала (способ оплаты INVOICE) — одним текстом. Сервер проверяет то же самое (Checkout::parseCompany).
  var companyText = $("[data-co-company-text]");
  function companyProblem() {
    var t = companyText.value.trim();
    if (t.length < 20) return "Укажите реквизиты компании: название, УНП, адрес, расчётный счёт и банк.";
    if (!/(^|\D)\d{9}(\D|$)/.test(t)) return "В реквизитах не хватает УНП (9 цифр).";
    return null;
  }

  inputs.date.min = addDays(today, 1);
  inputs.date.max = addDays(today, 90);
  inputs.date.value = st.otherDate;

  // Выбранное место, если сервер подтвердил, что туда возим
  function placeQuote() {
    var q = st.totals && st.totals.quote;
    return st.place && q && q.ok ? q : null;
  }
  // Как назвать выбор в блоке с ценой
  function placeTitle(q) {
    var far = ", со стороны другого филиала";
    if (q.area) return q.area.name + (q.area.farSide ? far : "");
    if (q.outside) return "За МКАД" + (q.farSide ? far : "");
    var zones = (st.variant && cfg.variantZones[st.variant]) || cfg.zones;
    var z = zones[q.zone - 1];
    if (!z) return "Доставка";
    if (q.zone < zones.length) return "Минск, до " + z.maxKm + " км от магазина";
    // карта «из одного филиала»: последняя зона — дальний конец города
    return st.variant && zones.length > 1 ? "Минск, дальше " + zones[zones.length - 2].maxKm + " км от магазина" : "Минск, дальше от магазина (до МКАД)";
  }
  function shopName(code) {
    return (cfg.shops.filter(function (x) { return x.code === code; })[0] || {}).name || "";
  }
  function date() {
    return st.dayMode === "today" ? today : st.dayMode === "tomorrow" ? addDays(today, 1) : st.otherDate;
  }
  function digits(s) { return s.replace(/\D/g, ""); }

  // Единые безопасные параметры воронки. Телефоны, адреса и имена клиентов
  // в аналитику не отправляем — только товары, сумма, способ получения и источник.
  function analyticsParams(step) {
    var t = st.totals;
    var lines = t && t.priced ? t.priced.lines : [];
    var goods = t && t.priced ? t.priced.bouquetsKop + t.priced.addonsKop : 0;
    return {
      funnel_step: step,
      bouquet_id: lines.map(function (l) { return String(l.bouquetId); }).join(","),
      bouquet_name: lines.map(function (l) { return l.name; }).join(" | "),
      bouquet_count: lines.reduce(function (sum, l) { return sum + l.qty; }, 0),
      cart_value: goods / 100,
      order_value: t ? t.totalKop / 100 : goods / 100,
      currency: "BYN",
      delivery_method: st.method === "PICKUP" ? "pickup" : "delivery",
      pickup_shop: st.method === "PICKUP" ? st.shop : "",
      traffic_source: window.ArtfloraSource ? window.ArtfloraSource() : ""
    };
  }

  // Собственная воронка работает для всех посетителей, даже если сторонние cookie отклонены.
  // В событиях только названия этапов и товаров — значения полей формы не отправляются.
  var journeyMemory = {};
  function journeyOnce(key, type, data) {
    // sessionStorage живёт, пока открыта вкладка, а аналитическая сессия заканчивается
    // после бездействия. Привязываем защиту от дублей к текущей сессии, иначе возврат
    // покупателя через несколько часов не попадал в новую воронку.
    var attribution = window.ArtfloraAttribution ? window.ArtfloraAttribution() : null;
    var sessionId = attribution && attribution.sessionId ? attribution.sessionId : "tab";
    var storageKey = "af-journey-once-" + sessionId + "-" + key;
    try {
      if (sessionStorage.getItem(storageKey)) return;
      sessionStorage.setItem(storageKey, "1");
    } catch (e) {
      if (journeyMemory[key]) return;
      journeyMemory[key] = true;
    }
    if (window.ArtfloraJourney) window.ArtfloraJourney(type, data || {});
  }
  function checkoutStart() {
    var method = st.method === "PICKUP" ? "pickup" : "delivery";
    journeyOnce("checkout-start", "checkout_start", { method: method, shop: st.method === "PICKUP" ? st.shop : "" });
    journeyOnce("delivery-method-" + method, "delivery_method", { method: method, shop: st.method === "PICKUP" ? st.shop : "" });
    var p = analyticsParams("checkout");
    window.ArtfloraGoalOnce("checkout", {
      ym: "checkout",
      params: p,
      fb: "InitiateCheckout",
      fbParams: { value: p.order_value, currency: "BYN", num_items: p.bouquet_count }
    });
  }
  function checkoutField(field) {
    checkoutStart();
    journeyOnce("checkout-field-" + field, "checkout_field", { field: field });
  }

  // ---- Пересчёт на сервере при каждом изменении корзины, способа или района ----
  var ctrl = null;
  function refresh() {
    var cart = Cart.get();
    if (cart.lines.length === 0) {
      st.totals = null;
      render();
      return;
    }
    if (ctrl) ctrl.abort();
    ctrl = new AbortController();
    var unknown = st.method === "DELIVERY" && st.unknown;
    fetch("/api/cart", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ cart: cart, method: st.method, place: st.method === "DELIVERY" && !unknown ? st.place : null }),
      signal: ctrl.signal,
    })
      .then(function (r) { return r.json(); })
      .then(function (t) {
        if (!t || !t.priced) return;
        st.totals = t;
        // Появился или пропал букет «Только из Уручья»: карта и цены зон другие, выбранное место сбрасываем
        var only = t.priced.onlyShop || "";
        if (only !== st.variant) {
          st.variant = only;
          document.dispatchEvent(new CustomEvent("zmap:variant", { detail: only }));
          if (st.place) {
            st.place = null;
            refresh();
          }
        }
        if (only) st.shop = only;
        // Убираем из корзины то, что закончилось
        if (t.priced.removed.length) {
          var keep = {};
          t.priced.lines.forEach(function (l) { keep[l.bouquetId + ":" + l.size] = true; });
          var c = Cart.get();
          c.lines = c.lines.filter(function (l) { return keep[l.bouquetId + ":" + l.size]; });
          Cart.set(c); // onChange ниже запустит пересчёт, а надпись «Закончились…» останется
          st.removedNote = t.priced.removed;
        }
        // Просмотр корзины — отдельное событие. Оно больше не считается началом оформления.
        var bouquetCount = t.priced.lines.reduce(function (sum, line) { return sum + line.qty; }, 0);
        var bouquetNames = t.priced.lines.map(function (line) { return line.name; }).filter(Boolean);
        journeyOnce("cart-view", "cart_view", {
          name: "Букетов в корзине: " + bouquetCount
            + (bouquetNames.length ? " — " + bouquetNames.join(", ") : "")
        });
        window.ArtfloraGoalOnce("cart-view", { ym: "cart_view", params: analyticsParams("cart_view") });
        render();
      })
      .catch(function () {});
  }

  function changeLine(bouquetId, size, fn) {
    Cart.update(function (c) {
      c.lines = c.lines.map(function (x) { return x.bouquetId === bouquetId && x.size === size ? fn(x) : x; }).filter(Boolean);
      return c;
    });
  }

  // ---- Строки корзины ----
  function renderLines() {
    var t = st.totals;
    var html = "";
    (t ? t.priced.lines : []).forEach(function (l) {
      var href = "/bouquet/" + encodeURIComponent(l.slug);
      var sizes = l.sizes.length > 1
        ? '<div class="seg" role="group" aria-label="Размер">' + l.sizes.map(function (s) {
            return '<button type="button" class="' + (s.code === l.size ? "on" : "") + '" data-size="' + esc(s.code) + '">' + esc(s.code) + "</button>";
          }).join("") + "</div>"
        : "";
      html +=
        '<div class="line" data-line="' + l.bouquetId + '" data-line-size="' + esc(l.size) + '">' +
        '<a href="' + href + '"><img src="' + esc(l.photo) + '" alt="' + esc(l.name) + '"' + (l.photoPos ? ' style="object-position: ' + esc(l.photoPos) + '" data-focus="' + esc(l.photoPos.replace(/%/g, "")) + '"' : "") + '></a>' +
        '<div class="stack" style="gap: 8px">' +
        '<a href="' + href + '" class="pcard-title" style="font-size: 22px">' + esc(l.name) + "</a>" +
        (l.preorder ? '<span class="only-shop preorder">По предзаказу</span>' : "") +
        (l.onlyShopLabel ? '<span class="only-shop">' + esc(l.onlyShopLabel) + "</span>" : "") +
        '<div class="row" style="gap: 10px">' + sizes +
        '<div class="qty"><button type="button" aria-label="Меньше" data-qty="-1">−</button><span>' + l.qty +
        '</span><button type="button" aria-label="Больше" data-qty="1">+</button></div>' +
        '<button type="button" class="btn-ghost small muted" data-remove>Удалить</button>' +
        "</div></div>" +
        '<span class="price line-price">' + byn(l.priceKop * l.qty) + "</span></div>";
    });
    // Допы — отдельным заметным блоком: что уже едет с букетом и что можно добавить одним нажатием
    var added = t ? t.priced.addons : [];
    var more = (cfg.addons || []).filter(function (a) { return !added.some(function (x) { return x.addonId === a.id; }); });
    if (added.length || more.length) {
      html += '<div class="cart-addons">';
      if (added.length) {
        html += '<div class="cart-addons-title">Едет вместе с букетом</div>';
        added.forEach(function (a) {
          html +=
            '<div class="cart-addon"><span class="cart-addon-ok" aria-hidden="true">✓</span>' +
            '<span class="cart-addon-name">' + esc(a.name) + (a.qty > 1 ? " × " + a.qty : "") + "</span>" +
            (a.priceKop ? '<span class="price" style="font-size: 18px">' + byn(a.priceKop * a.qty) + "</span>" : '<span class="gift">бесплатно</span>') +
            '<button type="button" class="btn-ghost small muted" data-remove-addon="' + a.addonId + '">Убрать</button></div>';
        });
      }
      if (more.length) {
        html += '<div class="cart-addon-more"><span class="small muted">' + (added.length ? "Ещё к букету:" : "Добавить к букету:") + "</span>";
        more.forEach(function (a) {
          html += '<button type="button" class="chip" data-add-addon="' + a.id + '">+ ' + esc(a.name) + " · " + esc(a.priceKop ? formatByn(a.priceKop) : "бесплатно") + "</button>";
        });
        html += "</div>";
      }
      html += "</div>";
    }
    $("[data-co-lines]").innerHTML = html;
  }

  $("[data-co-lines]").addEventListener("click", function (e) {
    var plus = e.target.closest("[data-add-addon]");
    if (plus) {
      Cart.toggleAddon(Number(plus.getAttribute("data-add-addon")));
      return;
    }
    var addon = e.target.closest("[data-remove-addon]");
    if (addon) {
      var id = Number(addon.getAttribute("data-remove-addon"));
      Cart.update(function (c) { c.addons = c.addons.filter(function (x) { return x.addonId !== id; }); return c; });
      return;
    }
    var line = e.target.closest("[data-line]");
    if (!line) return;
    var id2 = Number(line.getAttribute("data-line"));
    var size = line.getAttribute("data-line-size");
    var btn;
    if ((btn = e.target.closest("[data-size]"))) {
      var to = btn.getAttribute("data-size");
      changeLine(id2, size, function (x) { return Object.assign({}, x, { size: to }); });
    } else if ((btn = e.target.closest("[data-qty]"))) {
      var d = Number(btn.getAttribute("data-qty"));
      changeLine(id2, size, function (x) { return Object.assign({}, x, { qty: Math.max(1, Math.min(20, x.qty + d)) }); });
    } else if (e.target.closest("[data-remove]")) {
      changeLine(id2, size, function () { return null; });
    }
  });

  // ---- Всё остальное на странице по состоянию ----
  function setOn(sel, attr, value) {
    $$(sel).forEach(function (el) { el.classList.toggle("on", el.getAttribute(attr) === value); });
  }
  function show(name, visible) {
    $$('[data-co-show="' + name + '"]').forEach(function (el) { el.hidden = !visible; });
  }
  function setText(sel, text) { $$(sel).forEach(function (el) { el.textContent = text; }); }
  function setHtml(sel, html) { $$(sel).forEach(function (el) { el.innerHTML = html; }); }

  function render() {
    var cart = Cart.get();
    var empty = cart.lines.length === 0;
    document.querySelector("[data-co-empty]").hidden = !empty;
    // Допы положили, а букета ещё нет: напоминаем, что они ждут в корзине
    var waiting = (cfg.addons || []).filter(function (a) { return cart.addons.some(function (x) { return x.addonId === a.id; }); });
    var waitingNote = document.querySelector("[data-co-empty-addons]");
    waitingNote.hidden = !(empty && waiting.length);
    waitingNote.textContent = "Уже в корзине: " + waiting.map(function (a) { return a.name; }).join(", ") + ". Выберите к ним букет.";
    root.hidden = empty;
    if (empty) return;

    var t = st.totals;
    var lines = t ? t.priced.lines : [];
    var unknown = st.method === "DELIVERY" && st.unknown;
    var d = placeQuote();
    var slots = availableSlots(date(), cfg.leadHours);
    var todaySlots = availableSlots(today, cfg.leadHours);
    // Если на сегодня интервалов не осталось, сразу предлагаем завтра
    if (st.dayMode === "today" && todaySlots.length === 0) st.dayMode = "tomorrow", slots = availableSlots(date(), cfg.leadHours);
    if (slots.indexOf(st.slot) === -1) st.slot = slots[0] || "";

    // Шаги на телефоне
    $(".checkout").setAttribute("data-step", String(st.step));
    $("[data-co-summary]").classList.toggle("desktop-only", st.step < 2);
    setText("[data-co-mtitle]", st.step === 1 ? "Корзина и доставка" : "Получатель и оплата");
    setText("[data-co-mstep]", "Шаг " + st.step + " из 2");

    // Корзина
    $("[data-co-loading]").hidden = !!t;
    var removed = $("[data-co-removed]");
    removed.hidden = !(st.removedNote && st.removedNote.length);
    if (!removed.hidden) removed.textContent = "Закончились и убраны из корзины: " + st.removedNote.join(", ");
    renderLines();
    // Поле «Текст открытки» — только когда открытку добавили (она бесплатная, но по желанию)
    $("[data-co-card-field]").hidden = !(cfg.addons || []).some(function (a) { return a.code === "card" && Cart.hasAddon(a.id); });
    if (document.activeElement !== inputs.card) inputs.card.value = cart.cardText;

    // Доставка / самовывоз
    setOn("[data-co-method]", "data-co-method", st.method);
    show("delivery", st.method === "DELIVERY");
    show("pickup", st.method === "PICKUP");
    show("unknown", unknown);
    show("address", st.method === "DELIVERY" && !unknown);
    show("slots", !unknown);
    var holiday = $("[data-co-holiday-note]");
    holiday.hidden = !holidayNote(date());
    holiday.textContent = holidayNote(date());
    setOn("[data-co-shop]", "data-co-shop", st.shop);
    // Букет «Только из Уручья»: весь заказ из этого магазина. Букеты из разных магазинов одним заказом не оформить.
    var only = t ? t.priced.onlyShop : "";
    var conflict = t ? t.priced.conflict : [];
    $$("[data-co-shop]").forEach(function (b) { b.hidden = !!only && b.getAttribute("data-co-shop") !== only; });
    var pickupOnly = $("[data-co-pickup-only]");
    pickupOnly.hidden = !only;
    pickupOnly.textContent = only ? "В заказе букет, который есть только в магазине " + shopName(only) + ": забрать его можно только там." : "";
    $("[data-co-preorder]").hidden = !lines.some(function (l) { return l.preorder; });
    var onlyBox = $("[data-co-only]");
    onlyBox.hidden = !only && !conflict.length;
    if (only) {
      var names = lines.filter(function (l) { return l.onlyShop; }).map(function (l) { return "«" + l.name + "»"; });
      setText("[data-co-only-label]", t.priced.onlyShopFrom);
      setText("[data-co-only-text]", (names.length > 1 ? "Букеты " + names.join(", ") + " собираем" : "Букет " + names[0] + " собираем") +
        " только в магазине " + shopName(only) + ", поэтому весь заказ поедет оттуда: доставка считается от этого магазина. В дальнюю красную зону бесплатная доставка от суммы не действует; самовывоз — тоже только оттуда.");
    } else if (conflict.length) {
      setText("[data-co-only-label]", "Букеты из разных магазинов");
      setText("[data-co-only-text]", "В корзине букеты, которые собираем в разных магазинах (" + conflict.join(", ").toLowerCase() + "). Оформите их отдельными заказами или позвоните нам.");
    }
    var zone = $("[data-co-zone]");
    zone.hidden = !d;
    var deliveryKop = t ? t.deliveryKop : 0;
    // Кнопкам зон под картой — сумма корзины (букеты и допы), чтобы и там было «Бесплатно» (delivery-map.js)
    if (t) document.dispatchEvent(new CustomEvent("zmap:subtotal", { detail: t.priced.bouquetsKop + t.priced.addonsKop }));
    if (d) {
      setText("[data-co-zone-name]", placeTitle(d));
      setHtml("[data-co-zone-price]", t.deliveryKop === 0 ? "Бесплатно" : byn(t.deliveryKop));
      setText("[data-co-zone-shop]", d.shopName ? "из магазина " + d.shopName : st.variant ? "из магазина " + shopName(st.variant) : "из ближайшего магазина");
      var left = Math.max(0, cfg.freeFromKop - t.priced.bouquetsKop - t.priced.addonsKop);
      var free = $("[data-co-zone-free]");
      free.hidden = !(left > 0 && !d.area && !d.outside && d.freeEligible !== false);
      free.textContent = "До бесплатной доставки " + formatByn(left);
    }
    var places = root.querySelector("[data-zmap-places]");
    if (places) places.classList.toggle("invalid", !!(st.error && st.error.field === "address" && !d));
    inputs.address.setAttribute("aria-invalid", String(!!(st.error && st.error.field === "address" && d)));

    // Когда
    setText("[data-co-time-title]", st.method === "DELIVERY" ? "Выберите время доставки" : "Выберите время самовывоза");
    setText("[data-co-when]", st.method === "DELIVERY" ? "Дата доставки" : "Дата самовывоза");
    setOn("[data-co-day]", "data-co-day", st.dayMode);
    $('[data-co-day="today"]').disabled = todaySlots.length === 0;
    inputs.date.hidden = st.dayMode !== "other";
    $$("[data-co-slot]").forEach(function (b) {
      var s = b.getAttribute("data-co-slot");
      b.classList.toggle("on", s === st.slot);
      b.disabled = slots.indexOf(s) === -1;
      b.hidden = b.disabled; // прошедшие интервалы не показываем, их теперь много
    });
    var slotErr = $("[data-co-slot-error]");
    slotErr.hidden = !(st.error && st.error.field === "slot");
    if (!slotErr.hidden) slotErr.textContent = st.error.text;

    // Получатель и оплата
    setText("[data-co-customer-title]", st.method === "DELIVERY" ? "заказчика и получателя" : "заказчика");
    var recipientOk = !unknown || digits(inputs.recipientPhone.value).length >= 9;
    setText("[data-co-recipient-label]", unknown ? "Телефон получателя — по нему уточним адрес" : "Телефон получателя");
    inputs.recipientPhone.placeholder = unknown ? "+375 …" : "";
    inputs.recipientPhone.setAttribute("aria-invalid", String(!!(st.error && st.error.field === "recipientPhone") || (unknown && !recipientOk && inputs.recipientPhone.value.length > 0)));
    inputs.customerPhone.setAttribute("aria-invalid", String(!!(st.error && st.error.field === "customerPhone")));
    if (st.payment === "SHOP" && st.method !== "PICKUP") st.payment = "ERIP"; // в магазине — только при самовывозе
    setOn("[data-co-payment]", "data-co-payment", st.payment);
    var invoice = st.payment === "INVOICE";
    $("[data-co-company]").hidden = !invoice;
    var companyErr = invoice ? companyProblem() : null;
    // Подсказка прямо под полем (на телефоне итог с подсказками не виден): ошибка с сервера или что не так в тексте
    var serverCompanyErr = st.error && st.error.field === "company" ? st.error.text : "";
    var companyHint = $("[data-co-company-hint]");
    companyHint.textContent = serverCompanyErr || (companyErr && companyText.value.trim() ? companyErr : "");
    companyHint.hidden = !invoice || !companyHint.textContent;
    companyText.setAttribute("aria-invalid", String(!!companyHint.textContent));

    // Итог
    var goods = t ? t.priced.bouquetsKop + t.priced.addonsKop : 0;
    var count = lines.reduce(function (s, l) { return s + l.qty; }, 0);
    setText("[data-co-count]", "Букеты × " + count);
    setText("[data-co-bouquets]", formatByn(t ? t.priced.bouquetsKop : 0));
    // В итоге каждый доп своей строкой с названием, а не безликие «Дополнения»
    setHtml("[data-co-addons-sum]", (t ? t.priced.addons : []).map(function (a) {
      return '<div class="sum-row"><span>' + esc(a.name) + (a.qty > 1 ? " × " + a.qty : "") + "</span><span>" + (a.priceKop ? esc(formatByn(a.priceKop * a.qty)) : '<span class="gift">бесплатно</span>') + "</span></div>";
    }).join(""));
    setText("[data-co-discount]", formatByn(-(t ? t.discountKop : 0)));
    setText("[data-co-m-discount]", formatByn(-(t ? t.discountKop : 0)));
    setText("[data-co-m-goods]", formatByn(goods));
    setText("[data-co-m-goods-label]", t && t.priced.addons.length ? "Букеты и " + t.priced.addons.map(function (a) { return a.name; }).join(", ") : "Букеты");
    setText("[data-co-delivery]", unknown ? "доплата после уточнения" : d ? (deliveryKop ? formatByn(deliveryKop) : "бесплатно") : "выберите, куда");
    setHtml("[data-co-m-delivery]", unknown ? "после уточнения" : d ? (deliveryKop ? esc(formatByn(deliveryKop)) : '<span class="gift">бесплатно</span>') : "выберите, куда");
    setHtml("[data-co-total]", byn(t ? t.totalKop : 0));

    // Можно ли дальше / оформить
    var address = inputs.address.value.trim();
    var deliveryReady = st.method === "PICKUP" || unknown || !!d;
    var canNext1 = lines.length > 0 && !conflict.length;
    var canNext2 = unknown ? slots.length > 0 : deliveryReady && !!st.slot && (st.method === "PICKUP" || address.length > 3);
    var canSubmit = canNext1 && canNext2 && recipientOk && inputs.customerName.value.trim().length > 0 && digits(inputs.customerPhone.value).length >= 9 && inputs.consent.checked && !companyErr;

    var err = $("[data-co-error]");
    err.hidden = !(st.error && st.error.field !== "slot");
    if (!err.hidden) err.textContent = st.error.text;
    $$("[data-co-submit]").forEach(function (b) {
      b.disabled = !canSubmit || st.sending;
      b.textContent = st.sending ? "Отправляем…" : "Оформить заказ";
    });
    var hint = $("[data-co-hint]");
    hint.hidden = canSubmit;
    hint.textContent =
      (!unknown && (!deliveryReady || (st.method === "DELIVERY" && address.length <= 3)) ? (d ? "Укажите адрес доставки. " : "Выберите на карте или кнопкой, куда везти. ") : "") +
      (!unknown && !st.slot ? "Выберите время. " : "") +
      (!recipientOk ? "Укажите телефон получателя. " : "") +
      (!inputs.customerName.value.trim() ? "Укажите имя и телефон. " : "") +
      (companyErr ? companyErr + " " : "") +
      (!inputs.consent.checked ? "Отметьте согласие на обработку данных." : "");

    // Нижняя панель на телефоне
    $("[data-co-back]").hidden = st.step === 1;
    var next = $("[data-co-next]");
    next.hidden = st.step !== 1;
    next.disabled = !canNext1 || !canNext2;
    $(".mobile-bar [data-co-submit]").hidden = st.step === 1;
  }

  // ---- Отправка ----
  function submit() {
    var cart = Cart.get();
    var unknown = st.method === "DELIVERY" && st.unknown;
    st.error = null;
    st.sending = true;
    checkoutStart();
    if (window.ArtfloraJourney) window.ArtfloraJourney("order_submit", {
      method: st.method === "PICKUP" ? "pickup" : "delivery",
      shop: st.method === "PICKUP" ? st.shop : ""
    });
    window.ArtfloraGoalOnce("order-submit", { ym: "order_submit", params: analyticsParams("order_submit") });
    render();
    fetch("/api/orders", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        cart: cart,
        method: st.method,
        address: st.method === "DELIVERY" && !unknown ? inputs.address.value : "",
        apartment: inputs.apartment.value,
        entrance: inputs.entrance.value,
        floor: inputs.floor.value,
        addressUnknown: unknown,
        place: st.method === "DELIVERY" && !unknown ? st.place : null,
        shop: st.method === "PICKUP" ? st.shop : "",
        date: date(),
        slot: st.slot,
        customerName: inputs.customerName.value,
        customerPhone: inputs.customerPhone.value,
        recipientName: inputs.recipientName.value,
        recipientPhone: inputs.recipientPhone.value,
        callRecipient: st.method === "DELIVERY" && inputs.call.checked,
        anonymous: st.method === "DELIVERY" && inputs.anonymous.checked,
        comment: inputs.comment.value,
        source: window.ArtfloraSource ? window.ArtfloraSource() : "",
        attribution: window.ArtfloraAttribution ? window.ArtfloraAttribution() : null,
        payment: st.payment,
        company: st.payment === "INVOICE" ? { text: companyText.value } : null,
        consent: inputs.consent.checked,
        idempotencyKey: st.key,
      }),
    })
      .then(function (res) { return res.json(); })
      .then(function (r) {
        if (r.ok) {
          Cart.clear();
          location.href = "/order/" + r.number + "?t=" + encodeURIComponent(r.token);
          return;
        }
        st.error = { text: r.error || "Не получилось оформить заказ", field: r.field };
        if (window.ArtfloraJourney) window.ArtfloraJourney("validation_error", { field: r.field || "server" });
        window.ArtfloraGoal({
          ym: "order_error",
          params: Object.assign(analyticsParams("order_error"), { error_field: r.field || "server" })
        });
        if (r.field === "address" || r.field === "slot") st.step = 1;
        if (r.field && (r.field.indexOf("customer") === 0 || r.field === "company" || r.field === "recipientPhone")) st.step = 2;
        if (r.removed) refresh();
      })
      .catch(function () {
        st.error = { text: "Нет связи с сайтом. Проверьте интернет и попробуйте ещё раз" };
        if (window.ArtfloraJourney) window.ArtfloraJourney("order_error", { field: "network" });
        window.ArtfloraGoal({
          ym: "order_error",
          params: Object.assign(analyticsParams("order_error"), { error_field: "network" })
        });
      })
      .then(function () {
        st.sending = false;
        render();
      });
  }

  // ---- События ----
  root.addEventListener("focusin", function (e) {
    if (e.target && e.target.matches("input, textarea, select")) checkoutStart();
  });
  $$("[data-co-method]").forEach(function (b) {
    b.addEventListener("click", function () {
      st.method = b.getAttribute("data-co-method");
      checkoutStart();
      refresh();
      render();
      window.ArtfloraGoal({ ym: "delivery_method", params: analyticsParams("delivery_method") });
    });
  });
  $("[data-co-unknown]").addEventListener("change", function (e) {
    st.unknown = e.target.checked;
    checkoutField("address_unknown");
    refresh(); render();
  });
  document.addEventListener("zmap:place", function (e) {
    st.place = e.detail;
    checkoutField("delivery_place");
    if (st.error && st.error.field === "address") st.error = null;
    refresh();
    render();
  });
  $$("[data-co-shop]").forEach(function (b) {
    b.addEventListener("click", function () { st.shop = b.getAttribute("data-co-shop"); checkoutField("pickup_shop"); render(); });
  });
  $$("[data-co-day]").forEach(function (b) {
    b.addEventListener("click", function () { st.dayMode = b.getAttribute("data-co-day"); checkoutField("delivery_day"); render(); });
  });
  inputs.date.addEventListener("change", function () { if (inputs.date.value) { st.otherDate = inputs.date.value; checkoutField("delivery_date"); } render(); });
  $$("[data-co-slot]").forEach(function (b) {
    b.addEventListener("click", function () { st.slot = b.getAttribute("data-co-slot"); checkoutField("delivery_slot"); if (st.error && st.error.field === "slot") st.error = null; render(); });
  });
  $$("[data-co-payment]").forEach(function (b) {
    b.addEventListener("click", function () { st.payment = b.getAttribute("data-co-payment"); checkoutField("payment"); render(); });
  });
  inputs.card.addEventListener("input", function () {
    var text = inputs.card.value;
    Cart.update(function (c) { c.cardText = text; return c; });
  });
  ["address", "customerName", "customerPhone", "recipientPhone"].forEach(function (k) {
    inputs[k].addEventListener("input", render);
    inputs[k].addEventListener("blur", function () {
      var value = inputs[k].value.trim();
      if (value && (k.indexOf("Phone") === -1 || digits(value).length >= 9)) checkoutField(k);
    });
  });
  companyText.addEventListener("input", function () {
    if (st.error && st.error.field === "company") st.error = null;
    render();
  });
  companyText.addEventListener("blur", function () { if (!companyProblem()) checkoutField("company"); });
  inputs.consent.addEventListener("change", function () {
    if (st.error && st.error.field === "consent") st.error = null;
    if (inputs.consent.checked) checkoutField("consent");
    render();
  });
  $$("[data-co-submit]").forEach(function (b) { b.addEventListener("click", submit); });
  $("[data-co-next]").addEventListener("click", function () {
    st.step = 2;
    checkoutStart();
    render();
    window.scrollTo({ top: 0 });
  });
  $("[data-co-back]").addEventListener("click", function () { st.step = 1; render(); });

  // Корзину поменяли (здесь или в другой вкладке): пересчитать. Текст открытки цен не меняет.
  var lastKey = "";
  function onCart() {
    var c = Cart.get();
    var key = JSON.stringify([c.lines, c.addons]);
    if (key !== lastKey) { lastKey = key; refresh(); }
    render();
  }
  Cart.onChange(onCart);
  window.addEventListener("storage", function (e) { if (e.key === "artflora-cart-v1") onCart(); });
  onCart();
})();
