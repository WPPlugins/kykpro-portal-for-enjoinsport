/* Local presentation and load status for the hosted partner widgets. */
(function () {
  const config = window.kykproPortal;
  if (!config) return;
  const enqueue = (window.Enjoinsport =
    window.Enjoinsport ||
    function () {
      (window.Enjoinsport.q = window.Enjoinsport.q || []).push(arguments);
    });
  (function (config) {
    var status = document.getElementById("ejs-sdk-status"),
      widget = document.querySelector(
        "enj-register, enj-login, enj-password-reset, enj-reset-password, enj-user",
      );
    if (!config || !status || !widget) return;
    var shell = status.parentNode,
      title = status.querySelector("[data-ejs-loading-title]"),
      detail = status.querySelector("[data-ejs-loading-detail]"),
      spinner = status.querySelector("[data-ejs-loading-spinner]"),
      retry = status.querySelector("[data-ejs-loading-retry]");
    var now = function () {
        return window.performance &&
          typeof window.performance.now === "function"
          ? Math.round(window.performance.now())
          : Date.now() - fallbackStart;
      },
      fallbackStart = Date.now(),
      start = now(),
      mounted = false,
      finished = false,
      slow = false,
      errorSent = false;
    var bytes = new Uint8Array(16),
      id = "";
    if (window.crypto && window.crypto.getRandomValues) {
      window.crypto.getRandomValues(bytes);
    } else {
      for (var j = 0; j < bytes.length; j++)
        bytes[j] = Math.floor(Math.random() * 256);
    }
    for (var i = 0; i < bytes.length; i++)
      id += ("0" + bytes[i].toString(16)).slice(-2);
    function report(state) {
      var page = Math.min(600000, Math.max(0, now())),
        sdk = Math.min(page, Math.max(0, page - start));
      if (state === "waiting" && page < 5000) return;
      try {
        var data = new URLSearchParams({
          action: "kykpro_ejs_sdk_load_log",
          nonce: config.nonce,
          id: id,
          view: config.view,
          state: state,
          page_ms: String(page),
          sdk_ms: String(sdk),
        });
        if (navigator.sendBeacon && navigator.sendBeacon(config.url, data))
          return;
        window
          .fetch(config.url, {
            method: "POST",
            body: data,
            credentials: "same-origin",
            keepalive: true,
          })
          .catch(function () {});
      } catch (e) {}
    }
    var observer = new MutationObserver(check);
    function check() {
      if (
        !window.customElements ||
        !customElements.get(widget.localName) ||
        widget.hasAttribute("data-enj-pending")
      )
        return;
      var ready = widget.querySelector(
        "form, [role=status], [role=alert], .enj_ui-lead-form:not(.enj-loading)",
      );
      if (!ready) return;
      if (!mounted) {
        mounted = true;
        status.hidden = true;
        shell.removeAttribute("data-ejs-loading");
      }
      if (
        widget.getAttribute("aria-busy") === "true" ||
        widget.querySelector(".enj-loading, [aria-busy=true]")
      )
        return;
      if (!finished) {
        finished = true;
        if (slow || errorSent || widget.querySelector("[role=alert]"))
          report(widget.querySelector("[role=alert]") ? "error" : "loaded");
        observer.disconnect();
      }
    }
    function fail() {
      if (!mounted) {
        status.hidden = false;
        title.textContent = "Не удалось загрузить данные";
        detail.textContent = "Проверьте подключение и попробуйте ещё раз.";
        spinner.hidden = true;
        retry.hidden = false;
        if (!errorSent) {
          errorSent = true;
          report("error");
        }
      }
    }
    retry.addEventListener("click", function () {
      window.location.reload();
    });
    observer.observe(widget, {
      childList: true,
      subtree: true,
      attributes: true,
    });
    Enjoinsport("on", "sdk:error", fail);
    window.setTimeout(
      function () {
        if (!finished) {
          slow = true;
          report("waiting");
        }
      },
      Math.max(0, 5000 - start),
    );
    window.setTimeout(function () {
      check();
      fail();
    }, 15000);
    check();
  })(config.monitor);
  (function () {
    var widget = document.querySelector(
      "enj-register, enj-login, enj-password-reset, enj-reset-password, enj-user",
    );
    if (!widget) return;
    var labels = {
      "вход в enjoinsport": "Вход",
      "войдите в аккаунт enjoinsport, чтобы увидеть свои данные.":
        "Войдите, чтобы увидеть свои данные.",
      "вы уже авторизованы в аккаунте enjoinsport.":
        "Вы уже вошли в личный кабинет.",
      "вы вошли в аккаунт enjoinsport.": "Вы вошли в личный кабинет.",
      "вход в этот аккаунт ограничен. обратитесь в поддержку enjoinsport.":
        "Вход в этот аккаунт ограничен. Обратитесь в поддержку сайта.",
    };
    function update() {
      var walker = document.createTreeWalker(widget, NodeFilter.SHOW_TEXT),
        node;
      while ((node = walker.nextNode())) {
        var parent = node.parentElement;
        if (
          !parent ||
          parent.closest(
            "a, label, textarea, select, option, [contenteditable], script, style",
          )
        )
          continue;
        var old = node.nodeValue,
          trimmed = old.trim(),
          replacement = labels[trimmed.toLowerCase()];
        if (replacement && replacement !== trimmed)
          node.nodeValue = old.replace(trimmed, replacement);
      }
    }
    new MutationObserver(update).observe(widget, {
      childList: true,
      characterData: true,
      subtree: true,
    });
    update();
  })();
  (function () {
    var widget = document.querySelector("enj-events"),
      status = document.getElementById("ejs-calendar-status");
    if (!widget || !status) return;
    function cleanText(root) {
      if (!root) return;
      var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT),
        node;
      while ((node = walker.nextNode())) {
        var value = node.nodeValue
          .replace(/&(?:quot|#34|#x22);/gi, '"')
          .replace(/&(?:#39|#x27);/gi, "'");
        if (value !== node.nodeValue) node.nodeValue = value;
      }
    }
    function update() {
      cleanText(widget);
      if (widget.hasAttribute("data-enj-hidden")) {
        status.hidden = false;
        status.textContent = "Календарь временно недоступен. Попробуйте позже.";
        return;
      }
      if (window.customElements && customElements.get("enj-events"))
        status.hidden = true;
    }
    new MutationObserver(update).observe(widget, {
      attributes: true,
      childList: true,
      characterData: true,
      subtree: true,
    });
    new MutationObserver(function (records) {
      records.forEach(function (record) {
        record.addedNodes.forEach(function (node) {
          if (node.nodeType === 1 && node.matches("dialog.enj-events-dialog"))
            cleanText(node);
        });
      });
    }).observe(document.body, { childList: true });
    window.setTimeout(function () {
      update();
      if (!window.customElements || !customElements.get("enj-events")) {
        status.hidden = false;
        status.textContent =
          "Не удалось загрузить календарь. Обновите страницу или попробуйте позже.";
      }
    }, 15000);
    update();
  })();
  const profileLink = document.querySelector("[data-ejs-profile-link]");
  if (profileLink) {
    function updateProfileLink() {
      let loggedIn = false;
      try {
        loggedIn = Boolean(localStorage.getItem("enjoinsport:token"));
      } catch (error) {
        /* Storage may be disabled. */
      }
      profileLink.hidden = !loggedIn;
      profileLink.style.display = loggedIn ? "" : "none";
    }
    updateProfileLink();
    window.addEventListener("storage", updateProfileLink);
    enqueue("on", "user:login", updateProfileLink);
    enqueue("on", "user:logout", updateProfileLink);
  }
  if (config.profileUrl) {
    enqueue("on", "user:login", function () {
      window.location.assign(config.profileUrl);
    });
  }
  enqueue("init", { publicKey: config.publicKey, locale: "ru" });
})();
