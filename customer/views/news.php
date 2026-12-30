<?php
/** News (GAS-CP-R97-456): the newsletters written for the people of the portal, read inside the portal. A company user sees the issues for company
 *  users, a customer the issues for customers. ?p=news lists them; ?p=news&id=N opens one; &view=1 gives the issue itself for the frame. */
require __DIR__ . '/_layout.php';
$u = require_login(); $id = (int)($_GET['id'] ?? 0); $I = $id && function_exists('nl_pu_can_read') ? nl_issue($id) : null; if ($I && !nl_pu_can_read($I)) $I = null;
if ($id && !$I) { http_response_code(404); layout_head(t('err.notfound'), 'news'); echo '<h1>' . tt('err.notfound') . '</h1>'; layout_foot(); return; }
if ($I && !empty($_GET['view'])) { header("Content-Security-Policy: default-src 'none'; img-src 'self' https: data:; style-src 'unsafe-inline'; frame-ancestors 'self'"); header('Content-Type: text/html; charset=utf-8'); header('X-Robots-Tag: noindex'); echo nl_pu_html($I); return; }
$rows = function_exists('nl_pu_issues') ? nl_pu_issues() : []; $when = fn($r) => fmt_date(substr((string)($r['sent_at'] ?: $r['queued_at'] ?: $r['created_at']), 0, 10));
if ($I) nl_pu_opened($I);
layout_head($I ? (string)($I['subject'] ?: $I['title']) : t('nl.pu_news'), 'news');
?>
<?php if ($I): ?>
<div class="page-head"><div><p class="hint" style="margin:0 0 4px;"><a href="<?= url('news') ?>">‹ <?= tt('nl.pu_news') ?></a></p><h1>📰 <?= e((string)($I['subject'] ?: $I['title'])) ?></h1><p class="lede" style="margin-bottom:0;"><?= e($when($I)) ?><?php if (trim((string)($I['preheader'] ?? '')) !== ''): ?> · <?= e((string)$I['preheader']) ?><?php endif; ?></p></div></div>
<div class="card" style="padding:0;overflow:hidden;"><iframe class="news-frame" title="<?= e((string)($I['subject'] ?: $I['title'])) ?>" src="<?= url('news', ['id' => $id, 'view' => 1]) ?>" sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" loading="lazy"></iframe></div>
<?php else: ?>
<div class="page-head"><div><h1>📰 <?= tt('nl.pu_news') ?></h1><p class="lede" style="margin-bottom:0;"><?= tt(is_staff() ? 'nl.pu_news_lede_staff' : 'nl.pu_news_lede_cust') ?></p></div></div>
<?php if (!$rows): ?><div class="card"><p class="hint" style="margin:0;"><?= tt('nl.pu_news_none') ?></p></div><?php else: $pg = max(1, (int)($_GET['pg'] ?? 1)); $per = 12; $tot = count($rows); $pages = (int) ceil($tot / $per); $pg = min($pg, $pages); ?>
<div class="news-list"><?php foreach (array_slice($rows, ($pg - 1) * $per, $per) as $r): ?>
  <a class="card news-item" href="<?= url('news', ['id' => (int)$r['id']]) ?>"><span class="news-d"><?= e($when($r)) ?></span><b><?= e((string)($r['subject'] ?: $r['title'])) ?></b><?php if (trim((string)($r['preheader'] ?? '')) !== ''): ?><span class="hint"><?= e((string)$r['preheader']) ?></span><?php endif; ?><span class="news-go"><?= tt('nl.pu_read') ?> ›</span></a>
<?php endforeach; ?></div>
<?php if ($pages > 1): ?><p class="hint" style="text-align:center;"><?php for ($p = 1; $p <= $pages; $p++): ?><?= $p === $pg ? '<b>' . $p . '</b>' : '<a href="' . url('news', ['pg' => $p]) . '">' . $p . '</a>' ?> &nbsp;<?php endfor; ?></p><?php endif; ?>
<?php endif; ?>
<?php endif; ?>
<?php layout_foot(); ?>
