(() => {
  "use strict";

  /* ---------- navigation: the tile menu ("centrum") and one section at a time ---------- */
  const panels = document.querySelectorAll("[data-panel]");
  const hub = document.getElementById("hub");
  const bar = document.getElementById("section-bar");
  const barTitle = document.getElementById("section-title");
  const titles = {
    baner: "Baner", godziny: "Godziny otwarcia", cennik: "Cennik", galeria: "Galeria",
    wiadomosci: "Wiadomości", opinie: "Opinie", statystyki: "Statystyki",
    google: "Zaawansowane · Google", facebook: "Zaawansowane · Facebook", konto: "Zaawansowane · Konto",
  };
  let currentView = null;
  const showView = (name) => {
    if (!document.querySelector(`[data-panel="${name}"]`)) name = "menu";
    if (name === currentView) return;
    const first = currentView === null;
    currentView = name;
    document.body.dataset.view = name;
    panels.forEach((p) => (p.hidden = p.dataset.panel !== name));
    if (hub) hub.hidden = name !== "menu";
    if (bar) {
      bar.hidden = name === "menu";
      if (barTitle) barTitle.textContent = titles[name] || "";
    }
    const shown = name === "menu" ? hub : document.querySelector(`[data-panel="${name}"]`);
    if (shown && !first) {
      shown.classList.remove("view-in");
      void shown.offsetWidth; // restart the animation
      shown.classList.add("view-in");
      window.scrollTo({ top: 0, behavior: "instant" in window ? "instant" : "auto" });
    }
  };
  window.addEventListener("hashchange", () => showView(location.hash.slice(1)));
  if (hub || panels.length) showView(location.hash.slice(1));
  // Esc goes back to the menu on a computer
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && currentView && currentView !== "menu" && !document.querySelector("dialog[open]")) location.hash = "menu";
  });

  /* ---------- dates (same wording as the website banner) ---------- */
  const toDate = (iso) => {
    const [y, m, d] = iso.split("-").map(Number);
    return new Date(Date.UTC(y, m - 1, d));
  };
  const addDays = (iso, n) => {
    const d = toDate(iso);
    d.setUTCDate(d.getUTCDate() + n);
    return d.toISOString().slice(0, 10);
  };
  const longEn = (iso, withYear) =>
    new Intl.DateTimeFormat("en-GB", {
      timeZone: "UTC",
      weekday: "long",
      day: "numeric",
      month: "long",
      ...(withYear ? { year: "numeric" } : {}),
    }).format(toDate(iso));
  const shortEn = (iso) =>
    new Intl.DateTimeFormat("en-GB", { timeZone: "UTC", day: "numeric", month: "short" }).format(toDate(iso));
  const longPl = (iso) =>
    new Intl.DateTimeFormat("pl-PL", { timeZone: "UTC", weekday: "long", day: "numeric", month: "long", year: "numeric" }).format(
      toDate(iso),
    );
  const esc = (s) => s.replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);

  /* ---------- banner editor ---------- */
  const bannerForm = document.getElementById("banner-form");
  if (bannerForm) {
    const enabled = document.getElementById("banner-enabled");
    const fields = document.getElementById("banner-fields");
    const offNote = document.getElementById("banner-off-note");
    const from = document.getElementById("closed-from");
    const to = document.getElementById("closed-to");
    const reopenInfo = document.getElementById("reopen-info");
    const reopenDate = document.getElementById("reopen-date");
    const preview = document.getElementById("banner-preview");
    const submit = document.getElementById("banner-submit");

    const render = () => {
      const on = enabled.checked;
      submit.textContent = on ? "Opublikuj baner" : "Wyłącz baner";
      fields.classList.toggle("is-off", !on);
      offNote.classList.toggle("is-off-note", !on);
      const template = bannerForm.querySelector('input[name="template"]:checked')?.value || "holiday";

      if (from.value && (!to.value || to.value < from.value)) to.value = from.value;
      to.min = from.value || "";

      if (!from.value || !to.value) {
        reopenInfo.hidden = true;
        preview.innerHTML = '<div class="pv-empty">Wybierz daty, aby zobaczyć podgląd banera.</div>';
        return;
      }

      // first day after the closure that is open in the weekly hours, as on the website
      const week = JSON.parse(document.querySelector(".t-hours")?.dataset.hours || "{}");
      const names = ["sunday", "monday", "tuesday", "wednesday", "thursday", "friday", "saturday"];
      let reopen = addDays(to.value, 1);
      for (let i = 0; i < 7 && week[names[new Date(`${reopen}T00:00:00Z`).getUTCDay()]]?.closed; i++) reopen = addDays(reopen, 1);
      reopenInfo.hidden = false;
      reopenDate.textContent = longPl(reopen);

      const spansYears = from.value.slice(0, 4) !== reopen.slice(0, 4);
      const closed =
        from.value === to.value
          ? `The studio is closed on ${longEn(from.value, spansYears)} and reopens on ${longEn(reopen, spansYears)}.`
          : `The studio is closed from ${longEn(from.value, spansYears)} to ${longEn(to.value, spansYears)} and reopens on ${longEn(reopen, spansYears)}.`;
      const christmas = template === "christmas";
      const title = christmas ? "Merry Christmas &amp; a Happy New Year! ✨" : "Holiday closure";
      const text = christmas
        ? `${closed} Thank you for a wonderful year — we wish you a magical festive season.`
        : `${closed} Thank you for your patience.`;

      preview.innerHTML = `
        <div class="pv ${christmas ? "pv-christmas" : "pv-holiday"}">
          <div class="pv-main">
            <span class="pv-icon">${christmas ? "★" : "📅"}</span>
            <div><div class="pv-title">${title}</div><div class="pv-text">${esc(text)}</div></div>
          </div>
          <div class="pv-chips">
            <span class="pv-chip">Closed from ${shortEn(from.value)}</span>
            <span class="pv-chip alt">Open ${longEn(reopen).split(" ")[0]} ${shortEn(reopen)}</span>
          </div>
        </div>
        <div class="pv-caption">Napis jest po angielsku, tak jak cała strona. Baner pojawi się od razu po opublikowaniu i zniknie sam w dniu ponownego otwarcia.</div>`;
    };

    bannerForm.addEventListener("input", render);
    bannerForm.addEventListener("change", render);
    render();
  }

  /* ---------- pricing editor ---------- */
  const pricingForm = document.getElementById("pricing-form");
  if (pricingForm) {
    const template = document.getElementById("row-template");
    const dirty = document.getElementById("pricing-dirty");
    let counter = 10000;
    let isDirty = false;
    const markDirty = () => {
      isDirty = true;
      dirty.hidden = false;
    };

    pricingForm.addEventListener("input", markDirty);

    /* name editor (full name in a dialog, also on phones) */
    const nameDialog = document.getElementById("name-dialog");
    const nameArea = nameDialog.querySelector(".name-area");
    const nameCount = nameDialog.querySelector(".name-count");
    let nameRow = null;
    const openNameDialog = (row) => {
      nameRow = row;
      nameArea.value = row.querySelector(".name-input").value;
      nameCount.textContent = nameArea.value.length;
      nameDialog.showModal();
      nameArea.focus();
      nameArea.setSelectionRange(nameArea.value.length, nameArea.value.length);
    };
    nameArea.addEventListener("input", () => {
      nameArea.value = nameArea.value.replace(/\n/g, " ");
      nameCount.textContent = nameArea.value.length;
    });
    nameArea.addEventListener("keydown", (e) => {
      if (e.key === "Enter") {
        e.preventDefault();
        nameDialog.querySelector(".name-ok").click();
      }
    });
    nameDialog.querySelector(".name-ok").addEventListener("click", () => {
      const value = nameArea.value.replace(/\s+/g, " ").trim();
      if (!value) {
        nameArea.focus();
        return;
      }
      if (nameRow) {
        const input = nameRow.querySelector(".name-input");
        if (input.value !== value) markDirty();
        input.value = value;
        const btn = nameRow.querySelector(".name-btn");
        btn.querySelector(".name-text").textContent = value;
        btn.classList.remove("is-empty");
      }
      nameDialog.close();
    });
    nameDialog.addEventListener("close", () => {
      // a brand-new row closed without a name is dropped
      if (nameRow && !nameRow.querySelector(".name-input").value && !nameRow.querySelector('[data-field="price"]')?.value) {
        nameRow.remove();
      }
      nameRow = null;
    });

    /* price history of one service */
    const historyDialog = document.getElementById("history-dialog");
    const openHistory = (btn) => {
      const row = btn.closest(".row");
      const entries = JSON.parse(btn.dataset.history || "[]");
      historyDialog.querySelector(".history-title").textContent = row.querySelector(".name-input").value;
      historyDialog.querySelector(".history-list").innerHTML = entries
        .map(
          (e) => `<li class="history-item type-${esc(e.type)}">
            <span class="history-when">${esc(e.at)}${e.by ? " · " + esc(e.by) : ""}</span>
            <span class="history-change">${esc(e.text)}</span></li>`,
        )
        .join("");
      historyDialog.showModal();
    };
    pricingForm.addEventListener("click", (e) => {
      const add = e.target.closest(".add-row");
      if (add) {
        const ci = add.dataset.category;
        const index = counter++;
        const row = template.content.firstElementChild.cloneNode(true);
        row.classList.add("is-new");
        row.querySelectorAll("[data-field]").forEach((input) => {
          input.name = `pricing[${ci}][items][${index}][${input.dataset.field}]`;
        });
        add.before(row);
        markDirty();
        openNameDialog(row);
        return;
      }
      const nameBtn = e.target.closest(".name-btn");
      if (nameBtn) {
        openNameDialog(nameBtn.closest(".row"));
        return;
      }
      const historyBtn = e.target.closest(".history-btn");
      if (historyBtn) {
        openHistory(historyBtn);
        return;
      }
      const remove = e.target.closest(".remove-row");
      if (remove) {
        const row = remove.closest(".row");
        const name = row.querySelector(".name-input").value.trim();
        if (!name || confirm(`Usunąć usługę „${name}” z cennika?`)) {
          row.remove();
          markDirty();
        }
      }
    });
    pricingForm.addEventListener("submit", () => {
      isDirty = false;
    });
    window.addEventListener("beforeunload", (e) => {
      if (isDirty) {
        e.preventDefault();
        e.returnValue = "";
      }
    });
  }

  /* ---------- opening hours ---------- */
  document.querySelectorAll(".hours-row").forEach((row) => {
    const toggle = row.querySelector(".hours-toggle");
    const times = row.querySelectorAll('input[type="time"]');
    const sync = () => {
      row.classList.toggle("is-closed", !toggle.checked);
      times.forEach((input) => (input.disabled = !toggle.checked));
    };
    toggle.addEventListener("change", sync);
    sync();
  });

  /* ---------- gallery upload (photos are shrunk in the browser first) ---------- */
  const galleryInput = document.getElementById("gallery-input");
  if (galleryInput) {
    const previews = document.getElementById("gallery-previews");
    const picked = document.getElementById("gallery-picked");
    const submit = document.getElementById("gallery-submit");
    const drop = galleryInput.closest(".upload-drop");
    const shrink = (file) =>
      new Promise((resolve) => {
        if (!/^image\/(jpeg|png|webp|heic|heif)$/i.test(file.type) && !/\.(jpe?g|png|webp|heic|heif)$/i.test(file.name)) return resolve(file);
        const img = new Image();
        const url = URL.createObjectURL(file);
        img.onload = () => {
          const max = 1800;
          const scale = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
          const canvas = document.createElement("canvas");
          canvas.width = Math.round(img.naturalWidth * scale);
          canvas.height = Math.round(img.naturalHeight * scale);
          canvas.getContext("2d").drawImage(img, 0, 0, canvas.width, canvas.height);
          URL.revokeObjectURL(url);
          canvas.toBlob(
            (blob) => resolve(blob ? new File([blob], file.name.replace(/\.\w+$/, "") + ".jpg", { type: "image/jpeg" }) : file),
            "image/jpeg",
            0.88,
          );
        };
        img.onerror = () => {
          URL.revokeObjectURL(url);
          resolve(file);
        };
        img.src = url;
      });
    let busy = false;
    galleryInput.addEventListener("change", async () => {
      const files = [...galleryInput.files];
      previews.innerHTML = "";
      submit.disabled = !files.length;
      if (!files.length) return;
      busy = true;
      submit.disabled = true;
      picked.textContent = `Przygotowuję ${files.length === 1 ? "zdjęcie" : files.length + " zdjęć"}…`;
      const small = await Promise.all(files.map(shrink));
      try {
        const dt = new DataTransfer();
        small.forEach((f) => dt.items.add(f));
        galleryInput.files = dt.files;
      } catch {
        // older browsers: upload the originals, the server shrinks them
      }
      small.forEach((f) => {
        const img = document.createElement("img");
        img.src = URL.createObjectURL(f);
        img.alt = "";
        previews.append(img);
      });
      picked.textContent = files.length === 1 ? "Wybrano 1 zdjęcie." : `Wybrano ${files.length} zdjęć.`;
      submit.disabled = false;
      busy = false;
    });
    ["dragenter", "dragover"].forEach((t) => drop.addEventListener(t, () => drop.classList.add("drag")));
    ["dragleave", "drop"].forEach((t) => drop.addEventListener(t, () => drop.classList.remove("drag")));
    document.getElementById("gallery-form").addEventListener("submit", (e) => {
      if (busy) e.preventDefault();
    });
  }

  /* ---------- messages filter ---------- */
  document.querySelectorAll(".segmented .seg").forEach((btn) =>
    btn.addEventListener("click", () => {
      btn.parentElement.querySelectorAll(".seg").forEach((b) => b.classList.toggle("active", b === btn));
      document.querySelectorAll(".message").forEach((m) => {
        m.hidden = btn.dataset.filter === "new" && m.dataset.status !== "new";
      });
    }),
  );

  /* ---------- reviews: opening the tab marks them as seen ---------- */
  const reviewsBadge = document.getElementById("reviews-badge");
  const markReviewsSeen = () => {
    if (!reviewsBadge || reviewsBadge.dataset.sent) return;
    reviewsBadge.dataset.sent = "1";
    const csrf = document.querySelector('input[name="csrf"]')?.value;
    if (!csrf) return;
    const body = new URLSearchParams({ action: "reviews_seen", csrf });
    fetch("/panel/", { method: "POST", body, credentials: "same-origin" }).then(() =>
      setTimeout(() => reviewsBadge.remove(), 4000),
    );
  };
  if (location.hash === "#opinie") markReviewsSeen();
  window.addEventListener("hashchange", () => location.hash === "#opinie" && markReviewsSeen());
  document.querySelector('.tab[data-tab="opinie"]')?.addEventListener("click", markReviewsSeen);

  /* ---------- statistics ---------- */
  const statsData = document.getElementById("stats-data");
  if (statsData) {
    const { series, since } = JSON.parse(statsData.textContent);
    const chartEl = document.getElementById("chart");
    const cardsEl = document.getElementById("stat-cards");
    const breakdownEl = document.getElementById("stats-breakdown");
    const totalEl = document.getElementById("chart-total");
    const subEl = document.getElementById("chart-sub");
    const noteEl = document.getElementById("chart-note");
    const CONTACT = ["call", "directions", "whatsapp", "email", "form"];
    const value = (row, metric) => (metric === "contact" ? CONTACT.reduce((n, k) => n + (row[k] || 0), 0) : row[metric] || 0);
    const fmt = (n) => n.toLocaleString("pl-PL");
    const dayFmt = new Intl.DateTimeFormat("pl-PL", { day: "numeric", month: "short", timeZone: "UTC" });
    const longFmt = new Intl.DateTimeFormat("pl-PL", { weekday: "long", day: "numeric", month: "long", timeZone: "UTC" });
    const sinceFmt = new Intl.DateTimeFormat("pl-PL", { day: "numeric", month: "long", year: "numeric", timeZone: "UTC" });
    const toDate = (d) => new Date(d + "T00:00:00Z");
    const metricNames = { visitors: "odwiedzających", view: "wyświetleń", contact: "kontaktów" };
    let days = 30;
    let metric = "visitors";

    const cardDefs = [
      ["visitors", "👀", "Odwiedzający"],
      ["view", "📄", "Wyświetlenia strony"],
      ["call", "📞", "Kliknięcia „zadzwoń”"],
      ["directions", "🗺️", "Kliknięcia „dojazd”"],
      ["whatsapp", "💬", "WhatsApp"],
      ["email", "📧", "Kliknięcia e-mail"],
      ["form", "✉️", "Wysłane formularze"],
    ];

    const sum = (rows, key) => rows.reduce((n, r) => n + value(r, key), 0);
    const diffBadge = (now, prev) => {
      if (!prev) return now ? '<span class="stat-diff new">nowe</span>' : '<span class="stat-diff flat">—</span>';
      const d = Math.round(((now - prev) / prev) * 100);
      return `<span class="stat-diff ${d >= 0 ? "up" : "down"}">${d >= 0 ? "▲" : "▼"} ${Math.abs(d)}%</span>`;
    };

    const niceMax = (max) => {
      if (max <= 4) return 4;
      const raw = max / 4;
      const pow = Math.pow(10, Math.floor(Math.log10(raw)));
      for (const s of [1, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10]) {
        const step = s * pow;
        if (step >= raw && Number.isInteger(step)) return step * 4;
      }
      return Math.ceil(raw) * 4;
    };

    const render = () => {
      const current = series.slice(-days);
      const previous = series.slice(-days * 2, -days);

      cardsEl.innerHTML = cardDefs
        .map(([key, icon, label]) => {
          const now = sum(current, key);
          const prev = sum(previous, key);
          return `<button type="button" class="stat${["visitors", "view"].includes(key) && key === metric ? " active" : ""}" data-card="${key}">
            <span class="stat-label">${icon} ${label}</span>
            <span class="stat-value">${fmt(now)}</span>
            ${diffBadge(now, prev)}
          </button>`;
        })
        .join("");

      // chart
      const values = current.map((r) => value(r, metric));
      const total = values.reduce((a, b) => a + b, 0);
      const prevTotal = previous.reduce((n, r) => n + value(r, metric), 0);
      totalEl.textContent = fmt(total);
      const avg = total / days;
      subEl.innerHTML = `${metricNames[metric]} · śr. ${avg < 10 ? avg.toFixed(1).replace(".", ",") : fmt(Math.round(avg))} dziennie ${diffBadge(total, prevTotal)}`;

      const width = Math.max(280, chartEl.clientWidth || 600);
      const height = width < 500 ? 200 : 260;
      const pad = { l: 34, r: 12, t: 14, b: 28 };
      const w = width - pad.l - pad.r;
      const h = height - pad.t - pad.b;
      const max = niceMax(Math.max(...values, 0));
      const x = (i) => pad.l + (values.length === 1 ? w / 2 : (i / (values.length - 1)) * w);
      const y = (v) => pad.t + h - (v / max) * h;
      const pts = values.map((v, i) => [x(i), y(v)]);
      // smooth line (monotone-ish Catmull-Rom → Bézier, clamped to the chart)
      const path = pts
        .map((p, i) => {
          if (i === 0) return `M${p[0]},${p[1]}`;
          const p0 = pts[i - 2] || pts[i - 1];
          const p1 = pts[i - 1];
          const p3 = pts[i + 1] || p;
          const t = 0.18;
          const c1 = [p1[0] + (p[0] - p0[0]) * t, Math.min(pad.t + h, p1[1] + (p[1] - p0[1]) * t)];
          const c2 = [p[0] - (p3[0] - p1[0]) * t, Math.min(pad.t + h, p[1] - (p3[1] - p1[1]) * t)];
          return `C${c1[0]},${c1[1]} ${c2[0]},${c2[1]} ${p[0]},${p[1]}`;
        })
        .join("");
      const area = `${path} L${x(values.length - 1)},${pad.t + h} L${x(0)},${pad.t + h} Z`;
      const ticks = [0, 0.25, 0.5, 0.75, 1].map((f) => Math.round(max * f));
      const labelEvery = days <= 7 ? 1 : days <= 30 ? 5 : 15;
      const xLabels = current
        .map((r, i) => ((current.length - 1 - i) % labelEvery === 0 ? `<text x="${x(i)}" y="${height - 8}" text-anchor="middle">${dayFmt.format(toDate(r.d))}</text>` : ""))
        .join("");
      const dots = days <= 30 ? pts.map((p, i) => (values[i] ? `<circle cx="${p[0]}" cy="${p[1]}" r="2.6" class="dot"/>` : "")).join("") : "";

      chartEl.innerHTML = `
        <svg viewBox="0 0 ${width} ${height}" width="${width}" height="${height}" role="img" aria-label="Wykres: ${metricNames[metric]} dziennie">
          <defs>
            <linearGradient id="area-fill" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stop-color="#ff4a01" stop-opacity="0.28"/>
              <stop offset="100%" stop-color="#ff4a01" stop-opacity="0.02"/>
            </linearGradient>
          </defs>
          <g class="grid">${ticks
            .map((t) => `<line x1="${pad.l}" x2="${width - pad.r}" y1="${y(t)}" y2="${y(t)}"/><text x="${pad.l - 8}" y="${y(t) + 4}" text-anchor="end">${fmt(t)}</text>`)
            .join("")}</g>
          <g class="xlabels">${xLabels}</g>
          <path d="${area}" fill="url(#area-fill)"/>
          <path d="${path}" class="line"/>
          ${dots}
          <g class="hover" visibility="hidden">
            <line class="hover-line" y1="${pad.t}" y2="${pad.t + h}"/>
            <circle class="hover-dot" r="5"/>
          </g>
          <rect class="hit" x="${pad.l}" y="0" width="${w}" height="${height}" fill="transparent"/>
        </svg>
        <div class="chart-tip" hidden></div>`;

      const svg = chartEl.querySelector("svg");
      const hover = svg.querySelector(".hover");
      const tip = chartEl.querySelector(".chart-tip");
      const show = (clientX) => {
        const rect = svg.getBoundingClientRect();
        const px = ((clientX - rect.left) / rect.width) * width;
        const i = Math.max(0, Math.min(values.length - 1, Math.round(((px - pad.l) / w) * (values.length - 1))));
        const [cx, cy] = pts[i];
        hover.setAttribute("visibility", "visible");
        hover.querySelector(".hover-line").setAttribute("x1", cx);
        hover.querySelector(".hover-line").setAttribute("x2", cx);
        hover.querySelector(".hover-dot").setAttribute("cx", cx);
        hover.querySelector(".hover-dot").setAttribute("cy", cy);
        const r = current[i];
        tip.hidden = false;
        tip.innerHTML = `<strong>${longFmt.format(toDate(r.d))}</strong>
          <span><b>${fmt(values[i])}</b> ${metricNames[metric]}</span>
          ${metric === "contact" ? `<span class="tip-small">📞 ${r.call} · 🗺️ ${r.directions} · 💬 ${r.whatsapp} · 📧 ${r.email} · ✉️ ${r.form}</span>` : ""}`;
        const left = (cx / width) * rect.width;
        tip.style.left = `${Math.max(70, Math.min(rect.width - 70, left))}px`;
        tip.style.top = `${(cy / height) * rect.height}px`;
      };
      const hide = () => {
        hover.setAttribute("visibility", "hidden");
        tip.hidden = true;
      };
      const hit = svg.querySelector(".hit");
      hit.addEventListener("pointermove", (e) => show(e.clientX));
      hit.addEventListener("pointerdown", (e) => show(e.clientX));
      hit.addEventListener("pointerleave", (e) => e.pointerType === "mouse" && hide());

      noteEl.textContent = since
        ? `Liczymy od ${sinceFmt.format(toDate(since))}. Najedź lub dotknij wykresu, żeby zobaczyć konkretny dzień.`
        : "Liczenie zaczęło się po ostatniej aktualizacji, więc pierwsze dane pojawią się po kolejnych wizytach na stronie.";

      // contact breakdown
      const contactRows = cardDefs.filter(([k]) => CONTACT.includes(k));
      const contactTotal = contactRows.reduce((n, [k]) => n + sum(current, k), 0) || 1;
      breakdownEl.innerHTML = `<h3>Jak klienci się kontaktują</h3>` +
        contactRows
          .map(([k, icon, label]) => {
            const n = sum(current, k);
            return `<div class="bd-row"><span class="bd-label">${icon} ${label}</span><span class="bd-bar"><i style="width:${(n / contactTotal) * 100}%"></i></span><span class="bd-num">${fmt(n)}</span></div>`;
          })
          .join("");
    };

    document.getElementById("stats-range").addEventListener("click", (e) => {
      const btn = e.target.closest("[data-days]");
      if (!btn) return;
      days = Number(btn.dataset.days);
      btn.parentElement.querySelectorAll(".seg").forEach((b) => b.classList.toggle("active", b === btn));
      render();
    });
    const metricBar = document.getElementById("stats-metric");
    const setMetric = (m) => {
      metric = m;
      metricBar.querySelectorAll(".chip").forEach((b) => b.classList.toggle("active", b.dataset.metric === m));
      render();
    };
    metricBar.addEventListener("click", (e) => {
      const btn = e.target.closest("[data-metric]");
      if (btn) setMetric(btn.dataset.metric);
    });
    cardsEl.addEventListener("click", (e) => {
      const card = e.target.closest("[data-card]");
      if (!card) return;
      const key = card.dataset.card;
      setMetric(key === "visitors" || key === "view" ? key : "contact");
    });
    let resizeTimer;
    window.addEventListener("resize", () => {
      clearTimeout(resizeTimer);
      resizeTimer = setTimeout(render, 150);
    });
    // render when the tab becomes visible (the chart needs its real width)
    const statsPanel = document.querySelector('[data-panel="statystyki"]');
    new MutationObserver(() => !statsPanel.hidden && render()).observe(statsPanel, { attributes: true, attributeFilter: ["hidden"] });
    if (!statsPanel.hidden) render();
  }

  /* ---------- dialogs ---------- */
  document.querySelectorAll("dialog").forEach((dialog) => {
    dialog.querySelectorAll("[data-close]").forEach((btn) => btn.addEventListener("click", () => dialog.close()));
    // tap on the dark backdrop closes it
    dialog.addEventListener("click", (e) => {
      if (e.target === dialog && !("mustAnswer" in dialog.dataset)) dialog.close();
    });
    // a question that leads to the next one: Esc means "no" instead of leaving it open
    if ("mustAnswer" in dialog.dataset)
      dialog.addEventListener("cancel", (e) => {
        e.preventDefault();
        dialog.querySelector("[data-dismiss]").click();
      });
  });
  document.querySelectorAll("dialog[data-autoopen]").forEach((dialog) => {
    if (typeof dialog.showModal === "function") dialog.showModal();
    else dialog.setAttribute("open", "");
  });

  /* ---------- small helpers ---------- */
  document.querySelectorAll("form[data-confirm]").forEach((form) =>
    form.addEventListener("submit", (e) => {
      if (!confirm(form.dataset.confirm)) e.preventDefault();
    }),
  );
  document.querySelectorAll("[data-copy]").forEach((el) =>
    el.addEventListener("click", () => {
      navigator.clipboard?.writeText(el.textContent.trim());
      el.dataset.copied = "1";
      const old = el.textContent;
      el.textContent = "Skopiowano ✓";
      setTimeout(() => (el.textContent = old), 1200);
    }),
  );
  // Prevent double submits
  document.querySelectorAll("form").forEach((form) =>
    form.addEventListener("submit", (e) => {
      if (e.defaultPrevented) return;
      const btn = form.querySelector('button[type="submit"]:not([name])');
      if (btn) {
        setTimeout(() => {
          btn.disabled = true;
          btn.dataset.label = btn.textContent;
          btn.textContent = "Zapisywanie…";
        }, 0);
      }
    }),
  );
})();

// "Co nowego": jump to the right tab and fold the list away
(() => {
  const feed = document.getElementById("feed");
  if (!feed) return;
  feed.addEventListener("click", (e) => {
    if (e.target.closest(".feed-item")) feed.open = false;
  });
})();

/* ---------- live tiles in the menu ---------- */
(() => {
  const hub = document.getElementById("hub");
  if (!hub) return;
  const calm = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  const visible = () => !hub.hidden && document.visibilityState === "visible";

  // Div tiles (with buttons inside) still open their section when tapped anywhere
  hub.querySelectorAll(".tile[data-href]").forEach((tile) =>
    tile.addEventListener("click", (e) => {
      if (e.target.closest("a, button")) return;
      location.hash = tile.dataset.href;
    }),
  );

  /* clock + open/closed, in shop time (Poole) */
  const hoursTile = hub.querySelector(".t-hours");
  if (hoursTile) {
    const hours = JSON.parse(hoursTile.dataset.hours || "{}");
    const closed = JSON.parse(hoursTile.dataset.closed || "null");
    const days = ["sunday", "monday", "tuesday", "wednesday", "thursday", "friday", "saturday"];
    const plDays = { monday: "pon", tuesday: "wt", wednesday: "śr", thursday: "czw", friday: "pt", saturday: "sob", sunday: "niedz" };
    const parts = new Intl.DateTimeFormat("en-GB", {
      timeZone: "Europe/London", hour: "2-digit", minute: "2-digit", second: "2-digit", hourCycle: "h23",
      year: "numeric", month: "2-digit", day: "2-digit",
    });
    const hH = hoursTile.querySelector(".hand-h"), hM = hoursTile.querySelector(".hand-m"), hS = hoursTile.querySelector(".hand-s");
    const stateEl = hoursTile.querySelector(".hours-state"), nextEl = hoursTile.querySelector(".hours-next");
    const toMin = (t) => { const [a, b] = t.split(":").map(Number); return a * 60 + b; };
    const addDays = (iso, n) => { const d = new Date(iso + "T00:00:00Z"); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); };
    const dayName = (iso) => days[new Date(iso + "T00:00:00Z").getUTCDay()];
    const inClosure = (iso) => !!closed && iso >= closed[0] && iso <= closed[1];
    const dm = (iso) => `${+iso.slice(8)}.${iso.slice(5, 7)}`;
    // the same rules as the website: weekly hours, and the banner's days are closed
    const hoursOn = (iso) => { const d = hours[dayName(iso)]; return !d || d.closed || inClosure(iso) ? null : d; };
    const tick = () => {
      const p = Object.fromEntries(parts.formatToParts(new Date()).map((x) => [x.type, x.value]));
      const h = +p.hour % 24, m = +p.minute, sec = +p.second;
      const todayIso = `${p.year}-${p.month}-${p.day}`;
      hH.setAttribute("transform", `rotate(${(h % 12) * 30 + m * 0.5} 50 50)`);
      hM.setAttribute("transform", `rotate(${m * 6 + sec * 0.1} 50 50)`);
      hS.setAttribute("transform", `rotate(${sec * 6} 50 50)`);
      const now = h * 60 + m;
      const d = hoursOn(todayIso);
      let state, next = "";
      if (d && now >= toMin(d.open) && now < toMin(d.close)) {
        state = "Otwarte";
        next = `do ${d.close}`;
      } else {
        state = "Zamknięte";
        for (let k = 0; k < 400; k++) {
          const iso = addDays(todayIso, k);
          const dd = hoursOn(iso);
          if (!dd || (k === 0 && now >= toMin(dd.open))) continue;
          const when = k === 0 ? "dziś" : k === 1 ? "jutro" : k < 7 ? plDays[dayName(iso)] : `${plDays[dayName(iso)]} ${dm(iso)}`;
          next = `otwieramy ${when} ${dd.open}`;
          break;
        }
        if (inClosure(todayIso)) next = `urlop do ${dm(closed[1])} · ${next}`;
      }
      if (closed && !inClosure(todayIso) && state === "Otwarte") next += ` · urlop od ${dm(closed[0])}`;
      hoursTile.classList.toggle("is-open", state === "Otwarte");
      if (stateEl.textContent !== state) stateEl.textContent = state;
      if (nextEl.textContent !== next) nextEl.textContent = next;
    };
    tick();
    setInterval(tick, 1000);
  }

  /* gallery slideshow */
  const slides = [...hub.querySelectorAll(".t-gallery .slides img")];
  if (slides.length > 1 && !calm) {
    let s = 0;
    setInterval(() => {
      if (!visible()) return;
      slides[s].classList.remove("on");
      s = (s + 1) % slides.length;
      slides[s].classList.add("on");
    }, 3800);
  }

  /* live flips (messages, reviews) */
  hub.querySelectorAll("[data-flip]").forEach((box, n) => {
    const items = [...box.querySelectorAll(".flip-item")];
    if (items.length < 2 || calm) return;
    let k = 0;
    setTimeout(() => setInterval(() => {
      if (!visible()) return;
      const out = items[k];
      k = (k + 1) % items.length;
      out.classList.remove("on");
      out.classList.add("out");
      setTimeout(() => out.classList.remove("out"), 600);
      items[k].classList.add("on");
    }, 6000), n * 2500);
  });

  /* sparkline: 90 real days, drawn in */
  const spark = hub.querySelector(".spark");
  if (spark) {
    const v = JSON.parse(spark.dataset.series || "[]");
    const W = 300, H = 80, max = Math.max(4, ...v);
    // 7-day rolling average keeps the line readable
    const sm = v.map((_, i) => { const a = v.slice(Math.max(0, i - 6), i + 1); return a.reduce((x, y) => x + y, 0) / a.length; });
    const pts = sm.map((y, i) => [(i / Math.max(1, sm.length - 1)) * (W - 6), H - 6 - (y / max) * (H - 14)]);
    const line = pts.map((p, i) => (i ? "L" : "M") + p[0].toFixed(1) + "," + p[1].toFixed(1)).join("");
    const last = pts[pts.length - 1] || [W, H];
    spark.innerHTML = `<defs><linearGradient id="spG" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fff" stop-opacity=".45"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></linearGradient></defs>
      <path class="sp-area" d="${line} L${W},${H} L0,${H} Z" fill="url(#spG)"/>
      <path class="sp-line" d="${line}" fill="none" stroke="#fff" stroke-width="2.2" stroke-linejoin="round" vector-effect="non-scaling-stroke" pathLength="1"/>
      <circle class="sp-dot" cx="${last[0]}" cy="${last[1]}" r="3.5" fill="#fff"/>`;
  }

  /* numbers count up once */
  if (!calm) {
    hub.querySelectorAll("[data-count]").forEach((el) => {
      const target = +el.dataset.count;
      if (!target) return;
      const t0 = performance.now();
      const step = (t) => {
        const p = Math.min(1, (t - t0) / 1100);
        el.textContent = Math.round(target * (1 - Math.pow(1 - p, 3))).toLocaleString("pl-PL");
        if (p < 1) requestAnimationFrame(step);
      };
      requestAnimationFrame(step);
    });
  }
})();
