<?php
/** In / Out (GAS-CP-R97-182, v1.214.0) — attendance punches of the staff.
 *  A punch = In or Out with the time, the position of the phone (latitude, longitude, accuracy) and the nearest known site.
 *  Punches inside a known site and inside the person's working time (work calendar, Settings › Calendars) are accepted
 *  automatically; the others wait for HR, management, the person's manager or a project manager. Overtime of a day is
 *  accepted or rejected separately and is shown beside the timesheet and the service reports of that day.
 *  The portal itself registers In / Out only from the network addresses of a site. Statistics: HR, CEO, General Manager. */
declare(strict_types=1);

const IO_FLAGS = ['outside', 'late', 'early', 'weakgps', 'nogps', 'noin', 'double', 'offday', 'remote', 'farhome'];   // remote (R97-391): the day is approved remote work — a mark, never an exception
const IO_EXC   = ['outside', 'late', 'early', 'weakgps', 'nogps', 'noin', 'double', 'farhome'];   // flags that make a punch wait for a decision (offday is overtime, decided there)

function io_has(): bool { static $v = null; if ($v === null) { try { $v = (bool) one("SHOW TABLES LIKE 'io_entries'"); } catch (Throwable $e) { $v = false; } } return $v; }
function io_set(string $k, int $def): int { $v = function_exists('cp_setting') ? (string)(cp_setting($k, '') ?? '') : ''; return $v !== '' && is_numeric($v) ? max(0, (int)$v) : $def; }
function io_tol(): int { return io_set('io_tolerance_min', 10); }      // minutes after the start / before the end that are still on time
function io_weak(): int { return io_set('io_weak_gps_m', 150); }       // a fix less accurate than this is flagged
function io_ot_min(): int { return io_set('io_ot_min', 30); }          // overtime below this is not raised
function io_diff_min(): int { return io_set('io_diff_min', 30); }      // difference to timesheet / service report that is shown as a mismatch

/** Everyone who may decide on punches and overtime: HR and management for all, a manager for his people, a project manager for all field punches. */
function io_can_all(): bool { return is_staff() && ((function_exists('hr_can') && hr_can()) || (function_exists('mgmt_can') && mgmt_can()) || is_cp_admin() || (function_exists('pm_is_pm') && pm_is_pm()) || (function_exists('pjd_is') && pjd_is())); }
function io_can_decide(int $uid): bool {
    if (!is_staff()) return false; if (io_can_all()) return true;
    $me = (int)(current_user()['id'] ?? 0); if ($me === $uid) return false;
    $p = function_exists('hr_person_of_user') ? hr_person_of_user($uid) : null;
    return $p && function_exists('hr_manager_of') && hr_manager_of($p) === $me;
}
function io_team_ids(): ?array {   // null = everyone
    if (io_can_all()) return null; $me = (int)(current_user()['id'] ?? 0); $ids = [];
    if (function_exists('hr_people')) foreach (hr_people(true) as $p) if (!empty($p['user_id']) && function_exists('hr_manager_of') && hr_manager_of($p) === $me) $ids[] = (int)$p['user_id'];
    return $ids;
}
/** Statistics are for HR, the CEO and the General Manager only. */
function io_stats_can(): bool { return is_staff() && ((function_exists('hr_can') && hr_can()) || (function_exists('mgmt_can') && mgmt_can())); }
function io_sites_can(): bool { return is_staff() && ((function_exists('hr_can') && hr_can()) || (function_exists('mgmt_can') && mgmt_can()) || is_cp_admin()); }

function io_staff(): array { static $c = null; if ($c === null) { $demo = ''; try { if (scalar("SHOW COLUMNS FROM customer_users LIKE 'is_demo'")) $demo = ' AND is_demo = 0'; } catch (Throwable $e) {} $c = []; foreach (all("SELECT id, full_name FROM customer_users WHERE role IN ('staff','admin') AND is_active = 1$demo ORDER BY full_name") as $r) $c[(int)$r['id']] = (string)$r['full_name']; } return $c; }
function io_sites(bool $activeOnly = true): array { return io_has() ? all('SELECT * FROM io_sites' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY name') : []; }
function io_dist(float $la1, float $lo1, float $la2, float $lo2): int { $r = 6371000; $a = sin(deg2rad($la2 - $la1) / 2) ** 2 + cos(deg2rad($la1)) * cos(deg2rad($la2)) * sin(deg2rad($lo2 - $lo1) / 2) ** 2; return (int) round(2 * $r * asin(min(1, sqrt($a)))); }
function io_nearest(?float $lat, ?float $lng): ?array {
    if ($lat === null || $lng === null) return null; $best = null;
    foreach (io_sites() as $s) { $d = io_dist($lat, $lng, (float)$s['lat'], (float)$s['lng']); if ($best === null || $d < $best['dist']) $best = ['site' => $s, 'dist' => $d]; }
    return $best;
}
function io_map_url(?string $lat, ?string $lng): string { return $lat === null || $lng === null || $lat === '' ? '' : 'https://www.google.com/maps?q=' . rawurlencode(rtrim(rtrim(number_format((float)$lat, 6, '.', ''), '0'), '.') . ',' . rtrim(rtrim(number_format((float)$lng, 6, '.', ''), '0'), '.')); }

/** The address the request really comes from. Behind the Sucuri firewall the visitor's address is in X-Sucuri-ClientIP. */
function io_client_ip(): string { foreach (['HTTP_X_SUCURI_CLIENTIP', 'HTTP_CF_CONNECTING_IP'] as $h) { $v = trim((string)($_SERVER[$h] ?? '')); if ($v !== '' && filter_var($v, FILTER_VALIDATE_IP)) return $v; } $v = trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? ''))[0]); return filter_var($v, FILTER_VALIDATE_IP) ? $v : ''; }
/** The site whose registered network addresses contain this address (exact, or a prefix written with a trailing *). */
function io_site_of_ip(string $ip): ?array {
    if ($ip === '') return null;
    foreach (io_sites() as $s) foreach (array_filter(array_map('trim', explode(',', (string)$s['ips']))) as $pat) {
        if ($pat === $ip) return $s;
        if (str_ends_with($pat, '*') && strlen($pat) > 4 && str_starts_with($ip, substr($pat, 0, -1))) return $s;
    }
    return null;
}

/* ---- acceptance of the notice (R97-183): asked once, the first time a person uses In / Out; a new version of the notice asks again ---- */
const IO_CONSENT_VER = '1';
function io_consent_has_table(): bool { static $v = null; if ($v === null) { try { $v = (bool) one("SHOW TABLES LIKE 'io_consents'"); } catch (Throwable $e) { $v = false; } } return $v; }
function io_consent(int $uid): ?array { return io_consent_has_table() ? one('SELECT * FROM io_consents WHERE user_id = ? AND version = ?', [$uid, IO_CONSENT_VER]) : null; }
/** True when the person may punch: accepted, or the acceptance table is not there yet (database update pending). */
function io_consent_ok(int $uid): bool { return !io_consent_has_table() || io_consent($uid) !== null; }
/** Store the acceptance and write it to the HR log of the person (Changes tab of the HR card). */
function io_consent_accept(int $uid, string $source, ?string $at = null): array {
    if (!io_consent_has_table()) throw new RuntimeException(t('io.need'));
    if ($c = io_consent($uid)) return $c;
    $ts = time(); if ($at && ($x = strtotime($at)) !== false && $x <= $ts + 300 && $x > $ts - 7 * 86400) $ts = $x;   // accepted on the phone without signal: the phone's time, up to a week back
    $ip = io_client_ip(); $dev = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 160); $loc = function_exists('locale') ? (string) locale() : 'en';
    q('INSERT IGNORE INTO io_consents (user_id, version, locale, source, ip, device, accepted_at) VALUES (?,?,?,?,?,?,?)', [$uid, IO_CONSENT_VER, mb_substr($loc, 0, 5), mb_substr($source, 0, 12), $ip ?: null, $dev ?: null, gmdate('Y-m-d H:i:s', $ts)]);
    $p = function_exists('hr_person_of_user') ? hr_person_of_user($uid) : null;
    if ($p && function_exists('hr_audit')) { try { hr_audit((int)$p['id'], 'consent', t('io.title'), null, t('io.c_logged', ['v' => IO_CONSENT_VER]), t('io.src_' . (in_array($source, ['portal', 'employee', 'engineer', 'pm', 'hr'], true) ? $source : 'portal')) . ($ip !== '' ? ' · ' . $ip : '') . ' · ' . gmdate('Y-m-d H:i', $ts) . ' UTC'); } catch (Throwable $e) {} }
    return io_consent($uid) ?? [];
}
/** Who has accepted (HR view): [uid => row]. */
function io_consents_all(): array { $o = []; if (io_consent_has_table()) foreach (all('SELECT * FROM io_consents WHERE version = ? ORDER BY accepted_at', [IO_CONSENT_VER]) as $r) $o[(int)$r['user_id']] = $r; return $o; }

/** State of a person now: 'in' when the last accepted or waiting punch of the last 20 hours is an In. */
function io_state(int $uid, ?int $at = null): array {   // $at: the moment to look from (a punch sent later is judged at its own time)
    $ref = gmdate('Y-m-d H:i:s', $at ?? time());
    $l = io_has() ? one("SELECT * FROM io_entries WHERE user_id = ? AND status <> 'rejected' AND at_utc <= ? AND at_utc > ? - INTERVAL 20 HOUR ORDER BY at_utc DESC, id DESC LIMIT 1", [$uid, $ref, $ref]) : null;
    return ['state' => $l && $l['kind'] === 'in' ? 'in' : 'out', 'last' => $l];
}

/** Register a punch. $in: kind, at (ISO time of the phone, optional), tz_min, lat, lng, acc, uuid, note, source, ip. Returns the stored row. */
function io_punch(int $uid, array $in): array {
    if (!io_has()) throw new RuntimeException(t('io.need'));
    if (!io_consent_ok($uid)) throw new RuntimeException(t('io.c_need'));   // R97-183: nothing is recorded before the person has accepted the notice
    $kind = ($in['kind'] ?? '') === 'out' ? 'out' : 'in';
    $uuid = preg_match('/^[0-9a-fA-F-]{36}$/', (string)($in['uuid'] ?? '')) ? strtolower((string)$in['uuid']) : null;
    if ($uuid && ($x = one('SELECT * FROM io_entries WHERE uuid = ?', [$uuid]))) return $x;   // the same punch sent twice
    $now = time(); $ts = $now; $late = 0;
    if (!empty($in['at']) && ($c = strtotime((string)$in['at'])) !== false) { if ($c > $now + 300) $c = $now; if ($c < $now - 7 * 86400) $c = $now; $ts = $c; $late = ($now - $c) > 600 ? 1 : 0; }   // the phone's time is taken up to a week back (no signal), never from the future
    $tz = isset($in['tz_min']) && is_numeric($in['tz_min']) ? max(-720, min(840, (int)$in['tz_min'])) : (int) round((new DateTime('now', new DateTimeZone(tz_app())))->getOffset() / 60);
    $lts = $ts + $tz * 60; $day = gmdate('Y-m-d', $lts); $tm = gmdate('H:i:s', $lts);
    $lat = isset($in['lat']) && is_numeric($in['lat']) && abs((float)$in['lat']) <= 90 ? round((float)$in['lat'], 6) : null;
    $lng = isset($in['lng']) && is_numeric($in['lng']) && abs((float)$in['lng']) <= 180 ? round((float)$in['lng'], 6) : null;
    if ($lat === null || $lng === null) { $lat = $lng = null; }
    $acc = isset($in['acc']) && is_numeric($in['acc']) ? max(0, min(100000, (int) round((float)$in['acc']))) : null;
    $flags = []; $siteId = null; $dist = null; $rmode = io_remote_mode($uid, $day);
    $near = $lat !== null ? io_nearest($lat, $lng) : null; $inside = $near && $near['dist'] <= (int)$near['site']['radius_m'] + min((int)($acc ?? 0), 100);
    $remote = $rmode === 'day' || ($rmode === 'hours' && !$inside);   /* R97-392: remote work by the hour — a punch at a company site is an ordinary punch, a punch elsewhere is the remote part of the day */
    if ($remote) { $flags[] = 'remote'; if ($inside) { $siteId = (int)$near['site']['id']; $dist = $near['dist']; }   /* R97-391: approved remote work — the place is not checked against the sites; the working time is */
        elseif ($lat !== null && ($hm = io_home($uid)) && io_dist($lat, $lng, (float)$hm['lat'], (float)$hm['lng']) > io_home_radius() + min((int)($acc ?? 0), 100)) $flags[] = 'farhome'; }   /* R97-392: far from the home position of the person — waits for a decision */
    elseif ($lat === null) $flags[] = 'nogps';
    else { $n = io_nearest($lat, $lng); if ($n) { $siteId = (int)$n['site']['id']; $dist = $n['dist']; if ($dist > (int)$n['site']['radius_m'] + min((int)($acc ?? 0), 100)) $flags[] = 'outside'; }
           if ($acc !== null && $acc > io_weak()) $flags[] = 'weakgps'; }
    // working time of the person (work calendar)
    $cal = function_exists('wc_user_calendar') ? wc_user_calendar($uid) : 'GR'; $d = function_exists('wc_day') ? wc_day($cal, $day) : ['workday' => true, 'rule' => null];
    $tol = io_tol() * 60; $sec = strtotime('1970-01-01 ' . $tm . ' UTC');
    if (!$d['workday']) $flags[] = 'offday';
    elseif (!empty($d['rule']['start_time']) && !empty($d['rule']['end_time'])) {
        $s = strtotime('1970-01-01 ' . $d['rule']['start_time'] . ' UTC'); $e = strtotime('1970-01-01 ' . $d['rule']['end_time'] . ' UTC');
        $first = !scalar("SELECT COUNT(*) FROM io_entries WHERE user_id = ? AND local_day = ? AND kind = 'in' AND status <> 'rejected'", [$uid, $day]);
        if ($kind === 'in' && $first && $sec > $s + $tol) $flags[] = 'late';
        if ($kind === 'out' && $sec < $e - $tol) $flags[] = 'early';
    }
    $st = io_state($uid, $ts);
    if ($kind === 'in' && $st['state'] === 'in' && (string)($st['last']['local_day'] ?? '') === $day) throw new RuntimeException(t('io.e_double', ['t' => substr((string)$st['last']['local_time'], 0, 5)]));   /* R97-419: a second In on the same day, without an Out between, is refused — nothing is stored */
    if ($kind === 'in' && $st['state'] === 'in') $flags[] = 'double';   /* an In left open from the day before: accepted and flagged, as before */
    if ($kind === 'out' && $st['state'] !== 'in') $flags[] = 'noin';
    $status = array_intersect($flags, IO_EXC) ? 'pending' : 'auto';
    q('INSERT INTO io_entries (uuid, user_id, kind, at_utc, tz_min, local_day, local_time, lat, lng, acc_m, site_id, dist_m, source, ip, late_sync, flags, status, note) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [$uuid, $uid, $kind, gmdate('Y-m-d H:i:s', $ts), $tz, $day, $tm, $lat, $lng, $acc, $siteId, $dist, mb_substr((string)($in['source'] ?? 'portal'), 0, 12), mb_substr((string)($in['ip'] ?? io_client_ip()), 0, 45) ?: null, $late, implode(',', $flags), $status, mb_substr(trim((string)($in['note'] ?? '')), 0, 300) ?: null]);
    $row = one('SELECT * FROM io_entries WHERE id = ?', [(int) db()->lastInsertId()]);
    if ($row && function_exists('erg_enqueue')) erg_enqueue($row);   // R97-379: digital work card of ERGANI — only when sending is switched on; never stops a punch
    return $row;
}
/** R97-391: today in the time of the portal. */
function io_today(): string { return (new DateTime('now', new DateTimeZone(tz_app())))->format('Y-m-d'); }
/** R97-391: is the day approved remote work of the person? Read from the planning (an approved request of a type of kind «remote», or an entry of the planner). */
function io_remote_day(int $uid, string $day): bool {
    static $c = []; $k = $uid . ':' . $day; if (isset($c[$k])) return $c[$k];
    try { return $c[$k] = (bool) scalar("SELECT 1 FROM plan_entries WHERE user_id = ? AND plan_date = ? AND kind = 'remote' LIMIT 1", [$uid, $day]); } catch (Throwable $e) { return $c[$k] = false; }
}
/** R97-392: «day» = the whole day is remote work, «hours» = part of it (every remote entry of the day has hours), «» = none. */
function io_remote_mode(int $uid, string $day): string {
    static $c = []; $k = $uid . ':' . $day; if (isset($c[$k])) return $c[$k];
    try { $r = one("SELECT COUNT(*) n, SUM(hours IS NULL OR hours <= 0) full FROM plan_entries WHERE user_id = ? AND plan_date = ? AND kind = 'remote'", [$uid, $day]); } catch (Throwable $e) { $r = null; }
    return $c[$k] = (!$r || !(int)$r['n']) ? '' : ((int)$r['full'] > 0 ? 'day' : 'hours');
}
/** R97-392: home position of a person — set by HR from one of his remote punches; a remote punch further than the radius is held for review. */
function io_home_has(): bool { static $v = null; if ($v === null) { try { $v = (bool) one("SHOW TABLES LIKE 'io_home'"); } catch (Throwable $e) { $v = false; } } return $v; }
function io_home_radius(): int { return max(100, io_set('io_home_radius_m', 1000)); }
function io_remote_max(): int { return io_set('io_remote_max', 0); }   // remote days a person may ask for in a month; 0 = no limit
function io_home(int $uid): ?array { static $c = []; if (!array_key_exists($uid, $c)) $c[$uid] = io_home_has() ? (one('SELECT * FROM io_home WHERE user_id = ?', [$uid]) ?: null) : null; return $c[$uid]; }
function io_homes(): array { $o = []; if (io_home_has()) foreach (all('SELECT * FROM io_home') as $r) $o[(int)$r['user_id']] = $r; return $o; }
function io_home_can(): bool { return is_staff() && ((function_exists('hr_can') && hr_can()) || (function_exists('mgmt_can') && mgmt_can())); }
function io_home_set(int $entryId): string {   // 'asked' = waits for the acknowledgement of the employee, 'set' = stored
    if (!io_home_can() || !io_home_has()) throw new RuntimeException(t('err.noaccess')); $e = one('SELECT * FROM io_entries WHERE id = ?', [$entryId]); $u = current_user();
    if (!$e || $e['lat'] === null || !in_array('remote', explode(',', (string)$e['flags']), true)) throw new RuntimeException(t('io.home_need'));
    $uid = (int)$e['user_id'];
    if (io_home_ack_has()) {   /* R97-393: personal data — nothing is stored before the employee has acknowledged the notice */
        $a = io_home_ack($uid);
        if (!$a || !$a['ack_at']) { q('REPLACE INTO io_home_ack (user_id, entry_id, asked_by, asked_name, asked_at, ack_at) VALUES (?,?,?,?,NOW(),NULL)', [$uid, $entryId, (int)$u['id'], (string)$u['full_name']]);
            if (function_exists('nf_push')) { try { nf_push([$uid], 'io:home_ask', 'io:home:' . $uid, t('io.home_nf_ask'), t('io.home_nf_ask_b'), url('inout', ['tab' => 'my']), (int)$u['id'], (string)$u['full_name']); } catch (Throwable $x) {} }
            return 'asked'; }
    }
    io_home_store($uid, $e, (int)$u['id'], (string)$u['full_name']);
    if (io_home_ack_has() && function_exists('nf_push')) { try { nf_push([$uid], 'io:home_set', 'io:homeset:' . $uid . ':' . $entryId, t('io.home_nf_set'), null, url('inout', ['tab' => 'my']), (int)$u['id'], (string)$u['full_name']); } catch (Throwable $x) {} }
    return 'set';
}
function io_home_store(int $uid, array $e, int $by, string $byName): void {
    q('REPLACE INTO io_home (user_id, lat, lng, entry_id, set_by, set_name, set_at) VALUES (?,?,?,?,?,?,NOW())', [$uid, $e['lat'], $e['lng'], (int)$e['id'], $by, $byName]);
    if (function_exists('hr_audit')) { try { $pp = function_exists('hr_person_of_user') ? hr_person_of_user($uid) : null; if ($pp) hr_audit((int)$pp['id'], 'inout', 'home_set', null, '#' . (int)$e['id'], $byName); } catch (Throwable $x) {} }
}
function io_home_ack_has(): bool { static $v = null; if ($v === null) { try { $v = (bool) one("SHOW TABLES LIKE 'io_home_ack'"); } catch (Throwable $e) { $v = false; } } return $v; }
function io_home_ack(int $uid): ?array { return io_home_ack_has() ? (one('SELECT * FROM io_home_ack WHERE user_id = ?', [$uid]) ?: null) : null; }
function io_home_asks(): array { $o = []; if (io_home_ack_has()) foreach (all('SELECT * FROM io_home_ack') as $r) $o[(int)$r['user_id']] = $r; return $o; }
/** The employee acknowledges the notice: written with time and address in the HR log; the position HR had chosen is stored now and HR is told. */
function io_home_ack_accept(int $uid, string $source = 'portal'): bool {
    $a = io_home_ack($uid); if (!$a) throw new RuntimeException(t('err.notfound')); if ($a['ack_at']) return false; $ip = io_client_ip();
    q('UPDATE io_home_ack SET ack_at = NOW(), ack_ip = ?, ack_source = ? WHERE user_id = ? AND ack_at IS NULL', [$ip ?: null, mb_substr($source, 0, 12), $uid]);
    $pp = function_exists('hr_person_of_user') ? hr_person_of_user($uid) : null;
    if ($pp && function_exists('hr_audit')) { try { hr_audit((int)$pp['id'], 'consent', t('io.home_list'), null, t('io.home_ack_logged'), ($ip !== '' ? $ip . ' · ' : '') . gmdate('Y-m-d H:i') . ' UTC'); } catch (Throwable $x) {} }
    $e = $a['entry_id'] ? one('SELECT * FROM io_entries WHERE id = ? AND user_id = ?', [(int)$a['entry_id'], $uid]) : null;
    if ($e && $e['lat'] !== null) io_home_store($uid, $e, (int)$a['asked_by'], (string)$a['asked_name']);
    if ($a['asked_by'] && function_exists('nf_push')) { try { $cu = current_user(); nf_push([(int)$a['asked_by']], 'io:home_ack', 'io:homeack:' . $uid, t('io.home_nf_ack', ['n' => (string)$cu['full_name']]), null, url('inout', ['tab' => 'sites']), $uid, (string)$cu['full_name']); } catch (Throwable $x) {} }
    return true;
}
function io_home_clear(int $uid): void { if (!io_home_can() || !io_home_has()) throw new RuntimeException(t('err.noaccess')); q('DELETE FROM io_home WHERE user_id = ?', [$uid]); if (io_home_ack_has()) q('DELETE FROM io_home_ack WHERE user_id = ? AND ack_at IS NULL', [$uid]); }
/** R97-392, once a month (daily job): HR is told how many remote punches of the previous month came without a position, with the list. */
function io_remote_monthly(): string {
    if (!io_has() || !function_exists('nf_push') || !function_exists('hr_hr_user_ids')) return 'io-remote off'; $ym = date('Y-m'); if (cp_setting('io_rm_month', '') === $ym) return 'io-remote —'; cp_setting_set('io_rm_month', $ym);
    $from = date('Y-m-01', strtotime($ym . '-01 -1 month')); $to = date('Y-m-t', strtotime($from)); $n = (int) scalar("SELECT COUNT(*) FROM io_entries WHERE local_day BETWEEN ? AND ? AND FIND_IN_SET('remote', flags) AND lat IS NULL AND status <> 'rejected'", [$from, $to]); if (!$n) return 'io-remote 0';
    $pp = (int) scalar("SELECT COUNT(DISTINCT user_id) FROM io_entries WHERE local_day BETWEEN ? AND ? AND FIND_IN_SET('remote', flags) AND lat IS NULL AND status <> 'rejected'", [$from, $to]);
    foreach (array_unique(array_filter(array_map('intval', hr_hr_user_ids()))) as $h) nf_push([$h], 'io:remote_nopos', 'io:rm:' . $from, t('io.nf_rm', ['n' => $n, 'p' => $pp, 'm' => fmt_month(substr($from, 0, 7))]), null, url('inout', ['tab' => 'list', 'from' => $from, 'to' => $to, 'rp' => 1]), null, null);
    return 'io-remote ' . $n;
}
function io_remote_ids(string $day): array { try { return array_fill_keys(array_map('intval', array_column(all("SELECT DISTINCT user_id FROM plan_entries WHERE plan_date = ? AND kind = 'remote'", [$day]), 'user_id')), true); } catch (Throwable $e) { return []; } }
/** In / Out from the portal: only from a network address registered on a site; the position is the site's. */
function io_punch_portal(string $kind): array {
    $u = require_staff(); $ip = io_client_ip(); $s = io_site_of_ip($ip);
    if (!$s) { if (!io_remote_day((int)$u['id'], io_today())) throw new RuntimeException(t('io.ip_refused')); return io_punch((int)$u['id'], ['kind' => $kind, 'source' => 'portal', 'ip' => $ip]); }   /* R97-391: on a day of approved remote work the portal accepts In / Out from any network */
    return io_punch((int)$u['id'], ['kind' => $kind, 'lat' => $s['lat'], 'lng' => $s['lng'], 'acc' => 0, 'source' => 'portal', 'ip' => $ip]);
}
function io_decide(int $id, string $status, string $note): void {
    $e = one('SELECT * FROM io_entries WHERE id = ?', [$id]); if (!$e || !io_can_decide((int)$e['user_id'])) throw new RuntimeException(t('err.noaccess'));
    if (!in_array($status, ['approved', 'rejected'], true)) throw new RuntimeException(t('err.noaccess'));
    q('UPDATE io_entries SET status = ?, decided_by = ?, decided_at = UTC_TIMESTAMP(), decide_note = ? WHERE id = ?', [$status, (int)current_user()['id'], mb_substr(trim($note), 0, 300) ?: null, $id]);
}
/* ---- R97-319: accepted overtime — way of settlement, project with an overtime timesheet for approval, settlement by HR / General Manager ---- */
const IO_SETTLE = ['pay', 'toil'];
function io_ot2_has(): bool { static $v = null; if ($v === null) { try { $v = io_has() && (bool) one("SHOW COLUMNS FROM io_overtime LIKE 'settle'"); } catch (Throwable $e) { $v = false; } } return $v; }
/** HR (with the owner) and the General Manager settle and see the whole register. */
function io_ot_can_settle(): bool { return is_staff() && function_exists('hr_can') && hr_can(); }
/** Projects the overtime can be charged to: open projects, newest first. */
function io_ot_projects(): array { static $c = null; if ($c === null) { try { $c = all("SELECT id, project_code, name FROM projects WHERE status <> 'completed' ORDER BY project_code DESC LIMIT 800"); } catch (Throwable $e) { $c = []; } } return $c; }
/** The project the person already booked that day on a timesheet (most hours first), or null. */
function io_ot_ts_project(int $uid, string $day): ?array {
    try { return one('SELECT t.project_id, MAX(l.subproject_id) AS subproject_id, SUM(l.hours) h FROM timesheet_lines l JOIN timesheets t ON t.id = l.timesheet_id WHERE t.user_id = ? AND l.work_date = ? AND t.status <> "rejected" AND t.project_id IS NOT NULL AND t.id NOT IN (SELECT timesheet_id FROM io_overtime WHERE user_id = t.user_id AND timesheet_id IS NOT NULL) GROUP BY t.project_id ORDER BY h DESC LIMIT 1', [$uid, $day]) ?: null; } catch (Throwable $e) { return null; }
}
/** An overtime timesheet of one line, submitted for approval to the project manager (else to the person's own approver). Returns its id. */
function io_ot_make_timesheet(int $uid, string $day, int $minutes, int $pid, ?int $sid, bool $workday, string $by): int {
    $me = one('SELECT cu.*, d.name AS discipline_name FROM customer_users cu LEFT JOIN disciplines d ON d.id = cu.discipline_id WHERE cu.id = ?', [$uid]); if (!$me || !function_exists('ts_has') || !ts_has()) throw new RuntimeException(t('err.notfound'));
    $pm = (int) scalar('SELECT pm_user_id FROM projects WHERE id = ?', [$pid]); $mgr = function_exists('ts_manager_for') ? ts_manager_for($me) : null;
    $appr = $pm && $pm !== $uid && scalar('SELECT COUNT(*) FROM customer_users WHERE id = ? AND is_active = 1', [$pm]) ? $pm : (int)($mgr['id'] ?? 0);
    $h = max(0.25, min(24, round($minutes / 60 * 4) / 4)); $type = $workday ? 'overtime' : 'holiday'; $note = t('io.ot_ts_note', ['by' => $by]);
    q('INSERT INTO timesheets (ts_no, user_id, user_name, discipline_id, discipline_name, project_id, period_start, period_end, note, h_normal, h_overtime, h_holiday, approver_id, status, submitted_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,"submitted",NOW())',
      [ts_number((string)$me['full_name']), $uid, (string)$me['full_name'], $me['discipline_id'] ?? null, $me['discipline_name'] ?? null, $pid, $day, $day, $note, 0, $type === 'overtime' ? $h : 0, $type === 'holiday' ? $h : 0, $appr ?: null]);
    $id = (int) db()->lastInsertId();
    q('INSERT INTO timesheet_lines (timesheet_id, work_date, subproject_id, hour_type, hours, description) VALUES (?,?,?,?,?,?)', [$id, $day, $sid, $type, $h, $note]);
    if (function_exists('eng_has') && eng_has() && function_exists('eng_default_activity')) { try { q('UPDATE timesheet_lines SET activity = ? WHERE timesheet_id = ?', [eng_default_activity((int)($me['discipline_id'] ?? 0) ?: null, $sid), $id]); } catch (Throwable $e) {} }
    if (function_exists('ts_event')) { try { ts_event($id, 'submitted', $note); } catch (Throwable $e) {} }
    if (function_exists('eng_rows_reset')) eng_rows_reset(); if (function_exists('cache_bump_later')) cache_bump_later('eng');
    if ($appr && function_exists('nf_push')) { try { nf_push([$appr], 'ts', 'ts:' . $id, t('io.ot_ts_nf', ['name' => (string)$me['full_name']]), fmt_date($day) . ' · ' . $h . ' h', url('timesheet', ['id' => $id]), (int)(current_user()['id'] ?? 0), $by); } catch (Throwable $e) {} }
    return $id;
}
/**
 * Accept or reject the overtime of a day. Accepting needs the way of settlement (pay | toil). A project is optional:
 * when the person has a timesheet on that day the overtime takes its project; otherwise the chosen project gets an overtime timesheet for approval.
 */
function io_ot_decide(int $uid, string $day, string $status, string $note, string $settle = '', int $pid = 0, int $sid = 0): void {
    if (!io_can_decide($uid) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || !in_array($status, ['approved', 'rejected'], true)) throw new RuntimeException(t('err.noaccess'));
    $s = io_day($uid, $day); $me = current_user(); $v2 = io_ot2_has(); $old = $s['ot'];
    if ($v2 && $old && !empty($old['settled_at'])) throw new RuntimeException(t('io.ot_e_settled'));
    if ($v2 && $status === 'approved' && !in_array($settle, IO_SETTLE, true)) throw new RuntimeException(t('io.ot_e_settle'));
    if ($status === 'approved' && (int)$s['ot_min'] <= 0) throw new RuntimeException(t('io.ot_e_none'));
    if ($uid === (int)$me['id']) throw new RuntimeException(t('io.ot_e_own'));   // nobody accepts his own overtime
    if ($status === 'approved' && !($old && $old['status'] === 'approved') && function_exists('io_ot_pd_needed') && io_ot_pd_needed($uid, $day) && !is_cp_admin()) throw new RuntimeException(t('pjd.io_e_first'));   // R97-337: the Project Director agrees first
    $oldTs = $v2 ? (int)($old['timesheet_id'] ?? 0) : 0; $oldSt = $oldTs ? (string) scalar('SELECT status FROM timesheets WHERE id = ?', [$oldTs]) : ''; $tsKept = in_array($oldSt, ['approved', 'invoiced'], true);
    if ($status === 'rejected' && $tsKept) throw new RuntimeException(t('io.ot_e_ts_done'));   // checked before anything is written
    q('INSERT INTO io_overtime (user_id, day, minutes, status, decided_by, decided_at, note) VALUES (?,?,?,?,?,UTC_TIMESTAMP(),?) ON DUPLICATE KEY UPDATE minutes = VALUES(minutes), status = VALUES(status), decided_by = VALUES(decided_by), decided_at = VALUES(decided_at), note = VALUES(note)',
        [$uid, $day, (int)$s['ot_min'], $status, (int)$me['id'], mb_substr(trim($note), 0, 300) ?: null]);
    if (!$v2) return;
    // a timesheet made by an earlier decision is taken back while it still waits for approval
    $tsId = null;
    if ($oldTs && !$tsKept) { if ($oldSt !== '') { q('DELETE FROM timesheet_lines WHERE timesheet_id = ?', [$oldTs]); q('DELETE FROM timesheets WHERE id = ?', [$oldTs]); } $oldTs = 0; }
    if ($status === 'rejected') { q('UPDATE io_overtime SET settle = NULL, project_id = NULL, subproject_id = NULL, timesheet_id = NULL WHERE user_id = ? AND day = ?', [$uid, $day]); return; }
    $has = io_ot_ts_project($uid, $day);
    if ($oldTs) { $tsId = $oldTs; $pid = (int) scalar('SELECT project_id FROM timesheets WHERE id = ?', [$oldTs]); $sid = (int)($old['subproject_id'] ?? 0); }   // already approved by the project manager: kept as it is
    elseif ($has) { $pid = (int)$has['project_id']; $sid = (int)($has['subproject_id'] ?? 0); }                                                                      // the person's own timesheet of the day decides
    elseif ($pid > 0) {
        if (!scalar('SELECT COUNT(*) FROM projects WHERE id = ?', [$pid])) throw new RuntimeException(t('err.notfound'));
        if ($sid && !scalar('SELECT COUNT(*) FROM subprojects WHERE id = ? AND project_id = ?', [$sid, $pid])) $sid = 0;
        $tsId = io_ot_make_timesheet($uid, $day, (int)$s['ot_min'], $pid, $sid ?: null, (bool)$s['workday'], (string)$me['full_name']);
    }
    q('UPDATE io_overtime SET settle = ?, project_id = ?, subproject_id = ?, timesheet_id = ? WHERE user_id = ? AND day = ?', [$settle, $pid ?: null, $sid ?: null, $tsId, $uid, $day]);
    if (function_exists('nf_push') && $uid !== (int)$me['id']) { try { nf_push([$uid], 'io', 'io:ot:' . $uid . ':' . $day, t('io.ot_nf', ['h' => io_hm((int)$s['ot_min']), 'd' => fmt_date($day)]), t('io.settle_' . $settle), url('inout', ['tab' => 'my']), (int)$me['id'], (string)$me['full_name']); } catch (Throwable $e) {} }
}
/** The overtime register: accepted lines of a period (by day), everybody for those who settle, else the given user. $state: '' all · open · settled. */
function io_ot_register(string $from, string $to, ?int $uid = null, string $state = ''): array {
    if (!io_ot2_has()) return []; $me = (int)(current_user()['id'] ?? 0); if ($uid === null && !io_ot_can_settle()) $uid = $me; if ($uid !== null && $uid !== $me && !io_ot_can_settle()) throw new RuntimeException(t('err.noaccess'));
    $w = "o.status = 'approved' AND o.day BETWEEN ? AND ?"; $a = [$from, $to]; if ($uid !== null) { $w .= ' AND o.user_id = ?'; $a[] = $uid; }
    if ($state === 'open') $w .= ' AND o.settled_at IS NULL'; elseif ($state === 'settled') $w .= ' AND o.settled_at IS NOT NULL';
    return all("SELECT o.*, cu.full_name, d.full_name AS decided_name, sb.full_name AS settled_name, p.project_code, p.name AS project_name, sp.code AS sub_code, t.ts_no, t.status AS ts_status
                FROM io_overtime o JOIN customer_users cu ON cu.id = o.user_id LEFT JOIN customer_users d ON d.id = o.decided_by LEFT JOIN customer_users sb ON sb.id = o.settled_by
                LEFT JOIN projects p ON p.id = o.project_id LEFT JOIN subprojects sp ON sp.id = o.subproject_id LEFT JOIN timesheets t ON t.id = o.timesheet_id
                WHERE {$w} ORDER BY cu.full_name, o.day LIMIT 3000", $a);
}
/** Accepted overtime of a person, all time, in minutes: total, settled, open — and the open part by way of settlement. */
function io_ot_balance(int $uid): array {
    $b = ['total' => 0, 'settled' => 0, 'open' => 0, 'open_pay' => 0, 'open_toil' => 0]; if (!io_ot2_has()) return $b;
    foreach (all("SELECT settle, settled_at IS NOT NULL AS done, SUM(minutes) m FROM io_overtime WHERE user_id = ? AND status = 'approved' GROUP BY settle, done", [$uid]) as $r) {
        $m = (int)$r['m']; $b['total'] += $m; if ($r['done']) $b['settled'] += $m; else { $b['open'] += $m; $b[$r['settle'] === 'toil' ? 'open_toil' : 'open_pay'] += $m; } }
    return $b;
}
/** HR / General Manager settle the ticked lines: POST ids[], how (pay | toil), ref. Or take a settlement back: undo = 1. */
function io_ot_settle_from_post(): int {
    if (!io_ot2_has() || !io_ot_can_settle()) throw new RuntimeException(t('err.noaccess'));
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))))); if (!$ids) throw new RuntimeException(t('io.ot_e_tick')); $in = implode(',', $ids); $me = (int)current_user()['id'];
    if (!empty($_POST['undo'])) return q("UPDATE io_overtime SET settled_at = NULL, settled_by = NULL, settled_how = NULL, settled_ref = NULL WHERE id IN ($in) AND settled_at IS NOT NULL")->rowCount();
    $how = (string)($_POST['how'] ?? '');
    if (!empty($_POST['way'])) { if (!in_array($how, IO_SETTLE, true)) throw new RuntimeException(t('io.ot_e_settle')); return q("UPDATE io_overtime SET settle = ? WHERE id IN ($in) AND status = 'approved' AND settled_at IS NULL", [$how])->rowCount(); }   // the way of settlement of open lines is changed, nothing is settled
    $ref = mb_substr(trim((string)($_POST['ref'] ?? '')), 0, 160); if ($ref === '') throw new RuntimeException(t('io.ot_e_ref'));
    if ($how === 'as') return q("UPDATE io_overtime SET settled_at = UTC_TIMESTAMP(), settled_by = ?, settled_how = settle, settled_ref = ? WHERE id IN ($in) AND status = 'approved' AND settled_at IS NULL AND settle IS NOT NULL", [$me, $ref])->rowCount();
    if (!in_array($how, IO_SETTLE, true)) throw new RuntimeException(t('io.ot_e_settle'));
    return q("UPDATE io_overtime SET settled_at = UTC_TIMESTAMP(), settled_by = ?, settled_how = ?, settled_ref = ?, settle = COALESCE(settle, ?) WHERE id IN ($in) AND status = 'approved' AND settled_at IS NULL", [$me, $how, $ref, $how])->rowCount();
}
/** Excel of the register: one line per accepted overtime, one line per person. */
function io_ot_sheets(string $from, string $to, array $rows): array {
    $h = fn(int $m) => round($m / 60, 2); $A = []; $P = [];
    foreach ($rows as $r) { $done = !empty($r['settled_at']);
        $A[] = [$r['full_name'], date('d/m/Y', strtotime($r['day'])), $h((int)$r['minutes']), $r['settle'] ? t('io.settle_' . $r['settle']) : '', trim((string)$r['project_code'] . ' ' . (string)$r['sub_code']), (string)$r['ts_no'], $r['ts_status'] ? t('ts.st_' . $r['ts_status']) : '', (string)$r['decided_name'], (string)$r['note'], $done ? t('io.settle_' . ($r['settled_how'] ?: $r['settle'])) : '', $done ? (string)$r['settled_ref'] : '', $done ? io_fmt_utc($r['settled_at']) : '', (string)$r['settled_name']];
        $k = (string)$r['full_name']; $P[$k] = $P[$k] ?? [0, 0, 0, 0]; $P[$k][0] += (int)$r['minutes']; if ($done) $P[$k][1] += (int)$r['minutes']; else $P[$k][$r['settle'] === 'toil' ? 3 : 2] += (int)$r['minutes']; }
    $B = []; foreach ($P as $n => $x) $B[] = [$n, $h($x[0]), $h($x[1]), $h($x[2]), $h($x[3])];
    return [['name' => t('io.otr_sheet_lines'), 'first' => true, 'header' => [t('io.th_person'), t('th.date'), t('io.otr_hours'), t('io.otr_settle'), t('ut.project'), t('io.otr_ts'), t('io.otr_ts_status'), t('io.otr_by'), t('pl.note'), t('io.otr_settled'), t('io.otr_ref'), t('io.otr_settled_at'), t('io.otr_settled_by')], 'rows' => $A, 'widths' => [28, 12, 9, 16, 18, 18, 14, 24, 36, 16, 26, 18, 24]],
            ['name' => t('io.otr_sheet_people'), 'header' => [t('io.th_person'), t('io.otr_hours'), t('io.otr_settled'), t('io.otr_open_pay'), t('io.otr_open_toil')], 'rows' => $B, 'widths' => [28, 12, 12, 16, 16]]];
}
function io_site_save(array $in): void {
    if (!io_sites_can()) throw new RuntimeException(t('err.noaccess'));
    $name = mb_substr(trim((string)($in['name'] ?? '')), 0, 120); $pos = trim((string)($in['pos'] ?? ''));
    if (preg_match('/^\s*(-?\d{1,2}(?:\.\d+)?)\s*[,;\s]\s*(-?\d{1,3}(?:\.\d+)?)\s*$/', $pos, $m)) { $lat = (float)$m[1]; $lng = (float)$m[2]; } else { $lat = (float)($in['lat'] ?? 999); $lng = (float)($in['lng'] ?? 999); }
    if ($name === '' || abs($lat) > 90 || abs($lng) > 180) throw new RuntimeException(t('io.site_bad'));
    $ips = implode(', ', array_filter(array_map(function ($p) { $p = trim($p); return $p !== '' && preg_match('/^[0-9a-fA-F:.]{3,45}\*?$/', $p) ? $p : null; }, explode(',', (string)($in['ips'] ?? '')))));
    $rad = max(30, min(20000, (int)($in['radius_m'] ?? 300))); $act = empty($in['is_active']) ? 0 : 1; $id = (int)($in['id'] ?? 0);
    if ($id) q('UPDATE io_sites SET name = ?, lat = ?, lng = ?, radius_m = ?, ips = ?, is_active = ? WHERE id = ?', [$name, $lat, $lng, $rad, $ips ?: null, $act, $id]);
    else q('INSERT INTO io_sites (name, lat, lng, radius_m, ips, is_active) VALUES (?,?,?,?,?,?)', [$name, $lat, $lng, $rad, $ips ?: null, $act]);
}
function io_settings_save(array $in): void {
    if (!io_sites_can()) throw new RuntimeException(t('err.noaccess'));
    foreach (['io_tolerance_min' => [0, 120], 'io_weak_gps_m' => [20, 5000], 'io_ot_min' => [0, 240], 'io_diff_min' => [0, 240], 'io_ev_ok' => [50, 100], 'io_remote_max' => [0, 31], 'io_home_radius_m' => [100, 50000]] as $k => [$lo, $hi]) if (isset($in[$k])) cp_setting_set($k, (string) max($lo, min($hi, (int)$in[$k])));
}

function io_entries(array $f, int $limit = 400): array {
    if (!io_has()) return []; $w = ['1=1']; $b = [];
    if (!empty($f['user'])) { $w[] = 'e.user_id = ?'; $b[] = (int)$f['user']; }
    if (!empty($f['users'])) { $w[] = 'e.user_id IN (' . implode(',', array_map('intval', $f['users'])) . ')'; }
    if (isset($f['users']) && !$f['users']) return [];
    if (!empty($f['from'])) { $w[] = 'e.local_day >= ?'; $b[] = $f['from']; }
    if (!empty($f['to'])) { $w[] = 'e.local_day <= ?'; $b[] = $f['to']; }
    if (!empty($f['status'])) { $w[] = 'e.status = ?'; $b[] = $f['status']; }
    if (!empty($f['remote'])) $w[] = "FIND_IN_SET('remote', e.flags)" . ($f['remote'] === 'nopos' ? ' AND e.lat IS NULL' : '');   // R97-392
    return all('SELECT e.*, cu.full_name, s.name AS site_name, s.radius_m, d.full_name AS decided_name FROM io_entries e JOIN customer_users cu ON cu.id = e.user_id LEFT JOIN io_sites s ON s.id = e.site_id LEFT JOIN customer_users d ON d.id = e.decided_by WHERE ' . implode(' AND ', $w) . ' ORDER BY e.at_utc DESC, e.id DESC LIMIT ' . (int)$limit, $b);
}
/** Hours booked by the person for a day: timesheet (all, and overtime + holiday) and service reports (working time). */
function io_booked(int $uid, string $day): array {
    $ts = ['all' => null, 'ot' => 0.0]; $fsr = null;
    try { foreach (all('SELECT l.hour_type, SUM(l.hours) h FROM timesheet_lines l JOIN timesheets t ON t.id = l.timesheet_id WHERE t.user_id = ? AND l.work_date = ?' . (function_exists('io_ot2_has') && io_ot2_has() ? ' AND t.id NOT IN (SELECT timesheet_id FROM io_overtime WHERE user_id = t.user_id AND timesheet_id IS NOT NULL)' : '') . ' GROUP BY l.hour_type', [$uid, $day]) as $r)   /* R97-319: the overtime timesheet made from In / Out is not a second declaration of the day */ { $ts['all'] = ($ts['all'] ?? 0) + (float)$r['h']; if ($r['hour_type'] !== 'normal') $ts['ot'] += (float)$r['h']; } } catch (Throwable $e) {}
    try { $v = scalar("SELECT SUM(l.hours) FROM fsr_lines l JOIN fsr_reports r ON r.id = l.report_id WHERE r.created_by = ? AND r.report_date = ? AND l.time_type = 'WT'", [$uid, $day]); $fsr = $v === null ? null : (float)$v; } catch (Throwable $e) {}
    return ['ts' => $ts['all'], 'ts_ot' => $ts['ot'], 'fsr' => $fsr];
}
/** R97-435: io_booked() of every person and day of a period in two statements — ['uid|day' => ['ts', 'ts_ot', 'fsr']]; a day without hours has no key (read it with io_booked_of()). */
function io_booked_many(string $from, string $to, ?array $users = null): array {
    if ($users !== null && !$users) return []; $in = $users === null ? '' : ' IN (' . implode(',', array_map('intval', $users)) . ')'; $M = []; $E = ['ts' => null, 'ts_ot' => 0.0, 'fsr' => null];
    try { foreach (all('SELECT t.user_id, l.work_date, l.hour_type, SUM(l.hours) h FROM timesheet_lines l JOIN timesheets t ON t.id = l.timesheet_id WHERE l.work_date BETWEEN ? AND ?' . ($in === '' ? '' : ' AND t.user_id' . $in) . (io_ot2_has() ? ' AND t.id NOT IN (SELECT timesheet_id FROM io_overtime WHERE user_id = t.user_id AND timesheet_id IS NOT NULL)' : '') . ' GROUP BY t.user_id, l.work_date, l.hour_type', [$from, $to]) as $r) {
            $k = (int)$r['user_id'] . '|' . $r['work_date']; $M[$k] = $M[$k] ?? $E; $M[$k]['ts'] = ($M[$k]['ts'] ?? 0) + (float)$r['h']; if ($r['hour_type'] !== 'normal') $M[$k]['ts_ot'] += (float)$r['h']; } } catch (Throwable $e) { $M = []; }
    try { foreach (all("SELECT r.created_by, r.report_date, SUM(l.hours) h FROM fsr_lines l JOIN fsr_reports r ON r.id = l.report_id WHERE r.report_date BETWEEN ? AND ?" . ($in === '' ? '' : ' AND r.created_by' . $in) . " AND l.time_type = 'WT' GROUP BY r.created_by, r.report_date", [$from, $to]) as $r) {
            if ($r['h'] === null) continue; $k = (int)$r['created_by'] . '|' . $r['report_date']; $M[$k] = $M[$k] ?? $E; $M[$k]['fsr'] = (float)$r['h']; } } catch (Throwable $e) {}
    return $M;
}
function io_booked_of(array $many, int $uid, string $day): array { return $many[$uid . '|' . $day] ?? ['ts' => null, 'ts_ot' => 0.0, 'fsr' => null]; }
/** One day of one person: punches, worked minutes (pairs In → Out, rejected punches left out), schedule, overtime and the cross-check.
 *  $pre (R97-435): ['bk' => io_booked_many(), 'ot' => ['uid|day' => row of io_overtime]] read once for a period — then the day costs no statement. */
function io_day(int $uid, string $day, ?array $rows = null, ?array $pre = null): array {
    $rows = $rows ?? all("SELECT * FROM io_entries WHERE user_id = ? AND local_day = ? ORDER BY at_utc, id", [$uid, $day]);
    $worked = 0; $open = null; $first = null; $last = null; $exc = 0; $pend = 0;
    foreach ($rows as $r) {
        if ($r['status'] === 'pending') $pend++; if ($r['status'] === 'rejected') continue;
        if (array_intersect(explode(',', (string)$r['flags']), IO_EXC)) $exc++;
        $t = strtotime($r['at_utc'] . ' UTC');
        if ($r['kind'] === 'in') { if ($open === null) $open = $t; if ($first === null) $first = $r; }
        else { if ($open !== null) { $worked += max(0, $t - $open); $open = null; } $last = $r; }
    }
    $cal = function_exists('wc_user_calendar') ? wc_user_calendar($uid) : 'GR'; $d = function_exists('wc_day') ? wc_day($cal, $day) : ['workday' => true, 'normal' => 8.0, 'rule' => null];
    $sched = (int) round(((float)($d['normal'] ?? 0)) * 60); $brk = (int)($d['rule']['break_min'] ?? 0); $min = (int) round($worked / 60);
    $net = $d['workday'] && $min >= 300 ? max(0, $min - $brk) : $min;   // the break is taken off a working day of five hours or more
    $ot = max(0, $net - ($d['workday'] ? $sched : 0)); if ($ot < io_ot_min()) $ot = 0;
    $bk = $pre !== null ? io_booked_of($pre['bk'], $uid, $day) : io_booked($uid, $day); $mm = [];
    if ($bk['ts'] !== null && abs($bk['ts'] * 60 - $net) > io_diff_min()) $mm[] = 'ts';
    if ($bk['fsr'] !== null && $bk['fsr'] * 60 - $net > io_diff_min()) $mm[] = 'fsr';   // more working time on service reports than the presence shows
    $otd = !io_has() ? null : ($pre !== null ? ($pre['ot'][$uid . '|' . $day] ?? null) : one('SELECT o.*, d.full_name AS decided_name FROM io_overtime o LEFT JOIN customer_users d ON d.id = o.decided_by WHERE o.user_id = ? AND o.day = ?', [$uid, $day]));
    return ['day' => $day, 'rows' => $rows, 'first' => $first, 'last' => $last, 'open' => $open !== null, 'worked_min' => $min, 'net_min' => $net, 'sched_min' => $sched, 'workday' => (bool)$d['workday'], 'ot_min' => $ot, 'ot' => $otd, 'booked' => $bk, 'mismatch' => $mm, 'exceptions' => $exc, 'pending' => $pend];
}
/** R97-435: what the Overtime tab asked per line, read once for the list of io_overtime_days():
 *  'pc' [project id => code] · 'ts' [timesheet id => status] · 'tsp' ['uid|day' => io_ot_ts_project()] or null when it could not be read (the line then asks itself). */
function io_ot_list_pre(array $rows): array {
    $P = ['pc' => [], 'ts' => [], 'tsp' => null]; if (!$rows) return $P; $ids = fn(array $a) => implode(',', array_values(array_unique(array_filter(array_map('intval', $a)))));
    $days = array_column($rows, 'day'); $us = $ids(array_column($rows, 'uid')); $pid = []; $tid = [];
    foreach ($rows as $x) { $o = $x['s']['ot'] ?? null; if ($o) { $pid[] = (int)($o['project_id'] ?? 0); $tid[] = (int)($o['timesheet_id'] ?? 0); } }
    if (io_ot2_has() && $us !== '') { try { $P['tsp'] = [];
        foreach (all('SELECT t.user_id, l.work_date, t.project_id, MAX(l.subproject_id) AS subproject_id, SUM(l.hours) h FROM timesheet_lines l JOIN timesheets t ON t.id = l.timesheet_id WHERE l.work_date BETWEEN ? AND ? AND t.user_id IN (' . $us . ') AND t.status <> "rejected" AND t.project_id IS NOT NULL AND t.id NOT IN (SELECT timesheet_id FROM io_overtime WHERE user_id = t.user_id AND timesheet_id IS NOT NULL) GROUP BY t.user_id, l.work_date, t.project_id ORDER BY h DESC, t.project_id', [min($days), max($days)]) as $r) {
            $k = (int)$r['user_id'] . '|' . $r['work_date']; if (!isset($P['tsp'][$k])) { $P['tsp'][$k] = ['project_id' => $r['project_id'], 'subproject_id' => $r['subproject_id'], 'h' => $r['h']]; $pid[] = (int)$r['project_id']; } } } catch (Throwable $e) { $P['tsp'] = null; } }
    if (($in = $ids($pid)) !== '') foreach (all("SELECT id, project_code FROM projects WHERE id IN ($in)") as $r) $P['pc'][(int)$r['id']] = (string)$r['project_code'];
    if (($in = $ids($tid)) !== '') foreach (all("SELECT id, status FROM timesheets WHERE id IN ($in)") as $r) $P['ts'][(int)$r['id']] = (string)$r['status'];
    return $P;
}
/** Days with overtime in a period, newest first: [uid, name, day, summary]. */
function io_overtime_days(string $from, string $to, ?array $users = null): array {
    if (!io_has()) return []; if ($users !== null && !$users) return [];
    $w = $users === null ? '' : ' AND user_id IN (' . implode(',', array_map('intval', $users)) . ')'; $out = []; $names = io_staff();
    $pairs = all("SELECT DISTINCT user_id, local_day FROM io_entries WHERE local_day BETWEEN ? AND ?$w ORDER BY local_day DESC, user_id LIMIT 1500", [$from, $to]); if (!$pairs) return [];
    $lo = min(array_map(fn($r) => (string)$r['local_day'], $pairs));   // R97-435: the punches, the booked hours and the overtime decisions of the days listed are read once (5 statements), not four per person and day
    $by = []; foreach (all("SELECT * FROM io_entries WHERE local_day BETWEEN ? AND ?$w ORDER BY at_utc, id", [$lo, $to]) as $e) $by[(int)$e['user_id'] . '|' . $e['local_day']][] = $e;
    $pre = ['bk' => io_booked_many($lo, $to, $users), 'ot' => []];
    foreach (all("SELECT o.*, d.full_name AS decided_name FROM io_overtime o LEFT JOIN customer_users d ON d.id = o.decided_by WHERE o.day BETWEEN ? AND ?" . ($users === null ? '' : ' AND o.user_id IN (' . implode(',', array_map('intval', $users)) . ')'), [$lo, $to]) as $o) $pre['ot'][(int)$o['user_id'] . '|' . $o['day']] = $o;
    foreach ($pairs as $r) {
        $s = io_day((int)$r['user_id'], (string)$r['local_day'], $by[(int)$r['user_id'] . '|' . $r['local_day']] ?? null, $pre); if ($s['ot_min'] <= 0 && !$s['ot'] && !$s['mismatch']) continue;
        $out[] = ['uid' => (int)$r['user_id'], 'name' => $names[(int)$r['user_id']] ?? ('#' . $r['user_id']), 'day' => (string)$r['local_day'], 's' => $s];
    }
    return $out;
}
function io_pending_count(): int {
    static $n = null; if ($n !== null) return $n; if (!io_has() || !is_staff()) return $n = 0;
    $ids = io_team_ids(); if ($ids !== null && !$ids) return $n = 0;
    try { return $n = (int) scalar("SELECT COUNT(*) FROM io_entries WHERE status = 'pending'" . ($ids === null ? '' : ' AND user_id IN (' . implode(',', $ids) . ')')); } catch (Throwable $e) { return $n = 0; }
}
/** R97-241: who the planning shows as away on a day (leave, sick leave, parental leave, strike) — [user id => true]. The board says «absent» for them and never the kind. */
const IO_ABSENT_KINDS = ['leave', 'sick', 'parental', 'strike'];
function io_absent_ids(string $day): array {
    try { return array_fill_keys(array_map('intval', array_column(all("SELECT DISTINCT user_id FROM plan_entries WHERE plan_date = ? AND kind IN ('" . implode("','", IO_ABSENT_KINDS) . "')", [$day]), 'user_id')), true); } catch (Throwable $e) { return []; }
}
/** Today's board: every member of staff with the first In, the last Out and the state (in · out · absent by the planning · none). */
function io_board(string $day): array {
    $by = []; foreach (all("SELECT e.*, s.name AS site_name FROM io_entries e LEFT JOIN io_sites s ON s.id = e.site_id WHERE e.local_day = ? AND e.status <> 'rejected' ORDER BY e.at_utc, e.id", [$day]) as $r) $by[(int)$r['user_id']][] = $r;
    $abs = io_absent_ids($day); $rem = io_remote_ids($day);
    $out = []; foreach (io_staff() as $uid => $name) { $rows = $by[$uid] ?? []; $in = null; $o = null; foreach ($rows as $r) { if ($r['kind'] === 'in' && !$in) $in = $r; if ($r['kind'] === 'out') $o = $r; }
        $lastK = $rows ? $rows[count($rows) - 1]['kind'] : null; $out[] = ['uid' => $uid, 'name' => $name, 'in' => $in, 'out' => $lastK === 'out' ? $o : null, 'state' => $lastK === 'in' ? 'in' : ($rows ? 'out' : (isset($abs[$uid]) ? 'absent' : 'none')), 'n' => count($rows), 'remote' => isset($rem[$uid])]; }
    return $out;
}
/** The In / Out figures of one person for a period (shared by the statistics and the yearly evaluation). $days: [day => punches]. */
function io_stats_calc(int $uid, array $days, string $from, string $end, string $today): array {
    $cal = function_exists('wc_user_calendar') ? wc_user_calendar($uid) : 'GR'; $wd = 0;
    for ($t = strtotime($from); $t <= strtotime($end); $t += 86400) { $d = date('Y-m-d', $t); if (function_exists('wc_day') ? wc_day($cal, $d)['workday'] : (date('N', $t) < 6)) $wd++; }
    $present = 0; $complete = 0; $punch = 0; $clean = 0; $f = array_fill_keys(IO_FLAGS, 0); $lateMin = 0; $ins = 0; $ontime = 0; $rej = 0;
    foreach ($days as $d => $list) {
        $has = false; $open = false; $firstIn = true;
        foreach ($list as $r) { if ($r['status'] === 'rejected') { $rej++; continue; } $has = true; $punch++; $fl = array_filter(explode(',', (string)$r['flags'])); if (!array_intersect($fl, IO_EXC)) $clean++; foreach ($fl as $x) if (isset($f[$x])) $f[$x]++;
            if ($r['kind'] === 'in') { $open = true; if ($firstIn) { $firstIn = false; $ins++; if (!in_array('late', $fl, true)) $ontime++; else { $c = function_exists('wc_day') ? wc_day($cal, $d) : null; if ($c && !empty($c['rule']['start_time'])) $lateMin += max(0, (int) round((strtotime('1970-01-01 ' . $r['local_time']) - strtotime('1970-01-01 ' . $c['rule']['start_time'])) / 60)); } } }
            else $open = false; }
        if ($has) { $present++; if (!$open || $d === $today) $complete++; }
    }
    return ['workdays' => $wd, 'present' => $present, 'complete' => $complete, 'punches' => $punch, 'clean' => $clean, 'flags' => $f, 'ins' => $ins, 'ontime' => $ontime, 'late_avg' => ($ins - $ontime) > 0 ? (int) round($lateMin / ($ins - $ontime)) : 0, 'rejected' => $rej,
        'consistency' => $wd ? (int) round(100 * min($complete, $wd) / $wd) : null, 'accuracy' => $punch ? (int) round(100 * $clean / $punch) : null, 'punctual' => $ins ? (int) round(100 * $ontime / $ins) : null];
}
/* ---- In / Out in the yearly evaluation (R97-189 shown · R97-193 scored) ---- */
const IO_EV_MIN_DAYS = 20;                                                   // fewer expected working days than this: shown, not yet scored
function io_ev_ok(): int { return max(50, min(100, io_set('io_ev_ok', 90))); }   // consistency from which nothing is deducted (%)
/** Working days of $uid between two dates that are covered by an approved day-type HR request (leave, sick, absence …) and have no In / Out — they are not expected days. */
function io_excused_days(int $uid, int $pid, string $from, string $to, array $days): int {
    if ($pid <= 0 || !function_exists('hr2_has') || !hr2_has()) return 0; $cal = function_exists('wc_user_calendar') ? wc_user_calendar($uid) : 'GR'; $seen = [];
    try { $rq = all('SELECT r.date_from, r.date_to FROM hr_requests r JOIN hr_leave_types t ON t.id = r.type_id WHERE r.person_id = ? AND r.status = "approved" AND t.unit = "day" AND t.kind <> "remote" AND r.date_to >= ? AND r.date_from <= ?', [$pid, $from, $to]); } catch (Throwable $e) { return 0; }
    foreach ($rq as $r) for ($t = strtotime(max((string)$r['date_from'], $from)); $t <= strtotime(min((string)$r['date_to'], $to)); $t += 86400) { $d = date('Y-m-d', $t); if (isset($seen[$d]) || isset($days[$d])) continue;
        if (function_exists('wc_day') ? wc_day($cal, $d)['workday'] : (date('N', $t) < 6)) $seen[$d] = 1; }
    return count($seen);
}
/** In / Out of one person in a year for the yearly evaluation. Null when the person has no entries in that year.
 *  Expected days = working days from the first entry of the year to today, less the days of approved leave / sick / absence without an entry.
 *  Consistency = days with a complete In and Out ÷ expected days. Below io_ev_ok() it costs one point of «Attendance & consistency» per started
 *  ten percentage points, at most three; with fewer than IO_EV_MIN_DAYS expected days it is shown and not scored. */
function io_year_figures(int $uid, int $year, int $pid = 0): ?array {
    if (!io_has() || $uid <= 0) return null; $from = "$year-01-01"; $to = "$year-12-31"; $today = date('Y-m-d');
    $first = (string) scalar('SELECT MIN(local_day) FROM io_entries WHERE user_id = ? AND local_day BETWEEN ? AND ?', [$uid, $from, $to]); if ($first === '') return null;
    $days = []; foreach (all('SELECT * FROM io_entries WHERE user_id = ? AND local_day BETWEEN ? AND ? ORDER BY at_utc, id', [$uid, $from, $to]) as $r) $days[(string)$r['local_day']][] = $r;
    $end = min($to, $today); $c = io_stats_calc($uid, $days, $first, $end, $today) + ['since' => $first];
    $c['excused'] = min($c['workdays'], io_excused_days($uid, $pid, $first, $end, $days)); $c['expected'] = $c['workdays'] - $c['excused'];
    $c['consistency'] = $c['expected'] ? (int) round(100 * min($c['complete'], $c['expected']) / $c['expected']) : null;
    $c['scored'] = $c['expected'] >= IO_EV_MIN_DAYS && $c['consistency'] !== null; $ok = io_ev_ok();
    $c['pen'] = $c['scored'] && $c['consistency'] < $ok ? min(3, (int) ceil(($ok - $c['consistency']) / 10)) : 0;
    return $c;
}
function io_year_text(array $a): string { $pc = fn($v) => $v === null ? '—' : $v . ' %';
    $s = !$a['scored'] ? t('io.ev_s_wait', ['n' => IO_EV_MIN_DAYS]) : ($a['pen'] ? t('io.ev_s_pen', ['n' => $a['pen']]) : t('io.ev_s_ok', ['p' => io_ev_ok()]));
    return t('io.ev_txt', ['c' => $pc($a['consistency']), 'a' => $pc($a['accuracy']), 'p' => $pc($a['punctual']), 'd' => min($a['complete'], $a['expected']), 'w' => $a['expected'], 'x' => $a['excused'], 's' => $s]); }
/** Statistics per person for a period (HR, CEO, General Manager). */
function io_stats(string $from, string $to): array {
    if (!io_stats_can()) throw new RuntimeException(t('err.noaccess'));
    $rows = all('SELECT * FROM io_entries WHERE local_day BETWEEN ? AND ? ORDER BY user_id, at_utc, id', [$from, $to]); $by = [];
    foreach ($rows as $r) $by[(int)$r['user_id']][(string)$r['local_day']][] = $r;
    $ot = []; foreach (all('SELECT user_id, status, SUM(minutes) m FROM io_overtime WHERE day BETWEEN ? AND ? GROUP BY user_id, status', [$from, $to]) as $r) $ot[(int)$r['user_id']][$r['status']] = (int)$r['m'];
    $today = date('Y-m-d'); $end = min($to, $today); $out = [];
    foreach (io_staff() as $uid => $name) {
        $c = io_stats_calc($uid, $by[$uid] ?? [], $from, $end, $today);
        if (!$c['punches'] && !$c['workdays']) continue;
        $out[] = ['uid' => $uid, 'name' => $name] + $c + ['ot_ok' => $ot[$uid]['approved'] ?? 0, 'ot_no' => $ot[$uid]['rejected'] ?? 0];
    }
    return $out;
}
/* ---- R97-266: monthly report of late arrivals and early leaves, with a note of HR on each person ---- */
function io_month_has(): bool { static $v = null; if ($v === null) { try { $v = io_has() && (bool) one("SHOW TABLES LIKE 'io_month_notes'"); } catch (Throwable $e) { $v = false; } } return $v; }
function io_month_ok(string $ym): string { return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym) ? $ym : date('Y-m'); }
/** One row per member of staff: late arrivals (first In after the start + tolerance) and early leaves (last Out of the day before the end − tolerance), in minutes against the work calendar. */
function io_month_report(string $ym): array {
    if (!io_stats_can()) throw new RuntimeException(t('err.noaccess')); $ym = io_month_ok($ym); $from = $ym . '-01'; $to = date('Y-m-t', strtotime($from)); $today = date('Y-m-d');
    $by = []; foreach (all("SELECT user_id, local_day, local_time, kind, flags FROM io_entries WHERE local_day BETWEEN ? AND ? AND status <> 'rejected' ORDER BY user_id, at_utc, id", [$from, $to]) as $r) $by[(int)$r['user_id']][(string)$r['local_day']][] = $r;
    $notes = []; if (io_month_has()) foreach (all('SELECT n.*, cu.full_name AS by_name FROM io_month_notes n LEFT JOIN customer_users cu ON cu.id = n.by_user_id WHERE n.ym = ?', [$ym]) as $n) $notes[(int)$n['user_id']] = $n;
    $sec = fn($t) => (int) strtotime('1970-01-01 ' . $t . ' UTC'); $out = [];
    foreach (io_staff() as $uid => $name) {
        $cal = function_exists('wc_user_calendar') ? wc_user_calendar($uid) : 'GR'; $late = []; $early = [];
        foreach ($by[$uid] ?? [] as $day => $list) {
            $rule = function_exists('wc_day') ? (wc_day($cal, $day)['rule'] ?? null) : null; $firstIn = null; foreach ($list as $r) if ($r['kind'] === 'in') { $firstIn = $r; break; } $last = $list[count($list) - 1];
            if ($firstIn && in_array('late', explode(',', (string)$firstIn['flags']), true)) $late[] = ['day' => $day, 'time' => substr((string)$firstIn['local_time'], 0, 5), 'min' => !empty($rule['start_time']) ? max(0, (int) round(($sec($firstIn['local_time']) - $sec($rule['start_time'])) / 60)) : 0];
            if ($day < $today && $last['kind'] === 'out' && in_array('early', explode(',', (string)$last['flags']), true)) $early[] = ['day' => $day, 'time' => substr((string)$last['local_time'], 0, 5), 'min' => !empty($rule['end_time']) ? max(0, (int) round(($sec($rule['end_time']) - $sec($last['local_time'])) / 60)) : 0];
        }
        $n = $notes[$uid] ?? null;
        $out[] = ['uid' => $uid, 'name' => $name, 'days' => count($by[$uid] ?? []), 'late' => $late, 'early' => $early, 'late_min' => array_sum(array_column($late, 'min')), 'early_min' => array_sum(array_column($early, 'min')), 'note' => (string)($n['note'] ?? ''), 'note_by' => (string)($n['by_name'] ?? ''), 'note_at' => (string)($n['updated_at'] ?? '')];
    }
    return $out;
}
/** HR writes the notes of the month; only changed notes are stored, an emptied note is removed. */
function io_month_notes_save(string $ym, array $notes): int {
    if (!io_month_has() || !function_exists('hr_can') || !hr_can()) throw new RuntimeException(t('err.noaccess')); $ym = io_month_ok($ym); $staff = io_staff(); $me = (int)(current_user()['id'] ?? 0); $n = 0;
    foreach ($notes as $uid => $txt) { $uid = (int)$uid; if (!isset($staff[$uid])) continue; $txt = mb_substr(trim((string)$txt), 0, 1000); $old = (string)(scalar('SELECT note FROM io_month_notes WHERE user_id = ? AND ym = ?', [$uid, $ym]) ?: '');
        if ($txt === $old) continue; $n++;
        if ($txt === '') q('DELETE FROM io_month_notes WHERE user_id = ? AND ym = ?', [$uid, $ym]);
        else q('INSERT INTO io_month_notes (user_id, ym, note, by_user_id) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE note = VALUES(note), by_user_id = VALUES(by_user_id)', [$uid, $ym, $txt, $me]); }
    return $n;
}
function io_month_sheets(string $ym, array $rows): array {
    $x = []; $list = fn(array $l) => implode('; ', array_map(fn($d) => date('d/m', strtotime($d['day'])) . ' ' . $d['time'] . ' (' . $d['min'] . ' min)', $l));
    foreach ($rows as $r) $x[] = [$r['name'], $r['days'], count($r['late']), $r['late_min'], $list($r['late']), count($r['early']), $r['early_min'], $list($r['early']), $r['note']];
    return [['name' => $ym, 'first' => true, 'header' => [t('io.th_person'), t('io.mr_days'), t('io.mr_late_n'), t('io.mr_late_min'), t('io.mr_late_days'), t('io.mr_early_n'), t('io.mr_early_min'), t('io.mr_early_days'), t('io.mr_note')], 'rows' => $x, 'widths' => [28, 8, 8, 10, 50, 8, 10, 50, 60]]];
}
/** A stored UTC date-time shown in the company's time zone. */
function io_fmt_utc(?string $utc): string { if (!$utc) return '—'; try { return (new DateTime($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(tz_app()))->format('d/m/Y H:i'); } catch (Throwable $e) { return (string)$utc; } }
function io_hm(int $min): string { return sprintf('%d:%02d', intdiv(max(0, $min), 60), max(0, $min) % 60); }
/** Shape of a punch for the apps. */
function io_row_api(array $r): array { return ['id' => (int)$r['id'], 'kind' => $r['kind'], 'at' => gmdate('c', strtotime($r['at_utc'] . ' UTC')), 'day' => $r['local_day'], 'time' => substr((string)$r['local_time'], 0, 5), 'lat' => $r['lat'] === null ? null : (float)$r['lat'], 'lng' => $r['lng'] === null ? null : (float)$r['lng'], 'acc' => $r['acc_m'] === null ? null : (int)$r['acc_m'],
    'site' => $r['site_name'] ?? null, 'dist' => $r['dist_m'] === null ? null : (int)$r['dist_m'], 'flags' => array_values(array_filter(explode(',', (string)$r['flags']))), 'status' => $r['status'], 'map' => io_map_url($r['lat'] === null ? null : (string)$r['lat'], $r['lng'] === null ? null : (string)$r['lng']), 'note' => $r['decide_note'] ?? null, 'late_sync' => (bool)$r['late_sync']]; }
/** What the apps show: state, today's working time, the punches of the last 14 days and the sites. */
function io_api_me(int $uid): array {
    $st = io_state($uid); $today = gmdate('Y-m-d', time() + (int) round((new DateTime('now', new DateTimeZone(tz_app())))->getOffset()));
    $cal = function_exists('wc_user_calendar') ? wc_user_calendar($uid) : 'GR'; $d = function_exists('wc_day') ? wc_day($cal, $today) : ['workday' => true, 'rule' => null];
    $rows = io_entries(['user' => $uid, 'from' => date('Y-m-d', strtotime('-14 days'))], 120);
    $c = io_consent($uid);
    return ['enabled' => io_has(), 'consent' => ['accepted' => io_consent_ok($uid), 'version' => IO_CONSENT_VER, 'at' => $c ? gmdate('c', strtotime($c['accepted_at'] . ' UTC')) : null, 'title' => t('io.c_title'), 'text' => t('io.c_text'), 'accept' => t('io.c_accept')], 'state' => $st['state'], 'remote_today' => io_remote_day($uid, $today), 'home_ack_pending' => (bool)(($ha_ = io_home_ack($uid)) && !$ha_['ack_at']), 'since' => $st['last'] ? gmdate('c', strtotime($st['last']['at_utc'] . ' UTC')) : null,
        'schedule' => ['workday' => (bool)$d['workday'], 'start' => !empty($d['rule']['start_time']) ? substr((string)$d['rule']['start_time'], 0, 5) : null, 'end' => !empty($d['rule']['end_time']) ? substr((string)$d['rule']['end_time'], 0, 5) : null, 'tolerance_min' => io_tol()],
        'sites' => array_map(fn($s) => ['id' => (int)$s['id'], 'name' => $s['name'], 'lat' => (float)$s['lat'], 'lng' => (float)$s['lng'], 'radius_m' => (int)$s['radius_m']], io_sites()),
        'overtime' => (function () use ($uid) { $b = io_ot_balance($uid); return ['accepted_min' => $b['total'], 'settled_min' => $b['settled'], 'open_min' => $b['open'], 'open_pay_min' => $b['open_pay'], 'open_toil_min' => $b['open_toil']]; })(),   // R97-319
        'entries' => array_map('io_row_api', $rows)];
}
