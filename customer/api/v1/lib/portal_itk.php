<?php
/**
 * IT tickets in the staff apps (GAS-CP-R97-402): my tickets, their progress, a new ticket, my answer, closing or opening again.
 * Every rule is the rule of the portal (app/itk.php): the same functions decide who sees a ticket and who may change it.
 * The priority is set by the IT department only; a ticket opened from an app starts as normal.
 */
final class PortalItk {
    private static function guard(callable $fn) { try { return $fn(); } catch (ApiException $e) { throw $e; } catch (RuntimeException $e) { throw new ApiException(422, $e->getMessage()); } }
    private static function on(): void { if (!function_exists('itk_has') || !itk_has() || !is_staff()) throw new ApiException(403, t('err.noaccess')); }
    private static function at($v): ?string { if (!$v) return null; $d = function_exists('tz_local') ? tz_local((string)$v) : null; return $d ? $d->format('Y-m-d\TH:i:sP') : (string)$v; }
    private static function row(array $t): array {
        $cats = itk_categories(); $pri = tk_priorities(); $c = itk_cat_of($t);
        return ['id' => (int)$t['id'], 'no' => (string)$t['ticket_no'], 'title' => (string)$t['title'], 'category' => $c, 'category_label' => (string)$cats[$c],
                'priority' => (string)$t['priority'], 'priority_label' => (string)($pri[$t['priority']] ?? $t['priority']), 'status' => (string)$t['status'], 'status_label' => t('itk.st_' . $t['status']),
                'created_at' => self::at($t['created_at']), 'created_name' => (string)$t['created_name'], 'assignee' => (string)($t['assignee'] ?? ''), 'mine' => (int)$t['created_by'] === itk_me(), 'comments' => (int)($t['n_comments'] ?? 0)];
    }
    private static function meta(): array {
        $kv = fn(array $a) => array_map(fn($k, $v) => ['k' => (string)$k, 'label' => (string)$v], array_keys($a), $a); $st = []; foreach (tk_statuses() as $s) $st[$s] = t('itk.st_' . $s);
        return ['enabled' => true, 'agent' => itk_agent(), 'all' => itk_sees_all(), 'categories' => $kv(itk_categories()), 'priorities' => $kv(tk_priorities()), 'statuses' => $kv($st)];
    }
    public static function mine(): array {
        if (!function_exists('itk_has') || !itk_has() || !is_staff()) return ['enabled' => false, 'items' => [], 'open' => 0];
        $view = in_array($_GET['view'] ?? '', ['open', 'closed', 'all'], true) ? (string)$_GET['view'] : 'open'; $f = ['view' => $view]; if (!empty($_GET['mine'])) $f['mine'] = 1;
        $rows = array_slice(itk_list($f), 0, 200); $open = 0; foreach ($rows as $r) if (in_array($r['status'], tk_open_statuses(), true)) $open++;
        return self::meta() + ['view' => $view, 'items' => array_map([self::class, 'row'], $rows), 'open' => $open];
    }
    public static function one(int $id): array {
        self::on(); $t = itk_load($id); if (!$t) throw new ApiException(404, t('err.notfound')); $me = itk_me(); $all = itk_sees_all(); $mine = (int)$t['created_by'] === $me; $agent = itk_agent();
        $ev = []; $when = []; foreach ($t['events'] as $e) { $k = (string)$e['event']; $when[$k] = $e['created_at']; if ($k === 'urgent_remind') continue;
            $lab = str_starts_with($k, 'status_') ? t('itk.st_' . substr($k, 7)) : str_replace('_', ' ', $k);
            $ev[] = ['at' => self::at($e['created_at']), 'event' => $k, 'label' => (string)$lab, 'by' => (string)$e['user_name'], 'note' => $all && $e['note'] ? mb_substr((string)$e['note'], 0, 200) : '']; }
        $st = (string)$t['status']; $rank = ['open' => 1, 'in_progress' => 3, 'waiting_customer' => 3, 'resolved' => 4, 'closed' => 5][$st] ?? 1; if ($rank < 2 && $t['assigned_to']) $rank = 2;
        $steps = [['k' => 'opened', 'label' => t('itk.opened'), 'at' => self::at($t['created_at']), 'who' => (string)$t['created_name']],
                  ['k' => 'assigned', 'label' => t('itk.assigned'), 'at' => self::at($when['assigned'] ?? null), 'who' => (string)($t['assignee'] ?? '')],
                  ['k' => 'in_progress', 'label' => t('itk.st_' . ($st === 'waiting_customer' ? 'waiting_customer' : 'in_progress')), 'at' => self::at($when['status_in_progress'] ?? ($when['assigned'] ?? null)), 'who' => ''],
                  ['k' => 'resolved', 'label' => t('itk.st_resolved'), 'at' => self::at($t['resolved_at']), 'who' => (string)($t['resolved_name'] ?? '')],
                  ['k' => 'closed', 'label' => t('itk.st_closed'), 'at' => self::at($t['closed_at']), 'who' => '']];
        foreach ($steps as $i => &$s) { $s['done'] = $i + 1 <= $rank; $s['now'] = $i + 1 === $rank; if (!$s['done']) { $s['at'] = null; $s['who'] = $s['k'] === 'assigned' ? $s['who'] : ''; } } unset($s);
        $cm = array_map(fn($c) => ['id' => (int)$c['id'], 'at' => self::at($c['created_at']), 'author' => (string)$c['author'], 'body' => (string)$c['body'], 'internal' => $c['visibility'] === 'internal', 'mine' => (int)$c['user_id'] === $me], $t['comments']);
        return ['ticket' => self::row($t) + ['description' => itk_desc($t), 'resolution' => (string)($t['resolution'] ?? ''), 'files' => count($t['files'])], 'steps' => $steps, 'comments' => $cm, 'events' => $ev,
                'can' => ['comment' => $st !== 'closed', 'close' => !$agent && $mine && $st === 'resolved', 'reopen' => !$agent && $mine && in_array($st, ['resolved', 'closed'], true), 'work' => $agent],
                'team' => $agent ? array_map(fn($x) => ['id' => (int)$x['id'], 'name' => (string)$x['full_name']], itk_team()) : []] + self::meta();
    }
    public static function create(array $b): array {
        self::on(); $_POST = ['title' => (string)($b['title'] ?? ''), 'description' => (string)($b['description'] ?? ''), 'category' => (string)($b['category'] ?? 'other')]; $_FILES = [];
        return self::one((int) self::guard(fn() => itk_new_from_post()));
    }
    public static function comment(int $id, array $b): array {
        self::on(); $_POST = ['id' => $id, 'body' => (string)($b['body'] ?? '')]; if (!empty($b['internal'])) $_POST['internal'] = 1; $_FILES = [];
        self::guard(fn() => itk_comment_from_post()); return self::one($id);
    }
    public static function update(int $id, array $b): array {
        self::on(); $_POST = ['id' => $id]; foreach (['status', 'priority', 'note'] as $k) if (isset($b[$k]) && is_string($b[$k])) $_POST[$k] = $b[$k]; if (array_key_exists('assigned_to', $b)) $_POST['assigned_to'] = (int)$b['assigned_to'];
        self::guard(fn() => itk_update_from_post()); return self::one($id);
    }
}
