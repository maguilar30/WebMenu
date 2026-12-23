(function () {
  var toggle = document.querySelector("[data-nav-toggle]");
  var sidebar = document.querySelector("[data-sidebar]");
  if (toggle && sidebar) {
    toggle.addEventListener("click", function () {
      var open = sidebar.classList.toggle("is-open");
      toggle.setAttribute("aria-expanded", open ? "true" : "false");
    });
  }

  var carousel = document.querySelector("[data-carousel]");
  if (carousel) {
    var slides = Array.prototype.slice.call(carousel.querySelectorAll("[data-slide]"));
    var dots = Array.prototype.slice.call(carousel.querySelectorAll("[data-dot]"));
    var index = 0;
    var timer = null;
    var showSlide = function (next) {
      if (!slides.length) return;
      index = (next + slides.length) % slides.length;
      slides.forEach(function (slide, i) {
        var on = i === index;
        slide.classList.toggle("is-active", on);
        slide.hidden = !on;
      });
      dots.forEach(function (dot, i) {
        var on = i === index;
        dot.classList.toggle("is-active", on);
        if (on) dot.setAttribute("aria-current", "true");
        else dot.removeAttribute("aria-current");
      });
    };
    var stop = function () {
      if (timer) clearInterval(timer);
      timer = null;
    };
    var start = function () {
      if (slides.length < 2) return;
      if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;
      stop();
      timer = setInterval(function () { showSlide(index + 1); }, 6000);
    };
    var prev = carousel.querySelector("[data-carousel-prev]");
    var next = carousel.querySelector("[data-carousel-next]");
    if (prev) prev.addEventListener("click", function () { showSlide(index - 1); start(); });
    if (next) next.addEventListener("click", function () { showSlide(index + 1); start(); });
    dots.forEach(function (dot, i) {
      dot.addEventListener("click", function () { showSlide(i); start(); });
    });
    carousel.addEventListener("mouseenter", stop);
    carousel.addEventListener("mouseleave", start);
    carousel.addEventListener("focusin", stop);
    carousel.addEventListener("focusout", function (event) {
      if (!carousel.contains(event.relatedTarget)) start();
    });
    showSlide(0);
    start();
  }

  var qrEl = document.querySelector("[data-qr]");
  if (qrEl && window.QRCode) {
    new QRCode(qrEl, {
      text: qrEl.getAttribute("data-qr") || "",
      width: 280,
      height: 280,
      colorDark: "#1c1612",
      colorLight: "#ffffff",
      correctLevel: QRCode.CorrectLevel.M
    });
  }

  var sharedDish = (window.location.pathname.match(/\/dish\/(\d+)\/?$/) || [])[1];
  if (sharedDish) {
    var shared = document.getElementById("dish-" + sharedDish);
    if (shared) shared.scrollIntoView();
  }

  function facebookCanRead(url) {
    var host = "";
    try { host = new URL(url).hostname.toLowerCase(); } catch (e) { return false; }
    if (host === "localhost" || host === "127.0.0.1" || host === "::1" || host.endsWith(".local") || host.endsWith(".test")) return false;
    return !/^(10\.|192\.168\.|172\.(1[6-9]|2\d|3[0-1])\.)/.test(host);
  }

  document.querySelectorAll("[data-share]").forEach(function (box) {
    var pageUrl = box.getAttribute("data-url") || "";
    var image = box.getAttribute("data-image") || "";
    function copyText(value) {
      var copyByField = function () {
        var field = document.createElement("textarea");
        field.value = value;
        field.setAttribute("readonly", "");
        field.style.position = "fixed";
        field.style.left = "-9999px";
        document.body.appendChild(field);
        field.select();
        var ok = false;
        try { ok = document.execCommand("copy"); } catch (e) { ok = false; }
        field.remove();
        return ok ? Promise.resolve() : Promise.reject();
      };
      return navigator.clipboard && navigator.clipboard.writeText
        ? navigator.clipboard.writeText(value).catch(copyByField)
        : copyByField();
    }
    function showShareNote(i18nKey) {
      var note = box.querySelector("[data-share-note]");
      if (!note) {
        note = document.createElement("p");
        note.className = "dish-share-note";
        note.setAttribute("data-share-note", "");
        var hint = document.createElement("span");
        hint.setAttribute("data-share-note-text", "");
        var link = document.createElement("a");
        link.href = pageUrl;
        link.textContent = pageUrl;
        note.appendChild(hint);
        note.appendChild(document.createTextNode(" "));
        note.appendChild(link);
        box.appendChild(note);
      }
      var hint = note.querySelector("[data-share-note-text]");
      if (hint) hint.setAttribute("data-i18n", i18nKey);
      if (window.WebMenuI18n) WebMenuI18n.apply(note);
    }
    function shareText() {
      var lang = window.WebMenuI18n && WebMenuI18n.lang ? WebMenuI18n.lang() : "es";
      var en = box.getAttribute("data-en") || "";
      var es = box.getAttribute("data-es") || "";
      return lang === "en" ? (en || es) : (es || en);
    }
    box.querySelectorAll("[data-share-network]").forEach(function (control) {
      control.addEventListener("click", function (event) {
        var network = control.getAttribute("data-share-network") || "";
        var message = shareText();
        var href = "";
        if (network === "copy") {
          event.preventDefault();
          var finish = function () {
            var copied = window.WebMenuI18n ? WebMenuI18n.t("action.copied") : "Copied";
            control.setAttribute("title", copied);
            var svg = control.querySelector("svg");
            var title = control.querySelector("title");
            if (svg) svg.setAttribute("aria-label", copied);
            if (title) title.textContent = copied;
            window.setTimeout(function () {
              if (window.WebMenuI18n) WebMenuI18n.apply(control);
            }, 1600);
          };
          copyText(pageUrl).then(finish).catch(function () {});
          return;
        }
        event.preventDefault();
        if (network === "facebook") {
          var post = message ? message + "\n" + pageUrl : pageUrl;
          href = "https://www.facebook.com/share_channel/?type=reshare"
            + "&link=" + encodeURIComponent(pageUrl)
            + "&quote=" + encodeURIComponent(post)
            + "&app_id=966242223397117"
            + "&source_surface=external_reshare"
            + "&display=popup";
          if (!facebookCanRead(pageUrl)) {
            copyText(post).then(function () { showShareNote("share.facebookLocal"); }).catch(function () { showShareNote("share.facebookLocal"); });
          }
        } else if (network === "instagram") {
          var instagramPost = message ? message + "\n" + pageUrl : pageUrl;
          href = "https://www.instagram.com/";
          copyText(instagramPost).then(function () { showShareNote("share.instagramPaste"); }).catch(function () { showShareNote("share.instagramPaste"); });
        } else if (network === "x") {
          href = "https://x.com/intent/tweet?text=" + encodeURIComponent(message) + "&url=" + encodeURIComponent(pageUrl);
        } else if (network === "whatsapp") {
          href = "https://wa.me/?text=" + encodeURIComponent(message + " " + pageUrl);
        } else if (network === "email") {
          window.location.href = "mailto:?subject=" + encodeURIComponent(message) + "&body=" + encodeURIComponent(message + "\n\n" + pageUrl);
          return;
        } else if (network === "telegram") {
          href = "https://t.me/share/url?url=" + encodeURIComponent(pageUrl) + "&text=" + encodeURIComponent(message);
        } else if (network === "pinterest") {
          href = "https://www.pinterest.com/pin/create/button/?url=" + encodeURIComponent(pageUrl) + "&description=" + encodeURIComponent(message);
          if (image) href += "&media=" + encodeURIComponent(image);
        }
        if (!href) return;
        if (network === "facebook") {
          var opened = window.open(href, "webmenu-facebook", "width=640,height=680");
          if (!opened) window.location.href = href;
          return;
        }
        window.open(href, "_blank", "noopener,noreferrer");
      });
    });
  });

  document.querySelectorAll("[data-copy]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      var target = document.querySelector(btn.getAttribute("data-copy"));
      if (!target) return;
      var text = target.value || target.textContent || "";
      var done = function () {
        btn.textContent = window.WebMenuI18n ? WebMenuI18n.t("action.copied") : "Copied";
        setTimeout(function () {
          if (window.WebMenuI18n) WebMenuI18n.apply(btn);
        }, 1600);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done).catch(function () {
          target.focus();
          target.select();
        });
      } else {
        target.focus();
        target.select();
      }
    });
  });

  document.querySelectorAll("[data-print]").forEach(function (btn) {
    btn.addEventListener("click", function () { window.print(); });
  });

  var download = document.querySelector("[data-download-qr]");
  if (download) {
    download.addEventListener("click", function () {
      var img = document.querySelector("[data-qr] img");
      var canvas = document.querySelector("[data-qr] canvas");
      var href = img && img.src ? img.src : (canvas ? canvas.toDataURL("image/png") : "");
      if (!href) return;
      var link = document.createElement("a");
      link.href = href;
      link.download = download.getAttribute("data-filename") || "menu-qr.png";
      link.click();
    });
  }

  document.querySelectorAll("[data-lang-tabs]").forEach(function (root) {
    var tabs = Array.prototype.slice.call(root.querySelectorAll('[role="tab"]'));
    var panels = Array.prototype.slice.call(root.querySelectorAll('[role="tabpanel"]'));
    var show = function (id) {
      tabs.forEach(function (tab) {
        var on = tab.getAttribute("aria-controls") === id;
        tab.classList.toggle("is-active", on);
        tab.setAttribute("aria-selected", on ? "true" : "false");
        tab.tabIndex = on ? 0 : -1;
      });
      panels.forEach(function (panel) {
        panel.hidden = panel.id !== id;
      });
    };
    tabs.forEach(function (tab, index) {
      tab.addEventListener("click", function () {
        show(tab.getAttribute("aria-controls"));
      });
      tab.addEventListener("keydown", function (event) {
        var next = null;
        if (event.key === "ArrowRight") next = tabs[(index + 1) % tabs.length];
        if (event.key === "ArrowLeft") next = tabs[(index - 1 + tabs.length) % tabs.length];
        if (event.key === "Home") next = tabs[0];
        if (event.key === "End") next = tabs[tabs.length - 1];
        if (!next) return;
        event.preventDefault();
        next.focus();
        show(next.getAttribute("aria-controls"));
      });
    });
    var form = root.closest("form");
    if (form) {
      form.addEventListener("invalid", function (event) {
        var panel = event.target.closest('[role="tabpanel"]');
        if (panel && root.contains(panel)) show(panel.id);
      }, true);
    }
  });

  if (window.location.hash) {
    var hashed = document.querySelector(window.location.hash);
    var panel = hashed && hashed.querySelector(".dish-review-panel");
    if (panel) panel.open = true;
  }

  var menuCats = document.querySelector(".menu-cats");
  if (menuCats) {
    var applyCategory = function (id) {
      menuCats.setAttribute("data-filter", id);
      document.querySelectorAll(".menu-section").forEach(function (section) {
        section.hidden = id !== "" && section.id !== id;
      });
      menuCats.querySelectorAll("[data-category]").forEach(function (button) {
        var on = id !== "" && button.getAttribute("data-category") === id;
        button.setAttribute("aria-pressed", on ? "true" : "false");
      });
    };
    menuCats.addEventListener("click", function (event) {
      var button = event.target.closest("[data-category]");
      if (!button || !menuCats.contains(button)) return;
      var id = button.getAttribute("data-category") || "";
      var current = menuCats.getAttribute("data-filter") || "";
      applyCategory(current === id ? "" : id);
    });
    var hashCategory = window.location.hash.replace("#", "");
    if (hashCategory.indexOf("cat-") === 0 && document.getElementById(hashCategory)) {
      applyCategory(hashCategory);
      window.scrollTo(0, 0);
    }
  }

  var roleSelect = document.querySelector("[data-user-role]");
  if (roleSelect) {
    var syncRoleFields = function () {
      var role = roleSelect.value;
      document.querySelectorAll("[data-role-admin]").forEach(function (field) {
        field.hidden = role !== "restaurant_admin";
      });
      document.querySelectorAll("[data-role-customer]").forEach(function (field) {
        field.hidden = role !== "user";
      });
    };
    roleSelect.addEventListener("change", syncRoleFields);
    syncRoleFields();
  }

  document.querySelectorAll("[data-auto-filter]").forEach(function (form) {
    form.addEventListener("change", function (event) {
      var field = event.target;
      if (!field || !field.matches || !field.matches("select, input[type='text'], input[type='search'], input[type='date'], input:not([type])")) return;
      if (form.requestSubmit) form.requestSubmit();
      else form.submit();
    });
  });

  function bumpSuggestionUsage() {
    var line = document.querySelector("[data-suggest-usage]");
    if (!line) return;
    var vars = {};
    try {
      vars = JSON.parse(line.getAttribute("data-i18n-vars") || "{}");
    } catch (error) {
      vars = {};
    }
    vars.used = String(Number(vars.used || 0) + 1);
    line.setAttribute("data-i18n-vars", JSON.stringify(vars));
    if (window.WebMenuI18n) window.WebMenuI18n.apply(line);
  }

  document.querySelectorAll("[data-suggest]").forEach(function (button) {
    button.addEventListener("click", function () {
      var form = button.closest("form");
      if (!form || button.disabled) return;
      var row = button.closest(".suggest-name");
      var note = row ? row.nextElementSibling : null;
      if (note && !note.hasAttribute("data-suggest-note")) note = null;
      var showNote = function (key) {
        if (!note) return;
        note.hidden = false;
        note.setAttribute("data-i18n", key);
        if (window.WebMenuI18n) window.WebMenuI18n.apply(note);
      };
      var fieldName = button.getAttribute("data-suggest") === "name_es" ? "name_es" : "name";
      var otherName = fieldName === "name" ? "name_es" : "name";
      var sourceInput = form.querySelector("[name='" + fieldName + "']");
      var otherInput = form.querySelector("[name='" + otherName + "']");
      var source = sourceInput ? sourceInput.value.trim() : "";
      if (source === "" && otherInput) source = otherInput.value.trim();
      if (source === "") {
        showNote("suggest.empty");
        return;
      }
      var names = ["name", "name_es", "description", "description_es"];
      var occupied = names.some(function (name) {
        if (name === fieldName) return false;
        var input = form.querySelector("[name='" + name + "']");
        return input && input.value.trim() !== "";
      });
      if (occupied) {
        var confirmText = window.WebMenuI18n ? window.WebMenuI18n.t("suggest.confirm") : "";
        if (confirmText && !window.confirm(confirmText)) return;
      }
      var csrf = form.querySelector("[name='csrf']");
      var body = new URLSearchParams();
      body.set("csrf", csrf ? csrf.value : "");
      body.set("kind", form.getAttribute("data-suggest-kind") || "");
      body.set("name", source);
      var category = form.querySelector("[name='category_id']");
      if (category) body.set("category_id", category.value);
      button.disabled = true;
      setButtonLoading(button, true);
      showNote("suggest.working");
      fetch(form.getAttribute("data-suggest-url") || "", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: body.toString(),
        credentials: "same-origin"
      }).then(function (response) {
        return response.json();
      }).then(function (data) {
        var skipped = data && (data.key === "suggest.limited" || data.key === "suggest.empty" || data.key === "suggest.noKey");
        if (!skipped) bumpSuggestionUsage();
        if (!data || !data.ok || !data.fields) {
          showNote(data && data.key ? data.key : "suggest.failed");
          return;
        }
        names.forEach(function (name) {
          var input = form.querySelector("[name='" + name + "']");
          if (input && typeof data.fields[name] === "string") input.value = data.fields[name];
        });
        if (note) note.hidden = true;
      }).catch(function () {
        showNote("suggest.failed");
      }).then(function () {
        button.disabled = false;
        setButtonLoading(button, false);
      });
    });
  });

  function loaderText(key) {
    if (window.WebMenuI18n && key) {
      var translated = window.WebMenuI18n.t(key);
      if (translated) return translated;
    }
    return window.WebMenuI18n ? window.WebMenuI18n.t("loader.working") || "Working…" : "Working…";
  }

  function setButtonLoading(button, on) {
    if (!button) return;
    button.classList.toggle("is-loading", on);
    var spinner = button.querySelector(".spinner-inline");
    if (on && !spinner) {
      spinner = document.createElement("span");
      spinner.className = "spinner-inline";
      spinner.setAttribute("aria-hidden", "true");
      button.insertBefore(spinner, button.firstChild);
    } else if (!on && spinner) {
      spinner.remove();
    }
  }

  function pageLoader() {
    var overlay = document.querySelector("[data-page-loader]");
    if (overlay) return overlay;
    overlay = document.createElement("div");
    overlay.className = "page-loader";
    overlay.setAttribute("data-page-loader", "");
    overlay.setAttribute("role", "status");
    overlay.setAttribute("aria-live", "polite");
    overlay.hidden = true;
    overlay.innerHTML = '<div class="page-loader-card"><span class="spinner" aria-hidden="true"></span><p class="page-loader-text"></p></div>';
    document.body.appendChild(overlay);
    return overlay;
  }

  function showLoader(key) {
    var overlay = pageLoader();
    var text = overlay.querySelector(".page-loader-text");
    if (text) {
      text.setAttribute("data-i18n", key || "loader.working");
      text.textContent = loaderText(key || "loader.working");
    }
    overlay.hidden = false;
    document.body.setAttribute("aria-busy", "true");
  }

  function hideLoader() {
    var overlay = document.querySelector("[data-page-loader]");
    if (overlay) overlay.hidden = true;
    document.body.removeAttribute("aria-busy");
    document.querySelectorAll("form[data-loading]").forEach(function (form) {
      form.removeAttribute("data-loading");
      form.querySelectorAll("button[type='submit'], input[type='submit']").forEach(function (button) {
        button.disabled = false;
        setButtonLoading(button, false);
      });
    });
  }

  function formLoaderKey(form) {
    var marked = form.getAttribute("data-loader");
    if (marked) return marked;
    var files = form.querySelectorAll("input[type='file']");
    for (var i = 0; i < files.length; i++) {
      if (files[i].files && files[i].files.length) return "action.uploading";
    }
    return "";
  }

  document.addEventListener("submit", function (event) {
    var form = event.target;
    if (!form || form.nodeName !== "FORM" || event.defaultPrevented) return;
    if (form.getAttribute("data-loading") === "1") {
      event.preventDefault();
      return;
    }
    var key = formLoaderKey(form);
    if (!key) return;
    form.setAttribute("data-loading", "1");
    showLoader(key);
    window.setTimeout(function () {
      form.querySelectorAll("button[type='submit'], input[type='submit']").forEach(function (button) {
        button.disabled = true;
        setButtonLoading(button, true);
      });
    }, 0);
  });

  window.addEventListener("pageshow", function () {
    hideLoader();
  });

  document.querySelectorAll("[data-owner-mail]").forEach(function (form) {
    var sync = function () {
      var chosen = form.querySelector("input[name='audience']:checked");
      var audience = chosen ? chosen.value : "all";
      form.querySelectorAll("[data-mail-panel]").forEach(function (panel) {
        panel.hidden = panel.getAttribute("data-mail-panel") !== audience;
      });
      if (audience === "all") form.setAttribute("data-i18n-confirm", "mail.confirmAll");
      else form.removeAttribute("data-i18n-confirm");
    };
    form.addEventListener("change", sync);
    sync();
  });

  document.querySelectorAll("input[type='password']").forEach(function (input) {
    if (input.closest(".password-field")) return;
    var wrap = document.createElement("span");
    wrap.className = "password-field";
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    var button = document.createElement("button");
    button.type = "button";
    button.className = "password-toggle";
    button.setAttribute("data-i18n-aria", "auth.showPassword");
    button.setAttribute("aria-label", "Show password");
    button.innerHTML = '<svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
      + '<path class="eye-open" d="M2.5 12S6 6.5 12 6.5 21.5 12 21.5 12 18 17.5 12 17.5 2.5 12 2.5 12z"/>'
      + '<circle class="eye-open" cx="12" cy="12" r="2.4"/>'
      + '<path class="eye-shut" d="M4 5.5 20 18.5"/>'
      + '<path class="eye-shut" d="M2.5 12S6 6.5 12 6.5 21.5 12 21.5 12 18 17.5 12 17.5 2.5 12 2.5 12z"/>'
      + '<circle class="eye-shut" cx="12" cy="12" r="2.4"/>'
      + "</svg>";
    wrap.appendChild(button);
    button.addEventListener("click", function () {
      var shown = input.type === "password";
      input.type = shown ? "text" : "password";
      button.classList.toggle("is-visible", shown);
      button.setAttribute("data-i18n-aria", shown ? "auth.hidePassword" : "auth.showPassword");
      if (window.WebMenuI18n) window.WebMenuI18n.apply(button);
    });
    if (window.WebMenuI18n) window.WebMenuI18n.apply(button);
  });

  document.querySelectorAll("[data-preview]").forEach(function (input) {
    input.addEventListener("change", function () {
      var img = document.querySelector(input.getAttribute("data-preview"));
      var file = input.files && input.files[0];
      if (!img || !file) return;
      var reader = new FileReader();
      reader.onload = function () {
        img.src = reader.result;
        img.hidden = false;
      };
      reader.readAsDataURL(file);
    });
  });
})();
