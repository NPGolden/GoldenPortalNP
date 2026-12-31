/* Golden A/S — scanner of barcodes, QR and DataMatrix codes with the camera of the phone (GAS-CP-R97-462).
 * One file, the same in the Service, Golden PM, Golden HR and Employee apps (js/scan.js) and on the portal pages (assets/scan.js).
 *
 *   scanBarcode({many})   opens the camera and returns the text of the code (or a list with many: true); null when closed.
 *                         The code is read by the phone itself (BarcodeDetector) where it reads all our formats, otherwise by the
 *                         decoder shipped with the portal (vendor/zxing.min.js — ZXing, MIT licence; loaded only when needed).
 *                         No picture leaves the phone. When the live camera is refused: a photo of the label, or the code typed.
 *   SCAN.resolve(code, o) asks the portal for the inventory item of the code (our code, maker part number, barcode, serial number,
 *                         lot). Not in the inventory and the assistant on: a search on the internet, shown as proposals; the
 *                         person chooses, nothing is saved by this file. o: { box, onItem(item, res), onFree(part, res) }.
 *   data-scan="code|append|serial|lot|part" on an input or textarea adds the 📷 button beside it.
 */
window.SCAN = (() => {
  const SELF = (document.currentScript && document.currentScript.src) || "";
  const ZX_URL = SELF ? new URL(/\/assets\/scan\.js/.test(SELF) ? "zxing.min.js" : "../vendor/zxing.min.js", SELF).href : "vendor/zxing.min.js";
  const L = {
    en: { title: "Scan the code", many: "Scan the serial numbers", hint: "Hold the code inside the frame", photo: "Photo", type: "Type", done: "Done", cancel: "Cancel", light: "Light", ok: "OK", type_ph: "Code as printed on the label",
          nocam: "The camera is not available. Take a photo of the label or type the code.", noread: "No code was read on the photo. Move closer and try again, or type the code.", n: "read",
          looking: "Looking in the inventory…", offline: "No connection — the code is kept as typed.", found: "In the inventory", pick: "Several items have this code — choose one:", notfound: "is not in the inventory.",
          free: "It goes on the line as a free item; Procurement creates the inventory item.", searching: "The assistant is searching on the internet…", none: "Nothing reliable was found online. Type the part number of the label.",
          use: "Use", verify: "verify", exact: "same code", probable: "probable", unsure: "unsure — verify", src: "Source", sn: "Serial no.", lot: "Lot", btn: "Scan with the camera" },
    el: { title: "Σάρωση κωδικού", many: "Σάρωση σειριακών αριθμών", hint: "Κρατήστε τον κωδικό μέσα στο πλαίσιο", photo: "Φωτογραφία", type: "Πληκτρολόγηση", done: "Τέλος", cancel: "Άκυρο", light: "Φως", ok: "OK", type_ph: "Ο κωδικός όπως είναι στην ετικέτα",
          nocam: "Η κάμερα δεν είναι διαθέσιμη. Βγάλτε φωτογραφία της ετικέτας ή πληκτρολογήστε τον κωδικό.", noread: "Δεν διαβάστηκε κωδικός στη φωτογραφία. Πλησιάστε και δοκιμάστε ξανά ή πληκτρολογήστε τον κωδικό.", n: "διαβάστηκαν",
          looking: "Αναζήτηση στην αποθήκη…", offline: "Χωρίς σύνδεση — ο κωδικός μένει όπως γράφτηκε.", found: "Στην αποθήκη", pick: "Περισσότερα είδη έχουν αυτόν τον κωδικό — επιλέξτε:", notfound: "δεν υπάρχει στην αποθήκη.",
          free: "Μπαίνει στη γραμμή ως ελεύθερο είδος· το είδος αποθήκης το δημιουργούν οι Προμήθειες.", searching: "Ο βοηθός αναζητά στο διαδίκτυο…", none: "Δεν βρέθηκε κάτι αξιόπιστο στο διαδίκτυο. Πληκτρολογήστε τον κωδικό της ετικέτας.",
          use: "Χρήση", verify: "επαλήθευση", exact: "ίδιος κωδικός", probable: "πιθανό", unsure: "αβέβαιο — επαληθεύστε", src: "Πηγή", sn: "Σειριακός", lot: "Παρτίδα", btn: "Σάρωση με την κάμερα" },
    it: { title: "Scansiona il codice", many: "Scansiona i numeri di serie", hint: "Tieni il codice dentro il riquadro", photo: "Foto", type: "Digita", done: "Fine", cancel: "Annulla", light: "Luce", ok: "OK", type_ph: "Codice come stampato sull'etichetta",
          nocam: "La fotocamera non è disponibile. Fotografa l'etichetta o digita il codice.", noread: "Nessun codice letto nella foto. Avvicinati e riprova, oppure digita il codice.", n: "letti",
          looking: "Ricerca in magazzino…", offline: "Nessuna connessione — il codice resta come digitato.", found: "In magazzino", pick: "Più articoli hanno questo codice — scegline uno:", notfound: "non è in magazzino.",
          free: "Va sulla riga come articolo libero; l'articolo di magazzino lo crea l'Ufficio acquisti.", searching: "L'assistente cerca su internet…", none: "Niente di affidabile trovato online. Digita il codice dell'etichetta.",
          use: "Usa", verify: "verificare", exact: "stesso codice", probable: "probabile", unsure: "incerto — verificare", src: "Fonte", sn: "N. di serie", lot: "Lotto", btn: "Scansiona con la fotocamera" },
    uk: { title: "Сканувати код", many: "Сканувати серійні номери", hint: "Тримайте код у рамці", photo: "Фото", type: "Ввести", done: "Готово", cancel: "Скасувати", light: "Світло", ok: "OK", type_ph: "Код, як надруковано на етикетці",
          nocam: "Камера недоступна. Сфотографуйте етикетку або введіть код.", noread: "На фото код не прочитано. Підійдіть ближче і спробуйте ще раз або введіть код.", n: "прочитано",
          looking: "Пошук на складі…", offline: "Немає з'єднання — код залишається як введений.", found: "На складі", pick: "Кілька позицій мають цей код — оберіть одну:", notfound: "немає на складі.",
          free: "Іде в рядок як вільна позиція; складську позицію створює відділ закупівель.", searching: "Асистент шукає в інтернеті…", none: "В інтернеті нічого надійного не знайдено. Введіть код з етикетки.",
          use: "Вибрати", verify: "перевірити", exact: "той самий код", probable: "ймовірно", unsure: "непевно — перевірте", src: "Джерело", sn: "Серійний №", lot: "Партія", btn: "Сканувати камерою" },
    bg: { title: "Сканирай кода", many: "Сканирай серийните номера", hint: "Дръжте кода в рамката", photo: "Снимка", type: "Въведи", done: "Готово", cancel: "Отказ", light: "Светлина", ok: "OK", type_ph: "Кодът, както е на етикета",
          nocam: "Камерата не е достъпна. Снимайте етикета или въведете кода.", noread: "На снимката не е прочетен код. Приближете се и опитайте пак или въведете кода.", n: "прочетени",
          looking: "Търсене в склада…", offline: "Няма връзка — кодът остава както е въведен.", found: "В склада", pick: "Няколко артикула имат този код — изберете един:", notfound: "го няма в склада.",
          free: "Влиза в реда като свободен артикул; складовия артикул създава отдел Доставки.", searching: "Асистентът търси в интернет…", none: "Нищо надеждно не е намерено онлайн. Въведете кода от етикета.",
          use: "Избери", verify: "проверете", exact: "същият код", probable: "вероятно", unsure: "несигурно — проверете", src: "Източник", sn: "Сериен №", lot: "Партида", btn: "Сканирай с камерата" },
    ka: { title: "კოდის სკანირება", many: "სერიული ნომრების სკანირება", hint: "დაიჭირეთ კოდი ჩარჩოში", photo: "ფოტო", type: "აკრეფა", done: "მზადაა", cancel: "გაუქმება", light: "შუქი", ok: "OK", type_ph: "კოდი, როგორც ეტიკეტზეა",
          nocam: "კამერა მიუწვდომელია. გადაუღეთ ეტიკეტს ფოტო ან აკრიფეთ კოდი.", noread: "ფოტოზე კოდი ვერ წაიკითხა. მიუახლოვდით და სცადეთ ხელახლა ან აკრიფეთ კოდი.", n: "წაკითხულია",
          looking: "ძებნა საწყობში…", offline: "კავშირი არ არის — კოდი რჩება როგორც აკრეფილია.", found: "საწყობშია", pick: "რამდენიმე ერთეულს აქვს ეს კოდი — აირჩიეთ:", notfound: "საწყობში არ არის.",
          free: "ხაზზე გადადის თავისუფალ ერთეულად; საწყობის ერთეულს ქმნის შესყიდვების განყოფილება.", searching: "ასისტენტი ეძებს ინტერნეტში…", none: "ინტერნეტში სანდო ვერაფერი მოიძებნა. აკრიფეთ ეტიკეტის კოდი.",
          use: "არჩევა", verify: "შეამოწმეთ", exact: "იგივე კოდი", probable: "სავარაუდო", unsure: "გაურკვეველი — შეამოწმეთ", src: "წყარო", sn: "სერიული №", lot: "პარტია", btn: "სკანირება კამერით" },
  };
  const lang = () => { let l = ""; try { l = (window.I18N && I18N.get && I18N.get()) || document.documentElement.lang || ""; } catch (e) {} l = String(l).slice(0, 2).toLowerCase(); return L[l] ? l : "en"; };
  const t = (k) => L[lang()][k] || L.en[k] || k;
  const esc = (s) => String(s == null ? "" : s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
  const el = (tag, css, text) => { const e = document.createElement(tag); if (css) e.style.cssText = css; if (text != null) e.textContent = text; return e; };
  const NAVY = "#0B1E2D", GOLD = "#C89B3C";
  const BTN = `font:600 15px/1.2 inherit;padding:11px 14px;border-radius:10px;border:1px solid ${GOLD};background:transparent;color:#fff;min-width:74px;cursor:pointer`;
  const BTN_GOLD = `font:600 15px/1.2 inherit;padding:11px 14px;border-radius:10px;border:1px solid ${GOLD};background:${GOLD};color:${NAVY};min-width:74px;cursor:pointer`;
  const FORMATS = ["qr_code", "data_matrix", "code_128", "code_39", "code_93", "ean_13", "ean_8", "upc_a", "upc_e", "itf", "codabar", "pdf417"];
  const MUST = ["qr_code", "data_matrix", "code_128", "ean_13"];

  /* ---------------------------------------------------------------- the two readers */
  let nativeDet = null, nativeTried = false, zxReader = null, zxLoading = null;
  async function native() {
    if (nativeTried) return nativeDet; nativeTried = true;
    try { if ("BarcodeDetector" in window) { const sup = await BarcodeDetector.getSupportedFormats(); if (MUST.every((f) => sup.includes(f))) nativeDet = new BarcodeDetector({ formats: FORMATS.filter((f) => sup.includes(f)) }); } } catch (e) { nativeDet = null; }
    return nativeDet;
  }
  function zxing() {
    if (zxReader) return Promise.resolve(zxReader);
    if (!zxLoading) zxLoading = new Promise((res, rej) => {
      const done = () => { try { const Z = window.ZXing, F = Z.BarcodeFormat, h = new Map();
        h.set(Z.DecodeHintType.POSSIBLE_FORMATS, [F.QR_CODE, F.DATA_MATRIX, F.CODE_128, F.CODE_39, F.CODE_93, F.EAN_13, F.EAN_8, F.UPC_A, F.UPC_E, F.ITF, F.CODABAR, F.PDF_417]); h.set(Z.DecodeHintType.TRY_HARDER, true);
        const r = new Z.MultiFormatReader(); r.setHints(h); zxReader = r; res(r); } catch (e) { rej(e); } };
      if (window.ZXing) return done();
      const s = document.createElement("script"); s.src = ZX_URL; s.async = true; s.onload = done; s.onerror = () => { zxLoading = null; rej(new Error("decoder")); }; document.head.appendChild(s);
    });
    return zxLoading;
  }
  function zxRead(canvas) {
    const Z = window.ZXing;
    try { return zxReader.decodeWithState(new Z.BinaryBitmap(new Z.HybridBinarizer(new Z.HTMLCanvasElementLuminanceSource(canvas)))).getText(); } catch (e) { return null; } finally { try { zxReader.reset(); } catch (e2) {} }
  }
  /** One reading of a picture source (video or image): the text of the code, or null. */
  async function readFrom(src, w, h, canvas, still) {
    const det = await native();
    if (det) { try { const c = await det.detect(src); if (c && c.length) return c[0].rawValue; } catch (e) {} if (!still) return null; }
    try { await zxing(); } catch (e) { return null; }
    const tries = still ? [[1, 0], [0.6, 0], [1, 90], [0.6, 90]] : [[1, 0]];
    for (const [k, rot] of tries) {
      const max = still ? 1600 : 1000, sc = Math.min(1, max / Math.max(w, h)) * k; const cw = Math.max(1, Math.round(w * sc)), ch = Math.max(1, Math.round(h * sc));
      canvas.width = rot ? ch : cw; canvas.height = rot ? cw : ch; const g = canvas.getContext("2d", { willReadFrequently: true });
      if (rot) { g.translate(ch, 0); g.rotate(Math.PI / 2); } g.drawImage(src, 0, 0, cw, ch); g.setTransform(1, 0, 0, 1, 0, 0);
      const v = zxRead(canvas); if (v) return v;
    }
    return null;
  }

  /* ---------------------------------------------------------------- the camera screen */
  function scan(opts) {
    opts = opts || {};
    return new Promise((resolve) => {
      const many = !!opts.many, got = []; let stream = null, stop = false, timer = null, busy = false;
      const wrap = el("div", `position:fixed;inset:0;background:#000;z-index:99999;display:flex;flex-direction:column;color:#fff;font-family:inherit`); wrap.setAttribute("role", "dialog"); wrap.setAttribute("aria-label", t(many ? "many" : "title"));
      const head = el("div", `padding:calc(10px + env(safe-area-inset-top)) 14px 10px;background:${NAVY};font-weight:600;text-align:center`, t(many ? "many" : "title"));
      const stage = el("div", "position:relative;flex:1;min-height:0;overflow:hidden;background:#000");
      const video = el("video", "width:100%;height:100%;object-fit:cover"); video.autoplay = true; video.muted = true; video.playsInline = true; video.setAttribute("playsinline", ""); video.setAttribute("muted", "");
      const frame = el("div", `position:absolute;top:30%;left:8%;right:8%;height:34%;border:2px solid ${GOLD};border-radius:14px;pointer-events:none;box-shadow:0 0 0 2000px rgba(0,0,0,.35)`);
      const msg = el("div", "position:absolute;left:0;right:0;bottom:10px;text-align:center;padding:0 14px;font-size:14px;text-shadow:0 1px 3px #000", t("hint"));
      stage.append(video, frame, msg);
      const list = el("div", `display:none;max-height:22vh;overflow:auto;background:${NAVY};padding:6px 14px;font:13px/1.5 ui-monospace,monospace;border-top:1px solid rgba(255,255,255,.15)`);
      const typeRow = el("div", `display:none;gap:8px;padding:10px 14px;background:${NAVY}`);
      const typeIn = el("input", `flex:1;min-width:0;font:16px/1.2 inherit;padding:10px;border-radius:10px;border:1px solid ${GOLD};background:#fff;color:${NAVY}`); typeIn.placeholder = t("type_ph"); typeIn.maxLength = 200; typeIn.autocapitalize = "off"; typeIn.autocomplete = "off"; typeIn.spellcheck = false;
      const typeOk = el("button", BTN_GOLD, t("ok")); typeOk.type = "button"; typeRow.append(typeIn, typeOk);
      const bar = el("div", `display:flex;gap:8px;justify-content:center;flex-wrap:wrap;padding:10px 14px calc(10px + env(safe-area-inset-bottom));background:${NAVY}`);
      const bCancel = el("button", BTN, t("cancel")), bPhoto = el("button", BTN, "📷 " + t("photo")), bType = el("button", BTN, "⌨ " + t("type")), bLight = el("button", BTN, "🔦 " + t("light")), bDone = el("button", BTN_GOLD, t("done"));
      [bCancel, bPhoto, bType, bLight, bDone].forEach((b) => { b.type = "button"; }); bLight.style.display = "none"; bDone.style.display = many ? "" : "none";
      const file = el("input", "display:none"); file.type = "file"; file.accept = "image/*"; file.setAttribute("capture", "environment");
      bar.append(bCancel, bPhoto, bType, bLight, bDone, file); wrap.append(head, stage, list, typeRow, bar); document.body.appendChild(wrap);
      const canvas = document.createElement("canvas");
      const finish = (v) => { if (stop) return; stop = true; clearTimeout(timer); if (stream) stream.getTracks().forEach((tr) => { try { tr.stop(); } catch (e) {} }); document.removeEventListener("keydown", onKey); wrap.remove(); resolve(v); };
      const onKey = (e) => { if (e.key === "Escape") finish(many && got.length ? got : null); }; document.addEventListener("keydown", onKey);
      const take = (v) => { v = String(v || "").trim(); if (!v) return; if (navigator.vibrate) { try { navigator.vibrate(60); } catch (e) {} }
        if (!many) return finish(v);
        if (!got.includes(v)) { got.push(v); list.style.display = "block"; const row = el("div", "white-space:nowrap;overflow:hidden;text-overflow:ellipsis", got.length + ". " + v); list.prepend(row); head.textContent = `${t("many")} — ${got.length} ${t("n")}`; } };
      bCancel.onclick = () => finish(null); bDone.onclick = () => finish(got.length ? got : null);
      bType.onclick = () => { typeRow.style.display = typeRow.style.display === "flex" ? "none" : "flex"; if (typeRow.style.display === "flex") typeIn.focus(); };
      const typed = () => { const v = typeIn.value.trim(); if (!v) return; typeIn.value = ""; take(v); if (many) typeIn.focus(); }; typeOk.onclick = typed; typeIn.addEventListener("keydown", (e) => { if (e.key === "Enter") { e.preventDefault(); typed(); } });
      bPhoto.onclick = () => file.click();
      file.onchange = async () => { const f = file.files && file.files[0]; file.value = ""; if (!f) return; const was = msg.textContent === "…" || msg.textContent === t("noread") ? (video.style.display === "none" ? t("nocam") : t("hint")) : msg.textContent; msg.textContent = "…";
        try { const url = URL.createObjectURL(f); const img = new Image(); await new Promise((ok, no) => { img.onload = ok; img.onerror = no; img.src = url; });
          const v = await readFrom(img, img.naturalWidth, img.naturalHeight, canvas, true); URL.revokeObjectURL(url); if (v) { msg.textContent = was; take(v); } else msg.textContent = t("noread"); } catch (e) { msg.textContent = t("noread"); } };
      const noCam = () => { video.style.display = "none"; frame.style.display = "none"; msg.style.cssText = "position:absolute;inset:0;display:flex;align-items:center;justify-content:center;text-align:center;padding:0 24px;font-size:15px"; msg.textContent = t("nocam"); };
      const tick = async () => { if (stop) return; if (!busy && video.readyState >= 2 && video.videoWidth) { busy = true; try { const v = await readFrom(video, video.videoWidth, video.videoHeight, canvas, false); if (v && !stop) take(v); } catch (e) {} busy = false; } if (!stop) timer = setTimeout(tick, many ? 450 : 180); };
      (async () => {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) return noCam();
        try { stream = await navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: { ideal: "environment" }, width: { ideal: 1280 }, height: { ideal: 720 } } }); } catch (e) { return noCam(); }
        if (stop) { stream.getTracks().forEach((tr) => tr.stop()); return; }
        video.srcObject = stream; try { await video.play(); } catch (e) {}
        try { const tr = stream.getVideoTracks()[0], cap = tr.getCapabilities ? tr.getCapabilities() : {}; if (cap.torch) { let on = false; bLight.style.display = ""; bLight.onclick = () => { on = !on; tr.applyConstraints({ advanced: [{ torch: on }] }).catch(() => {}); bLight.style.background = on ? GOLD : "transparent"; bLight.style.color = on ? NAVY : "#fff"; }; } } catch (e) {}
        tick();
      })();
    });
  }

  /* ---------------------------------------------------------------- serial number and lot read on the phone (for the fields that take only that) */
  function local(raw) {
    let s = String(raw || "").trim().replace(/^\][A-Za-z][0-9]/, "").replace(/^\x1d+/, ""); const out = { code: "", raw: s.replace(/[\x00-\x1f]+/g, " ").trim(), serial: "", lot: "" }; let m, part = "", gtin = "";
    if (/^\(\d{2,4}\)/.test(s)) { if ((m = s.match(/\(21\)([^(\x1d]*)/))) out.serial = m[1].trim(); if ((m = s.match(/\(10\)([^(\x1d]*)/))) out.lot = m[1].trim(); if ((m = s.match(/\(0[12]\)(\d{8,14})/))) gtin = m[1]; if ((m = s.match(/\(24[01]\)([^(\x1d]*)/))) part = m[1].trim(); }
    else if (/^(\[\)>|1P|30P)/.test(s)) { s.replace(/^\[\)>\x1e?\d{2}\x1d?/, "").split(/[\x1d\x1e+]/).forEach((f) => { f = f.replace(/\x04/g, ""); if (/^(1P|30P)./.test(f)) { if (!part || /^1P/.test(f)) part = f.replace(/^(1P|30P)/, "").trim(); } else if (/^P./.test(f) && !part) part = f.slice(1).trim(); else if (/^S./.test(f) && !out.serial) out.serial = f.slice(1).trim(); else if (/^1T./.test(f)) out.lot = f.slice(2).trim(); }); }
    else if (/^01\d{14}/.test(s)) { gtin = s.slice(2, 16); let r = s.slice(16); const fx = { 11: 6, 12: 6, 13: 6, 15: 6, 16: 6, 17: 6 }; let guard = 0;
      while (r && guard++ < 12) { if (r[0] === "\x1d") { r = r.slice(1); continue; } const a = r.slice(0, 2); if (fx[a]) { r = r.slice(2 + fx[a]); continue; } if (a !== "21" && a !== "10") break; const e = r.indexOf("\x1d"), v = (e < 0 ? r.slice(2) : r.slice(2, e)).trim(); if (a === "21") out.serial = v; else out.lot = v; r = e < 0 ? "" : r.slice(e + 1); }
      if (s.length === 16) gtin = ""; }   // sixteen digits alone are a code, not a trade item number with fields
    else if ((m = s.match(/^https?:\/\/\S*\/21\/([^\/?#]+)/i))) { try { out.serial = decodeURIComponent(m[1]); } catch (e) {} }
    out.code = part || (gtin ? gtin.replace(/^0(?=\d{13}$)/, "") : "") || out.raw;   // the part code of the label, else the trade item number (EAN), else the text as read
    return out;
  }

  /* ---------------------------------------------------------------- the portal: inventory item of the code, proposals of the assistant */
  const P = () => window.GASSCAN || null;   // set by the portal page: { url, csrf }
  async function post(body) { const c = P(); const fd = new FormData(); Object.keys(body).forEach((k) => fd.append(k, body[k])); const r = await fetch(c.url, { method: "POST", body: fd, credentials: "same-origin", headers: { "X-CSRF": c.csrf } }); return r.json(); }
  const backend = () => (window.API && API.scan) ? { lookup: (c) => API.scan(c), propose: (c, h) => API.scanPropose(c, h || "") } : (P() ? { lookup: (c) => post({ do: "lookup", code: c }), propose: (c, h) => post({ do: "propose", code: c, hint: h || "" }) } : null);
  const chip = (m) => `<span style="display:inline-block;padding:1px 7px;border-radius:9px;font-size:11px;font-weight:600;background:${m === "exact" ? "#1F7A4D" : m === "probable" ? GOLD : "#8A2B2B"};color:${m === "probable" ? NAVY : "#fff"}">${esc(t(m))}</span>`;

  /** Inventory item of a code; proposals from the internet when it has none. o: { box, onItem, onFree } — see the head of the file. */
  async function resolve(code, o) {
    o = o || {}; const box = o.box || null; const say = (h) => { if (box) box.innerHTML = h; }; const be = backend();
    code = String(code || "").trim(); if (!code) return null;
    if (!be || !navigator.onLine) { say(esc(t("offline"))); if (o.onFree) o.onFree({ part_no: local(code).code, maker: "", description: "", typed: true }, null); return null; }
    say(esc(t("looking"))); let res;
    try { res = await be.lookup(code); } catch (e) { say(esc(t("offline"))); if (o.onFree) o.onFree({ part_no: local(code).code, maker: "", description: "", typed: true }, null); return null; }
    if (!res || res.ok === false) { say(esc((res && res.error) || t("offline"))); return null; }
    const extra = (res.serial ? ` · ${esc(t("sn"))} ${esc(res.serial)}` : "") + (res.lot ? ` · ${esc(t("lot"))} ${esc(res.lot)}` : "");
    const its = res.items || [];
    if (its.length === 1) { say(`✓ ${esc(t("found"))}: <b>${esc(its[0].code)}</b> ${esc(its[0].desc)}${extra}`); if (o.onItem) o.onItem(its[0], res); return res; }
    if (its.length > 1) {
      say(`${esc(t("pick"))}<br>` + its.map((x, i) => `<a href="#" data-scan-i="${i}"><b>${esc(x.code)}</b></a> ${esc(x.desc)} <span style="opacity:.7">${esc(x.maker || "")} ${esc(x.pn || "")}</span>`).join("<br>"));
      if (box) box.querySelectorAll("[data-scan-i]").forEach((a) => { a.onclick = (e) => { e.preventDefault(); const it = its[+a.dataset.scanI]; say(`✓ ${esc(t("found"))}: <b>${esc(it.code)}</b> ${esc(it.desc)}${extra}`); if (o.onItem) o.onItem(it, res); }; });
      return res;
    }
    /* not in the inventory: the line is never blocked — the code goes on as a free item at once; a proposal chosen afterwards replaces it */
    const head = `<b>${esc(res.code)}</b> ${esc(t("notfound"))} ${esc(t("free"))}${extra}`;
    if (o.onFree) o.onFree({ part_no: res.code, maker: "", description: "", typed: true }, res);
    if (!res.ai) { say(head); return res; }
    say(`${head}<br><span data-scan-wait>✦ ${esc(t("searching"))}</span>`);
    let pr; try { pr = await be.propose(code, o.hint || ""); } catch (e) { pr = null; }
    if (box && !box.isConnected) return res;
    const parts = (pr && pr.ok && pr.parts) || [];
    if (!parts.length) { say(`${head}<br>✦ ${esc((pr && pr.ok === false && pr.error) || t("none"))}`); return res; }
    say(`${head}<br>` + parts.map((p, i) => `<div style="margin-top:8px;padding-top:8px;border-top:1px solid rgba(128,128,128,.35)">✦ <b>${esc([p.maker, p.part_no].filter(Boolean).join(" "))}</b> ${chip(p.match)}<br>${esc(p.description)}${p.note ? `<br><small>${esc(t("verify"))}: ${esc(p.note)}</small>` : ""}${/^https:\/\//i.test(p.url || "") ? `<br><small>${esc(t("src"))}: <a href="${esc(p.url)}" target="_blank" rel="noopener noreferrer nofollow">${esc(p.site || p.url)}</a></small>` : ""}<br><button type="button" data-scan-use="${i}" style="margin-top:6px;font:600 14px/1.2 inherit;padding:8px 14px;border-radius:9px;border:1px solid ${GOLD};background:${GOLD};color:${NAVY};cursor:pointer">${esc(t("use"))}</button></div>`).join("")
      + (pr.summary ? `<div style="margin-top:8px"><small>${esc(pr.summary)}</small></div>` : ""));
    if (box) box.querySelectorAll("[data-scan-use]").forEach((b) => { b.onclick = () => { const p = parts[+b.dataset.scanUse]; if (o.onFree) o.onFree(p, res); box.querySelectorAll("[data-scan-use]").forEach((x) => { x.style.opacity = x === b ? "1" : ".45"; }); }; });
    return res;
  }
  async function part(o) { const code = await scan(); if (!code) return null; return resolve(code, o); }

  /* ---------------------------------------------------------------- 📷 beside the fields */
  const fire = (inp, names) => names.forEach((n) => inp.dispatchEvent(new Event(n, { bubbles: true })));
  const setVal = (inp, v) => { inp.value = v; fire(inp, ["input", "change"]); };
  const byId = (id) => (id ? document.getElementById(id) : null);
  const PORTAL_FIELDS = [["#lf-q", "part"], ['textarea[name="serials"]', "serial"], ['textarea[name^="sn["]', "serial"], ['input[name="lot_no"]', "lot"], ["#ob-desc", "code"]];
  const PORTAL_SEARCH = ["inventory", "warehouse_stock", "inv_equipment", "delivery_notes", "inventory_item"];
  function attach(inp, mode) {
    if (!inp || inp.dataset.scanOn || inp.readOnly || inp.disabled || inp.type === "hidden") return; inp.dataset.scanOn = "1";
    const b = document.createElement("button"); b.type = "button"; b.textContent = "📷"; b.title = t("btn"); b.setAttribute("aria-label", t("btn")); b.className = "scan-btn";
    b.style.cssText = `flex:none;width:auto;min-width:44px;height:${inp.tagName === "TEXTAREA" ? "44px" : "auto"};margin:0 0 0 6px;padding:6px 10px;border-radius:10px;border:1px solid ${GOLD};background:${NAVY};color:#fff;font-size:18px;line-height:1;cursor:pointer;vertical-align:top`;
    /* field and button travel together: one wrapper takes the place of the field in its row, so a row of two fields stays a row of two */
    const par = inp.parentElement, cs = getComputedStyle(inp), flexRow = par && /flex/.test(getComputedStyle(par).display);
    const w = document.createElement("span"); w.className = "scan-wrap"; w.style.cssText = "display:flex;align-items:stretch;min-width:0;" + (flexRow ? `flex:${cs.flexGrow} ${cs.flexShrink} ${cs.flexBasis};min-width:${inp.style.minWidth || "0"}` : "width:100%");
    ["marginTop", "marginBottom"].forEach((k) => { if (inp.style[k]) { w.style[k] = inp.style[k]; inp.style[k] = "0"; } });
    inp.insertAdjacentElement("beforebegin", w); w.append(inp, b); inp.style.flex = "1 1 0"; inp.style.minWidth = "0"; inp.style.width = "auto";
    let box = null; const need = () => { if (!box) { box = document.createElement("div"); box.className = "scan-box hint"; box.style.cssText = "margin:6px 0;font-size:13px;line-height:1.45"; w.insertAdjacentElement("afterend", box); } return box; };
    b.onclick = async () => {
      if (mode === "serial") { const single = inp.tagName !== "TEXTAREA"; const r = await scan({ many: !single }); if (!r) return; const list = (single ? [r] : r).map((c) => { const p = local(c); return p.serial || p.code; });
        if (single) setVal(inp, list[0]); else { const have = inp.value.split(/[\n,;]+/).map((x) => x.trim()).filter(Boolean); list.forEach((c) => { if (!have.includes(c)) have.push(c); }); setVal(inp, have.join("\n")); } return; }
      const code = await scan(); if (!code) return;
      if (mode === "lot") { const p = local(code); return setVal(inp, p.lot || p.code); }
      if (mode === "append") return setVal(inp, (inp.value.trim() ? inp.value.trim() + " " : "") + local(code).code);   // a question to the assistant: the code is added to what was typed
      if (mode !== "part") return setVal(inp, local(code).code);
      const d = inp.dataset, desc = byId(d.scanDesc || "lf-desc"), mk = byId(d.scanMaker || "lf-maker"), pn = byId(d.scanPn || "lf-pn");
      await resolve(code, { box: need(), onItem: (it) => setVal(inp, it.code),
        onFree: (p) => { if (pn && !pn.readOnly) pn.value = p.part_no || ""; if (mk && !mk.readOnly && (p.maker || !p.typed)) mk.value = p.maker || ""; if (desc && (p.description || !desc.value.trim())) desc.value = p.description || (p.typed ? "" : desc.value); if (!desc && !pn) setVal(inp, p.part_no || ""); } });
    };
  }
  function decorate(root) {
    (root || document).querySelectorAll("[data-scan]").forEach((i) => attach(i, i.dataset.scan || "code"));
    if (!P()) return;   // the rest only on the portal pages, on a phone or tablet
    PORTAL_FIELDS.forEach(([sel, mode]) => document.querySelectorAll(sel).forEach((i) => attach(i, mode)));
    if (PORTAL_SEARCH.includes(P().page)) document.querySelectorAll('form[method="get"] input[name="q"]').forEach((i) => attach(i, "code"));
  }
  function watch() {
    if (P() && !(window.matchMedia && matchMedia("(pointer: coarse)").matches)) return;   // desks keep their USB scanner: it types into the field by itself
    let raf = 0; const run = () => { raf = 0; try { decorate(); } catch (e) {} }; run();
    new MutationObserver(() => { if (!raf) raf = requestAnimationFrame(run); }).observe(document.body, { childList: true, subtree: true });
  }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", watch); else watch();

  return { scan, resolve, part, local, attach, decorate, t };
})();
window.scanBarcode = (o) => SCAN.scan(o);
