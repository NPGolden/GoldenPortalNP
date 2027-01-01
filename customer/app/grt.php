<?php
/**
 * GAS-CP-R97-398 — Wishes to contacts for a name day or a birthday.
 * One personal e-mail per contact and occasion, read by a person before it leaves, sent from the mailbox of the relationship owner
 * (by the owner, or by an assistant on the owner's behalf), from a small library of plain templates. The age is never mentioned.
 */
const GRT_KINDS = ['nameday', 'birthday'];
const GRT_LANGS = ['el' => 'Ελληνικά', 'en' => 'English', 'it' => 'Italiano'];
const GRT_TONES = ['friendly', 'formal'];
/** Built-in templates: [language][occasion][tone] = [subject, body]. Places: {name} how the person is addressed, {sender} who signs, {company} Golden A/S. */
const GRT_DEFAULT = [
  'el' => [
    'nameday'  => ['friendly' => ['Χρόνια πολλά!', "{name}, χρόνια πολλά για τη γιορτή σου!\n\nΝα είσαι πάντα καλά, με υγεία και χαρά, εσύ και οι αγαπημένοι σου.\n\nΜε εκτίμηση,\n{sender}\n{company}"],
                   'formal'   => ['Χρόνια πολλά για την ονομαστική σας εορτή', "{name}, χρόνια πολλά για την ονομαστική σας εορτή.\n\nΣας εύχομαι υγεία, προσωπική και οικογενειακή ευτυχία και κάθε επιτυχία.\n\nΜε εκτίμηση,\n{sender}\n{company}"]],
    'birthday' => ['friendly' => ['Χρόνια πολλά για τα γενέθλιά σου!', "{name}, χρόνια πολλά για τα γενέθλιά σου!\n\nΝα έχεις μια υπέροχη χρονιά, με υγεία και ό,τι επιθυμείς.\n\nΜε εκτίμηση,\n{sender}\n{company}"],
                   'formal'   => ['Χρόνια πολλά για τα γενέθλιά σας', "{name}, χρόνια πολλά για τα γενέθλιά σας.\n\nΣας εύχομαι υγεία, ευτυχία και μια χρονιά γεμάτη επιτυχίες.\n\nΜε εκτίμηση,\n{sender}\n{company}"]],
  ],
  'en' => [
    'nameday'  => ['friendly' => ['Happy name day!', "Dear {name},\n\nHappy name day! I wish you health, joy and every success, to you and your family.\n\nWarm regards,\n{sender}\n{company}"],
                   'formal'   => ['Best wishes on your name day', "Dear {name},\n\nPlease accept my best wishes on your name day. I wish you health, happiness and continued success.\n\nKind regards,\n{sender}\n{company}"]],
    'birthday' => ['friendly' => ['Happy birthday!', "Dear {name},\n\nHappy birthday! I wish you a wonderful year ahead, with health and everything you hope for.\n\nWarm regards,\n{sender}\n{company}"],
                   'formal'   => ['Best wishes on your birthday', "Dear {name},\n\nPlease accept my best wishes on your birthday. I wish you health, happiness and a successful year ahead.\n\nKind regards,\n{sender}\n{company}"]],
  ],
  'it' => [
    'nameday'  => ['friendly' => ['Buon onomastico!', "Caro/a {name},\n\nbuon onomastico! Ti auguro salute, serenità e ogni successo, a te e alla tua famiglia.\n\nUn caro saluto,\n{sender}\n{company}"],
                   'formal'   => ['Auguri di buon onomastico', "Gentile {name},\n\nLe porgo i miei migliori auguri di buon onomastico, con l’augurio di salute, serenità e successo.\n\nCordiali saluti,\n{sender}\n{company}"]],
    'birthday' => ['friendly' => ['Buon compleanno!', "Caro/a {name},\n\nbuon compleanno! Ti auguro un anno splendido, in salute e con tutto ciò che desideri.\n\nUn caro saluto,\n{sender}\n{company}"],
                   'formal'   => ['Auguri di buon compleanno', "Gentile {name},\n\nLe porgo i miei migliori auguri di buon compleanno, con l’augurio di salute, serenità e un anno di successi.\n\nCordiali saluti,\n{sender}\n{company}"]],
  ],
];
/** The transport of a command-line test (never reachable from a web request): [callable, mail domain] or null. */
function grt_test(): ?array { return PHP_SAPI === 'cli' && isset($GLOBALS['grt_test_mailer']) && is_callable($GLOBALS['grt_test_mailer']) ? [$GLOBALS['grt_test_mailer'], (string)($GLOBALS['grt_test_domain'] ?? 'demo.test')] : null; }
function grt_send_on(): bool { return grt_test() !== null || (function_exists('em_send_on') && em_send_on()); }
function grt_has(): bool { static $h = null; if ($h === null) { try { $h = function_exists('ct_has') && ct_has() && (bool) scalar("SHOW TABLES LIKE 'ct_greetings'"); } catch (Throwable $e) { $h = false; } } return $h; }
/** Wishes one person may send in 24 hours (R97-399). */
const GRT_PER_DAY = 50;
function grt_ng_has(): bool { static $h = null; if ($h === null) { try { $h = grt_has() && (bool) scalar("SHOW COLUMNS FROM contacts LIKE 'no_greet_at'"); } catch (Throwable $e) { $h = false; } } return $h; }
/** R97-399: «No greetings» is set or removed in one place, so that who did it, when and why always stays on the contact and in its notes. */
function grt_no_greet_set(int $cid, bool $on, string $why): bool {
    $u = current_user(); $cur = one('SELECT no_greet FROM contacts WHERE id = ?', [$cid]); if (!$cur || (bool)$cur['no_greet'] === $on) return false;
    $why = mb_substr(trim(preg_replace('/\s+/u', ' ', $why) ?? ''), 0, 200);
    if (grt_ng_has()) q('UPDATE contacts SET no_greet = ?, no_greet_at = NOW(), no_greet_by = ?, no_greet_by_name = ?, no_greet_why = ? WHERE id = ?', [$on ? 1 : 0, (int)$u['id'], (string)$u['full_name'], $why !== '' ? $why : null, $cid]);
    else q('UPDATE contacts SET no_greet = ? WHERE id = ?', [$on ? 1 : 0, $cid]);
    try { q('INSERT INTO contact_notes (contact_id, author_id, body) VALUES (?,?,?)', [$cid, (int)$u['id'], t($on ? 'grt.ng_note_on' : 'grt.ng_note_off', ['w' => $why])]); } catch (Throwable $e) {}
    return true;
}
/** The button in the notes of a contact: the person asked not to be written to. */
function grt_no_greet_from_post(): int {
    require_staff(); $cid = (int)($_POST['id'] ?? 0); $c = ct_load($cid); if (!$c) throw new RuntimeException(t('err.notfound'));
    grt_no_greet_set($cid, true, t('grt.ng_why_asked')); return $cid;
}
/** Management: CEO, General Manager, Owner. They keep the templates and name the assistants. */
function grt_admin(): bool { return is_staff() && function_exists('mgmt_can') && mgmt_can(); }
/** People named by Management who may send wishes on behalf of a relationship owner. */
function grt_assistants(): array { static $a = null; if ($a === null) $a = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) cp_setting('grt_assistants', '')))))); return $a; }
function grt_default_owner(): int { return (int) cp_setting('grt_default_owner', '0'); }
function grt_is_assistant(): bool { $u = current_user(); return $u && in_array((int)$u['id'], grt_assistants(), true); }
/** May send wishes at all: Sales, Management and the named assistants. */
function grt_can(): bool { static $v = null; if ($v === null) $v = is_staff() && grt_has() && (grt_admin() || grt_is_assistant() || (function_exists('col_flag') && col_flag('can_sales'))); return $v; }
/** Templates in force: the saved ones over the built-in ones. */
function grt_templates(): array {
    static $t = null; if ($t !== null) return $t; $t = GRT_DEFAULT; $s = json_decode((string) cp_setting('grt_tpl', ''), true);
    if (is_array($s)) foreach ($t as $l => $ks) foreach ($ks as $k => $ts) foreach ($ts as $tone => $d) { $x = $s[$l][$k][$tone] ?? null; if (is_array($x) && trim((string)($x[0] ?? '')) !== '' && trim((string)($x[1] ?? '')) !== '') $t[$l][$k][$tone] = [(string)$x[0], (string)$x[1]]; }
    return $t;
}
function grt_tpl_save_from_post(): void {
    if (!grt_admin()) throw new RuntimeException(t('err.noaccess')); $o = [];
    foreach (GRT_DEFAULT as $l => $ks) foreach ($ks as $k => $ts) foreach ($ts as $tone => $d) { $s = mb_substr(trim((string)($_POST['s'][$l][$k][$tone] ?? '')), 0, 150); $b = mb_substr(trim(str_replace("\r", '', (string)($_POST['b'][$l][$k][$tone] ?? ''))), 0, 2000); if ($s !== '' && $b !== '' && [$s, $b] !== $d) $o[$l][$k][$tone] = [$s, $b]; }
    cp_setting_set('grt_tpl', $o ? json_encode($o, JSON_UNESCAPED_UNICODE) : '');
    $ok = array_map('intval', array_column(all("SELECT id FROM customer_users WHERE is_active = 1 AND role IN ('staff','admin')"), 'id'));
    cp_setting_set('grt_assistants', implode(',', array_values(array_intersect(array_unique(array_map('intval', (array)($_POST['assistants'] ?? []))), $ok))));
    $d = (int)($_POST['default_owner'] ?? 0); cp_setting_set('grt_default_owner', in_array($d, $ok, true) ? (string)$d : '0');
}
/** Greek vocative of a first name written in Greek (Χρήστος → Χρήστο, Αλέξανδρος → Αλέξανδρε, Γιάννης → Γιάννη, Κώστας → Κώστα); other names stay as they are. A proposal — the sender can change it. */
function grt_vocative(string $n): string {
    if (!preg_match('/\p{Greek}/u', $n)) return $n;
    if (preg_match('/^(.*)(ος|ός)$/u', $n, $m)) { $stem = $m[1]; if ($m[2] === 'ός') return $stem . 'έ';
        $v = preg_match_all('/[αεηιουωάέήίόύώϊϋΐΰ]+/u', $stem, $mm); $acc = []; foreach ($mm[0] as $i => $syl) if (preg_match('/[άέήίόύώΐΰ]/u', $syl)) $acc[] = $i;
        $fromEnd = $acc ? ($v - end($acc)) : 0;   /* syllables of the stem after the accented one: 1 = accent two syllables before the ending (Αλέξανδρ-ος) */
        return $stem . (($fromEnd >= 2 || preg_match('/(ίν|άν)$/u', $stem)) ? 'ε' : 'ο'); }
    if (preg_match('/^(.*)(ης|ής|ας|άς|ες|ές|ούς)$/u', $n, $m)) return $m[1] . mb_substr($m[2], 0, mb_strlen($m[2]) - 1);
    return $n;
}
function grt_first_name(string $full): string { $p = preg_split('/\s+/u', trim($full)) ?: []; return (string)($p[0] ?? ''); }
/** Language proposed for a contact: the one used last time, the newsletter language, Greek when the name is written in Greek, else English. */
function grt_lang(array $c): string { foreach ([(string)($c['greet_lang'] ?? ''), (string)($c['nl_lang'] ?? '')] as $l) if (isset(GRT_LANGS[$l])) return $l; return preg_match('/\p{Greek}/u', (string)$c['full_name']) ? 'el' : 'en'; }
function grt_address_as(array $c, string $lang): string { $g = trim((string)($c['greet_name'] ?? '')); if ($g !== '') return $g; $f = grt_first_name((string)$c['full_name']); return $lang === 'el' ? grt_vocative($f) : $f; }
/** [subject, body] of the template with the places filled. */
function grt_text(string $lang, string $kind, string $tone, string $name, string $sender): array {
    $t = grt_templates()[$lang][$kind][$tone] ?? GRT_DEFAULT['en']['nameday']['friendly']; $r = ['{name}' => $name, '{sender}' => $sender, '{company}' => 'Golden A/S'];
    return [strtr($t[0], $r), strtr($t[1], $r)];
}
/** Wishes already sent: ["contact:kind:year" => row]. */
function grt_sent_map(array $contactIds): array {
    $o = []; if (!$contactIds || !grt_has()) return $o;
    foreach (all('SELECT * FROM ct_greetings WHERE contact_id IN (' . implode(',', array_map('intval', $contactIds)) . ') AND yr >= ?', [(int)date('Y') - 1]) as $r) $o[(int)$r['contact_id'] . ':' . $r['kind'] . ':' . (int)$r['yr']] = $r;
    return $o;
}
/**
 * From whose mailbox would I send to this contact, or why not.
 * Owner of the contact → own mailbox. Assistant → the owner's mailbox, on the owner's behalf (the default owner when the contact has none). Management → own mailbox always.
 * Sales → own mailbox for contacts without an owner or their own. Returns ['ok' => bool, 'why' => key, 'from' => user row|null, 'behalf' => bool].
 */
function grt_route(array $c): array {
    $u = current_user(); $me = (int)($u['id'] ?? 0); $no = fn(string $w, ?array $f = null) => ['ok' => false, 'why' => $w, 'from' => $f, 'behalf' => false];
    if (!grt_can()) return $no('noaccess'); if (!empty($c['no_greet'])) return $no('no_greet');
    $to = trim((string)($c['email'] ?? '')); if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) return $no('no_email');
    if (!grt_send_on()) return $no('send_off');
    $owner = (int)($c['owner_id'] ?? 0); $ownerRow = $owner ? one("SELECT id, full_name, email FROM customer_users WHERE id = ? AND is_active = 1 AND role IN ('staff','admin')", [$owner]) : null;
    $mine = ['id' => $me, 'full_name' => (string)$u['full_name'], 'email' => (string)$u['email']];
    if ($ownerRow && (int)$ownerRow['id'] === $me) $from = $mine;
    elseif (grt_is_assistant()) { $b = $ownerRow ?: (($d = grt_default_owner()) ? one("SELECT id, full_name, email FROM customer_users WHERE id = ? AND is_active = 1", [$d]) : null); if (!$b) return $no('no_owner'); $from = $b; }
    elseif (grt_admin()) $from = $mine;
    elseif (!$ownerRow) $from = $mine;
    else return $no('other_owner', $ownerRow);
    $dom = ($tt_ = grt_test()) ? $tt_[1] : strtolower((string) substr((string) strrchr((string) cfg('graph.from'), '@'), 1)); $mb = strtolower(trim((string)$from['email']));
    if ($dom === '' || !filter_var($mb, FILTER_VALIDATE_EMAIL) || !str_ends_with($mb, '@' . $dom)) return $no('no_mailbox', $from);
    return ['ok' => true, 'why' => '', 'from' => $from, 'behalf' => (int)$from['id'] !== $me];
}
/** The occasion of a contact this year / next (date inside −3 … +45 days), or null. */
function grt_occasion(array $c, string $kind): ?array {
    $md = $kind === 'birthday' ? ($c['birthday'] ? substr((string)$c['birthday'], 5) : null) : ($c['nameday_md'] ?: null); if (!$md) return null;
    foreach ([(int)date('Y') - 1, (int)date('Y'), (int)date('Y') + 1] as $y) { $d = $y . '-' . $md; if (!checkdate((int)substr($md, 0, 2), (int)substr($md, 3, 2), $y)) $d = $y . '-02-28'; $diff = (int) round((strtotime($d) - strtotime(date('Y-m-d'))) / 86400); if ($diff >= -3 && $diff <= 45) return ['date' => $d, 'yr' => $y, 'days' => $diff]; }
    return null;
}
/** The celebrations of today (and up to $back days ago) that I can still send, soonest first — the queue of «Prepare all». */
function grt_queue(int $ahead = 0, int $back = 1): array {
    if (!grt_can()) return []; $o = []; $ids = [];
    $rows = all('SELECT ct.* FROM contacts ct WHERE ct.is_active = 1' . ct_lock_sql('ct') . ' AND ct.no_greet = 0 AND ct.email IS NOT NULL AND (ct.birthday IS NOT NULL OR ct.nameday_md IS NOT NULL)');
    foreach ($rows as $c) { if (function_exists('ctp_use')) ctp_use($c, 'wish');   /* R97-463 */ foreach (GRT_KINDS as $k) { $oc = grt_occasion($c, $k); if ($oc && $oc['days'] <= $ahead && $oc['days'] >= -$back) { $o[] = ['c' => $c, 'kind' => $k] + $oc; $ids[(int)$c['id']] = 1; } } }
    $sent = grt_sent_map(array_keys($ids)); $o = array_values(array_filter($o, fn($x) => !isset($sent[(int)$x['c']['id'] . ':' . $x['kind'] . ':' . $x['yr']]) && grt_route($x['c'])['ok']));
    usort($o, fn($a, $b) => [$a['days'], $a['c']['full_name']] <=> [$b['days'], $b['c']['full_name']]);
    return $o;
}
/** R97-459: the limit that stops a person now (40 e-mails an hour, 50 wishes in 24 hours), as a message — or null. */
function grt_limit_msg(int $uid): ?string {
    if (function_exists('em_sent_has') && em_sent_has() && (int) scalar('SELECT COUNT(*) FROM em_sent WHERE user_id = ? AND created_at > (NOW() - INTERVAL 1 HOUR)', [$uid]) >= EM_SEND_PER_HOUR) return t('em.send_rate');
    if ((int) scalar('SELECT COUNT(*) FROM ct_greetings WHERE user_id = ? AND sent_at > (NOW() - INTERVAL 24 HOUR)', [$uid]) >= GRT_PER_DAY) return t('grt.e_day', ['n' => GRT_PER_DAY]);
    return null;
}
/**
 * One wish placed as a draft in the Outlook of the route: recorded once per contact, occasion and year, logged, written in the notes of the contact.
 * The single place where a wish is prepared — the message page (grt_send) and the selection of the list (grt_bulk, R97-459) both end here, so every check holds for both.
 */
function grt_place(array $c, string $kind, string $lang, string $tone, string $as, string $subject, string $body): array {
    $u = current_user(); $cid = (int)$c['id'];
    $r = grt_route($c); if (!$r['ok']) throw new RuntimeException(t('grt.why_' . $r['why'], ['n' => (string)($r['from']['full_name'] ?? '')]));
    $oc = grt_occasion($c, $kind); if (!$oc) throw new RuntimeException(t('grt.e_no_occasion'));
    if (scalar('SELECT 1 FROM ct_greetings WHERE contact_id = ? AND kind = ? AND yr = ?', [$cid, $kind, $oc['yr']])) throw new RuntimeException(t('grt.e_sent'));
    $subject = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $subject) ?? ''), 0, 200); $body = mb_substr(trim(str_replace("\r", '', $body)), 0, 4000); if ($subject === '' || mb_strlen($body) < 10) throw new RuntimeException(t('grt.e_empty'));
    if (preg_match('/\{(name|sender|company)\}/', $subject . $body)) throw new RuntimeException(t('grt.e_place'));
    if (!isset(GRT_LANGS[$lang])) $lang = grt_lang($c); if (!in_array($tone, GRT_TONES, true)) $tone = 'friendly'; $as = mb_substr(trim($as), 0, 60);
    $uid = (int)$u['id']; $mailbox = strtolower(trim((string)$r['from']['email']));
    if (($lm = grt_limit_msg($uid)) !== null) throw new RuntimeException($lm);
    /* the record first: its unique key is what stops two people sending the same wish at the same moment */
    try { q('INSERT INTO ct_greetings (contact_id, kind, yr, lang, tone, subject, mailbox, from_user_id, from_name, user_id, user_name, sent_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW())', [$cid, $kind, $oc['yr'], $lang, $tone, $subject, $mailbox, (int)$r['from']['id'], (string)$r['from']['full_name'], $uid, (string)$u['full_name']]); $gid = (int) db()->lastInsertId(); }
    catch (Throwable $e) { throw new RuntimeException(t('grt.e_sent')); }
    /* R97-401: nothing leaves from here. The wish is placed in the Drafts of the Outlook of the sender, who reads it there and presses Send himself. */
    if ($tt_ = grt_test()) { $res = ($tt_[0])($mailbox, (string)$r['from']['full_name'], [strtolower(trim((string)$c['email']))], [], $subject, em_html($body), []); }
    else $res = cp_graph_create_draft($mailbox, [strtolower(trim((string)$c['email']))], [], $subject, em_html($body), []);
    [$ok, $code, $err] = $res; $link = (string)($res[3] ?? '');
    if (function_exists('em_sent_has') && em_sent_has()) { try { q('INSERT INTO em_sent (user_id, mailbox, to_list, cc_list, subject, n_atts, bytes, ok, note, ip) VALUES (?,?,?,?,?,?,?,?,?,?)', [$uid, $mailbox, (string)$c['email'], null, $subject, 0, 0, $ok ? 1 : 0, $ok ? ($r['behalf'] ? 'wishes draft on behalf' : 'wishes draft') : mb_substr('draft ' . $code . ' ' . $err, 0, 200), mb_substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)]); } catch (Throwable $e) {} }
    if (!$ok) { q('DELETE FROM ct_greetings WHERE id = ?', [$gid]); throw new RuntimeException(t($code === 403 ? 'em.odraft_denied' : ($code === 404 ? 'em.send_denied' : 'em.odraft_fail'), ['m' => $mailbox])); }
    q('UPDATE contacts SET greet_name = ?, greet_lang = ?, greet_tone = ? WHERE id = ?', [$as !== '' ? $as : null, $lang, $tone, $cid]);
    try { q('INSERT INTO contact_notes (contact_id, author_id, body) VALUES (?,?,?)', [$cid, $uid, t('grt.note_' . $kind, ['y' => $oc['yr'], 'f' => (string)$r['from']['full_name']]) . ($r['behalf'] ? ' ' . t('grt.note_by', ['n' => (string)$u['full_name']]) : '')]); } catch (Throwable $e) {}
    if ($r['behalf'] && function_exists('nf_push')) { try { nf_push([(int)$r['from']['id']], 'ct:greet', 'grt:' . $gid, t('grt.nf_behalf', ['n' => (string)$u['full_name'], 'c' => (string)$c['full_name']]), $subject, url('contact', ['id' => $cid]), $uid, (string)$u['full_name']); } catch (Throwable $e) {} }
    if (function_exists('cache_bump_later')) cache_bump_later('eng');
    return ['contact' => $c, 'from' => $r['from'], 'behalf' => $r['behalf'], 'link' => $link];
}
/** POST grt_send → the message read on the page is placed as a draft. */
function grt_send_from_post(): array {
    require_staff(); $cid = (int)($_POST['id'] ?? 0); $kind = in_array($_POST['kind'] ?? '', GRT_KINDS, true) ? (string)$_POST['kind'] : 'nameday';
    $c = ct_load($cid); if (!$c || empty($c['is_active'])) throw new RuntimeException(t('err.notfound')); $c += one('SELECT owner_id, no_greet, greet_name, greet_lang, greet_tone FROM contacts WHERE id = ?', [$cid]) ?: []; if (function_exists('ctp_use')) ctp_use($c, 'wish');   /* R97-463: the address named for wishes */
    return grt_place($c, $kind, (string)($_POST['lang'] ?? ''), (string)($_POST['tone'] ?? ''), (string)($_POST['address_as'] ?? ''), (string)($_POST['subject'] ?? ''), (string)($_POST['body'] ?? ''));
}
/** Most wishes one press of the selection may prepare (the limit of 24 hours). */
const GRT_BULK_MAX = 50;
/**
 * R97-459 — POST grt_bulk: the contacts ticked on the list, one personal e-mail each from the template, all placed as drafts.
 * items[] = "contact:kind". Language: the chosen one, or the one proposed for each contact. Tone: the chosen one, or the one used last time for each contact (friendly when none).
 * Each wish passes through grt_place(), so access, owner, «no greetings», one per occasion and year and the limits are checked per contact. Stops at the first limit.
 * Returns ['done' => n, 'from' => [names], 'skipped' => [[name, why]], 'stop' => message|null].
 */
function grt_bulk_from_post(): array {
    require_staff(); if (!grt_can()) throw new RuntimeException(t('grt.why_noaccess'));
    $items = array_values(array_unique(array_filter(array_map('strval', (array)($_POST['items'] ?? [])), fn($x) => (bool) preg_match('/^\d{1,10}:(nameday|birthday)$/', $x))));
    if (!$items) throw new RuntimeException(t('grt.bulk_none'));
    $langAll = isset(GRT_LANGS[$_POST['lang'] ?? '']) ? (string)$_POST['lang'] : ''; $toneAll = in_array($_POST['tone'] ?? '', GRT_TONES, true) ? (string)$_POST['tone'] : '';
    $out = ['done' => 0, 'from' => [], 'skipped' => [], 'stop' => null]; $uid = (int)current_user()['id']; @set_time_limit(180);
    foreach ($items as $i => $it) {
        if ($i >= GRT_BULK_MAX) { $out['stop'] = t('grt.e_day', ['n' => GRT_PER_DAY]); break; }
        if (($lm = grt_limit_msg($uid)) !== null) { $out['stop'] = $lm; break; }
        [$cid, $kind] = explode(':', $it); $cid = (int)$cid; $c = ct_load($cid); if (!$c || empty($c['is_active'])) { $out['skipped'][] = ['#' . $cid, t('err.notfound')]; continue; }
        $c += one('SELECT owner_id, no_greet, greet_name, greet_lang, greet_tone FROM contacts WHERE id = ?', [$cid]) ?: []; if (function_exists('ctp_use')) ctp_use($c, 'wish');   /* R97-463: the address named for wishes */
        try {
            $r = grt_route($c); if (!$r['ok']) throw new RuntimeException(t('grt.why_' . $r['why'], ['n' => (string)($r['from']['full_name'] ?? '')]));
            $lang = $langAll !== '' ? $langAll : grt_lang($c); $tone = $toneAll !== '' ? $toneAll : (in_array($c['greet_tone'] ?? '', GRT_TONES, true) ? (string)$c['greet_tone'] : 'friendly');
            $as = grt_address_as($c, $lang); [$subj, $body] = grt_text($lang, $kind, $tone, $as, (string)$r['from']['full_name']);
            /* the form of address is kept on the contact only when it was written by a person, never the proposal of the portal */
            $res = grt_place($c, $kind, $lang, $tone, trim((string)($c['greet_name'] ?? '')), $subj, $body);
            $out['done']++; $out['from'][(string)$res['from']['full_name']] = 1;
        } catch (RuntimeException $e) { $out['skipped'][] = [(string)$c['full_name'], $e->getMessage()]; }
    }
    $out['from'] = array_keys($out['from']); return $out;
}
/** R97-401: the draft was deleted in Outlook by mistake — the record is removed so that the wish can be prepared again. Written in the notes of the contact. */
function grt_redo_from_post(): array {
    require_staff(); $u = current_user(); $cid = (int)($_POST['id'] ?? 0); $kind = in_array($_POST['kind'] ?? '', GRT_KINDS, true) ? (string)$_POST['kind'] : 'nameday';
    $c = ct_load($cid); if (!$c) throw new RuntimeException(t('err.notfound')); $c += one('SELECT owner_id, no_greet, greet_name, greet_lang, greet_tone FROM contacts WHERE id = ?', [$cid]) ?: []; if (function_exists('ctp_use')) ctp_use($c, 'wish');   /* R97-463: the address named for wishes */
    $r = grt_route($c); if (!$r['ok']) throw new RuntimeException(t('grt.why_' . $r['why'], ['n' => (string)($r['from']['full_name'] ?? '')]));
    $oc = grt_occasion($c, $kind); if (!$oc) throw new RuntimeException(t('grt.e_no_occasion'));
    $g = one('SELECT id FROM ct_greetings WHERE contact_id = ? AND kind = ? AND yr = ?', [$cid, $kind, $oc['yr']]); if (!$g) return [$cid, $kind];
    q('DELETE FROM ct_greetings WHERE id = ?', [(int)$g['id']]);
    try { q('INSERT INTO contact_notes (contact_id, author_id, body) VALUES (?,?,?)', [$cid, (int)$u['id'], t('grt.note_redo', ['y' => $oc['yr']])]); } catch (Throwable $e) {}
    return [$cid, $kind];
}
/** Daily job, once a day after 08:00: every relationship owner (the default owner for contacts without one) and every assistant is told how many contacts celebrate today. */
function grt_daily(): string {
    if (!grt_has() || !function_exists('nf_push')) return 'grt off'; $now = new DateTime('now', new DateTimeZone(function_exists('tz_app') ? tz_app() : 'UTC')); $day = $now->format('Y-m-d');
    if ((int)$now->format('G') < 8 || cp_setting('grt_day', '') === $day) return 'grt —'; cp_setting_set('grt_day', $day);
    $md = substr($day, 5); $by = []; $def = grt_default_owner();
    foreach (all("SELECT ct.id, ct.owner_id, ct.birthday, ct.nameday_md FROM contacts ct WHERE ct.is_active = 1" . (function_exists('ct_lock_has') && ct_lock_has() ? ' AND ct.is_locked = 0' : '') . " AND ct.no_greet = 0 AND ct.email IS NOT NULL AND (ct.nameday_md = ? OR DATE_FORMAT(ct.birthday, '%m-%d') = ?)", [$md, $md]) as $c) { $o = (int)$c['owner_id'] ?: $def; if ($o) $by[$o] = ($by[$o] ?? 0) + 1; }
    $n = 0; $total = array_sum($by);
    foreach ($by as $uid => $k) $n += (int) nf_push([$uid], 'ct:greet_due', 'grt:due:' . $uid . ':' . $day, t('grt.nf_today', ['n' => $k]), null, url('greetings'), null, null);
    if ($total) foreach (array_diff(grt_assistants(), array_keys($by)) as $a) $n += (int) nf_push([$a], 'ct:greet_due', 'grt:due:' . $a . ':' . $day, t('grt.nf_today', ['n' => $total]), null, url('greetings'), null, null);
    return 'grt ' . $n;
}
function grt_handle_action(string $action): bool {
    if (!in_array($action, ['grt_send', 'grt_tpl_save', 'grt_no_greet', 'grt_redo', 'grt_bulk'], true)) return false;
    if ($action === 'grt_bulk') {   /* R97-459 */
        $back = array_filter(['who' => in_array($_POST['who'] ?? '', ['mine'], true) ? 'mine' : '', 'st' => in_array($_POST['st'] ?? '', ['open', 'sent'], true) ? (string)$_POST['st'] : '', 'days' => in_array((int)($_POST['days'] ?? 0), [7, 45], true) ? (int)$_POST['days'] : '', '_r' => uniqid()]);
        try { $o = grt_bulk_from_post();
            if ($o['done']) flash('good', t('grt.bulk_ok', ['n' => $o['done'], 'f' => implode(', ', $o['from'])]));
            if ($o['skipped']) flash('bad', t('grt.bulk_skip', ['n' => count($o['skipped']), 'l' => implode(' · ', array_map(fn($x) => $x[0] . ' — ' . $x[1], array_slice($o['skipped'], 0, 12))) . (count($o['skipped']) > 12 ? ' …' : '')]));
            if ($o['stop'] !== null) flash('bad', t('grt.bulk_stop', ['m' => $o['stop']]));
        } catch (RuntimeException $e) { flash('bad', $e->getMessage()); }
        redirect('greetings', $back); return true; }
    if ($action === 'grt_redo') { try { [$cid, $kind] = grt_redo_from_post(); redirect('greetings', ['id' => $cid, 'kind' => $kind, '_r' => uniqid()]); } catch (RuntimeException $e) { flash('bad', $e->getMessage()); redirect('greetings', ['_r' => uniqid()]); } return true; }
    if ($action === 'grt_no_greet') { try { $cid = grt_no_greet_from_post(); flash('good', t('grt.ng_done')); redirect('contact', ['id' => $cid, '_r' => uniqid()]); } catch (RuntimeException $e) { flash('bad', $e->getMessage()); redirect('contacts'); } return true; }
    try {
        if ($action === 'grt_tpl_save') { grt_tpl_save_from_post(); flash('good', t('ism.saved')); redirect('greetings', ['tab' => 'tpl', '_r' => uniqid()]); }
        $r = grt_send_from_post(); flash('good', t('grt.sent_ok', ['n' => (string)$r['contact']['full_name'], 'f' => (string)$r['from']['full_name']])); if ($r['link'] !== '' && !$r['behalf'] && preg_match('~^https://outlook\.(office|office365|live)\.com/~', $r['link'])) $_SESSION['grt_link'] = $r['link'];
        if (!empty($_POST['queue'])) { $q = grt_queue(); if ($q) redirect('greetings', ['id' => (int)$q[0]['c']['id'], 'kind' => $q[0]['kind'], 'queue' => 1, '_r' => uniqid()]); }
        redirect('greetings', ['_r' => uniqid()]);
    } catch (RuntimeException $e) { flash('bad', $e->getMessage()); redirect('greetings', array_filter(['id' => (int)($_POST['id'] ?? 0), 'kind' => (string)($_POST['kind'] ?? ''), 'tab' => $action === 'grt_tpl_save' ? 'tpl' : '', '_r' => uniqid()])); }
    return true;
}
