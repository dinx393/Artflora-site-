// Общий код для всех страниц магазина: корзина в браузере, меню на телефоне, выбор мессенджера у номера.
// Корзина живёт в браузере (localStorage, тот же ключ, что у версии на Node.js).
// Цены при оформлении всегда пересчитывает сервер: здесь только id букетов, размеры и количество.
(function () {
  var KEY = "artflora-cart-v1";
  var EMPTY = { lines: [], addons: [], cardText: "" };
  var listeners = [];

  function read() {
    try {
      var raw = localStorage.getItem(KEY);
      var c = raw ? JSON.parse(raw) : {};
      return { lines: c.lines || [], addons: c.addons || [], cardText: c.cardText || "" };
    } catch (e) {
      return JSON.parse(JSON.stringify(EMPTY));
    }
  }

  function write(c) {
    try { localStorage.setItem(KEY, JSON.stringify(c)); } catch (e) {}
    listeners.forEach(function (fn) { fn(c); });
    updateBadges(c);
  }

  // В счётчике у кнопки «Корзина» и букеты, и допы (конфеты, шары): добавили конфеты — цифра выросла
  function count(c) {
    return c.lines.reduce(function (s, l) { return s + l.qty; }, 0) + c.addons.reduce(function (s, a) { return s + a.qty; }, 0);
  }

  function hasAddon(c, id) {
    return c.addons.some(function (a) { return a.addonId === id; });
  }

  // Всплывающая плашка внизу экрана: «Конфеты в корзине · Перейти в корзину»
  var toastTimer;
  function toast(text, link) {
    var el = document.querySelector("[data-toast]");
    if (!el) {
      el = document.createElement("div");
      el.className = "toast";
      el.setAttribute("data-toast", "");
      el.setAttribute("role", "status");
      el.innerHTML = '<span class="toast-ok" aria-hidden="true">✓</span><span data-toast-text></span><a href="/cart" data-toast-link>В корзину →</a>';
      document.body.appendChild(el);
    }
    el.querySelector("[data-toast-text]").textContent = text;
    el.querySelector("[data-toast-link]").hidden = !link;
    el.classList.add("show");
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { el.classList.remove("show"); }, 3500);
  }
  window.ArtfloraToast = toast;

  // «Чик — и улетает в корзину»: кружок с фото букета (или значком) летит от кнопки к «Корзине» в шапке,
  // счётчик подпрыгивает. Кто выключил анимации в системе (prefers-reduced-motion), видит только подпрыгивание.
  function bump(cart) {
    cart.classList.remove("cart-bump");
    void cart.offsetWidth; // перезапуск анимации, если нажали несколько раз подряд
    cart.classList.add("cart-bump");
  }
  function fly(from, photo) {
    var cart = Array.prototype.find.call(document.querySelectorAll("[data-cart-link]"), function (el) {
      var r = el.getBoundingClientRect();
      return r.width > 0 && r.height > 0;
    });
    if (!cart) return;
    var calm = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    if (calm || !from || !from.getBoundingClientRect || !document.body.animate) { bump(cart); return; }
    var a = from.getBoundingClientRect();
    var b = cart.getBoundingClientRect();
    var size = 56;
    var dot = document.createElement("div");
    dot.className = "fly-dot";
    dot.setAttribute("aria-hidden", "true");
    if (photo) dot.style.backgroundImage = "url(" + JSON.stringify(photo) + ")";
    else dot.textContent = "✓";
    dot.style.left = a.left + a.width / 2 - size / 2 + "px";
    dot.style.top = a.top + a.height / 2 - size / 2 + "px";
    document.body.appendChild(dot);
    var dx = b.left + b.width / 2 - (a.left + a.width / 2);
    var dy = b.top + b.height / 2 - (a.top + a.height / 2);
    // Летит по дуге: сначала чуть вверх, потом в корзину, уменьшаясь
    var anim = dot.animate([
      { transform: "translate(0, 0) scale(.6)", opacity: 0 },
      { transform: "translate(" + dx * 0.3 + "px, " + (Math.min(dy, 0) * 0.3 - 60) + "px) scale(1.1)", opacity: 1, offset: 0.3 },
      { transform: "translate(" + dx + "px, " + dy + "px) scale(.3)", opacity: 0.7 },
    ], { duration: 700, easing: "cubic-bezier(.5, 0, .3, 1)" });
    anim.onfinish = function () { dot.remove(); bump(cart); };
  }
  window.ArtfloraFly = fly;

  function updateBadges(c) {
    var n = count(c || read());
    document.querySelectorAll("[data-cart-count]").forEach(function (el) { el.textContent = n; });
    document.querySelectorAll("[data-cart-link]").forEach(function (el) { el.setAttribute("aria-label", "Корзина, товаров: " + n); });
  }

  // Цели для Яндекс Метрики, Facebook и Google (через GTM): просмотр букета (view_bouquet),
  // переход в карточку (bouquet_click), «в корзину» (busket — так, с опечаткой, цель заведена в Метрике),
  // «оформление» (checkout), «заказ оформлен» (order), звонок (phone) и мессенджер (messenger).
  // Счётчики работают только после «Принять» на плашке cookie (partials/counters.php): до этого цели ждут в очереди
  // и уходят, как только посетитель согласится. Если отказался — не уходят совсем.
  // ArtfloraGoal({ ym: "order", fb: "Purchase", params: { order_price: 180, currency: "BYN" } })
  var goals = [], waits = 0;
  function sendGoals() {
    if (!window.afCountersOn || !goals.length) return;
    // Метрику загружает GTM, она появляется не сразу: подождём до 15 секунд
    if (!window.ym && waits < 30) { waits++; setTimeout(sendGoals, 500); return; }
    goals.splice(0).forEach(function (g) {
      try {
        if (window.ym && window.afYmId) window.ym(window.afYmId, "reachGoal", g.ym, g.params || {});
        if (window.fbq && g.fb) window.fbq("track", g.fb, g.fbParams || {});
        (window.dataLayer = window.dataLayer || []).push(Object.assign({ event: "af_" + g.ym }, g.params || {}));
      } catch (e) {}
    });
  }
  window.ArtfloraGoal = function (g) { goals.push(g); sendGoals(); };
  // Для просмотров и начала оформления достаточно одного срабатывания за вкладку:
  // повторное обновление страницы не должно раздувать число достижений цели.
  window.ArtfloraGoalOnce = function (key, g) {
    // До согласия цель держится только в памяти текущей страницы. Не ставим отметку заранее,
    // иначе после перехода на другую страницу событие потеряется и уже не повторится.
    if (!window.afCountersOn) { window.ArtfloraGoal(g); return; }
    var k = "af-goal-once-" + key;
    try {
      if (sessionStorage.getItem(k)) return;
      sessionStorage.setItem(k, "1");
    } catch (e) {}
    window.ArtfloraGoal(g);
  };
  window.afGoalsFlush = sendGoals;

  // Анонимная аналитика: первый/последний источник и короткий путь по сайту.
  // Личные данные и содержимое форм сюда не попадают. Локальная история хранится 30 дней и максимум 60 событий,
  // Сессия общая для вкладок и заканчивается после 30 минут бездействия — так её смысл
  // близок к визиту в Метрике. На сервере история удаляется через 60 дней.
  var ATTR_KEY = "af-attribution-v2", ATTR_OLD_KEY = "af-source", ATTR_SESSION_KEY = "af-journey-session-v2";
  var ATTR_VISITOR_KEY = "af-journey-visitor-v1";
  var ATTR_SESSION_POINT_KEY = "af-journey-entry-v2", ATTR_TTL = 30 * 86400000, ATTR_SESSION_TTL = 30 * 60000;
  var attrMemorySession = "", attrMemoryVisitor = "", attrMemoryAttribution = null, attrMemoryPoint = null;
  var attrStorageWorks = false, attrEngagedSent = false;
  function attrText(v, max) { return typeof v === "string" ? v.trim().slice(0, max) : ""; }
  function attrUuid() {
    try { if (crypto.randomUUID) return crypto.randomUUID(); } catch (e) {}
    var b = new Uint8Array(16);
    try { crypto.getRandomValues(b); } catch (e) { for (var i = 0; i < b.length; i++) b[i] = Math.floor(Math.random() * 256); }
    b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128;
    var h = Array.prototype.map.call(b, function (x) { return (x < 16 ? "0" : "") + x.toString(16); }).join("");
    return h.slice(0, 8) + "-" + h.slice(8, 12) + "-" + h.slice(12, 16) + "-" + h.slice(16, 20) + "-" + h.slice(20);
  }
  function attrSessionId() {
    try {
      var now = Date.now(), saved = JSON.parse(localStorage.getItem(ATTR_SESSION_KEY) || "null");
      if (!saved || !/^[0-9a-f-]{36}$/i.test(saved.id || "") || now - Number(saved.lastAt || 0) > ATTR_SESSION_TTL) {
        saved = { id: attrUuid(), lastAt: now };
      } else saved.lastAt = now;
      localStorage.setItem(ATTR_SESSION_KEY, JSON.stringify(saved));
      attrStorageWorks = true;
      return saved.id;
    } catch (e) {
      if (!attrMemorySession) attrMemorySession = attrUuid();
      return attrMemorySession;
    }
  }
  function attrVisitorId() {
    try {
      var id = localStorage.getItem(ATTR_VISITOR_KEY) || "";
      if (!/^[0-9a-f-]{36}$/i.test(id)) { id = attrUuid(); localStorage.setItem(ATTR_VISITOR_KEY, id); }
      attrStorageWorks = true;
      return id;
    } catch (e) {
      if (!attrMemoryVisitor) attrMemoryVisitor = attrUuid();
      return attrMemoryVisitor;
    }
  }
  function attrSessionPoint(point) {
    try {
      var sessionId = attrSessionId();
      var saved = JSON.parse(localStorage.getItem(ATTR_SESSION_POINT_KEY) || "null");
      if (saved && saved.sessionId === sessionId && saved.point && saved.point.label) return saved.point;
      if (point) localStorage.setItem(ATTR_SESSION_POINT_KEY, JSON.stringify({ sessionId: sessionId, point: point }));
    } catch (e) {}
    if (!attrMemoryPoint && point) attrMemoryPoint = point;
    return attrMemoryPoint || point || null;
  }
  function attrRead() {
    try {
      var a = JSON.parse(localStorage.getItem(ATTR_KEY) || "null");
      if (!a || a.v !== 2 || Date.now() - Number(a.updatedAt || 0) > ATTR_TTL) return attrMemoryAttribution;
      a.events = Array.isArray(a.events) ? a.events.slice(-60) : [];
      attrMemoryAttribution = a;
      return a;
    } catch (e) { return attrMemoryAttribution; }
  }
  function attrWrite(a) {
    a.updatedAt = Date.now();
    a.events = (a.events || []).slice(-60);
    attrMemoryAttribution = a;
    try { localStorage.setItem(ATTR_KEY, JSON.stringify(a)); } catch (e) {}
  }
  function attrPath() {
    // Произвольный query string не сохраняем: в нём могут быть токены и поисковый текст.
    // Для каталога оставляем только безопасные значения выбранных фильтров, иначе разные
    // коллекции ошибочно склеиваются в одну строку /catalog в отчёте.
    var path = location.pathname || "/";
    if (path === "/catalog" || path === "/catalog/") {
      var source = new URLSearchParams(location.search), safe = new URLSearchParams();
      ["occasion", "price", "flower", "color", "format", "section", "collection"].forEach(function (key) {
        var value = attrText(source.get(key) || "", 100);
        if (value) safe.set(key, value);
      });
      var query = safe.toString();
      if (query) path = "/catalog?" + query;
    }
    return attrText(path, 300);
  }
  function attrLabelName() {
    // Корзина сначала приходит с сервера в пустом виде, а затем восстанавливается из
    // localStorage. Поэтому текст первого h1 здесь ещё не описывает реальное состояние
    // корзины и раньше создавал ложные события «В корзине пока пусто».
    if ((location.pathname || "").replace(/\/$/, "") === "/cart") {
      var cart = read();
      if (cart.lines.length) return "Корзина с товарами";
      if (cart.addons.length) return "Корзина: дополнения без букета";
      return "Пустая корзина";
    }
    var h = document.querySelector("main h1, h1");
    return h ? attrText(h.textContent, 160) : attrText(document.title, 160);
  }
  function attrCurrent() {
    var p = new URLSearchParams(location.search), ref = "", host = "", label = "", kind = "direct";
    try {
      ref = document.referrer || "";
      host = ref ? new URL(ref).hostname.replace(/^www\./, "") : "";
      if (host === location.hostname.replace(/^www\./, "")) { ref = ""; host = ""; }
    } catch (e) { ref = ""; host = ""; }
    var source = attrText(p.get("utm_source") || "", 120);
    var medium = attrText(p.get("utm_medium") || "", 120);
    var campaign = attrText(p.get("utm_campaign") || "", 160);
    var content = attrText(p.get("utm_content") || "", 160);
    var term = attrText(p.get("utm_term") || "", 160);
    var clickId = p.get("yclid") ? "yclid" : p.get("gclid") ? "gclid" : p.get("fbclid") ? "fbclid" : "";
    if (source) {
      label = source + (campaign ? " / " + campaign : "") + (content ? " / " + content : "");
      kind = "utm";
    } else if (clickId === "yclid") { label = "Реклама Яндекса"; kind = "ad"; }
    else if (clickId === "gclid") { label = "Реклама Google"; kind = "ad"; }
    else if (clickId === "fbclid") { label = "Instagram / Facebook"; kind = "ad"; }
    else if (host) {
      label = /yandex|ya\.ru/.test(host) ? (/maps/.test(ref) ? "Яндекс Карты" : "Поиск Яндекс")
        : /google/.test(host) ? "Поиск Google" : /instagram/.test(host) ? "Instagram"
        : /facebook|fb\./.test(host) ? "Facebook" : /2gis/.test(host) ? "2ГИС" : host;
      kind = "referrer";
    } else label = "Прямой заход";
    return {
      label: attrText(label, 255), kind: kind, source: source, medium: medium, campaign: campaign,
      content: content, term: term, clickId: clickId, referrer: attrText(ref, 500),
      landing: attrPath(), at: Date.now()
    };
  }
  function attrSend(a, events) {
    if (!a) return;
    var body = JSON.stringify({
      sessionId: attrSessionId(), visitorId: attrVisitorId(), first: attrSessionPoint(a.first) || null, last: a.last || null,
      clientId: a.clientId || "", storageOk: attrStorageWorks, webdriver: navigator.webdriver === true, events: events || []
    });
    try {
      if (navigator.sendBeacon) {
        if (navigator.sendBeacon("/api/journey", new Blob([body], { type: "application/json" }))) return;
      }
    } catch (e) {}
    try { fetch("/api/journey", { method: "POST", headers: { "Content-Type": "application/json" }, body: body, keepalive: true }).catch(function () {}); } catch (e) {}
  }
  function attrEvent(type, data) {
    var a = attrRead();
    if (!a) return;
    data = data || {};
    var ev = { id: attrUuid(), type: attrText(type, 30), path: attrPath(), at: Date.now() };
    ["name", "size", "method", "shop", "field"].forEach(function (k) { if (data[k] != null) ev[k] = attrText(String(data[k]), k === "field" ? 60 : 160); });
    if (data.bouquetId != null) ev.bouquetId = Math.max(0, parseInt(data.bouquetId, 10) || 0);
    var prev = a.events && a.events[a.events.length - 1];
    if (prev && prev.type === ev.type && prev.path === ev.path && prev.name === ev.name
      && prev.field === ev.field && prev.method === ev.method && prev.bouquetId === ev.bouquetId
      && Date.now() - prev.at < 30000) return;
    a.events = (a.events || []).concat([ev]).slice(-60);
    attrWrite(a);
    attrSend(a, [ev]);
  }
  (function () {
    var current = attrCurrent(), a = attrRead();
    attrSessionPoint(current);
    if (!a) {
      var legacy = null;
      try { legacy = JSON.parse(localStorage.getItem(ATTR_OLD_KEY) || "null"); } catch (e) {}
      var first = legacy && legacy.s && Date.now() - Number(legacy.t || 0) <= ATTR_TTL
        ? { label: attrText(legacy.s, 255), kind: "legacy", source: "", medium: "", campaign: "", content: "", term: "", clickId: "", referrer: "", landing: attrPath(), at: Number(legacy.t) || Date.now() }
        : current;
      a = { v: 2, first: first, last: first, clientId: "", events: [], updatedAt: Date.now() };
    }
    // Прямой возврат не стирает последнюю рекламу/поиск. Если значимого источника ещё не было — он честно прямой.
    if (current.kind !== "direct" || !a.last) a.last = current;
    attrWrite(a);
    attrEvent("page", { name: attrLabelName() });

    // Простое открытие страницы ещё не доказывает, что перед нами покупатель: это может быть
    // робот или предпросмотр ссылки. Подтверждаем живое посещение первым действием человека
    // либо десятью секундами чтения видимой страницы. Значения кликов и клавиш не сохраняем.
    function engaged() {
      if (attrEngagedSent || document.visibilityState === "hidden") return;
      attrEngagedSent = true;
      attrEvent("engaged");
      ["pointerdown", "touchstart", "keydown", "scroll"].forEach(function (name) {
        window.removeEventListener(name, engaged, true);
      });
    }
    ["pointerdown", "touchstart", "keydown", "scroll"].forEach(function (name) {
      window.addEventListener(name, engaged, { capture: true, passive: true, once: true });
    });
    setTimeout(engaged, 10000);
  })();
  window.ArtfloraJourney = attrEvent;
  window.ArtfloraAttribution = function () {
    var a = attrRead();
    if (a) a.sessionId = attrSessionId();
    return a;
  };
  window.ArtfloraSource = function () {
    var a = attrRead();
    return a && a.last && a.last.label ? a.last.label : "Прямой заход";
  };
  window.ArtfloraCaptureMetrikaClientId = function () {
    if (!window.ym || !window.afYmId) return;
    try {
      window.ym(window.afYmId, "getClientID", function (id) {
        id = attrText(String(id || ""), 64);
        if (!id || !/^[\w.-]+$/.test(id)) return;
        var a = attrRead();
        if (a) { a.clientId = id; attrWrite(a); attrSend(a, []); }
      });
    } catch (e) {}
  };

  // ArtfloraCart.add({ bouquetId: 5, size: "M", qty: 1 }, "текст открытки")
  window.ArtfloraCart = {
    get: read,
    set: function (c) { write(c); },
    update: function (fn) { write(fn(read())); },
    count: function () { return count(read()); },
    clear: function () { write(JSON.parse(JSON.stringify(EMPTY))); },
    add: function (line, cardText) {
      var c = read();
      var found = c.lines.find(function (l) { return l.bouquetId === line.bouquetId && l.size === line.size; });
      if (found) found.qty = Math.min(20, found.qty + line.qty);
      else c.lines.push({ bouquetId: line.bouquetId, size: line.size, qty: line.qty });
      if (cardText && cardText.trim()) c.cardText = cardText;
      write(c);
      if (window.ArtfloraJourney) window.ArtfloraJourney("add_to_cart", {
        bouquetId: line.bouquetId, name: line.name || "", size: line.size || ""
      });
      window.ArtfloraGoal({
        ym: "busket",
        params: {
          funnel_step: "add_to_cart",
          bouquet_id: String(line.bouquetId),
          bouquet_name: line.name || "",
          bouquet_size: line.size || "",
          bouquet_price: (Number(line.priceKop) || 0) / 100,
          quantity: Number(line.qty) || 1,
          from_page: location.pathname,
          traffic_source: window.ArtfloraSource ? window.ArtfloraSource() : ""
        },
        fb: "AddToCart",
        fbParams: { content_ids: [String(line.bouquetId)], content_name: line.name || "", content_type: "product", value: (Number(line.priceKop) || 0) / 100, currency: "BYN" }
      });
    },
    hasAddon: function (id) { return hasAddon(read(), id); },
    // Положить доп в корзину или убрать его оттуда. Возвращает true, если теперь он в корзине.
    toggleAddon: function (id) {
      var c = read();
      var on = !hasAddon(c, id);
      c.addons = on ? c.addons.concat([{ addonId: id, qty: 1 }]) : c.addons.filter(function (a) { return a.addonId !== id; });
      write(c);
      return on;
    },
    onChange: function (fn) { listeners.push(fn); },
  };

  // Корзину поменяли в другой вкладке
  window.addEventListener("storage", function (e) { if (e.key === KEY) updateBadges(); });

  document.addEventListener("DOMContentLoaded", function () {
    updateBadges();

    // Ключевые клики воронки. Метрика дополнительно умеет показывать обычную карту всех кликов,
    // а эти события позволяют отдельно сравнить букеты и каналы связи в отчётах по целям.
    document.addEventListener("click", function (e) {
      var a = e.target.closest && e.target.closest("a[href]");
      if (!a) return;
      var href = a.getAttribute("href") || "";
      var page = location.pathname;
      if (/^tel:/i.test(href)) {
        if (window.ArtfloraJourney) window.ArtfloraJourney("phone_click");
        window.ArtfloraGoal({ ym: "phone", params: { page: page }, fb: "Contact", fbParams: { contact_method: "phone" } });
        return;
      }
      var channel = /(?:t\.me|telegram\.me)/i.test(href) ? "telegram"
        : /^viber:/i.test(href) ? "viber"
        : /(?:wa\.me|whatsapp\.com)/i.test(href) ? "whatsapp" : "";
      if (channel) {
        if (window.ArtfloraJourney) window.ArtfloraJourney("messenger_click", { name: channel });
        window.ArtfloraGoal({ ym: "messenger", params: { channel: channel, page: page }, fb: "Contact", fbParams: { contact_method: channel } });
        return;
      }
      try {
        var to = new URL(href, location.href);
        var m = to.origin === location.origin && to.pathname.match(/^\/bouquet\/([^/]+)\/?$/);
        if (m && to.pathname !== location.pathname) {
          var card = a.closest(".pcard");
          var title = card && card.querySelector(".pcard-title");
          var img = a.querySelector("img[alt]");
          var bouquetName = title ? title.textContent.trim() : (img ? img.alt : a.textContent.trim());
          if (window.ArtfloraJourney) window.ArtfloraJourney("bouquet_click", { name: bouquetName });
          window.ArtfloraGoal({
            ym: "bouquet_click",
            params: { bouquet_slug: decodeURIComponent(m[1]), bouquet_name: bouquetName, from_page: page }
          });
        }
      } catch (err) {}
    });

    // Номер в шапке: выпадающий выбор мессенджера
    document.querySelectorAll("[data-phone-menu]").forEach(function (box) {
      var btn = box.querySelector("button");
      var pop = box.querySelector(".phone-pop");
      function set(open) { pop.hidden = !open; btn.setAttribute("aria-expanded", String(open)); }
      btn.addEventListener("click", function () { set(pop.hidden); });
      document.addEventListener("mousedown", function (e) { if (!box.contains(e.target)) set(false); });
      document.addEventListener("keydown", function (e) { if (e.key === "Escape") set(false); });
      pop.addEventListener("click", function (e) { if (e.target.closest("a")) set(false); });
    });

    // Меню на телефоне. Открыто — фокус внутри меню (Tab не уходит на страницу за ним),
    // остальная страница недоступна (inert), после закрытия фокус возвращается на кнопку меню.
    var menu = document.querySelector("[data-mmenu]");
    var opener = document.querySelector("[data-mmenu-open]");
    if (menu && opener) {
      var hiddenBehind = [];
      var setBackground = function (off) {
        hiddenBehind.forEach(function (el) { el.inert = false; el.removeAttribute("aria-hidden"); });
        hiddenBehind = [];
        if (!off) return;
        for (var node = menu; node && node !== document.body; node = node.parentElement) {
          Array.prototype.forEach.call(node.parentElement.children, function (el) {
            if (el === node || el.tagName === "SCRIPT" || el.inert) return;
            el.inert = true;
            el.setAttribute("aria-hidden", "true");
            hiddenBehind.push(el);
          });
        }
      };
      var focusables = function () {
        return Array.prototype.filter.call(
          menu.querySelectorAll("a[href], button:not([disabled]), input:not([disabled]), select, textarea, [tabindex]:not([tabindex='-1'])"),
          function (el) { return el.offsetParent !== null || el === document.activeElement; }
        );
      };
      var setMenu = function (open) {
        if (menu.hidden === !open) return;
        menu.hidden = !open;
        opener.setAttribute("aria-expanded", String(open));
        document.body.style.overflow = open ? "hidden" : "";
        setBackground(open);
        if (open) menu.querySelector("[data-mmenu-close]").focus();
        else opener.focus();
      };
      opener.setAttribute("aria-haspopup", "dialog");
      opener.addEventListener("click", function () { setMenu(true); });
      menu.querySelector("[data-mmenu-close]").addEventListener("click", function () { setMenu(false); });
      // Любая ссылка в меню закрывает его
      menu.addEventListener("click", function (e) { if (e.target.closest("a")) setMenu(false); });
      document.addEventListener("keydown", function (e) {
        if (menu.hidden) return;
        if (e.key === "Escape") { setMenu(false); return; }
        if (e.key !== "Tab") return;
        var list = focusables();
        if (!list.length) return;
        var first = list[0], last = list[list.length - 1];
        if (e.shiftKey && (document.activeElement === first || !menu.contains(document.activeElement))) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && (document.activeElement === last || !menu.contains(document.activeElement))) { e.preventDefault(); first.focus(); }
      });
    }
  });
})();
