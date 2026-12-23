/* Golden A/S Service app — Reports (portal contract v0.5.0).
 * Field Service Report = portal form SF-GLD-014 (fsr_save_from_post): header (Report No, Date, Customer, Vessel, Location |
 * PIC, Position, Mobile, Email) · Tasks 1…20, each with Description, Spare Parts (≤3, Type W/G/I), Open Issues (one per line)
 * and ≤3 time lines (Engineer, Specialty, Start, End, Type WT/TT/NC) · Hours summary per engineer · Submitted by Golden A/S ·
 * Customer acceptance (electronically in the portal — name, time, IP — or signed on the phone → accepted at once).
 * Inspection report = portal form SF-GLD-020 (isr_save_from_post): subject, class/flag, builder/year, hull no, objective,
 * findings, risks; one item per inspected system (condition found, checklist Q/A from the question bank, class regs, risk
 * level none…critical, risk analysis, actions). Submitted from the app → status "checking"; the PM issues it in the portal.
 * The portal assigns the numbers (YYYYMMDD+initials+HHMM / ISR-YYYYMMDD-INI-NN), builds the PDF, creates the accounting lines. */
window.REPORTS = (() => {
  const t = I18N.t; const S = () => SCREENS; const esc = (x) => S().esc(x);
  const PART_TYPES = [["I", "part.invoice"], ["W", "part.warranty"], ["G", "part.goodwill"]];
  const TIME_TYPES = [["WT", "rep.wt"], ["TT", "rep.tt"], ["NC", "rep.nc"]];
  const RISK = ["none", "low", "medium", "high", "critical"];
  const M = () => S().ctx.master || {};
  // R95-004: why a line is not chargeable — chosen by the engineer, shown only for NC lines
  const NC_REASONS = () => M().nc_reasons || { warranty: "Warranty", goodwill: "Goodwill", internal: "Internal", training: "Training", rework: "Rework", other: "Other" };
  document.addEventListener("change", (e) => { if (e.target && e.target.classList && e.target.classList.contains("lt")) { const r = e.target.parentNode.querySelector(".lr"); if (r) r.classList.toggle("hidden", e.target.value !== "NC"); } });
  const lim = () => ({ lines: M().max_lines || 3, parts: M().max_parts || 3, photos: M().max_photos || 9 });
  const mins = (hhmm) => { const [h, m] = (hhmm || "0:0").split(":").map(Number); return (h || 0) * 60 + (m || 0); };
  const hm = (m) => `${Math.floor(m / 60)}:${String(Math.round(m % 60)).padStart(2, "0")}`;
  const dur = (l) => l.hours != null && !l.start ? Math.round(l.hours * 60) : Math.max(0, mins(l.end) - mins(l.start));
  const me = () => S().ctx.me;
  const engineers = () => M().engineers && M().engineers.length ? M().engineers : [{ id: me().uid, name: me().name, discipline: me().discipline }];
  const engName = (eid, fallback) => ((engineers().find((e) => +e.id === +eid) || {}).name) || fallback || (+eid === me().uid ? me().name : "");
  const specialties = () => M().specialties || ["Service Engineer"];
  // R94-003: discipline + rate card labels from the portal (the value stays the discipline name)
  const specOptions = () => (M().specialty_options && M().specialty_options.length ? M().specialty_options : specialties().map((n) => ({ name: n, label: n })));
  const newLine = (eid, start, end, type) => ({ engineer_id: eid, engineer: engName(eid), specialty: specialties()[0], start: start || "08:00", end: end || "17:00", type: type || "WT" });
  const newTask = () => ({ description: "", parts: [], issues: [], times: [newLine(me().uid)], equipment_id: null });
  const sysBank = (name) => { const b = M().isr_bank || {}; const k = String(name || "").toLowerCase(); return (b[k] || []).map((q) => ({ q, a: "" })); };
  const newItem = (sys) => ({ system_id: sys ? sys.id || null : null, system_name: sys ? sys.name : "", condition_found: "", checklist: sysBank(sys && sys.name), class_regs: "", risk_level: "none", risk_analysis: "", actions: "", equipment_id: null });
  const blank = (kind, tk, q) => { const vs = S().ctx.vessels; const v = vs.find((x) => x.id === (tk ? tk.vessel_id : (q.vessel ? +q.vessel : (vs[0] || {}).id))) || {};
    const eq = q.equipment ? S().ctx.equipment.find((e) => e.id === +q.equipment) : null;
    const f = { id: DB.uuid(), kind, status: "draft", type: "internal", mode: "project",   // R72-008: every report belongs to a project
      vessel_id: v.id, vessel: v.name || "", customer: v.customer || "", location: v.yard || "", pic: "", pic_position: "", pic_mobile: "", pic_email: "",
      project_id: tk ? tk.project_id : (q.project ? +q.project : (S().ctx.projects.find((p) => p.vessel_id === v.id) || {}).id || null), subproject_id: tk ? tk.subproject_id : (q.sub ? +q.sub : null), ticket_id: tk ? tk.id : null,
      tasks: [{ ...newTask(), description: tk ? tk.title + (tk.description ? "\n" + tk.description : "") : "", issues: tk && tk.open_issues ? [...tk.open_issues] : [], equipment_id: eq ? eq.id : null }],
      subject: tk ? tk.title : "", class_flag: "", builder_year: "", hull_no: "", objective: "", findings: "", risks: "", items: [],
      acceptance: "portal", signer: "", signer_role: "", signature: null };
    if (kind === "inspection") { const name = tk && tk.system ? tk.system : eq ? eq.system : ""; const sys = name ? ((M().isr_systems || []).find((s) => s.name.toLowerCase() === name.toLowerCase()) || { id: tk && tk.system_id || 0, name }) : null; f.items = sys ? [newItem(sys)] : []; if (eq && f.items[0]) f.items[0].equipment_id = eq.id; }
    return f; };

  /** hours summary per engineer (name + specialty) from all task time lines — mirrors the portal's fsr summary block */
  function summary(f) {
    if (f.summary && f.summary.rows && f.status !== "draft") return { rows: f.summary.rows.map((r) => ({ ...r, wt: r.wt * 60, tt: r.tt * 60, nc: (r.nc || 0) * 60 })), tot: { wt: f.summary.wt * 60, tt: f.summary.tt * 60, nc: (f.summary.nc || 0) * 60 } };
    const m = {}; (f.tasks || []).forEach((tk) => (tk.times || []).forEach((l) => { const name = l.engineer || engName(l.engineer_id); const k = name + "|" + (l.specialty || ""); m[k] = m[k] || { engineer: name, specialty: l.specialty, wt: 0, tt: 0, nc: 0 }; m[k][l.type === "TT" ? "tt" : l.type === "NC" ? "nc" : "wt"] += dur(l); }));
    const rows = Object.values(m); const tot = rows.reduce((a, r) => ({ wt: a.wt + r.wt, tt: a.tt + r.tt, nc: a.nc + r.nc }), { wt: 0, tt: 0, nc: 0 }); return { rows, tot };
  }

  // ---------------------------------------------------------------- list
  let filter = "all";
  async function list() {
    UI.chrome(true, t("rep.title"), "fsr");
    const all = (await DB.all("fsr")).filter((f) => filter === "all" || (f.kind || "service") === filter).sort((a, b) => (b.date || "").localeCompare(a.date || "") || String(b.number || "").localeCompare(String(a.number || "")));
    const drafts = all.filter((f) => f.status === "draft" || f.status === "queued"), sent = all.filter((f) => f.status !== "draft" && f.status !== "queued");
    const stl = (s) => t("rst." + s) === "rst." + s ? s : t("rst." + s);
    const card = (f) => { const kind = f.kind || "service"; const sm = summary(f); const tk = f.ticket_id ? S().ticketNo(f.ticket_id) : "";
      const cls = f.status === "draft" ? "c-gold" : f.status === "accepted" || f.status === "issued" ? "c-green" : f.status === "rejected" ? "c-red" : kind === "inspection" ? "c-grey" : "c-amber";
      return `<div class="card tap ${cls}" data-go="#/fsr/${esc(f.id)}"><div class="t">${esc(f.number || t("rep.draft"))}${f.rev && f.status !== "draft" ? ` <span class="muted">${esc(f.rev)}</span>` : ""} <small>${kind === "inspection" ? "SF-GLD-020" : f.type === "external" ? "EXT" : "SF-GLD-014"} • ${esc(stl(f.status))}</small></div><div class="s">${esc(f.vessel || S().vesselName(f.vessel_id))} • ${S().fmt(f.date)}${kind === "inspection" && f.subject ? ` • ${esc(f.subject)}` : ""}</div>
        <div class="s muted">${kind === "inspection" ? `${(f.items || []).length} ${t("ins.systems").toLowerCase()} • ${esc(S().subName(f.subproject_id))}` : `${(f.tasks || []).length} ${t("rep.tasks").toLowerCase()} • ${sm.rows.length} ${t("rep.engineers").toLowerCase()} • ${hm(sm.tot.wt + sm.tot.tt + sm.tot.nc)} h${tk ? ` • ${esc(tk)}` : ""} ${f.invoicing && f.invoicing !== "none" ? S().stChip(f.invoicing) : ""}`}</div></div>`; };
    return { html: `<div class="row2"><button class="btn gold" data-go="#/fsr/new">${t("rep.newsr")}</button><button class="btn navy" data-go="#/fsr/new?kind=inspection">${t("rep.newins")}</button></div>
      <div class="seg">${["all", "service", "inspection"].map((k) => `<button data-f="${k}" class="${filter === k ? "on" : ""}">${t("rep.f_" + k)}</button>`).join("")}</div>
      <h2>${t("fsr.drafts")} (${drafts.length})</h2>${drafts.map(card).join("") || `<p class="muted">—</p>`}<h2>${t("fsr.submitted")}</h2>${sent.map(card).join("") || `<p class="muted">—</p>`}`,
      bind(root) { UI.goLinks(root); root.querySelectorAll(".seg button").forEach((b) => b.onclick = () => { filter = b.dataset.f; UI.render(); }); } };
  }

  // ---------------------------------------------------------------- read-only views (mirror the portal PDFs)
  const kv = (k, v) => `<div class="kv"><b>${k}</b><span class="v">${v || "—"}</span></div>`;
  const pdfLink = (f) => f.pdf_file_id ? `<a class="btn line sm" href="${API.documentUrl(f.pdf_file_id)}" target="_blank" rel="noopener">${t("rep.openpdf")}</a>` : "";
  function view(f) {
    const sm = summary(f);
    return `${kv(t("rep.reportno"), esc(f.number) + (f.rev ? ` <span class="muted">${esc(f.rev)}</span>` : ""))}${kv(t("fsr.date"), S().fmt(f.date))}${kv(t("rep.customer"), esc(f.customer))}${kv(t("fsr.vessel"), esc(f.vessel || S().vesselName(f.vessel_id)))}${kv(t("rep.location"), esc(f.location))}
      ${kv(t("rep.pic"), esc(f.pic))}${kv(t("rep.position"), esc(f.pic_position))}${kv(t("rep.mobile"), esc(f.pic_mobile))}${kv("E-mail", esc(f.pic_email))}${kv(t("fsr.project"), esc(S().projName(f.project_id)) + (f.subproject_id ? " • " + esc(S().subName(f.subproject_id)) : ""))}${f.ticket_id ? kv(t("fsr.ticket"), esc(S().ticketNo(f.ticket_id))) : ""}
      <h2>${t("rep.hours")}</h2><div class="overflow"><table class="week"><tr><th style="text-align:left">${t("rep.engineer")}</th><th style="text-align:left">${t("rep.specialty")}</th><th>WT</th><th>TT</th><th>NC</th><th>${t("rep.total")}</th></tr>
      ${sm.rows.map((r) => `<tr><td>${esc(r.engineer)}</td><td>${esc(r.specialty)}</td><td>${hm(r.wt)}</td><td>${hm(r.tt)}</td><td>${hm(r.nc)}</td><td><b>${hm(r.wt + r.tt + r.nc)}</b></td></tr>`).join("")}<tr><td><b>${t("rep.total")}</b></td><td></td><td><b>${hm(sm.tot.wt)}</b></td><td><b>${hm(sm.tot.tt)}</b></td><td><b>${hm(sm.tot.nc)}</b></td><td><b>${hm(sm.tot.wt + sm.tot.tt + sm.tot.nc)}</b></td></tr></table></div>
      ${(f.tasks || []).map((tk, i) => `<h2>${t("rep.task")} ${tk.seq || i + 1}</h2><div class="card c-grey"><div class="s" style="white-space:pre-wrap">${esc(tk.description)}</div>
        ${(tk.parts || []).length ? `<div class="s muted" style="margin-top:6px"><b>${t("rep.parts")}:</b> ${tk.parts.map((p) => `${esc(p.name)} <span class="chip">${esc(p.type)}</span>`).join(", ")}</div>` : ""}
        ${(tk.issues || []).length ? `<div class="s" style="margin-top:6px;color:var(--amber)"><b>${t("rep.issues")}:</b> ${tk.issues.map(esc).join("; ")}</div>` : ""}
        ${(tk.times || []).map((l) => `<div class="kv"><span>${esc(l.engineer || engName(l.engineer_id))} • ${esc(l.specialty)}</span><span class="v">${esc(l.start)}–${esc(l.end)} ${esc(l.type)} • ${hm(dur(l))}</span></div>`).join("")}</div>`).join("")}
      <!--cut--><h2>${t("rep.submitted")}</h2><p class="muted">${esc(f.submitted_by || me().name)} · ${f.submitted_at ? esc(String(f.submitted_at).replace("T", " ").slice(0, 16)) : "—"}</p>
      <h2>${t("fsr.sign")}</h2>${f.acceptance === "onsite" && f.signature ? `<img src="${f.signature}" style="max-width:260px;display:block;margin:8px auto">` : ""}${f.accepted_by ? `<p class="muted">${esc(f.accepted_by)} · ${esc(String(f.accepted_at || "").slice(0, 16))}${f.accepted_ip ? " · IP " + esc(f.accepted_ip) : ""}</p>` : f.acceptance === "onsite" && f.signer ? `<p class="muted" style="text-align:center">${esc(f.signer)}${f.signer_role ? ", " + esc(f.signer_role) : ""} · ${t("rep.signedphone")}</p>` : `<p class="muted">${t("rep.awaiting")}</p>`}
      ${f.invoicing && f.invoicing !== "none" ? kv(t("rep.invoicing"), S().stChip(f.invoicing)) : ""}
      <p class="muted">${f.status === "queued" ? t("rep.queued") : `PDF ${esc(f.number)} ${esc(f.rev || "")} — ${t("rep.archived")}`}</p>${pdfLink(f)}<p class="muted">WT: Working Time | TT: Travelling Time | NC: Not Chargeable · W: Warranty | G: Goodwill | I: Invoice</p>`;
  }
  function viewIsr(f) {
    const lv = (l) => `<span class="chip ${l === "critical" || l === "high" ? "red" : l === "medium" ? "amber" : l === "low" ? "grey" : "green"}">${esc(t("risk." + l))}</span>`;
    return `${kv(t("rep.reportno"), esc(f.number) + (f.rev ? ` <span class="muted">${esc(f.rev)}</span>` : ""))}${kv(t("fsr.date"), S().fmt(f.date))}${kv(t("ins.subject"), esc(f.subject))}${kv(t("rep.customer"), esc(f.customer))}${kv(t("fsr.vessel"), esc(f.vessel))}${kv(t("rep.location"), esc(f.location))}${kv(t("rep.pic"), esc(f.pic))}
      ${kv(t("ins.classflag"), esc(f.class_flag))}${kv(t("ins.builderyear"), esc(f.builder_year))}${kv(t("ins.hullno"), esc(f.hull_no))}${kv(t("fsr.project"), esc(S().projName(f.project_id)) + (f.subproject_id ? " • " + esc(S().subName(f.subproject_id)) : ""))}
      <h2>${t("ins.objective")}</h2><p class="txt">${esc(f.objective) || "—"}</p><h2>${t("ins.findings")}</h2><p class="txt">${esc(f.findings) || "—"}</p><h2>${t("ins.risks")}</h2><p class="txt">${esc(f.risks) || "—"}</p>
      ${(f.items || []).map((it, i) => `<h2>${i + 1}. ${esc(it.system_name)} ${lv(it.risk_level || "none")}</h2><div class="card c-grey">${kv(t("ins.condition"), esc(it.condition_found))}
        ${(it.checklist || []).length ? `<div class="s" style="margin-top:6px"><b>${t("ins.checklist")}</b>${it.checklist.map((c) => `<div class="kv"><span>${esc(c.q)}</span><span class="v">${esc(c.a) || "—"}</span></div>`).join("")}</div>` : ""}
        ${kv(t("ins.classregs"), esc(it.class_regs))}${kv(t("ins.riskanalysis"), esc(it.risk_analysis))}${kv(t("ins.actions"), esc(it.actions))}</div>`).join("")}
      <h2>${t("ins.performed")}</h2><p class="muted">${esc(f.performed_name || me().name)} · ${f.submitted_at ? esc(String(f.submitted_at).slice(0, 16)) : "—"}</p>
      ${f.checked_by ? kv(t("ins.checked"), esc(f.checked_by)) : ""}${f.issued_at ? kv(t("ins.issued"), esc(String(f.issued_at).slice(0, 16))) : `<p class="muted">${f.status === "queued" ? t("rep.queued") : t("ins.awaitingpm")}</p>`}${pdfLink(f)}`;
  }


  // ---------------------------------------------------------------- customer acceptance (R97-060)
  /** What the customer is shown: the report without the engineer's own blocks. */
  const custView = (f) => view(f).split("<!--cut-->")[0];
  const custBar = (f) => `<div class="custbar"><b>Golden A/S</b><span>${t("fsr.title")} ${esc(f.number || "")}</span></div>`;
  /** Draft, not yet submitted: the report as the customer will see it, before signing on the phone. */
  function previewScreen(f) {
    UI.chrome(false);
    return { html: `<div class="cust">${custBar(f)}${custView(f)}<button class="btn gold" id="c-back">${t("acc.backsign")}</button></div>`,
      bind(root) { root.querySelector("#c-back").onclick = () => { location.hash = `#/fsr/${f.id}`; }; } };
  }
  /** Submitted report: the customer reads and signs on this phone; the portal accepts it at once. */
  function signScreen(f) {
    UI.chrome(false);
    return { html: `<div class="cust">${custBar(f)}<p class="muted">${t("acc.c_staff")} <a id="c-cancel">${t("acc.c_back")}</a></p>${custView(f)}${pdfLink(f)}
      <h2>${t("acc.c_sign")}</h2><p class="muted">${t("acc.c_lede")}</p>
      <label>${t("acc.c_name")} *</label><input id="c-name" maxlength="90" autocomplete="name">
      <label>${t("acc.c_role")}</label><input id="c-role" maxlength="80" placeholder="${t("acc.c_role_ph")}">
      <label>${t("acc.c_remark")}</label><textarea id="c-remark" maxlength="2000"></textarea>
      <label class="custchk"><input type="checkbox" id="c-read"> <span>${t("acc.c_read")}</span></label>
      <div class="sigbox"><canvas id="sig"></canvas><button class="clr" id="clr">${t("acc.c_clear")}</button><span class="lbl">${t("acc.c_here")}</span></div>
      <p class="note red hidden" id="c-err"></p>
      <button class="btn gold" id="c-ok">${t("acc.c_accept")}</button><button class="btn line" id="c-no">${t("acc.c_refuse")}</button>
      <p class="muted">${t("acc.c_legal")}</p></div>`,
      bind(root) {
        const $ = (s) => root.querySelector(s); UI.sig.init(root, null); setTimeout(() => UI.sig.fit(root), 50);
        const fail = (m) => { const e = $("#c-err"); e.textContent = m; e.classList.remove("hidden"); e.scrollIntoView({ block: "center" }); };
        $("#c-cancel").onclick = () => { location.hash = `#/fsr/${f.id}`; };
        const send = async (decision) => {
          $("#c-err").classList.add("hidden"); const name = $("#c-name").value.trim(), remark = $("#c-remark").value.trim(); let signature = "";
          if (name.length < 3) return fail(t("acc.e_name"));
          if (decision === "disputed") { if (!remark) return fail(t("acc.e_remark")); }
          else { if (!$("#c-read").checked) return fail(t("acc.e_read")); signature = UI.sig.data(root); if (!signature) return fail(t("acc.e_sign")); }
          $("#c-ok").disabled = true; $("#c-no").disabled = true;
          try {
            const r = await API.signOnsite(f.portal_id, { decision, name, role: $("#c-role").value.trim(), remark, signature, read: true });
            if (r.report) await DB.put("fsr", { ...f, ...r.report });
            const ok = r.decision === "accepted";
            root.innerHTML = `<div class="cust">${custBar(f)}<div class="custdone"><div class="tick ${ok ? "" : "amber"}">${ok ? "✓" : "↩"}</div><h2>${t(ok ? "acc.d_ok" : "acc.d_back")}</h2><p>${t(ok ? "acc.d_ok_p" : "acc.d_back_p")}</p><p class="muted">${t("acc.d_hand")}</p><button class="btn navy" id="c-done">${t("acc.c_back")}</button></div></div>`;
            root.querySelector("#c-done").onclick = () => { location.hash = `#/fsr/${f.id}`; }; window.scrollTo(0, 0);
          } catch (e) { $("#c-ok").disabled = false; $("#c-no").disabled = false; fail(e.status === 422 || e.status === 403 || e.status === 409 ? String(e.message || "").replace(/\s*\((GET|POST) [^)]*\)$/, "") : t("acc.offline")); }
        };
        $("#c-ok").onclick = () => send("accepted"); $("#c-no").onclick = () => send("disputed");
      } };
  }
  /** Under a submitted report: sign on this device, send for acceptance by e-mail, and the links with their state and problems. */
  /* R97-250: the photos already on the report in the portal — seen here, removed (until the customer accepted) and added from the camera or the album */
  async function photosBox(root, f) {
    const box = root.querySelector("#phbox"); if (!box || API.mock) return; const id = f.portal_id;
    const msg = (e) => String(e.message || "").replace(/\s*\((GET|POST) [^)]*\)$/, "");
    const draw = (P) => {   // R97-251: one row of photos per task — a photo is added to the task it belongs to
      const tasks = (P.tasks && P.tasks.length ? P.tasks : [{ seq: 1, text: "" }]).slice(); P.items.forEach((p) => { if (!tasks.some((k) => k.seq === p.task)) tasks.push({ seq: p.task, text: "" }); }); tasks.sort((a, b) => a.seq - b.seq);
      box.innerHTML = `<h2>${t("fsr.photos")} <span class="muted">(${P.items.length} / ${P.max})</span></h2>` + tasks.map((k) => `<p class="phtask"><b>${t("rep.task")} ${k.seq}</b>${k.text ? ` <span class="muted">${esc(k.text)}</span>` : ""}</p><div class="photos" data-task="${k.seq}"></div>`).join("") + `<p class="muted">${t(P.can_delete ? "ph.sent_hint" : "ph.locked")}</p>`;
      box.querySelectorAll(".photos[data-task]").forEach((wrap) => { const task = +wrap.dataset.task;
        P.items.filter((p) => p.task === task).forEach((p) => { const ph = document.createElement("div"); ph.className = "ph"; ph.innerHTML = `<img alt="">${p.figure ? `<span class="fig">${p.figure}</span>` : ""}${P.can_delete ? `<button type="button" aria-label="${t("ph.del")}">×</button>` : ""}`; wrap.appendChild(ph);
          API.fsrPhotoBlob(id, p.id).then((b) => { ph.querySelector("img").src = URL.createObjectURL(b); }).catch(() => {});
          if (P.can_delete) UI.armDelete(ph, async () => { const N = await API.fsrPhotoDelete(id, p.id); UI.toast(t("ph.removed")); draw(N); }); });
        if (P.can_add) { wrap.insertAdjacentHTML("beforeend", `<label class="add"><span>📷</span><small>${t("ph.camera")}</small><input type="file" accept="image/*" capture="environment"></label><label class="add alb"><span>🖼</span><small>${t("ph.album")}</small><input type="file" accept="image/*" multiple></label>`);
          wrap.querySelectorAll("input").forEach((inp) => inp.onchange = async (e) => { const files = [...e.target.files].slice(0, Math.max(0, P.max - P.items.length)); e.target.value = ""; if (!files.length) { UI.toast(`Max ${P.max}`); return; } UI.toast(t("ph.uploading"));
            try { for (const fl of files) { const blob = await UI.photos.compress(fl); await API.photo("F" + id, blob, fl.name.replace(/\.[^.]+$/, "") + ".jpg", task); } UI.toast(t("ph.added")); } catch (x) { UI.toast(msg(x), 4000); }
            try { draw(await API.fsrPhotos(id)); } catch (x) {} }); }
        else if (!wrap.children.length) wrap.outerHTML = `<p class="muted" style="margin:0 0 8px;">—</p>`; });
    };
    try { draw(await API.fsrPhotos(id)); } catch (e) { box.innerHTML = e.status === 404 || e.status === 403 ? "" : `<p class="muted">${t("ph.offline")}</p>`; }
  }
  async function acceptanceBox(root, f) {
    const box = root.querySelector("#accbox"); if (!box || API.mock) return;
    const msg = (e) => String(e.message || "").replace(/\s*\((GET|POST) [^)]*\)$/, "");
    const draw = (A) => {
      if (A.report && A.report.status !== f.status) { DB.put("fsr", { ...f, ...A.report }).then(() => UI.render()); return; }
      if (!A.open && !A.links.length) { box.innerHTML = ""; return; }
      const chip = { sent: "amber", opened: "", verified: "", used: "green", cancelled: "grey", expired: "red" };
      const bad = A.open ? A.links.filter((l) => l.problem && l.problem.tone === "bad").length : 0;
      box.innerHTML = `<h2>${t("acc.title")}</h2>${bad ? `<p class="note red">⚠ ${t("acc.attention").replace("{n}", bad)}</p>` : ""}
        ${A.onsite ? `<button class="btn gold" id="acc-sign">✍ ${t("acc.onsite")}</button><p class="muted">${t("acc.onsite_hint")}</p>` : ""}
        ${A.email ? `<label>${t("acc.email")}</label><input id="acc-email" type="email" list="acc-people" autocomplete="off" inputmode="email"><datalist id="acc-people">${A.people.map((p) => `<option value="${esc(p.e)}">${esc(p.n)}</option>`).join("")}</datalist>
          <label>${t("acc.name")}</label><input id="acc-name" maxlength="120"><button class="btn navy" id="acc-send">✉ ${t("acc.send")}</button><p class="muted">${t("acc.email_hint")}</p>` : (A.open ? `<p class="muted">${t("acc.nopdf")}</p>` : "")}
        ${A.links.map((l) => `<div class="card ${l.problem && l.problem.tone === "bad" ? "c-red" : l.state === "used" ? "c-green" : "c-grey"}"><div class="t">${esc(l.email)} <span class="chip ${chip[l.state] || ""}">${esc(l.state_label)}</span></div>
          <div class="s muted">${esc(l.name || "")}${l.name ? " • " : ""}${t("acc.until")} ${esc(l.until)}${l.signer ? " • " + esc(l.signer) : ""}</div>
          ${l.problem ? `<div class="note ${l.problem.tone === "bad" ? "red" : ""}" style="margin-top:6px">⚠ <b>${esc(l.problem.label)}</b>${l.problem.detail ? " — " + esc(l.problem.detail) : ""}<br>${esc(l.problem.do)}</div>` : ""}
          <div class="row2">${l.problem && A.email ? `<button class="btn gold sm" data-again="${esc(l.email)}" data-name="${esc(l.name || "")}">↻ ${t("acc.again")}</button>` : ""}${l.active ? `<button class="btn line sm" data-cancel="${l.id}">${t("acc.cancel")}</button>` : ""}</div></div>`).join("")}`;
      const $ = (s) => box.querySelector(s);
      const run = async (fn, okMsg) => { try { const r = await fn(); if (okMsg) UI.toast(okMsg); draw(r); } catch (e) { UI.toast(e.status === 422 || e.status === 403 ? msg(e) : t("acc.offline"), 4000); } };
      if ($("#acc-sign")) $("#acc-sign").onclick = () => { location.hash = `#/fsr/${f.id}?sign=1`; };
      if ($("#acc-send")) $("#acc-send").onclick = () => { const email = $("#acc-email").value.trim(); if (!/^\S+@\S+\.\S+$/.test(email)) return UI.toast(t("acc.e_email")); $("#acc-send").disabled = true; run(() => API.acceptLink(f.portal_id, { email, name: $("#acc-name").value.trim() }), t("acc.sent")).finally(() => { const b = $("#acc-send"); if (b) b.disabled = false; }); };
      box.querySelectorAll("[data-cancel]").forEach((b) => b.onclick = () => { if (confirm(t("acc.cancel_q"))) run(() => API.acceptCancel(f.portal_id, +b.dataset.cancel), t("acc.cancelled")); });
      box.querySelectorAll("[data-again]").forEach((b) => b.onclick = () => { b.disabled = true; run(() => API.acceptLink(f.portal_id, { email: b.dataset.again, name: b.dataset.name }), t("acc.sent")); });
    };
    box.innerHTML = f.status === "submitted" ? `<h2>${t("acc.title")}</h2><p class="muted">…</p>` : "";
    try { draw(await API.acceptance(f.portal_id)); } catch (e) { box.innerHTML = f.status === "submitted" ? `<h2>${t("acc.title")}</h2><p class="muted">${t("acc.offline")}</p>` : ""; }
  }

  // ---------------------------------------------------------------- editor
  async function edit(id, q) {
    const ctx = S().ctx; let f = id === "new" ? null : await DB.get("fsr", id);
    let planned = [], plannedOn = -1;   // R97-308: the works I am planned for are ready choices of a new report
    if (!f) { const tk = q.ticket ? await DB.get("tickets", +q.ticket) : null; f = blank(q.kind === "inspection" ? "inspection" : "service", tk, q);
      try { if (window.PLAN && PLAN.refresh) await Promise.race([PLAN.refresh(true), new Promise((r) => setTimeout(r, 3000))]); } catch (e) {}   // R97-309: the planning is read again when a report is started, so a work planned a minute ago is offered
      try { planned = ((await DB.get("meta", "plan")) || {}).works || []; } catch (e) { planned = []; }
      if (planned.length && !tk && !q.vessel && !q.project) { plannedOn = planned.findIndex((w) => w.today); if (plannedOn >= 0) { const w = planned[plannedOn]; f = { ...f, vessel_id: w.vessel_id || f.vessel_id, vessel: w.vessel || f.vessel, customer: w.customer || "", location: w.place || "", project_id: w.project_id, subproject_id: w.subproject_id || null }; } }
    }
    const plTxt = (k, d) => { const L = { en: ["Planned work", "Not from my planning — I choose below", "today"], el: ["Προγραμματισμένη εργασία", "Εκτός προγραμματισμού — επιλέγω παρακάτω", "σήμερα"], it: ["Lavoro pianificato", "Non dalla mia pianificazione — scelgo sotto", "oggi"], bg: ["Планирана работа", "Не е от планирането ми — избирам по-долу", "днес"], uk: ["Запланована робота", "Не з мого планування — обираю нижче", "сьогодні"], ka: ["დაგეგმილი სამუშაო", "არ არის ჩემი დაგეგმვიდან — ვირჩევ ქვემოთ", "დღეს"] }; let lg = "en"; try { lg = I18N.get(); } catch (e) {} return (L[lg] || L.en)[k]; };
    const plNone = { en: "No work is planned for you from a week back to a week ahead — choose the vessel and the project below.", el: "Δεν υπάρχει προγραμματισμένη εργασία για εσάς από μία εβδομάδα πριν έως μία εβδομάδα μετά — επιλέξτε σκάφος και έργο παρακάτω.", it: "Nessun lavoro pianificato per te da una settimana fa a una settimana avanti — scegli nave e progetto qui sotto.", bg: "Няма планирана работа за вас от седмица назад до седмица напред — изберете кораба и проекта по-долу.", uk: "Для вас немає запланованих робіт від тижня тому до тижня вперед — оберіть судно і проєкт нижче.", ka: "თქვენთვის სამუშაო არ არის დაგეგმილი ერთი კვირით ადრე და ერთი კვირით გვიან — აირჩიეთ გემი და პროექტი ქვემოთ." };
    const plannedHtml = id === "new" && !planned.length && !q.ticket ? `<p class="muted">📅 ${esc((() => { let lg = "en"; try { lg = I18N.get(); } catch (e) {} return plNone[lg] || plNone.en; })())}</p>` : planned.length ? `<label>📅 ${esc(plTxt(0))}</label><select id="planned" data-nosearch>${planned.map((w, i) => `<option value="${i}" ${i === plannedOn ? "selected" : ""}>${esc((w.today ? plTxt(2) : S().fmt(w.date)) + " — " + [w.vessel, w.code, w.sub].filter(Boolean).join(" · "))}</option>`).join("")}<option value="" ${plannedOn < 0 ? "selected" : ""}>${esc(plTxt(1))}</option></select>` : "";
    const kind = f.kind || "service"; const L = lim();
    UI.chrome(true, f.number || (kind === "inspection" ? t("rep.newins") : t("rep.newsr")), "fsr", true); UI.badge(kind === "inspection" ? "SF-GLD-020" : f.type === "external" ? "EXT" : "SF-GLD-014");
    if (f.status !== "draft") {
      if (kind === "service" && q.sign && f.portal_id && f.status === "submitted") return signScreen(f);                       // R97-060
      if (kind === "service" && f.portal_id && f.type !== "external") return { html: view(f) + `<div id="phbox"></div><div id="accbox"></div>`, bind(root) { photosBox(root, f); acceptanceBox(root, f); } };
      if (kind === "service" && f.portal_id) return { html: view(f) + `<div id="phbox"></div>`, bind(root) { photosBox(root, f); } };
      return { html: kind === "inspection" ? viewIsr(f) : view(f) };
    }
    if (kind === "service" && q.preview && id !== "new") return previewScreen(f);
    const myTickets = (await DB.all("tickets")).filter((x) => x.status !== "closed" && x.status !== "resolved");
    const engs = engineers(); const vEq = ctx.equipment.filter((e) => e.vessel_id === f.vessel_id);
    const eqOptions = (sel) => `<option value="">—</option>` + vEq.map((e) => `<option value="${e.id}" ${e.id === sel ? "selected" : ""}>${esc(e.tag)} — ${esc(e.system)}</option>`).join("");
    const header = `
      <div class="kv"><b>${t("rep.reportno")}</b><span class="v muted">${t("rep.assigned")}</span></div>
      <div class="row2"><div><label>${t("fsr.date")}</label><input id="date" type="date" value="${esc(f.date)}"></div>${kind === "service" ? `<div><label>${t("fsr.type")}</label><select id="type"><option value="internal" ${f.type === "internal" ? "selected" : ""}>${t("fsr.internal")}</option><option value="external" ${f.type === "external" ? "selected" : ""}>${t("fsr.external")}</option></select></div>` : `<div><label>${t("ins.subject")}</label><input id="subject" value="${esc(f.subject)}"></div>`}</div>
      ${plannedHtml}
      <label>${t("fsr.vessel")}</label><select id="vessel">${ctx.vessels.map((v) => `<option value="${v.id}" data-customer="${esc(v.customer || "")}" data-yard="${esc(v.yard || "")}" ${v.id === f.vessel_id ? "selected" : ""}>${esc(v.name)} — ${esc(v.yard)}</option>`).join("")}</select>
      <div class="row2"><div><label>${t("rep.customer")}</label><input id="customer" value="${esc(f.customer)}"></div><div><label>${t("rep.location")}</label><input id="loc" value="${esc(f.location)}"></div></div>
      <div class="row2"><div><label>${t("rep.pic")}</label><input id="pic" value="${esc(f.pic)}"></div><div><label>${t("rep.position")}</label><input id="pos" value="${esc(f.pic_position)}" ${kind === "inspection" ? "disabled placeholder='—'" : ""}></div></div>
      ${kind === "service" ? `<div class="row2"><div><label>${t("rep.mobile")}</label><input id="mob" type="tel" value="${esc(f.pic_mobile)}"></div><div><label>E-mail</label><input id="mail" type="email" value="${esc(f.pic_email)}"></div></div>` : `<div class="row2"><div><label>${t("ins.classflag")}</label><input id="classflag" value="${esc(f.class_flag)}"></div><div><label>${t("ins.builderyear")}</label><input id="builderyear" value="${esc(f.builder_year)}"></div></div><label>${t("ins.hullno")}</label><input id="hullno" value="${esc(f.hull_no)}">`}
      <div id="projrow" style="margin-top:12px"><label>${t("fsr.project")}</label><select id="project">${S().projOptions(f.project_id)}</select><label>${t("fsr.sub")}</label><select id="sub">${S().subOptions(f.project_id, f.subproject_id)}</select></div>
      <p class="muted" id="svchint">${t("fsr.svchint")}</p>
      <label>${t("fsr.ticket")}</label><select id="ticket"><option value="">—</option>${myTickets.map((x) => `<option value="${x.id}" ${x.id === f.ticket_id ? "selected" : ""}>${esc(x.ticket_no)} — ${esc(x.title)}</option>`).join("")}</select>
      ${kind === "service" ? `<p class="muted ${f.type === "external" ? "" : "hidden"}" id="exthint">${t("fsr.exthint")}</p>` : ""}`;
    const html = kind === "service" ? `${header}
      <h2>${t("rep.tasks")} <span class="muted">(${t("rep.limits", { l: L.lines, p: L.parts })})</span></h2><div id="tasks">${f.tasks.map((tk, i) => taskBlock(tk, i, engs, eqOptions, L)).join("")}</div>
      <button class="btn line sm" id="addtask">${t("rep.addtask")}</button>
      <h2>${t("rep.hours")}</h2><div id="summary"></div>
      <h2>${t("fsr.sign")}</h2>
      <div class="seg" data-k="acc"><button data-v="portal" class="${f.acceptance !== "onsite" ? "on" : ""}">${t("rep.accportal")}</button><button data-v="onsite" class="${f.acceptance === "onsite" ? "on" : ""}">${t("rep.acconsite")}</button></div>
      <p class="muted" id="acchint">${t(f.acceptance === "onsite" ? "rep.acconsitehint" : "rep.accportalhint")}</p>
      <div id="sigblock" class="${f.acceptance === "onsite" ? "" : "hidden"}"><button class="btn line sm" id="custprev">👁 ${t("acc.preview")}</button><p class="muted">${t("fsr.consent")}</p><div class="sigbox"><canvas id="sig"></canvas><button class="clr" id="clr">${t("fsr.clear")}</button><span class="lbl">${t("fsr.signlbl")}</span></div>
      <div class="row2"><div><label>${t("fsr.signer")}</label><input id="signer" value="${esc(f.signer)}"></div><div><label>${t("fsr.role")}</label><input id="role" value="${esc(f.signer_role)}"></div></div></div>
      <button class="btn gold" id="submit">${t("fsr.submit")}</button><button class="btn line" id="save">${t("fsr.save")}</button>`
    : `${header}
      <h2>${t("ins.objective")}</h2><textarea id="objective">${esc(f.objective)}</textarea>${ASSIST.button()}
      <h2>${t("ins.systems")}</h2><div id="items">${f.items.map((it, i) => itemBlock(it, i, eqOptions)).join("")}</div>
      <div class="row2"><select id="addsys"><option value="">${t("ins.addsystem")}</option>${(M().isr_systems || []).map((s) => `<option value="${esc(s.name)}">${esc(s.name)}${s.abbr ? ` (${esc(s.abbr)})` : ""}</option>`).join("")}</select><button class="btn line sm" id="addsysok" style="margin:0">+</button></div>
      <h2>${t("ins.findings")}</h2><textarea id="findings">${esc(f.findings)}</textarea>${ASSIST.button()}
      <h2>${t("ins.risks")}</h2><textarea id="risks">${esc(f.risks)}</textarea>${ASSIST.button()}
      <p class="muted">${t("ins.flow")}</p>
      <button class="btn gold" id="submit">${t("ins.submit")}</button><button class="btn line" id="save">${t("fsr.save")}</button>`;

    const read = (root) => {
      const $ = (s) => root.querySelector(s); const val = (s) => ($(s) ? $(s).value.trim() : ""); const segv = (k) => ((root.querySelector(`.seg[data-k=${k}] .on`) || {}).dataset || {}).v;
      const mode = "project"; const vid = +$("#vessel").value;
      const base = { mode, date: $("#date").value, vessel_id: vid, vessel: ($("#vessel").selectedOptions[0] || {}).textContent.split(" — ")[0] || "", customer: val("#customer"), location: val("#loc"), pic: val("#pic"), pic_position: val("#pos"),
        project_id: mode === "project" ? (+$("#project").value || null) : null, subproject_id: mode === "project" ? (+$("#sub").value || null) : null, ticket_id: +$("#ticket").value || null };
      if (kind === "inspection") return { ...base, subject: val("#subject"), class_flag: val("#classflag"), builder_year: val("#builderyear"), hull_no: val("#hullno"), objective: val("#objective"), findings: val("#findings"), risks: val("#risks"),
        items: [...root.querySelectorAll(".item")].map((it) => ({ system_id: +it.dataset.sid || null, system_name: it.querySelector(".isn").value.trim(), condition_found: it.querySelector(".icf").value.trim(), checklist: [...it.querySelectorAll(".qa")].map((r) => ({ q: r.querySelector(".qq").value.trim(), a: r.querySelector(".qa-a").value.trim() })).filter((x) => x.q),
          class_regs: it.querySelector(".icr").value.trim(), risk_level: it.querySelector(".ilv").value, risk_analysis: it.querySelector(".ira").value.trim(), actions: it.querySelector(".iac").value.trim(), equipment_id: +it.querySelector(".ieq").value || null })).filter((it) => it.system_name) };
      return { ...base, type: $("#type").value, pic_mobile: val("#mob"), pic_email: val("#mail"),
        tasks: [...root.querySelectorAll(".task")].map((tk) => ({ description: tk.querySelector(".td").value.trim(), equipment_id: +tk.querySelector(".te").value || null,
          parts: [...tk.querySelectorAll(".part")].map((p) => ({ name: p.querySelector(".pn").value.trim(), type: p.querySelector(".pt").value, code: (p.querySelector(".pc") || {}).value ? p.querySelector(".pc").value.trim() : null, qty: p.querySelector(".pq") ? +p.querySelector(".pq").value || 1 : null, move_id: p.querySelector(".pm") && p.querySelector(".pm").value ? +p.querySelector(".pm").value : null })).filter((p) => p.name || p.code).slice(0, L.parts),
          issues: [...tk.querySelectorAll(".issue .od")].map((o) => o.value.trim()).filter(Boolean),
          times: [...tk.querySelectorAll(".tl")].map((l) => ({ engineer_id: +l.querySelector(".le").value, engineer: l.querySelector(".le").selectedOptions[0].textContent, specialty: l.querySelector(".ld").value, start: l.querySelector(".ls").value, end: l.querySelector(".ln").value, type: l.querySelector(".lt").value, nc_reason: l.querySelector(".lt").value === "NC" && l.querySelector(".lr") ? l.querySelector(".lr").value : null })).filter((l) => l.start && l.end).slice(0, L.lines) })),
        acceptance: segv("acc") || "portal", signer: val("#signer"), signer_role: val("#role"), signature: UI.sig.data(root) || f.signature };
    };
    return { html, bind(root) {
      const $ = (s) => root.querySelector(s);
      const renderSummary = () => { if (!$("#summary")) return; const sm = summary(read(root)); $("#summary").innerHTML = `<div class="overflow"><table class="week"><tr><th style="text-align:left">${t("rep.engineer")}</th><th>WT</th><th>TT</th><th>NC</th><th>${t("rep.total")}</th></tr>${sm.rows.map((r) => `<tr><td>${esc(r.engineer)} <span class="muted">${esc(r.specialty)}</span></td><td>${hm(r.wt)}</td><td>${hm(r.tt)}</td><td>${hm(r.nc)}</td><td><b>${hm(r.wt + r.tt + r.nc)}</b></td></tr>`).join("")}<tr><td><b>${t("rep.total")}</b></td><td><b>${hm(sm.tot.wt)}</b></td><td><b>${hm(sm.tot.tt)}</b></td><td><b>${hm(sm.tot.nc)}</b></td><td><b>${hm(sm.tot.wt + sm.tot.tt + sm.tot.nc)}</b></td></tr></table></div>`; };
      UI.segs(root, (k, v) => { if (k === "acc") { $("#sigblock").classList.toggle("hidden", v !== "onsite"); if (v === "onsite") UI.sig.fit(root); $("#acchint").textContent = t(v === "onsite" ? "rep.acconsitehint" : "rep.accportalhint"); } });
      if ($("#type")) $("#type").onchange = (e) => $("#exthint").classList.toggle("hidden", e.target.value !== "external");
      $("#vessel").onchange = (e) => { const o = e.target.selectedOptions[0]; $("#customer").value = o.dataset.customer || ""; if (!$("#loc").value) $("#loc").value = o.dataset.yard || ""; const p = ctx.projects.find((x) => x.vessel_id === +e.target.value); if (p) { $("#project").value = p.id; $("#sub").innerHTML = S().subOptions(p.id, null); } };
      $("#project").onchange = (e) => { $("#sub").innerHTML = S().subOptions(+e.target.value, null);   /* R97-424: the project brings its vessel, customer and place */
        const p = ctx.projects.find((x) => x.id === +e.target.value); if (!p) return; const vs = $("#vessel");
        if (!p.vessel_id) { let lg = "en"; try { lg = I18N.get(); } catch (x) {} const m = { en: "This project has no vessel in the portal. Choose the vessel above, or ask the project manager to link the vessel to the project.", el: "Το έργο αυτό δεν έχει σκάφος στο portal. Επιλέξτε το σκάφος παραπάνω ή ζητήστε από τον υπεύθυνο έργου να συνδέσει το σκάφος με το έργο.", it: "Questo progetto non ha una nave nel portale. Scelga la nave sopra, oppure chieda al project manager di collegare la nave al progetto." }; return UI.toast(m[lg] || m.en); }
        let o = vs.querySelector(`option[value="${p.vessel_id}"]`); if (!o) { o = document.createElement("option"); o.value = String(p.vessel_id); o.dataset.customer = p.customer || ""; o.dataset.yard = p.vessel_yard || ""; o.textContent = (p.vessel || "") + " — " + (p.vessel_yard || ""); vs.appendChild(o); }
        if (+vs.value !== p.vessel_id) { vs.value = String(p.vessel_id); $("#customer").value = o.dataset.customer || p.customer || ""; if (!$("#loc").value) $("#loc").value = o.dataset.yard || ""; } };
      /* R97-442: the planned work always fills vessel, project and sub-project — a vessel, project or sub-project the lists of the phone do not hold is added from the planned work itself. Before, the vessel stayed on the first of the list and the project empty. */
      const fillPlanned = (w) => { if (!w) return; const vs = $("#vessel"), ps = $("#project"), ss = $("#sub");
        if (w.vessel_id) { let o = vs.querySelector(`option[value="${w.vessel_id}"]`); if (!o) { o = document.createElement("option"); o.value = String(w.vessel_id); o.dataset.customer = w.customer || ""; o.dataset.yard = w.place || ""; o.textContent = (w.vessel || "") + " — " + (w.place || ""); vs.appendChild(o); } vs.value = String(w.vessel_id); }
        $("#customer").value = w.customer || ""; $("#loc").value = w.place || "";
        if (w.project_id) { if (!ps.querySelector(`option[value="${w.project_id}"]`)) { const o = document.createElement("option"); o.value = String(w.project_id); o.textContent = [w.code, w.project].filter(Boolean).join(" — "); ps.appendChild(o); } ps.value = String(w.project_id);
          ss.innerHTML = S().subOptions(w.project_id, w.subproject_id);
          if (w.subproject_id && !ss.querySelector(`option[value="${w.subproject_id}"]`)) { const o = document.createElement("option"); o.value = String(w.subproject_id); o.textContent = w.sub || String(w.subproject_id); ss.appendChild(o); }
          if (w.subproject_id) ss.value = String(w.subproject_id); } };
      if ($("#planned")) { $("#planned").onchange = (e) => { const w = planned[+e.target.value]; if (e.target.value === "" || !w) return; fillPlanned(w); };   // R97-308: one tap fills vessel, customer, place, project and sub-project
        if (plannedOn >= 0) fillPlanned(planned[plannedOn]); }
      const limits = (tk) => { tk.querySelector(".addpart").classList.toggle("hidden", tk.querySelectorAll(".part").length >= L.parts); tk.querySelector(".addline").classList.toggle("hidden", tk.querySelectorAll(".tl").length >= L.lines); tk.querySelector(".addtravel").classList.toggle("hidden", tk.querySelectorAll(".tl").length >= L.lines); };
      const wire = () => {
        root.querySelectorAll("[data-rm]").forEach((b) => b.onclick = async () => { const row = b.closest("[data-row]"); const tk = row.closest(".task"); const pb = row.querySelector(".bph"); if (pb && (row.classList.contains("task") || row.classList.contains("item"))) await UI.photos.drop(pb); row.remove(); renumber(); if (tk && tk.isConnected) limits(tk); renderSummary(); await storePhotos(); });
        root.querySelectorAll(".task .bph, .item .bph").forEach((box, i) => { if (!box._init) UI.photos.init(box, f.id, L.photos, i + 1); });   // R77-002: photos per task / inspected system
        root.querySelectorAll(".task").forEach((tk) => { limits(tk);
          tk.querySelector(".addpart").onclick = () => { tk.querySelector(".parts").insertAdjacentHTML("beforeend", partRow({ name: "", type: "I" })); wire(); };
          tk.querySelectorAll(".part").forEach((row) => { if (row.dataset.wired) return; row.dataset.wired = "1"; const pc = row.querySelector(".pc"), pn = row.querySelector(".pn"), hint = row.querySelector(".pk-hint"); let tm = null;
            const lookup = async (q, pick) => { if (!navigator.onLine || !q || q.length < 2) { hint.textContent = ""; return; } try { const r = await API.items(q); const its = r.items || []; if (!its.length) { hint.textContent = t("rep.partnone"); return; }
                const it = pick ? its.find((x) => x.code === q || x.barcode === q) || its[0] : its[0]; if (pick || its.length === 1) { pc.value = it.code; if (!pn.value.trim() || pick) pn.value = it.desc; hint.textContent = `${it.code} · ${it.desc} · ${t("rep.partfree")} ${it.free} ${it.unit}`; }
                else hint.innerHTML = its.slice(0, 6).map((x) => `<a href="#" data-code="${esc(x.code)}" data-desc="${esc(x.desc)}">${esc(x.code)}</a> ${esc(x.desc)}`).join("<br>"); hint.querySelectorAll("a").forEach((a) => a.onclick = (e) => { e.preventDefault(); pc.value = a.dataset.code; pn.value = a.dataset.desc; hint.textContent = `${a.dataset.code} · ${a.dataset.desc}`; }); } catch (e) { hint.textContent = ""; } };
            if (pc && !pc.readOnly) pc.oninput = () => { clearTimeout(tm); tm = setTimeout(() => lookup(pc.value.trim(), false), 350); };
            const scanBtn = row.querySelector(".scan"); if (scanBtn) scanBtn.onclick = async () => { const code = await scanBarcode(); if (code) { pc.value = code; lookup(code, true); } }; });
          tk.querySelector(".addissue").onclick = () => { tk.querySelector(".issues").insertAdjacentHTML("beforeend", issueRow("")); wire(); };
          tk.querySelector(".addline").onclick = () => { const last = [...tk.querySelectorAll(".tl")].slice(-1)[0]; const eid = last ? +last.querySelector(".le").value : ctx.me.uid; tk.querySelector(".lines").insertAdjacentHTML("beforeend", lineRow(newLine(eid, last ? last.querySelector(".ln").value : "08:00", last ? hm(Math.min(mins(last.querySelector(".ln").value) + 120, 1439)) : "17:00", "WT"), engs)); wire(); renderSummary(); };
          tk.querySelector(".addtravel").onclick = () => { tk.querySelector(".lines").insertAdjacentHTML("beforeend", lineRow(newLine(ctx.me.uid, "07:00", "08:00", "TT"), engs)); wire(); renderSummary(); };
          tk.querySelectorAll(".le").forEach((sel) => sel.onchange = renderSummary);
        });
        root.querySelectorAll(".item").forEach((it) => { it.querySelector(".addqa").onclick = () => { it.querySelector(".qas").insertAdjacentHTML("beforeend", qaRow({ q: "", a: "" })); wire(); }; it.querySelector(".isn").oninput = () => { it.dataset.sid = (M().isr_systems || []).find((s) => s.name.toLowerCase() === it.querySelector(".isn").value.trim().toLowerCase()) ? (M().isr_systems.find((s) => s.name.toLowerCase() === it.querySelector(".isn").value.trim().toLowerCase()).id || "") : ""; }; });
      };
      const renumber = () => { root.querySelectorAll(".task").forEach((tk, i) => { tk.querySelector(".tn").textContent = `${t("rep.task")} ${i + 1}`; }); root.querySelectorAll(".item").forEach((it, i) => { it.querySelector(".in").textContent = `${i + 1}.`; }); };
      wire(); renderSummary(); root.addEventListener("input", (e) => { if (e.target.closest(".tl")) renderSummary(); });
      // ✦ Claude assistance — portal kinds (write / translate / ask / fill) with the form fields as context, page fsr_edit / isr_edit
      const page = kind === "inspection" ? "isr_edit" : "fsr_edit";
      const fields = (focus) => { const v = read(root); const F = [{ name: "vessel", label: "Vessel", value: v.vessel }, { name: "customer", label: "Customer", value: v.customer }, { name: "location", label: "Location", value: v.location }, { name: "report_date", label: "Date", value: v.date }];
        if (kind === "inspection") { F.push({ name: "subject", label: "Subject", value: v.subject }, { name: "objective", label: "Objective", value: v.objective }, { name: "findings", label: "Findings", value: v.findings }, { name: "risks", label: "Risks", value: v.risks }); v.items.forEach((it, i) => F.push({ name: `it_cond_${i}`, label: `${it.system_name} — condition found`, value: it.condition_found }, { name: `it_risk_${i}`, label: `${it.system_name} — risk analysis`, value: it.risk_analysis }, { name: `it_act_${i}`, label: `${it.system_name} — actions`, value: it.actions })); }
        else v.tasks.forEach((tk, i) => { F.push({ name: `wk_desc_${i}`, label: `Task ${i + 1} description`, value: tk.description }); if (tk.issues.length) F.push({ name: `wk_issues_${i}`, label: `Task ${i + 1} open issues`, value: tk.issues.join("\n") }); });
        if (v.ticket_id) { const tk = myTickets.find((x) => x.id === v.ticket_id); if (tk) F.push({ name: "ticket", label: "Ticket", value: `${tk.ticket_no} — ${tk.title}: ${tk.description || ""}` }); }
        return F.map((x) => ({ ...x, type: "text", focus: x.name === focus })); };
      root.addEventListener("click", (e) => { const b = e.target.closest("[data-ai]"); if (!b) return; const ta = b.previousElementSibling && b.previousElementSibling.tagName === "TEXTAREA" ? b.previousElementSibling : null; const tk = b.closest(".task"); const focus = tk ? `wk_desc_${[...root.querySelectorAll(".task")].indexOf(tk)}` : (ta ? ta.id : "");
        ASSIST.open({ page, title: kind === "inspection" ? "Inspection report SF-GLD-020" : "Field Service Report SF-GLD-014", headline: read(root).vessel, fields: () => fields(focus), getText: () => (ta ? ta.value : ""), setText: (txt) => { if (ta) { ta.value = txt; ta.dispatchEvent(new Event("input", { bubbles: true })); } } }); });
      UI.assistContext({ page, title: kind === "inspection" ? "Inspection report SF-GLD-020" : "Field Service Report SF-GLD-014", headline: read(root).vessel, fields: () => fields(""), getText: () => kind === "inspection" ? read(root).findings : read(root).tasks.map((x) => x.description).join("\n") });
      if ($("#addtask")) $("#addtask").onclick = () => { if (root.querySelectorAll(".task").length >= 20) return UI.toast(t("rep.maxtasks")); $("#tasks").insertAdjacentHTML("beforeend", taskBlock(newTask(), root.querySelectorAll(".task").length, engs, eqOptions, L)); wire(); renderSummary(); };
      if ($("#addsysok")) $("#addsysok").onclick = () => { const name = $("#addsys").value; if (!name) return; const sys = (M().isr_systems || []).find((s) => s.name === name); $("#items").insertAdjacentHTML("beforeend", itemBlock(newItem(sys || { id: 0, name }), root.querySelectorAll(".item").length, eqOptions)); $("#addsys").value = ""; wire(); };
      UI.sig.init(root, f.signature);
      const storePhotos = async () => { const boxes = root.querySelectorAll(".task .bph, .item .bph"); for (let i = 0; i < boxes.length; i++) await UI.photos.store(boxes[i], f.id, i + 1); };   // the box position is the task / system number the portal files the photo under
      const save = async () => { f = { ...f, ...read(root) }; await DB.put("fsr", f); await storePhotos(); };
      $("#save").onclick = async () => { await save(); UI.toast(t("fsr.save")); location.hash = "#/fsr"; };
      if ($("#custprev")) $("#custprev").onclick = async () => { await save(); location.hash = `#/fsr/${f.id}?preview=1`; };   // R97-060: the customer reads the report before signing
      $("#submit").onclick = async () => {
        const v = read(root);
        if (!v.vessel_id || !v.customer) return UI.toast(t("rep.needheader"));
        if (v.mode === "project" && !v.project_id) return UI.toast(t("rep.needproject"));
        if (kind === "service") {
          if (!v.tasks.some((tk) => tk.description)) return UI.toast(t("rep.needtask"));
          if (!v.tasks.some((tk) => tk.times.length)) return UI.toast(t("rep.needtime"));
          if (v.tasks.some((tk) => tk.times.some((l) => dur(l) <= 0))) return UI.toast(t("rep.badtime"));
          if (v.acceptance === "onsite" && (!v.signature || !v.signer)) return UI.toast(t("fsr.needsig"));
        } else { if (!v.subject) return UI.toast(t("ins.needsubject")); if (!v.items.length) return UI.toast(t("ins.needitem")); }
        await save(); f = { ...f, ...v, status: "queued", submitted_by: ctx.me.name, performed_name: ctx.me.name, submitted_at: new Date().toISOString(), engineer_id: ctx.me.uid };
        await DB.put("fsr", f); const { signature, ...payload } = f; await DB.enqueue(kind === "inspection" ? "inspection" : "fsr", { ...payload, signature_png: signature }, f.id);
        // no local timesheet mirror: the portal creates the accounting lines (acc_sync) for every engineer on the report
        SYNC.run(false); UI.toast(t("fsr.sent")); location.hash = "#/fsr";
      };
    } };
  }
  const rm = `<button class="btn red sm" style="width:auto;padding:4px 10px;margin:0" data-rm>×</button>`;
  const taskBlock = (tk, i, engs, eqOptions, L) => `<div class="card task c-grey" data-row><div class="t"><span class="tn">${t("rep.task")} ${i + 1}</span>${i > 0 ? rm : ""}</div>
    <label>${t("rep.description")}</label><textarea class="td">${esc(tk.description)}</textarea>${ASSIST.button()}
    <label>${t("rep.equipment")}</label><select class="te">${eqOptions(tk.equipment_id)}</select>
    <label>${t("fsr.photos")} <span class="muted">(≤ ${L.photos})</span></label><div class="photos bph"></div>
    <label>${t("rep.parts")} <span class="muted">(≤ ${L.parts} · W ${t("part.warranty")} · G ${t("part.goodwill")} · I ${t("part.invoice")})</span></label><div class="parts">${(tk.parts || []).map(partRow).join("")}</div><button class="btn line sm addpart">${t("fsr.addpart")}</button>
    <label>${t("rep.issues")}</label><div class="issues">${(tk.issues || []).map(issueRow).join("")}</div><button class="btn line sm addissue">${t("rep.addissue")}</button>
    <label>${t("rep.timelines")} <span class="muted">(≤ ${L.lines} · WT ${t("rep.wt")} · TT ${t("rep.tt")} · NC ${t("rep.nc")})</span></label><div class="lines">${(tk.times || []).map((l) => lineRow(l, engs)).join("")}</div>
    <div class="row2"><button class="btn line sm addline">${t("rep.addline")}</button><button class="btn line sm addtravel">${t("rep.addtravel")}</button></div></div>`;
  /* R82-001: barcode scanning with the camera (BarcodeDetector where the browser has it; otherwise a photo is not decoded and the code is typed) */
  async function scanBarcode() {
    if (!("BarcodeDetector" in window) || !navigator.mediaDevices) { const v = prompt(t("rep.scan_manual")); return v ? v.trim() : null; }
    return new Promise(async (resolve) => {
      const wrap = document.createElement("div"); wrap.style.cssText = "position:fixed;inset:0;background:#000;z-index:9999;display:flex;flex-direction:column"; wrap.innerHTML = `<video autoplay playsinline muted style="flex:1;width:100%;object-fit:cover"></video><div style="padding:10px;display:flex;gap:8px;justify-content:center;background:#0B1E2D"><button type="button" class="btn line" id="scan-x" style="width:auto">${t("common.cancel")}</button></div><div style="position:absolute;top:40%;left:10%;right:10%;height:20%;border:2px solid #C89B3C;border-radius:12px;pointer-events:none"></div>`;
      document.body.appendChild(wrap); const video = wrap.querySelector("video"); let stream = null, stop = false;
      const done = (v) => { stop = true; if (stream) stream.getTracks().forEach((tr) => tr.stop()); wrap.remove(); resolve(v); };
      wrap.querySelector("#scan-x").onclick = () => done(null);
      try { stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: "environment" } }); video.srcObject = stream; } catch (e) { done(null); return; }
      const det = new BarcodeDetector({ formats: ["ean_13", "ean_8", "code_128", "code_39", "qr_code", "data_matrix", "upc_a", "upc_e", "itf"] });
      const tick = async () => { if (stop) return; try { if (video.readyState >= 2) { const codes = await det.detect(video); if (codes.length) { if (navigator.vibrate) navigator.vibrate(60); done(codes[0].rawValue); return; } } } catch (e) {} setTimeout(tick, 250); }; tick();
    });
  }
  window.scanBarcode = scanBarcode;   // R82-003: shared with the Parts (requisitions) screen
  const partRow = (p) => `<div class="part" data-row style="margin-top:6px;padding:6px;border:1px solid var(--line);border-radius:10px"><div class="row2"><input class="pn" placeholder="${t("rep.partname")}" value="${esc(p.name)}"><select class="pt" style="max-width:130px">${PART_TYPES.map(([v, k]) => `<option value="${v}" ${p.type === v ? "selected" : ""}>${v} — ${t(k)}</option>`).join("")}</select>${rm}</div>
    <div class="row2" style="margin-top:4px"><input class="pc" placeholder="${t("rep.partcode")}" value="${esc(p.code || "")}" style="font-family:var(--mono)" ${p.move_id ? "readonly" : ""} autocomplete="off"><input class="pq" type="number" step="0.001" min="0.001" value="${p.qty || 1}" style="max-width:80px" ${p.move_id ? "readonly" : ""}><button type="button" class="btn line sm scan" style="width:auto;margin:0;padding:4px 10px" ${p.move_id ? "disabled" : ""}>📷</button>${p.move_id ? `<span class="chip">📦 ${t("rep.partissued")}</span>` : ""}</div><div class="pk-hint muted s"></div><input type="hidden" class="pm" value="${p.move_id || ""}"></div>`;
  const issueRow = (txt) => `<div class="row2 issue" data-row style="margin-top:6px"><input class="od" placeholder="${t("rep.issuedesc")}" value="${esc(txt)}">${rm}</div>`;
  const lineRow = (l, engs) => `<div class="tl" data-row style="margin-top:6px;border-top:1px solid #E5E8EE;padding-top:6px"><div class="row2"><select class="le">${engs.map((e) => `<option value="${e.id}" ${+e.id === +l.engineer_id || (!l.engineer_id && e.name === l.engineer) ? "selected" : ""}>${esc(e.name)}</option>`).join("")}</select><select class="ld">${specOptions().map((o) => `<option value="${esc(o.name)}" ${o.name === l.specialty ? "selected" : ""}>${esc(o.label || o.name)}</option>`).join("")}${l.specialty && !specOptions().some((o) => o.name === l.specialty) ? `<option value="${esc(l.specialty)}" selected>${esc(l.specialty)}</option>` : ""}</select></div>
    <div class="row2" style="margin-top:6px;align-items:center"><input class="ls" type="time" value="${esc(l.start)}"><input class="ln" type="time" value="${esc(l.end)}"><select class="lt" style="max-width:76px">${TIME_TYPES.map(([v]) => `<option value="${v}" ${(l.type || "WT") === v ? "selected" : ""}>${v}</option>`).join("")}</select><select class="lr ${l.type === "NC" ? "" : "hidden"}" style="max-width:120px">${Object.entries(NC_REASONS()).map(([v, lab]) => `<option value="${esc(v)}" ${(l.nc_reason || "other") === v ? "selected" : ""}>${esc(lab)}</option>`).join("")}</select>${rm}</div></div>`;
  const qaRow = (c) => `<div class="qa" data-row style="margin-top:6px"><input class="qq" placeholder="${t("ins.question")}" value="${esc(c.q)}"><div class="row2" style="margin-top:4px"><input class="qa-a" placeholder="${t("ins.answer")}" value="${esc(c.a)}">${rm}</div></div>`;
  const itemBlock = (it, i, eqOptions) => `<div class="card item c-grey" data-row data-sid="${it.system_id || ""}"><div class="t"><span class="in">${i + 1}.</span> <input class="isn" style="display:inline-block;width:auto;flex:1;margin:0 6px" value="${esc(it.system_name)}" placeholder="${t("ins.system")}">${i > 0 ? rm : ""}</div>
    <label>${t("rep.equipment")}</label><select class="ieq">${eqOptions(it.equipment_id)}</select>
    <label>${t("ins.condition")}</label><textarea class="icf">${esc(it.condition_found)}</textarea>${ASSIST.button()}
    <label>${t("ins.checklist")}</label><div class="qas">${(it.checklist || []).map(qaRow).join("")}</div><button class="btn line sm addqa">${t("ins.addq")}</button>
    <label>${t("ins.classregs")}</label><input class="icr" value="${esc(it.class_regs)}">
    <label>${t("ins.risklevel")}</label><select class="ilv">${RISK.map((r) => `<option value="${r}" ${it.risk_level === r ? "selected" : ""}>${t("risk." + r)}</option>`).join("")}</select>
    <label>${t("ins.riskanalysis")}</label><textarea class="ira">${esc(it.risk_analysis)}</textarea>${ASSIST.button()}
    <label>${t("ins.actions")}</label><textarea class="iac">${esc(it.actions)}</textarea>${ASSIST.button()}
    <label>${t("fsr.photos")}</label><div class="photos bph"></div></div>`;
  return { list, edit, summary, hm };
})();
