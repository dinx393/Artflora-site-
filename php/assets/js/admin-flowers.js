// Справочник цветов = src/app/admin/(panel)/flowers/FlowersEditor.tsx
// Цены, наличие, замены, порядок перетаскиванием и блок «Что изменится на сайте».
(function () {
  var U = window.AdminUI;
  var esc = U.esc;
  var data = U.json("admin-data");
  var stamp = data.stamp; // отпечаток данных: сервер не даст молча затереть правки с другого устройства
  var bouquets = data.bouquets;
  var initial = data.initial;
  var shops = data.shops || [];
  function shopLabel(code) {
    return (shops.filter(function (x) { return x.code === code; })[0] || {}).label || "";
  }

  function toRow(f) {
    return {
      id: f.id,
      key: String(f.id),
      name: f.name,
      kind: f.kind,
      unit: f.unit,
      priceText: U.kopToInput(f.priceKop),
      prevPriceKop: f.prevPriceKop,
      inStock: f.inStock,
      inFilter: f.inFilter,
      onlyShop: f.onlyShop || "",
      substitutes: f.substitutes.slice(),
      isNew: !!f.isNew,
    };
  }

  var state = { rows: initial.map(toRow), filter: "all", query: "", msg: null, pending: false, dragKey: null };

  // --- расчёт как в src/lib/pricing.ts (размер «на фото» здесь не учитываем, как и в Node-версии) ---
  var SIZE_ORDER = ["XS", "S", "M", "L", "XL", "XXL"];
  function replacementFor(f) {
    if (f.inStock) return false;
    for (var i = 0; i < f.substitutes.length; i++) if (f.substitutes[i].inStock) return f.substitutes[i].name;
    return null;
  }
  function missingFlowers(s) {
    return s.items.filter(function (i) { return replacementFor(i.flower) === null; }).map(function (i) { return i.flower.name; });
  }
  function availableSizes(b) {
    return b.sizes
      .filter(function (s) { return s.items.length > 0 && missingFlowers(s).length === 0; })
      .sort(function (a, c) { return SIZE_ORDER.indexOf(a.code) - SIZE_ORDER.indexOf(c.code); });
  }
  // Где можно собрать размер (как Pricing::itemShops / sizeShops): null — везде, [] — нигде
  function itemShops(f) {
    var opts = [];
    if (f.inStock) opts.push(f.onlyShop || "");
    f.substitutes.forEach(function (x) { if (x.inStock) opts.push(x.onlyShop || ""); });
    if (!opts.length) return [];
    if (opts.indexOf("") >= 0) return null;
    return opts.filter(function (x, i) { return opts.indexOf(x) === i; });
  }
  function sizeOnly(s) {
    var set = null;
    s.items.forEach(function (i) {
      var x = itemShops(i.flower);
      if (x !== null) set = set === null ? x : set.filter(function (c) { return x.indexOf(c) >= 0; });
    });
    if (set === null || set.length === shops.length) return "";
    return set.length === 1 ? set[0] : "";
  }
  function sizePriceKop(s) {
    return U.bouquetPriceKop(
      s.items.reduce(function (sum, i) { return sum + Math.round(i.flower.priceKop * i.qty); }, 0) + s.packagingKop,
      data.roundBouquetPrices
    );
  }
  function visibility(b) {
    if (!b.enabled) return { visible: false, reason: "disabled" };
    if (availableSizes(b).length) return { visible: true };
    var missing = [];
    b.sizes.forEach(function (s) {
      missingFlowers(s).forEach(function (m) { if (missing.indexOf(m) < 0) missing.push(m); });
    });
    return { visible: false, reason: "no-flowers", missing: missing };
  }
  function defaultSize(b) {
    var av = availableSizes(b);
    return av.filter(function (s) { return s.code === "M"; })[0] || av[0] || null;
  }
  function toPriced(b, flowers) {
    return {
      enabled: b.enabled,
      onlyShop: b.onlyShop || "",
      sizes: b.sizes.map(function (s) {
        return {
          code: s.code,
          packagingKop: s.packagingKop,
          items: s.items.map(function (i) {
            var f = flowers[i.flowerId] || { name: "?", priceKop: 0, inStock: false, substitutes: [] };
            // замены — свои в каждом букете (задаются в карточке букета)
            var subs = [];
            ((b.swaps || {})[i.flowerId] || []).forEach(function (id) { if (flowers[id]) subs.push({ name: flowers[id].name, inStock: flowers[id].inStock, onlyShop: flowers[id].onlyShop }); });
            // свадебные — по предзаказу: цветы закажут отдельно, «нет в наличии» их не скрывает
            return { qty: i.qty, flower: { name: f.name, priceKop: f.priceKop, inStock: b.preorder ? true : f.inStock, onlyShop: f.onlyShop, substitutes: subs } };
          }),
        };
      }),
    };
  }
  // какие цветы букета сейчас заменяем: «эустома → альстромерия»
  function swapList(b) {
    var out = [];
    availableSizes(b).forEach(function (s) {
      s.items.forEach(function (i) {
        var to = replacementFor(i.flower);
        var t = i.flower.name.toLowerCase() + " → " + (to || "").toLowerCase();
        if (to && out.indexOf(t) < 0) out.push(t);
      });
    });
    return out;
  }
  function summary(b) {
    var s = defaultSize(b);
    var vis = visibility(b);
    return { vis: vis, price: s ? sizePriceKop(s) : null, swaps: vis.visible ? swapList(b) : [], only: vis.visible && s && !b.onlyShop ? sizeOnly(s) : "" };
  }

  var before = {};
  function setBefore(list) {
    before = {};
    list.forEach(function (f) { before[f.id] = { name: f.name, priceKop: f.priceKop, inStock: f.inStock, onlyShop: f.onlyShop || "", substitutes: f.substitutes }; });
  }
  setBefore(initial);

  var usage = {};
  bouquets.forEach(function (b) {
    var seen = {};
    b.sizes.forEach(function (s) { s.items.forEach(function (i) { seen[i.flowerId] = true; }); });
    Object.keys(seen).forEach(function (id) { usage[id] = (usage[id] || 0) + 1; });
  });

  function patch(key, p) {
    state.rows = state.rows.map(function (r) { return r.key === key ? Object.assign({}, r, p) : r; });
    ui.render();
  }
  function bump(key, delta) {
    state.rows = state.rows.map(function (r) {
      if (r.key !== key) return r;
      var k = Math.max(0, (U.parseByn(r.priceText) || 0) + delta);
      return Object.assign({}, r, { priceText: U.kopToInput(k) });
    });
    ui.render();
  }

  function save() {
    var bad = state.rows.filter(function (r) { return U.parseByn(r.priceText) === null || !r.name.trim(); })[0];
    if (bad) {
      state.msg = { ok: false, text: "Проверьте цену или название: " + (bad.name || "новый цветок") };
      return ui.render();
    }
    state.pending = true;
    ui.render();
    var body = state.rows.map(function (x) {
      return { id: x.id, name: x.name, kind: x.kind, unit: x.unit, priceKop: U.parseByn(x.priceText), inStock: x.inStock, inFilter: x.inFilter, onlyShop: x.onlyShop, substitutes: x.substitutes };
    });
    U.post("/admin/flowers/save", { rows: body, stamp: stamp }).then(function (r) {
      state.pending = false;
      state.msg = r.ok ? { ok: true, text: "Сохранено, цены на сайте обновлены" } : { ok: false, text: r.error || "Ошибка" };
      if (r.ok) stamp = r.stamp;
      if (r.ok && r.flowers) {
        // новые цветки получили номера в базе — без этого следующее сохранение создавало бы их второй раз
        state.rows = r.flowers.map(toRow);
        setBefore(r.flowers);
      }
      ui.render();
    });
  }

  function remove(r) {
    if (!r.id) {
      state.rows = state.rows.filter(function (x) { return x.key !== r.key; });
      return ui.render();
    }
    U.post("/admin/flowers/delete", { id: r.id, stamp: stamp }).then(function (res) {
      if (res.ok && res.stamp) stamp = res.stamp;
      if (res.ok) state.rows = state.rows.filter(function (x) { return x.key !== r.key; });
      else state.msg = { ok: false, text: res.error === U.OFFLINE ? "Не удалось удалить: нет связи с сервером" : res.error || "Ошибка" };
      ui.render();
    });
  }

  function shown() {
    // поиск по названию (просьба владельца 2026-11-15): «ё» = «е», регистр не важен; новый пустой цветок виден всегда
    var q = norm(state.query);
    return state.rows.filter(function (r) {
      return (state.filter === "all" || r.kind === state.filter) && (!q || !r.name.trim() || norm(r.name).indexOf(q) >= 0);
    });
  }
  function norm(t) {
    return String(t || "").toLowerCase().replace(/ё/g, "е").replace(/\s+/g, " ").trim();
  }

  // тянем вниз — ставим после цели, вверх — перед ней
  function moveBefore(from, to) {
    if (from === to) return false;
    var rs = state.rows;
    var fromIdx = rs.findIndex(function (r) { return r.key === from; });
    var toIdx = rs.findIndex(function (r) { return r.key === to; });
    var item = rs[fromIdx];
    var rest = rs.filter(function (r) { return r.key !== from; });
    var at = rest.findIndex(function (r) { return r.key === to; });
    rest.splice(fromIdx < toIdx ? at + 1 : at, 0, item);
    state.rows = rest;
    return true;
  }
  function step(key, dir) {
    var list = shown();
    var i = list.findIndex(function (r) { return r.key === key; });
    var other = list[i + dir];
    if (other && moveBefore(key, other.key)) ui.render();
  }

  function plural(n) {
    return n === 1 ? "букет" : n < 5 ? "букета" : "букетов";
  }

  function view(on) {
    var after = {};
    state.rows.forEach(function (r) {
      if (r.id) after[r.id] = { name: r.name, priceKop: U.parseByn(r.priceText) || 0, inStock: r.inStock, onlyShop: r.onlyShop, substitutes: r.substitutes };
    });
    var changes = bouquets
      .map(function (b) { return { b: b, was: summary(toPriced(b, before)), now: summary(toPriced(b, after)) }; })
      .filter(function (c) {
        return c.was.price !== c.now.price || c.was.vis.visible !== c.now.vis.visible || (!c.now.vis.visible && c.now.vis.reason === "no-flowers") || c.now.swaps.length > 0 || c.was.only !== c.now.only;
      });
    var real = changes.filter(function (c) {
      return c.was.price !== c.now.price || c.was.vis.visible !== c.now.vis.visible || c.was.swaps.join("|") !== c.now.swaps.join("|") || c.was.only !== c.now.only;
    });

    var h = "";
    h += '<div class="row between"><div class="stack" style="gap: 4px"><h1>Цветы</h1>';
    h += '<span class="muted">Розничная цена за штуку или ветку. Меняете цену здесь, и все букеты с этим цветком пересчитаются сами.</span>';
    h += '<span class="small muted">Порядок меняется перетаскиванием за ⠿ (или стрелками ▲▼), потом «Сохранить». Новый цветок первую неделю стоит вверху с пометкой «новый», потом сам уходит в конец списка (в фильтре на сайте новые и так в конце). «В фильтре» — цветок виден в фильтре «Цветок» в каталоге (только основные, акцентные цветы). «Обычно меняем на» — подсказка: в карточке букета такая замена добавляется одним нажатием, а работает только та, что указана в самом букете.</span></div>';
    h += '<button type="button" class="btn"' + on("click", function () {
      // новый цветок — сразу вверху списка, чтобы не листать; поле названия получает фокус
      var key = "new-" + Date.now();
      state.rows.unshift({ key: key, name: "", kind: state.filter === "all" ? "FLOWER" : state.filter, unit: "STEM", priceText: "0,00", prevPriceKop: null, inStock: true, inFilter: false, onlyShop: "", substitutes: [], isNew: true });
      state.query = "";
      ui.render();
      var input = document.querySelector('[data-k="name-' + key + '"]');
      if (input) input.focus();
    }) + ">+ Добавить цветок</button></div>";

    h += '<div class="tabs">';
    [["all", "Все"], ["FLOWER", "Цветы"], ["GREEN", "Зелень"], ["DECOR", "Декор"]].forEach(function (t) {
      h += '<button type="button" class="chip ' + (state.filter === t[0] ? "on" : "") + '"' + on("click", function () { state.filter = t[0]; ui.render(); }) + ">" + t[1] + "</button>";
    });
    h += "</div>";
    h += '<label class="field" style="max-width: 420px"><span>Поиск</span><input class="input" type="search" data-k="flower-search" value="' + esc(state.query) +
      '" placeholder="Начните писать: роза, эвкалипт…"' +
      on("input", function (e) { state.query = e.target.value; ui.render(); }) +
      on("keydown", function (e) { if (e.key === "Escape") { state.query = ""; ui.render(); } }) + "></label>";
    if (state.query.trim() && !shown().length) h += '<p class="muted">Ничего не нашлось по «' + esc(state.query.trim()) + '».</p>';

    h += '<div class="admin-grid"><div class="table-wrap"><table class="table"><thead><tr><th aria-label="Порядок"></th><th>Цветок</th><th>Цена, BYN</th><th>Было</th><th>Наличие</th><th title="Показывать в фильтре «Цветок» в каталоге">В фильтре</th><th>Букетов</th><th></th></tr></thead><tbody>';
    shown().forEach(function (r) {
      var k = r.key;
      h += '<tr data-row="' + esc(k) + '" class="' + (r.inStock ? "" : "off") + (state.dragKey === k ? " dragging" : "") + '"' +
        on("dragover", function (e) {
          if (!state.dragKey) return;
          e.preventDefault();
          // строки переставляем прямо на странице: перетаскиваемая строка должна остаться той же, иначе браузер прервёт перетаскивание
          if (state.dragKey !== k && moveBefore(state.dragKey, k)) {
            var rows = document.querySelectorAll("#admin-app tr[data-row]");
            var map = {};
            rows.forEach(function (tr) { map[tr.getAttribute("data-row")] = tr; });
            var body = rows[0].parentNode;
            shown().forEach(function (x) { if (map[x.key]) body.appendChild(map[x.key]); });
          }
        }) +
        on("drop", function (e) { e.preventDefault(); }) + ">";
      h += '<td class="drag-cell"><span class="drag-handle" draggable="true" title="Перетащите, чтобы поменять порядок"' +
        on("dragstart", function (e, el) {
          state.dragKey = k;
          e.dataTransfer.effectAllowed = "move";
          e.dataTransfer.setData("text/plain", k);
          var tr = el.closest("tr");
          if (tr) {
            e.dataTransfer.setDragImage(tr, 20, 20);
            tr.classList.add("dragging");
          }
        }) +
        on("dragend", function () { state.dragKey = null; ui.render(); }) + ">⠿</span>";
      h += '<span class="drag-steps"><button type="button" aria-label="Выше"' + on("click", function () { step(k, -1); }) + '>▲</button><button type="button" aria-label="Ниже"' + on("click", function () { step(k, 1); }) + ">▼</button></span></td>";

      h += '<td><input class="input" style="padding: 8px 10px; font-weight: 700" data-k="name-' + esc(k) + '" value="' + esc(r.name) + '" placeholder="Название"' +
        on("input", function (e) { patch(k, { name: e.target.value }); }) + ">";
      h += '<div class="row small muted" style="gap: 6px; margin-top: 4px">' + (r.isNew ? '<span class="pill" title="Добавлен на этой неделе: стоит вверху списка, потом уйдёт в конец">новый</span> ' : "") + '<select style="border: 0; background: none"' + on("change", function (e) { patch(k, { kind: e.target.value }); }) + ">" +
        '<option value="FLOWER"' + U.attr("selected", r.kind === "FLOWER") + ">Цветы</option><option value=\"GREEN\"" + U.attr("selected", r.kind === "GREEN") + ">Зелень</option><option value=\"DECOR\"" + U.attr("selected", r.kind === "DECOR") + ">Декор</option></select> · " +
        '<select style="border: 0; background: none"' + on("change", function (e) { patch(k, { unit: e.target.value }); }) + ">" +
        '<option value="STEM"' + U.attr("selected", r.unit === "STEM") + ">за ветку</option><option value=\"PIECE\"" + U.attr("selected", r.unit === "PIECE") + ">за штуку</option></select>" +
        // Цветок остался только в одном филиале (решение владельца 2026-11-15): букеты с ним без замены — только оттуда
        (shops.length > 1 ? " · " + '<select style="border: 0; background: none' + (r.onlyShop ? "; color: var(--cherry); font-weight: 800" : "") + '" title="Где есть этот цветок. «Только из …» — букеты с ним, где нет замены, на сайте можно заказать только из этого филиала"' +
          on("change", function (e) { patch(k, { onlyShop: e.target.value }); }) + ">" +
          '<option value=""' + U.attr("selected", !r.onlyShop) + ">есть везде</option>" +
          shops.map(function (x) { return '<option value="' + esc(x.code) + '"' + U.attr("selected", r.onlyShop === x.code) + ">📍 " + esc(x.label.replace("Только", "только")) + "</option>"; }).join("") +
          "</select>" : "") + "</div>";
      h += '<div class="subs small" title="Подсказка: в карточке букета эти замены добавляются одним нажатием. Сама замена задаётся в каждом букете"><span class="muted">Обычно меняем на:</span>';
      r.substitutes.forEach(function (id) {
        var x = state.rows.filter(function (y) { return y.id === id; })[0];
        if (!x) return;
        h += '<span class="sub-chip ' + (x.inStock ? "" : "off") + '" title="' + (x.inStock ? "" : "Этой замены сейчас тоже нет") + '">' + esc(x.name) +
          '<button type="button" aria-label="Убрать замену ' + esc(x.name) + '"' +
          on("click", function () { patch(k, { substitutes: r.substitutes.filter(function (s) { return s !== id; }) }); }) + ">×</button></span>";
      });
      h += '<select aria-label="Добавить замену для ' + esc(r.name) + '"' +
        on("change", function (e) { if (e.target.value) patch(k, { substitutes: r.substitutes.concat([Number(e.target.value)]) }); }) + ">";
      h += '<option value="">' + (r.substitutes.length ? "+ ещё" : "+ указать") + "</option>";
      state.rows.forEach(function (y) {
        if (y.id && y.key !== k && r.substitutes.indexOf(y.id) < 0) h += '<option value="' + y.id + '">' + esc(y.name) + "</option>";
      });
      h += "</select></div></td>";

      h += '<td><div class="qty"><button type="button"' + on("click", function () { bump(k, -50); }) + ">−</button>" +
        '<input class="num" style="border: 0; width: 70px; text-align: center" data-k="price-' + esc(k) + '" value="' + esc(r.priceText) + '" inputmode="decimal"' +
        on("input", function (e) { patch(k, { priceText: e.target.value }); }) + ">" +
        '<button type="button"' + on("click", function () { bump(k, 50); }) + ">+</button></div></td>";
      h += '<td class="small muted">' + (r.prevPriceKop !== null ? U.kopToInput(r.prevPriceKop) : "—") + "</td>";
      h += '<td><button type="button" class="chip ' + (r.inStock ? "on" : "") + '" style="min-height: 34px; padding: 4px 12px"' +
        on("click", function () { patch(k, { inStock: !r.inStock }); }) + ">" + (r.inStock ? "Есть" : "Нет") + "</button></td>";
      // фильтр «Цветок» в каталоге: только основные цветы, зелени и декора там нет
      h += r.kind === "FLOWER"
        ? '<td><button type="button" class="chip ' + (r.inFilter ? "on" : "") + '" style="min-height: 34px; padding: 4px 12px" title="Показывать в фильтре «Цветок» в каталоге"' +
          on("click", function () { patch(k, { inFilter: !r.inFilter }); }) + ">" + (r.inFilter ? "Да" : "Нет") + "</button></td>"
        : '<td class="small muted">—</td>';
      h += "<td>" + (r.id ? usage[r.id] || 0 : 0) + "</td>";
      h += '<td><button type="button" class="btn-ghost" aria-label="Удалить цветок"' + on("click", function () { remove(r); }) + ">×</button></td>";
      h += "</tr>";
    });
    h += "</tbody></table></div>";

    h += '<div class="card stack" style="gap: 10px; position: sticky; top: 16px"><span class="label" style="font-size: 18px">Что изменится на сайте</span>';
    h += real.length === 0
      ? '<span class="small muted">Пока ничего. Поменяйте цену или наличие слева.</span>'
      : '<span class="small muted">После сохранения изменится ' + real.length + " " + plural(real.length) + ".</span>";
    changes.forEach(function (c) {
      var was = c.was;
      var now = c.now;
      h += '<div class="sum-row small" style="align-items: baseline"><span style="font-weight: 700">' + esc(c.b.name) + "</span>";
      if (!now.vis.visible && now.vis.reason === "no-flowers") {
        h += '<span class="pill warn">' + (was.vis.visible ? "Скроется" : "Скрыт") + ": нет " + esc(now.vis.missing.join(", ").toLowerCase()) + "</span>";
      } else if (!was.vis.visible && now.vis.visible) {
        h += '<span class="pill ok">Вернётся на сайт</span>';
      } else if (was.price === now.price && was.only !== now.only) {
        h += now.only ? '<span class="pill onlyshop">📍 Станет: ' + esc(shopLabel(now.only).replace("Только", "только")) + "</span>" : '<span class="pill ok">Снова из любого филиала</span>';
      } else if (was.price === now.price && now.swaps.length) {
        h += '<span class="pill swap">🔁 Будет замена: ' + esc(now.swaps.join(", ")) + "</span>";
      } else {
        h += "<span>" + (was.price !== null ? U.formatByn(was.price) : "—") + " → <b>" + (now.price !== null ? U.formatByn(now.price) : "—") + "</b> ";
        if (was.price !== null && now.price !== null) {
          h += '<span style="color: ' + (now.price > was.price ? "var(--danger)" : "var(--olive)") + '">' + (now.price > was.price ? "+" : "−") +
            U.formatByn(Math.abs(now.price - was.price)).replace(" BYN", "") + "</span>";
        }
        h += "</span>";
      }
      h += "</div>";
    });
    h += U.msgHtml(state.msg);
    h += '<button type="button" class="btn btn-lg"' + U.attr("disabled", state.pending) + on("click", save) + ">" + (state.pending ? "Сохраняем…" : "Сохранить и обновить сайт") + "</button>";
    h += '<span class="small muted">Цена букета = цветы по цене из этой таблицы × количество + упаковка. Закрыли цветок: букеты, где для него указана замена (в карточке букета, «🔁 Замены в этом букете»), остаются на сайте по прежней цене с пометкой «будет замена»; остальные, и монобукеты, скрываются и вернутся сами, когда цветок появится.</span>';
    h += "</div></div>";
    return h;
  }

  var ui = U.mount(document.getElementById("admin-app"), view);
})();
