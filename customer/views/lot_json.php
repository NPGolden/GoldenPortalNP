<?php
/** Lots of an item in a warehouse — JSON for the lot pickers (GAS-CP-R97-370).  ?p=lot_json&item=&wh=  */
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
$u = current_user(); if (!$u || !is_staff() || !function_exists('lot_has') || !lot_has()) { http_response_code(403); echo '{"tracked":false,"lots":[]}'; return; }
echo json_encode(lot_json((int)($_GET['item'] ?? 0), (int)($_GET['wh'] ?? 0)), JSON_UNESCAPED_UNICODE);
