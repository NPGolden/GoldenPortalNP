<?php
/**
 * Personal menu.   GAS-CP-R97-355
 * Beside the full menu, every account can keep a short menu of its own: the pages it ticks on the page My account. A switch at the
 * top of the menu changes between «Full menu» and «My menu» at once; the choice is remembered for the account on every device.
 * The personal menu can only hold pages that the full menu of that account has — it never opens anything the account may not see,
 * and a page the account loses later simply drops out of it.
 */
const UM_MAX = 40;
function um_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW TABLES LIKE 'user_menu'"); } catch (Throwable $e) { $h = false; } } return $h; }
/** ['mode' => 'full' | 'mine', 'items' => [page, …]] of the current account. */
function um_get(): array {
    static $c = null; if ($c !== null) return $c; $c = ['mode' => 'full', 'items' => []]; $uid = (int)(current_user()['id'] ?? 0); if (!$uid || !um_has()) return $c;
    try { $r = one('SELECT mode, items FROM user_menu WHERE user_id = ?', [$uid]); } catch (Throwable $e) { $r = null; }
    if ($r) { $it = json_decode((string)$r['items'], true); $c = ['mode' => $r['mode'] === 'mine' ? 'mine' : 'full', 'items' => is_array($it) ? array_values(array_filter($it, 'is_string')) : []]; }
    return $c;
}
/** The pages of a menu: [page => [label, icon, group label]]. */
function um_pages(array $groups): array { $o = []; foreach ($groups as $g) foreach ($g['items'] as [$slug, $label, $icon]) $o[$slug] = [$label, $icon, (string)$g['label']]; return $o; }
/** The personal choice that is still in the full menu of the account. */
function um_items(array $full): array { return array_values(array_intersect(um_get()['items'], array_keys(um_pages($full)))); }
/** Is the personal menu the one shown now? Only when it holds at least one page. */
function um_on(array $full): bool { return um_get()['mode'] === 'mine' && (bool) um_items($full); }
/** The menu to draw: the full one, or the groups reduced to the pages chosen (empty groups dropped, nothing folded; the start page always stays). */
function um_apply(array $full): array {
    if (!um_on($full)) return $full; $mine = array_flip(um_items($full)); $out = [];
    foreach ($full as $g) { $g['items'] = array_values(array_filter($g['items'], fn($it) => isset($mine[$it[0]]) || $it[0] === 'dashboard')); if (!$g['items']) continue; unset($g['folded']); $out[] = $g; }
    return $out;
}
function um_write(int $uid, ?string $mode, ?array $items): void {
    $cur = um_get(); $mode = $mode ?? $cur['mode']; $items = $items ?? $cur['items'];
    q('INSERT INTO user_menu (user_id, mode, items) VALUES (?,?,?) ON DUPLICATE KEY UPDATE mode = VALUES(mode), items = VALUES(items)', [$uid, $mode === 'mine' ? 'mine' : 'full', json_encode(array_values($items))]);
}
/** POST um_save: pages[] ticked on My account. Only pages of the account's full menu are kept, in the order of that menu. */
function um_save_from_post(array $full): int {
    if (!um_has()) throw new RuntimeException(t('um.need_db')); $uid = (int)(current_user()['id'] ?? 0); if (!$uid) throw new RuntimeException(t('err.noaccess'));
    $in = is_array($_POST['pages'] ?? null) ? array_map('strval', array_filter($_POST['pages'], 'is_scalar')) : []; $keep = array_values(array_intersect(array_keys(um_pages($full)), $in));
    if (count($keep) > UM_MAX) throw new RuntimeException(t('um.e_many', ['n' => UM_MAX]));
    um_write($uid, $keep ? (!empty($_POST['use']) ? 'mine' : null) : 'full', $keep); return count($keep);
}
/** POST um_mode: mode = full | mine. «mine» needs a choice. */
function um_mode_from_post(array $full): string {
    if (!um_has()) throw new RuntimeException(t('um.need_db')); $uid = (int)(current_user()['id'] ?? 0); if (!$uid) throw new RuntimeException(t('err.noaccess'));
    $mode = ($_POST['mode'] ?? '') === 'mine' ? 'mine' : 'full'; if ($mode === 'mine' && !um_items($full)) throw new RuntimeException(t('um.e_empty'));
    um_write($uid, $mode, null); return $mode;
}
/** Where to go back after the switch: the page the person was on — only an address of this portal. */
function um_back(): string { $b = (string)($_POST['back'] ?? ''); return preg_match('~^index\.php\?[A-Za-z0-9_.,%&=\[\]+-]{0,400}$~', $b) ? $b : 'index.php?p=dashboard'; }
