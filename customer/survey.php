<?php
/**
 * Satisfaction questionnaire — public page (GAS-CP-R97-405). No portal account, no portal session, no cookie.
 *   GET  survey.php?t=<token>[&l=en|el|it]   the questionnaire
 *   POST survey.php?t=<token>                the answer (once): a[<question id>] = mark, score, yes / no or statement · comment · contact_me
 * The questions are read from the table crm_survey_questions (changed by the managers on CRM › Satisfaction › Questions).
 * The token is 40 random letters / digits and only its SHA-256 is stored. 60 requests per address per minute.
 * The page shows nothing of the portal: the name of the person asked, the subject of the question and the form.
 */
declare(strict_types=1);
error_reporting(E_ALL); ini_set('display_errors', '0');
if (is_dir(__DIR__ . '/storage') && is_writable(__DIR__ . '/storage')) { ini_set('log_errors', '1'); ini_set('error_log', __DIR__ . '/storage/php-errors.log'); }
ini_set('session.use_cookies', '0'); ini_set('session.use_only_cookies', '0'); ini_set('session.cache_limiter', '');
// the same modules as the portal itself, in the same order (the list lives in index.php)
if (preg_match_all("#^require __DIR__ \\. '/app/([a-z0-9_]+)\\.php';#m", (string) file_get_contents(__DIR__ . '/index.php'), $mm)) foreach ($mm[1] as $mod) require_once __DIR__ . '/app/' . $mod . '.php';
header('X-Content-Type-Options: nosniff'); header('X-Robots-Tag: noindex, nofollow'); header('Referrer-Policy: same-origin'); header('Cache-Control: no-store, max-age=0'); header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
$token = (string)($_GET['t'] ?? ''); if (!preg_match('/^[A-Za-z0-9]{40}$/', $token)) $token = '';
$page = function (string $title, string $sub, string $html, int $code = 200): void {
    http_response_code($code); header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="' . e(locale()) . '" data-theme="light"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="theme-color" content="#0A1B2E"><meta name="robots" content="noindex"><title>' . e($title) . ' — Golden A/S</title><link rel="icon" href="../assets/favicon.png" type="image/png"><link rel="stylesheet" href="../assets/portal.css?v=' . (@filemtime(__DIR__ . '/../assets/portal.css') ?: 1) . '"></head><body class="sgn">';
    echo '<header class="sgn-bar"><img src="../assets/golden-logo-white.png" alt="Golden A/S"><div><b>' . e($title) . '</b><span>' . e($sub) . '</span></div></header><main class="sgn-main">' . $html . '<p class="sgn-foot">Golden A/S · <a href="https://www.goldenas.com.gr/privacy.html" rel="noopener">' . tt('dl.privacy') . '</a></p></main></body></html>'; exit;
};
$box = fn(string $h, string $p, string $tone = '') => '<div class="card sgn-done"><div class="sgn-tick' . ($tone === 'bad' ? ' is-bad' : '') . '">' . ($tone === 'bad' ? '!' : '✓') . '</div><h2>' . e($h) . '</h2><p class="sgn-text" style="text-align:center;">' . e($p) . '</p></div>';
try {
    // 60 requests per address per minute (the same counter as the acceptance links)
    $ip = function_exists('dl_ip') ? (dl_ip() ?: '0.0.0.0') : (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'); $dir = __DIR__ . '/storage/dl'; if (!is_dir($dir)) @mkdir($dir, 0700, true); $rf = $dir . '/' . md5('sv' . $ip) . '.json';
    $hits = is_file($rf) ? (json_decode((string) file_get_contents($rf), true) ?: []) : []; $hits = array_values(array_filter($hits, fn($x) => $x > time() - 60));
    if (count($hits) >= 60) { http_response_code(429); header('Retry-After: 60'); exit; } $hits[] = time(); @file_put_contents($rf, json_encode($hits), LOCK_EX);

    $S = $token !== '' && function_exists('crm_sat_find') ? crm_sat_find($token) : null;
    locale('en'); if (!$S) $page(t('crm.svp_title'), '', $box(t('crm.svp_invalid'), t('crm.svp_invalid_p'), 'bad'), 404);
    $lg = (string)($_GET['l'] ?? $_POST['l'] ?? $S['lang']); if (!in_array($lg, CRM_SAT_LANGS, true)) $lg = in_array($S['lang'], CRM_SAT_LANGS, true) ? (string)$S['lang'] : 'en'; locale($lg);
    $title = t('crm.svp_title'); $sub = (string)($S['vessel'] ?: $S['company_name'] ?: '');
    if ($S['answered_at']) $page($title, $sub, $box(t('crm.svp_thanks'), t('crm.svp_used_p')));
    if ($S['expires_at'] < crm_now_db()) $page($title, $sub, $box(t('crm.svp_expired'), t('crm.svp_expired_p'), 'bad'), 410);
    $err = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        try { if (crm_sat_answer($S, $_POST, $ip, $lg)) $page($title, $sub, $box(t('crm.svp_thanks'), t('crm.svp_thanks_p'))); $page($title, $sub, $box(t('crm.svp_thanks'), t('crm.svp_used_p'))); }
        catch (RuntimeException $e) { $err = t('crm.svp_empty'); }
    }
    $what = $S['kind'] === 'service' && $S['report_no'] ? t('crm.satm_service', ['n' => (string)$S['report_no'], 'v' => (string)$S['vessel']]) : ($S['kind'] === 'project' && $S['project_code'] ? t('crm.satm_project', ['n' => (string)$S['project_code'], 'v' => (string)$S['vessel']]) : t('crm.satm_general'));
    $self = 'survey.php?t=' . $token; $keep = fn(string $k) => (string)($_POST[$k] ?? '');
    $h = '<div class="card"><h2>' . e(t('crm.svp_hello', ['n' => (string)$S['to_name']])) . '</h2><p class="sgn-text">' . e(t('crm.svp_intro', ['what' => $what])) . '</p>';
    $h .= '<p class="sgn-staff">'; foreach (CRM_SAT_LANGS as $l_) $h .= ($l_ === $lg ? '<b>' . strtoupper($l_) . '</b>' : '<a href="' . e($self . '&l=' . $l_) . '">' . strtoupper($l_) . '</a>') . ' &nbsp; '; $h .= '</p></div>';
    if ($err !== '') $h .= '<div class="flash flash--bad">' . e($err) . '</div>';
    // the questions come from the table (CRM › Satisfaction › Questions): mark 1 – 5, score 0 – 10, yes / no, or a statement in free text
    $Q = crm_satq_for((string)$S['kind']); $A = is_array($_POST['a'] ?? null) ? $_POST['a'] : []; $keepA = fn(int $i) => is_string($A[$i] ?? null) ? (string)$A[$i] : '';
    $lgd = 'font-size:15px;font-weight:600;padding:0;margin-bottom:6px;'; $cell = 'text-align:center;border:1px solid #d9dee7;border-radius:8px;cursor:pointer;';
    $h .= '<form method="post" action="' . e($self) . '"><input type="hidden" name="l" value="' . e($lg) . '"><div class="card">';
    foreach ($Q as $i_ => $q_) { $qi = (int)$q_['id']; $nm = 'a[' . $qi . ']'; $cur = $keepA($qi);
        $h .= '<fieldset style="border:0;padding:0;margin:' . ($i_ ? '18px' : '0') . ' 0 0;"><legend style="' . $lgd . '">' . e(crm_satq_text($q_, $lg)) . '</legend>';
        if ($q_['qtype'] === 'rate5') { $h .= '<div style="display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:6px;">';
            for ($i = 1; $i <= 5; $i++) $h .= '<label style="' . $cell . 'padding:8px 4px;"><input type="radio" name="' . $nm . '" value="' . $i . '"' . ($cur === (string)$i ? ' checked' : '') . '><br><b>' . $i . '</b></label>';
            $h .= '</div><p class="sgn-staff" style="margin-top:4px;">' . tt('crm.svp_scale') . '</p>'; }
        elseif ($q_['qtype'] === 'score10') { $h .= '<div style="display:grid;grid-template-columns:repeat(11,minmax(0,1fr));gap:3px;">';
            for ($i = 0; $i <= 10; $i++) $h .= '<label style="' . $cell . 'padding:8px 0;font-size:13px;"><input type="radio" name="' . $nm . '" value="' . $i . '"' . ($cur === (string)$i ? ' checked' : '') . '><br><b>' . $i . '</b></label>';
            $h .= '</div><p class="sgn-staff" style="margin-top:4px;">' . tt('crm.svp_nps_scale') . '</p>'; }
        elseif ($q_['qtype'] === 'yesno') { $h .= '<div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px;">';
            foreach (['1' => 'crm.svp_yes', '0' => 'crm.svp_no'] as $v_ => $k_) $h .= '<label style="' . $cell . 'padding:10px 4px;"><input type="radio" name="' . $nm . '" value="' . $v_ . '"' . ($cur === $v_ ? ' checked' : '') . '> <b>' . tt($k_) . '</b></label>';
            $h .= '</div>'; }
        else $h .= '<textarea name="' . $nm . '" rows="4" maxlength="2000" style="width:100%;">' . e($cur) . '</textarea>';
        $h .= '</fieldset>'; }
    $h .= '</div><div class="card">';
    $h .= '<div class="field" style="margin:0;"><label for="c">' . tt('crm.svq_comment') . '</label><textarea id="c" name="comment" rows="5" maxlength="4000" style="width:100%;">' . e($keep('comment')) . '</textarea></div>';
    $h .= '<label class="chk" style="margin-top:8px;"><input type="checkbox" name="contact_me" value="1"' . ($keep('contact_me') ? ' checked' : '') . '> ' . tt('crm.svq_contact') . '</label>';
    $h .= '<div class="btn-row" style="margin-top:14px;"><button class="btn btn--gold" type="submit">' . tt('crm.svp_send') . '</button></div><p class="sgn-staff" style="margin-top:10px;">' . e(t('crm.svp_note', ['d' => fmt_date(substr((string)$S['expires_at'], 0, 10))])) . '</p></div></form>';
    $page($title, $sub, $h);
} catch (Throwable $e) {
    error_log('[survey] ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
    http_response_code(500); header('Content-Type: text/plain; charset=utf-8'); echo 'The page could not be shown. Please try again later.';
}
