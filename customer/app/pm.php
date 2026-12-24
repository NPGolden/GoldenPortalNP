<?php
/**
 * GAS Customer Portal — Project-management core.           GAS-CP-R3-001
 *
 * Roles, project tree, 7-stage process line, visibility rules, file
 * storage, and the small data helpers every PM view shares.
 */
declare(strict_types=1);

/* ------------------------------------------------------------ roles */

function is_staff(): bool {
    $u = current_user();
    return $u && in_array($u['role'] ?? 'customer', ['staff', 'admin'], true);
}
function is_cp_admin(): bool {
    $u = current_user();
    return $u && ($u['role'] ?? '') === 'admin';
}
function require_staff(): array {
    $u = require_login();
    if (!is_staff()) { http_response_code(403); exit(t('err.noaccess')); }
    return $u;
}
function require_cp_admin(): array {
    $u = require_login();
    if (!is_cp_admin()) { http_response_code(403); exit(t('err.noaccess')); }
    return $u;
}

/** SQL fragment restricting rows to what the signed-in person may see.
 *  Staff see everything; a customer sees only their own customer_id. */
function scope_sql(string $alias = 'p'): array {
    if (is_staff()) return function_exists('br_scope_sql') ? br_scope_sql($alias) : ['1 = 1', []];   // R24-003 branch scope (off by default)
    $u = current_user();
    return ["{$alias}.customer_id = ?", [(int)$u['customer_id']]];
}

/** Visibility filter for comments / notes / files: customers only ever
 *  see 'external'; staff see both. */
/** R97-100: staff, and not building the owner's copy of a report right now. Content that is internal is decided with this, not with is_staff(). */
function staff_view(): bool { return is_staff() && !(function_exists('wk_as_owner') && wk_as_owner()); }
function vis_sql(string $col = 'visibility'): array {
    return staff_view() ? ['1 = 1', []] : ["{$col} = 'external'", []];
}

/** Breadcrumb link to a project on the project list (opened and scrolled to).   R24-002 */
function pr_link(int $pid, ?string $code, ?string $name = null): string {
    $label = (string)($code ?: $name ?: ('#' . $pid));
    return '<a href="' . url('projects', ['q' => $label, 'f' => 1, 'open' => $pid]) . '#pr' . $pid . '" title="' . e((string)($name ?? '')) . '">' . e($label) . '</a>';
}

/* ------------------------------------------------------- project tree */

/** The delimiter that separates a main project from its sub-projects in
 *  the ERP code. "GY-85-02.Y.01" -> main "GY-85-02", sub "Y.01". */
const PROJECT_SUB_DELIM = 'Y.';

/** Split an ERP project code into [mainCode, subCode|null]. */
/* ---- R97-075: sub-project codes are compared loosely, so the same code typed another way is not a second sub-project */
/** A code as it is compared: capitals, no spaces, Greek capitals that look like Latin ones written as Latin (Υ.028 = Y.028 = y.028 = "Y. 028"). */
function sp_code_norm(?string $c): string {
    $c = mb_strtoupper(preg_replace('/\s+/u', '', (string)$c));
    return strtr($c, ['Α' => 'A', 'Β' => 'B', 'Ε' => 'E', 'Ζ' => 'Z', 'Η' => 'H', 'Ι' => 'I', 'Κ' => 'K', 'Μ' => 'M', 'Ν' => 'N', 'Ο' => 'O', 'Ρ' => 'P', 'Τ' => 'T', 'Υ' => 'Y', 'Χ' => 'X']);
}
/** Another sub-project of the project with the same code (loosely): its row, or null. */
function sp_find_by_code(int $pid, string $code, int $exceptId = 0): ?array {
    $n = sp_code_norm($code); if ($n === '') return null;
    foreach (all('SELECT * FROM subprojects WHERE project_id = ? AND id <> ? ORDER BY id', [$pid, $exceptId]) as $r) if (sp_code_norm($r['code']) === $n) return $r;
    return null;
}
/** Every group of sub-projects that share a code in one project: ['<project>|<code>' => [ids]]. */
function sp_doubles(): array {
    $g = []; foreach (all("SELECT id, project_id, code FROM subprojects WHERE code IS NOT NULL AND code <> ''") as $r) $g[(int)$r['project_id'] . '|' . sp_code_norm($r['code'])][] = (int)$r['id'];
    return array_filter($g, fn($ids) => count($ids) > 1);
}
function split_project_code(string $code): array {
    $code = trim($code);
    $pos  = strpos($code, PROJECT_SUB_DELIM);
    if ($pos === false) return [$code, null];
    $main = rtrim(substr($code, 0, $pos), '.-_ /');
    $sub  = substr($code, $pos);                      // keep the "Y.01" part
    return [$main !== '' ? $main : $code, $sub];
}

/** R57-002: is this staff member a project manager at all — PM of at least one project, or a staff role named "Project Manager"?
 *  Every PM may edit teams and budgets of every project, not only his own, so work is not held up by one person. */
/** R72-010: a manager for the Golden PM app — a staff role whose name contains "Manager" or "CEO" / "Owner", or someone who manages a discipline or people in HR. */
function pm_is_manager(?int $uid = null): bool {
    static $c = [];
    $uid = $uid ?? (int)(current_user()['id'] ?? 0); if (!$uid || !is_staff()) return false;
    if (!isset($c[$uid])) {
        $c[$uid] = (bool) scalar("SELECT COUNT(*) FROM customer_users cu JOIN staff_roles r ON r.id = cu.staff_role_id WHERE cu.id = ? AND (LOWER(r.name) LIKE '%manager%' OR LOWER(r.name) IN ('ceo', 'coo', 'owner'))", [$uid]);
        if (!$c[$uid]) try { $c[$uid] = (bool) scalar('SELECT COUNT(*) FROM disciplines WHERE manager_user_id = ?', [$uid]) || (bool) scalar('SELECT COUNT(*) FROM customer_users WHERE manager_user_id = ? AND is_active = 1', [$uid]); } catch (Throwable $e) {}
    }
    return $c[$uid];
}
function pm_is_pm(?int $uid = null): bool {
    static $c = [];
    $uid = $uid ?? (int)(current_user()['id'] ?? 0); if (!$uid || !is_staff()) return false;
    if (!isset($c[$uid])) $c[$uid] = (bool) scalar("SELECT (SELECT COUNT(*) FROM projects WHERE pm_user_id = ?) + (SELECT COUNT(*) FROM customer_users cu JOIN staff_roles r ON r.id = cu.staff_role_id WHERE cu.id = ? AND LOWER(r.name) LIKE '%project manager%')", [$uid, $uid]);
    return $c[$uid];
}

/** Load the tree the current person may see: main projects with their
 *  sub-projects (ordered), each sub carrying its 7 stage percentages. */
function project_tree(?int $onlyProject = null): array {
    [$scope, $args] = scope_sql('p');
    $w = "WHERE {$scope}";
    if ($onlyProject) { $w .= ' AND p.id = ?'; $args[] = $onlyProject; }
    $projects = all("SELECT p.*, v.name AS vessel, c.name AS customer_name
                     FROM projects p
                     LEFT JOIN vessels v ON v.id = p.vessel_id
                     LEFT JOIN customers c ON c.id = p.customer_id
                     {$w}
                     ORDER BY FIELD(p.status,'active','quoted','onhold','completed'), p.project_code, p.name", $args);
    if (!$projects) return [];
    $ids  = implode(',', array_map('intval', array_column($projects, 'id')));
    $subs = all("SELECT s.*, vs.name AS system_name
                 FROM subprojects s LEFT JOIN vessel_systems vs ON vs.id = s.system_id
                 WHERE s.project_id IN ({$ids})
                 ORDER BY SUBSTRING_INDEX(s.code, '.', 1), CAST(SUBSTRING_INDEX(s.code, '.', -1) AS UNSIGNED), s.code, s.name");   // R93-009: by code, not by the manual sort_order

    $by = [];
    foreach ($subs as $s) $by[(int)$s['project_id']][] = $s;
    foreach ($projects as &$p) $p['subs'] = $by[(int)$p['id']] ?? [];
    return $projects;
}

/** Filtered, paged variant of project_tree() for the Projects page.
 *  $f: status => [..], customer => id, vessel => id, pm => name, q => text.
 *  Returns ['rows' => main projects with subs, 'total' => count]. */
function project_tree_filtered(array $f, int $limit, int $offset): array {
    [$scope, $args] = scope_sql('p');
    $w = ["{$scope}"];
    if (!empty($f['status']))   { $w[] = 'p.status IN (' . implode(',', array_fill(0, count($f['status']), '?')) . ')'; array_push($args, ...$f['status']); }
    if (!empty($f['customer'])) { $w[] = 'p.customer_id = ?'; $args[] = (int)$f['customer']; }
    if (!empty($f['vessel']))   { $w[] = 'p.vessel_id = ?';   $args[] = (int)$f['vessel']; }
    if (!empty($f['pm']))       { $w[] = 'p.project_manager = ?'; $args[] = $f['pm']; }
    if (!empty($f['branch']) && function_exists('br_filter_sql')) { [$bs, $ba] = br_filter_sql('p', (int)$f['branch']); $w[] = $bs; array_push($args, ...$ba); }   // R24-003
    if (!empty($f['iss']) && function_exists('iss_has') && iss_has()) {   // R97-162: projects by their open issues (the viewer's visibility applies)
        $ic = ['any' => "ix.status <> 'closed'", 'open' => "ix.status = 'open'", 'in_progress' => "ix.status = 'in_progress'", 'overdue' => "ix.status <> 'closed' AND ix.due_on IS NOT NULL AND ix.due_on < CURDATE()", 'high' => "ix.status <> 'closed' AND ix.priority = 'high'"][$f['iss']] ?? null;
        if ($ic) $w[] = "EXISTS (SELECT 1 FROM sp_issues ix WHERE ix.project_id = p.id AND {$ic} AND " . iss_vis_sql('ix') . ')';
    }
    if (($f['q'] ?? '') !== '') {
        $like = '%' . $f['q'] . '%';
        $w[] = '(p.project_code LIKE ? OR p.erp_code LIKE ? OR p.name LIKE ? OR v.name LIKE ? OR c.name LIKE ? OR p.project_manager LIKE ?
                 OR EXISTS (SELECT 1 FROM subprojects sx LEFT JOIN vessel_systems vsx ON vsx.id = sx.system_id
                            WHERE sx.project_id = p.id AND (sx.code LIKE ? OR sx.name LIKE ? OR vsx.name LIKE ?)))';
        array_push($args, ...array_fill(0, 9, $like));
    }
    $from = 'FROM projects p LEFT JOIN vessels v ON v.id = p.vessel_id LEFT JOIN customers c ON c.id = p.customer_id WHERE ' . implode(' AND ', $w);
    $total = (int) scalar("SELECT COUNT(*) {$from}", $args);
    $subsTotal = (int) scalar("SELECT COUNT(*) FROM subprojects s WHERE s.project_id IN (SELECT p.id {$from})", $args);
    $projects = all("SELECT p.*, v.name AS vessel, c.name AS customer_name {$from}
                     ORDER BY FIELD(p.status,'active','quoted','onhold','completed'), p.project_code, p.name
                     LIMIT " . (int)$limit . ' OFFSET ' . (int)$offset, $args);
    if ($projects) {
        $ids  = implode(',', array_map('intval', array_column($projects, 'id')));
        $hidden = [];
        $subs = all("SELECT s.*, vs.name AS system_name FROM subprojects s LEFT JOIN vessel_systems vs ON vs.id = s.system_id
                     WHERE s.project_id IN ({$ids}) ORDER BY SUBSTRING_INDEX(s.code, '.', 1), CAST(SUBSTRING_INDEX(s.code, '.', -1) AS UNSIGNED), s.code, s.name");   // R93-009: by code, not by the manual sort_order
        inv_apply($subs);   // R94-001: invoicing state from proformas / invoices
        $showDone = !empty($_GET['sc']); foreach ($subs as $k => $sx) if (!$showDone && ($sx['status'] ?? '') === 'completed') { $hidden[(int)$sx['project_id']] = ($hidden[(int)$sx['project_id']] ?? 0) + 1; unset($subs[$k]); }

        $by = [];
        foreach ($subs as $s) $by[(int)$s['project_id']][] = $s;
        foreach ($projects as &$p) { $p['subs'] = $by[(int)$p['id']] ?? []; $p['subs_hidden'] = $hidden[(int)$p['id']] ?? 0; }
        unset($p);
    }
    return ['rows' => $projects, 'total' => $total, 'subs_total' => $subsTotal];
}

/** Paging controls that keep every active filter. */
function pager_html(string $slug, int $page, int $total, int $per, array $keep, string $param = 'page'): string {
    $pages = max(1, (int) ceil($total / max(1, $per)));
    $a = $total ? ($page - 1) * $per + 1 : 0; $b = min($total, $page * $per);
    $h = '<div class="pager"><span class="hint">' . e(t('pg.showing', ['a' => $a, 'b' => $b, 'n' => $total])) . '</span>';
    if ($pages > 1) {
        $h .= '<span class="pager-nav">';
        $h .= $page > 1 ? '<a class="btn btn--ghost btn--sm" href="' . url($slug, $keep + [$param => $page - 1]) . '">&lsaquo;</a>' : '<span class="btn btn--ghost btn--sm is-off">&lsaquo;</span>';
        $h .= '<span class="hint">' . e(t('pg.page', ['n' => $page, 'total' => $pages])) . '</span>';
        $h .= $page < $pages ? '<a class="btn btn--ghost btn--sm" href="' . url($slug, $keep + [$param => $page + 1]) . '">&rsaquo;</a>' : '<span class="btn btn--ghost btn--sm is-off">&rsaquo;</span>';
        $h .= '</span>';
    }
    return $h . '</div>';
}

/** Page a list that is already loaded: the slice for the current page and a pager bar with the 25 / 50 / 100
 *  per-page chips (?page=N&per=N). Totals computed from the full list stay valid.   GAS-CP-R24-003 */
function page_list(array $rows, string $slug, array $keep = [], string $param = 'page'): array {
    [$off, $per, $html] = page_window(count($rows), $slug, $keep, $param); return [array_slice($rows, $off, $per), $html];
}
/** R97-287: the same bar for a list that reads only its page from the database: give the number of rows, get [offset, rows per page, bar]. */
function page_window(int $total, string $slug, array $keep = [], string $param = 'page'): array {
    $per = per_page(); $pages = max(1, (int) ceil($total / $per)); $page = min($pages, max(1, (int)($_GET[$param] ?? 1)));
    $keep = array_filter($keep, fn($v) => $v !== '' && $v !== null && $v !== [] && $v !== 0 && $v !== false); unset($keep[$param], $keep['per']);
    if ($param !== 'page') foreach ($_GET as $k => $v) if (!isset($keep[$k]) && preg_match('/^[a-z]+page$/', (string)$k) && $k !== $param) $keep[$k] = $v;   // other tables on the page keep their page
    $off = ($page - 1) * $per;
    if ($total <= 25 && $per === 25) return [$off, $per, ''];
    $html = pager_html($slug, $page, $total, $per, $keep + ['per' => $per], $param);
    $chips = '<span class="pager-per"><span class="hint">' . tt('pg.per') . '</span>';
    foreach ([25, 50, 100] as $n) $chips .= $n === $per ? '<span class="btn btn--sm btn--ghost is-on">' . $n . '</span>' : '<a class="btn btn--sm btn--ghost" href="' . url($slug, $keep + ['per' => $n]) . '">' . $n . '</a>';
    return [$off, $per, str_replace('</div>', $chips . '</span></div>', $html)];
}

/** Per-page selection (25 / 50 / 100) from the request. */
function per_page(): int {
    // R60-003: the choice is remembered for the session, so links that do not carry ?per= (expand, sort, actions, Back) keep it
    if (isset($_GET['per'])) { $per = (int)$_GET['per']; if (in_array($per, [25, 50, 100], true)) { $_SESSION['per_page'] = $per; return $per; } }
    $per = (int)($_SESSION['per_page'] ?? 25);
    return in_array($per, [25, 50, 100], true) ? $per : 25;
}

/** Golden A/S staff accounts (active staff + admins) with their Golden
 *  role, Project Managers first — the pick-list for project managers. */
function staff_users(): array {
    $r = all("SELECT cu.id, cu.full_name, cu.email, cu.role, r.name AS role_name
                FROM customer_users cu LEFT JOIN staff_roles r ON r.id = cu.staff_role_id
                WHERE cu.role IN ('staff','admin') AND cu.is_active = 1
                ORDER BY (r.name = 'Project Manager') DESC, r.sort_order, cu.full_name");
    return function_exists('hr_here') ? hr_here($r) : $r;   // R97-094: without the people who are not active in HR
}

/** Resolve the PM fields for a project from the posted pm_user_id:
 *  [pm_user_id|null, project_manager name|null]. 'keep' leaves a legacy
 *  free-text name in place. */
function pm_from_post(?string $current = null): array {
    $v = (string)($_POST['pm_user_id'] ?? '');
    if ($v === 'keep') return [null, $current];
    if ($v === '' || !ctype_digit($v)) return [null, null];
    $u = one("SELECT id, full_name FROM customer_users WHERE id = ? AND role IN ('staff','admin')", [(int)$v]);
    return $u ? [(int)$u['id'], $u['full_name']] : [null, null];
}

/** Find a staff account by full name or email (imports). */
function staff_by_name(string $name): ?array {
    $name = trim($name);
    if ($name === '') return null;
    return one("SELECT id, full_name FROM customer_users WHERE role IN ('staff','admin') AND (LOWER(full_name) = LOWER(?) OR LOWER(email) = LOWER(?)) LIMIT 1", [$name, $name]);
}

/* ------------------------------------------------------ process line */

/** The seven stages, in order, with their column names. */
function stage_defs(): array {
    return [
        'engineering'   => ['col' => 'pct_engineering',   'key' => 'st.engineering'],
        'procurement'   => ['col' => 'pct_procurement',   'key' => 'st.procurement'],
        'production'    => ['col' => 'pct_production',    'key' => 'st.production'],
        'fat'           => ['col' => 'pct_fat',           'key' => 'st.fat'],
        'installation'  => ['col' => 'pct_installation',  'key' => 'st.installation'],
        'sathat'        => ['col' => 'pct_sathat',        'key' => 'st.sathat'],
        'commissioning' => ['col' => 'pct_commissioning', 'key' => 'st.commissioning'],
    ];
}

/** A stage marked "not applicable" is stored as -1 (R24-004): it is left out of every average and shown as N/A. */
const PCT_NA = -1;
function pct_na($v): bool { return (int)$v < 0; }
function pct_txt($v): string { return pct_na($v) ? t('sp.na') : ((int)$v . '%'); }
/** Average of the stage percentages that apply (0 when none applies). */
function pct_avg(array $vals): int { $vals = array_values(array_filter(array_map('intval', $vals), fn($v) => $v >= 0)); return $vals ? (int) round(array_sum($vals) / count($vals)) : 0; }
/** Overall % for a sub-project — the stages that apply, equal weights. */
function overall_pct(array $sub): int {
    $vals = []; foreach (stage_defs() as $d) $vals[] = (int)($sub[$d['col']] ?? 0);
    return pct_avg($vals);
}

/** Render the 7-stage process line as filled segments.
 *  Each stage is a rounded block that fills from the left in proportion to
 *  its %: green when complete, gold while in progress, outlined when not
 *  started. $compact = the tree-row version: a short stage abbreviation
 *  sits inside each bar (ENG, PROC, …) so the row reads without hovering;
 *  the tooltip still carries the full name and the percentage. */
function process_line(array $sub, bool $compact = false): string {
    $h = '<div class="stepper' . ($compact ? ' stepper--compact' : '') . '" role="list">';
    foreach (stage_defs() as $slug => $d) {
        $raw  = (int)($sub[$d['col']] ?? 0); $na = pct_na($raw);
        $pct  = $na ? 0 : max(0, min(100, $raw));
        $tone = $na ? 'na' : ($pct >= 100 ? 'done' : ($pct > 0 ? 'active' : 'todo'));
        $lbl  = t($d['key']); $ptxt = $na ? t('sp.na') : $pct . '%';
        $fed = in_array($slug, $sub['_fed'] ?? [], true);                                                   // R42-001: stage fed from the production orders
        $h .= '<div class="seg seg--' . $tone . ($fed ? ' seg--fed' : '') . '" role="listitem" title="' . e($lbl . ' · ' . ($na ? t('sp.na_long') : $pct . '%') . ($fed ? ' · 🏭 ' . t('pd.fed_mark') : '')) . '">'
            . '<i class="seg-fill" style="width:' . $pct . '%"></i>'
            . ($compact
                ? '<span class="seg-abbr"><b>' . e(t('st.ab.' . $slug)) . ($fed ? '<s class="seg-fed">🏭</s>' : '') . '</b><em>' . e($ptxt) . '</em></span>'
                : '<span class="seg-txt"><b>' . e($lbl) . ($fed ? ' <s class="seg-fed">🏭</s>' : '') . '</b><em>' . e($ptxt) . '</em></span>')
            . '</div>';
    }
    return $h . '</div>';
}

/** Overall progress as a single filled pill with the percentage inside. */
function overall_pill(array $sub): string {
    $pct  = overall_pct($sub);
    $tone = $pct >= 100 ? 'done' : ($pct > 0 ? 'active' : 'todo');
    return '<div class="opill opill--' . $tone . '" title="' . e(t('sp.overall')) . ' ' . $pct . '%">'
         . '<i style="--w:' . $pct . '%"></i><span>' . $pct . '%</span></div>';
}

/* ------------------------------------------------------------- files */

function cp_storage(): string {
    return rtrim((string) cfg('app.storage_path', dirname(__DIR__) . '/storage/uploads'), '/');
}

/** Store an uploaded file under storage/uploads/YYYY/MM and record it.
 *  Returns the sp_files id, or null when nothing valid was uploaded. */
function cp_store_file(array $file, int $projectId, ?int $subId, string $kind, string $visibility,
                       ?string $title = null, ?int $noteId = null, ?int $fsrId = null, array $meta = []): ?int {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) return null;
    $allowed = ['image/jpeg','image/png','image/webp','image/gif','image/svg+xml',
                'application/pdf',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/msword','application/vnd.ms-excel','application/zip','application/octet-stream'];
    $mime = (string)(mime_content_type($file['tmp_name']) ?: ($file['type'] ?? 'application/octet-stream'));
    $ext  = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    if (!in_array($mime, $allowed, true) && !in_array($ext, ['dwg','dxf','xlsx','docx','pdf','png','jpg','jpeg','svg'], true)) {
        throw new RuntimeException(t('err.filetype'));
    }
    $dir = cp_storage() . '/' . date('Y/m');
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $stored = date('Y/m') . '/' . bin2hex(random_bytes(8)) . ($ext ? '.' . $ext : '');
    if (!move_uploaded_file($file['tmp_name'], cp_storage() . '/' . $stored)) {
        throw new RuntimeException(t('err.upload'));
    }
    $u = current_user();
    $vals = [$projectId, $subId, $kind, $title ?: null, $stored, mb_substr((string)$file['name'], 0, 255), $mime,
             (int)$file['size'], $visibility, $noteId, (int)($u['id'] ?? 0) ?: null];
    try {
        q('INSERT INTO sp_files (project_id, subproject_id, kind, title, stored_name, original_name, mime_type,
                                 size_bytes, visibility, note_id, uploaded_by, fsr_id)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$vals, $fsrId]);
    } catch (Throwable $e) {                                   // before the R7 migration: no fsr_id column
        q('INSERT INTO sp_files (project_id, subproject_id, kind, title, stored_name, original_name, mime_type,
                                 size_bytes, visibility, note_id, uploaded_by)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', $vals);
    }
    $newId = (int) db()->lastInsertId();
    if (function_exists('ar_file_new')) ar_file_new('sp_files', $newId, $meta);          // R20: file it in the archive
    return $newId;
}

/** Store generated bytes (a PDF, a .docx, a signature PNG) as an sp_files
 *  row under storage/uploads; returns the file id.               R7 */
function cp_store_bytes(string $bytes, string $originalName, string $mime, int $projectId, ?int $subId, string $kind,
                        string $visibility = 'external', ?int $fsrId = null, ?string $title = null, array $meta = []): int {
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $dir = cp_storage() . '/' . date('Y/m');
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $stored = date('Y/m') . '/' . bin2hex(random_bytes(8)) . ($ext ? '.' . $ext : '');
    if (file_put_contents(cp_storage() . '/' . $stored, $bytes) === false) throw new RuntimeException(t('err.upload'));
    $u = current_user();
    q('INSERT INTO sp_files (project_id, subproject_id, kind, title, stored_name, original_name, mime_type, size_bytes, visibility, fsr_id, uploaded_by)
       VALUES (?,?,?,?,?,?,?,?,?,?,?)',
      [$projectId, $subId, $kind, $title, $stored, mb_substr($originalName, 0, 255), $mime, strlen($bytes), $visibility, $fsrId, (int)($u['id'] ?? 0) ?: null]);
    $newId = (int) db()->lastInsertId();
    if (function_exists('ar_file_new')) ar_file_new('sp_files', $newId, $meta);          // R20
    return $newId;
}
/** Read a stored file's bytes (null when missing). */
function cp_file_bytes(?int $fileId): ?string {
    if (!$fileId) return null;
    $f = one('SELECT stored_name FROM sp_files WHERE id = ?', [$fileId]);
    $p = $f ? cp_storage() . '/' . $f['stored_name'] : '';
    return ($p && is_file($p)) ? (string) file_get_contents($p) : null;
}
/** Delete a stored file (row + bytes). */
function cp_delete_file(?int $fileId): void {
    if (!$fileId) return;
    $f = one('SELECT stored_name FROM sp_files WHERE id = ?', [$fileId]);
    if (!$f) return;
    $p = cp_storage() . '/' . $f['stored_name']; if (is_file($p)) @unlink($p);
    q('DELETE FROM sp_files WHERE id = ?', [$fileId]);
}

/** Normalise $_FILES['x'] (single or multiple) into a list of file arrays. */
function files_list(string $field): array {
    if (empty($_FILES[$field])) return [];
    $f = $_FILES[$field];
    if (!is_array($f['name'])) return [$f];
    $out = [];
    foreach ($f['name'] as $i => $n) {
        $out[] = ['name' => $n, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i],
                  'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    }
    return $out;
}

/** R77-010: a photo at document size — 1200 px JPEG from the thumbnail cache — so a report with dozens of phone photos renders in seconds within memory; falls back to the original. */
function cp_photo_bytes(int $fileId): ?string {
    $f = one('SELECT id, stored_name, mime_type FROM sp_files WHERE id = ?', [$fileId]); if (!$f) return null;
    $path = cp_storage() . '/' . $f['stored_name']; if (!is_file($path)) return null;
    if (str_starts_with((string)$f['mime_type'], 'image/') && ($tp = cp_thumb_path($f, $path, 1200))) return (string) file_get_contents($tp);
    return (string) file_get_contents($path);
}
/** Generous limits for building a document: many photos take time and RAM on shared hosting. */
function cp_doc_budget(): void { @set_time_limit(300); $cur = ini_get('memory_limit'); if ($cur !== '-1' && up_bytes((string)$cur) < 512 * 1048576) @ini_set('memory_limit', '512M'); ignore_user_abort(true); }
/** R77-009: a cached 480 px JPEG of an image (storage/thumbs/<id>.jpg); null when GD cannot read it — the caller then streams the original. */
function cp_thumb_path(array $f, string $path, int $max = 480): ?string {
    if (!function_exists('imagecreatefromstring') || filesize($path) > 40 * 1048576) return null;
    $dir = cp_storage() . '/thumbs'; if (!is_dir($dir)) @mkdir($dir, 0750, true); $tp = $dir . '/' . (int)$f['id'] . ($max === 480 ? '' : '-' . $max) . '.jpg';
    if (is_file($tp) && filemtime($tp) >= filemtime($path)) return $tp;
    try {
        $info = @getimagesize($path); if (!$info || $info[0] <= 0) return null; [$w, $h] = $info;
        if ($w <= $max && $h <= $max && filesize($path) < ($max > 480 ? 900000 : 300000)) return null;   // small enough already
        $src = @imagecreatefromstring((string)file_get_contents($path)); if (!$src) return null;
        $r = min(1, $max / max($w, $h)); $nw = max(1, (int)round($w * $r)); $nh = max(1, (int)round($h * $r));
        $dst = imagecreatetruecolor($nw, $nh); imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255)); imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        // keep EXIF orientation of phone photos
        if (function_exists('exif_read_data') && $info[2] === IMAGETYPE_JPEG) { $ex = @exif_read_data($path); $o = (int)($ex['Orientation'] ?? 1); if (in_array($o, [3, 6, 8], true)) { $dst = imagerotate($dst, [3 => 180, 6 => -90, 8 => 90][$o], 0); } }
        imagejpeg($dst, $tp, 78); imagedestroy($dst); imagedestroy($src);
        return is_file($tp) ? $tp : null;
    } catch (Throwable $e) { return null; }
}
/** Stream a stored file after an access check. */
function cp_stream_file(int $fileId): void {
    $f = one('SELECT f.*, p.customer_id FROM sp_files f JOIN projects p ON p.id = f.project_id WHERE f.id = ?', [$fileId]);
    if (!$f) { http_response_code(404); exit('Not found'); }
    if (!is_staff()) {
        $u = current_user();
        if ((int)$f['customer_id'] !== (int)$u['customer_id'] || $f['visibility'] !== 'external') {
            http_response_code(403); exit(t('err.noaccess'));
        }
    }
    $path = cp_storage() . '/' . $f['stored_name'];
    if (!is_file($path)) { http_response_code(404); exit('File missing'); }
    if (!empty($_GET['thumb']) && str_starts_with($f['mime_type'], 'image/') && ($tp = cp_thumb_path($f, $path))) { $path = $tp; $f['mime_type'] = 'image/jpeg'; }   // R77-009: 480 px thumbnail for grids
    header('Content-Type: ' . $f['mime_type']);
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, max-age=600');
    $inline = str_starts_with($f['mime_type'], 'image/') || $f['mime_type'] === 'application/pdf';
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . rawurlencode(function_exists('ar_download_name') ? ar_download_name($f) : $f['original_name']) . '"');
    readfile($path);
    exit;
}

/* ------------------------------------------------------------- misc */

function iso_week(string $date): string {
    $t = strtotime($date) ?: time();
    return date('o-\WW', $t);
}

function pill(string $tone, string $label): string {
    return '<span class="pill pill--' . e($tone) . '">' . e($label) . '</span>';
}

/** Status pills shared by owner approvals, class submittals, tests. */
function submittal_pill(string $s): string {
    $m = ['draft' => 'mute', 'submitted' => 'gold', 'approved' => 'green', 'approved_comments' => 'green',
          'rejected' => 'bad', 'resubmitted' => 'gold'];
    return pill($m[$s] ?? 'mute', t('sub.' . $s));
}
function test_pill(string $s): string {
    $m = ['planned' => 'mute', 'performed' => 'gold', 'passed' => 'green', 'punch_open' => 'gold',
          'failed' => 'bad', 'closed' => 'green'];
    return pill($m[$s] ?? 'mute', t('tst.' . $s));
}
function drawing_pill(string $s): string {
    $m = ['pending' => 'gold', 'received' => 'green', 'not_required' => 'mute'];
    return pill($m[$s] ?? 'mute', t('dr.' . $s));
}

/** Load a sub-project the current person may see, with its project. */
function load_subproject(int $id): ?array {
    [$scope, $args] = scope_sql('p');
    array_unshift($args, $id);
    return one("SELECT s.*, p.name AS project_name, p.project_code, p.customer_id, p.vessel_id, p.pm_user_id,
                       v.name AS vessel, vs.name AS system_name, c.name AS customer_name
                FROM subprojects s
                JOIN projects p ON p.id = s.project_id
                LEFT JOIN vessels v ON v.id = p.vessel_id
                LEFT JOIN vessel_systems vs ON vs.id = s.system_id
                LEFT JOIN customers c ON c.id = p.customer_id
                WHERE s.id = ? AND {$scope}", $args);
}

/* ======================================== vessel systems helpers (R9) */

/** True once migrate_cp_r9_systems.sql has added code / abbr columns. */
function sys_has_codes(): bool {
    static $has = null;
    if ($has === null) {
        try { $has = (bool) scalar("SHOW COLUMNS FROM vessel_systems LIKE 'abbr'"); } catch (Throwable $e) { $has = false; }
    }
    return $has;
}
/** Active systems for pick-lists, in drawing-code order. */
function sys_options(): array {
    return all('SELECT vs.* FROM vessel_systems vs WHERE vs.is_active = 1 ORDER BY vs.sort_order, vs.name');
}
/** "MSB — MAIN SWITCHBOARD (10)" when the row carries a code / abbreviation, else the plain name. */
function sys_label(array $s): string {
    $abbr = trim((string)($s['abbr'] ?? '')); $code = trim((string)($s['code'] ?? ''));
    $name = (string)($s['name'] ?? '');
    $out  = $abbr !== '' ? $abbr . ' — ' . $name : $name;
    return $code !== '' ? $out . ' (' . $code . ')' : $out;
}
/** <option> list for a system select. */
function sys_select_options($selected): string {
    $h = '';
    foreach (sys_options() as $s) {
        $h .= '<option value="' . (int)$s['id'] . '"' . ((int)$selected === (int)$s['id'] ? ' selected' : '') . '>' . e(sys_label($s)) . '</option>';
    }
    return $h;
}

/* ================================ colour code & invoicing (R10) */

/** True once migrate_cp_r10_approvals_invoicing.sql has run. */
/** R18: may the signed-in person see money (offer amounts, invoicing)? Owners always (it is their money), administrators always,
 *  Golden A/S staff according to the "Financial data visible" switch of their Golden A/S role (roles default to visible). */
/** R97-086: the QHSE Manager (a staff role named QHSE / HSE / Quality) has no access to the financial data of the company — whatever the
 *  switch of the role, the rights ticked on the account or an administrator account say. Checked by fin_visible(), col_can(), cf_can(),
 *  stk_price_visible() and the accounting rights. */
/** Pages that show financial data: closed to an account that is fin_blocked(), in the router, before any page code runs. */
const FIN_PAGES = ['pipeline', 'report_fin', 'report_sales', 'sales', 'admin_sales', 'collections', 'statement', 'cashflow', 'cost_control', 'acc_register', 'acc_report', 'acc_reports', 'acc_vessel', 'dn_invoicing', 'invoice_new', 'proforma', 'proformas', 'payable', 'payables', 'offer', 'offer_edit', 'offers', 'admin_offer_classes', 'admin_offer_statuses', 'admin_offer_texts', 'system_budget', 'system_budget_bom', 'system_budget_checks', 'system_budget_convert', 'system_budget_feed', 'system_budget_import', 'system_budget_proc', 'system_budgets', 'system_budgets_proc'];
function fin_blocked(): bool {
    static $v = null; if ($v !== null) return $v; $u = current_user(); if (!$u || !is_staff()) return $v = false; if (empty($u['staff_role_id'])) return $v = fin_blocked_more($u);
    try { $n = mb_strtolower(trim((string) scalar('SELECT name FROM staff_roles WHERE id = ?', [(int)$u['staff_role_id']]))); if (preg_match(FIN_QRX, $n)) return $v = true; } catch (Throwable $e) { return $v = false; }
    return $v = fin_blocked_more($u);
}
/** R97-120: the same words that give a position the QHSE menu (QA, QC, quality, HSE …) now also close the financial data — on the staff role (above),
 *  on the discipline, and for a member of the QHSE team. Administrators and Management named in the team keep their figures. */
const FIN_QRX = '/\b(qhse|hse|ehs|quality|qa|qc)\b|ποιότητ|ποιοτικ|ασφάλεια[ςσ]? και υγε/u';
function fin_blocked_more(array $u): bool {
    try {
        if (!empty($u['discipline_id']) && preg_match(FIN_QRX, mb_strtolower(trim((string) scalar('SELECT name FROM disciplines WHERE id = ?', [(int)$u['discipline_id']]))))) return true;
        if (function_exists('qh_team') && in_array((int)$u['id'], qh_team(), true) && !is_cp_admin() && !(function_exists('mgmt_can') && mgmt_can())) return true;
    } catch (Throwable $e) {}
    return false;
}
function fin_visible(): bool {
    static $v = null;
    if ($v !== null) return $v;
    $u = current_user();
    if (!$u) return $v = false;
    if (fin_blocked()) return $v = false;
    if (!is_staff() || is_cp_admin()) return $v = true;
    try {
        if (!(bool) scalar("SHOW COLUMNS FROM staff_roles LIKE 'see_financials'")) return $v = true;
        if (empty($u['staff_role_id'])) return $v = true;
        $f = scalar('SELECT see_financials FROM staff_roles WHERE id = ?', [(int)$u['staff_role_id']]);
        return $v = ($f === null || (int)$f === 1);
    } catch (Throwable $e) { return $v = true; }
}
/** Replacement for a masked amount. */
function fin_masked(): string { return t('fin.hidden'); }
function inv_has(): bool {
    static $has = null;
    if ($has === null) {
        try { $has = (bool) scalar("SHOW COLUMNS FROM subprojects LIKE 'invoicing'"); } catch (Throwable $e) { $has = false; }
    }
    return $has && fin_visible();
}
function inv_states(): array { return ['none' => t('inv.none'), 'partial' => t('inv.partial'), 'full' => t('inv.full')]; }
function inv_norm(string $v): ?string {
    $k = strtolower(preg_replace('/[^a-z0-9]/', '', strtolower($v)));
    $m = ['none' => 'none', 'no' => 'none', 'notinvoiced' => 'none', 'open' => 'none', '0' => 'none',
          'partial' => 'partial', 'partially' => 'partial', 'partiallyinvoiced' => 'partial', 'part' => 'partial',
          'full' => 'full', 'fully' => 'full', 'fullyinvoiced' => 'full', 'invoiced' => 'full', 'yes' => 'full', 'complete' => 'full', '100' => 'full'];
    return $m[$k] ?? null;
}
/* ---- R94-001: invoicing state computed from the documents — contract value = approved offers of the sub-project (gross),
 *      invoiced = accounting invoices registered on its proformas + direct invoices; the manual field survives only as an override. ---- */
function inv_compute_many(array $subIds): array {
    $subIds = array_values(array_unique(array_filter(array_map('intval', $subIds)))); if (!$subIds) return [];
    $in = implode(',', $subIds); $out = array_fill_keys($subIds, ['contract' => 0.0, 'invoiced' => 0.0, 'pct' => 0, 'state' => 'none', 'raw' => 'none', 'raw_pct' => 0, 'override' => null, 'n_pi' => 0, 'n_inv' => 0]);
    try {
        if (function_exists('of_has') && of_has()) {
            $beh = []; foreach (all("SELECT subproject_id, status, gross_total, amount, vat_pct FROM offers WHERE subproject_id IN ($in) AND kind <> 'budget' AND converted_to IS NULL") as $o) {
                $b = function_exists('of_status_behaves') ? of_status_behaves((string)$o['status']) : 'open'; if ($b !== 'approved') continue;
                $g = (float)($o['gross_total'] ?: (float)$o['amount'] * (1 + (float)($o['vat_pct'] ?? 0) / 100)); $out[(int)$o['subproject_id']]['contract'] += $g;
            }
        }
        if (function_exists('pi_has') && pi_has()) {
            // R95-004: every invoice is a ledger row (direct or settling proformas) → invoiced = Σ gross of invoice rows of the sub-project; proformas counted for information
            foreach (all("SELECT pi.subproject_id, pi.kind, pi.gross FROM proformas pi WHERE pi.subproject_id IN ($in) AND pi.status <> 'cancelled'") as $r) {
                $k = (int)$r['subproject_id']; if ($r['kind'] === 'invoice') { $out[$k]['invoiced'] += (float)$r['gross']; $out[$k]['n_inv']++; } elseif ($r['kind'] === 'credit') $out[$k]['invoiced'] += (float)$r['gross'];   /* R95-006: negative */ else $out[$k]['n_pi']++;
            }
        }
        foreach (all("SELECT id, invoicing_override FROM subprojects WHERE id IN ($in) AND invoicing_override IS NOT NULL") as $r) $out[(int)$r['id']]['override'] = (string)$r['invoicing_override'];
    } catch (Throwable $e) {}
    foreach ($out as $k => &$v) {
        if ($v['contract'] > 0.005) $v['pct'] = (int) min(100, round($v['invoiced'] / $v['contract'] * 100));
        else $v['pct'] = $v['invoiced'] > 0.005 ? 100 : 0;
        $v['state'] = $v['invoiced'] <= 0.005 ? 'none' : ($v['pct'] >= 100 || ($v['contract'] > 0.005 && $v['invoiced'] >= $v['contract'] - 0.01) ? 'full' : 'partial'); $v['raw'] = $v['state']; $v['raw_pct'] = $v['pct'];
        if ($v['override']) { $v['state'] = $v['override']; if ($v['override'] === 'full') $v['pct'] = 100; elseif ($v['override'] === 'none') $v['pct'] = 0; }
    }
    unset($v); return $out;
}
function inv_compute(int $subId): array { return inv_compute_many([$subId])[$subId] ?? ['contract' => 0.0, 'invoiced' => 0.0, 'pct' => 0, 'state' => 'none', 'raw' => 'none', 'raw_pct' => 0, 'override' => null, 'n_pi' => 0, 'n_inv' => 0]; }
/** Apply the computed state onto rows that carry 'id' (sub-project rows), setting invoicing / invoiced_pct for the pill. */
function inv_apply(array &$rows): void { $c = inv_compute_many(array_column($rows, 'id')); foreach ($rows as &$r) if (isset($c[(int)$r['id']])) { $r['invoicing'] = $c[(int)$r['id']]['state']; $r['invoiced_pct'] = $c[(int)$r['id']]['pct']; $r['inv_contract'] = $c[(int)$r['id']]['contract']; $r['inv_invoiced'] = $c[(int)$r['id']]['invoiced']; } unset($r); }
/** Sub-project pickers for new / edited records: completed sub-projects are hidden unless they are the current value (R94-001). */
function sp_pick_cond(string $alias = '', int $keep = 0): string { $a = $alias !== '' ? $alias . '.' : ''; return "({$a}status <> 'completed'" . ($keep ? " OR {$a}id = " . (int)$keep : '') . ')'; }
/** Invoicing pill: grey = not invoiced, gold = partial (with the %), green = fully invoiced. */
function inv_pill(array $sub, bool $short = false): string {
    if (!is_staff()) return '';   // R97-454: the invoicing state of a sub-project is accounting information of Golden A/S - not shown to customer accounts
    $st  = (string)($sub['invoicing'] ?? 'none');
    $pct = (int)($sub['invoiced_pct'] ?? 0);
    $tone = ['none' => 'mute', 'partial' => 'gold', 'full' => 'green'][$st] ?? 'mute';
    $lbl = $st === 'partial' && $pct > 0 ? ($short ? t('inv.short_partial', ['n' => $pct]) : t('inv.partial_pct', ['n' => $pct])) : ($short ? t('inv.short_' . $st) : t('inv.' . $st));
    return '<span class="pill pill--' . $tone . ' pill--inv" title="' . e(t('inv.title') . ': ' . t('inv.' . $st) . ($pct ? ' ' . $pct . '%' : '')) . '">' . e($lbl) . '</span>';
}
/** Stage percentages of a main project = average of its sub-projects (completed ones count as 100 on every stage they reached). */
function project_stage_avg(array $subs): array {
    $out = [];
    foreach (stage_defs() as $d) {                       // per stage: only the sub-projects where the stage applies; N/A everywhere → N/A (R30-006)
        $sum = 0; $n = 0;
        foreach ($subs as $s) { $v = (int)($s[$d['col']] ?? 0); if (pct_na($v)) continue; $sum += max(0, min(100, $v)); $n++; }
        $out[$d['col']] = $n ? (int) round($sum / $n) : PCT_NA;
    }
    return $out;
}
/** Overall % of a main project = average of its sub-projects' overall % (each over its applicable stages). */
function project_overall_pct(array $subs): int { return $subs ? pct_avg(array_map('overall_pct', $subs)) : 0; }
/** Invoicing summary of a main project: [none, partial, full] counts. */
function project_inv_summary(array $subs): array {
    $c = ['none' => 0, 'partial' => 0, 'full' => 0];
    foreach ($subs as $s) $c[(string)($s['invoicing'] ?? 'none')] = ($c[(string)($s['invoicing'] ?? 'none')] ?? 0) + 1;
    return $c;
}
/** The legend printed above process lines: stage colours + invoicing colours. */
function process_legend(bool $withInvoicing = true): string {
    $h = '<div class="legend"><span class="legend-t">' . tt('lg.title') . '</span>'
       . '<span class="legend-i"><i class="sw sw--todo"></i>' . tt('lg.todo') . '</span>'
       . '<span class="legend-i"><i class="sw sw--active"></i>' . tt('lg.active') . '</span>'
       . '<span class="legend-i"><i class="sw sw--done"></i>' . tt('lg.done') . '</span>'
       . '<span class="legend-i"><i class="sw sw--na"></i>' . tt('lg.na') . '</span>';
    if ($withInvoicing && inv_has() && is_staff()) {   // R97-454: invoicing is not shown to customer accounts
        $h .= '<span class="legend-sep"></span><span class="legend-t">' . tt('inv.title') . '</span>'
            . '<span class="legend-i"><i class="sw sw--inv-none"></i>' . tt('inv.none') . '</span>'
            . '<span class="legend-i"><i class="sw sw--inv-partial"></i>' . tt('inv.partial') . '</span>'
            . '<span class="legend-i"><i class="sw sw--inv-full"></i>' . tt('inv.full') . '</span>';
    }
    return $h . '</div>';
}

/** A project without vessel: the registered vessel its name points at (name, "(ex. …)" former name, alias), or null.   GAS-CP-R36-006 */
function pr_vessel_guess(array $p): ?array {
    if (!empty($p['vessel_id']) || !function_exists('vm_find')) return null;
    $name = (string)($p['name'] ?? ''); if (trim($name) === '') return null;
    $cands = [$name];
    foreach (preg_split('~\s+[—–-]\s+|\s*[/|]\s*~u', $name) as $part) if (trim($part) !== '') $cands[] = trim($part);
    $cands[] = preg_replace('~\(.*?\)~u', ' ', $name);
    if (($i = mb_strpos($name, '(')) !== false && $i > 0) $cands[] = mb_substr($name, 0, $i);           // "NAME (ex. OLD) — PRJ.0001" → "NAME"
    $noCode = trim(preg_replace('~[^\p{L}\p{N} /.\'-]+~u', ' ', preg_replace('~\b(PRJ|GY|GAS|MY)[.\-]?\d[\w.\-]*~iu', ' ', preg_replace('~\(.*?\)~u', ' ', $name))));   // project codes and stray symbols out
    if ($noCode !== '') $cands[] = $noCode;
    if (($x = vm_ex_name($name)) !== '') $cands[] = $x;
    foreach (array_unique(array_map('trim', $cands)) as $c) {
        if ($c === '' || mb_strlen($c) < 3) continue;
        $keep = function_exists('vm_find_keep'); if ($keep) vm_find_keep(true);   // R97-386: the vessels and aliases are read once for the page
        try { $vid = vm_find($c, null, (int)($p['customer_id'] ?? 0) ?: null); } finally { if ($keep) vm_find_keep(false); }
        if ($vid) { $v = $keep && isset(vm_find_snap()['id'][$vid]) ? array_intersect_key(vm_find_snap()['id'][$vid], ['id' => 1, 'name' => 1, 'customer_id' => 1]) : one('SELECT id, name, customer_id FROM vessels WHERE id = ?', [$vid]); if ($v) return $v; }
    }
    return null;
}

/**
 * R97-014: the customers a vessel may have projects for — its own customer, and every customer reached through the organisations and
 * parties linked to it (related parties of the vessel, ownership history; an organisation counts through the customer it is linked to).
 * @return array<int, int[]> vessel id => customer ids
 */
function vessel_customer_map(): array {
    static $m = null; if ($m !== null) return $m; $m = [];
    foreach (all('SELECT id, customer_id FROM vessels') as $r) { $m[(int)$r['id']] = []; if ((int)$r['customer_id']) $m[(int)$r['id']][(int)$r['customer_id']] = true; }
    $add = function (string $sql) use (&$m) { try { foreach (all($sql) as $r) if ((int)$r['c'] && isset($m[(int)$r['v']])) $m[(int)$r['v']][(int)$r['c']] = true; } catch (Throwable $e) {} };
    $add('SELECT vessel_id v, customer_id c FROM vessel_companies WHERE customer_id IS NOT NULL');
    $add('SELECT vc.vessel_id v, co.customer_id c FROM vessel_companies vc JOIN companies co ON co.id = vc.company_id WHERE co.customer_id IS NOT NULL');
    $add('SELECT vc.vessel_id v, cu.id c FROM vessel_companies vc JOIN companies co ON co.id = vc.company_id AND co.customer_id IS NULL JOIN customers cu ON LOWER(TRIM(cu.name)) = LOWER(TRIM(co.name))');   // an organisation not yet linked to its customer record: same name
    $add('SELECT vessel_id v, customer_id c FROM vessel_owners WHERE customer_id IS NOT NULL');
    $add('SELECT vo.vessel_id v, co.customer_id c FROM vessel_owners vo JOIN companies co ON co.id = vo.company_id WHERE co.customer_id IS NOT NULL');
    foreach ($m as $k => $set) $m[$k] = array_keys($set);
    return $m;
}
function vessel_of_customer(int $vid, int $cid): bool { return $vid > 0 && $cid > 0 && in_array($cid, vessel_customer_map()[$vid] ?? [], true); }

