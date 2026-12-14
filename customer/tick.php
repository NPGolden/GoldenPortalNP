<?php
/**
 * The clock job of the portal (GAS-CP-R97-196) — run every five minutes by the scheduler of the hosting:
 *     php /home/<account>/public_html/customer/tick.php
 * It reads the feeds into notifications, queues the In / Out reminders that are due and sends the waiting pushes.
 * Command line only: opened through the web server it answers 403 and does nothing.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('cli only'); }
define('CP_TICK', 1);
$_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'goldensas.com'; $_SERVER['REQUEST_URI'] = '/customer/tick.php'; $_GET = []; $_POST = [];
chdir(__DIR__);
require __DIR__ . '/index.php';
$out = [];
try { if (function_exists('nf_sweep')) $out['nf'] = nf_sweep(60, true); } catch (Throwable $e) { $out['nf_err'] = substr($e->getMessage(), 0, 80); }
try { $out += pn_tick(); } catch (Throwable $e) { $out['pn_err'] = substr($e->getMessage(), 0, 80); }
try { if (function_exists('prq_reserve_daily') && ($rv = prq_reserve_daily()) !== null) $out['rsv'] = $rv; } catch (Throwable $e) { $out['rsv_err'] = substr($e->getMessage(), 0, 80); }   // R97-214
try { if (function_exists('sec_pubtest_daily') && ($pt = sec_pubtest_daily()) !== null) $out['pubtest'] = $pt; } catch (Throwable $e) { $out['pubtest_err'] = substr($e->getMessage(), 0, 80); }   // R97-258
try { if (function_exists('fsr_sn_daily') && ($sn = fsr_sn_daily()) !== null) $out['fsr_sn'] = $sn; } catch (Throwable $e) { $out['fsr_sn_err'] = substr($e->getMessage(), 0, 80); }   // R97-225
try { if (function_exists('sbp_ai_tick') && ($ai = sbp_ai_tick())) $out['sbp_ai'] = $ai; } catch (Throwable $e) { $out['sbp_ai_err'] = substr($e->getMessage(), 0, 80); }   // R97-332: price estimates that could not run after the page
try { if (function_exists('erg_tick') && ($eg = erg_tick())) $out['ergani'] = $eg; } catch (Throwable $e) { $out['ergani_err'] = substr($e->getMessage(), 0, 80); }   // R97-379: digital work card events that wait
try { if (function_exists('sm_watch') && ($sw = sm_watch())) $out['sec_watch'] = $sw; } catch (Throwable $e) { $out['sec_watch_err'] = substr($e->getMessage(), 0, 80); }   // R97-388: serious signals of an attack
try { if (function_exists('hk_tick') && (int) date('G') >= 6 && cp_setting('hk_day') !== date('Y-m-d')) { hk_tick(); $out['hk'] = 1; } } catch (Throwable $e) { $out['hk_err'] = substr($e->getMessage(), 0, 80); }   // R97-386: the daily house-keeping no longer waits for the first page of the day — from 06:00, once
echo date('c') . ' tick ' . json_encode($out) . "\n";
