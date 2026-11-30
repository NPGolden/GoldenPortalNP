<?php
/** Admin › Portal accounts › App check (GAS-CP-R97-309): what the mobile apps should show to one member of staff — equipment, tools, delivery notes, planning — with the devices and the notifications of the last days. Read only; administrators.
 *   ?p=admin_app_check&uid=ID */
require __DIR__ . '/_layout.php';
$u = require_staff(); if (!is_cp_admin()) { http_response_code(403); layout_head(t('apc.title'), 'admin'); echo '<h1>' . tt('err.noaccess') . '</h1>'; layout_foot(); return; }
$uid = (int)($_GET['uid'] ?? 0); $X = $uid ? one("SELECT id, full_name, role, is_active, locale FROM customer_users WHERE id = ? AND role <> 'customer'", [$uid]) : null;
$try = function (callable $f) { try { return [$f(), null]; } catch (Throwable $e) { error_log('[apc] ' . $e->getMessage()); return [null, mb_substr($e->getMessage(), 0, 200)]; } };
$R = []; $P = null; $devs = []; $nf = []; $pq = []; $cur = [];
if ($X) {
    [$P] = $try(fn() => function_exists('hr_person_of_user') ? hr_person_of_user($uid) : null); $pid = (int)($P['id'] ?? 0);
    $R[] = ['apc.r_lists', ...$try(function () use ($pid) { if (!$pid || !function_exists('hre_docs')) return '—'; $n = 0; $l = 0; foreach (hre_docs($pid) as $d) { if ($d['kind'] !== 'issue' || !in_array($d['status'], ['sent', 'disputed'], true)) continue; $k = 0; foreach (hre_doc_items($d) as $i) if ($i['status'] === 'pending') $k++; if ($k) { $n++; $l += $k; } } return t('apc.v_lists', ['n' => $n, 'l' => $l]); })];
    $R[] = ['apc.r_items', ...$try(function () use ($pid) { if (!$pid || !function_exists('hre_items')) return '—'; $by = []; foreach (hre_items($pid, HRE_WITH) as $i) $by[(string)$i['status']] = ($by[(string)$i['status']] ?? 0) + 1; $o = []; foreach ($by as $k => $n) $o[] = $n . ' × ' . t('hre.st_' . $k); return $o ? implode(' · ', $o) : '0'; })];
    $R[] = ['apc.r_handed', ...$try(fn() => $pid && function_exists('ptl_with_person') ? (string) count(ptl_with_person($pid)) : '—')];
    $R[] = ['apc.r_site', ...$try(function () use ($uid) { if (!function_exists('ptl_has') || !ptl_has()) return '—'; $G = ptl_projects(null, $uid); $n = 0; foreach ($G as $g) $n += $g['n']['all']; return t('apc.v_site', ['n' => $n, 'p' => count($G)]); })];
    $R[] = ['apc.r_parts', ...$try(fn() => function_exists('dn_test_lines') ? (string) count(dn_test_lines($uid)) : '—')];
    $R[] = ['apc.r_dn', ...$try(function () use ($uid) { if (!function_exists('dn_for_user')) return '—'; $d = dn_for_user($uid); return t('apc.v_dn', ['w' => count($d['waiting']), 'r' => count($d['recent'])]); })];
    $R[] = ['apc.r_plan', ...$try(function () use ($uid) { if (!function_exists('pl_api_me')) return '—'; $m = pl_api_me($uid); $n = 0; foreach ($m['days'] ?? [] as $d) $n += count($d['entries']); return t('apc.v_plan', ['n' => $n, 'w' => count($m['works'] ?? [])]); })];
    if (function_exists('mob_devices')) [$devs] = $try(fn() => array_values(array_filter(mob_devices($uid), fn($d) => empty($d['revoked_at'])))); $devs = $devs ?: [];
    foreach (['engineer' => 'mobile', 'pm' => 'mobile-pm', 'employee' => 'mobile-employee', 'hr' => 'mobile-hr'] as $a => $dir) { $f = @file_get_contents(dirname(__DIR__) . '/' . $dir . '/sw.js', false, null, 0, 4000); $cur[$a] = $f && preg_match('/VERSION = "([0-9.]+)"/', $f, $mm) ? $mm[1] : ''; }
    [$nf] = $try(fn() => all("SELECT SUBSTRING_INDEX(kind, ':', 1) AS k, COUNT(*) AS n, SUM(read_at IS NULL) AS unread, MAX(created_at) AS last FROM notifications WHERE user_id = ? AND created_at > NOW() - INTERVAL 7 DAY GROUP BY k ORDER BY last DESC LIMIT 30", [$uid])); $nf = $nf ?: [];
    [$pq] = $try(fn() => function_exists('pn_has') && pn_has() ? all("SELECT app_id, SUBSTRING_INDEX(SUBSTRING_INDEX(kind, ':', 2), ':', -1) AS k, COUNT(*) AS n, SUM(sent_at IS NOT NULL AND error IS NULL) AS ok, SUM(sent_at IS NULL) AS waiting, SUM(error IS NOT NULL) AS failed, MAX(queued_at) AS last, MAX(error) AS err FROM mob_push_queue WHERE user_id = ? AND queued_at > NOW() - INTERVAL 7 DAY GROUP BY app_id, k ORDER BY last DESC LIMIT 40", [$uid]) : []); $pq = $pq ?: [];
}
layout_head(t('apc.title'), 'admin');
?>
<p class="eyebrow"><a href="<?= url('admin_users') ?>"><?= tt('au.title') ?></a></p>
<div class="page-head"><div><h1>📱 <?= tt('apc.title') ?><?= $X ? ' — ' . e($X['full_name']) : '' ?></h1><p class="lede" style="margin-bottom:0;"><?= tt('apc.lede') ?></p></div></div>
<?php if (!$X): ?><div class="empty"><?= tt('err.notfound') ?></div><?php else: ?>
<div class="card">
  <h2><?= tt('apc.h_account') ?></h2>
  <table class="tbl tbl--compact" data-nosort><tbody>
    <tr><td class="hint"><?= tt('apc.account') ?></td><td><?= pill($X['is_active'] ? 'green' : 'bad', t($X['is_active'] ? 'apc.active' : 'apc.inactive')) ?> <span class="hint"><?= e((string)$X['role']) ?> · <?= e((string)($X['locale'] ?: 'en')) ?></span></td></tr>
    <tr><td class="hint"><?= tt('apc.person') ?></td><td><?= $P ? pill(!empty($P['is_active']) ? 'green' : 'bad', t('apc.linked')) . ' <a href="' . url('hr_person', ['id' => (int)$P['id']]) . '">' . e((string)$P['name_en']) . '</a>' : pill('bad', t('apc.not_linked')) . ' <span class="hint">' . tt('apc.not_linked_hint') . '</span>' ?></td></tr>
  </tbody></table>
</div>
<div class="card">
  <h2><?= tt('apc.h_data') ?></h2>
  <table class="tbl tbl--compact" data-nosort><tbody>
  <?php foreach ($R as [$k, $v, $err]): ?><tr><td class="hint" style="width:40%;"><?= tt($k) ?></td><td><?= $err !== null ? pill('bad', t('apc.error')) . ' <span class="mono">' . e($err) . '</span>' : '<b>' . e((string)$v) . '</b>' ?></td></tr><?php endforeach; ?>
  </tbody></table>
  <p class="hint"><?= tt('apc.data_hint') ?></p>
</div>
<div class="card">
  <h2><?= tt('apc.h_devices') ?> <span class="count"><?= count($devs) ?></span></h2>
  <?php if (!$devs): ?><div class="empty"><?= tt('apc.no_devices') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--compact" data-nosort><thead><tr><th><?= tt('apc.c_app') ?></th><th><?= tt('apc.c_device') ?></th><th><?= tt('apc.c_version') ?></th><th><?= tt('apc.c_current') ?></th><th><?= tt('mob.last_seen') ?></th><th><?= tt('apc.c_push') ?></th></tr></thead><tbody>
  <?php foreach ($devs as $d): $a = (string)$d['app_id']; $mdl = (string)($d['model'] ?? ''); if (preg_match('/\(([^)]{0,80})\)/', $mdl, $mm)) $mdl = $mm[1]; $old = ($cur[$a] ?? '') !== '' && (string)($d['app_version'] ?? '') !== '' && version_compare((string)$d['app_version'], $cur[$a], '<'); ?>
    <tr><td><b><?= e($a) ?></b></td><td class="hint"><?= e(mb_substr((string)$d['platform'] . ' · ' . $mdl, 0, 90)) ?></td><td><?= e((string)($d['app_version'] ?: '—')) ?> <?= $old ? pill('gold', t('apc.older')) : '' ?></td><td class="hint"><?= e($cur[$a] ?? '') ?></td><td class="date"><?= !empty($d['last_seen_at']) ? e(fmt_datetime((string)$d['last_seen_at'])) : '—' ?></td><td><?= !empty($d['push_token']) ? pill('green', t('apc.push_yes')) : pill('bad', t('apc.push_no')) ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <p class="hint"><?= tt('apc.dev_hint') ?></p><?php endif; ?>
</div>
<div class="card">
  <h2><?= tt('apc.h_nf') ?></h2>
  <?php if (!$nf): ?><div class="empty"><?= tt('apc.no_nf') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--compact" data-nosort><thead><tr><th><?= tt('apc.c_topic') ?></th><th class="num"><?= tt('apc.c_n') ?></th><th class="num"><?= tt('apc.c_unread') ?></th><th><?= tt('apc.c_last') ?></th></tr></thead><tbody>
  <?php foreach ($nf as $n): ?><tr><td class="mono"><?= e((string)$n['k']) ?></td><td class="num"><?= (int)$n['n'] ?></td><td class="num"><?= (int)$n['unread'] ?></td><td class="date"><?= e(fmt_datetime((string)$n['last'])) ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
  <h3><?= tt('apc.h_push') ?></h3>
  <?php if (!$pq): ?><div class="empty"><?= tt('apc.no_push') ?></div><?php else: ?>
  <div class="table-scroll"><table class="tbl tbl--compact" data-nosort><thead><tr><th><?= tt('apc.c_app') ?></th><th><?= tt('apc.c_topic') ?></th><th class="num"><?= tt('apc.c_n') ?></th><th class="num"><?= tt('apc.c_sent') ?></th><th class="num"><?= tt('apc.c_waiting') ?></th><th class="num"><?= tt('apc.c_failed') ?></th><th><?= tt('apc.c_last') ?></th><th><?= tt('apc.error') ?></th></tr></thead><tbody>
  <?php foreach ($pq as $n): ?><tr><td><?= e((string)$n['app_id']) ?></td><td class="mono"><?= e((string)$n['k']) ?></td><td class="num"><?= (int)$n['n'] ?></td><td class="num"><?= (int)$n['ok'] ?></td><td class="num"><?= (int)$n['waiting'] ?></td><td class="num"><?= (int)$n['failed'] ? '<b style="color:#B3261E;">' . (int)$n['failed'] . '</b>' : '0' ?></td><td class="date"><?= e(fmt_datetime((string)$n['last'])) ?></td><td class="hint"><?= e(mb_substr((string)($n['err'] ?? ''), 0, 120)) ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
  <p class="hint"><?= tt('apc.push_hint') ?></p>
</div>
<?php endif; ?>
<?php layout_foot(); ?>
