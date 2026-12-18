<?php
/**
 * Project Director — first step of the approvals (GAS-CP-R97-337).
 * Leave requests, timesheets and the overtime of In / Out pass first through the Project Director, then the manager, then HR
 * (HR where the flow has an HR step: leave requests; overtime is settled by HR). For all staff, the General Manager included.
 * Who: every active staff account with the staff role «Project Director». Rules:
 *   - nobody decides his own request; a Project Director's own request goes to another Project Director, else straight to the manager;
 *   - while no account holds the role the step is skipped, so nothing waits for somebody who does not exist;
 *   - when the Project Director is also the person's manager, his acceptance counts for both steps.
 */
const PJD_ROLE = 'project director';
function pjd_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW COLUMNS FROM hr_requests LIKE 'pd_user_id'"); } catch (Throwable $e) { $h = false; } } return $h; }
function pjd_user_ids(): array {
    static $c = null; if ($c !== null) return $c; if (!pjd_has()) return $c = [];
    try { $c = array_map('intval', array_column(all("SELECT cu.id FROM customer_users cu JOIN staff_roles r ON r.id = cu.staff_role_id WHERE LOWER(TRIM(r.name)) = ? AND cu.is_active = 1 AND cu.role <> 'customer'", [PJD_ROLE]), 'id')); } catch (Throwable $e) { $c = []; }
    return $c;
}
function pjd_is(?int $uid = null): bool { $uid = $uid ?? (int)(current_user()['id'] ?? 0); return $uid > 0 && in_array($uid, pjd_user_ids(), true); }
/** Does the step apply to a request of this account? Not when nobody else holds the role. */
function pjd_step_for(int $requesterUid): bool { return (bool) array_diff(pjd_user_ids(), [$requesterUid]); }
/** May the signed-in person take the Project Director step for a request of this account? */
function pjd_may(int $requesterUid): bool { $me = (int)(current_user()['id'] ?? 0); return is_staff() && $me !== $requesterUid && pjd_is($me); }
function pjd_label(): string { return t('pjd.role'); }
/** The apps know the steps «manager» and «HR»: the step of the Project Director is reported to them as waiting before HR. */
function pjd_app_status(string $s): string { return $s === 'pending_pd' ? 'pending_mgr' : $s; }

/* ---- leave requests ---- */
/** Where a new or changed leave request starts: [status, manager user id]. Types of HR only go to HR, sick leave keeps its own route. */
function hr_req_route(array $p, array $t): array {
    $mgr = $t['hr_only'] && !(function_exists('hr_is_contractor') && hr_is_contractor($p)) ? null : hr_manager_of($p);
    $status = $mgr ? 'pending_mgr' : 'pending_hr';
    $viaPd = pjd_has() && empty($t['hr_only']) && (string)($t['kind'] ?? '') !== 'sick' && pjd_step_for((int)($p['user_id'] ?? 0));
    return [$viaPd ? 'pending_pd' : $status, $mgr];
}
/** May the signed-in person (not as HR) decide this request at the step it is on? */
function hr_req_mine(array $r): bool {
    $me = (int)(current_user()['id'] ?? 0); if (!$me) return false;
    if ($r['status'] === 'pending_pd') return pjd_may((int)$r['user_id']);
    return $r['status'] === 'pending_mgr' && !((int)($r['pd_user_id'] ?? 0) === $me && (int)$r['manager_user_id'] !== $me);   // the list of a manager holds his own people; a request the Project Director passed on is no longer his
}
/** The Project Director step of hr_request_decide(). */
function hr_request_decide_pd(array $r, bool $approve, ?string $note): void {
    $id = (int)$r['id']; $me = (int)current_user()['id'];
    if (!(pjd_may((int)$r['user_id']) || hr_can())) throw new RuntimeException(t('err.noaccess'));
    if (!$approve) { q("UPDATE hr_requests SET status = 'rejected', pd_user_id = ?, pd_at = NOW(), pd_note = ? WHERE id = ?", [$me, $note, $id]); hr_notify($id, 'rejected'); return; }
    $mgr = (int)$r['manager_user_id']; $both = $mgr && $mgr === $me;   // the Project Director is the manager too: one acceptance for both steps
    $contractor = (function_exists('hr_is_contractor') && hr_is_contractor(hr_person((int)$r['person_id']) ?? [])) || !empty($r['period_id']);
    $next = $mgr && !$both ? 'pending_mgr' : ($mgr && $contractor ? 'approved' : 'pending_hr');
    q('UPDATE hr_requests SET status = ?, pd_user_id = ?, pd_at = NOW(), pd_note = ?' . ($both ? ', manager_at = NOW()' : '') . ' WHERE id = ?', [$next, $me, $note, $id]);
    if ($next === 'approved') hr_request_to_board($id);
    hr_notify($id, $next === 'approved' ? 'approved' : ($next === 'pending_mgr' ? 'pd_ok' : 'mgr_ok'));
}
/** Name and date of the Project Director's decision for the lists. */
function hr_req_pd_line(array $r): string {
    if (empty($r['pd_at'])) return '';
    static $n = []; $u = (int)$r['pd_user_id']; if (!isset($n[$u])) $n[$u] = (string) scalar('SELECT full_name FROM customer_users WHERE id = ?', [$u]);
    return e(t('pjd.short')) . ' ' . e($n[$u]) . ' ' . e(fmt_date($r['pd_at'])) . (!empty($r['pd_note']) ? ' — ' . e((string)$r['pd_note']) : '');
}

/* ---- timesheets ---- */
function ts_pd_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW COLUMNS FROM timesheets LIKE 'pd_state'"); } catch (Throwable $e) { $h = false; } } return $h; }
/** Is the sheet waiting for the Project Director? */
function ts_pd_waiting(array $t): bool { return ts_pd_has() && $t['status'] === 'submitted' && isset($t['pd_state']) && (int)$t['pd_state'] === 0; }

/* ---- overtime of In / Out ---- */
function io_pd_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW TABLES LIKE 'io_overtime_pd'"); } catch (Throwable $e) { $h = false; } } return $h; }
/** R97-435: the agreements of a period read once for a list that is only shown (the Overtime tab); io_ot_pd() answers from them for the days inside it. Never called before a change. */
function io_ot_pd_prime(string $from, string $to): void { if (!io_pd_has()) return; $m = []; foreach (all('SELECT * FROM io_overtime_pd WHERE day BETWEEN ? AND ?', [$from, $to]) as $r) $m[(int)$r['user_id'] . '|' . $r['day']] = $r; $GLOBALS['io_pd_pre'] = ['from' => $from, 'to' => $to, 'rows' => $m]; }
function io_ot_pd(int $uid, string $day): ?array { if (!io_pd_has()) return null; $p = $GLOBALS['io_pd_pre'] ?? null; if ($p && $day >= $p['from'] && $day <= $p['to']) return $p['rows'][$uid . '|' . $day] ?? null; return one('SELECT * FROM io_overtime_pd WHERE user_id = ? AND day = ?', [$uid, $day]) ?: null; }
/** Must the Project Director agree before this overtime is accepted? */
function io_ot_pd_needed(int $uid, string $day): bool { return io_pd_has() && pjd_step_for($uid) && !io_ot_pd($uid, $day); }
function io_ot_pd_agree(int $uid, string $day, string $note): void {
    if (!io_pd_has() || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || !pjd_may($uid)) throw new RuntimeException(t('err.noaccess'));
    $s = io_day($uid, $day); if ((int)$s['ot_min'] <= 0) throw new RuntimeException(t('io.ot_e_none'));
    if ($s['ot'] && in_array((string)$s['ot']['status'], ['approved', 'rejected'], true)) throw new RuntimeException(t('hr.req_closed'));
    $me = current_user();
    q('INSERT INTO io_overtime_pd (user_id, day, pd_by, pd_name, pd_at, note) VALUES (?,?,?,?,UTC_TIMESTAMP(),?) ON DUPLICATE KEY UPDATE pd_by = VALUES(pd_by), pd_name = VALUES(pd_name), pd_at = VALUES(pd_at), note = VALUES(note)', [$uid, $day, (int)$me['id'], (string)$me['full_name'], mb_substr(trim($note), 0, 300) ?: null]);
    $p = function_exists('hr_person_of_user') ? hr_person_of_user($uid) : null; $mgr = $p ? (int)hr_manager_of($p) : 0;
    if ($mgr && $mgr !== (int)$me['id'] && function_exists('nf_push')) { try { nf_push([$mgr], 'io', 'io:otpd:' . $uid . ':' . $day, t('pjd.io_nf', ['d' => fmt_date($day)]), (string)scalar('SELECT full_name FROM customer_users WHERE id = ?', [$uid]), url('inout', ['tab' => 'team']), (int)$me['id'], (string)$me['full_name']); } catch (Throwable $e) {} }
}
