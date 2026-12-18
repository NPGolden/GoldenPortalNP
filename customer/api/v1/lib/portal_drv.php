<?php
/** «My transport» in the Employee app — GAS-CP-R97-358.
 *  The collections and deliveries given to the signed-in person, in the order of the run; the presses Collected / Delivered / Could not be done
 *  with the position of the phone at that moment; and the last position while he has transport of the day. Rules live in app/drv.php.
 *  No prices; a person reads and presses only what is given to him. */
declare(strict_types=1);

final class PortalDrv {
    private static function guard(callable $fn) { try { return $fn(); } catch (ApiException $e) { throw $e; } catch (RuntimeException $e) { throw new ApiException(422, $e->getMessage()); } }
    private static function lang(): string { $l = strtolower(substr((string)($_GET['lang'] ?? 'en'), 0, 2)); return in_array($l, ['en', 'el', 'it', 'bg', 'uk', 'ka'], true) ? $l : 'en'; }
    private static function tr(string $k): string { return function_exists('t_in') ? (string) t_in($k, self::lang()) : t($k); }
    /** R97-368: the stored time is the time of the database (UTC); the apps print the clock digits as they come, so the time leaves here in the time zone of the portal, with its offset. */
    private static function at($v): ?string { if (!$v) return null; $d = function_exists('tz_local') ? tz_local((string)$v) : null; return $d ? $d->format('Y-m-d\TH:i:sP') : (string)$v; }
    private static function job(array $j): array {
        $side = fn(string $s) => ['name' => (string)$j[$s . '_name'], 'addr' => (string)$j[$s . '_addr'], 'contact' => (string)$j[$s . '_contact'], 'map' => drv_map_url(drv_point($j, $s))];
        // R97-385: payment at collection and the number of the supplier travel inside the note too, so the apps already installed show them
        $pay = function_exists('drv_pay_text') ? drv_pay_text($j, self::lang()) : ''; $sref = (string)($j['ref_no'] ?? '');
        $note = trim(implode(' · ', array_filter([$pay !== '' ? '💶 ' . $pay : '', $sref !== '' ? '🔖 ' . str_replace('{v}', $sref, self::tr('drv.ref_badge')) : '', (string)$j['note']], fn($x) => $x !== '')));
        return ['id' => (int)$j['id'], 'no' => (string)$j['job_no'], 'title' => (string)$j['title'], 'status' => (string)$j['status'], 'status_label' => self::tr('drv.s_' . $j['status']), 'date' => $j['plan_date'] ?: null, 'seq' => (int)$j['seq'],
                'from_time' => $j['win_from'] ? substr((string)$j['win_from'], 0, 5) : null, 'to_time' => $j['win_to'] ? substr((string)$j['win_to'], 0, 5) : null, 'vehicle' => (string)$j['vehicle'], 'late' => in_array($j['status'], DRV_OPEN, true) && (string)$j['plan_date'] < drv_today(),
                'from' => $side('from'), 'to' => $side('to') + ['kind' => self::tr('drv.to_' . $j['to_kind'])], 'note' => $note, 'ref' => (string)($j['po_no'] ?: ($j['dn_no'] ?: (string)($j['ref_no'] ?? ''))), 'lines' => drv_lines($j),
                'pay' => (string)($j['pay_mode'] ?? 'none'), 'pay_amount' => isset($j['pay_amount']) && $j['pay_amount'] !== null ? (float)$j['pay_amount'] : null, 'pay_label' => $pay, 'supplier_ref' => (string)($j['ref_no'] ?? ''), 'chain' => !empty($j['chain_id']) ? (int)$j['chain_id'] : null,
                'collected_at' => self::at($j['collected_at'] ?? null), 'delivered_at' => self::at($j['delivered_at'] ?? null),
                'own' => function_exists('drv_self_open') && drv_self_open($j)];   // R97-438: registered by the driver himself and not yet collected — he may cancel or delete it
    }
    public static function mine(): array {
        if (!function_exists('drv_has') || !drv_has()) return ['enabled' => false, 'jobs' => [], 'route' => '', 'track' => false, 'every' => 0, 'open' => 0];
        $u = current_user(); $rows = drv_mine(); $today = array_values(array_filter($rows, fn($j) => in_array($j['status'], DRV_OPEN, true) && (string)$j['plan_date'] <= drv_today()));
        return ['enabled' => true, 'jobs' => array_map([self::class, 'job'], $rows), 'route' => drv_route_url($today), 'track' => drv_tracked((int)$u['id']), 'every' => 120, 'open' => count(array_filter($rows, fn($j) => in_array($j['status'], DRV_OPEN, true))), 'notice' => self::tr('drv.app_track'),
            'can_new' => $can = function_exists('drv_self_can') && drv_self_can(), 'places' => $can ? drv_self_places() : [], 'today' => drv_today()];   // R97-438
    }
    /** collected | delivered | failed — only on a transport given to the caller. */
    public static function mark(int $id, string $what, array $b): array {
        if (!function_exists('drv_has') || !drv_has()) throw new ApiException(404, 'Not found'); $j = drv_load($id);
        if (!$j || !drv_is_mine($j)) throw new ApiException(404, 'Not found');   // somebody else's transport is not told apart from a missing one
        self::guard(fn() => drv_mark($id, $what, ['lat' => $b['lat'] ?? null, 'lng' => $b['lng'] ?? null, 'acc' => $b['acc'] ?? null, 'received_by' => (string)($b['received_by'] ?? ''), 'note' => (string)($b['note'] ?? '')]));
        return self::mine();
    }
    /** R97-438: a transport the driver registers himself; it goes straight on his run. */
    public static function add(array $b): array {
        if (!function_exists('drv_self_new') || !drv_has()) throw new ApiException(404, 'Not found');
        self::guard(fn() => drv_self_new(['from' => $b['from'] ?? '', 'from_addr' => $b['from_addr'] ?? '', 'to' => $b['to'] ?? '', 'to_addr' => $b['to_addr'] ?? '', 'date' => $b['date'] ?? '', 'time' => $b['time'] ?? '', 'note' => $b['note'] ?? '']));
        return self::mine();
    }
    /** cancel | delete — only a transport he registered himself, while nothing is collected. */
    public static function end(int $id, string $what, array $b): array {
        if (!function_exists('drv_self_end') || !drv_has()) throw new ApiException(404, 'Not found'); $j = drv_load($id);
        if (!$j || !drv_self_is($j)) throw new ApiException(404, 'Not found');
        self::guard(fn() => drv_self_end($id, $what, is_string($b['note'] ?? null) ? (string)$b['note'] : ''));
        return self::mine();
    }
    public static function pos(array $b): array { return ['saved' => function_exists('drv_pos_save') && drv_pos_save($b['lat'] ?? null, $b['lng'] ?? null, $b['acc'] ?? null), 'track' => function_exists('drv_tracked') && drv_tracked((int)(current_user()['id'] ?? 0))]; }
}
