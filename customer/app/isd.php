<?php
/**
 * IT & Cybersecurity — an ISO 27001 incident sent to users or to departments; the people answer within the incident.
 * GAS-CP-R97-325.
 *
 * The ISMS team sends an incident from its record to chosen accounts and / or to whole disciplines (every active staff
 * account of the discipline), with a message. Each person receives a notification and opens the incident on the page
 * «Incidents sent to me» (?p=isms_inc): the facts needed to act — not the analysis of the team — and one conversation
 * per incident, where the person answers and the team answers back. Every message stays on the incident.
 */

function isd_has(): bool { static $h = null; if ($h === null) { try { $h = function_exists('ism_has') && ism_has() && (bool) scalar("SHOW TABLES LIKE 'ism_inc_sends'"); } catch (Throwable $e) { $h = false; } } return $h; }
function isd_me(): int { return (int)(current_user()['id'] ?? 0); }
/** The incident, or null when the record is not an incident. */
function isd_rec(int $rid): ?array { if (!isd_has() || !$rid) return null; $r = one("SELECT * FROM ism_records WHERE id = ? AND reg = 'incident'", [$rid]); return $r ?: null; }
function isd_open(array $r): bool { return (string)$r['status'] !== 'closed'; }
function isd_is_recipient(int $rid, ?int $uid = null): bool { $uid = $uid ?? isd_me(); return isd_has() && $uid && (bool) scalar('SELECT 1 FROM ism_inc_sends WHERE record_id = ? AND user_id = ?', [$rid, $uid]); }
/** Active staff accounts with their discipline (for the pickers). */
function isd_staff(): array { $r = all("SELECT cu.id, cu.full_name, cu.discipline_id, d.name AS discipline FROM customer_users cu LEFT JOIN disciplines d ON d.id = cu.discipline_id WHERE cu.is_active = 1 AND cu.role <> 'customer' ORDER BY cu.full_name"); return function_exists('hr_here') ? hr_here($r) : $r; }
/** Disciplines that have at least one active staff account. */
function isd_discs(): array { $n = []; foreach (isd_staff() as $s) if ((int)$s['discipline_id']) $n[(int)$s['discipline_id']] = ['id' => (int)$s['discipline_id'], 'name' => (string)$s['discipline'], 'n' => ($n[(int)$s['discipline_id']]['n'] ?? 0) + 1]; uasort($n, fn($a, $b) => strcasecmp($a['name'], $b['name'])); return array_values($n); }
function isd_sends(int $rid): array { return isd_has() ? all('SELECT s.*, cu.full_name, d.name AS discipline FROM ism_inc_sends s JOIN customer_users cu ON cu.id = s.user_id LEFT JOIN disciplines d ON d.id = s.discipline_id WHERE s.record_id = ? ORDER BY cu.full_name', [$rid]) : []; }
function isd_thread(int $rid): array { return isd_has() ? all('SELECT * FROM ism_inc_msgs WHERE record_id = ? ORDER BY id', [$rid]) : []; }
function isd_team_ids(): array { return array_values(array_unique(array_merge(function_exists('ism_team') ? ism_team() : [], array_map('intval', array_column(all("SELECT id FROM customer_users WHERE is_active = 1 AND role = 'admin' LIMIT 5"), 'id'))))); }

/** The ISMS team sends the incident: users[] and / or discs[] and a message. Returns the number of people newly added. */
function isd_send_from_post(): int {
    if (!isd_has() || !ism_can()) throw new RuntimeException(t('err.noaccess'));
    $rid = (int)($_POST['id'] ?? 0); $r = isd_rec($rid); if (!$r) throw new RuntimeException(t('err.notfound'));
    if (!isd_open($r)) throw new RuntimeException(t('isd.e_closed'));
    $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 4000); if ($note === '') throw new RuntimeException(t('isd.e_note'));
    $staff = []; foreach (isd_staff() as $s) $staff[(int)$s['id']] = $s;
    $to = []; $names = [];
    foreach (array_unique(array_map('intval', (array)($_POST['discs'] ?? []))) as $d) { $dn = ''; foreach ($staff as $s) if ($d && (int)$s['discipline_id'] === $d) { $to[(int)$s['id']] = $d; $dn = (string)$s['discipline']; } if ($dn !== '') $names[] = $dn; }
    foreach (array_unique(array_map('intval', (array)($_POST['users'] ?? []))) as $u) if (isset($staff[$u])) { if (!isset($to[$u])) $to[$u] = 0; $names[] = (string)$staff[$u]['full_name']; }
    $me = current_user(); unset($to[(int)$me['id']]);
    if (!$to) throw new RuntimeException(t('isd.e_nobody'));
    $new = 0; $have = array_map('intval', array_column(isd_sends($rid), 'user_id'));
    foreach ($to as $u => $d) { if (in_array($u, $have, true)) { q('UPDATE ism_inc_sends SET read_at = NULL WHERE record_id = ? AND user_id = ?', [$rid, $u]); continue; } q('INSERT INTO ism_inc_sends (record_id, user_id, discipline_id, sent_by, sent_name) VALUES (?,?,?,?,?)', [$rid, $u, $d ?: null, (int)$me['id'], mb_substr((string)$me['full_name'], 0, 120)]); $new++; }
    $toText = mb_substr(implode(', ', array_unique($names)), 0, 600);
    q("INSERT INTO ism_inc_msgs (record_id, user_id, user_name, kind, to_text, body) VALUES (?,?,?, 'send', ?, ?)", [$rid, (int)$me['id'], mb_substr((string)$me['full_name'], 0, 120), $toText, $note]); $mid = (int) db()->lastInsertId();
    if (function_exists('ism_event')) ism_event($rid, 'sent', $toText);
    if (function_exists('nf_push')) { try { nf_push(array_keys($to), 'ism:incsend', 'isminc:' . $rid . ':' . $mid, t('isd.nf_sent', ['c' => (string)$r['code'], 't' => mb_substr((string)$r['title'], 0, 90)]), $note, url('isms_inc', ['id' => $rid]), (int)$me['id'], (string)$me['full_name']); } catch (Throwable $e) {} }
    return $new;
}

/** An answer within the incident: by a person it was sent to, or by the ISMS team. */
function isd_reply_from_post(): int {
    if (!isd_has() || !is_staff()) throw new RuntimeException(t('err.noaccess'));
    $rid = (int)($_POST['id'] ?? 0); $r = isd_rec($rid); if (!$r) throw new RuntimeException(t('err.notfound'));
    $team = function_exists('ism_can') && ism_can(); $rec = isd_is_recipient($rid);
    if (!$team && !$rec) throw new RuntimeException(t('err.noaccess'));
    if (!isd_open($r)) throw new RuntimeException(t('isd.e_closed'));
    $body = mb_substr(trim((string)($_POST['body'] ?? '')), 0, 4000); if ($body === '') throw new RuntimeException(t('isd.e_body'));
    $me = current_user();
    q("INSERT INTO ism_inc_msgs (record_id, user_id, user_name, kind, body) VALUES (?,?,?, 'reply', ?)", [$rid, (int)$me['id'], mb_substr((string)$me['full_name'], 0, 120), $body]); $mid = (int) db()->lastInsertId();
    $sent = isd_sends($rid);
    if ($team && !$rec) { $to = array_map('intval', array_column($sent, 'user_id')); q('UPDATE ism_inc_sends SET read_at = NULL WHERE record_id = ?', [$rid]); }   // the team answers: every person of the incident is told
    else { $to = array_merge(isd_team_ids(), array_map('intval', array_column($sent, 'sent_by'))); if (function_exists('ism_event')) ism_event($rid, 'reply', mb_substr($body, 0, 200)); }   // a person answers: the team and whoever sent it
    $to = array_values(array_diff(array_unique(array_filter($to)), [(int)$me['id']]));
    if ($to && function_exists('nf_push')) { try { nf_push($to, 'ism:increply', 'isminc:' . $rid . ':' . $mid, t('isd.nf_reply', ['c' => (string)$r['code'], 'u' => (string)$me['full_name']]), $body, url('isms_inc', ['id' => $rid]), (int)$me['id'], (string)$me['full_name']); } catch (Throwable $e) {} }
    return $mid;
}
function isd_mark_read(int $rid): void { try { q('UPDATE ism_inc_sends SET read_at = NOW() WHERE record_id = ? AND user_id = ? AND read_at IS NULL', [$rid, isd_me()]); } catch (Throwable $e) {} }

/** Incidents sent to the signed-in person. $f: st = open | closed | all, q = text. */
function isd_mine(array $f = []): array {
    if (!isd_has() || !isd_me()) return []; $w = ['s.user_id = ?']; $a = [isd_me()];
    $st = (string)($f['st'] ?? 'open'); if ($st === 'open') $w[] = "r.status <> 'closed'"; elseif ($st === 'closed') $w[] = "r.status = 'closed'";
    if (($qq = trim((string)($f['q'] ?? ''))) !== '') { $w[] = '(r.code LIKE ? OR r.title LIKE ?)'; $l = '%' . $qq . '%'; array_push($a, $l, $l); }
    return all('SELECT r.id, r.code, r.title, r.status, r.data, s.sent_at, s.sent_name, s.read_at, (SELECT COUNT(*) FROM ism_inc_msgs m WHERE m.record_id = r.id) AS msgs, (SELECT MAX(m.created_at) FROM ism_inc_msgs m WHERE m.record_id = r.id) AS last_at FROM ism_inc_sends s JOIN ism_records r ON r.id = s.record_id WHERE ' . implode(' AND ', $w) . ' ORDER BY (s.read_at IS NULL) DESC, last_at DESC LIMIT 1000', $a);
}
/** For the menu: incidents sent to me that I have not opened since the last message. */
function isd_my_unread(): int { static $n = null; if ($n === null) { try { $n = isd_has() && isd_me() ? (int) scalar("SELECT COUNT(*) FROM ism_inc_sends s JOIN ism_records r ON r.id = s.record_id WHERE s.user_id = ? AND s.read_at IS NULL AND r.status <> 'closed'", [isd_me()]) : 0; } catch (Throwable $e) { $n = 0; } } return $n; }

function isd_handle_action(string $action): bool {
    if (!str_starts_with($action, 'isd_')) return false;
    if (!isd_has() || !is_staff()) throw new RuntimeException(t('err.noaccess'));
    $rid = (int)($_POST['id'] ?? 0); $team = function_exists('ism_can') && ism_can();
    if ($action === 'isd_send') { $n = isd_send_from_post(); flash('good', t('isd.sent_ok', ['n' => $n])); redirect('isms_rec', ['id' => $rid, '_r' => uniqid()], '#isd'); }
    if ($action === 'isd_reply') { isd_reply_from_post(); flash('good', t('isd.reply_ok')); if ($team && !isd_is_recipient($rid)) redirect('isms_rec', ['id' => $rid, '_r' => uniqid()], '#isd'); redirect('isms_inc', ['id' => $rid, '_r' => uniqid()], '#isd'); }
    throw new RuntimeException(t('err.noaccess'));
}

/* ------------------------------------------------------------------ several owners of an incident */
function isd_owners_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW COLUMNS FROM ism_records LIKE 'owners'"); } catch (Throwable $e) { $h = false; } } return $h; }
/** The further owners of a record (ids), without the first owner. */
function isd_owner_ids(array $r): array { return array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($r['owners'] ?? ''))), fn($x) => $x > 0 && $x !== (int)($r['owner_user_id'] ?? 0)))); }
/** Every owner of a record: the first owner and the further ones. */
function isd_all_owner_ids(array $r): array { return array_values(array_unique(array_filter(array_merge([(int)($r['owner_user_id'] ?? 0)], isd_owner_ids($r))))); }
/** After a save of an incident: store the further owners (owners2[]), show every name in the owner column, and give
 *  an owner who is not of the ISMS team the incident under «Incidents sent to me», so that he can read and answer. */
function isd_owners_from_post(int $rid): void {
    if (!isd_owners_has() || !array_key_exists('owners2_sent', $_POST)) return; $r = isd_rec($rid); if (!$r) return;
    $ok = []; foreach (isd_staff() as $s) $ok[(int)$s['id']] = (string)$s['full_name'];
    $main = (int)$r['owner_user_id']; $ids = array_values(array_filter(array_unique(array_map('intval', (array)($_POST['owners2'] ?? []))), fn($x) => isset($ok[$x]) && $x !== $main));
    if (!$main && $ids) { $main = array_shift($ids); }   // no first owner chosen: the first of the list becomes it
    $ids = array_slice($ids, 0, 20); $was = isd_all_owner_ids($r);
    $names = array_values(array_filter(array_map(fn($x) => $ok[$x] ?? (string) scalar('SELECT full_name FROM customer_users WHERE id = ?', [$x]), array_merge($main ? [$main] : [], $ids))));
    q('UPDATE ism_records SET owner_user_id = ?, owner_name = ?, owners = ? WHERE id = ?', [$main ?: null, mb_substr(implode(', ', $names), 0, 120) ?: null, $ids ? ',' . implode(',', $ids) . ',' : null, $rid]);
    $now = array_merge($main ? [$main] : [], $ids); $new = array_values(array_diff($now, $was, [isd_me()]));
    if (array_diff($now, $was) || array_diff($was, $now)) { if (function_exists('ism_event')) ism_event($rid, 'owners', mb_substr(implode(', ', $names), 0, 300)); }
    if (!$new || !isd_has()) return; $me = current_user(); $have = array_map('intval', array_column(isd_sends($rid), 'user_id'));
    foreach ($new as $u) if (!in_array($u, $have, true)) q('INSERT INTO ism_inc_sends (record_id, user_id, discipline_id, sent_by, sent_name) VALUES (?,?,NULL,?,?)', [$rid, $u, (int)$me['id'], mb_substr((string)$me['full_name'], 0, 120)]);
    if (function_exists('nf_push')) { try { nf_push($new, 'ism:incowner', 'isminc:' . $rid . ':own:' . implode('-', $new), t('isd.nf_owner', ['c' => (string)$r['code'], 't' => mb_substr((string)$r['title'], 0, 90)]), null, url('isms_inc', ['id' => $rid]), (int)$me['id'], (string)$me['full_name']); } catch (Throwable $e) {} }
}
