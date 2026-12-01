<?php
/**
 * Personal reminders (GAS-CP-R97-310, key r9al).
 * Every member of staff keeps his own reminders: a short text and a time (a timer in minutes or a clock time), at most REM_MAX_DAY a day.
 * When the time comes the portal shows a pop-up (assets/reminders.js) with «OK» and «Snooze», and the same notice goes to the notifications and,
 * through them, to the phone of that person (rem_tick() in the clock job). Nobody else sees a reminder — not HR, not an administrator.
 */
const REM_MAX_DAY = 16;
const REM_TEXT = 160;
const REM_SNOOZE = [5, 10, 30, 60];        // minutes offered
const REM_MAX_AHEAD = 31;                  // days
const REM_MAX_SNOOZES = 30;

function rem_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW TABLES LIKE 'rem_items'"); } catch (Throwable $e) { $h = false; } } return $h; }
function rem_can(): bool { return rem_has() && function_exists('is_staff') && is_staff() && (int)(current_user()['id'] ?? 0) > 0; }
function rem_uid(): int { if (!rem_can()) throw new RuntimeException(t('err.noaccess')); return (int) current_user()['id']; }
function rem_tz(): DateTimeZone { static $z = null; return $z ??= new DateTimeZone('Europe/Athens'); }
function rem_day(int $ts): string { return (new DateTime('@' . $ts))->setTimezone(rem_tz())->format('Y-m-d'); }
function rem_text($v): string { return mb_substr(trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$v))), 0, REM_TEXT); }

/** When a new reminder rings. $in: due_ts (Unix time, sent by the apps and by the page script) · or minutes (1 … 1440) · or at «HH:MM» with an optional date «YYYY-MM-DD», read in the zone of the browser (tz_off: minutes west of UTC, as JavaScript gives it) or else in the company zone. */
function rem_due(array $in): int {
    $now = time(); $ts = 0;
    if ((int)($in['due_ts'] ?? 0) > 0) $ts = (int)$in['due_ts'];
    elseif ((int)($in['minutes'] ?? 0) > 0) { $m = (int)$in['minutes']; if ($m < 1 || $m > 1440) throw new RuntimeException(t('rem.e_minutes')); $ts = $now + $m * 60; }
    elseif (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim((string)($in['at'] ?? '')), $m)) {
        $off = isset($in['tz_off']) && is_numeric($in['tz_off']) && abs((int)$in['tz_off']) <= 840 ? (int)$in['tz_off'] : null;
        $tz = $off !== null ? new DateTimeZone(sprintf('%s%02d:%02d', $off <= 0 ? '+' : '-', intdiv(abs($off), 60), abs($off) % 60)) : rem_tz();
        $d = trim((string)($in['date'] ?? '')); $hasDate = (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && checkdate((int)substr($d, 5, 2), (int)substr($d, 8, 2), (int)substr($d, 0, 4));
        $dt = new DateTime(($hasDate ? $d : (new DateTime('now', $tz))->format('Y-m-d')) . ' ' . sprintf('%02d:%02d:00', (int)$m[1], (int)$m[2]), $tz); $ts = $dt->getTimestamp();
        if (!$hasDate && $ts <= $now) $ts += 86400;   // a time that has passed today means tomorrow
    } else throw new RuntimeException(t('rem.e_when'));
    if ($ts < $now - 60) throw new RuntimeException(t('rem.e_past')); if ($ts > $now + REM_MAX_AHEAD * 86400) throw new RuntimeException(t('rem.e_far', ['n' => REM_MAX_AHEAD]));
    return max($ts, $now + 5);
}
function rem_add(int $uid, string $text, int $ts): int {
    if (!rem_has() || $uid <= 0) throw new RuntimeException(t('err.noaccess')); $text = rem_text($text); if ($text === '') throw new RuntimeException(t('rem.e_text'));
    $day = rem_day($ts); if ((int) scalar('SELECT COUNT(*) FROM rem_items WHERE user_id = ? AND day = ?', [$uid, $day]) >= REM_MAX_DAY) throw new RuntimeException(t('rem.e_max', ['n' => REM_MAX_DAY]));
    q('INSERT INTO rem_items (user_id, body, due_ts, day) VALUES (?,?,?,?)', [$uid, $text, $ts, $day]); return (int) db()->lastInsertId();
}
function rem_get(int $uid, int $id): array { $r = rem_has() ? one('SELECT * FROM rem_items WHERE id = ? AND user_id = ?', [$id, $uid]) : null; if (!$r) throw new RuntimeException(t('err.notfound')); return $r; }
function rem_done(int $uid, int $id): void { rem_get($uid, $id); q("UPDATE rem_items SET state = 'done', done_at = NOW() WHERE id = ? AND user_id = ?", [$id, $uid]); rem_nf_read($uid, $id); }
function rem_snooze(int $uid, int $id, int $min): int {
    $r = rem_get($uid, $id); if ($r['state'] !== 'open') throw new RuntimeException(t('err.notfound')); if (!in_array($min, REM_SNOOZE, true)) $min = REM_SNOOZE[1]; if ((int)$r['snoozes'] >= REM_MAX_SNOOZES) throw new RuntimeException(t('rem.e_snoozes'));
    $ts = time() + $min * 60; q('UPDATE rem_items SET due_ts = ?, pushed_ts = NULL, snoozes = snoozes + 1 WHERE id = ? AND user_id = ?', [$ts, $id, $uid]); rem_nf_read($uid, $id); return $ts;
}
function rem_delete(int $uid, int $id): void { rem_get($uid, $id); q('DELETE FROM rem_items WHERE id = ? AND user_id = ?', [$id, $uid]); rem_nf_read($uid, $id); }
/** The notice of a reminder that was answered is no longer unread. */
function rem_nf_read(int $uid, int $id): void { try { q("UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL AND ref_key LIKE ?", [$uid, 'rem:' . $id . ':%']); } catch (Throwable $e) {} }
/** The open reminders of a person (soonest first) and those answered today. */
function rem_list(int $uid): array {
    if (!rem_has() || $uid <= 0) return ['open' => [], 'done' => []];
    return ['open' => all("SELECT id, body, due_ts, snoozes FROM rem_items WHERE user_id = ? AND state = 'open' ORDER BY due_ts, id LIMIT 200", [$uid]),
            'done' => all("SELECT id, body, due_ts, done_at FROM rem_items WHERE user_id = ? AND state = 'done' AND done_at >= CURDATE() ORDER BY done_at DESC LIMIT 40", [$uid])];
}
/** For the page script and the apps: the server clock and the open reminders. */
function rem_state(int $uid): array {
    $o = ['now' => time(), 'max' => REM_MAX_DAY, 'snooze' => REM_SNOOZE, 'today' => 0, 'items' => []]; if (!rem_has() || $uid <= 0) return $o;
    foreach (rem_list($uid)['open'] as $r) $o['items'][] = ['id' => (int)$r['id'], 'text' => (string)$r['body'], 'due' => (int)$r['due_ts']];
    $o['today'] = (int) scalar('SELECT COUNT(*) FROM rem_items WHERE user_id = ? AND day = ?', [$uid, rem_day(time())]); return $o;
}
/** The clock job: every reminder whose time has come is written once as a notification of its owner — the bell of the portal and, through it, the phone. A reminder left unanswered for two days is closed. */
function rem_tick(): int {
    if (!rem_has()) return 0; $now = time(); $n = 0;
    foreach (all("SELECT r.id, r.user_id, r.body, r.due_ts FROM rem_items r JOIN customer_users u ON u.id = r.user_id AND u.is_active = 1 WHERE r.state = 'open' AND r.pushed_ts IS NULL AND r.due_ts <= ? ORDER BY r.due_ts LIMIT 300", [$now]) as $r) {
        if (!q('UPDATE rem_items SET pushed_ts = ? WHERE id = ? AND pushed_ts IS NULL', [$now, (int)$r['id']])->rowCount()) continue;   // another round took it
        if ((int)$r['due_ts'] < $now - 6 * 3600) continue;                                                                          // long overdue: the page still shows it, the phone is left alone
        try { $uid = (int)$r['user_id']; $lg = (string)(scalar('SELECT locale FROM customer_users WHERE id = ?', [$uid]) ?: 'en'); $title = function_exists('t_in') ? t_in('rem.nf_title', $lg) : t('rem.nf_title');
            if (function_exists('nf_push')) nf_push([$uid], 'rem', 'rem:' . (int)$r['id'] . ':' . (int)$r['due_ts'], '⏰ ' . $title, (string)$r['body'], url('reminders'), null, null); $n++; } catch (Throwable $e) { error_log('[rem] ' . $e->getMessage()); }
    }
    try { q("UPDATE rem_items SET state = 'done', done_at = NOW() WHERE state = 'open' AND due_ts < ?", [$now - 2 * 86400]); if (random_int(1, 40) === 1) q("DELETE FROM rem_items WHERE state = 'done' AND done_at < NOW() - INTERVAL 30 DAY"); } catch (Throwable $e) {}
    return $n;
}
/** The button of the top bar and the data and script of the page. */
function rem_head_html(): string {
    if (!rem_can()) return ''; $n = 0; try { $n = (int) scalar("SELECT COUNT(*) FROM rem_items WHERE user_id = ? AND state = 'open'", [(int) current_user()['id']]); } catch (Throwable $e) {}
    return '<a class="wlbtn rembtn" id="rem-btn" href="' . url('reminders') . '" title="' . e(t('rem.title')) . '" aria-label="' . e(t('rem.title')) . '"><span aria-hidden="true">⏰</span><b id="rem-badge"' . ($n ? '' : ' hidden') . '>' . $n . '</b></a>';
}
function rem_foot_html(): string {
    if (!rem_can()) return ''; $T = []; foreach (['pop_t', 'ok', 'snooze_n', 'snooze_h', 'late'] as $k) $T[$k] = t('rem.' . $k);
    $d = ['s' => rem_state((int) current_user()['id']), 't' => $T, 'csrf' => csrf_token(), 'post' => url('reminders'), 'urlState' => url('rem_state')]; $root = dirname(__DIR__, 2);
    return '<script type="application/json" id="rem-data">' . json_encode($d, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . '</script>'
         . (function_exists('wl_can') && wl_can() ? '' : '<link rel="stylesheet" href="../assets/wellness.css?v=' . (@filemtime($root . '/assets/wellness.css') ?: 1) . '">')
         . '<script nonce="' . csp_nonce() . '" src="../assets/reminders.js?v=' . (@filemtime($root . '/assets/reminders.js') ?: 1) . '" defer></script>';
}
function rem_handle_action(string $action): bool {
    if (!in_array($action, ['rem_add', 'rem_done', 'rem_snooze', 'rem_delete'], true)) return false; require_login();
    $ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
    $json = function (array $o, int $code = 200) { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($o); exit; };
    try { $uid = rem_uid(); $id = (int)($_POST['id'] ?? 0);
        if ($action === 'rem_add')    { rem_add($uid, (string)($_POST['body'] ?? ''), rem_due($_POST)); $msg = t('rem.added'); }
        if ($action === 'rem_done')   { rem_done($uid, $id); $msg = t('rem.done'); }
        if ($action === 'rem_snooze') { rem_snooze($uid, $id, (int)($_POST['min'] ?? 10)); $msg = t('rem.snoozed'); }
        if ($action === 'rem_delete') { rem_delete($uid, $id); $msg = t('rem.deleted'); }
        if ($ajax) $json(['ok' => true, 'state' => rem_state($uid)]); flash('good', $msg); redirect('reminders', ['_r' => uniqid()]);
    } catch (RuntimeException $e) { if ($ajax) $json(['ok' => false, 'error' => $e->getMessage()], 400); flash('bad', $e->getMessage()); redirect('reminders', ['_r' => uniqid()]); }
    return true;
}
