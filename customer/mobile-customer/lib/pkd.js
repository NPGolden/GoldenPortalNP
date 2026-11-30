/* R97-296 — "add this device" (passkey) survives leaving the app for the authenticator.
 * Android often redraws or restarts the app when the user comes back from another app; the form used to come back empty.
 * Kept on this device for 15 minutes: the device name and the fact that the code was asked. The authenticator code is NEVER kept. */
window.PKD = (function () {
  "use strict";
  const TTL = 15 * 60 * 1000; let K = "gas.pkdraft";
  const L = {
    en: "Open your authenticator, read the code and come back — the name stays here. Type the code and press the button below.",
    el: "Ανοίξτε την εφαρμογή ελέγχου ταυτότητας, δείτε τον κωδικό και επιστρέψτε — το όνομα παραμένει εδώ. Γράψτε τον κωδικό και πατήστε το κουμπί από κάτω.",
    it: "Apri l'app di autenticazione, leggi il codice e torna qui — il nome resta. Scrivi il codice e premi il pulsante qui sotto.",
    uk: "Відкрийте застосунок автентифікації, прочитайте код і поверніться — назва залишиться тут. Введіть код і натисніть кнопку нижче.",
    bg: "Отворете приложението за удостоверяване, вижте кода и се върнете — името остава тук. Въведете кода и натиснете бутона отдолу.",
    ka: "გახსენით ავთენტიფიკატორი, ნახეთ კოდი და დაბრუნდით — სახელი აქ რჩება. ჩაწერეთ კოდი და დააჭირეთ ქვემოთ მოცემულ ღილაკს."
  };
  const hint = () => { let l = "en"; try { l = String(I18N.get() || "en").slice(0, 2); } catch (e) {} return L[l] || L.en; };
  function get() { try { const d = JSON.parse(localStorage.getItem(K) || "null"); if (d && typeof d === "object" && Date.now() - (+d.at || 0) < TTL) return d; localStorage.removeItem(K); } catch (e) {} return null; }
  function save(name, row) { try { name = String(name || "").slice(0, 80); if (!name && !row) { localStorage.removeItem(K); return; } localStorage.setItem(K, JSON.stringify({ n: name, r: row ? 1 : 0, at: Date.now() })); } catch (e) {} }
  function clear() { try { localStorage.removeItem(K); } catch (e) {} }
  const parts = (root) => { root = root || document; return { name: root.querySelector("#pkname"), code: root.querySelector("#pkcode"), row: root.querySelector("#pkcoderow") }; };
  const rowOpen = (row) => !!row && !row.hidden && !row.classList.contains("hidden");
  function openRow(p, focus) {
    if (!p.row) return; p.row.classList.remove("hidden"); p.row.hidden = false;
    if (!p.row.querySelector(".pkd-hint")) { const s = document.createElement("div"); s.className = "pkd-hint muted meta"; s.style.cssText = "font-size:12px;margin:4px 0 8px"; s.textContent = hint(); p.row.appendChild(s); }
    if (focus && p.code) { try { p.code.focus({ preventScroll: false }); p.row.scrollIntoView({ block: "center" }); } catch (e) {} }
  }
  /** Called when the screen with the form is drawn: puts the kept name back, opens the code row if it was open, keeps following what is typed. */
  function attach(root, key) {
    if (key) K = key + ".pkdraft"; const p = parts(root); if (!p.name) return; const d = get();
    if (d) { if (d.n && !p.name.value) p.name.value = d.n; if (d.r) openRow(p, true); }
    p.name.addEventListener("input", () => save(p.name.value, rowOpen(p.row)));
  }
  /** The portal asked for the authenticator code: open the row, keep the draft, put the cursor in the code box. */
  function ask(root) { const p = parts(root); if (!p.name) return; openRow(p, true); save(p.name.value, true); }
  function done(root) { clear(); const p = parts(root); if (p.name) p.name.value = ""; if (p.code) p.code.value = ""; if (p.row) { p.row.classList.add("hidden"); if (p.row.tagName === "LABEL") p.row.hidden = true; } }
  /** True while the form is on the screen and in use — the app must not redraw the screen under the user's fingers. */
  function busy() { const p = parts(document); if (!p.name) return false; return rowOpen(p.row) || !!p.name.value || !!(p.code && p.code.value); }
  return { get, clear, attach, ask, done, busy, pending: () => !!get() };
})();
