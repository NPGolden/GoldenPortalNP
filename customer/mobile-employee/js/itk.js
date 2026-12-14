/* Golden A/S — IT support in the staff apps (GAS-CP-R97-402): my IT tickets, how far each one is, a new ticket, my answer, closing or opening again.
 * Read model GET /it-tickets?view=open|closed (list) and GET /it-tickets/{id} (one ticket with its steps, conversation and history).
 * POST /it-tickets {title, description, category} · POST /it-tickets/{id}/comment {body} · POST /it-tickets/{id}/update {status, priority, note}.
 * The priority is set by the IT department only; the rules are those of the portal. Everything needs a connection (nothing is queued), files are attached on the portal. */
window.ITK = (() => {
  const L = {
    en: { title: "IT support", hint: "Your IT tickets and their progress", n_open: "{n} open", open: "Open", closed: "Closed", none: "No IT tickets here.", neu: "+ New IT ticket", what: "What is it about", desc: "Describe the problem: what you were doing, what you see, since when", cat: "Category", send: "Send", prio_it: "The priority is set by the IT department.", progress: "Progress", talk: "Conversation", hist: "History", reply: "Write an answer…", internal: "Internal note (IT only)", close: "It works — close", reopen: "Open again", by: "by", assigned: "Assigned to", nobody: "not assigned yet", offline: "No connection — try again when you have signal.", done: "Done", need: "Write a title and a description.", status: "Status", priority: "Priority", note: "Note / solution", save: "Save", work: "Work on the ticket (IT)", files: "{n} file(s) attached — open them on the portal.", from: "From", solution: "Solution" },
    el: { title: "Υποστήριξη IT", hint: "Τα αιτήματά σας προς το IT και η πορεία τους", n_open: "{n} ανοιχτά", open: "Ανοιχτά", closed: "Κλειστά", none: "Δεν υπάρχουν αιτήματα IT εδώ.", neu: "+ Νέο αίτημα IT", what: "Τι αφορά", desc: "Περιγράψτε το πρόβλημα: τι κάνατε, τι βλέπετε, από πότε", cat: "Κατηγορία", send: "Αποστολή", prio_it: "Η προτεραιότητα ορίζεται από το τμήμα IT.", progress: "Πορεία", talk: "Συνομιλία", hist: "Ιστορικό", reply: "Γράψτε απάντηση…", internal: "Εσωτερική σημείωση (μόνο IT)", close: "Λειτουργεί — κλείσιμο", reopen: "Άνοιγμα ξανά", by: "από", assigned: "Ανατέθηκε σε", nobody: "δεν έχει ανατεθεί ακόμη", offline: "Χωρίς σύνδεση — δοκιμάστε ξανά όταν έχετε σήμα.", done: "Έγινε", need: "Γράψτε τίτλο και περιγραφή.", status: "Κατάσταση", priority: "Προτεραιότητα", note: "Σημείωση / λύση", save: "Αποθήκευση", work: "Εργασία στο αίτημα (IT)", files: "{n} συνημμένα αρχεία — ανοίξτε τα στην πύλη.", from: "Από", solution: "Λύση" },
    it: { title: "Supporto IT", hint: "I tuoi ticket IT e il loro avanzamento", n_open: "{n} aperti", open: "Aperti", closed: "Chiusi", none: "Nessun ticket IT qui.", neu: "+ Nuovo ticket IT", what: "Di cosa si tratta", desc: "Descrivi il problema: cosa stavi facendo, cosa vedi, da quando", cat: "Categoria", send: "Invia", prio_it: "La priorità viene impostata dal reparto IT.", progress: "Avanzamento", talk: "Conversazione", hist: "Cronologia", reply: "Scrivi una risposta…", internal: "Nota interna (solo IT)", close: "Funziona — chiudi", reopen: "Riapri", by: "da", assigned: "Assegnato a", nobody: "non ancora assegnato", offline: "Nessuna connessione — riprova quando hai segnale.", done: "Fatto", need: "Scrivi un titolo e una descrizione.", status: "Stato", priority: "Priorità", note: "Nota / soluzione", save: "Salva", work: "Lavora sul ticket (IT)", files: "{n} file allegati — aprili sul portale.", from: "Da", solution: "Soluzione" },
    bg: { title: "ИТ поддръжка", hint: "Вашите ИТ заявки и техният напредък", n_open: "{n} отворени", open: "Отворени", closed: "Затворени", none: "Няма ИТ заявки тук.", neu: "+ Нова ИТ заявка", what: "За какво се отнася", desc: "Опишете проблема: какво правехте, какво виждате, откога", cat: "Категория", send: "Изпрати", prio_it: "Приоритетът се определя от ИТ отдела.", progress: "Напредък", talk: "Разговор", hist: "История", reply: "Напишете отговор…", internal: "Вътрешна бележка (само ИТ)", close: "Работи — затвори", reopen: "Отвори отново", by: "от", assigned: "Възложена на", nobody: "още не е възложена", offline: "Няма връзка — опитайте отново при сигнал.", done: "Готово", need: "Напишете заглавие и описание.", status: "Състояние", priority: "Приоритет", note: "Бележка / решение", save: "Запази", work: "Работа по заявката (ИТ)", files: "{n} прикачени файла — отворете ги в портала.", from: "От", solution: "Решение" },
    uk: { title: "ІТ-підтримка", hint: "Ваші ІТ-заявки та їхній перебіг", n_open: "{n} відкритих", open: "Відкриті", closed: "Закриті", none: "Тут немає ІТ-заявок.", neu: "+ Нова ІТ-заявка", what: "Про що йдеться", desc: "Опишіть проблему: що ви робили, що бачите, відколи", cat: "Категорія", send: "Надіслати", prio_it: "Пріоритет визначає ІТ-відділ.", progress: "Перебіг", talk: "Розмова", hist: "Історія", reply: "Напишіть відповідь…", internal: "Внутрішня нотатка (лише ІТ)", close: "Працює — закрити", reopen: "Відкрити знову", by: "від", assigned: "Призначено", nobody: "ще не призначено", offline: "Немає зв’язку — спробуйте ще раз, коли буде сигнал.", done: "Готово", need: "Напишіть заголовок і опис.", status: "Стан", priority: "Пріоритет", note: "Нотатка / рішення", save: "Зберегти", work: "Робота над заявкою (ІТ)", files: "{n} вкладених файлів — відкрийте їх на порталі.", from: "Від", solution: "Рішення" },
    ka: { title: "IT მხარდაჭერა", hint: "თქვენი IT ბილეთები და მათი მიმდინარეობა", n_open: "{n} ღია", open: "ღია", closed: "დახურული", none: "აქ IT ბილეთები არ არის.", neu: "+ ახალი IT ბილეთი", what: "რას ეხება", desc: "აღწერეთ პრობლემა: რას აკეთებდით, რას ხედავთ, როდიდან", cat: "კატეგორია", send: "გაგზავნა", prio_it: "პრიორიტეტს ადგენს IT განყოფილება.", progress: "მიმდინარეობა", talk: "საუბარი", hist: "ისტორია", reply: "დაწერეთ პასუხი…", internal: "შიდა შენიშვნა (მხოლოდ IT)", close: "მუშაობს — დახურვა", reopen: "ხელახლა გახსნა", by: "ავტორი", assigned: "მინიჭებულია", nobody: "ჯერ არ არის მინიჭებული", offline: "კავშირი არ არის — სცადეთ ხელახლა სიგნალის დროს.", done: "შესრულდა", need: "დაწერეთ სათაური და აღწერა.", status: "სტატუსი", priority: "პრიორიტეტი", note: "შენიშვნა / გადაწყვეტა", save: "შენახვა", work: "ბილეთზე მუშაობა (IT)", files: "{n} მიმაგრებული ფაილი — გახსენით პორტალზე.", from: "ვისგან", solution: "გადაწყვეტა" },
  };
  const lang = () => { try { const l = String(I18N.get() || "en").slice(0, 2); return L[l] ? l : "en"; } catch (e) { return "en"; } };
  const tt = (k, v) => { let s = (L[lang()] || L.en)[k] || L.en[k] || k; if (v) Object.keys(v).forEach((x) => { s = s.replace("{" + x + "}", v[x]); }); return s; };
  const esc = (s) => String(s == null ? "" : s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
  const when = (s) => { if (!s) return ""; try { return new Date(String(s).slice(0, 10) + "T12:00:00").toLocaleDateString(I18N.get(), { day: "numeric", month: "short" }) + " " + String(s).slice(11, 16); } catch (e) { return String(s).slice(0, 16).replace("T", " "); } };
  const msg = (e) => (e && [403, 404, 409, 422, 429].includes(e.status)) ? String(e.message || "").replace(/\s*\((GET|POST) [^)]*\)$/, "") : tt("offline");
  const stCls = { open: "amber", in_progress: "", waiting_customer: "red", resolved: "green", closed: "grey" }, prCls = { urgent: "red", high: "amber", normal: "", low: "grey" };
  const chips = (t) => `<span class="chip ${stCls[t.status] || ""}">${esc(t.status_label)}</span> <span class="chip ${prCls[t.priority] || ""}">${esc(t.priority_label)}</span>`;
  let view = "open", last = null, lastErr = "", busy = false;
  async function load(v) { try { last = await API.itList(v || view); lastErr = ""; return last; } catch (e) { lastErr = msg(e); return null; } }

  function listHtml(p) {
    const seg = `<div class="seg"><button data-itv="open" class="${view === "open" ? "on" : ""}">${tt("open")}</button><button data-itv="closed" class="${view === "closed" ? "on" : ""}">${tt("closed")}</button></div>`;
    const head = `<button class="btn gold" data-itgo="#/it?new=1">${tt("neu")}</button>${seg}`;
    if (!p) return head + `<p class="list-empty">${esc(lastErr || tt("none"))}</p>`;
    if (!p.items || !p.items.length) return head + `<p class="list-empty">${tt("none")}</p>`;
    return head + p.items.map((t) => `<div class="card tap ${t.status === "resolved" || t.status === "closed" ? "c-green" : (t.status === "waiting_customer" || t.priority === "urgent" ? "c-red" : "c-gold")}" data-itgo="#/it?id=${+t.id}">
      <div class="t">${esc(t.title)} <small>${esc(t.no)}</small></div>
      <div class="s" style="margin-top:4px">${chips(t)} <span class="chip grey">${esc(t.category_label)}</span></div>
      <div class="s muted" style="margin-top:4px">${esc(when(t.created_at))}${p.all && !t.mine ? ` • ${tt("from")} ${esc(t.created_name)}` : ""} • ${t.assignee ? esc(t.assignee) : tt("nobody")}${t.comments ? ` • 💬 ${+t.comments}` : ""}</div></div>`).join("");
  }
  /* The progress of one ticket: five steps, the ones done in green, the present one in gold. */
  function stepsHtml(st) {
    return `<div style="margin:6px 0 2px">` + st.map((s, i) => `<div style="display:flex;gap:10px;align-items:flex-start">
      <div style="display:flex;flex-direction:column;align-items:center"><span style="width:22px;height:22px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:#fff;background:${s.now ? "var(--gold)" : (s.done ? "var(--green)" : "#C9CFD9")}">${s.done && !s.now ? "✓" : i + 1}</span>${i < st.length - 1 ? `<span style="width:2px;height:22px;background:${st[i + 1].done ? "var(--green)" : "#C9CFD9"}"></span>` : ""}</div>
      <div class="s" style="padding-top:2px"><b${s.done ? "" : ' class="muted"'}>${esc(s.label)}</b>${s.who ? ` ${esc(s.who)}` : ""}${s.at ? ` <span class="muted">• ${esc(when(s.at))}</span>` : ""}</div></div>`).join("") + `</div>`;
  }
  function oneHtml(d) {
    const t = d.ticket, c = d.can || {};
    const talk = d.comments.length ? d.comments.map((m) => `<div class="card ${m.internal ? "c-amber" : (m.mine ? "c-gold" : "c-navy")}" style="margin:6px 0"><div class="s muted">${esc(m.author)} • ${esc(when(m.at))}${m.internal ? ` • 🔒 ${tt("internal")}` : ""}</div><div class="s" style="white-space:pre-wrap;margin-top:4px">${esc(m.body)}</div></div>`).join("") : "";
    const work = c.work ? `<details class="card c-navy"><summary><b>${tt("work")}</b></summary>
      <label>${tt("status")}</label><select id="it-st">${d.statuses.map((x) => `<option value="${esc(x.k)}"${x.k === t.status ? " selected" : ""}>${esc(x.label)}</option>`).join("")}</select>
      <label>${tt("priority")}</label><select id="it-pr">${d.priorities.map((x) => `<option value="${esc(x.k)}"${x.k === t.priority ? " selected" : ""}>${esc(x.label)}</option>`).join("")}</select>
      <label>${tt("assigned")}</label><select id="it-as"><option value="0">—</option>${d.team.map((x) => `<option value="${+x.id}"${x.name === t.assignee ? " selected" : ""}>${esc(x.name)}</option>`).join("")}</select>
      <label>${tt("note")}</label><textarea id="it-note" rows="2" maxlength="4000"></textarea><button class="btn navy" id="it-save">${tt("save")}</button></details>` : "";
    return `<div class="card c-gold"><div class="t">${esc(t.title)} <small>${esc(t.no)}</small></div><div class="s" style="margin-top:4px">${chips(t)} <span class="chip grey">${esc(t.category_label)}</span></div>
        <div class="s" style="white-space:pre-wrap;margin-top:8px">${esc(t.description)}</div>${t.files ? `<div class="s muted" style="margin-top:6px">📎 ${tt("files", { n: +t.files })}</div>` : ""}
        ${t.resolution ? `<div class="note" style="margin-top:8px"><b>${tt("solution")}:</b> ${esc(t.resolution)}</div>` : ""}</div>
      <div class="card"><div class="t">${tt("progress")}</div>${stepsHtml(d.steps)}<div class="s muted">${tt("assigned")}: ${t.assignee ? esc(t.assignee) : tt("nobody")}</div></div>
      <p id="it-err" class="note red hidden"></p>
      ${c.close || c.reopen ? `<div class="row2">${c.close ? `<button class="btn gold" data-itst="closed">✓ ${tt("close")}</button>` : ""}${c.reopen ? `<button class="btn line" data-itst="open">↺ ${tt("reopen")}</button>` : ""}</div>` : ""}
      ${work}
      <h2>${tt("talk")}</h2>${talk}
      ${c.comment ? `<textarea id="it-body" rows="3" maxlength="8000" placeholder="${esc(tt("reply"))}"></textarea>${c.work ? `<label style="display:flex;gap:8px;align-items:center;font-weight:400"><input type="checkbox" id="it-int" style="width:auto"> ${tt("internal")}</label>` : ""}<button class="btn gold" id="it-send">${tt("send")}</button>` : ""}
      <details style="margin-top:10px"><summary>${tt("hist")} (${d.events.length})</summary>${d.events.slice().reverse().map((e) => `<div class="s muted">• ${esc(when(e.at))} — <b>${esc(e.label)}</b>${e.by ? ` ${tt("by")} ${esc(e.by)}` : ""}${e.note ? ` — ${esc(e.note)}` : ""}</div>`).join("")}</details>`;
  }
  function newHtml(meta) {
    const cats = (meta && meta.categories) || [];
    return `<label>${tt("what")} *</label><input id="it-title" maxlength="160">
      <label>${tt("cat")}</label><select id="it-cat">${cats.map((x) => `<option value="${esc(x.k)}"${x.k === "other" ? " selected" : ""}>${esc(x.label)}</option>`).join("")}</select>
      <label>${tt("desc")} *</label><textarea id="it-desc" rows="6" maxlength="7900"></textarea>
      <p class="muted">ℹ ${tt("prio_it")}</p><p id="it-err" class="note red hidden"></p><button class="btn gold" id="it-new">${tt("send")}</button>`;
  }
  const go = (root) => root.addEventListener("click", (ev) => { const g = ev.target.closest("[data-itgo]"); if (g) location.hash = g.dataset.itgo; });
  const fail = (root, m) => { busy = false; const er = root.querySelector("#it-err"); if (er) { er.textContent = m; er.classList.remove("hidden"); er.scrollIntoView({ block: "center" }); } else UI.toast(m); };
  const redraw = (root, d) => { busy = false; const box = root.querySelector("#it-box") || document.getElementById("it-box"); if (box) box.innerHTML = oneHtml(d); UI.toast(tt("done")); };

  async function page(q) {
    q = q || {};
    if (q.new) {
      UI.chrome(true, tt("title"), "more", true); if (!last) await load();
      return { html: `<div id="it-box">${newHtml(last)}</div>`, bind(root) {
        root.querySelector("#it-new").onclick = async () => {
          if (busy) return; const title = root.querySelector("#it-title").value.trim(), desc = root.querySelector("#it-desc").value.trim(); if (!title || !desc) return fail(root, tt("need"));
          busy = true; try { const d = await API.itNew({ title, description: desc, category: root.querySelector("#it-cat").value }); busy = false; last = null; UI.toast(tt("done")); location.replace("#/it?id=" + (+d.ticket.id)); } catch (e) { fail(root, msg(e)); }
        };
      } };
    }
    if (q.id) {
      UI.chrome(true, tt("title"), "more", true); let d = null, err = "";
      try { d = await API.itOne(+q.id); } catch (e) { err = msg(e); }
      if (!d) return { html: `<p class="list-empty">${esc(err)}</p>`, bind() {} };
      return { html: `<div id="it-box">${oneHtml(d)}</div>`, bind(root) {
        root.addEventListener("click", async (ev) => {
          if (busy) return; const id = +q.id, b = ev.target.closest("button"); if (!b) return;
          try {
            if (b.dataset.itst) { busy = true; redraw(root, await API.itUpdate(id, { status: b.dataset.itst })); last = null; }
            else if (b.id === "it-send") { const body = root.querySelector("#it-body").value.trim(); if (!body) return; busy = true; const i = root.querySelector("#it-int"); redraw(root, await API.itComment(id, { body, internal: !!(i && i.checked) })); }
            else if (b.id === "it-save") { busy = true; redraw(root, await API.itUpdate(id, { status: root.querySelector("#it-st").value, priority: root.querySelector("#it-pr").value, assigned_to: +root.querySelector("#it-as").value, note: root.querySelector("#it-note").value.trim() })); last = null; }
          } catch (e) { fail(root, msg(e)); }
        });
      } };
    }
    UI.chrome(true, tt("title"), "more", true);
    const p = await load();
    return { html: `<div id="it-box">${listHtml(p)}</div>`, bind(root) {
      go(root);
      root.addEventListener("click", async (ev) => { const b = ev.target.closest("[data-itv]"); if (!b || busy) return; view = b.dataset.itv; busy = true; const r = await load(); busy = false; const box = document.getElementById("it-box"); if (box) box.innerHTML = listHtml(r); });
    } };
  }
  /** Card for the «More» screen: for everybody, with the number of open tickets once known. */
  function moreCard() {
    load("open").then((p) => { const el = document.getElementById("itk-more-n"); if (el && p) { el.textContent = p.open ? tt("n_open", { n: p.open }) : tt("hint"); const c = el.closest(".card"); if (c) c.style.display = p.enabled === false ? "none" : ""; } });
    return `<div class="card tap c-gold" data-go="#/it"><div class="t">🖥 ${tt("title")}</div><div class="s muted" id="itk-more-n">${tt("hint")}</div></div>`;
  }
  return { page, moreCard };
})();
