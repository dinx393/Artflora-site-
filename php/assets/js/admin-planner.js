(function () {
  var form = document.getElementById("planner-order-form");
  var parse = document.getElementById("planner-parse");
  var source = document.getElementById("planner-source-text");
  var parseMsg = document.getElementById("planner-parse-msg");

  function set(name, value) {
    if (!form) return;
    var el = form.elements[name];
    if (!el) return;
    if (el.type === "checkbox") el.checked = !!value;
    else el.value = value == null ? "" : value;
    if (name === "executionDate") syncDateFromValue(el.value);
  }

  var dateValue = document.getElementById("planner-date-value");
  var dateDisplay = document.getElementById("planner-date-display");
  var datePicker = document.getElementById("planner-date-picker");
  var dateButton = document.getElementById("planner-date-button");
  function ymdToDisplay(value) {
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || "");
    return m ? m[3] + "." + m[2] + "." + m[1] : "";
  }
  function displayToYmd(value) {
    var m = /^(\d{2})\.(\d{2})\.(\d{4})$/.exec((value || "").trim());
    if (!m) return "";
    var ymd = m[3] + "-" + m[2] + "-" + m[1];
    var d = new Date(ymd + "T12:00:00");
    return !isNaN(d.getTime()) && d.getFullYear() === Number(m[3]) && d.getMonth() + 1 === Number(m[2]) && d.getDate() === Number(m[1]) ? ymd : "";
  }
  function syncDateFromValue(value) {
    if (dateValue) dateValue.value = value || "";
    if (dateDisplay) dateDisplay.value = ymdToDisplay(value);
    if (datePicker) datePicker.value = value || "";
  }
  if (dateDisplay) dateDisplay.addEventListener("input", function () {
    var digits = dateDisplay.value.replace(/\D/g, "").slice(0, 8);
    dateDisplay.value = digits.slice(0, 2) + (digits.length > 2 ? "." + digits.slice(2, 4) : "") + (digits.length > 4 ? "." + digits.slice(4) : "");
    dateValue.value = displayToYmd(dateDisplay.value);
    if (datePicker) datePicker.value = dateValue.value;
  });
  if (datePicker) datePicker.addEventListener("change", function () { syncDateFromValue(datePicker.value); });
  if (dateButton && datePicker) dateButton.addEventListener("click", function () {
    if (typeof datePicker.showPicker === "function") datePicker.showPicker(); else datePicker.click();
  });
  function clearUnclear() {
    if (!form) return;
    form.querySelectorAll(".planner-unclear").forEach(function (el) { el.classList.remove("planner-unclear"); });
  }
  function markUnclear(names) {
    (names || []).forEach(function (name) {
      var el = form.elements[name];
      var field = el && el.closest(".field");
      if (field) field.classList.add("planner-unclear");
    });
  }
  if (parse && source) parse.addEventListener("click", function () {
    var text = source.value.trim();
    if (!text) { parseMsg.textContent = "Сначала вставьте текст заказа."; parseMsg.style.color = "var(--danger)"; return; }
    parse.disabled = true; parseMsg.textContent = "Разбираем текст…"; parseMsg.style.color = "";
    ArtfloraAdmin.post("/admin/planner/parse", { text: text }).then(function (r) {
      if (!r.ok) throw new Error(r.error || "Не удалось разобрать текст");
      clearUnclear();
      Object.keys(r.data).forEach(function (key) { if (key !== "unclear") set(key, r.data[key]); });
      var sourceValue = document.getElementById("planner-source-value");
      if (sourceValue) sourceValue.value = text;
      markUnclear(r.data.unclear);
      syncDeliveryRequired();
      parseMsg.textContent = r.data.unclear && r.data.unclear.length ? "Черновик заполнен. Жёлтые поля нужно уточнить." : "Черновик заполнен — проверьте все данные.";
      parseMsg.style.color = "var(--olive)";
      form.scrollIntoView({ behavior: "smooth", block: "start" });
    }).catch(function (e) { parseMsg.textContent = e.message; parseMsg.style.color = "var(--danger)"; })
      .finally(function () { parse.disabled = false; });
  });

  var file = document.getElementById("planner-photo-file");
  var value = document.getElementById("planner-photos-value");
  var preview = document.getElementById("planner-photo-preview");
  var msg = document.getElementById("planner-photo-msg");
  var autoNote = document.getElementById("planner-auto-photo-note");
  function photoList() {
    try { var list = JSON.parse(value && value.value || "[]"); return Array.isArray(list) ? list : []; } catch (e) { return []; }
  }
  function escapeAttr(text) {
    return String(text).replace(/&/g, "&amp;").replace(/"/g, "&quot;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
  }
  function renderPhotos() {
    if (!value || !preview) return;
    var list = photoList(); value.value = JSON.stringify(list);
    if (!list.length) {
      var auto = preview.dataset.autoPhoto || "";
      preview.innerHTML = auto ? '<span class="planner-reference-photo"><a href="' + escapeAttr(auto) + '" target="_blank"><img src="' + escapeAttr(auto) + '" alt="Фото товара"></a></span>' : '<span class="planner-reference-empty">Фото не добавлено</span>';
      if (autoNote) autoNote.textContent = auto ? "Автоматически показано фото товара с сайта." : "";
      return;
    }
    preview.innerHTML = list.map(function (path, index) {
      return '<span class="planner-reference-photo"><a href="' + escapeAttr(path) + '" target="_blank"><img src="' + escapeAttr(path) + '" alt="Фото, что собираем"></a><button type="button" data-photo-index="' + index + '" aria-label="Удалить фото">×</button></span>';
    }).join("");
    if (autoNote) autoNote.textContent = "Добавлены отдельные референсы.";
  }
  if (preview) preview.addEventListener("click", function (event) {
    var button = event.target.closest("[data-photo-index]");
    if (!button || !value) return;
    var list = photoList(); list.splice(Number(button.dataset.photoIndex), 1); value.value = JSON.stringify(list); renderPhotos();
    msg.textContent = "Фото удалено. Нажмите «Сохранить заказ».";
  });
  if (file) file.addEventListener("change", function () {
    if (!file.files || !file.files.length) return;
    var files = Array.prototype.slice.call(file.files, 0, Math.max(0, 10 - photoList().length));
    if (!files.length) { msg.textContent = "Можно добавить не больше 10 фотографий."; return; }
    msg.style.color = ""; msg.textContent = "Загружаем фотографии…";
    Promise.all(files.map(function (photo) { return ArtfloraAdmin.upload("/admin/planner/upload", photo); })).then(function (results) {
      var list = photoList();
      results.forEach(function (r) { if (!r.ok) throw new Error(r.error || "Не удалось загрузить фото"); list.push(r.path); });
      value.value = JSON.stringify(list.slice(0, 10)); renderPhotos();
      msg.textContent = "Фотографии загружены. Нажмите «Сохранить заказ».";
    }).catch(function (e) { msg.textContent = e.message; msg.style.color = "var(--danger)"; });
    file.value = "";
  });

  var method = form && form.elements.deliveryMethod;
  var bouquetTotal = form && form.elements.total;
  var deliveryPrice = form && form.elements.deliveryPrice;
  var deliveryField = deliveryPrice && deliveryPrice.closest(".planner-delivery-price");
  function readKop(raw) {
    var value = raw.trim().replace(",", ".");
    if (!/^\d{1,8}(?:\.\d{1,2})?$/.test(value)) return null;
    return Math.round(Number(value) * 100);
  }

  function syncDeliveryRequired() {
    if (!deliveryPrice) return;
    var pickup = method.value === "PICKUP";
    var amount = readKop(bouquetTotal.value);
    var prepaid = form.elements.prepayment;
    var advance = prepaid.value.trim() ? readKop(prepaid.value) : 0;
    var payable = form.querySelector("[data-pickup-payable]");
    var remaining = form.querySelector("[data-remaining]");
    deliveryField.hidden = pickup;
    deliveryPrice.disabled = pickup;
    payable.closest("label").hidden = !pickup;
    form.querySelector("[data-build-label]").textContent = pickup ? "Собрать на, BYN" : "Сумма букета, BYN";
    bouquetTotal.setCustomValidity(pickup && amount === null ? "Укажите сумму сборки в рублях и копейках" : "");
    prepaid.setCustomValidity(pickup && advance === null ? "Проверьте сумму предоплаты" : "");
    var unchanged = method.value === form.dataset.originalMethod && amount === readKop(bouquetTotal.defaultValue);
    var discount = Number(form.dataset.discount);
    var price = Math.min(amount, Math.round(amount * (100 - discount) / 10000) * 100);
    if (unchanged && form.dataset.originalPayable !== "") price = Number(form.dataset.originalPayable);
    function money(kop) {
      return (kop / 100).toLocaleString("ru-RU", {maximumFractionDigits: 2});
    }
    payable.value = pickup && amount !== null ? money(price) : "";
    remaining.hidden = !pickup || amount === null || advance === null;
    var due = form.elements.paid.checked ? 0 : Math.max(0, price - advance);
    remaining.textContent = due > 0
      ? "Взять с клиента: " + money(due) + " BYN"
      : "Оплачено: " + money(Math.max(price, advance)) + " BYN · Доплата не нужна";
    if (advance > price) {
      remaining.textContent += ". Внесено на " + money(advance - price) + " BYN больше суммы со скидкой.";
    }
    remaining.classList.toggle("settled", due === 0 && advance <= price);

    var shopDelivery = form && form.dataset.shopForm === "1" && method && method.value === "DELIVERY";
    if (bouquetTotal) bouquetTotal.required = pickup || !!shopDelivery;
    var required = method && method.value === "DELIVERY" && amount !== null && amount < 17000;
    deliveryPrice.required = required;
    if (deliveryField) deliveryField.classList.toggle("is-required", required);
  }
  if (method) method.addEventListener("change", syncDeliveryRequired);
  if (bouquetTotal) bouquetTotal.addEventListener("input", syncDeliveryRequired);
  if (form) {
    form.elements.prepayment.addEventListener("input", syncDeliveryRequired);
    form.elements.paid.addEventListener("change", syncDeliveryRequired);
  }
  syncDeliveryRequired();

  var ready = document.getElementById("planner-ready-photo");
  if (ready) {
    var readyFile = document.getElementById("planner-ready-file");
    var readyPreview = document.getElementById("planner-ready-preview");
    var readyPaste = document.getElementById("planner-ready-paste");
    var readyCopy = document.getElementById("planner-ready-copy");
    var readySave = document.getElementById("planner-ready-save");
    var readyRemove = document.getElementById("planner-ready-remove");
    var readyMsg = document.getElementById("planner-ready-msg");
    var readyUrl = "/admin/planner/ready-photo?type=" + encodeURIComponent(ready.dataset.type) + "&id=" + encodeURIComponent(ready.dataset.id);
    var readyShareFile = null;

    function prepareReadyFile(path) {
      readyShareFile = null;
      if (!path) return Promise.resolve(null);
      return fetch(path, { credentials: "same-origin" }).then(function (response) {
        if (!response.ok) throw new Error("Не удалось открыть фото");
        return response.blob();
      }).then(function (blob) {
        var extension = blob.type === "image/png" ? ".png" : blob.type === "image/webp" ? ".webp" : ".jpg";
        var baseName = (readySave && readySave.dataset.filename || "готовый-букет.jpg").replace(/\.[^.]+$/, "");
        readyShareFile = new File([blob], baseName + extension, { type: blob.type || "image/jpeg" });
        return readyShareFile;
      }).catch(function () { readyShareFile = null; return null; });
    }

    function shareReadyPhoto() {
      var img = readyPreview.querySelector("img");
      if (!img) { readyMsg.textContent = "Сначала добавьте фото готового букета."; return Promise.resolve(); }
      var prepared = readyShareFile ? Promise.resolve(readyShareFile) : prepareReadyFile(img.src);
      readyMsg.textContent = "Подготавливаем фото…";
      return prepared.then(function (file) {
        if (!file) throw new Error("Не удалось подготовить фото");
        if (navigator.share && (!navigator.canShare || navigator.canShare({ files: [file] }))) {
          readyMsg.textContent = "Выберите «Сохранить изображение» или приложение для отправки.";
          return navigator.share({ files: [file], title: "Фото готового букета" });
        }
        var link = document.createElement("a");
        link.href = URL.createObjectURL(file); link.download = file.name; document.body.appendChild(link); link.click(); link.remove();
        setTimeout(function () { URL.revokeObjectURL(link.href); }, 1000);
        readyMsg.textContent = "Фото сохранено в загрузки браузера.";
      });
    }

    function showReady(path) {
      readyPreview.innerHTML = '<a href="' + path + '" target="_blank"><img src="' + path + '" alt="Готовый букет"></a>';
      readyCopy.hidden = false;
      readySave.hidden = false;
      readyRemove.hidden = false;
      ready.dataset.photo = path;
      prepareReadyFile(path);
    }
    function uploadReady(photo) {
      if (!photo || !/^image\//.test(photo.type || "")) { readyMsg.textContent = "В буфере нет фотографии."; return; }
      var fileName = photo.name || "photo-from-clipboard.png";
      var upload = photo.name ? photo : new File([photo], fileName, { type: photo.type || "image/png" });
      readyMsg.style.color = "";
      readyMsg.textContent = "Загружаем…";
      ArtfloraAdmin.upload(readyUrl, upload).then(function (r) {
        if (!r.ok) throw new Error(r.error || "Не удалось загрузить фото");
        showReady(r.path);
        readyMsg.textContent = "Фото готового букета сохранено.";
      }).catch(function (e) { readyMsg.textContent = e.message; readyMsg.style.color = "var(--danger)"; });
    }
    if (readyFile) readyFile.addEventListener("change", function () {
      if (readyFile.files && readyFile.files[0]) uploadReady(readyFile.files[0]);
      readyFile.value = "";
    });
    document.addEventListener("paste", function (e) {
      var items = e.clipboardData && e.clipboardData.items;
      if (!items) return;
      for (var i = 0; i < items.length; i++) if (items[i].type.indexOf("image/") === 0) {
        e.preventDefault(); uploadReady(items[i].getAsFile()); return;
      }
    });
    if (readyPaste) readyPaste.addEventListener("click", function () {
      if (!navigator.clipboard || !navigator.clipboard.read) {
        readyMsg.textContent = "Нажмите Ctrl+V или ⌘V, чтобы вставить скопированное фото.";
        return;
      }
      readyMsg.textContent = "Читаем фото из буфера…";
      navigator.clipboard.read().then(function (items) {
        for (var i = 0; i < items.length; i++) for (var j = 0; j < items[i].types.length; j++) {
          if (items[i].types[j].indexOf("image/") === 0) return items[i].getType(items[i].types[j]).then(uploadReady);
        }
        readyMsg.textContent = "В буфере нет фотографии.";
      }).catch(function () { readyMsg.textContent = "Браузер не разрешил чтение. Нажмите Ctrl+V или ⌘V."; });
    });
    function pngBlob(url) {
      return fetch(url).then(function (r) { return r.blob(); }).then(function (blob) {
        if (blob.type === "image/png") return blob;
        return new Promise(function (resolve, reject) {
          var src = URL.createObjectURL(blob), img = new Image();
          img.onload = function () {
            var canvas = document.createElement("canvas");
            canvas.width = img.naturalWidth; canvas.height = img.naturalHeight;
            canvas.getContext("2d").drawImage(img, 0, 0);
            URL.revokeObjectURL(src);
            canvas.toBlob(function (out) { out ? resolve(out) : reject(new Error("Не удалось скопировать фото")); }, "image/png");
          };
          img.onerror = function () { URL.revokeObjectURL(src); reject(new Error("Не удалось открыть фото")); };
          img.src = src;
        });
      });
    }
    if (readyCopy) readyCopy.addEventListener("click", function () {
      var img = readyPreview.querySelector("img");
      if (!img) return;
      if (/iPhone|iPad|iPod/i.test(navigator.userAgent) && navigator.share) {
        shareReadyPhoto().catch(function (e) { if (e.name !== "AbortError") readyMsg.textContent = e.message; });
        return;
      }
      if (!navigator.clipboard || !window.ClipboardItem) {
        shareReadyPhoto().catch(function (e) { if (e.name !== "AbortError") readyMsg.textContent = e.message; });
        return;
      }
      readyMsg.textContent = "Копируем…";
      pngBlob(img.src).then(function (blob) {
        return navigator.clipboard.write([new ClipboardItem({ "image/png": blob })]);
      }).then(function () { readyMsg.textContent = "Фото скопировано — его можно вставить в Telegram."; })
        .catch(function () {
          readyMsg.textContent = "Этот браузер не копирует фотографии — открываем системное меню.";
          return shareReadyPhoto().catch(function (e) { if (e.name !== "AbortError") readyMsg.textContent = e.message; });
        });
    });
    if (readySave) readySave.addEventListener("click", function () {
      shareReadyPhoto().catch(function (e) { if (e.name !== "AbortError") { readyMsg.textContent = e.message; readyMsg.style.color = "var(--danger)"; } });
    });
    if (readyRemove) readyRemove.addEventListener("click", function () {
      if (!confirm("Удалить фото готового букета из заказа?")) return;
      ArtfloraAdmin.post("/admin/planner/ready-photo/remove?type=" + encodeURIComponent(ready.dataset.type) + "&id=" + encodeURIComponent(ready.dataset.id), {}).then(function (r) {
        if (!r.ok) throw new Error(r.error || "Не удалось удалить фото");
        readyPreview.innerHTML = "<span>Фото ещё не добавлено</span>";
        readyCopy.hidden = true; readySave.hidden = true; readyRemove.hidden = true; ready.dataset.photo = ""; readyShareFile = null;
        readyMsg.textContent = "Фото удалено.";
      }).catch(function (e) { readyMsg.textContent = e.message; readyMsg.style.color = "var(--danger)"; });
    });
    var initialReadyImage = readyPreview.querySelector("img");
    if (initialReadyImage) prepareReadyFile(initialReadyImage.src);
  }
})();
