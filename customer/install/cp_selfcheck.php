<?php
/**
 * Customer Portal deployment self-check.                    GAS-CP-R3-002
 *
 * Upload to  public_html/customer/install/  and open:
 *   https://goldensas.com/customer/install/cp_selfcheck.php
 *
 * Reads the LIVE server and reports, in order, everything a sign-in needs:
 * config, database, tables, migration, accounts, files, storage, sessions.
 * Read-only. Delete when done.
 */
declare(strict_types=1);
/* GAS-CP-R97-458: not for the public. It runs from the command line, or over HTTPS only with the softone.sync_key of app/config.php
   (header X-Sync-Key, or ?key=). Without it the address answers Not found. */
if (PHP_SAPI !== 'cli') {
    $gk = ''; try { $gf = dirname(__DIR__) . '/app/config.php'; $gc = is_file($gf) ? (array) require $gf : []; $gk = trim((string)($gc['softone']['sync_key'] ?? '')); } catch (Throwable $e) { $gk = ''; }
    $gv = trim((string)($_SERVER['HTTP_X_SYNC_KEY'] ?? ($_GET['key'] ?? '')));
    if (strlen($gk) < 16 || $gv === '' || !hash_equals($gk, $gv)) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); exit("Not found\n"); }
    unset($gk, $gv, $gc, $gf);
}
error_reporting(E_ALL); ini_set('display_errors', '1');
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

$root = dirname(__DIR__);
$ok = fn(bool $b) => $b ? '[ OK ]' : '[FAIL]';
@include_once $root . '/app/version.php';
echo "GAS Customer Portal self-check   ", date('c'), "   portal v", defined('CP_VERSION') ? CP_VERSION . ' (' . CP_BUILD . ')' : 'unknown (app/version.php missing)', "\n", str_repeat('=', 64), "\n";
echo "php ", PHP_VERSION, "   extensions: pdo_mysql=", extension_loaded('pdo_mysql') ? 'yes' : 'NO',
     " mbstring=", extension_loaded('mbstring') ? 'yes' : 'NO', " zip=", class_exists('ZipArchive') ? 'yes' : 'NO',
     " simplexml=", extension_loaded('simplexml') ? 'yes' : 'NO', "\n\n";

/* 1. files */
echo "1. Files\n", str_repeat('-', 64), "\n";
foreach (['index.php','app/db.php','app/i18n.php','app/helpers.php','app/auth.php','app/pm.php','app/pm_actions.php','app/xlsx.php','app/docx.php',
          'views/_layout.php','views/login.php','views/projects.php','views/subproject.php','lang/en.php','lang/el.php','lang/it.php','app/config.php'] as $f) {
    $p = $root . '/' . $f; $exists = is_file($p);
    $syntax = '';
    if ($exists && str_ends_with($f, '.php') && function_exists('exec')) {
        @exec('php -l ' . escapeshellarg($p) . ' 2>&1', $o, $rc); $syntax = $rc === 0 ? '' : '  <- SYNTAX ERROR (corrupted upload?)'; $o = [];
    }
    printf("%s %-24s %s%s\n", $ok($exists), $f, $exists ? filesize($p) . ' B' : 'MISSING', $syntax);
}
echo "   index.php requires pm.php: ", $ok(str_contains((string)@file_get_contents($root . '/index.php'), 'app/pm.php')), "\n";

/* 2. config + database */
echo "\n2. Config & database\n", str_repeat('-', 64), "\n";
if (!is_file($root . '/app/config.php')) { echo "[FAIL] app/config.php missing — copy config.sample.php and fill it in.\n"; exit; }
$cfg = require $root . '/app/config.php';
printf("   db host=%s name=%s user=%s\n", $cfg['db']['host'] ?? '?', $cfg['db']['name'] ?? '?', $cfg['db']['user'] ?? '?');
try {
    $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $cfg['db']['host'], (int)($cfg['db']['port'] ?? 3306), $cfg['db']['name']),
                   $cfg['db']['user'], $cfg['db']['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    echo "[ OK ] database connection\n";
} catch (Throwable $e) { echo "[FAIL] database connection: ", $e->getMessage(), "\n"; exit; }

$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
foreach (['customers','customer_users','projects','subprojects'] as $t) printf("%s table %s\n", $ok(in_array($t, $tables, true)), $t);
if (!in_array('customer_users', $tables, true)) { echo "   -> schema never imported. Import install/schema.sql (fresh) in phpMyAdmin.\n"; exit; }
$hasRole = (bool)$pdo->query("SHOW COLUMNS FROM customer_users LIKE 'role'")->fetch();
printf("%s R3 migration (customer_users.role)  %s\n", $hasRole ? '[ OK ]' : '[WARN]', $hasRole ? '' : '— login still works; run migrate_cp_r3_pm_tool.sql for the PM tool');
foreach (['vessel_systems','drawing_requests','sp_comments','ga_items'] as $t) printf("%s table %s\n", $ok(in_array($t, $tables, true)), $t);
$vNull = ($c = $pdo->query("SHOW COLUMNS FROM vessels LIKE 'customer_id'")->fetch(PDO::FETCH_ASSOC)) && strtoupper((string)$c['Null']) === 'YES';
printf("%s R4 migration (vessels.customer_id nullable)  %s\n", $vNull ? '[ OK ]' : '[WARN]', $vNull ? '' : '— run install/migrate_cp_r4_vessels.sql for unassigned vessels');
$r5 = in_array('login_log', $tables, true) && in_array('staff_roles', $tables, true) && (bool)$pdo->query("SHOW COLUMNS FROM customer_users LIKE 'staff_role_id'")->fetch();
printf("%s R5 migration (staff_roles, login_log)  %s\n", $r5 ? '[ OK ]' : '[WARN]', $r5 ? '' : '— run install/migrate_cp_r5_roles_log.sql for Golden roles and login history');
$r6 = (bool)$pdo->query("SHOW COLUMNS FROM customer_users LIKE 'totp_enabled'")->fetch();
printf("%s R6 migration (two-factor, presence)  %s\n", $r6 ? '[ OK ]' : '[WARN]', $r6 ? '' : '— run install/migrate_cp_r6_twofa_presence.sql; until then sign-in is password-only');
$r7 = in_array('fsr_reports', $tables, true) && (bool)$pdo->query("SHOW COLUMNS FROM sp_files LIKE 'fsr_id'")->fetch();
printf("%s R7 migration (field service reports)  %s\n", $r7 ? '[ OK ]' : '[WARN]', $r7 ? '' : '— run install/migrate_cp_r7_fsr.sql for the SF-GLD-014 reports');
$r8 = in_array('job_orders', $tables, true) && (bool)$pdo->query("SHOW COLUMNS FROM fsr_lines LIKE 'work_id'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM sp_files LIKE 'fsr_task'")->fetch();
printf("%s R8 migration (hours per task, work orders)  %s\n", $r8 ? '[ OK ]' : '[WARN]', $r8 ? '' : '— run install/migrate_cp_r8_tasks_jo.sql');
$r9 = (bool)$pdo->query("SHOW COLUMNS FROM vessel_systems LIKE 'abbr'")->fetch();
$r9n = $r9 ? (int)$pdo->query("SELECT COUNT(*) FROM vessel_systems WHERE abbr IS NOT NULL AND is_active = 1")->fetchColumn() : 0;
printf("%s R9 migration (vessel systems: drawing code + abbreviation)  %s\n", $r9 ? '[ OK ]' : '[WARN]', $r9 ? $r9n . ' coded system(s) active' : '— run install/migrate_cp_r9_systems.sql (seeds the 52-system master list)');
$r10 = (bool)$pdo->query("SHOW COLUMNS FROM subprojects LIKE 'invoicing'")->fetch() && in_array('oa_comments', $tables, true);
printf("%s R10 migration (owner decisions online, invoicing status)  %s\n", $r10 ? '[ OK ]' : '[WARN]', $r10 ? '' : '— run install/migrate_cp_r10_approvals_invoicing.sql');
$r11 = in_array('timesheets', $tables, true) && in_array('disciplines', $tables, true) && (bool)$pdo->query("SHOW COLUMNS FROM oa_comments LIKE 'parent_id'")->fetch();
printf("%s R11 migration (timesheets, disciplines, comment replies)  %s\n", $r11 ? '[ OK ]' : '[WARN]', $r11 ? '' : '— run install/migrate_cp_r11_timesheets.sql');
$r14 = in_array('tickets', $tables, true) && (bool)$pdo->query("SHOW COLUMNS FROM fsr_reports LIKE 'ticket_id'")->fetch();
printf("%s R14 migration (tickets, vessel history links)  %s\n", $r14 ? '[ OK ]' : '[WARN]', $r14 ? '' : '— run install/migrate_cp_r14_tickets.sql');
$r15 = in_array('offers', $tables, true) && (bool)$pdo->query("SHOW COLUMNS FROM subprojects LIKE 'deadline'")->fetch();
printf("%s R15 migration (offers, deadlines, weekly notes)  %s\n", $r15 ? '[ OK ]' : '[WARN]', $r15 ? '' : '— run install/migrate_cp_r15_offers_weekly.sql');
$r16 = (bool)$pdo->query("SHOW COLUMNS FROM customer_users LIKE 'ui_theme'")->fetch();
printf("%s R16 migration (user theme)  %s\n", $r16 ? '[ OK ]' : '[WARN]', $r16 ? '' : '— run install/migrate_cp_r16_theme.sql');
$r17 = in_array('contacts', $tables, true) && in_array('contact_vessels', $tables, true);
printf("%s R17 migration (contacts)  %s\n", $r17 ? '[ OK ]' : '[WARN]', $r17 ? '' : '— run install/migrate_cp_r17_contacts.sql');
$r17b = in_array('companies', $tables, true) && (bool)$pdo->query("SHOW COLUMNS FROM contacts LIKE 'channels'")->fetch();
printf("%s R17-002 migration (companies, channels)  %s\n", $r17b ? '[ OK ]' : '[WARN]', $r17b ? '' : '— run install/migrate_cp_r17_companies.sql');
$r17c = in_array('offer_statuses', $tables, true);
printf("%s R17-008 migration (offer statuses)  %s\n", $r17c ? '[ OK ]' : '[WARN]', $r17c ? '' : '— run install/migrate_cp_r17_offer_statuses.sql');
$r18 = (bool)$pdo->query("SHOW COLUMNS FROM staff_roles LIKE 'see_financials'")->fetch();
printf("%s R18 migration (financials per role)  %s\n", $r18 ? '[ OK ]' : '[WARN]', $r18 ? '' : '— run install/migrate_cp_r18_financials.sql');
$r18b = (bool)$pdo->query("SHOW TABLES LIKE 'notifications'")->fetch() && (bool)$pdo->query("SHOW TABLES LIKE 'nf_cursor'")->fetch();
printf("%s R18-002 migration (notifications)  %s\n", $r18b ? '[ OK ]' : '[WARN]', $r18b ? '' : '— run install/migrate_cp_r18_notifications.sql');
$r19 = (bool)$pdo->query("SHOW TABLES LIKE 'invoicing_details'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM customers LIKE 'vat_no'")->fetch();
printf("%s R19 migration (customers, invoicing details)  %s\n", $r19 ? '[ OK ]' : '[WARN]', $r19 ? '' : '— run install/migrate_cp_r19_customers_invoicing.sql');
$r20 = (bool)$pdo->query("SHOW COLUMNS FROM sp_files LIKE 'sha256'")->fetch() && (bool)$pdo->query("SHOW TABLES LIKE 'archive_moves'")->fetch();
printf("%s R20 migration (file archive)  %s\n", $r20 ? '[ OK ]' : '[WARN]', $r20 ? '' : '— run install/migrate_cp_r20_archive.sql');
$r21 = (bool)$pdo->query("SHOW TABLES LIKE 'kb_questions'")->fetch();
printf("%s R21 migration (knowledge base)  %s\n", $r21 ? '[ OK ]' : '[WARN]', $r21 ? '' : '— run install/migrate_cp_r21_kb.sql');
$r21b = (bool)$pdo->query("SHOW TABLES LIKE 'kb_files'")->fetch();
printf("%s R21-002 migration (knowledge-base attachments)  %s\n", $r21b ? '[ OK ]' : '[WARN]', $r21b ? '' : '— re-run install/migrate_cp_r21_kb.sql');
$r22 = (bool)$pdo->query("SHOW TABLES LIKE 'tasks'")->fetch() && (bool)$pdo->query("SHOW TABLES LIKE 'cp_settings'")->fetch();
printf("%s R22 migration (licence, tasks)  %s\n", $r22 ? '[ OK ]' : '[WARN]', $r22 ? '' : '— run install/migrate_cp_r22_license_tasks.sql');
$r22b = (bool)$pdo->query("SHOW TABLES LIKE 'task_kinds'")->fetch();
printf("%s R22-006 migration (task types)  %s\n", $r22b ? '[ OK ]' : '[WARN]', $r22b ? '' : '— re-run install/migrate_cp_r22_license_tasks.sql');
$r22c = (bool)$pdo->query("SHOW TABLES LIKE 'file_kinds'")->fetch();
printf("%s R22-007 migration (file categories)  %s\n", $r22c ? '[ OK ]' : '[WARN]', $r22c ? '' : '— run install/migrate_cp_r22c_file_kinds.sql');
$r23 = (bool)$pdo->query("SHOW TABLES LIKE 'work_hours'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM disciplines LIKE 'rate_normal'")->fetch();
printf("%s R23 migration (working hours, holidays)  %s\n", $r23 ? '[ OK ]' : '[WARN]', $r23 ? '' : '— run install/migrate_cp_r23_calendars.sql');
$r23b = (bool)$pdo->query("SHOW TABLES LIKE 'isr_reports'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM sp_files LIKE 'isr_id'")->fetch();
printf("%s R23-003 migration (inspection reports)    %s\n", $r23b ? '[ OK ]' : '[WARN]', $r23b ? '' : '— run install/migrate_cp_r23_isr.sql');
$r24 = (bool)$pdo->query("SHOW TABLES LIKE 'branches'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM projects LIKE 'branch_id'")->fetch();
printf("%s R24-001 migration (branches)              %s\n", $r24 ? '[ OK ]' : '[WARN]', $r24 ? '' : '— run install/migrate_cp_r24_branches.sql');
$r24b = !str_contains(strtolower((string)($pdo->query("SHOW COLUMNS FROM subprojects LIKE 'pct_fat'")->fetch()['Type'] ?? 'unsigned')), 'unsigned');
printf("%s R24-004 migration (stage N/A)             %s\n", $r24b ? '[ OK ]' : '[WARN]', $r24b ? '' : '— run install/migrate_cp_r24_stages_na.sql');
$r25 = (bool)$pdo->query("SHOW TABLES LIKE 'sp_team'")->fetch();
printf("%s R25-001 migration (sub-project teams)     %s\n", $r25 ? '[ OK ]' : '[WARN]', $r25 ? '' : '— run install/migrate_cp_r25_teams.sql');
$r26 = (bool)$pdo->query("SHOW TABLES LIKE 'plan_entries'")->fetch();
printf("%s R26-001 migration (planning board)        %s\n", $r26 ? '[ OK ]' : '[WARN]', $r26 ? '' : '— run install/migrate_cp_r26_planning.sql');
$r27 = (bool)$pdo->query("SHOW TABLES LIKE 'equipment'")->fetch();
printf("%s R27-001 migration (equipment register)     %s\n", $r27 ? '[ OK ]' : '[WARN]', $r27 ? '' : '— run install/migrate_cp_r27_equipment.sql');
$r27b = (bool)$pdo->query("SHOW TABLES LIKE 'equipment_contacts'")->fetch();
printf("%s R27-003 migration (equipment links)        %s\n", $r27b ? '[ OK ]' : '[WARN]', $r27b ? '' : '— run install/migrate_cp_r27_equipment_links.sql');
$r28 = (bool)$pdo->query("SHOW TABLES LIKE 'offer_notes'")->fetch();
printf("%s R28-001 migration (offer notes / tasks)       %s\n", $r28 ? '[ OK ]' : '[WARN]', $r28 ? '' : '— run install/migrate_cp_r28_offer_notes.sql');
$r28b = (bool)$pdo->query("SHOW COLUMNS FROM tickets LIKE 'legacy_id'")->fetch();
printf("%s R28-002 migration (Freshdesk import)         %s\n", $r28b ? '[ OK ]' : '[WARN]', $r28b ? '' : '— run install/migrate_cp_r28_freshdesk.sql');
$r30 = (bool)$pdo->query("SHOW TABLES LIKE 'vessel_aliases'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM vessels LIKE 'merged_into'")->fetch();
printf("%s R30-001 migration (vessel unification)         %s\n", $r30 ? '[ OK ]' : '[WARN]', $r30 ? '' : '— run install/migrate_cp_r30_vessel_unify.sql');
$r31 = (bool)$pdo->query("SHOW TABLES LIKE 'wf_forecasts'")->fetch() && (bool)$pdo->query("SHOW TABLES LIKE 'vessel_areas'")->fetch();
printf("%s R31-001 migration (decks, areas, works forecast)  %s\n", $r31 ? '[ OK ]' : '[WARN]', $r31 ? '' : '— run install/migrate_cp_r31_forecast.sql');
$r32 = (bool)$pdo->query("SHOW TABLES LIKE 'email_templates'")->fetch();
printf("%s R32-001 migration (e-mail templates)  %s\n", $r32 ? '[ OK ]' : '[WARN]', $r32 ? '' : '— run install/migrate_cp_r32_email_templates.sql');
$r33 = (bool)$pdo->query("SHOW TABLES LIKE 'offer_lines'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM offers LIKE 'layout'")->fetch();
printf("%s R33-001 migration (rate cards, offer builder)  %s\n", $r33 ? '[ OK ]' : '[WARN]', $r33 ? '' : '— run install/migrate_cp_r33_offer_builder.sql');
$r34 = (bool)$pdo->query("SHOW TABLES LIKE 'sp_budget_hours'")->fetch() && (bool)$pdo->query("SHOW TABLES LIKE 'sp_costs'")->fetch();
printf("%s R34-001 migration (budget vs actual)  %s\n", $r34 ? '[ OK ]' : '[WARN]', $r34 ? '' : '— run install/migrate_cp_r34_budget.sql');
$r35 = (bool)$pdo->query("SHOW TABLES LIKE 'sp_work_people'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM plan_entries LIKE 'work_id'")->fetch();
printf("%s R35-001 migration (work packages, workload)  %s\n", $r35 ? '[ OK ]' : '[WARN]', $r35 ? '' : '— run install/migrate_cp_r35_work_packages.sql');
$r36 = (bool)$pdo->query("SHOW COLUMNS FROM customer_users LIKE 'can_works'")->fetch();
printf("%s R36-005 migration (work-package permission)  %s\n", $r36 ? '[ OK ]' : '[WARN]', $r36 ? '' : '— run install/migrate_cp_r36_works_permission.sql');
$r38 = (bool)$pdo->query("SHOW TABLES LIKE 'acc_reports'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM timesheets LIKE 'invoicing'")->fetch();
printf("%s R38-001 migration (accounting register)  %s\n", $r38 ? '[ OK ]' : '[WARN]', $r38 ? '' : '— run install/migrate_cp_r38_accounting.sql');
$r38b = (bool)$pdo->query("SHOW COLUMNS FROM fsr_reports LIKE 'kind'")->fetch();
printf("%s R38-003 migration (service calls, external reports)  %s\n", $r38b ? '[ OK ]' : '[WARN]', $r38b ? '' : '— run install/migrate_cp_r38b_service_calls.sql');
$r39 = (bool)$pdo->query("SHOW TABLES LIKE 'kpi_targets'")->fetch() && (bool)$pdo->query("SHOW TABLES LIKE 'sp_risks'")->fetch();
printf("%s R39-001 migration (KPIs, risk log, sales)  %s\n", $r39 ? '[ OK ]' : '[WARN]', $r39 ? '' : '— run install/migrate_cp_r39_kpis.sql');
$r40 = (bool)$pdo->query("SHOW COLUMNS FROM offers LIKE 'origin'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM branches LIKE 'manhour_cost'")->fetch();
printf("%s R40-001 migration (offer numbers, manhour cost)  %s\n", $r40 ? '[ OK ]' : '[WARN]', $r40 ? '' : '— run install/migrate_cp_r40_offer_numbers.sql');
$r41 = (bool)$pdo->query("SHOW TABLES LIKE 'production_orders'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM customer_users LIKE 'is_production'")->fetch();
printf("%s R41-001 migration (production orders)  %s\n", $r41 ? '[ OK ]' : '[WARN]', $r41 ? '' : '— run install/migrate_cp_r41_production.sql');
$r41b = (bool)$pdo->query("SHOW TABLES LIKE 'production_subs'")->fetch();
printf("%s R41-003 migration (subcontracting)  %s\n", $r41b ? '[ OK ]' : '[WARN]', $r41b ? '' : '— run install/migrate_cp_r41b_subcontracting.sql');
$r42 = (bool)$pdo->query("SHOW COLUMNS FROM production_orders LIKE 'st_engineering'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM subprojects LIKE 'stage_manual'")->fetch();
printf("%s R42-001 migration (stage feed)  %s\n", $r42 ? '[ OK ]' : '[WARN]', $r42 ? '' : '— run install/migrate_cp_r42_stage_feed.sql');
$r43 = (bool)$pdo->query("SHOW TABLES LIKE 'sp_contacts'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM offers LIKE 'sq_no'")->fetch();
printf("%s R43 migration (numbering, vessel invoicing, sub-project contacts)  %s\n", $r43 ? '[ OK ]' : '[WARN]', $r43 ? '' : '— run install/migrate_cp_r43_numbering.sql');
$r44 = (bool)$pdo->query("SHOW TABLES LIKE 'proformas'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM offers LIKE 'kind'")->fetch();
printf("%s R44 migration (budgetary offers, payment terms, proformas)  %s\n", $r44 ? '[ OK ]' : '[WARN]', $r44 ? '' : '— run install/migrate_cp_r44_proformas.sql');
$r45 = (bool)$pdo->query("SHOW COLUMNS FROM customer_users LIKE 'can_cashflow'")->fetch();
printf("%s R45 migration (cash flow permission)  %s\n", $r45 ? '[ OK ]' : '[WARN]', $r45 ? '' : '— run install/migrate_cp_r45_cashflow.sql');
$r46c = $pdo->query("SHOW COLUMNS FROM fsr_lines LIKE 'time_type'")->fetch(); $r46 = $r46c && str_contains((string)$r46c['Type'], 'NC');
printf("%s R46-005 migration (NC hours)  %s\n", $r46 ? '[ OK ]' : '[WARN]', $r46 ? '' : '— run install/migrate_cp_r46_nc_hours.sql');
$r47 = (bool)$pdo->query("SHOW TABLES LIKE 'eng_budgets'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM timesheet_lines LIKE 'activity'")->fetch();
printf("%s R47 migration (engineering sections)  %s\n", $r47 ? '[ OK ]' : '[WARN]', $r47 ? '' : '— run install/migrate_cp_r47_engineering.sql');
$r47b = (bool)$pdo->query("SHOW TABLES LIKE 'eng_sections'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM disciplines LIKE 'eng_section_id'")->fetch();
printf("%s R47-002 migration (section mapping)  %s\n", $r47b ? '[ OK ]' : '[WARN]', $r47b ? '' : '— run install/migrate_cp_r47b_eng_sections.sql');
$r48 = (bool)$pdo->query("SHOW TABLES LIKE 'eng_section_disciplines'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM sp_budget_hours LIKE 'section_id'")->fetch();
printf("%s R48 migration (stage sections)  %s\n", $r48 ? '[ OK ]' : '[WARN]', $r48 ? '' : '— run install/migrate_cp_r48_stage_sections.sql');
$r49 = (bool)$pdo->query("SHOW COLUMNS FROM customer_users LIKE 'session_epoch'")->fetch();
printf("%s R49 migration (session hardening)  %s\n", $r49 ? '[ OK ]' : '[WARN]', $r49 ? '' : '— run install/migrate_cp_r49_sessions.sql');
$r50 = (bool)$pdo->query("SHOW TABLES LIKE 'ai_log'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM customer_users LIKE 'can_ai'")->fetch();
printf("%s R50 migration (assistant)  %s\n", $r50 ? '[ OK ]' : '[WARN]', $r50 ? '' : '— run install/migrate_cp_r50_assistant.sql');
$r51 = (bool)$pdo->query("SHOW TABLES LIKE 'hr_leave_types'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM plan_entries LIKE 'leave_type_id'")->fetch();
printf("%s R51 migration (HR leave planning)  %s\n", $r51 ? '[ OK ]' : '[WARN]', $r51 ? '' : '— run install/migrate_cp_r51_hr_role.sql');
$r54 = (bool)$pdo->query("SHOW TABLES LIKE 'hr_requests'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM hr_leave_types LIKE 'unit'")->fetch();
printf("%s R54 migration (HR leave requests)  %s\n", $r54 ? '[ OK ]' : '[WARN]', $r54 ? '' : '— run install/migrate_cp_r54_hr_requests.sql');
$r54b = (bool)$pdo->query("SHOW COLUMNS FROM hr_leave_types LIKE 'name_uk'")->fetch();
printf("%s R54-002 migration (leave-type names per language)  %s\n", $r54b ? '[ OK ]' : '[WARN]', $r54b ? '' : '— run install/migrate_cp_r54_002_hr_names.sql');
$r56 = (bool)$pdo->query("SHOW TABLES LIKE 'hr_employments'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM hr_people LIKE 'left_date'")->fetch();
printf("%s R56 migration (employee card)  %s\n", $r56 ? '[ OK ]' : '[WARN]', $r56 ? '' : '— run install/migrate_cp_r56_employee_card.sql');
$r56b = (bool)$pdo->query("SHOW TABLES LIKE 'hr_messages'")->fetch();
printf("%s R56-002 migration (disciplines + HR messages)  %s\n", $r56b ? '[ OK ]' : '[WARN]', $r56b ? '' : '— run install/migrate_cp_r56_002_hr_unify.sql');
$r56c = (bool)$pdo->query("SHOW COLUMNS FROM hr_requests LIKE 'counted'")->fetch();
printf("%s R56-003 migration (history-only records)  %s\n", $r56c ? '[ OK ]' : '[WARN]', $r56c ? '' : '— run install/migrate_cp_r56_003_history_only.sql');
$r55 = (bool)$pdo->query("SHOW TABLES LIKE 'hr_audit'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM hr_entitlements LIKE 'auto'")->fetch();
printf("%s R55 migration (leave engine, change log)  %s\n", $r55 ? '[ OK ]' : '[WARN]', $r55 ? '' : '— run install/migrate_cp_r55_entitlement_engine.sql');
$r55b = (bool)$pdo->query("SHOW COLUMNS FROM hr_people LIKE 'jurisdiction'")->fetch();
printf("%s R55-002 migration (rule sets, type allowances, contractors)  %s\n", $r55b ? '[ OK ]' : '[WARN]', $r55b ? '' : '— run install/migrate_cp_r55_002_rules_types.sql');
$r61 = (bool)$pdo->query("SHOW TABLES LIKE 'hr_leave_periods'")->fetch();
printf("%s R61-001 migration (owner role, leave periods)  %s\n", $r61 ? '[ OK ]' : '[WARN]', $r61 ? '' : '— run install/migrate_cp_r61_owner_leaves.sql');
$r62 = (bool)$pdo->query("SHOW TABLES LIKE 'hr_evaluations'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM hr_people LIKE 'gross_salary'")->fetch();
printf("%s R62-001 migration (payroll fields, training, evaluations)  %s\n", $r62 ? '[ OK ]' : '[WARN]', $r62 ? '' : '— run install/migrate_cp_r62_training_eval.sql');
$r63 = (bool)$pdo->query("SHOW TABLES LIKE 'soc_onboard'")->fetch();
printf("%s R63-001 migration (community)  %s\n", $r63 ? '[ OK ]' : '[WARN]', $r63 ? '' : '— run install/migrate_cp_r63_social.sql');
$r64 = (bool)$pdo->query("SHOW TABLES LIKE 'hr_targets'")->fetch();
printf("%s R64-001 migration (targets)  %s\n", $r64 ? '[ OK ]' : '[WARN]', $r64 ? '' : '— run install/migrate_cp_r64_targets.sql');
$r71 = (bool)$pdo->query("SHOW TABLES LIKE 'webauthn_credentials'")->fetch();
printf("%s R71-001 migration (passkeys)  %s\n", $r71 ? '[ OK ]' : '[WARN]', $r71 ? '' : '— run install/migrate_cp_r71_passkeys.sql');
$r74 = (bool)$pdo->query("SHOW COLUMNS FROM sp_files LIKE 'offer_id'")->fetch();
printf("%s R74-002 migration (offer attachments)  %s\n", $r74 ? '[ OK ]' : '[WARN]', $r74 ? '' : '— run install/migrate_cp_r74_offer_files.sql');
$r75 = (bool)$pdo->query("SHOW TABLES LIKE 'offer_signals'")->fetch();
printf("%s R75-001 migration (sales pipeline)  %s\n", $r75 ? '[ OK ]' : '[WARN]', $r75 ? '' : '— run install/migrate_cp_r75_pipeline.sql');
$r76 = (bool)$pdo->query("SHOW TABLES LIKE 'proforma_payments'")->fetch();
printf("%s R76-001 migration (proforma payments)  %s\n", $r76 ? '[ OK ]' : '[WARN]', $r76 ? '' : '— run install/migrate_cp_r76_payments.sql');
$r76b = (bool)$pdo->query("SHOW COLUMNS FROM acc_lines LIKE 'offer_id'")->fetch();
printf("%s R76-004 migration (covered by offer)  %s\n", $r76b ? '[ OK ]' : '[WARN]', $r76b ? '' : '— run install/migrate_cp_r76_covered.sql');
$r77 = (bool)$pdo->query("SHOW TABLES LIKE 'fc_reports'")->fetch();
printf("%s R77-001 migration (function checks)  %s\n", $r77 ? '[ OK ]' : '[WARN]', $r77 ? '' : '— run install/migrate_cp_r77_fc.sql');
$r77b = (bool)$pdo->query("SHOW COLUMNS FROM hr_requests LIKE 'reason_code'")->fetch();
printf("%s R77-007 migration (request reasons)  %s\n", $r77b ? '[ OK ]' : '[WARN]', $r77b ? '' : '— run install/migrate_cp_r77_reasons.sql');
$r82b = (bool)$pdo->query("SHOW TABLES LIKE 'supplier_makers'")->fetch();
printf("%s R82-002 migration (supplier makers · ERP supplier import)  %s\n", $r82b ? '[ OK ]' : '[WARN]', $r82b ? '' : '— run install/migrate_cp_r82_002_supplier_makers.sql');
$r84c = (bool)$pdo->query("SHOW COLUMNS FROM companies LIKE 'is_supplier'")->fetch();
printf("%s R84-003 migration (company is_supplier flag)  %s\n", $r84c ? '[ OK ]' : '[WARN]', $r84c ? '' : '— run install/migrate_cp_r84_003_is_supplier.sql');
$r85b = (bool)$pdo->query("SHOW TABLES LIKE 'contact_companies'")->fetch();
printf("%s R85-002 migration (organisation roles · people in several organisations)  %s\n", $r85b ? '[ OK ]' : '[WARN]', $r85b ? '' : '— run install/migrate_cp_r85_002_org_roles.sql');
$r85c = (bool)$pdo->query("SHOW COLUMNS FROM vessel_companies LIKE 'company_id'")->fetch();
printf("%s R85-004 migration (vessel related companies on organisations)  %s\n", $r85c ? '[ OK ]' : '[WARN]', $r85c ? '' : '— run install/migrate_cp_r85_004_vessel_orgs.sql');
$r87a = (bool)$pdo->query("SHOW COLUMNS FROM inv_items LIKE 'alert_low'")->fetch();
printf("%s R87-001 migration (stock control: reasons · alarms · consumables)  %s\n", $r87a ? '[ OK ]' : '[WARN]', $r87a ? '' : '— run install/migrate_cp_r87_001_stock_control.sql');
$r88a = (bool)$pdo->query("SHOW COLUMNS FROM po_receipt_lines LIKE 'dest'")->fetch();
printf("%s R88-001 migration (item links · software licences · RFO suppliers · delivery notes)  %s\n", $r88a ? '[ OK ]' : '[WARN]', $r88a ? '' : '— run install/migrate_cp_r88_001_links_software_rfo_dn.sql');
$r89a = (bool)$pdo->query("SHOW TABLES LIKE 'rc_vacancies'")->fetch(); printf("%s R89-001 migration (HR › Recruiting)  %s\n", $r89a ? '[ OK ]' : '[WARN]', $r89a ? '' : '— run install/migrate_cp_r89_001_recruiting.sql');
$r90a = (bool)$pdo->query("SELECT 1 FROM cp_settings WHERE k = 'web_site_key'")->fetch(); printf("%s R90-001 migration (website statistics feed)  %s\n", $r90a ? '[ OK ]' : '[WARN]', $r90a ? '' : '— run install/migrate_cp_r90_001_website_feed.sql');
$r90b = (bool)$pdo->query("SHOW TABLES LIKE 'web_inquiries'")->fetch(); printf("%s R90-002 migration (website inbox)  %s\n", $r90b ? '[ OK ]' : '[WARN]', $r90b ? '' : '— run install/migrate_cp_r90_002_web_inquiries.sql');
$r91a = (bool)$pdo->query("SHOW TABLES LIKE 'rc_evaluations'")->fetch(); printf("%s R91-001 migration (applicant evaluation)  %s\n", $r91a ? '[ OK ]' : '[WARN]', $r91a ? '' : '— run install/migrate_cp_r91_001_applicant_evaluation.sql');
$r92c = (bool)$pdo->query("SELECT 1 FROM rc_screening_sets WHERE code = 'PM-STD-8'")->fetch(); printf("%s R92-003 migration (PM screening set)  %s\n", $r92c ? '[ OK ]' : '[WARN]', $r92c ? 'PM-STD-8 present' : 'PM-STD-8 missing');
$r92d = (int)$pdo->query("SELECT COUNT(*) FROM rc_screening_sets WHERE code IN ('IT-STD-8','MEC-STD-8','AUT-STD-8','SRV-STD-8','ACC-STD-8','UX-STD-8','PRD-STD-8','SAL-STD-8','PRC-STD-8','SAS-STD-8')")->fetchColumn(); printf("%s R92-004 migration (role screening sets)  %d/10 present\n", $r92d === 10 ? '[ OK ]' : '[WARN]', $r92d);
$r92e = (int)$pdo->query("SELECT COUNT(*) FROM notifications WHERE grp = 'work' AND (kind LIKE 'rc%' OR kind LIKE 'hrq%' OR kind LIKE 'hrm%' OR kind LIKE 'hrt%' OR kind LIKE 'hrev%' OR kind LIKE 'hra%')")->fetchColumn(); printf("%s R92-005 migration (HR notification group)  %s\n", $r92e === 0 ? '[ OK ]' : '[WARN]', $r92e === 0 ? 'no HR notifications left under Work' : $r92e . ' HR notifications still tagged Work');
$r92f = (bool)$pdo->query("SHOW COLUMNS FROM rc_applications LIKE 'keep_until'")->fetch(); printf("%s R92-005 migration (CV retention controls)  %s\n", $r92f ? '[ OK ]' : '[WARN]', $r92f ? 'keep_until present' : 'keep_until missing');
$r93a = (bool)$pdo->query("SHOW TABLES LIKE 'work_permits'")->fetch(); printf("%s R93-001 migration (work permits)  %s\n", $r93a ? '[ OK ]' : '[WARN]', $r93a ? 'work_permits present' : 'work_permits missing');
$r93b = (bool)$pdo->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'web_inquiries' AND COLUMN_NAME = 'kind' AND COLUMN_TYPE LIKE '%contact%'")->fetch(); printf("%s R93-002 migration (website contact kind)  %s\n", $r93b ? '[ OK ]' : '[WARN]', $r93b ? 'kind contact present' : 'kind contact missing');
$r93c = (bool)$pdo->query("SHOW TABLES LIKE 'bom_import_rows'")->fetch(); printf("%s R93-006 migration (BOM import review)  %s\n", $r93c ? '[ OK ]' : '[WARN]', $r93c ? 'bom_import_rows present' : 'bom_import_rows missing');
$r94a = (bool)$pdo->query("SHOW COLUMNS FROM proformas LIKE 'kind'")->fetch(); printf("%s R94-001 migration (direct invoices)  %s\n", $r94a ? '[ OK ]' : '[WARN]', $r94a ? 'proformas.kind present' : 'proformas.kind missing');
$r95b = (bool)$pdo->query("SHOW COLUMNS FROM projects LIKE 'billing_org_id'")->fetch(); printf("%s R95-003 migration (billing party)  %s\n", $r95b ? '[ OK ]' : '[WARN]', $r95b ? 'projects.billing_org_id present' : 'projects.billing_org_id missing');
$r95c = (bool)$pdo->query("SHOW TABLES LIKE 'pi_links'")->fetch(); printf("%s R95-004 migration (one ledger: invoices as documents)  %s\n", $r95c ? '[ OK ]' : '[WARN]', $r95c ? 'pi_links present' : 'pi_links missing — run install/migrate_cp_r95_004_ledger.sql');
$r95d = (bool)$pdo->query("SHOW TABLES LIKE 'vessel_owners'")->fetch(); printf("%s R95-005 migration (vessel ownership periods)  %s\n", $r95d ? '[ OK ]' : '[WARN]', $r95d ? 'vessel_owners present' : 'vessel_owners missing — run install/migrate_cp_r95_005_ownership.sql');
if ($r95c) { $orph = (int)$pdo->query("SELECT COUNT(*) FROM pi_links l LEFT JOIN proformas a ON a.id = l.invoice_id LEFT JOIN proformas b ON b.id = l.proforma_id WHERE a.id IS NULL OR b.id IS NULL")->fetchColumn(); printf("%s Ledger links  %s\n", $orph ? '[WARN]' : '[ OK ]', $orph ? $orph . ' invoice link(s) point to a missing document' : 'every invoice link has its invoice and proforma'); }
$r95e = (bool)$pdo->query("SHOW TABLES LIKE 'pi_credits'")->fetch(); printf("%s R95-006 migration (customer credit notes)  %s\n", $r95e ? '[ OK ]' : '[WARN]', $r95e ? 'pi_credits present' : 'pi_credits missing — run install/migrate_cp_r95_006_credit_notes.sql');
if ($r95e) { $bad = (int)$pdo->query("SELECT COUNT(*) FROM pi_credits k LEFT JOIN proformas a ON a.id = k.credit_id AND a.kind = 'credit' LEFT JOIN proformas b ON b.id = k.invoice_id AND b.kind = 'invoice' WHERE a.id IS NULL OR b.id IS NULL")->fetchColumn(); $pos = (int)$pdo->query("SELECT COUNT(*) FROM proformas WHERE kind = 'credit' AND gross > 0")->fetchColumn(); printf("%s Credit notes  %s\n", ($bad || $pos) ? '[WARN]' : '[ OK ]', ($bad || $pos) ? $bad . ' application(s) without their credit note / invoice, ' . $pos . ' credit note(s) with a positive amount' : 'applications consistent, amounts negative'); }
$r96a = (bool)$pdo->query("SHOW TABLES LIKE 'pm_milestones'")->fetch() && (bool)$pdo->query("SHOW TABLES LIKE 'pm_safety'")->fetch() && (bool)$pdo->query("SHOW TABLES LIKE 'pm_exec_summary'")->fetch(); printf("%s R96-001 migration (report executive block: milestones, safety log, summary)  %s\n", $r96a ? '[ OK ]' : '[WARN]', $r96a ? 'tables present' : 'tables missing — run install/migrate_cp_r96_001_exec_summary.sql');
$r96b = (bool)$pdo->query("SHOW COLUMNS FROM proforma_payments LIKE 'for_pi'")->fetch(); printf("%s R96-003 migration (payments keep the proforma they were received for)  %s\n", $r96b ? '[ OK ]' : '[WARN]', $r96b ? 'column present' : 'column missing — run install/migrate_cp_r96_003_payment_origin.sql');
$r97a = (bool)$pdo->query("SHOW TABLES LIKE 'sb_budgets'")->fetch() && (bool)$pdo->query("SHOW TABLES LIKE 'sb_parts'")->fetch(); printf("%s R97-001 migration (System Budgets)  %s\n", $r97a ? '[ OK ]' : '[WARN]', $r97a ? 'tables present' : 'tables missing — run install/migrate_cp_r97_001_system_budgets.sql');
$r97b = (bool)$pdo->query("SHOW TABLES LIKE 'sb_revisions'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM sb_budgets LIKE 'is_template'")->fetch(); printf("%s R97-002 migration (System Budgets: revisions, templates)  %s\n", $r97b ? '[ OK ]' : '[WARN]', $r97b ? 'present' : 'missing — run install/migrate_cp_r97_002_sb_sources.sql');
$r97c = (bool)$pdo->query("SHOW TABLES LIKE 'sb_import_rows'")->fetch(); printf("%s R97-003 migration (System Budgets: BOM import review)  %s\n", $r97c ? '[ OK ]' : '[WARN]', $r97c ? 'table present' : 'table missing — run install/migrate_cp_r97_003_sb_assist.sql');
$r97d = (bool)$pdo->query("SHOW COLUMNS FROM sb_budgets LIKE 'offer_id'")->fetch(); printf("%s R97-004 migration (System Budgets: convert to offer)  %s\n", $r97d ? '[ OK ]' : '[WARN]', $r97d ? 'columns present' : 'columns missing — run install/migrate_cp_r97_004_sb_convert.sql');
$r97e = (bool)$pdo->query("SHOW COLUMNS FROM sb_events LIKE 'ip'")->fetch(); printf("%s R97-005 migration (System Budgets: audit trail)  %s\n", $r97e ? '[ OK ]' : '[WARN]', $r97e ? 'column present' : 'column missing — run install/migrate_cp_r97_005_sb_audit.sql');
$r97f = (bool)$pdo->query("SHOW COLUMNS FROM sb_budgets LIKE 'priority'")->fetch(); printf("%s R97-006 migration (System Budgets: priority)  %s\n", $r97f ? '[ OK ]' : '[WARN]', $r97f ? 'column present' : 'column missing — run install/migrate_cp_r97_006_sb_priority.sql');
$r97g = (bool)$pdo->query("SHOW COLUMNS FROM sb_labour LIKE 'fed'")->fetch(); printf("%s R97-007 migration (System Budgets: hours to the sub-project budget)  %s\n", $r97g ? '[ OK ]' : '[WARN]', $r97g ? 'column present' : 'column missing — run install/migrate_cp_r97_007_sb_feed.sql');
$r97h = (bool)$pdo->query("SHOW COLUMNS FROM vessels LIKE 'info_url'")->fetch(); printf("%s R97-016 migration (vessel web link)  %s\n", $r97h ? '[ OK ]' : '[WARN]', $r97h ? 'column present' : 'column missing — run install/migrate_cp_r97_016_vessel_link.sql');
$r97i = (bool)$pdo->query("SHOW COLUMNS FROM vessels LIKE 'info_title'")->fetch(); printf("%s R97-017 migration (vessel link preview)  %s\n", $r97i ? '[ OK ]' : '[WARN]', $r97i ? 'columns present' : 'columns missing — run install/migrate_cp_r97_017_vessel_link_preview.sql');
$r97j = (bool)$pdo->query("SHOW COLUMNS FROM sb_labour LIKE 'discount_pct'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM sb_parts LIKE 'discount_pct'")->fetch(); printf("%s R97-020 migration (System Budgets: line discount)  %s\n", $r97j ? '[ OK ]' : '[WARN]', $r97j ? 'columns present' : 'columns missing — run install/migrate_cp_r97_020_sb_line_discount.sql');
$r97k = (bool)$pdo->query("SHOW TABLES LIKE 'em_sent'")->fetch(); printf("%s R97-023 migration (E-mail card: sent messages)  %s\n", $r97k ? '[ OK ]' : '[WARN]', $r97k ? 'table present' : 'table missing — run install/migrate_cp_r97_023_em_sent.sql');
$r97l = (bool)$pdo->query("SHOW COLUMNS FROM vessels LIKE 'class_society'")->fetch(); printf("%s R97-025 migration (vessels: class, flag)  %s\n", $r97l ? '[ OK ]' : '[WARN]', $r97l ? 'columns present' : 'columns missing — run install/migrate_cp_r97_025_vessel_class_flag.sql');
$r97m = (bool)$pdo->query("SHOW TABLES LIKE 'mi_items'")->fetch() && (bool)$pdo->query("SHOW TABLES LIKE 'mi_feeds'")->fetch(); printf("%s R97-027 migration (marine intelligence)  %s\n", $r97m ? '[ OK ]' : '[WARN]', $r97m ? 'tables present' : 'tables missing — run install/migrate_cp_r97_027_marine_intel.sql');
$r97n = (bool)$pdo->query("SHOW COLUMNS FROM offers LIKE 'delivery_parts'")->fetch(); printf("%s R97-036 migration (offers: delivery time)  %s\n", $r97n ? '[ OK ]' : '[WARN]', $r97n ? 'columns present' : 'columns missing — run install/migrate_cp_r97_036_offer_delivery_time.sql');
$r97o = (bool)$pdo->query("SHOW COLUMNS FROM inv_dn_lines LIKE 'inv_state'")->fetch(); printf("%s R97-037 migration (delivery notes: parts to invoice)  %s\n", $r97o ? '[ OK ]' : '[WARN]', $r97o ? 'columns present' : 'columns missing — run install/migrate_cp_r97_037_dn_invoicing.sql');
$r97p = (bool)$pdo->query("SHOW TABLES LIKE 'nl_issues'")->fetch() && (bool)$pdo->query("SHOW TABLES LIKE 'nl_sends'")->fetch(); printf("%s R97-039 migration (newsletters)  %s\n", $r97p ? '[ OK ]' : '[WARN]', $r97p ? 'tables present' : 'tables missing — run install/migrate_cp_r97_039_newsletters.sql');
$r97q = (bool)$pdo->query("SHOW TABLES LIKE 'nl_lists'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM contacts LIKE 'needs_review'")->fetch(); printf("%s R97-040 migration (newsletter lists, contact origin)  %s\n", $r97q ? '[ OK ]' : '[WARN]', $r97q ? 'present' : 'missing — run install/migrate_cp_r97_040_nl_lists_contact_categories.sql');
$r97r = (bool)$pdo->query("SHOW COLUMNS FROM sb_budgets LIKE 'proc_state'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM sb_parts LIKE 'proc_at'")->fetch(); printf("%s R97-049 migration (system budgets: procurement step)  %s\n", $r97r ? '[ OK ]' : '[WARN]', $r97r ? 'present' : 'missing — run install/migrate_cp_r97_049_sb_procurement.sql');
$r98y = (bool)$pdo->query("SHOW COLUMNS FROM nl_issues LIKE 'dept'")->fetch(); printf("%s R97-160 migration (newsletter issues: department)  %s\n", $r98y ? '[ OK ]' : '[WARN]', $r98y ? 'present' : 'missing — run install/migrate_cp_r97_160_nl_dept.sql');
$r98z = (bool)$pdo->query("SHOW COLUMNS FROM soc_posts LIKE 'video_id'")->fetch(); printf("%s R97-166 migration (community posts: YouTube video)  %s\n", $r98z ? '[ OK ]' : '[WARN]', $r98z ? 'present' : 'missing — run install/migrate_cp_r97_166_soc_video.sql');
$r99a = (bool)$pdo->query("SHOW COLUMNS FROM customer_users LIKE 'must_change_pw'")->fetch(); printf("%s R97-167 migration (accounts: must change password)  %s\n", $r99a ? '[ OK ]' : '[WARN]', $r99a ? 'present' : 'missing — run install/migrate_cp_r97_167_must_change_pw.sql');
$r99b = (bool)$pdo->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'login_log' AND COLUMN_NAME = 'outcome' AND COLUMN_TYPE LIKE '%pw\\_reset%'")->fetch(); printf("%s R97-168 migration (sign-in log: password given by administrator)  %s\n", $r99b ? '[ OK ]' : '[WARN]', $r99b ? 'present' : 'missing — run install/migrate_cp_r97_168_pw_reset_outcome.sql');
$r99c = (bool)$pdo->query("SHOW COLUMNS FROM customer_users LIKE 'is_demo'")->fetch(); printf("%s R97-169 migration (demonstration accounts)  %s\n", $r99c ? '[ OK ]' : '[WARN]', $r99c ? 'present' : 'missing — run install/migrate_cp_r97_169_demo_account.sql');
$r99g = (bool)$pdo->query("SHOW TABLES LIKE 'io_entries'")->fetch(); printf("%s R97-182 migration (In / Out)  %s\n", $r99g ? '[ OK ]' : '[WARN]', $r99g ? 'present' : 'missing — run install/migrate_cp_r97_182_inout.sql');
$r99h = (bool)$pdo->query("SHOW TABLES LIKE 'file_trash'")->fetch() && (bool)$pdo->query("SHOW TABLES LIKE 'sb_files'")->fetch(); printf("%s R97-190 migration (recycle bin, budget documents)  %s\n", $r99h ? '[ OK ]' : '[WARN]', $r99h ? 'present' : 'missing - run install/migrate_cp_r97_190_file_trash.sql');
$r99k = (bool)$pdo->query("SHOW COLUMNS FROM nl_issues LIKE 'tr'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM contacts LIKE 'nl_lang'")->fetch(); printf("%s R97-203 migration (newsletter languages)  %s\n", $r99k ? '[ OK ]' : '[WARN]', $r99k ? 'present' : 'missing - run install/migrate_cp_r97_203_nl_languages.sql');
$r99l = (bool)$pdo->query("SHOW TABLES LIKE 'pr_reservations'")->fetch(); printf("%s R97-215 migration (reservations per warehouse)  %s\n", $r99l ? '[ OK ]' : '[WARN]', $r99l ? '' : 'run install/migrate_cp_r97_215_reservations_per_warehouse.sql');
$r99r = (bool)$pdo->query("SHOW COLUMNS FROM offer_events WHERE Field = 'note' AND Type LIKE '%text%'")->fetch(); printf("%s R97-240 migration (follow-up notes)  %s\n", $r99r ? '[ OK ]' : '[WARN]', $r99r ? '' : 'run install/migrate_cp_r97_240_followup_notes_wide.sql');
$r99s = (bool)$pdo->query("SHOW COLUMNS FROM hr_requests LIKE 'corrected_at'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM hr_messages LIKE 'done_at'")->fetch(); printf("%s R97-245 migration (leave correction, HR message pool)  %s\n", $r99s ? '[ OK ]' : '[WARN]', $r99s ? '' : 'run install/migrate_cp_r97_245_leave_correction_hr_messages_pool.sql');
$r99t = (bool)$pdo->query("SHOW COLUMNS FROM rc_offers LIKE 'appr_status'")->fetch(); printf("%s R97-247 migration (recruiting offer approval)  %s\n", $r99t ? '[ OK ]' : '[WARN]', $r99t ? '' : 'run install/migrate_cp_r97_247_recruiting_offer_approval.sql');
$r99u = (bool)$pdo->query("SHOW COLUMNS FROM tasks LIKE 'hr_only'")->fetch(); printf("%s R97-249 migration (HR tasks)  %s\n", $r99u ? '[ OK ]' : '[WARN]', $r99u ? '' : 'run install/migrate_cp_r97_249_hr_tasks.sql');
$r99v = (bool)$pdo->query("SHOW TABLES LIKE 'inv_serials'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM inv_items LIKE 'track_serial'")->fetch(); printf("%s R97-252 migration (serial numbers, company assets)  %s\n", $r99v ? '[ OK ]' : '[WARN]', $r99v ? '' : 'run install/migrate_cp_r97_252_serial_numbers_company_assets.sql');
$r99w = (bool)$pdo->query("SHOW COLUMNS FROM login_log LIKE 'source'")->fetch(); printf("%s R97-254 migration (login history: app, version, platform)  %s\n", $r99w ? '[ OK ]' : '[WARN]', $r99w ? '' : 'run install/migrate_cp_r97_254_login_log_apps.sql');
$r99x = (bool)$pdo->query("SHOW TABLES LIKE 'login_devices'")->fetch(); printf("%s R97-255 migration (General Manager authenticator, known devices)  %s\n", $r99x ? '[ OK ]' : '[WARN]', $r99x ? '' : 'run install/migrate_cp_r97_255_gm_authenticator_login_devices.sql');
$r99y = (bool)$pdo->query("SHOW TABLES LIKE 'inv_asset_imports'")->fetch(); printf("%s R97-256 migration (register of asset imports, authenticator by position)  %s\n", $r99y ? '[ OK ]' : '[WARN]', $r99y ? '' : 'run install/migrate_cp_r97_256_asset_import_register_authenticator_roles.sql');
$r99z = (bool)$pdo->query("SHOW TABLES LIKE 'io_month_notes'")->fetch(); printf("%s R97-266 migration (applicant notes, monthly attendance notes, HR conversations open until Done)  %s\n", $r99z ? '[ OK ]' : '[WARN]', $r99z ? '' : 'run install/migrate_cp_r97_266_hr_done_applicant_notes_month_report.sql');
$r9aa = (bool)$pdo->query("SHOW COLUMNS FROM inv_delivery_notes LIKE 'delivery'")->fetch() && (bool)$pdo->query("SHOW TABLES LIKE 'inv_dn_events'")->fetch(); printf("%s R97-279 migration (delivery notes: acceptance by link, log, transfers, mobile warehouses)  %s\n", $r9aa ? '[ OK ]' : '[WARN]', $r9aa ? '' : 'run install/migrate_cp_r97_279_dn_acceptance_transfer_mobile_wh.sql');
$r9ab = (bool)$pdo->query("SHOW COLUMNS FROM inv_delivery_notes LIKE 'to_user_id'")->fetch(); printf("%s R97-280 migration (delivery notes: receiving engineer, acceptance in the Service app)  %s\n", $r9ab ? '[ OK ]' : '[WARN]', $r9ab ? '' : 'run install/migrate_cp_r97_280_dn_receiving_engineer_app.sql');
$r9ac = (bool)$pdo->query("SHOW COLUMNS FROM inv_dn_lines LIKE 'src_line_id'")->fetch(); printf("%s R97-281 migration (delivery notes assembled from received transfer lines)  %s\n", $r9ac ? '[ OK ]' : '[WARN]', $r9ac ? '' : 'run install/migrate_cp_r97_281_dn_onward_from_lines.sql');
$r9ad = (bool)$pdo->query("SHOW COLUMNS FROM inv_serials LIKE 'ism_eq_id'")->fetch(); printf("%s R97-290 migration (company equipment register linked to the ISO measuring equipment register)  %s\n", $r9ad ? '[ OK ]' : '[WARN]', $r9ad ? '' : 'run install/migrate_cp_r97_290_inventory_equipment_register_iso_measuring.sql');
$r9ae = (bool)$pdo->query("SHOW COLUMNS FROM inv_serials LIKE 'site_user_id'")->fetch(); printf("%s R97-291 migration (company tools on projects, daily hand-out)  %s\n", $r9ae ? '[ OK ]' : '[WARN]', $r9ae ? '' : 'run install/migrate_cp_r97_291_company_tools_on_projects_daily_handout.sql');
$r9af = (bool)$pdo->query("SHOW COLUMNS FROM inv_tool_daily LIKE 'ack_at'")->fetch(); printf("%s R97-292 migration (tool hand-out confirmation)  %s\n", $r9af ? '[ OK ]' : '[WARN]', $r9af ? '' : 'run install/migrate_cp_r97_292_tool_handout_confirmation.sql');
$r9ag = (bool)$pdo->query("SHOW TABLES LIKE 'wl_questions'")->fetch(); printf("%s R97-293 migration (wellness II: quiet hours, places, questions)  %s\n", $r9ag ? '[ OK ]' : '[WARN]', $r9ag ? '' : 'run install/migrate_cp_r97_293_wellness_field_quiet_hours_info_questions.sql');
$r9ah = (bool)$pdo->query("SHOW TABLES LIKE 'hr_eq_reports'")->fetch(); printf("%s R97-300 migration (equipment reports from staff)  %s\n", $r9ah ? '[ OK ]' : '[WARN]', $r9ah ? '' : 'run install/migrate_cp_r97_300_equipment_reports_from_staff.sql');
$r9ai = (bool)$pdo->query("SHOW COLUMNS FROM inv_dn_lines LIKE 'ret_line_id'")->fetch(); printf("%s R97-302 migration (delivery note: return note)  %s\n", $r9ai ? '[ OK ]' : '[WARN]', $r9ai ? '' : 'run install/migrate_cp_r97_302_delivery_note_return_note.sql');
$r9aj = (bool)$pdo->query("SHOW COLUMNS FROM inv_delivery_notes WHERE Field = 'kind' AND Type LIKE '%test%'")->fetch(); printf("%s R97-305 migration (delivery note: to staff for testing)  %s\n", $r9aj ? '[ OK ]' : '[WARN]', $r9aj ? '' : 'run install/migrate_cp_r97_305_delivery_note_to_staff_for_testing.sql');
$r9ak = (bool)$pdo->query("SHOW COLUMNS FROM plan_entries LIKE 'loc_lat'")->fetch(); printf("%s R97-308 migration (planning: place and coordinates)  %s\n", $r9ak ? '[ OK ]' : '[WARN]', $r9ak ? '' : 'run install/migrate_cp_r97_308_planning_location_coordinates.sql');
$r9al = (bool)$pdo->query("SHOW TABLES LIKE 'rem_items'")->fetch(); printf("%s R97-310 migration (personal reminders)  %s\n", $r9al ? '[ OK ]' : '[WARN]', $r9al ? '' : 'run install/migrate_cp_r97_310_personal_reminders.sql');
$r9am = (bool)$pdo->query("SHOW TABLES LIKE 'eq_svc_plans'")->fetch(); printf("%s R97-311 migration (equipment: annual service)  %s\n", $r9am ? '[ OK ]' : '[WARN]', $r9am ? '' : 'run install/migrate_cp_r97_311_equipment_annual_service.sql');
$r9an = (bool)$pdo->query("SHOW COLUMNS FROM io_overtime LIKE 'settle'")->fetch(); printf("%s R97-319 migration (In / Out: overtime settlement)  %s\n", $r9an ? '[ OK ]' : '[WARN]', $r9an ? '' : 'run install/migrate_cp_r97_319_io_overtime_settlement.sql');
$r9ao = (bool)$pdo->query("SHOW COLUMNS FROM po_receipt_lines LIKE 'sub_item_id'")->fetch(); printf("%s R97-320 migration (goods receipt: replaced code)  %s\n", $r9ao ? '[ OK ]' : '[WARN]', $r9ao ? '' : 'run install/migrate_cp_r97_320_receipt_replaced_code.sql');
$r9ap = (bool)$pdo->query("SHOW TABLES LIKE 'hr_ob_runs'")->fetch(); printf("%s R97-321 migration (HR onboarding checklist)  %s\n", $r9ap ? '[ OK ]' : '[WARN]', $r9ap ? '' : 'run install/migrate_cp_r97_321_hr_onboarding_checklist.sql');
$r9aq = (bool)$pdo->query("SELECT 1 FROM staff_roles WHERE LOWER(TRIM(name)) = 'coo'")->fetch(); printf("%s R97-323 migration (staff role COO)  %s\n", $r9aq ? '[ OK ]' : '[WARN]', $r9aq ? '' : 'run install/migrate_cp_r97_323_coo_role.sql');
$r9ar = (bool)$pdo->query("SHOW TABLES LIKE 'ism_inc_sends'")->fetch(); printf("%s R97-325 migration (ISO 27001 incidents sent to people)  %s\n", $r9ar ? '[ OK ]' : '[WARN]', $r9ar ? '' : 'run install/migrate_cp_r97_325_ism_incident_send.sql');
$r9as = (bool)$pdo->query("SHOW TABLES LIKE 'ism_inc_files'")->fetch(); printf("%s R97-326 migration (files in the conversation of an incident)  %s\n", $r9as ? '[ OK ]' : '[WARN]', $r9as ? '' : 'run install/migrate_cp_r97_326_ism_incident_files.sql');
$r9at = (bool)$pdo->query("SHOW COLUMNS FROM tickets LIKE 'dept'")->fetch(); printf("%s R97-328 migration (IT scope, IT tickets)  %s\n", $r9at ? '[ OK ]' : '[WARN]', $r9at ? '' : 'run install/migrate_cp_r97_328_it_scope_tickets_notifications.sql');
$r9au = (bool)$pdo->query("SHOW COLUMNS FROM acc_reports LIKE 'stage'")->fetch(); printf("%s R97-329 migration (hours: PM step, then Sales)  %s\n", $r9au ? '[ OK ]' : '[WARN]', $r9au ? '' : 'run install/migrate_cp_r97_329_acc_pm_then_sales.sql');
$r9av = (bool)$pdo->query("SHOW TABLES LIKE 'sb_part_est'")->fetch(); printf("%s R97-331 migration (budget pricing: estimates of the assistant)  %s\n", $r9av ? '[ OK ]' : '[WARN]', $r9av ? '' : 'run install/migrate_cp_r97_331_sb_ai_price_estimates.sql');
$r9aw = (bool)$pdo->query("SHOW TABLES LIKE 'sup_notes'")->fetch(); printf("%s R97-334 migration (suppliers notes of Purchasing)  %s\n", $r9aw ? '[ OK ]' : '[WARN]', $r9aw ? '' : 'run install/migrate_cp_r97_334_supplier_notes.sql');
$r9ax = (bool)$pdo->query("SHOW COLUMNS FROM hr_requests LIKE 'pd_user_id'")->fetch(); printf("%s R97-337 migration (Project Director approvals)  %s\n", $r9ax ? '[ OK ]' : '[WARN]', $r9ax ? '' : 'run install/migrate_cp_r97_337_project_director_approvals.sql');
$r9ay = (bool)$pdo->query("SHOW TABLES LIKE 'acd_docs'")->fetch(); printf("%s R97-341 migration (accounting documents for acceptance)  %s\n", $r9ay ? '[ OK ]' : '[WARN]', $r9ay ? '' : 'run install/migrate_cp_r97_341_accounting_acceptance.sql');
$r9az = (bool)$pdo->query("SHOW TABLES LIKE 'po_rfq_reads'")->fetch(); printf("%s R97-343 migration (RFQ follow-up, quotation reading)  %s\n", $r9az ? '[ OK ]' : '[WARN]', $r9az ? '' : 'run install/migrate_cp_r97_343_requisition_flow_rfq_followup_quote_reading.sql');
$r9ba = (bool)$pdo->query("SHOW TABLES LIKE 'pj_forecast'")->fetch(); printf("%s R97-344 migration (project dashboard)  %s\n", $r9ba ? '[ OK ]' : '[WARN]', $r9ba ? '' : 'run install/migrate_cp_r97_344_project_dashboard.sql');
$r9bb = (bool)$pdo->query("SHOW TABLES LIKE 'hsr_docs'")->fetch(); printf("%s R97-346 migration (incident reports to customers)  %s\n", $r9bb ? '[ OK ]' : '[WARN]', $r9bb ? '' : 'run install/migrate_cp_r97_346_hs_incident_reports_to_customer.sql');
$r9bc = (bool)$pdo->query("SHOW TABLES LIKE 'doc_link_cc'")->fetch(); printf("%s R97-347 migration (copy recipients of acceptance e-mails)  %s\n", $r9bc ? '[ OK ]' : '[WARN]', $r9bc ? '' : 'run install/migrate_cp_r97_347_acceptance_copy_recipients.sql');
$r9bd = (bool)$pdo->query("SHOW COLUMNS FROM production_subs LIKE 'ap_status'")->fetch(); printf("%s R97-353 migration (subcontract approval)  %s\n", $r9bd ? '[ OK ]' : '[WARN]', $r9bd ? '' : 'run install/migrate_cp_r97_353_subcontract_approval_pm_then_accounting.sql');
$r9be = (bool)$pdo->query("SHOW TABLES LIKE 'user_menu'")->fetch(); printf("%s R97-355 migration (personal menu)  %s\n", $r9be ? '[ OK ]' : '[WARN]', $r9be ? '' : 'run install/migrate_cp_r97_355_personal_menu.sql');
$r9bf = (bool)$pdo->query("SHOW COLUMNS FROM si_requests LIKE 'sub_id'")->fetch(); printf("%s R97-357 migration (payment request of a subcontract order)  %s\n", $r9bf ? '[ OK ]' : '[WARN]', $r9bf ? '' : 'run install/migrate_cp_r97_357_subcontract_payment_requests.sql');
$r9c0 = (bool)$pdo->query("SHOW TABLES LIKE 'drv_jobs'")->fetch(); printf("%s R97-358 migration (transport and drivers)  %s\n", $r9c0 ? '[ OK ]' : '[WARN]', $r9c0 ? '' : 'run install/migrate_cp_r97_358_transport_drivers.sql');
$r9c1 = (bool)$pdo->query("SHOW TABLES LIKE 'drv_geo'")->fetch(); printf("%s R97-359 migration (transport: coordinates of the stops)  %s\n", $r9c1 ? '[ OK ]' : '[WARN]', $r9c1 ? '' : 'run install/migrate_cp_r97_359_transport_stop_coordinates.sql');
$r9c2 = (bool)$pdo->query("SHOW COLUMNS FROM inv_delivery_notes LIKE 'ship'")->fetch(); printf("%s R97-364 migration (delivery notes: dispatch)  %s\n", $r9c2 ? '[ OK ]' : '[WARN]', $r9c2 ? '' : 'run install/migrate_cp_r97_364_delivery_note_dispatch.sql');
$r9c3 = (bool)$pdo->query("SHOW COLUMNS FROM drv_jobs LIKE 'ps_id'")->fetch(); printf("%s R97-367 migration (transport of subcontract lines)  %s\n", $r9c3 ? '[ OK ]' : '[WARN]', $r9c3 ? '' : 'run install/migrate_cp_r97_367_transport_subcontract.sql');
$r9c4 = (bool)$pdo->query("SHOW TABLES LIKE 'inv_lot_stock'")->fetch(); printf("%s R97-370 migration (inventory lots)  %s\n", $r9c4 ? '[ OK ]' : '[WARN]', $r9c4 ? '' : 'run install/migrate_cp_r97_370_inventory_lots.sql');
$r9c5 = (bool)$pdo->query("SHOW INDEX FROM inv_dn_lines WHERE Key_name = 'ix_dnl_po_line'")->fetch(); printf("%s R97-377 migration (indexes)  %s\n", $r9c5 ? '[ OK ]' : '[WARN]', $r9c5 ? '' : 'run install/migrate_cp_r97_377_indexes.sql');
$r9c6 = (bool)$pdo->query("SHOW TABLES LIKE 'erg_events'")->fetch(); printf("%s R97-379 migration (ERGANI console)  %s\n", $r9c6 ? '[ OK ]' : '[WARN]', $r9c6 ? '' : 'run install/migrate_cp_r97_379_ergani.sql');
$r9c7 = (bool)$pdo->query("SHOW TABLES LIKE 'pyr_lists'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM hr_people LIKE 'pay_run'")->fetch(); printf("%s R97-382 migration (payroll, stage 1)  %s\n", $r9c7 ? '[ OK ]' : '[WARN]', $r9c7 ? '' : 'run install/migrate_cp_r97_382_payroll_stage1.sql');
$r9c8 = (bool)$pdo->query("SHOW COLUMNS FROM login_log WHERE Field = 'outcome' AND Type LIKE '%stepup%'")->fetch(); printf("%s R97-383 migration (step-up in the sign-in history)  %s\n", $r9c8 ? '[ OK ]' : '[WARN]', $r9c8 ? '' : 'run install/migrate_cp_r97_383_stepup_log.sql');
$r9c9 = (bool)$pdo->query("SHOW COLUMNS FROM sb_budgets LIKE 'flat_all'")->fetch(); printf("%s R97-384 migration (flat labour rate on every row)  %s\n", $r9c9 ? '[ OK ]' : '[WARN]', $r9c9 ? '' : 'run install/migrate_cp_r97_384_flat_all.sql');
$r9ca = (bool)$pdo->query("SHOW COLUMNS FROM drv_jobs LIKE 'pay_mode'")->fetch(); printf("%s R97-385 migration (transport: payment, supplier number, vessel stops, routes)  %s\n", $r9ca ? '[ OK ]' : '[WARN]', $r9ca ? '' : 'run install/migrate_cp_r97_385_transport_pay_ref_vessel_route.sql');
$r9cb = (bool)$pdo->query("SHOW COLUMNS FROM po_orders LIKE 'rev_no'")->fetch(); printf("%s R97-387 migration (purchase orders: amendment and revisions, services, new similar)  %s\n", $r9cb ? '[ OK ]' : '[WARN]', $r9cb ? '' : 'run install/migrate_cp_r97_387_po_amend_service_copy.sql');
$r9cc = (bool)$pdo->query("SHOW TABLES LIKE 'sec_events'")->fetch(); printf("%s R97-388 migration (cyber-attack monitoring: hostile requests)  %s\n", $r9cc ? '[ OK ]' : '[WARN]', $r9cc ? '' : 'run install/migrate_cp_r97_388_sec_events.sql');
$r9cd = (bool)$pdo->query("SHOW COLUMNS FROM plan_entries WHERE Field = 'kind' AND Type LIKE '%remote%'")->fetch(); printf("%s R97-391 migration (remote work on the planning and in HR)  %s\n", $r9cd ? '[ OK ]' : '[WARN]', $r9cd ? '' : 'run install/migrate_cp_r97_391_remote_work.sql');
$r9ce = (bool)$pdo->query("SHOW TABLES LIKE 'erg_telework'")->fetch(); printf("%s R97-392 migration (remote work by the hour, telework list for ERGANI, home position)  %s\n", $r9ce ? '[ OK ]' : '[WARN]', $r9ce ? '' : 'run install/migrate_cp_r97_392_remote_hours_ergani_home.sql');
$r9cf = (bool)$pdo->query("SHOW TABLES LIKE 'io_home_ack'")->fetch(); printf("%s R97-393 migration (acknowledgement of the home position notice)  %s\n", $r9cf ? '[ OK ]' : '[WARN]', $r9cf ? '' : 'run install/migrate_cp_r97_393_home_ack.sql');
$r9d0 = (bool)$pdo->query("SHOW TABLES LIKE 'ct_greetings'")->fetch(); printf("%s R97-398 migration (wishes to contacts)  %s\n", $r9d0 ? '[ OK ]' : '[WARN]', $r9d0 ? '' : 'run install/migrate_cp_r97_398_contact_greetings.sql');
$r9d1 = (bool)$pdo->query("SHOW COLUMNS FROM contacts LIKE 'no_greet_at'")->fetch(); printf("%s R97-399 migration (record of no greetings on the contact)  %s\n", $r9d1 ? '[ OK ]' : '[WARN]', $r9d1 ? '' : 'run install/migrate_cp_r97_399_no_greetings_record.sql');
$r9d2 = (bool)$pdo->query("SHOW TABLES LIKE 'crm_opps'")->fetch(); printf("%s R97-403 migration (CRM: opportunities, activities, accounts)  %s\n", $r9d2 ? '[ OK ]' : '[WARN]', $r9d2 ? '' : 'run install/migrate_cp_r97_403_crm_core.sql');
$r9d3 = (bool)$pdo->query("SHOW TABLES LIKE 'crm_competitors'")->fetch(); printf("%s R97-404 migration (CRM: competitors, win / loss)  %s\n", $r9d3 ? '[ OK ]' : '[WARN]', $r9d3 ? '' : 'run install/migrate_cp_r97_404_crm_winloss.sql');
$r9d4 = (bool)$pdo->query("SHOW TABLES LIKE 'crm_survey_questions'")->fetch(); printf("%s R97-405 migration (CRM: satisfaction questionnaires)  %s\n", $r9d4 ? '[ OK ]' : '[WARN]', $r9d4 ? '' : 'run install/migrate_cp_r97_405_crm_satisfaction.sql');
$r9d5 = (bool)$pdo->query("SHOW TABLES LIKE 'crm_events'")->fetch(); printf("%s R97-406 migration (CRM: events, agreed terms, history)  %s\n", $r9d5 ? '[ OK ]' : '[WARN]', $r9d5 ? '' : 'run install/migrate_cp_r97_406_crm_events_terms_history.sql');
$r9d6 = (bool)$pdo->query("SHOW TABLES LIKE 'crm_gdpr_log'")->fetch(); printf("%s R97-407 migration (CRM: register of personal data requests)  %s\n", $r9d6 ? '[ OK ]' : '[WARN]', $r9d6 ? '' : 'run install/migrate_cp_r97_407_crm_personal_data.sql');
$r9d7 = (bool)$pdo->query("SHOW COLUMNS FROM contacts LIKE 'is_locked'")->fetch(); printf("%s R97-409 migration (private contacts)  %s\n", $r9d7 ? '[ OK ]' : '[WARN]', $r9d7 ? '' : 'run install/migrate_cp_r97_409_contact_lock.sql');
$r9d8 = (bool)$pdo->query("SHOW COLUMNS FROM user_menu LIKE 'favs'")->fetch(); printf("%s R97-416 migration (menu favourites)  %s\n", $r9d8 ? '[ OK ]' : '[WARN]', $r9d8 ? '' : 'run install/migrate_cp_r97_416_menu_favourites.sql');
$r9d9 = (bool)$pdo->query("SHOW TABLES LIKE 'si_pf_invoices'")->fetch(); printf("%s R97-418 migration (invoices of a proforma)  %s\n", $r9d9 ? '[ OK ]' : '[WARN]', $r9d9 ? '' : 'run install/migrate_cp_r97_418_si_proforma_invoices.sql');
$r9da = (bool)$pdo->query("SHOW COLUMNS FROM po_lines LIKE 'qty_released'")->fetch(); printf("%s R97-422 migration (received goods kept as stock)  %s\n", $r9da ? '[ OK ]' : '[WARN]', $r9da ? '' : 'run install/migrate_cp_r97_422_po_line_released.sql');
$r9db = (bool)$pdo->query("SHOW TABLES LIKE 'drv_places'")->fetch(); printf("%s R97-425 migration (transport address book)  %s\n", $r9db ? '[ OK ]' : '[WARN]', $r9db ? '' : 'run install/migrate_cp_r97_425_drv_places.sql');
$r9dc = (bool)$pdo->query("SHOW COLUMNS FROM inv_delivery_notes LIKE 'sup_purpose'")->fetch(); printf("%s R97-428 migration (delivery note to a supplier)  %s\n", $r9dc ? '[ OK ]' : '[WARN]', $r9dc ? '' : 'run install/migrate_cp_r97_428_dn_supplier_purpose.sql');
$r9dd = (bool)$pdo->query("SHOW TABLES LIKE 'vessel_docs'")->fetch(); printf("%s R97-431 migration (papers of the vessel)  %s\n", $r9dd ? '[ OK ]' : '[WARN]', $r9dd ? '' : 'run install/migrate_cp_r97_431_vessel_docs.sql');
$r9de = (bool)$pdo->query("SHOW TABLES LIKE 'ts_daily_miss'")->fetch(); printf("%s R97-439 migration (daily timesheet check)  %s\n", $r9de ? '[ OK ]' : '[WARN]', $r9de ? '' : 'run install/migrate_cp_r97_439_ts_daily_miss.sql');
$r9df = (bool)$pdo->query("SHOW COLUMNS FROM offer_lines LIKE 'alias_on'")->fetch(); printf("%s R97-446 migration (offer parts: wording for the customer, parts to Procurement)  %s\n", $r9df ? '[ OK ]' : '[WARN]', $r9df ? '' : 'run install/migrate_cp_r97_446_offer_parts.sql');
$r9dg = (bool)$pdo->query("SHOW COLUMNS FROM vessels LIKE 'year_built'")->fetch(); printf("%s R97-447 migration (vessel: year of build)  %s\n", $r9dg ? '[ OK ]' : '[WARN]', $r9dg ? '' : 'run install/migrate_cp_r97_447_vessel_year_built.sql');
$r9dh = (bool)$pdo->query("SHOW COLUMNS FROM pr_lines LIKE 'price_fixed'")->fetch(); printf("%s R97-448 migration (requisition line: price typed by Procurement)  %s\n", $r9dh ? '[ OK ]' : '[WARN]', $r9dh ? '' : 'run install/migrate_cp_r97_448_pr_line_price_fixed.sql');
$r9di = (bool)$pdo->query("SHOW TABLES LIKE 'vid_docs'")->fetch(); printf("%s R97-451 migration (vessel identification: confirmation documents)  %s\n", $r9di ? '[ OK ]' : '[WARN]', $r9di ? '' : 'run install/migrate_cp_r97_451_vessel_id_confirm.sql');
$r9dj = (bool)$pdo->query("SHOW COLUMNS FROM vessels LIKE 'use_type'")->fetch(); printf("%s R97-453 migration (vessel: private or commercial use)  %s\n", $r9dj ? '[ OK ]' : '[WARN]', $r9dj ? '' : 'run install/migrate_cp_r97_453_vessel_use.sql');
$r9dk = (bool)$pdo->query("SELECT 1 FROM cp_settings WHERE k = 'scan_ai_462'")->fetch(); printf("%s R97-462 migration (scanned part codes: page of the assistant)  %s\n", $r9dk ? '[ OK ]' : '[WARN]', $r9dk ? '' : 'run install/migrate_cp_r97_462_scan_assistant_page.sql');
$r9dl = (bool)$pdo->query("SHOW TABLES LIKE 'contact_points'")->fetch(); printf("%s R97-463 migration (contacts: further e-mail addresses and numbers)  %s\n", $r9dl ? '[ OK ]' : '[WARN]', $r9dl ? '' : 'run install/migrate_cp_r97_463_contact_points.sql');
$r9dm = (bool)$pdo->query("SELECT 1 FROM cp_settings WHERE k = 'ct_nameday_ai_464'")->fetch(); printf("%s R97-464 migration (contacts: name day - page of the assistant)  %s\n", $r9dm ? '[ OK ]' : '[WARN]', $r9dm ? '' : 'run install/migrate_cp_r97_464_contact_nameday_assistant_page.sql');
$r9dn = (bool)$pdo->query("SHOW COLUMNS FROM contacts LIKE 'categories'")->fetch(); printf("%s R97-468 migration (contacts: several categories)  %s\n", $r9dn ? '[ OK ]' : '[WARN]', $r9dn ? '' : 'run install/migrate_cp_r97_468_contact_categories.sql');
$r99q = (bool)$pdo->query("SHOW COLUMNS FROM pr_requests LIKE 'priority'")->fetch(); printf("%s R97-239 migration (requisition priority)  %s\n", $r99q ? '[ OK ]' : '[WARN]', $r99q ? '' : 'run install/migrate_cp_r97_239_requisition_priority.sql');
$r99p = (bool)$pdo->query("SHOW COLUMNS FROM si_requests LIKE 'priority'")->fetch(); printf("%s R97-238 migration (payment request priority)  %s\n", $r99p ? '[ OK ]' : '[WARN]', $r99p ? '' : 'run install/migrate_cp_r97_238_payment_request_priority.sql');
$r99o = (bool)$pdo->query("SHOW COLUMNS FROM hr_leave_types LIKE 'no_approval'")->fetch(); printf("%s R97-235 migration (leave without approval)  %s\n", $r99o ? '[ OK ]' : '[WARN]', $r99o ? '' : 'run install/migrate_cp_r97_235_leave_no_approval.sql');
$r99n = (bool)$pdo->query("SHOW TABLES LIKE 'rc_offers'")->fetch(); printf("%s R97-231 migration (recruiting offers)  %s\n", $r99n ? '[ OK ]' : '[WARN]', $r99n ? '' : 'run install/migrate_cp_r97_231_recruiting_offers.sql');
$r99m = (bool)$pdo->query("SHOW TABLES LIKE 'po_dchecks'")->fetch(); printf("%s R97-227 migration (delivery check)  %s\n", $r99m ? '[ OK ]' : '[WARN]', $r99m ? '' : 'run install/migrate_cp_r97_227_delivery_check.sql');
$r99j = (bool)$pdo->query("SHOW TABLES LIKE 'soc_post_tr'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM soc_posts LIKE 'lang'")->fetch(); printf("%s R97-201 migration (community posts in several languages)  %s\n", $r99j ? '[ OK ]' : '[WARN]', $r99j ? 'present' : 'missing - run install/migrate_cp_r97_201_soc_lang.sql');
$r99i = (bool)$pdo->query("SHOW TABLES LIKE 'wl_prefs'")->fetch(); printf("%s R97-194 migration (wellness)  %s\n", $r99i ? '[ OK ]' : '[WARN]', $r99i ? 'present' : 'missing - run install/migrate_cp_r97_194_wellness.sql');
$r99e = (bool)$pdo->query("SHOW TABLES LIKE 'io_consents'")->fetch(); printf("%s R97-183 migration (In / Out acceptance)  %s\n", $r99e ? '[ OK ]' : '[WARN]', $r99e ? 'present' : 'missing — run install/migrate_cp_r97_183_inout_consent.sql');
$r99f = (bool)$pdo->query("SHOW COLUMNS FROM work_calendars LIKE 'holidays_from'")->fetch(); printf("%s R97-184 migration (calendars per department)  %s\n", $r99f ? '[ OK ]' : '[WARN]', $r99f ? 'present' : 'missing — run install/migrate_cp_r97_184_calendar_assign.sql');
$r98x = (bool)$pdo->query("SHOW INDEX FROM inv_moves WHERE Key_name = 'ix_invmv_item_kind_at'")->fetch(); printf("%s R97-147 migration (index for the last movement of inventory items)  %s\n", $r98x ? '[ OK ]' : '[WARN]', $r98x ? 'present' : 'missing — run install/migrate_cp_r97_147_perf_index.sql');
$r98w = (bool)$pdo->query("SHOW TABLES LIKE 'po_lots'")->fetch(); printf("%s R97-146 migration (delivery lots of a purchase order)  %s\n", $r98w ? '[ OK ]' : '[WARN]', $r98w ? 'present' : 'missing — run install/migrate_cp_r97_146_po_lots.sql');
$r98v = (bool)$pdo->query("SHOW COLUMNS FROM po_receipt_lines LIKE 'dest_qty'")->fetch(); printf("%s R97-145 migration (goods receipt split between project and stock)  %s\n", $r98v ? '[ OK ]' : '[WARN]', $r98v ? 'present' : 'missing — run install/migrate_cp_r97_145_receipt_split.sql');
$r98u = (bool)$pdo->query("SHOW COLUMNS FROM pr_requests LIKE 'price_src'")->fetch(); printf("%s R97-137 migration (BOM price on BOM and requisition lines)  %s\n", $r98u ? '[ OK ]' : '[WARN]', $r98u ? 'present' : 'missing — run install/migrate_cp_r97_137_bom_price.sql');
$r98t = (bool)$pdo->query("SHOW TABLES LIKE 'si_docs'")->fetch(); printf("%s R97-134 migration (payables documents without project)  %s\n", $r98t ? '[ OK ]' : '[WARN]', $r98t ? 'present' : 'missing — run install/migrate_cp_r97_134_si_docs.sql');
try { $r98s = !(bool)$pdo->query("SELECT 1 FROM production_orders WHERE po_no REGEXP '^[A-Za-z0-9]+-PO-[0-9]{4}-[0-9]+$' LIMIT 1")->fetch(); } catch (Throwable $e) { $r98s = true; } printf("%s R97-132 migration (production orders numbered -PRD-)  %s\n", $r98s ? '[ OK ]' : '[WARN]', $r98s ? 'present' : 'missing — run install/migrate_cp_r97_132_production_order_numbers.sql');
$r98r = (bool)$pdo->query("SHOW COLUMNS FROM po_lines LIKE 'typed_code'")->fetch(); printf("%s R97-126 migration (code of the imported file kept on free-text lines)  %s\n", $r98r ? '[ OK ]' : '[WARN]', $r98r ? 'present' : 'missing — run install/migrate_cp_r97_126_typed_code.sql');
$r98q = (bool)$pdo->query("SHOW TABLES LIKE 'hr_eq_kits'")->fetch(); printf("%s R97-125 migration (HR equipment: kits, replacement dates)  %s\n", $r98q ? '[ OK ]' : '[WARN]', $r98q ? 'present' : 'missing — run install/migrate_cp_r97_125_hr_equipment_kits.sql');
$r98p = (bool)$pdo->query("SHOW TABLES LIKE 'hr_eq_items'")->fetch(); printf("%s R97-124 migration (HR equipment issue and handover)  %s\n", $r98p ? '[ OK ]' : '[WARN]', $r98p ? 'present' : 'missing — run install/migrate_cp_r97_124_hr_equipment.sql');
$r98o = (bool)$pdo->query("SHOW TABLES LIKE 'login_sessions'")->fetch(); printf("%s R97-123 migration (login history: session duration)  %s\n", $r98o ? '[ OK ]' : '[WARN]', $r98o ? 'present' : 'missing — run install/migrate_cp_r97_123_login_sessions.sql');
$r98n = (bool)$pdo->query("SHOW TABLES LIKE 'hr_year_steps'")->fetch(); printf("%s R97-122 migration (the HR year)  %s\n", $r98n ? '[ OK ]' : '[WARN]', $r98n ? 'present' : 'missing — run install/migrate_cp_r97_122_hr_year.sql');
$r98m = (bool)$pdo->query("SHOW TABLES LIKE 'hr_jds'")->fetch(); printf("%s R97-121 migration (HR job descriptions)  %s\n", $r98m ? '[ OK ]' : '[WARN]', $r98m ? 'present' : 'missing — run install/migrate_cp_r97_121_job_descriptions.sql');
$r98l = (bool)$pdo->query("SHOW COLUMNS FROM si_invoices LIKE 'is_proforma'")->fetch(); printf("%s R97-118 migration (payables: supplier proforma, invoice assigned later)  %s\n", $r98l ? '[ OK ]' : '[WARN]', $r98l ? 'present' : 'missing — run install/migrate_cp_r97_118_si_proforma.sql');
$r98k = (bool)$pdo->query("SHOW TABLES LIKE 'work_permit_people'")->fetch(); printf("%s R97-114 migration (work permits: several employees per permit)  %s\n", $r98k ? '[ OK ]' : '[WARN]', $r98k ? 'present' : 'missing — run install/migrate_cp_r97_114_permit_people.sql');
$r98j = (bool)$pdo->query("SHOW COLUMNS FROM po_orders LIKE 'purpose'")->fetch(); printf("%s R97-108 migration (purchase orders: purpose project / stock / own use)  %s\n", $r98j ? '[ OK ]' : '[WARN]', $r98j ? 'present' : 'missing — run install/migrate_cp_r97_108_po_purpose.sql');
$r98ic = false; try { $r98ic = $pdo->query("SHOW COLUMNS FROM proc_deleted LIKE 'doc_kind'")->fetch(); } catch (Throwable $e) {} $r98i = $r98ic && str_contains((string)$r98ic['Type'], 'bom'); printf("%s R97-106 migration (deleted BOM revisions kept in the record)  %s\n", $r98i ? '[ OK ]' : '[WARN]', $r98i ? 'present' : 'missing — run install/migrate_cp_r97_106_bom_deleted.sql');
$r98h = (bool)$pdo->query("SHOW TABLES LIKE 'proc_deleted'")->fetch(); printf("%s R97-105 migration (procurement: record of deleted documents)  %s\n", $r98h ? '[ OK ]' : '[WARN]', $r98h ? 'present' : 'missing — run install/migrate_cp_r97_105_proc_deleted.sql');
$r98g = (bool)$pdo->query("SHOW COLUMNS FROM sp_risks LIKE 'visibility'")->fetch(); printf("%s R97-098 migration (risk log: shown in the weekly report or internal)  %s\n", $r98g ? '[ OK ]' : '[WARN]', $r98g ? 'present' : 'missing — run install/migrate_cp_r97_098_risk_visibility.sql');
$r98f = (bool)$pdo->query("SHOW COLUMNS FROM production_orders LIKE 'cyber_e27'")->fetch(); printf("%s R97-095 migration (production orders marked for cyber safety approval)  %s\n", $r98f ? '[ OK ]' : '[WARN]', $r98f ? 'present' : 'missing — run install/migrate_cp_r97_095_production_cyber.sql');
$r98e = (bool)$pdo->query("SHOW COLUMNS FROM ism_records LIKE 'equipment_id'")->fetch(); printf("%s R97-093 migration (marine cyber safety: equipment serial number)  %s\n", $r98e ? '[ OK ]' : '[WARN]', $r98e ? 'present' : 'missing — run install/migrate_cp_r97_093_marine_equipment.sql');
$r98d = (bool)$pdo->query("SHOW COLUMNS FROM rs_contracts LIKE 'renewal_offer_id'")->fetch(); printf("%s R97-091 migration (subscriptions: product, payment, licence expiry, offers)  %s\n", $r98d ? '[ OK ]' : '[WARN]', $r98d ? 'present' : 'missing — run install/migrate_cp_r97_091_subscriptions.sql');
$r98c = (bool)$pdo->query("SHOW COLUMNS FROM subprojects LIKE 'it_purchase'")->fetch(); printf("%s R97-084 migration (sub-projects open for IT purchases)  %s\n", $r98c ? '[ OK ]' : '[WARN]', $r98c ? 'present' : 'missing — run install/migrate_cp_r97_084_it_purchases.sql');
$r98b = (bool)$pdo->query("SHOW TABLES LIKE 'ism_records'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM ism_records LIKE 'supplier_id'")->fetch(); printf("%s R97-083 migration (ISO 27001 suppliers and training links)  %s\n", $r98b ? '[ OK ]' : '[WARN]', $r98b ? 'present' : 'missing — run install/migrate_cp_r97_083_isms_suppliers_training.sql');
$r98a = (bool)$pdo->query("SHOW TABLES LIKE 'ism_records'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM ism_records LIKE 'parent_id'")->fetch(); printf("%s R97-081 migration (marine cyber safety links)  %s\n", $r98a ? '[ OK ]' : '[WARN]', $r98a ? 'present' : 'missing — run install/migrate_cp_r97_081_marine_cyber.sql');
$r97z = (bool)$pdo->query("SHOW TABLES LIKE 'ism_records'")->fetch(); printf("%s R97-080 migration (ISO 27001 registers)  %s\n", $r97z ? '[ OK ]' : '[WARN]', $r97z ? 'present' : 'missing — run install/migrate_cp_r97_080_isms.sql');
$r97y = (bool)$pdo->query("SHOW COLUMNS FROM si_lines LIKE 'po_cost_id'")->fetch(); printf("%s R97-071 migration (logistic costs on supplier invoices)  %s\n", $r97y ? '[ OK ]' : '[WARN]', $r97y ? 'present' : 'missing — run install/migrate_cp_r97_071_si_logistic_costs.sql');
$r97x = (bool)$pdo->query("SHOW TABLES LIKE 'hrs_campaigns'")->fetch() && (bool)$pdo->query("SHOW TABLES LIKE 'hrs_scores'")->fetch(); printf("%s R97-063 migration (HR assessments)  %s\n", $r97x ? '[ OK ]' : '[WARN]', $r97x ? 'present' : 'missing — run install/migrate_cp_r97_063_hr_assessments.sql');
$r97w = $pdo->query("SHOW TABLES LIKE 'doc_links'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM doc_links LIKE 'mail_error'")->fetch(); printf("%s R97-059 migration (acceptance link problems)  %s\n", $r97w ? '[ OK ]' : '[WARN]', $r97w ? 'present' : 'missing — run install/migrate_cp_r97_059_doc_links_errors.sql');
$r97v = (bool)$pdo->query("SHOW TABLES LIKE 'doc_links'")->fetch(); printf("%s R97-058 migration (acceptance links)  %s\n", $r97v ? '[ OK ]' : '[WARN]', $r97v ? 'present' : 'missing — run install/migrate_cp_r97_058_doc_links.sql');
$r97u = (bool)$pdo->query("SHOW COLUMNS FROM fsr_reports LIKE 'accepted_via'")->fetch(); printf("%s R97-057 migration (sign on site)  %s\n", $r97u ? '[ OK ]' : '[WARN]', $r97u ? 'present' : 'missing — run install/migrate_cp_r97_057_sign_on_site.sql');
$r97t = (bool)$pdo->query("SHOW COLUMNS FROM nl_issues LIKE 'appr_state'")->fetch(); printf("%s R97-051 migration (newsletter approval)  %s\n", $r97t ? '[ OK ]' : '[WARN]', $r97t ? 'present' : 'missing — run install/migrate_cp_r97_051_nl_approval.sql');
$r97s = (bool)$pdo->query("SHOW COLUMNS FROM web_inquiries LIKE 'site'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM contacts LIKE 'brands'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM nl_subs LIKE 'site'")->fetch(); printf("%s R97-050 migration (KYMA website: site and brands)  %s\n", $r97s ? '[ OK ]' : '[WARN]', $r97s ? 'present' : 'missing — run install/migrate_cp_r97_050_kyma_site.sql');
$stg = dirname(__DIR__) . '/storage/.htaccess'; $stgOk = is_file($stg) && strpos((string)@file_get_contents($stg), 'Require all denied') !== false; printf("%s storage folder closed to the web (R97-005)  %s\n", $stgOk ? '[ OK ]' : '[WARN]', $stgOk ? 'storage/.htaccess present' : 'storage/.htaccess missing — open the portal once as any user, or create it with "Require all denied"');
$r82 = (bool)$pdo->query("SHOW COLUMNS FROM offer_lines LIKE 'item_id'")->fetch();
printf("%s R82-001 migration (offer lines from the inventory)  %s\n", $r82 ? '[ OK ]' : '[WARN]', $r82 ? '' : '— run install/migrate_cp_r82_integration.sql');
$r81 = (bool)$pdo->query("SHOW TABLES LIKE 'si_invoices'")->fetch();
printf("%s R81-001 migration (payables: supplier invoices · payment requests · payments)  %s\n", $r81 ? '[ OK ]' : '[WARN]', $r81 ? '' : '— run install/migrate_cp_r81_payables.sql');
$r80d = (bool)$pdo->query("SHOW TABLES LIKE 'po_receipts'")->fetch();
printf("%s R80-004 migration (goods receipts · delivery timeline · logistic costs)  %s\n", $r80d ? '[ OK ]' : '[WARN]', $r80d ? '' : '— run install/migrate_cp_r80_004_receipts.sql');
$r80c = (bool)$pdo->query("SHOW TABLES LIKE 'po_orders'")->fetch();
printf("%s R80-003 migration (RFQs and purchase orders)  %s\n", $r80c ? '[ OK ]' : '[WARN]', $r80c ? '' : '— run install/migrate_cp_r80_003_po.sql');
$r80b = (bool)$pdo->query("SHOW TABLES LIKE 'bom_revisions'")->fetch();
printf("%s R80-002 migration (engineering BOM revisions)  %s\n", $r80b ? '[ OK ]' : '[WARN]', $r80b ? '' : '— run install/migrate_cp_r80_002_bom.sql');
$r80 = (bool)$pdo->query("SHOW TABLES LIKE 'pr_requests'")->fetch();
printf("%s R80-001 migration (purchase requisitions)  %s\n", $r80 ? '[ OK ]' : '[WARN]', $r80 ? '' : '— run install/migrate_cp_r80_requisitions.sql');
$r79b = (bool)$pdo->query("SHOW TABLES LIKE 'inv_research'")->fetch();
printf("%s R79-002 migration (procurement assistant)  %s\n", $r79b ? '[ OK ]' : '[WARN]', $r79b ? '' : '— run install/migrate_cp_r79_002_research.sql');
$r79 = (bool)$pdo->query("SHOW TABLES LIKE 'inv_items'")->fetch();
printf("%s R79-001 migration (inventory · suppliers · pricing)  %s\n", $r79 ? '[ OK ]' : '[WARN]', $r79 ? '' : '— run install/migrate_cp_r79_inventory.sql');
$r78 = (bool)$pdo->query("SHOW TABLES LIKE 'pi_followups'")->fetch();
printf("%s R78-001 migration (collections follow-ups)  %s\n", $r78 ? '[ OK ]' : '[WARN]', $r78 ? '' : '— run install/migrate_cp_r78_collections.sql');
printf("%s R71-001 openssl extension (passkey signatures)  %s\n", function_exists('openssl_verify') ? '[ OK ]' : '[FAIL]', function_exists('openssl_verify') ? '' : '— enable ext-openssl');
$r70d = (bool)$pdo->query("SHOW COLUMNS FROM customer_users LIKE 'clocks'")->fetch();
printf("%s R70-004 migration (world clocks per user)  %s\n", $r70d ? '[ OK ]' : '[WARN]', $r70d ? '' : '— run install/migrate_cp_r70_clocks.sql');
$r69b = (bool)$pdo->query("SHOW INDEX FROM tickets WHERE Key_name = 'ix_tk_created'")->fetch();
printf("%s R69-002 migration (performance indexes)  %s\n", $r69b ? '[ OK ]' : '[WARN]', $r69b ? '' : '— run install/migrate_cp_r69_perf.sql');
printf("%s R69-002 cache folder (storage/cache)  %s\n", is_dir(__DIR__ . '/../storage/cache') && is_writable(__DIR__ . '/../storage/cache') ? '[ OK ]' : '[WARN]', is_dir(__DIR__ . '/../storage/cache') && is_writable(__DIR__ . '/../storage/cache') ? '' : '— created on first use; check storage/ is writable');
$r67 = (bool)$pdo->query("SHOW TABLES LIKE 'hr_flows'")->fetch();
printf("%s R67-001 migration (HR Assistant flows)  %s\n", $r67 ? '[ OK ]' : '[WARN]', $r67 ? '' : '— run install/migrate_cp_r67_hr_assistant.sql');
printf("%s R67-001 HR Assistant module (app/hra.php)  %s\n", is_file(__DIR__ . '/../app/hra.php') ? '[ OK ]' : '[WARN]', is_file(__DIR__ . '/../app/hra.php') ? '' : '— upload customer/app/hra.php');
$r60c = (bool)$pdo->query("SHOW COLUMNS FROM hr_people LIKE 'iban'")->fetch();
printf("%s R60-007 migration (personal data on the card)  %s\n", $r60c ? '[ OK ]' : '[WARN]', $r60c ? '' : '— run install/migrate_cp_r60_007_personal_data.sql');
$r60b = (bool)$pdo->query("SHOW COLUMNS FROM hr_entitlements LIKE 'counted_from'")->fetch();
printf("%s R60-004 migration (balance cut-over date)  %s\n", $r60b ? '[ OK ]' : '[WARN]', $r60b ? '' : '— run install/migrate_cp_r60_004_counted_from.sql');
$r60 = (bool)$pdo->query("SHOW TABLES LIKE 'hr_offboarding'")->fetch();
printf("%s R60-001 migration (leave per birth, release of contract)  %s\n", $r60 ? '[ OK ]' : '[WARN]', $r60 ? '' : '— run install/migrate_cp_r60_birth_offboarding.sql');
$r59 = (bool)$pdo->query("SHOW TABLES LIKE 'cp_requests'")->fetch();
printf("%s R59-001 migration (portal requests)  %s\n", $r59 ? '[ OK ]' : '[WARN]', $r59 ? '' : '— run install/migrate_cp_r59_change_requests.sql');
$r57 = (bool)$pdo->query("SHOW COLUMNS FROM projects LIKE 'activated_at'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM subprojects LIKE 'activated_at'")->fetch();
printf("%s R57-001 migration (quoted projects)  %s\n", $r57 ? '[ OK ]' : '[WARN]', $r57 ? '' : '— run install/migrate_cp_r57_project_quoted.sql');
$r55c = (bool)$pdo->query("SHOW TABLES LIKE 'hr_person_types'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM hr_people LIKE 'gender'")->fetch();
printf("%s R55-004 migration (gender, types per person)  %s\n", $r55c ? '[ OK ]' : '[WARN]', $r55c ? '' : '— run install/migrate_cp_r55_004_gender_types.sql');
$updTok = (function () use ($root) { try { $c = require $root . '/app/config.php'; return strlen((string)($c['update']['token'] ?? '')) >= 32; } catch (Throwable $e) { return false; } })();
printf("%s release updater (update.token in config, storage/updates writable)  %s\n", $updTok && is_writable($root . '/storage') ? '[ OK ]' : '[INFO]', $updTok ? '' : '— optional: set update.token for GitHub deploys (DEPLOY.md)');
printf("%s storage/hr writable (leave documents)  %s\n", is_dir(__DIR__ . '/../storage') && is_writable(__DIR__ . '/../storage') ? '[ OK ]' : '[WARN]', '');
$r52 = (bool)$pdo->query("SHOW TABLES LIKE 'mob_devices'")->fetch() && (bool)$pdo->query("SHOW TABLES LIKE 'sync_ops'")->fetch();
printf("%s R52 migration (mobile app API)  %s\n", $r52 ? '[ OK ]' : '[WARN]', $r52 ? '' : '— run install/migrate_cp_r52_mobile_engineer.sql');
printf("%s api/v1 + mobile client present  %s\n", is_file(__DIR__ . '/../api/v1/index.php') && is_file(__DIR__ . '/../mobile/index.html') ? '[ OK ]' : '[WARN]', is_file(__DIR__ . '/../api/v1/index.php') ? '' : '— upload customer/api/v1 and customer/mobile');
printf("%s R66-001 Golden PM adapter (api/v1/lib/portal_pm.php)  %s\n", is_file(__DIR__ . '/../api/v1/lib/portal_pm.php') ? '[ OK ]' : '[WARN]', is_file(__DIR__ . '/../api/v1/lib/portal_pm.php') ? '' : '— upload customer/api/v1/lib/portal_pm.php (the PM app cannot sign in without it)');
printf("%s R68-001 Customer app adapter (api/v1/lib/portal_customer.php + mobile-customer/)  %s\n", is_file(__DIR__ . '/../api/v1/lib/portal_customer.php') && is_file(__DIR__ . '/../mobile-customer/index.html') ? '[ OK ]' : '[WARN]', is_file(__DIR__ . '/../api/v1/lib/portal_customer.php') ? '' : '— upload customer/api/v1/lib/portal_customer.php and customer/mobile-customer (the customer app cannot sign in without them)');
printf("%s libsodium (assistant key encryption)  %s\n", function_exists('sodium_crypto_secretbox') ? '[ OK ]' : '[WARN]', function_exists('sodium_crypto_secretbox') ? '' : '— enable the sodium extension in cPanel › Select PHP Version');
printf("%s curl to api.anthropic.com  %s\n", extension_loaded('curl') ? '[ OK ]' : '[WARN]', extension_loaded('curl') ? '' : '— the assistant needs the curl extension');
$r30b = (bool)$pdo->query("SHOW TABLES LIKE 'rs_contracts'")->fetch() && (bool)$pdo->query("SHOW COLUMNS FROM tickets LIKE 'rs_contract_id'")->fetch();
printf("%s R30-004 migration (remote support contracts)    %s\n", $r30b ? '[ OK ]' : '[WARN]', $r30b ? '' : '— run install/migrate_cp_r30_remote_support.sql');
$r29 = (bool)$pdo->query("SHOW TABLES LIKE 'sp_issues'")->fetch();
printf("%s R29-001 migration (open-issues register)    %s\n", $r29 ? '[ OK ]' : '[WARN]', $r29 ? '' : '— run install/migrate_cp_r29_issues.sql');
$r29b = (bool)$pdo->query("SHOW COLUMNS FROM sp_issues LIKE 'issue_no'")->fetch();
printf("%s R29-003 migration (issue numbers)           %s\n", $r29b ? '[ OK ]' : '[WARN]', $r29b ? '' : '— run install/migrate_cp_r29_issue_no.sql');
$r29c = (bool)$pdo->query("SHOW TABLES LIKE 'issue_categories'")->fetch();
printf("%s R29-004 migration (issue categories)        %s\n", $r29c ? '[ OK ]' : '[WARN]', $r29c ? '' : '— run install/migrate_cp_r29_issue_categories.sql');
printf("%s PHP OpenSSL extension %s\n", function_exists('openssl_verify') ? '[ OK ]' : '[FAIL]', function_exists('openssl_verify') ? '(licence verification)' : '— MISSING: the licence cannot be verified');
if ($r22) { $lk = $pdo->query("SELECT v FROM cp_settings WHERE k = 'license'")->fetchColumn(); printf("%s Licence key %s\n", $lk ? '[ OK ]' : '[WARN]', $lk ? 'installed' : 'not installed — Settings › Licence (14 activation days)'); }
if (function_exists('cp_integrity')) {
    try { $ig = cp_integrity(); $nb = count($ig['modified']) + count($ig['missing']);
          printf("%s File integrity vs manifest v%s  %s\n", $ig['manifest'] ? ($nb ? '[WARN]' : '[ OK ]') : '[WARN]', $ig['manifest']['version'] ?? '?', $ig['manifest'] ? ($nb ? "$nb file(s) differ — see Settings › About" : count($ig['ok']) . ' files match') : 'install/manifest.json missing'); } catch (Throwable $e) {}
}
$tplS = $root . '/install/templates/systems-template.xlsx';
printf("%s %-40s %s\n", $ok(is_file($tplS)), 'install/templates/systems-template.xlsx', is_file($tplS) ? filesize($tplS) . ' B' : 'MISSING — the template download on the import page will 404');
foreach (['app/fonts/LiberationSans-Regular.ttf' => 410820, 'app/fonts/LiberationSans-Bold.ttf' => 414568] as $ff => $sz) {
    $okf = is_file($root . '/' . $ff) && filesize($root . '/' . $ff) === $sz;
    printf("%s %-40s %s\n", $ok($okf), $ff, $okf ? 'OK' : (is_file($root . '/' . $ff) ? 'WRONG SIZE — re-upload in binary mode (PDF text will be garbled)' : 'MISSING — the report PDF cannot be produced'));
}
printf("%s GD extension (photos / signatures in PDF)  %s\n", function_exists('imagecreatefromstring') ? '[ OK ]' : '[WARN]', function_exists('imagecreatefromstring') ? '' : '— PNG photos and signatures will be skipped in the PDF');
printf("%s assets/qrcode.min.js  %s\n", $ok(is_file(dirname($root) . '/assets/qrcode.min.js')), is_file(dirname($root) . '/assets/qrcode.min.js') ? filesize(dirname($root) . '/assets/qrcode.min.js') . ' B (24829 expected)' : 'MISSING — the 2FA QR code cannot be drawn (manual key still works)');

/* 3. accounts */
echo "\n3. Accounts\n", str_repeat('-', 64), "\n";
$cols = $hasRole ? 'id, email, role, is_active, customer_id, failed_logins, locked_until' : 'id, email, is_active, customer_id, failed_logins, locked_until';
$users = $pdo->query("SELECT {$cols} FROM customer_users ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
if (!$users) {
    echo "[FAIL] NO ACCOUNTS EXIST — nobody can sign in.\n   -> open install/bootstrap_admin.php?key=<sync_key>&email=...&name=...&password=... to create the first admin.\n";
} else {
    foreach ($users as $u) {
        $cust = $u['customer_id'] ? $pdo->query('SELECT name, is_active FROM customers WHERE id = ' . (int)$u['customer_id'])->fetch(PDO::FETCH_ASSOC) : null;
        $why = [];
        if (!$u['is_active']) $why[] = 'account disabled';
        if ($u['locked_until'] && strtotime($u['locked_until']) > time()) $why[] = 'LOCKED until ' . $u['locked_until'] . ' (5 bad passwords)';
        if ($u['customer_id'] && (!$cust || !$cust['is_active'])) $why[] = 'customer missing/inactive';
        printf("%s #%-3d %-32s %-9s %s%s\n", $why ? '[FAIL]' : '[ OK ]', $u['id'], $u['email'], $hasRole ? $u['role'] : 'customer',
               $cust ? '(' . $cust['name'] . ')' : '(staff)', $why ? '  <- ' . implode('; ', $why) : '');
    }
    echo "   Wrong password? bootstrap_admin.php with &password= resets it for an admin; failed_logins resets on success.\n";
}

/* 4. storage + sessions */
echo "\n4. Storage & sessions\n", str_repeat('-', 64), "\n";
foreach (['storage', 'storage/uploads', 'storage/sessions'] as $d) {
    $p = $root . '/' . $d; if (!is_dir($p)) @mkdir($p, $d === 'storage/sessions' ? 0700 : 0755, true);
    printf("%s %-18s %s\n", $ok(is_dir($p) && is_writable($p)), $d, is_dir($p) ? (is_writable($p) ? 'writable' : 'NOT writable (chmod 755 / 700)') : 'missing');
}
$probe = $root . '/storage/sessions/.probe_' . bin2hex(random_bytes(3));
$w = @file_put_contents($probe, 'x') !== false; @unlink($probe);
printf("%s session store write test\n", $ok($w));

echo "\n", str_repeat('=', 64), "\nIf every line above is OK, sign-in works: clear the site's cookies once in the browser and try again.\nDelete this file when done.\n";
