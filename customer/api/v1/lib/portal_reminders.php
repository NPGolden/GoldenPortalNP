<?php
/**
 * Personal reminders in the Service, PM and Employee apps (GAS-CP-R97-310). The portal applies every rule (app/rem.php); a reminder belongs to the signed-in person only.
 *   GET  /reminders                       {enabled, now, max, snooze, today, items: [{id, text, due}], done: [{text, due}]}
 *   POST /reminders                       {text, due_ts | minutes}
 *   POST /reminders/{id}/done · /snooze {min} · /delete
 */
final class PortalReminders {
    private static function guard(callable $fn) { try { return $fn(); } catch (ApiException $e) { throw $e; } catch (RuntimeException $e) { throw new ApiException(422, $e->getMessage()); } }
    private static function uid(): int { if (!function_exists('rem_can') || !rem_can()) throw new ApiException(404, 'Not found'); return (int) current_user()['id']; }
    public static function state(): array {
        if (!function_exists('rem_can') || !rem_can()) return ['enabled' => false]; $uid = (int) current_user()['id'];
        $o = ['enabled' => true] + rem_state($uid); $o['done'] = array_map(fn($r) => ['text' => (string)$r['body'], 'due' => (int)$r['due_ts']], rem_list($uid)['done']); return $o;
    }
    public static function add(array $p): array { $uid = self::uid(); self::guard(fn() => rem_add($uid, (string)($p['text'] ?? ''), rem_due(['due_ts' => (int)($p['due_ts'] ?? 0), 'minutes' => (int)($p['minutes'] ?? 0)]))); return ['status' => 'accepted', 'state' => self::state()]; }
    public static function act(int $id, string $what, array $p): array {
        $uid = self::uid();
        self::guard(function () use ($uid, $id, $what, $p) { if ($what === 'done') rem_done($uid, $id); elseif ($what === 'snooze') rem_snooze($uid, $id, (int)($p['min'] ?? 10)); else rem_delete($uid, $id); });
        return ['status' => 'accepted', 'state' => self::state()];
    }
}
