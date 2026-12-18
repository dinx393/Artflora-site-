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
      parseMsg.textContent = r.data.unclear && r.data.unclear.length ? "Черновик заполнен. Жёлтые поля нужно уточнить." : "Черновик заполнен — проверьте все данные.";
      parseMsg.style.color = "var(--olive)";
      form.scrollIntoView({ behavior: "smooth", block: "start" });
    }).catch(function (e) { parseMsg.textContent = e.message; parseMsg.style.color = "var(--danger)"; })
      .finally(function () { parse.disabled = false; });
  });

  var file = document.getElementById("planner-photo-file");
  var value = document.getElementById("planner-photo-value");
  var preview = document.getElementById("planner-photo-preview");
  var remove = document.getElementById("planner-photo-remove");
  var msg = document.getElementById("planner-photo-msg");
  var autoNote = document.getElementById("planner-auto-photo-note");
  if (file) file.addEventListener("change", function () {
    if (!file.files || !file.files[0]) return;
    msg.textContent = "Загружаем…";
    ArtfloraAdmin.upload("/admin/planner/upload", file.files[0]).then(function (r) {
      if (!r.ok) throw new Error(r.error || "Не удалось загрузить фото");
      value.value = r.path;
      preview.innerHTML = '<a href="' + r.path + '" target="_blank"><img src="' + r.path + '" alt="Фото, что собираем"></a>';
      remove.hidden = false; msg.textContent = "Фото загружено. Нажмите «Сохранить заказ».";
      if (autoNote) autoNote.textContent = "Сейчас используется загруженный референс.";
    }).catch(function (e) { msg.textContent = e.message; msg.style.color = "var(--danger)"; });
  });
  if (remove) remove.addEventListener("click", function () {
    value.value = "";
    preview.innerHTML = "<span>Загруженное фото удалено. После сохранения будет показано фото товара, если оно есть.</span>";
    remove.hidden = true; msg.textContent = "Нажмите «Сохранить заказ».";
    if (autoNote) autoNote.textContent = "После сохранения снова будет использоваться фото товара с сайта.";
  });

  var ready = document.getElementById("planner-ready-photo");
  if (ready) {
    var readyFile = document.getElementById("planner-ready-file");
    var readyPreview = document.getElementById("planner-ready-preview");
    var readyPaste = document.getElementById("planner-ready-paste");
    var readyCopy = document.getElementById("planner-ready-copy");
    var readyDownload = document.getElementById("planner-ready-download");
    var readyRemove = document.getElementById("planner-ready-remove");
    var readyMsg = document.getElementById("planner-ready-msg");
    var readyUrl = "/admin/planner/ready-photo?type=" + encodeURIComponent(ready.dataset.type) + "&id=" + encodeURIComponent(ready.dataset.id);

    function showReady(path) {
      readyPreview.innerHTML = '<a href="' + path + '" target="_blank"><img src="' + path + '" alt="Готовый букет"></a>';
      readyCopy.hidden = false;
      readyDownload.hidden = false;
      readyDownload.href = path;
      readyRemove.hidden = false;
      ready.dataset.photo = path;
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
      if (!img || !navigator.clipboard || !window.ClipboardItem) { readyMsg.textContent = "Откройте фото и удерживайте его, чтобы скопировать."; return; }
      readyMsg.textContent = "Копируем…";
      pngBlob(img.src).then(function (blob) {
        return navigator.clipboard.write([new ClipboardItem({ "image/png": blob })]);
      }).then(function () { readyMsg.textContent = "Фото скопировано — его можно вставить в Telegram."; })
        .catch(function () { readyMsg.textContent = "Браузер не разрешил копирование. Откройте фото и удерживайте его."; });
    });
    if (readyRemove) readyRemove.addEventListener("click", function () {
      if (!confirm("Удалить фото готового букета из заказа?")) return;
      ArtfloraAdmin.post("/admin/planner/ready-photo/remove?type=" + encodeURIComponent(ready.dataset.type) + "&id=" + encodeURIComponent(ready.dataset.id), {}).then(function (r) {
        if (!r.ok) throw new Error(r.error || "Не удалось удалить фото");
        readyPreview.innerHTML = "<span>Фото ещё не добавлено</span>";
        readyCopy.hidden = true; readyDownload.hidden = true; readyDownload.href = "#"; readyRemove.hidden = true; ready.dataset.photo = "";
        readyMsg.textContent = "Фото удалено.";
      }).catch(function (e) { readyMsg.textContent = e.message; readyMsg.style.color = "var(--danger)"; });
    });
  }
})();
