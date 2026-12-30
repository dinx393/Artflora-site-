(function () {
  document.querySelectorAll(".planner-quick").forEach(function (form) {
    var select = form.elements.status;
    var message = form.querySelector("[role=status]");
    var row = form.closest("[data-queue]");
    var scope = row || form.closest(".planner-head").parentElement;
    function save(event) {
      event.preventDefault();
      var previous = form.dataset.previous;
      var status = select.value;
      if (status === previous || select.disabled) return;
      if ((status === "CANCELLED" || status === "DONE") &&
          !confirm(select.getAttribute("aria-label") + " — " + select.selectedOptions[0].textContent + "?")) {
        select.value = previous;
        return;
      }
      var body = new FormData(form);
      body.set("quick", "1");
      body.set("previous", previous);
      select.disabled = true;
      message.textContent = "Сохраняем…";
      fetch(form.action, { method: "POST", body: body, credentials: "same-origin" })
        .then(function (response) { return response.json(); })
        .then(function (result) {
          if (!result.ok || result.status !== status) throw new Error(result.error || "Обновите список");
          form.dataset.previous = status;
          var payment = scope.querySelector("[data-payment]");
          if (payment) payment.outerHTML = result.payment;
          message.textContent = "✓ Сохранено";
          if (!row) {
            if (body.get("type") === "SITE" && status === "DONE") {
              var paid = scope.querySelector("#planner-order-form [name=paid]");
              if (paid) {
                paid.checked = true;
                paid.dispatchEvent(new Event("change"));
              }
            }
            return;
          }
          row.classList.remove("status-" + previous);
          row.classList.add("status-" + status);
          row.dataset.queue = result.sortKey;
          if (new URLSearchParams(location.search).get("status") ||
              (row.matches("article") && (previous === "CANCELLED" || status === "CANCELLED"))) {
            location.reload();
            return;
          }
          var list = row.parentElement;
          var next = Array.from(list.children).find(function (item) {
            return item !== row && item.dataset.queue && item.dataset.queue > result.sortKey;
          });
          if (next !== row.nextElementSibling && (next || row.nextElementSibling)) list.insertBefore(row, next || null);
        })
        .catch(function (error) {
          select.value = previous;
          message.textContent = error.message.indexOf("Статус") === 0 ? error.message : "Проверьте статус, обновив страницу";
        })
        .finally(function () { select.disabled = false; });
    }
    form.addEventListener("submit", save);
    select.addEventListener("change", save);
  });
})();
