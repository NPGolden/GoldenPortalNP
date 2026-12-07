<?php
/**
 * Project dashboard — the columns shown, and the dashboard as Excel, as PDF and as attachments of an e-mail.   GAS-CP-R97-352
 * The files hold exactly what the page shows: the same project or vessel, the same statuses ticked, the same columns.
 * Access is the one of the page (pjb_project / pjb_vessel_projects read through the scope of the account; budget columns only with bg_can()).
 */
const PJX_COLS = ['status', 'offer', 'pr', 'rfq', 'po', 'pd', 'iss', 'parts', 'labour', 'delivery'];
/** Column keys => text keys, in the order of the board; the budget columns only for accounts that see budgets. */
function pjx_cols_all(bool $budget): array { $c = ['status' => 'pjb.c_status', 'offer' => 'pjx.c_offer', 'pr' => 'pjb.c_pr', 'rfq' => 'pjb.c_rfq', 'po' => 'pjb.c_po', 'pd' => 'pjb.c_pd', 'iss' => 'pjb.c_iss', 'parts' => 'pjb.c_parts', 'labour' => 'pjb.c_labour', 'delivery' => 'pjb.c_delivery']; if (!$budget) unset($c['parts'], $c['labour']); return $c; }
/** The columns hidden by the address (&hide[]=offer…): only names of the list. */
function pjx_hidden(): array { if (!empty($_GET['cols'])) { $on = $_GET['col'] ?? []; return array_values(array_diff(PJX_COLS, is_array($on) ? array_map('strval', array_filter($on, 'is_scalar')) : [])); }   // the form of the page sends the columns ticked
    $g = $_GET['hide'] ?? []; return is_array($g) ? array_values(array_intersect(PJX_COLS, array_map('strval', array_filter($g, 'is_scalar')))) : []; }
function pjx_cols(bool $budget, array $hidden): array { return array_diff_key(pjx_cols_all($budget), array_flip($hidden)); }

/**
 * What the page and the files show: ['title','sub','doc_no','vessel_id','customer_id','boards' => [['P','D','T','rows','done'], …],'delays','budget'].
 * $pid = one project, or $vid = every project of the vessel in scope. Null when the account may not see it.
 */
function pjx_build(int $pid, int $vid, array $F): ?array {
    $today = date('Y-m-d'); $B = []; $delays = [];
    if ($pid) { $P = pjb_project($pid); if (!$P) return null; $D = pjb_data($P); $B[] = ['P' => $P, 'D' => $D, 'T' => pjb_total_cells($D, $pid), 'rows' => pjb_rows_shown($D['rows'], $F), 'done' => false];
        foreach ($D['delays'] as $d) $delays[] = $d + ['prj' => (string)$P['project_code']];
        $title = trim(($P['vessel'] ? $P['vessel'] . ' — ' : '') . $P['name']); $no = 'GAS-PJD-' . preg_replace('/[^A-Za-z0-9.]+/', '-', (string)$P['project_code']) . '-' . date('Ymd');
        return ['title' => $title, 'sub' => implode(' · ', array_filter([(string)$P['project_code'], (string)($P['customer_name'] ?? ''), t('soa.as_of', ['d' => fmt_date($today)])])), 'doc_no' => $no, 'vessel_id' => (int)$P['vessel_id'], 'customer_id' => (int)$P['customer_id'], 'boards' => $B, 'delays' => $delays, 'budget' => $D['budget'], 'vessel' => (string)($P['vessel'] ?? '')]; }
    $VP = pjb_vessel_projects($vid); if (!$VP) return null; $wDone = in_array('completed', $F['st'], true); $cust = []; $budget = false;
    foreach ($VP as $P) { $D = pjb_data($P); $done = pjb_project_done($P, $D); $rows = pjb_rows_shown($D['rows'], $F); $budget = $budget || $D['budget'];
        if ($done && !$wDone) continue; if (!$rows && !($F['q'] === '' && !$D['rows'] && !$F['att'] && in_array('active', $F['st'], true))) continue;
        if ((string)($P['customer_name'] ?? '') !== '') $cust[(int)$P['customer_id']] = (string)$P['customer_name'];
        if (!$done) foreach ($D['delays'] as $d) $delays[] = $d + ['prj' => (string)$P['project_code']];
        $B[] = ['P' => $P, 'D' => $D, 'T' => pjb_total_cells($D, (int)$P['id']), 'rows' => $rows, 'done' => $done]; }
    usort($delays, fn($a, $b) => [$b['days'], $a['prj']] <=> [$a['days'], $b['prj']]);
    $vn = (string)$VP[0]['vessel'];
    return ['title' => $vn, 'sub' => implode(' · ', array_filter([t('pjb.v_n', ['n' => count($B)]), implode(', ', $cust), t('soa.as_of', ['d' => fmt_date($today)])])), 'doc_no' => 'GAS-PJD-V' . $vid . '-' . date('Ymd'), 'vessel_id' => $vid, 'customer_id' => count($cust) === 1 ? (int)array_key_first($cust) : 0, 'boards' => $B, 'delays' => $delays, 'budget' => $budget, 'vessel' => $vn];
}
function pjx_cell_text(array $c): string { return trim($c['main'] . ($c['sub'] !== '' ? ' — ' . $c['sub'] : '')); }
function pjx_state_label(string $s): string { return t(['ok' => 'pjb.l_ok', 'run' => 'pjb.l_run', 'bad' => 'pjb.l_bad', 'na' => 'pjb.l_na'][$s] ?? 'pjb.l_na'); }

/** The workbook: «Dashboard» (one line per sub-project, the offer number and amount in their own columns when the offer column is shown) and «Foreseen delays». */
function pjx_sheets(array $X, array $hidden): array {
    $cols = pjx_cols($X['budget'], $hidden); $off = isset($cols['offer']);
    $h = [t('pr.one'), t('rp.customer'), t('pjb.c_sub'), t('hre.description'), t('pjx.c_rowstatus')]; foreach ($cols as $k => $lbl) $h[] = t($lbl);
    if ($off) array_push($h, t('pjx.c_offer_no'), t('pjx.c_offer_amount'), t('sis.c_cur'));
    array_push($h, t('pjx.c_deadline'), t('pjb.k_forecast'), t('pjx.c_delay_days'), t('pjx.c_attention'));
    $rows = [];
    foreach ($X['boards'] as $b) { $P = $b['P'];
        foreach ($b['rows'] as $r) { $s = $r['sub']; $line = [(string)$P['project_code'], (string)($P['customer_name'] ?? ''), $s ? (string)$s['code'] : t('pjb.project_level'), $s ? (string)$s['name'] : t('pjb.project_level_h'), t('pr.' . pjb_row_status($r))];
            foreach ($cols as $k => $lbl) $line[] = pjx_cell_text($r['cells'][$k] ?? pjb_cell('na', '—'));
            if ($off) { $cur = array_key_first($r['offer_amt']); array_push($line, implode(', ', $r['offer_nos']), $cur !== null ? round((float)$r['offer_amt'][$cur], 2) : '', count($r['offer_amt']) > 1 ? pjb_money($r['offer_amt']) : (string)($cur ?? '')); }
            array_push($line, (string)($r['deadline'] ?? ''), (string)($r['forecast'] ?? ''), (int)$r['delay'] ?: '', pjb_row_kind($r) === 'attention' ? t('pjx.yes') : ''); $rows[] = $line; }
        if ($b['D']['rows']) { $line = [(string)$P['project_code'], (string)($P['customer_name'] ?? ''), t('pjb.whole'), t('pjb.f_whole_all', ['n' => count($b['D']['rows'])]), t('pr.' . ($b['done'] ? 'completed' : 'active'))];
            foreach ($cols as $k => $lbl) $line[] = pjx_cell_text($b['T'][$k] ?? pjb_cell('na', '—'));
            if ($off) { $am = $b['D']['tot']['amt']; $cur = array_key_first($am); array_push($line, '', $cur !== null ? round((float)$am[$cur], 2) : '', count($am) > 1 ? pjb_money($am) : (string)($cur ?? '')); }
            array_push($line, (string)($b['D']['delivery'] ?? ''), (string)($b['D']['forecast'] ?? ''), (int)$b['D']['slip'] > 0 ? (int)$b['D']['slip'] : '', $b['D']['bad_rows'] ? t('pjx.yes') : ''); $rows[] = $line; } }
    $w = [16, 26, 14, 40, 14]; foreach ($cols as $k => $lbl) $w[] = 26; if ($off) array_push($w, 26, 14, 8); array_push($w, 12, 12, 9, 10);
    $d = []; foreach ($X['delays'] as $x) $d[] = [(string)$x['prj'], (string)$x['sub'], $x['days'] > 0 ? (int)$x['days'] : t('pjb.at_risk'), (string)$x['text']];
    return [['name' => t('pjb.title'), 'first' => true, 'header' => $h, 'rows' => $rows, 'widths' => $w], ['name' => t('pjb.delays'), 'header' => [t('pr.one'), t('pjb.c_sub'), t('pjb.c_days'), t('pjb.c_cause')], 'rows' => $d, 'widths' => [16, 16, 10, 110]]];
}

/** The PDF: A4 landscape, the house frame, one table per project with the cells tinted as on the page, then the foreseen delays. */
function pjx_pdf(array $X, array $hidden): string { $first = pjx_pdf_run($X, $hidden, 0); return pjx_pdf_run($X, $hidden, $first[1])[0]; }
function pjx_pdf_run(array $X, array $hidden, int $pages): array {
    require_once __DIR__ . '/accpdf.php';
    $bd = function_exists('br_doc') ? br_doc(null) : ['logo' => null, 'name' => 'Golden Automation Systems', 'lines' => [], 'footer' => ''];
    $A = new AccReport(t('pjb.title'), $X['doc_no'] . ' · ' . $X['sub'], $X['doc_no'], $pages, $bd); $pdf = $A->pdf; $L = $A->L;
    $tint = ['ok' => ['#E6F2E7', '#17521B'], 'run' => ['#FDF3D6', '#5C4700'], 'bad' => ['#FBE2DF', '#8F1D17'], 'na' => ['#EEF0F3', '#5B6676']];
    $keys = array_keys(pjx_cols($X['budget'], $hidden)); $labels = pjx_cols($X['budget'], $hidden); $n = max(1, count($keys)); $w0 = $n <= 6 ? 62.0 : ($n <= 8 ? 46.0 : 36.0); $cw = ($A->W - $w0) / $n;
    $cols = [[t('pjb.c_sub'), $w0, 'L']]; foreach ($keys as $k) $cols[] = [t($labels[$k]), $cw, 'L']; $cx = $A->cx($cols);
    $pdf->setFont('B', 12); $pdf->setColor(AccReport::NAVY); $pdf->text($L, $A->y + 3, mb_substr($X['title'], 0, 120)); $A->y += 7;
    $pdf->setFont('R', 7.4); $pdf->setColor(AccReport::MUTE); $x = $L; foreach (['ok', 'run', 'bad', 'na'] as $st) { $pdf->setColor($tint[$st][0]); $pdf->rect($x, $A->y - 2.4, 3.2, 3.2, 'F'); $pdf->setColor(AccReport::MUTE); $lab = pjx_state_label($st); $pdf->text($x + 4.4, $A->y + 0.3, $lab); $x += 9 + $pdf->width($lab, 'R', 7.4); } $A->y += 4;
    $line = function (string $h1, string $h2, array $cells, bool $total) use ($A, $pdf, $cols, $cx, $keys, $tint, $w0, $cw) {
        $pdf->setFont('R', 6.6); $parts = []; $hh = 0;
        $l1 = $pdf->wrap($h2, $w0 - 3); $l1 = array_slice($l1, 0, 3); $hh = max($hh, 4.2 + count($l1) * 3.0);
        foreach ($keys as $i => $k) { $c = $cells[$k] ?? pjb_cell('na', '—'); $pdf->setFont('B', 7); $m = array_slice($pdf->wrap($c['main'], $cw - 3), 0, 2); $pdf->setFont('R', 6.4); $s2 = $c['sub'] !== '' ? array_slice($pdf->wrap($c['sub'], $cw - 3), 0, 3) : []; $parts[$i] = [$c['state'], $m, $s2]; $hh = max($hh, count($m) * 3.2 + count($s2) * 2.9 + 1.2); }
        $hh += 2.2; $A->need($hh + 0.8); $y = $A->y;
        if ($total) { $pdf->setColor(AccReport::NAVY); $pdf->rect($cx[0], $y, $w0 - 0.6, $hh, 'F'); $pdf->setColor('#FFFFFF'); } else $pdf->setColor(AccReport::NAVY);
        $pdf->setFont('B', 7.4); $pdf->text($cx[0] + 1.5, $y + 3.6, mb_substr($h1, 0, 40)); $pdf->setFont('R', 6.6); if (!$total) $pdf->setColor(AccReport::INK); foreach ($l1 as $j => $ln) $pdf->text($cx[0] + 1.5, $y + 6.8 + $j * 3.0, $ln);
        foreach ($parts as $i => [$st, $m, $s2]) { $x = $cx[$i + 1]; $pdf->setColor($tint[$st][0] ?? $tint['na'][0]); $pdf->rect($x, $y, $cw - 0.6, $hh, 'F'); $pdf->setColor($tint[$st][1] ?? $tint['na'][1]); $yy = $y + 3.6;
            $pdf->setFont('B', 7); foreach ($m as $ln) { $pdf->text($x + 1.5, $yy, $ln); $yy += 3.2; } $pdf->setFont('R', 6.4); foreach ($s2 as $ln) { $pdf->text($x + 1.5, $yy, $ln); $yy += 2.9; } }
        $A->y += $hh + 0.8;
    };
    if (!$X['boards']) { $pdf->setFont('R', 9); $pdf->setColor(AccReport::INK); $pdf->text($L, $A->y + 6, t('pjb.f_none')); }
    foreach ($X['boards'] as $b) { $P = $b['P']; $D = $b['D'];
        $A->h1(trim((string)$P['project_code'] . ' · ' . mb_substr((string)$P['name'], 0, 70)), implode(' · ', array_filter([(string)($P['customer_name'] ?? ''), t('pjb.k_delivery') . ' ' . ($D['delivery'] ? fmt_date($D['delivery']) : '—'), t('pjb.k_forecast') . ' ' . ($D['forecast'] ? fmt_date($D['forecast']) : '—') . ($D['slip'] > 0 ? ' (' . t('pjb.plus_days', ['n' => $D['slip']]) . ')' : ''), t('pjb.k_progress') . ' ' . (int)$D['progress'] . ' %'])));
        $A->onBreak = function (bool $new) use ($A, $cols) { if ($new) { $A->band($cols); $A->y += 0.8; } }; $A->need(20); $A->band($cols); $A->y += 0.8;
        foreach ($b['rows'] as $r) { $s = $r['sub']; $line($s ? (string)$s['code'] : t('pjb.project_level'), $s ? (string)$s['name'] : t('pjb.project_level_h'), $r['cells'], false); }
        if ($D['rows']) $line(t('pjb.whole'), count($b['rows']) < count($D['rows']) ? t('pjb.f_whole_all', ['n' => count($D['rows'])]) : '', $b['T'], true);
        $A->onBreak = null; $hid = count($D['rows']) - count($b['rows']); if ($hid > 0) { $A->need(5); $pdf->setFont('R', 6.8); $pdf->setColor(AccReport::MUTE); $pdf->text($L, $A->y + 3, t('pjb.f_hidden', ['n' => $hid])); $A->y += 5; }
    }
    if ($X['delays']) { $dc = [[t('pr.one'), 26, 'L'], [t('pjb.c_sub'), 26, 'L'], [t('pjb.c_days'), 16, 'R'], [t('pjb.c_cause'), $A->W - 68, 'L']]; $dx = $A->cx($dc);
        $A->h1(t('pjb.delays') . ' (' . count($X['delays']) . ')'); $A->onBreak = function (bool $new) use ($A, $dc) { if ($new) $A->band($dc); }; $A->need(14); $A->band($dc);
        foreach (array_slice($X['delays'], 0, 120) as $d) { $pdf->setFont('R', 7.4); $ls = $pdf->wrap((string)$d['text'], $dc[3][1] - 3); $hh = max(5.2, count($ls) * 3.5 + 1.8); $A->need($hh + 1.4); $by = $A->y + 3.7; $pdf->setColor(AccReport::INK);
            $pdf->text($dx[0] + 1.5, $by, (string)$d['prj']); $pdf->setFont('B', 7.4); $pdf->text($dx[1] + 1.5, $by, mb_substr((string)$d['sub'], 0, 16)); $pdf->setColor(AccReport::RED); $pdf->text($dx[2] + 1.5, $by, $d['days'] > 0 ? '+' . (int)$d['days'] : t('pjb.at_risk'), 'R', $dc[2][1] - 3);
            $pdf->setFont('R', 7.4); $pdf->setColor(AccReport::INK); foreach ($ls as $j => $ln) $pdf->text($dx[3] + 1.5, $by + $j * 3.5, $ln); $A->y += $hh; $A->rule(); }
        $A->onBreak = null; }
    $np = $A->pageCount(); return [$A->bytes(), $np];
}

/** The key of an attachment for the e-mail card: pjb:<p|v><id>:<pdf|xlsx>:<the choice of the page, packed>. */
function pjx_att_key(int $pid, int $vid, string $fmt, array $F, array $hidden): string { $o = $F['keep']; if ($hidden) $o['hide'] = $hidden; return 'pjb:' . ($pid ? 'p' . $pid : 'v' . $vid) . ':' . $fmt . ':' . rtrim(strtr(base64_encode((string) json_encode($o)), '+/', '-_'), '='); }
/** Called by em_attachment(): the file of the dashboard the sender may see — or nothing. */
function pjx_em_attachment(array $p): ?array {
    if (!is_staff() || !function_exists('pjb_has') || !preg_match('/^([pv])(\d+)$/', (string)($p[1] ?? ''), $m)) return null;
    $o = json_decode((string) base64_decode(strtr((string)($p[3] ?? ''), '-_', '+/')), true); $o = is_array($o) ? $o : [];
    $sv = $_GET; $_GET = array_intersect_key($o, ['st' => 1, 'att' => 1, 'q' => 1, 'hide' => 1]); try { $F = pjb_filter(); $hidden = pjx_hidden(); } finally { $_GET = $sv; }   // the same reading and checks as the page
    $X = pjx_build($m[1] === 'p' ? (int)$m[2] : 0, $m[1] === 'v' ? (int)$m[2] : 0, $F); if (!$X) return null;
    if (($p[2] ?? 'pdf') === 'xlsx') { require_once __DIR__ . '/xlsxw.php'; return [xlsx_bytes(pjx_sheets($X, $hidden)), $X['doc_no'] . '.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']; }
    return [pjx_pdf($X, $hidden), $X['doc_no'] . '.pdf', 'application/pdf'];
}
/** Sends the file asked for by &format= and ends the request. */
function pjx_download(array $X, array $hidden, string $fmt): void {
    if ($fmt === 'xlsx') { require_once __DIR__ . '/xlsxw.php'; xlsx_download($X['doc_no'] . '.xlsx', pjx_sheets($X, $hidden)); exit; }
    $b = pjx_pdf($X, $hidden); header('Content-Type: application/pdf'); header('Cache-Control: no-store'); header('Content-Disposition: inline; filename="' . $X['doc_no'] . '.pdf"'); header('Content-Length: ' . strlen($b)); echo $b; exit;
}
