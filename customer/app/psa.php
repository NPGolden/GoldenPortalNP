<?php
/**
 * Subcontract orders — approval by the project manager, then by Accounting; listed in Payables.   GAS-CP-R97-353
 * A subcontract line of a production order (production_subs, app/pd.php) with an amount is sent for approval when it is saved:
 * first to the manager of the project, then to Accounting. Until both have approved, the line cannot leave «Planned» (it cannot be
 * ordered). A later change of the supplier, the amount or the currency sends it again. Lines that were already ordered before this
 * rule stay as they are («not sent») and enter the route when their amount changes.
 * Payables › Subcontracting lists every line with its amount and its approval, and is where Accounting approves.
 */
const PSA_STATES = ['none', 'pm', 'acc', 'ok', 'rej'];
const PSA_TONE = ['none' => 'mute', 'pm' => 'gold', 'acc' => 'navy', 'ok' => 'green', 'rej' => 'bad'];
function psa_has(): bool { static $h = null; if ($h === null) { try { $h = function_exists('ps_has') && ps_has() && (bool) scalar("SHOW COLUMNS FROM production_subs LIKE 'ap_status'"); } catch (Throwable $e) { $h = false; } } return $h; }
function psa_pill(string $s): string { return pill(PSA_TONE[$s] ?? 'mute', t('psa.s_' . (in_array($s, PSA_STATES, true) ? $s : 'none'))); }
/** What an approval covers: the supplier, the amount and the currency. */
function psa_sig(array $ps): string { return md5(mb_strtolower(trim((string)$ps['supplier'])) . '|' . (int)($ps['company_id'] ?? 0) . '|' . number_format((float)($ps['amount'] ?? 0), 2, '.', '') . '|' . strtoupper((string)($ps['currency'] ?? 'EUR'))); }
/** First step: the manager of the project, a Project Director, the management, an administrator. $pmUserId = projects.pm_user_id of the order. */
function psa_pm_can(int $pmUserId): bool { if (!is_staff()) return false; $me = (int)(current_user()['id'] ?? 0); return ($pmUserId && $pmUserId === $me) || is_cp_admin() || (function_exists('mgmt_can') && mgmt_can()) || (function_exists('pjd_is') && pjd_is($me)); }
/** Second step: Accounting (and the management). */
function psa_acc_can(): bool { return is_staff() && function_exists('si_pay_can') && si_pay_can(); }
/** Who sees the list in Payables: whoever opens Payables. */
function psa_list_can(): bool { return psa_has() && function_exists('si_can') && si_can(); }
/** May the current account decide on this line now? 'pm' | 'acc' | ''. */
function psa_step_for(array $ps): string { if (($ps['ap_status'] ?? '') === 'pm' && psa_pm_can((int)($ps['pm_user_id'] ?? 0))) return 'pm'; if (($ps['ap_status'] ?? '') === 'acc' && psa_acc_can()) return 'acc'; return ''; }
function psa_row(int $psId): ?array { return psa_has() ? (one(PS_SELECT . ' WHERE ps.id = ?', [$psId]) ?: null) : null; }
function psa_what(array $ps): string { return (string)$ps['supplier'] . ' · ' . (string)$ps['scope'] . ' · ' . number_format((float)$ps['amount'], 2, ',', '.') . ' ' . (string)$ps['currency']; }
function psa_tell(array $ids, array $ps, string $key, ?string $body = null): void {
    if (!function_exists('nf_push')) return; $me = (int)(current_user()['id'] ?? 0); $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($i) => $i && $i !== $me))); if (!$ids) return;
    try { nf_push($ids, 'pd:sub', 'psa:' . (int)$ps['id'] . ':' . $key . ':' . substr((string)($ps['ap_sig'] ?? ''), 0, 8), (string)$ps['order_no'] . ' · ' . t('psa.nf_' . $key), trim(psa_what($ps) . ($body ? ' — ' . $body : '')), url('production_order', ['id' => (int)$ps['order_id']]) . '#subs', $me ?: null, current_user()['full_name'] ?? null); } catch (Throwable $e) {}
}
/** ps_save_from_post() asks before writing: may this line leave «Planned» now? Throws when it is not approved (or what was approved has changed). */
function psa_guard(?array $old, string $newStatus, array $new): void {
    if (!psa_has() || in_array($newStatus, ['planned', 'cancelled'], true)) return;
    if ($old && !in_array((string)$old['status'], ['planned', 'cancelled'], true)) return;   // already ordered: the work goes on; a changed amount is sent again by psa_after_save()
    if ((float)($new['amount'] ?? 0) <= 0) throw new RuntimeException(t('psa.e_amount'));
    if (!$old || ($old['ap_status'] ?? 'none') !== 'ok' || (string)$old['ap_sig'] !== psa_sig($new)) throw new RuntimeException(t('psa.e_first'));
}
/** After a line is saved: send it for approval when it has an amount and is new, was rejected, or what was approved has changed. */
function psa_after_save(int $psId): void {
    if (!psa_has()) return; $ps = psa_row($psId); if (!$ps || $ps['status'] === 'cancelled') return;
    if ((float)($ps['amount'] ?? 0) <= 0) { if (in_array($ps['ap_status'], ['pm', 'acc'], true)) q("UPDATE production_subs SET ap_status = 'none', ap_sig = NULL WHERE id = ?", [$psId]); return; }
    $sig = psa_sig($ps); if ($ps['ap_status'] !== 'none' && $ps['ap_status'] !== 'rej' && (string)$ps['ap_sig'] === $sig) return;   // nothing that matters has changed
    if ($ps['ap_status'] === 'rej' && (string)$ps['ap_sig'] === $sig && empty($_POST['psa_again'])) return;                        // rejected and unchanged: stays rejected until changed or sent again
    $u = current_user(); $again = in_array($ps['ap_status'], ['acc', 'ok'], true);
    q("UPDATE production_subs SET ap_status = 'pm', ap_sig = ?, ap_sent_at = NOW(), ap_sent_name = ?, pm_by = NULL, pm_name = NULL, pm_at = NULL, acc_by = NULL, acc_name = NULL, acc_at = NULL, ap_note = NULL WHERE id = ?", [$sig, (string)($u['full_name'] ?? ''), $psId]);
    $ps = psa_row($psId); pd_log((int)$ps['order_id'], 'sub_update', t($again ? 'psa.log_again' : 'psa.log_sent') . ' · ' . psa_what($ps), $ps['unit_id'] ? (int)$ps['unit_id'] : null);
    if (psa_pm_can((int)$ps['pm_user_id']) && (int)$ps['pm_user_id'] === (int)($u['id'] ?? 0)) { psa_apply($ps, 'pm', true, ''); return; }   // the project manager who enters the line has thereby approved it: it goes on to Accounting
    psa_tell([(int)$ps['pm_user_id']], $ps, 'pm');
}
/** Records one decision and moves the line on. */
function psa_apply(array $ps, string $step, bool $ok, string $note): void {
    $u = current_user(); $id = (int)$ps['id']; $nm = (string)($u['full_name'] ?? ''); $uid = (int)($u['id'] ?? 0);
    if (!$ok) { $n = q("UPDATE production_subs SET ap_status = 'rej', ap_note = ?, " . ($step === 'pm' ? 'pm_by = ?, pm_name = ?, pm_at = NOW()' : 'acc_by = ?, acc_name = ?, acc_at = NOW()') . ' WHERE id = ? AND ap_status = ?', [mb_substr($note, 0, 500), $uid, $nm, $id, $step])->rowCount(); if (!$n) throw new RuntimeException(t('psa.e_state'));
        pd_log((int)$ps['order_id'], 'sub_update', t('psa.log_rej_' . $step) . ' · ' . psa_what($ps) . ' — ' . $note, $ps['unit_id'] ? (int)$ps['unit_id'] : null); psa_tell([(int)$ps['created_by'], (int)$ps['manager_user_id'], (int)$ps['pm_user_id']], psa_row($id) ?: $ps, 'rej', $note); return; }
    if ($step === 'pm') { $n = q("UPDATE production_subs SET ap_status = 'acc', pm_by = ?, pm_name = ?, pm_at = NOW(), ap_note = ? WHERE id = ? AND ap_status = 'pm'", [$uid, $nm, $note !== '' ? mb_substr($note, 0, 500) : null, $id])->rowCount(); if (!$n) throw new RuntimeException(t('psa.e_state'));
        pd_log((int)$ps['order_id'], 'sub_update', t('psa.log_pm') . ' · ' . psa_what($ps), $ps['unit_id'] ? (int)$ps['unit_id'] : null); psa_tell(function_exists('si_accounting_ids') ? si_accounting_ids() : [], psa_row($id) ?: $ps, 'acc'); return; }
    $n = q("UPDATE production_subs SET ap_status = 'ok', acc_by = ?, acc_name = ?, acc_at = NOW(), ap_note = ? WHERE id = ? AND ap_status = 'acc'", [$uid, $nm, $note !== '' ? mb_substr($note, 0, 500) : null, $id])->rowCount(); if (!$n) throw new RuntimeException(t('psa.e_state'));
    pd_log((int)$ps['order_id'], 'sub_update', t('psa.log_acc') . ' · ' . psa_what($ps), $ps['unit_id'] ? (int)$ps['unit_id'] : null); psa_tell([(int)$ps['created_by'], (int)$ps['manager_user_id'], (int)$ps['pm_user_id']], psa_row($id) ?: $ps, 'ok');
}
/** POST psa_decide: ps_id, decision approve|reject, note (needed to reject). The step is the one the line is waiting for; the account must be entitled to it. */
/** One decision (GAS-CP-R97-356): the same checks for the portal page and for the apps — the step must be mine, the line must not have changed since it was sent. */
function psa_decide(int $psId, bool $ok, string $note): array {
    if (!psa_has()) throw new RuntimeException(t('ps.need_db')); $ps = psa_row($psId); if (!$ps) throw new RuntimeException(t('err.notfound'));
    $step = psa_step_for($ps); if ($step === '') throw new RuntimeException(t(in_array($ps['ap_status'], ['pm', 'acc'], true) ? 'err.noaccess' : 'psa.e_state'));
    if ((string)$ps['ap_sig'] !== psa_sig($ps)) throw new RuntimeException(t('psa.e_changed'));
    $note = mb_substr(trim($note), 0, 500); if (!$ok && $note === '') throw new RuntimeException(t('psa.e_reason'));
    psa_apply($ps, $step, $ok, $note); return [$ps, $step, $ok];
}
function psa_decide_from_post(): array { return psa_decide((int)($_POST['ps_id'] ?? 0), ($_POST['decision'] ?? '') === 'approve', (string)($_POST['note'] ?? '')); }
/** The subcontract orders that wait for the decision of the signed-in account — for My approvals in the portal and in the app (GAS-CP-R97-356). */
function psa_waiting_mine(): array {
    if (!psa_has()) return []; $o = [];
    foreach (all(PS_SELECT . " WHERE ps.ap_status IN ('pm','acc') AND ps.status <> 'cancelled' ORDER BY ps.ap_sent_at LIMIT 600") as $ps) { $st = psa_step_for($ps); if ($st !== '') $o[] = $ps + ['my_step' => $st]; }
    return $o;
}
/** POST psa_send: the editor of the order sends a rejected or not yet sent line (again). */
function psa_send_from_post(): array {
    if (!psa_has()) throw new RuntimeException(t('ps.need_db')); $ps = psa_row((int)($_POST['ps_id'] ?? 0)); if (!$ps) throw new RuntimeException(t('err.notfound'));
    $o = pd_get((int)$ps['order_id']); if (!$o || !pd_can_edit($o)) throw new RuntimeException(t('err.noaccess'));
    if (!in_array($ps['ap_status'], ['none', 'rej'], true)) throw new RuntimeException(t('psa.e_state')); if ((float)($ps['amount'] ?? 0) <= 0) throw new RuntimeException(t('psa.e_amount'));
    $_POST['psa_again'] = 1; q("UPDATE production_subs SET ap_sig = NULL WHERE id = ?", [(int)$ps['id']]); psa_after_save((int)$ps['id']); return $ps;
}
function psa_handle_action(string $action): bool {
    if ($action !== 'psa_decide' && $action !== 'psa_send') return false; require_staff();
    $back = ($_POST['back'] ?? '') === 'payables' ? ['payables', ['tab' => 'subs'] + array_filter(['ap' => (string)($_POST['ap'] ?? '')]), '#subs'] : null;
    if ($action === 'psa_send') { $ps = psa_send_from_post(); flash('good', t('psa.sent')); redirect('production_order', ['id' => (int)$ps['order_id'], '_r' => uniqid()], '#subs'); }
    [$ps, $step, $ok] = psa_decide_from_post(); flash('good', t($ok ? ($step === 'pm' ? 'psa.done_pm' : 'psa.done_acc') : 'psa.done_rej'));
    if ($back) redirect($back[0], $back[1] + ['_r' => uniqid()], $back[2]); redirect('production_order', ['id' => (int)$ps['order_id'], '_r' => uniqid()], '#subs');
    return true;
}
/** The approval cell of a line: the state, who and when, and the buttons for the account that must decide. $back = '' (order page) | 'payables'. */
function psa_cell(array $ps, string $backUrl, string $back = '', bool $canEdit = false): string {
    $st = (string)($ps['ap_status'] ?? 'none'); $h = psa_pill($st); $d = fn($v) => $v ? fmt_date((string)$v) : '';
    if ($st === 'pm') $h .= '<br><span class="hint">' . e(t('psa.w_sent', ['n' => (string)$ps['ap_sent_name'], 'd' => $d($ps['ap_sent_at'])])) . '</span>';
    if (in_array($st, ['acc', 'ok'], true) && $ps['pm_name']) $h .= '<br><span class="hint">' . e(t('psa.w_pm', ['n' => (string)$ps['pm_name'], 'd' => $d($ps['pm_at'])])) . '</span>';
    if ($st === 'ok' && $ps['acc_name']) $h .= '<br><span class="hint">' . e(t('psa.w_acc', ['n' => (string)$ps['acc_name'], 'd' => $d($ps['acc_at'])])) . '</span>';
    if ($st === 'rej') $h .= '<br><span class="hint">' . e(trim((string)($ps['acc_at'] ? $ps['acc_name'] : $ps['pm_name']) . ' · ' . (string)$ps['ap_note'])) . '</span>';
    if (in_array($st, ['pm', 'acc', 'ok'], true) && (string)$ps['ap_sig'] !== psa_sig($ps)) $h .= '<br>' . pill('bad', t('psa.changed'));
    $step = psa_step_for($ps); $hid = csrf_field() . '<input type="hidden" name="ps_id" value="' . (int)$ps['id'] . '">' . ($back !== '' ? '<input type="hidden" name="back" value="' . e($back) . '"><input type="hidden" name="ap" value="' . e((string)($_GET['ap'] ?? '')) . '">' : '');
    if ($step !== '') $h .= '<form method="post" action="' . e($backUrl) . '" data-lock style="margin-top:6px;display:flex;gap:4px;flex-wrap:wrap;align-items:center;">' . $hid . '<input type="hidden" name="action" value="psa_decide"><input name="note" maxlength="500" placeholder="' . tt('psa.note_ph') . '" style="max-width:170px;padding:4px 8px;font-size:12px;"><button class="btn btn--gold btn--sm" type="submit" name="decision" value="approve">✔ ' . tt($step === 'pm' ? 'psa.b_pm' : 'psa.b_acc') . '</button><button class="btn btn--ghost btn--sm" type="submit" name="decision" value="reject">✖ ' . tt('psa.b_rej') . '</button></form>';
    elseif ($canEdit && in_array($st, ['none', 'rej'], true) && (float)($ps['amount'] ?? 0) > 0 && $ps['status'] !== 'cancelled') $h .= '<form method="post" action="' . e($backUrl) . '" data-lock style="margin-top:6px;">' . $hid . '<input type="hidden" name="action" value="psa_send"><button class="btn btn--ghost btn--sm" type="submit">➤ ' . tt($st === 'rej' ? 'psa.b_again' : 'psa.b_send') . '</button></form>';
    return $h;
}
/** Payables › Subcontracting. $f: ap (wait = both steps · pm · acc · ok · rej · none · all), q. Every project — the list is for Accounting. */
function psa_list(array $f = []): array {
    if (!psa_list_can()) return []; $w = ["ps.status <> 'cancelled'"]; $a = []; $ap = (string)($f['ap'] ?? 'wait');
    if ($ap === 'wait') $w[] = "ps.ap_status IN ('pm','acc')"; elseif (in_array($ap, PSA_STATES, true)) { $w[] = 'ps.ap_status = ?'; $a[] = $ap; }
    $q = trim((string)($f['q'] ?? '')); if ($q !== '') { $w[] = '(ps.scope LIKE ? OR ps.supplier LIKE ? OR ps.po_no LIKE ? OR o.po_no LIKE ? OR p.project_code LIKE ?)'; $l = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%'; array_push($a, $l, $l, $l, $l, $l); }
    return all(PS_SELECT . ' WHERE ' . implode(' AND ', $w) . " ORDER BY FIELD(ps.ap_status, 'acc', 'pm', 'rej', 'none', 'ok'), ps.id DESC LIMIT 3000", $a);
}
/** Lines and amounts per approval state (cancelled lines left out): ['pm' => ['n' => 2, 'amt' => ['EUR' => 100.0]], …]. */
function psa_counts(): array {
    $c = []; foreach (PSA_STATES as $s) $c[$s] = ['n' => 0, 'amt' => []]; if (!psa_list_can()) return $c;
    foreach (all("SELECT ap_status, currency, COUNT(*) n, SUM(COALESCE(amount, 0)) s FROM production_subs ps JOIN production_orders o ON o.id = ps.order_id WHERE ps.status <> 'cancelled' GROUP BY ap_status, currency") as $r) { $s = in_array($r['ap_status'], PSA_STATES, true) ? $r['ap_status'] : 'none'; $c[$s]['n'] += (int)$r['n']; if ((float)$r['s'] != 0.0) $c[$s]['amt'][(string)$r['currency']] = ($c[$s]['amt'][(string)$r['currency']] ?? 0.0) + (float)$r['s']; }
    return $c;
}
function psa_money(array $byCur): string { $o = []; foreach ($byCur as $c => $v) $o[] = number_format((float)$v, 2, ',', '.') . ' ' . $c; return $o ? implode(' · ', $o) : '—'; }
