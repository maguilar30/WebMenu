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
