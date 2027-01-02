<?php
/**
 * Customer contacts (Golden A/S staff only) — people at owners, management
 * companies, yards, class and suppliers, with the vessels they belong to,
 * dated notes, birthday / name day / interests, and Excel import.
 * Also the Excel import of portal accounts.                 GAS-CP-R17-001
 */

function ct_has(): bool {
    static $h = null;
    if ($h === null) { try { $h = (bool) one("SHOW TABLES LIKE 'contacts'"); } catch (Throwable $e) { $h = false; } }
    return $h;
}
function ct_categories(): array {
    $out = [];
    foreach (['owner', 'owner_rep', 'management', 'yacht_mgr', 'tech_mgr', 'captain', 'chief_eng', 'eto', 'engineer', 'crew', 'yard', 'yard_mgr', 'project_mgr', 'designer', 'technical', 'purchasing', 'accounting', 'service', 'executive', 'class', 'surveyor', 'supplier', 'sales', 'broker', 'agent', 'consultant', 'other'] as $k) $out[$k] = t('ct.cat_' . $k);   // R97-040: more yachting roles
    return $out;
}
function ct_cat_pill(string $cat): string {
    $tone = ['owner' => 'gold', 'owner_rep' => 'gold', 'management' => 'navy', 'captain' => 'blue', 'chief_eng' => 'blue', 'eto' => 'blue', 'crew' => 'blue', 'yard' => 'green', 'class' => 'green', 'supplier' => 'mute', 'consultant' => 'mute', 'yacht_mgr' => 'navy', 'tech_mgr' => 'navy', 'engineer' => 'blue', 'yard_mgr' => 'green', 'project_mgr' => 'green', 'designer' => 'green', 'surveyor' => 'green', 'purchasing' => 'navy', 'accounting' => 'gold', 'technical' => 'green', 'service' => 'blue', 'executive' => 'gold'][$cat] ?? 'mute';
    return pill($tone, ct_categories()[$cat] ?? $cat);
}
/** R97-468: a contact may have several categories. The main one stays in contacts.category; the further ones are a comma list of keys in contacts.categories. */
function ct_cats_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW COLUMNS FROM contacts LIKE 'categories'"); } catch (Throwable $e) { $h = false; } } return $h; }
/** All categories of a contact row, the main one first. */
function ct_cats_of(array $c): array {
    $main = (string)($c['category'] ?? '') ?: 'other'; $out = [$main];
    foreach (explode(',', (string)($c['categories'] ?? '')) as $k) { $k = trim($k); if ($k !== '' && $k !== 'other' && isset(ct_categories()[$k]) && !in_array($k, $out, true)) $out[] = $k; }
    return $out;
}
/** The further categories as stored: known keys, without the main one and without "Other", each once. */
function ct_cats_tidy(array $keys, string $main): ?string {
    $out = []; foreach ($keys as $k) { $k = (string)$k; if ($k !== '' && $k !== 'other' && $k !== $main && isset(ct_categories()[$k]) && !in_array($k, $out, true)) $out[] = $k; }
    return $out ? mb_substr(implode(',', $out), 0, 400) : null;
}
function ct_cat_pills(array $c): string { return implode(' ', array_map('ct_cat_pill', ct_cats_of($c))); }
/** Labels of all categories, for lists and exports. */
function ct_cat_labels(array $c): string { return implode(', ', array_map(fn($k) => ct_categories()[$k] ?? $k, ct_cats_of($c))); }
/** SQL test "this contact has category ?" - takes the value twice when the further categories exist. Returns [sql, number of placeholders]. */
function ct_cat_sql(string $alias = 'ct'): array { $p = $alias !== '' ? $alias . '.' : ''; return ct_cats_has() ? ["({$p}category = ? OR FIND_IN_SET(?, {$p}categories))", 2] : ["{$p}category = ?", 1]; }
/** Several values in one cell (import): split on ; , / and the word "and"; returns [keys, unknown texts]. */
function ct_norm_categories(string $raw): array {
    $keys = []; $bad = [];
    foreach (preg_split('~\s*[;,/|]\s*~u', trim($raw)) ?: [] as $part) { if ($part === '') continue; $k = ct_norm_category($part); if ($k === null) $bad[] = $part; elseif (!in_array($k, $keys, true)) $keys[] = $k; }
    return [$keys, $bad];
}
/** R97-040: the category a job title points to — '' when the title says nothing. First match wins, most specific first. */
function ct_cat_guess(?string $position): string {
    $p = ' ' . mb_strtolower(trim((string)$position)) . ' '; if (trim($p) === '') return '';
    $rules = [
        ['accounting', ['accounting', 'accounts payable', 'accounts dept', 'accountant', 'bookkeep', 'finance dep', 'λογιστ', 'contabil', 'amministrazione']],   // R97-341: the accounting department of a company
        ['owner_rep', ['owner\'s rep', 'owners rep', 'owner rep', 'owner representative', 'εκπρόσωπος πλοιοκτ', 'rappresentante dell\'armatore', 'build captain']],
        ['eto', [' eto ', 'electro-technical', 'electrotechnical', 'avit', ' av/it', 'ηλεκτρονικός']],
        ['chief_eng', ['chief engineer', 'chief eng', ' c/e ', 'α\' μηχανικός', 'πρώτος μηχανικός', 'direttore di macchina']],
        ['engineer', ['2nd engineer', 'second engineer', '3rd engineer', 'electrician', 'ηλεκτρολόγος', 'elettricista', 'service engineer', 'commissioning engineer']],
        ['captain', ['captain', 'master', 'skipper', 'καπετάν', 'πλοίαρχος', 'comandante', 'capitano']],
        ['crew', ['bosun', 'deckhand', 'first officer', 'chief officer', 'chief mate', 'stewardess', 'purser', 'υποπλοίαρχος']],
        ['technical', ['electric', 'automation', 'elettric', 'ηλεκτρολογ', 'αυτοματισμ']],   // our own field first: an electrical designer is engineering, not design
        ['purchasing', ['purchas', 'procurement', 'buyer', 'supply chain', 'προμηθει', 'αγορών', 'acquisti', 'einkauf', 'import department', 'inkoper', 'inkoop', 'compras', 'aprovisionamiento', 'approvvigionament', 'procurament', 'logistic']],
        ['tech_mgr', ['technical manager', 'technical director', 'technical superintendent', 'superintendent', 'fleet manager', 'τεχνικός διευθυντής', 'direttore tecnico', 'dpa ']],
        ['yacht_mgr', ['yacht manager', 'yacht management', 'charter manager', 'fleet operations', 'yacht operations', 'yacht accounts', 'port operations']],
        ['designer', ['designer', 'naval architect', 'architect', 'ναυπηγός', 'σχεδιαστ', 'progettista', 'architetto', 'design', 'style department', 'interior', 'stile', 'style', 'arredo', 'decor', 'interieur', 'exterieur']],
        ['surveyor', ['surveyor', 'επιθεωρητής', 'ispettore', 'surveillor', 'surveys']],
        ['yard_mgr', ['yard manager', 'shipyard manager', 'yard director', 'production manager', 'refit manager', 'head of production', 'διευθυντής ναυπηγείου', 'direttore di cantiere', 'capo cantiere', 'responsabile produzione', 'direttore produzione', 'production', 'site manager']],
        ['project_mgr', ['project manager', 'project director', 'project engineer', 'project coordinator', 'διαχειριστής έργου', 'υπεύθυνος έργου', 'capo commessa', 'responsabile di progetto', 'project lead', 'project management', 'projectmanagement', 'project assistant', 'project team', 'chief project', 'handover']],
        ['service', ['service manager', 'after sales', 'after-sales', 'aftersales', 'customer service', 'service coordinator', 'warranty', 'refit', 'assistenza', 'customer care', 'yacht support', 'yacht services', 'manager services', 'service point', 'spare parts', 'parts ']],
        ['technical', ['technical', 'engineering', 'engineer', 'electrical', 'automation', 'ufficio tecnico', 'τεχνικ', 'μηχανικός', 'ingegner', 'r&d', 'impiant', 'elektr', 'electro', 'tecnic', 'lighting', 'domotica', 'integration', 'quality', 'energy', 'perito']],
        ['sales', ['sales', 'business development', 'commercial', 'account manager', 'πωλήσεων', 'vendite', 'commerciale', 'marketing', 'brand manager', 'product manager', 'quotation', 'preventivi', 'estimat', 'presupuestos', 'comercial', 'tender']],
        ['executive', ['ceo', 'chief executive', 'managing director', 'general manager', 'managing partner', 'president', 'chairman', 'founder', 'co-owner', 'director', 'partner', 'chief operating', 'coo ', 'direttore generale', 'amministratore', 'titolare', 'διευθύνων', 'γενικός διευθυντής', 'πρόεδρος', 'executive', 'legale rappresentante', 'branch manager', 'business manager', 'operations manager', 'global operation', 'chief operative', 'senior manager']],
        ['broker', ['broker', 'μεσίτης']],
        ['agent', ['agent', 'πράκτορας', 'agente']],
        ['consultant', ['consult', 'freelance', 'σύμβουλος', 'consulen']],
        ['owner', [' owner ', 'ship owner', 'shipowner', 'πλοιοκτήτης', 'armatore']],
    ];
    foreach ($rules as [$k, $words]) foreach ($words as $w) if (str_contains($p, $w)) return $k;
    return '';
}
/** Give every person still on "Other" the category of the job title, where the title is clear. $dry → only count. Returns the number of people. */
function ct_autocat(bool $dry = false): int {
    $n = 0; foreach (all("SELECT id, position FROM contacts WHERE (category IS NULL OR category IN ('', 'other')) AND position IS NOT NULL AND position <> ''") as $r) { $c = ct_cat_guess((string)$r['position']); if ($c === '') continue; $n++; if (!$dry) q('UPDATE contacts SET category = ? WHERE id = ?', [$c, (int)$r['id']]); }
    return $n;
}
/** R97-042: is this address on the newsletter suppression list (unsubscribed / bounced)? Such people are never subscribed again by a rule. */
function ct_optout(string $email): bool { static $o = null; if ($o === null) { $o = []; try { foreach (all('SELECT LOWER(email) e FROM nl_optout' . (function_exists('kym_has') && kym_has() ? " WHERE site = 'golden'" : '')) as $r) $o[$r['e']] = 1;   /* R97-050: the Golden A/S list — leaving the KYMA list does not untick a contact */ } catch (Throwable $e) {} } return isset($o[mb_strtolower(trim($email))]); }
/** The subscriptions a contact with a valid e-mail gets by default: all four lists — unless the address unsubscribed or bounced. '' when none. */
function ct_default_subs(?string $email): string { $e = trim((string)$email); return $e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL) && !ct_optout($e) ? implode(',', array_keys(ct_subscriptions())) : ''; }
/** Tick Newsletter, Campaigns, Events and Greetings on every active contact with a valid e-mail (not on unsubscribed / bounced addresses). $dry → only count. */
function ct_subscribe_all(bool $dry = false): int {
    if (!co_has()) return 0; $all = implode(',', array_keys(ct_subscriptions())); $n = 0;
    foreach (all("SELECT id, email, subscriptions FROM contacts WHERE is_active = 1 AND email IS NOT NULL AND email <> ''") as $r) { if (ct_default_subs((string)$r['email']) === '') continue; $cur = array_filter(explode(',', (string)$r['subscriptions'])); if (!array_diff(array_keys(ct_subscriptions()), $cur)) continue; $n++; if (!$dry) q('UPDATE contacts SET subscriptions = ? WHERE id = ?', [$all, (int)$r['id']]); }
    return $n;
}
function ct_origin_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW COLUMNS FROM contacts LIKE 'needs_review'"); } catch (Throwable $e) { $h = false; } } return $h; }
/** Normalise a free-text category (English or the portal language) to a key. */
function ct_norm_category(string $v): ?string {
    $n = mb_strtolower(trim($v)); if ($n === '') return 'other';
    foreach (ct_categories() as $k => $l) if ($n === $k || $n === mb_strtolower($l) || $n === str_replace('_', ' ', $k)) return $k;
    foreach (['en', 'el', 'it', 'uk', 'bg'] as $loc) { $tbl = lang_table($loc); foreach (array_keys(ct_categories()) as $k) if (isset($tbl['ct.cat_' . $k]) && mb_strtolower($tbl['ct.cat_' . $k]) === $n) return $k; }
    $alias = ['owners rep' => 'owner_rep', 'owner representative' => 'owner_rep', "owner's representative" => 'owner_rep', 'representative' => 'owner_rep', 'master' => 'captain', 'chief engineer' => 'chief_eng', 'chief' => 'chief_eng', 'ceng' => 'chief_eng', 'electro-technical officer' => 'eto', 'management company' => 'management', 'manager' => 'management', 'shipyard' => 'yard', 'classification' => 'class', 'class society' => 'class', 'vendor' => 'supplier', 'surveyor' => 'class', 'ownner representative' => 'owner_rep', 'owner rep.' => 'owner_rep', 'technical staff' => 'technical', 'technical department' => 'technical'];   // R97-177: spellings met in contact lists
    return $alias[$n] ?? null;
}

/* ------------------------------------------------------------ companies, channels, subscriptions (R17-002) */
function co_has(): bool {
    static $h = null;
    if ($h === null) { try { $h = (bool) one("SHOW TABLES LIKE 'companies'"); } catch (Throwable $e) { $h = false; } }
    return $h;
}
function co_kinds(): array {
    $out = [];
    foreach (['owner', 'management', 'yard', 'class', 'supplier', 'consultant', 'broker', 'agent', 'school', 'rp_agency', 'rp_public', 'rp_assoc', 'rp_training', 'other'] as $k) $out[$k] = t('co.kind_' . $k);   // R97-160: schools and recruiting partners (HR newsletters)
    return $out;
}
function co_kind_pill(string $k): string {
    $tone = ['owner' => 'gold', 'management' => 'navy', 'yard' => 'green', 'class' => 'green', 'supplier' => 'mute', 'consultant' => 'mute', 'broker' => 'blue', 'agent' => 'blue', 'school' => 'green', 'rp_agency' => 'navy', 'rp_public' => 'navy', 'rp_assoc' => 'navy', 'rp_training' => 'navy'][$k] ?? 'mute';
    return pill($tone, co_kinds()[$k] ?? $k);
}
function co_norm_kind(string $v): ?string {
    $n = mb_strtolower(trim($v)); if ($n === '') return null;
    foreach (co_kinds() as $k => $l) if ($n === $k || $n === mb_strtolower($l)) return $k;
    foreach (['en', 'el', 'it', 'uk', 'bg'] as $loc) { $tbl = lang_table($loc); foreach (array_keys(co_kinds()) as $k) if (isset($tbl['co.kind_' . $k]) && mb_strtolower($tbl['co.kind_' . $k]) === $n) return $k; }
    return ['customer' => 'owner', 'shipowner' => 'owner', 'owners' => 'owner', 'shipyard' => 'yard', 'classification' => 'class', 'class society' => 'class', 'vendor' => 'supplier', 'manufacturer' => 'supplier', 'management company' => 'management', 'manager' => 'management', 'designer' => 'consultant', 'naval architect' => 'consultant', 'brokerage' => 'broker', 'port agent' => 'agent'][$n] ?? null;
}
/* ---- R85-002: roles — an organisation may be several things at once; `kind` stays the main role for old code, `roles` is the full list. */
function co_roles_has(): bool { static $h = null; if ($h === null) { try { $h = co_has() && (bool) scalar("SHOW COLUMNS FROM companies LIKE 'roles'"); } catch (Throwable $e) { $h = false; } } return $h; }
function cc_has(): bool { static $h = null; if ($h === null) { try { $h = co_has() && (bool) scalar("SHOW TABLES LIKE 'contact_companies'"); } catch (Throwable $e) { $h = false; } } return $h; }
/** Role → label; 'customer' is the billing role, the rest are the kinds. */
function co_role_list(): array { return ['customer' => t('co.role_customer')] + array_diff_key(co_kinds(), ['other' => 1]) + ['other' => t('co.kind_other')]; }
function co_roles(array $co): array {
    $r = co_roles_has() ? array_values(array_filter(explode(',', (string)($co['roles'] ?? '')))) : [];
    if (!$r) { $r = [(string)($co['kind'] ?? 'other')]; if (!empty($co['is_supplier']) && !in_array('supplier', $r, true)) $r[] = 'supplier'; if (!empty($co['customer_id'])) $r[] = 'customer'; }
    return co_roles_tidy($r);
}
/** R97-052: “Other” is a role only when the organisation has no other role. */
function co_roles_tidy(array $r): array { $r = array_values(array_unique(array_filter(array_map('strval', $r)))); $x = array_values(array_diff($r, ['other'])); return $x ?: ($r ? ['other'] : []); }
/** The same rule on the stored rows, for roles added by imports and links (supplier, customer). Returns the rows changed. */
function co_tidy_other(): int { if (!co_roles_has()) return 0; try { return q("UPDATE companies SET roles = TRIM(BOTH ',' FROM REPLACE(CONCAT(',', roles, ','), ',other,', ',')) WHERE FIND_IN_SET('other', roles) AND roles <> 'other'")->rowCount(); } catch (Throwable $e) { return 0; } }
/** The main kind of a role set (what the old single pill shows). */
function co_main_kind(array $roles): string { foreach (['owner', 'management', 'yard', 'class', 'agent', 'broker', 'consultant', 'supplier', 'other'] as $k) if (in_array($k, $roles, true)) return $k; return 'other'; }
function co_role_pills(array $co): string {
    $h = []; foreach (co_roles($co) as $r) {
        if ($r === 'customer') $h[] = $co['customer_id'] ? '<a href="' . url('admin_customers', ['edit' => (int)$co['customer_id']]) . '">' . pill('navy', '★ ' . t('co.role_customer')) . '</a>' : pill('navy', '★ ' . t('co.role_customer'));
        elseif ($r === 'supplier') $h[] = '<a href="' . url('suppliers', ['id' => (int)$co['id']]) . '">' . pill('gold', t('co.kind_supplier')) . '</a>';
        else $h[] = co_kind_pill($r);
    }
    return implode(' ', $h);
}
/** Keep the billing customer and the supplier card in step with the organisation's roles and master data.   R85-002 */
function co_sync_roles(int $id): void {
    $co = co_load($id); if (!$co) return; $roles = co_roles($co);
    if (in_array('customer', $roles, true) && function_exists('cu_cols_ok')) {
        $cid = (int)($co['customer_id'] ?? 0);
        if (!$cid && ($v = preg_replace('/\D/', '', (string)($co['vat_no'] ?? ''))) !== '' && strlen($v) >= 6 && ($x = scalar('SELECT id FROM customers WHERE REGEXP_REPLACE(COALESCE(vat_no, \'\'), \'[^0-9]\', \'\') = ? LIMIT 1', [$v]))) $cid = (int)$x;   // R85-003: by VAT only
        if (!$cid && ($ec = trim((string)($co['erp_code'] ?? ''))) !== '' && ($x = scalar('SELECT id FROM customers WHERE erp_code = ? LIMIT 1', [$ec]))) $cid = (int)$x;   // R87-003: then by ERP code — customers.erp_code is unique
        if ($cid) { q('UPDATE customers SET name = ?, vat_no = COALESCE(NULLIF(?, \'\'), vat_no), erp_code = COALESCE(?, erp_code), country = COALESCE(NULLIF(?, \'\'), country), address = COALESCE(?, address), city = COALESCE(NULLIF(?, \'\'), city), postal_code = COALESCE(?, postal_code), email = COALESCE(NULLIF(?, \'\'), email), phone = COALESCE(NULLIF(?, \'\'), phone), website = COALESCE(NULLIF(?, \'\'), website), is_active = 1 WHERE id = ?',
                       [$co['name'], $co['vat_no'] ?? null, $co['erp_code'] ?? null, $co['country'], $co['address'] ?? null, $co['city'], $co['postal_code'] ?? null, $co['email'], $co['phone'], $co['website'], $cid]); }
        else { q('INSERT INTO customers (name, erp_code, country, address, city, postal_code, vat_no, email, phone, website, is_active) VALUES (?,?,?,?,?,?,?,?,?,?,1)', [$co['name'], $co['erp_code'] ?? null, $co['country'], $co['address'] ?? null, $co['city'], $co['postal_code'] ?? null, $co['vat_no'] ?? null, $co['email'], $co['phone'], $co['website']]); $cid = (int) db()->lastInsertId(); }
        if ($cid !== (int)($co['customer_id'] ?? 0)) { q('UPDATE companies SET customer_id = ? WHERE id = ?', [$cid, $id]); q('UPDATE contacts SET customer_id = ? WHERE company_id = ? AND customer_id IS NULL', [$cid, $id]); }
    }
    $sup = in_array('supplier', $roles, true);
    if (function_exists('sup_flag_has') && sup_flag_has()) q('UPDATE companies SET is_supplier = ? WHERE id = ?', [(int)$sup, $id]);
    if ($sup) q('INSERT INTO supplier_details (company_id, vat_no, erp_code, address, postal_code) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE vat_no = COALESCE(NULLIF(VALUES(vat_no), \'\'), vat_no), erp_code = COALESCE(VALUES(erp_code), erp_code), address = COALESCE(VALUES(address), address), postal_code = COALESCE(VALUES(postal_code), postal_code)', [$id, $co['vat_no'] ?? null, null, $co['address'] ?? null, $co['postal_code'] ?? null]);   // R97-033: the supplier code is its own field — the customer code is never copied to the supplier card
}
/** All organisations of a person (primary first). */
function ct_companies(int $cid): array { return cc_has() ? all('SELECT co.id, co.name, co.kind, co.roles, co.is_supplier, co.customer_id, cc.position, (co.id = ct.company_id) AS is_primary FROM contact_companies cc JOIN companies co ON co.id = cc.company_id JOIN contacts ct ON ct.id = cc.contact_id WHERE cc.contact_id = ? ORDER BY is_primary DESC, co.name', [$cid]) : []; }
/** People of an organisation — primary or additional membership. */
/* ---- R97-409: private (locked) contacts ------------------------------------------------------------------------------
 * A locked contact is seen only by the CEO, the General Manager (and the Owner) and the assistants of the management.
 * For everybody else it does not exist: not in lists, pickers, searches, exports, wishes, newsletters lists or the CRM.
 * ct_lock_sql('ct') gives the condition for a statement (empty for those who see); ct_load() returns nothing for a hidden one. */
function ct_lock_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW COLUMNS FROM contacts LIKE 'is_locked'"); } catch (Throwable $e) { $h = false; } } return $h; }
function ct_lock_sees(): bool {
    static $v = null; if ($v !== null) return $v; if (!is_staff()) return $v = false;
    if (function_exists('pa_only') && pa_only()) return $v = true;
    $r = function_exists('cp_role_name') ? cp_role_name() : ''; return $v = in_array($r, ['ceo', 'general manager'], true) || ($r !== 'coo' && function_exists('hr_owner') && hr_owner());
}
function ct_lock_sql(string $alias = 'ct'): string { return (ct_lock_has() && !ct_lock_sees()) ? ' AND ' . $alias . '.is_locked = 0' : ''; }
/** True when this contact is locked and the person signed in may not see it. */
function ct_lock_hidden(int $id): bool { return $id > 0 && ct_lock_has() && !ct_lock_sees() && (bool) scalar('SELECT is_locked FROM contacts WHERE id = ?', [$id]); }
/** R97-410: those who see private contacts open one only with the authenticator code (area «ctp» of app/stepup.php). True = this private contact is closed for now. */
function ct_lock_closed(int $id): bool { if ($id <= 0 || !ct_lock_has() || !scalar('SELECT is_locked FROM contacts WHERE id = ?', [$id])) return false; return !ct_lock_sees() || !function_exists('su_touch') || !su_touch('ctp'); }
function ct_lock_guard(int $id): void { if (ct_lock_hidden($id)) throw new RuntimeException(t('err.notfound')); if (ct_lock_closed($id)) throw new RuntimeException(t('stp.first')); }
/** The CEO is told when a lock is removed (R97-410). */
function ct_lock_tell(int $id): void {
    try { $u = current_user(); $ids = array_map('intval', array_column(all("SELECT u.id FROM customer_users u JOIN staff_roles r ON r.id = u.staff_role_id WHERE u.is_active = 1 AND LOWER(TRIM(r.name)) = 'ceo' AND u.id <> ?", [(int)$u['id']]), 'id'));
        if ($ids && function_exists('nf_push')) nf_push($ids, 'ct:unlock', 'ct:unlock:' . $id . ':' . time(), t('ct.lock_nf_off', ['n' => (string)$u['full_name'], 'c' => (string) scalar('SELECT full_name FROM contacts WHERE id = ?', [$id])]), null, url('contact', ['id' => $id]), (int)$u['id'], (string)$u['full_name']); } catch (Throwable $e) {}
}
/** Lock or unlock: only those who see locked contacts. Who and when stay on the contact and a line is written in its notes. */
function ct_lock_set(int $id, bool $on): bool {
    require_staff(); if (!ct_lock_has() || !ct_lock_sees()) throw new RuntimeException(t('err.noaccess'));
    $c = one('SELECT id, is_locked FROM contacts WHERE id = ?', [$id]); if (!$c) throw new RuntimeException(t('err.notfound')); if ((bool)$c['is_locked'] === $on) return false;
    if (!$on && ct_lock_closed($id)) throw new RuntimeException(t('stp.first'));   // R97-410: the lock is removed only with the page open by the code
    $u = current_user(); q('UPDATE contacts SET is_locked = ?, locked_at = NOW(), locked_by = ?, locked_by_name = ? WHERE id = ?', [$on ? 1 : 0, (int)$u['id'], (string)$u['full_name'], $id]);
    try { q('INSERT INTO contact_notes (contact_id, author_id, body) VALUES (?,?,?)', [$id, (int)$u['id'], t($on ? 'ct.lock_note_on' : 'ct.lock_note_off')]); } catch (Throwable $e) {}
    if (!$on) ct_lock_tell($id);
    return true;
}
function co_people(int $coId, bool $activeOnly = true): array {
    $w = ($activeOnly ? ' AND ct.is_active = 1' : '') . ct_lock_sql('ct');
    return cc_has() ? all("SELECT DISTINCT ct.id, ct.full_name, COALESCE(NULLIF(cc.position, ''), ct.position) AS position, ct.email, ct.phone, ct.mobile, ct.category, (ct.company_id = ?) AS is_primary FROM contacts ct LEFT JOIN contact_companies cc ON cc.contact_id = ct.id AND cc.company_id = ? WHERE (ct.company_id = ? OR cc.company_id IS NOT NULL){$w} ORDER BY is_primary DESC, ct.full_name", [$coId, $coId, $coId])
                     : all("SELECT ct.id, ct.full_name, ct.position, ct.email, ct.phone, ct.mobile, ct.category, 1 AS is_primary FROM contacts ct WHERE ct.company_id = ?{$w} ORDER BY ct.full_name", [$coId]);
}
/** All companies (active first) for pick-lists. */
function co_all(bool $activeOnly = true): array {
    if (!co_has()) return [];
    return all('SELECT co.*, c.name AS customer_name FROM companies co LEFT JOIN customers c ON c.id = co.customer_id ' . ($activeOnly ? 'WHERE co.is_active = 1 ' : '') . 'ORDER BY co.is_active DESC, co.name');
}
/** Company by name (case-insensitive, also by the linked customer's name or ERP code); optionally created. */
function co_find(string $name, ?string $kind = null, bool $create = false, ?array &$res = null): ?int {
    $name = trim($name); if ($name === '' || !co_has()) return null;
    $id = scalar('SELECT id FROM companies WHERE LOWER(name) = LOWER(?) LIMIT 1', [$name]);
    if (!$id) { $cid = scalar('SELECT id FROM customers WHERE LOWER(name) = LOWER(?) OR erp_code = ? LIMIT 1', [$name, $name]); if ($cid) $id = scalar('SELECT id FROM companies WHERE customer_id = ? LIMIT 1', [$cid]); }
    if (!$id && function_exists('org_find') && ($m = org_find($name, null, $name))) {   // R95-002: VAT / ERP / normalised-name match ("Acme Yachts SA" = "ACME YACHTS S.A.")
        $id = $m['company_id'] ?: ($m['customer_id'] && function_exists('org_ensure_for_customer') ? org_ensure_for_customer((int)$m['customer_id']) : null);
        if ($id && $res !== null) $res['companies_matched'] = ($res['companies_matched'] ?? 0) + 1;
    }
    if ($id) return (int)$id;
    if (!$create) return null;
    if ($res !== null && function_exists('im_may_create') && !im_may_create()) { im_propose($res, 'company', $name, $kind ?: ''); return null; }   // R95-002: imports propose, the user confirms
    q('INSERT INTO companies (name, kind' . (co_roles_has() ? ', roles' : '') . ') VALUES (?, ?' . (co_roles_has() ? ', ?' : '') . ')', array_merge([mb_substr($name, 0, 160), $kind ?: 'other'], co_roles_has() ? [$kind ?: 'other'] : []));
    if ($res !== null) $res['companies_new'] = ($res['companies_new'] ?? 0) + 1;
    return (int) db()->lastInsertId();
}
function co_load(int $id): ?array {
    $c = one('SELECT co.*, c.name AS customer_name FROM companies co LEFT JOIN customers c ON c.id = co.customer_id WHERE co.id = ?', [$id]);
    if ($c) $c['n_contacts'] = (int)scalar('SELECT COUNT(*) FROM contacts WHERE company_id = ?' . ct_lock_sql('contacts'), [$id]);
    return $c ?: null;
}
function co_save_from_post(int $id): int {
    require_ct_manage();   // R75-005
    $str = fn(string $k, int $max) => ($v = trim((string)($_POST[$k] ?? ''))) === '' ? null : mb_substr($v, 0, $max);
    $name = $str('name', 160); if (!$name) throw new RuntimeException(t('co.need_name'));
    $dup = scalar('SELECT id FROM companies WHERE LOWER(name) = LOWER(?) AND id <> ?', [$name, $id]); if ($dup) throw new RuntimeException(t('co.dup', ['v' => $name]));
    if (!$id && empty($_POST['force_new']) && function_exists('org_find') && ($m = org_find($name, $str('vat_no', 40), $str('erp_code', 40)))) throw new RuntimeException(t('org.looks_like', ['m' => org_match_label($m)]));   // R95-002
    if (co_roles_has()) {   // R87-003: one organisation per VAT number / ERP code — point to the existing one instead of a database error
        if (($v = function_exists('org_vat') ? org_vat($str('vat_no', 40)) : '') !== '' && ($d = one('SELECT id, name FROM companies WHERE REGEXP_REPLACE(COALESCE(vat_no, \'\'), \'[^0-9]\', \'\') = ? AND id <> ? LIMIT 1', [$v, $id]))) throw new RuntimeException(t('co.dup_vat', ['v' => $v, 'name' => $d['name']]));
        if (($ec = $str('erp_code', 40)) !== null && ($d = one('SELECT id, name FROM companies WHERE erp_code = ? AND id <> ? LIMIT 1', [$ec, $id]))) throw new RuntimeException(t('co.dup_erp', ['v' => $ec, 'name' => $d['name']]));
        if ($ec !== null && ($d = one('SELECT co.name FROM customers c JOIN companies co ON co.customer_id = c.id WHERE c.erp_code = ? AND co.id <> ? LIMIT 1', [$ec, $id]))) throw new RuntimeException(t('co.dup_erp', ['v' => $ec, 'name' => $d['name']]));   // the customer record with that code already belongs to another organisation
        if (($sc = $str('sup_erp_code', 40)) !== null && ($d = one('SELECT co.name FROM supplier_details sd JOIN companies co ON co.id = sd.company_id WHERE sd.erp_code = ? AND sd.company_id <> ? LIMIT 1', [$sc, $id]))) throw new RuntimeException(t('co.dup_sup_erp', ['v' => $sc, 'name' => $d['name']]));   // R97-033: supplier codes are a ledger of their own
    }
    $roles = []; if (co_roles_has()) { foreach ((array)($_POST['roles'] ?? []) as $r) if (isset(co_role_list()[$r])) $roles[] = (string)$r; if (!empty($_POST['is_supplier']) && !in_array('supplier', $roles, true)) $roles[] = 'supplier'; }
    $kind = $roles ? co_main_kind($roles) : (co_norm_kind((string)($_POST['kind'] ?? '')) ?? 'other'); if (!$roles) { $roles = [$kind]; if (!empty($_POST['is_supplier'])) $roles[] = 'supplier'; } $roles = co_roles_tidy($roles); $kind = co_main_kind($roles);   /* R97-052 */
    $cid = (int)($_POST['customer_id'] ?? 0) ?: null; if ($cid && !in_array('customer', $roles, true)) $roles[] = 'customer';
    if ($cid && !scalar('SELECT COUNT(*) FROM customers WHERE id = ?', [$cid])) $cid = null;
    $vals = [$name, $kind, $cid, $str('country', 80), $str('city', 80), $str('website', 190), $str('email', 190), $str('phone', 60), $str('notes', 4000), isset($_POST['is_active']) ? (int)!empty($_POST['is_active']) : 1];
    if ($id) { $vals[] = $id; q('UPDATE companies SET name = ?, kind = ?, customer_id = ?, country = ?, city = ?, website = ?, email = ?, phone = ?, notes = ?, is_active = ? WHERE id = ?', $vals); }
    else { q('INSERT INTO companies (name, kind, customer_id, country, city, website, email, phone, notes, is_active) VALUES (?,?,?,?,?,?,?,?,?,?)', $vals); $id = (int) db()->lastInsertId(); }
    if (co_roles_has()) { q('UPDATE companies SET roles = ?, vat_no = ?, erp_code = ?, address = ?, postal_code = ? WHERE id = ?', [implode(',', array_unique($roles)), $str('vat_no', 40), $str('erp_code', 40), $str('address', 200), $str('postal_code', 20), $id]); co_sync_roles($id); if (array_key_exists('sup_erp_code', $_POST) && in_array('supplier', $roles, true)) q('UPDATE supplier_details SET erp_code = ? WHERE company_id = ?', [$str('sup_erp_code', 40), $id]); return $id; }   // R85-002 · R97-033 supplier ERP code
    if (function_exists('sup_flag_has') && sup_flag_has()) {   // R84-003: "also a supplier" — the flag is independent of the kind; a supplier card appears under Procurement
        $isSup = $kind === 'supplier' || !empty($_POST['is_supplier']); q('UPDATE companies SET is_supplier = ? WHERE id = ?', [(int)$isSup, $id]);
        if ($isSup) q('INSERT IGNORE INTO supplier_details (company_id) VALUES (?)', [$id]);
    }
    if ($cid) q('UPDATE contacts SET customer_id = ? WHERE company_id = ? AND customer_id IS NULL', [$cid, $id]);
    if (function_exists('kym_has') && kym_has() && isset($_POST['brands_form'])) kym_brand_set('company', $id, (array)($_POST['brands'] ?? []));   // R97-050
    return $id;
}
function co_delete(int $id): void {
    require_ct_manage();   // R75-005
    q('UPDATE contacts SET company_id = NULL WHERE company_id = ?', [$id]);
    q('DELETE FROM companies WHERE id = ?', [$id]);
}
function ct_channels(): array {
    $out = [];
    foreach (['email', 'phone', 'mobile', 'whatsapp', 'viber', 'sms', 'teams', 'linkedin', 'post'] as $k) $out[$k] = t('ct.ch_' . $k);
    return $out;
}
function ct_subscriptions(): array {
    $out = [];
    foreach (['newsletter', 'campaigns', 'events', 'greetings'] as $k) $out[$k] = t('ct.sub_' . $k);
    return $out;
}
/** "email; WhatsApp, Viber" → "email,whatsapp,viber" (keys only; aliases in any portal language). */
function ct_norm_set(string $v, array $dict, string $prefix): array {
    $out = [];
    foreach (preg_split('/\s*[;,|\n]\s*/u', $v) as $tok) {
        $n = mb_strtolower(trim($tok)); if ($n === '') continue;
        $k = null;
        foreach ($dict as $key => $label) if ($n === $key || $n === mb_strtolower($label)) { $k = $key; break; }
        if ($k === null) foreach (['en', 'el', 'it', 'uk', 'bg'] as $loc) { $tbl = lang_table($loc); foreach (array_keys($dict) as $key) if (isset($tbl[$prefix . $key]) && mb_strtolower($tbl[$prefix . $key]) === $n) { $k = $key; break 2; } }
        if ($k === null) $k = ['e-mail' => 'email', 'mail' => 'email', 'tel' => 'phone', 'telephone' => 'phone', 'cell' => 'mobile', 'gsm' => 'mobile', 'wa' => 'whatsapp', 'text' => 'sms', 'letter' => 'post', 'mail post' => 'post', 'ms teams' => 'teams', 'news' => 'newsletter', 'campaign' => 'campaigns', 'event' => 'events', 'invitations' => 'events', 'wishes' => 'greetings', 'cards' => 'greetings', 'all' => '*'][$n] ?? null;
        if ($k === '*') return array_keys($dict);
        if ($k !== null && isset($dict[$k])) $out[$k] = true;
    }
    return array_keys($out);
}
function ct_set_pills(?string $csv, array $dict, string $tone = 'mute'): string {
    if (!$csv) return '<span class="hint">—</span>';
    $h = [];
    foreach (explode(',', $csv) as $k) if (isset($dict[$k])) $h[] = pill($tone, $dict[$k]);
    return implode(' ', $h);
}

/* ------------------------------------------------------------ dates */
/** "15.03", "15/3", "15 March", "2026-03-15", "15.03.2026" or an Excel serial → "MM-DD" (name days have no year). */
function ct_parse_md(string $v): ?string {
    $v = trim($v); if ($v === '') return null;
    if (preg_match('#^(\d{1,2})[./\-](\d{1,2})(?:[./\-](\d{2,4}))?$#', $v, $m)) { $d = (int)$m[1]; $mo = (int)$m[2]; }
    elseif (preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})#', $v, $m)) { $mo = (int)$m[2]; $d = (int)$m[3]; }
    elseif (preg_match('/^\d{4,6}(\.0+)?$/', $v)) { $ts = (int)(((float)$v - 25569) * 86400); $mo = (int)date('n', $ts); $d = (int)date('j', $ts); }
    elseif (preg_match('/^(\d{1,2})\s+([A-Za-zΑ-Ωα-ωά-ώ]+)/u', $v, $m) && ($mo = ct_month_no($m[2]))) { $d = (int)$m[1]; }
    else return null;
    if ($mo < 1 || $mo > 12 || $d < 1 || $d > 31) return null;
    return sprintf('%02d-%02d', $mo, $d);
}
function ct_month_no(string $name): int {
    $n = mb_strtolower($name);
    $months = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
               'ιαν' => 1, 'φεβ' => 2, 'μαρ' => 3, 'απρ' => 4, 'μαι' => 5, 'μάι' => 5, 'ιουν' => 6, 'ιούν' => 6, 'ιουλ' => 7, 'ιούλ' => 7, 'αυγ' => 8, 'σεπ' => 9, 'οκτ' => 10, 'νοε' => 11, 'δεκ' => 12];
    foreach ($months as $k => $no) if (str_starts_with($n, $k)) return $no;
    return 0;
}
/** Birthday: a full date, or a day+month without year (stored with year 1900 = unknown). */
function ct_parse_birthday(string $v): ?string {
    $v = trim($v); if ($v === '') return null;
    if (preg_match('#^(\d{1,2})[./\-](\d{1,2})[./\-](\d{4})$#', $v, $m)) return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    if (preg_match('#^(\d{4})-(\d{2})-(\d{2})#', $v, $m)) return substr($v, 0, 10);
    if (preg_match('/^\d{4,6}(\.0+)?$/', $v)) return date('Y-m-d', (int)(((float)$v - 25569) * 86400));     // Excel serial
    $md = ct_parse_md($v);
    return $md ? '1900-' . $md : null;
}
function ct_year_known(?string $date): bool { return $date && !str_starts_with($date, '1900-'); }
/** Next occurrence of "MM-DD" from today → ['date' => Y-m-d, 'days' => n]. */
function ct_next(?string $md): ?array {
    if (!$md) return null;
    $y = (int)date('Y'); $today = strtotime(date('Y-m-d'));
    $ts = strtotime("$y-$md") ?: null; if (!$ts) return null;
    if ($ts < $today) $ts = strtotime(($y + 1) . "-$md");
    return ['date' => date('Y-m-d', $ts), 'days' => (int)round(($ts - $today) / 86400)];
}
function ct_fmt_md(?string $md): string {
    if (!$md) return '—';
    $ts = strtotime(date('Y') . '-' . $md); return $ts ? date('j M', $ts) : $md;
}
function ct_fmt_birthday(?string $d): string {
    if (!$d) return '—';
    return ct_year_known($d) ? fmt_date($d) : ct_fmt_md(substr($d, 5));
}
function ct_age(?string $d): ?int { return ct_year_known($d) ? (int)date_diff(date_create($d), date_create('today'))->y : null; }

/* ------------------------------------------------------------ data */
function ct_load(int $id): ?array {
    if (ct_lock_hidden($id)) return null;   // R97-409
    if (!ct_has()) return null;
    $c = one('SELECT ct.*, c.name AS customer_name, u.full_name AS user_name, u.email AS user_email' . (co_has() ? ', co.name AS company_name, co.kind AS company_kind' : ', ct.company AS company_name, NULL AS company_kind') . ' FROM contacts ct LEFT JOIN customers c ON c.id = ct.customer_id LEFT JOIN customer_users u ON u.id = ct.user_id' . (co_has() ? ' LEFT JOIN companies co ON co.id = ct.company_id' : '') . ' WHERE ct.id = ?', [$id]);
    if (!$c) return null;
    $c['vessels'] = ct_vessels($id);
    $c['points'] = function_exists('ctp_of') ? ctp_of($id) : ['email' => [], 'mobile' => [], 'phone' => []];   // R97-463
    $c['notes'] = all('SELECT n.*, u.full_name AS author FROM contact_notes n LEFT JOIN customer_users u ON u.id = n.author_id WHERE n.contact_id = ? ORDER BY n.created_at DESC, n.id DESC', [$id]);
    return $c;
}
function ct_vessels(int $cid): array {
    return all('SELECT cv.*, v.name, v.imo, c.name AS customer_name FROM contact_vessels cv JOIN vessels v ON v.id = cv.vessel_id LEFT JOIN customers c ON c.id = v.customer_id WHERE cv.contact_id = ? ORDER BY cv.is_primary DESC, v.name', [$cid]);
}
/** Contacts of one vessel (vessel page card). */
function &ct_vessel_memo(): array { static $m = []; return $m; }
/** R97-386: the contacts of every vessel of a page in one statement (same columns and order as ct_for_vessel), and the name and customer of each vessel in one more. */
function ct_for_vessel_prime(array $vids): void {
    $vids = array_values(array_unique(array_filter(array_map('intval', $vids)))); if (!$vids || !ct_has()) return;
    $memo = &ct_vessel_memo(); $todo = array_values(array_filter($vids, fn($v) => !isset($memo[$v]))); if (count($todo) < 2) return;
    try {
        $in = implode(',', $todo); $by = array_fill_keys($todo, []);
        foreach (all('SELECT ct.*, cv.role AS vessel_role, cv.is_primary, ' . (co_has() ? 'co.name' : 'ct.company') . ' AS company_name, cv.vessel_id AS cv_vessel_id FROM contact_vessels cv JOIN contacts ct ON ct.id = cv.contact_id' . ct_lock_sql('ct') . ' ' . (co_has() ? 'LEFT JOIN companies co ON co.id = ct.company_id ' : '') . 'WHERE cv.vessel_id IN (' . $in . ') AND ct.is_active = 1 ORDER BY cv.is_primary DESC, ct.full_name') as $r) { $k = (int)$r['cv_vessel_id']; unset($r['cv_vessel_id']); if (isset($by[$k])) $by[$k][] = $r; }
        foreach ($by as $k => $rows) $memo[$k] = $rows;
        $head = &ct_vessel_head_memo(); foreach (all('SELECT id, name, customer_id FROM vessels WHERE id IN (' . $in . ')') as $v) $head[(int)$v['id']] = ['name' => (string)$v['name'], 'customer_id' => (int)$v['customer_id']];
    } catch (Throwable $e) { /* the page reads per vessel as before */ }
}
function &ct_vessel_head_memo(): array { static $m = []; return $m; }
/** Name and customer of a vessel for the «e-mail all» link — one statement per vessel and request. */
function ct_vessel_head(int $vid): array { $m = &ct_vessel_head_memo(); if (!isset($m[$vid])) { $v = one('SELECT name, customer_id FROM vessels WHERE id = ?', [$vid]); $m[$vid] = ['name' => (string)($v['name'] ?? ''), 'customer_id' => (int)($v['customer_id'] ?? 0)]; } return $m[$vid]; }
function ct_for_vessel(int $vid): array {
    if (!ct_has()) return [];
    $memo = &ct_vessel_memo(); if (isset($memo[$vid])) return $memo[$vid];   // R97-147: projects of the same vessel on one page ask once
    return $memo[$vid] = all('SELECT ct.*, cv.role AS vessel_role, cv.is_primary, ' . (co_has() ? 'co.name' : 'ct.company') . ' AS company_name FROM contact_vessels cv JOIN contacts ct ON ct.id = cv.contact_id' . ct_lock_sql('ct') . ' ' . (co_has() ? 'LEFT JOIN companies co ON co.id = ct.company_id ' : '') . 'WHERE cv.vessel_id = ? AND ct.is_active = 1 ORDER BY cv.is_primary DESC, ct.full_name', [$vid]);
}
/** Filtered, paged list. $f: q, customer, vessel, category, status, soon, page */
function ct_list(array $f, int $per = 50): array {
    $w = []; $b = [];
    $co = co_has();
    if (($f['q'] ?? '') !== '') { $l = '%' . $f['q'] . '%'; $w[] = '(ct.full_name LIKE ? OR ct.email LIKE ? OR ' . ($co ? 'co.name' : 'ct.company') . ' LIKE ? OR ct.position LIKE ? OR c.name LIKE ? OR ct.interests LIKE ? OR ct.phone LIKE ? OR ct.mobile LIKE ?' . (function_exists('ctp_has') && ctp_has() ? ' OR EXISTS (SELECT 1 FROM contact_points cp WHERE cp.contact_id = ct.id AND cp.value LIKE ?)' : '') . ')'; array_push($b, $l, $l, $l, $l, $l, $l, $l, $l); if (function_exists('ctp_has') && ctp_has()) $b[] = $l;   /* R97-463: also the further addresses and numbers */ }
    if ($co && ctype_digit((string)($f['company'] ?? ''))) { if (cc_has()) { $w[] = '(ct.company_id = ? OR EXISTS (SELECT 1 FROM contact_companies cc WHERE cc.contact_id = ct.id AND cc.company_id = ?))'; $b[] = (int)$f['company']; $b[] = (int)$f['company']; } else { $w[] = 'ct.company_id = ?'; $b[] = (int)$f['company']; } } elseif ($co && ($f['company'] ?? '') === 'none') $w[] = 'ct.company_id IS NULL';
    if ($co && ($f['channel'] ?? '') !== '' && isset(ct_channels()[$f['channel']])) { $w[] = 'FIND_IN_SET(?, ct.channels)'; $b[] = $f['channel']; }
    if ($co && ($f['sub'] ?? '') !== '' && isset(ct_subscriptions()[$f['sub']])) { $w[] = 'FIND_IN_SET(?, ct.subscriptions)'; $b[] = $f['sub']; }
    if (($f['brand'] ?? '') !== '' && function_exists('kym_has') && kym_has()) { $w[] = 'FIND_IN_SET(?, ct.brands)'; $b[] = kym_site($f['brand']); }   // R97-050
    if (!empty($f['ids'])) { $ids = array_values(array_filter(array_map('intval', (array)$f['ids']))); if ($ids) { $w[] = 'ct.id IN (' . implode(',', $ids) . ')'; } else $w[] = '0'; }
    if (($f['customer'] ?? '') === 'none') $w[] = 'ct.customer_id IS NULL'; elseif (ctype_digit((string)($f['customer'] ?? ''))) { $w[] = 'ct.customer_id = ?'; $b[] = (int)$f['customer']; }
    if (ctype_digit((string)($f['vessel'] ?? ''))) { $w[] = 'EXISTS (SELECT 1 FROM contact_vessels x WHERE x.contact_id = ct.id AND x.vessel_id = ?)'; $b[] = (int)$f['vessel']; }
    elseif (($f['vessel'] ?? '') === 'none') $w[] = 'NOT EXISTS (SELECT 1 FROM contact_vessels x WHERE x.contact_id = ct.id)';
    if (($f['category'] ?? '') !== '' && isset(ct_categories()[$f['category']])) { [$cs_, $cn_] = ct_cat_sql('ct'); $w[] = $cs_; for ($i_ = 0; $i_ < $cn_; $i_++) $b[] = $f['category']; }   // R97-468: also a further category
    if (($f['status'] ?? 'active') === 'active') $w[] = 'ct.is_active = 1'; elseif (($f['status'] ?? '') === 'inactive') $w[] = 'ct.is_active = 0';
    if (($f['soon'] ?? '') === 'birthday') $w[] = "ct.birthday IS NOT NULL AND DATEDIFF(DATE_ADD(ct.birthday, INTERVAL YEAR(CURDATE()) - YEAR(ct.birthday) + IF(DATE_FORMAT(ct.birthday,'%m-%d') < DATE_FORMAT(CURDATE(),'%m-%d'), 1, 0) YEAR), CURDATE()) BETWEEN 0 AND 30";
    elseif (($f['soon'] ?? '') === 'nameday') $w[] = "ct.nameday_md IS NOT NULL AND DATEDIFF(STR_TO_DATE(CONCAT(YEAR(CURDATE()) + IF(ct.nameday_md < DATE_FORMAT(CURDATE(),'%m-%d'), 1, 0), '-', ct.nameday_md), '%Y-%m-%d'), CURDATE()) BETWEEN 0 AND 30";
    if (ct_lock_sql('ct') !== '') $w[] = 'ct.is_locked = 0';   // R97-409
    $where = $w ? 'WHERE ' . implode(' AND ', $w) : '';
    $from = "FROM contacts ct LEFT JOIN customers c ON c.id = ct.customer_id " . ($co ? "LEFT JOIN companies co ON co.id = ct.company_id " : "") . $where;
    $total = (int)scalar("SELECT COUNT(*) $from", $b);
    if ($per <= 0) { $per = max(1, $total); }
    $pages = max(1, (int)ceil($total / $per)); $page = min($pages, max(1, (int)($f['page'] ?? 1)));
    $rows = all("SELECT ct.*, c.name AS customer_name, " . ($co ? "co.name AS company_name, co.kind AS company_kind" : "ct.company AS company_name, NULL AS company_kind") . ", (SELECT COUNT(*) FROM contact_notes n WHERE n.contact_id = ct.id) AS n_notes,
                 (SELECT GROUP_CONCAT(CONCAT(v.name, IF(cv.role IS NULL OR cv.role = '', '', CONCAT(' (', cv.role, ')'))) ORDER BY cv.is_primary DESC, v.name SEPARATOR '; ') FROM contact_vessels cv JOIN vessels v ON v.id = cv.vessel_id WHERE cv.contact_id = ct.id) AS vessel_list
                 $from ORDER BY c.name, " . ($co ? "co.name" : "ct.company") . ", ct.full_name LIMIT $per OFFSET " . (($page - 1) * $per), $b);
    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages, 'per' => $per];
}
/** Birthdays and name days in the next $days days, soonest first. */
function ct_upcoming(int $days = 30): array {
    if (!ct_has()) return [];
    $rows = all('SELECT ct.id, ct.full_name, ct.company, ct.birthday, ct.nameday_md, c.name AS customer_name FROM contacts ct LEFT JOIN customers c ON c.id = ct.customer_id WHERE ct.is_active = 1' . ct_lock_sql('ct') . ' AND (ct.birthday IS NOT NULL OR ct.nameday_md IS NOT NULL)');
    $out = [];
    foreach ($rows as $r) {
        if ($r['birthday'] && ($n = ct_next(substr($r['birthday'], 5))) && $n['days'] <= $days) $out[] = ['kind' => 'birthday', 'contact' => $r, 'days' => $n['days'], 'date' => $n['date'], 'age' => ct_year_known($r['birthday']) ? (int)substr($n['date'], 0, 4) - (int)substr($r['birthday'], 0, 4) : null];
        if ($r['nameday_md'] && ($n = ct_next($r['nameday_md'])) && $n['days'] <= $days) $out[] = ['kind' => 'nameday', 'contact' => $r, 'days' => $n['days'], 'date' => $n['date'], 'age' => null];
    }
    usort($out, fn($a, $b) => [$a['days'], $a['contact']['full_name']] <=> [$b['days'], $b['contact']['full_name']]);
    return $out;
}
/** The list filters as they arrive in a GET or POST. */
function ct_filters_from_request(array $src): array {
    return ['q' => trim((string)($src['q'] ?? '')), 'customer' => (string)($src['customer'] ?? ''), 'company' => (string)($src['company'] ?? ''), 'vessel' => (string)($src['vessel'] ?? ''), 'category' => (string)($src['category'] ?? ''),
            'status' => (string)($src['status'] ?? 'active'), 'soon' => (string)($src['soon'] ?? ''), 'channel' => (string)($src['channel'] ?? ''), 'sub' => (string)($src['sub'] ?? ''), 'brand' => in_array($src['brand'] ?? '', ['golden', 'kyma'], true) ? (string)$src['brand'] : '', 'page' => (int)($src['page'] ?? 1)];   // R97-050: brand
}
/** Ids of every contact matching the filters (bulk actions). */
function ct_ids(array $f): array {
    $l = ct_list($f, 0);
    return array_map(fn($r) => (int)$r['id'], $l['rows']);
}
function ct_delete_many(array $ids): int {
    require_ct_manage();   // R75-005
    $ids = array_values(array_filter(array_map('intval', $ids), fn($i) => $i > 0 && !ct_lock_hidden($i))); if (!$ids) return 0;
    $in = implode(',', $ids);
    q("DELETE FROM contact_notes WHERE contact_id IN ($in)"); q("DELETE FROM contact_vessels WHERE contact_id IN ($in)"); if (function_exists('ctp_delete')) ctp_delete($ids);
    q("DELETE FROM contacts WHERE id IN ($in)");
    return count($ids);
}
function ct_set_many(array $ids, string $field, ?string $value): int {
    require_staff();
    $ids = array_values(array_filter(array_map('intval', $ids), fn($i) => $i > 0 && !ct_lock_hidden($i))); if (!$ids || !in_array($field, ['is_active', 'add_sub', 'remove_sub'], true)) return 0;
    $in = implode(',', $ids);
    if ($field === 'is_active') q("UPDATE contacts SET is_active = ? WHERE id IN ($in)", [(int)$value]);
    elseif (isset(ct_subscriptions()[(string)$value])) {
        foreach (all("SELECT id, subscriptions FROM contacts WHERE id IN ($in)") as $r) {
            $set = array_filter(explode(',', (string)$r['subscriptions']));
            $set = $field === 'add_sub' ? array_unique(array_merge($set, [$value])) : array_diff($set, [$value]);
            q('UPDATE contacts SET subscriptions = ? WHERE id = ?', [$set ? implode(',', $set) : null, $r['id']]);
        }
    }
    return count($ids);
}
/** Download the filtered list as a UTF-8 CSV (opens in Excel) — for campaigns, newsletters, events. */
function ct_export_csv(array $f): void {
    require_export_people('contacts');   // R97-047
    $l = ct_list($f, 0); export_log('contacts', count($l['rows']));
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="GAS-contacts-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Full name', 'Company', 'Customer', 'Category', 'Position', 'Email', 'Phone', 'Mobile', 'Vessels', 'Channels', 'Subscriptions', 'Birthday', 'Name day', 'Interests', 'Active', 'Other e-mails', 'Other mobiles', 'Other phones'], ';'); $xp = function_exists('ctp_many') ? ctp_many(array_column($l['rows'], 'id')) : [];   // R97-463
    foreach ($l['rows'] as $r) fputcsv($out, [$r['full_name'], $r['company_name'], $r['customer_name'], ct_cat_labels($r), $r['position'], $r['email'], $r['phone'], $r['mobile'], $r['vessel_list'],
        implode('; ', array_map(fn($k) => ct_channels()[$k] ?? $k, array_filter(explode(',', (string)($r['channels'] ?? ''))))), implode('; ', array_map(fn($k) => ct_subscriptions()[$k] ?? $k, array_filter(explode(',', (string)($r['subscriptions'] ?? ''))))),
        $r['birthday'] ? (ct_year_known($r['birthday']) ? date('d.m.Y', strtotime($r['birthday'])) : substr($r['birthday'], 8, 2) . '.' . substr($r['birthday'], 5, 2)) : '', $r['nameday_md'] ? substr($r['nameday_md'], 3, 2) . '.' . substr($r['nameday_md'], 0, 2) : '', $r['interests'], $r['is_active'] ? 'yes' : 'no', implode('; ', $xp[(int)$r['id']]['email'] ?? []), implode('; ', $xp[(int)$r['id']]['mobile'] ?? []), implode('; ', $xp[(int)$r['id']]['phone'] ?? [])], ';');
    fclose($out); exit;
}
function ct_summary(): array {
    if (!ct_has()) return ['n' => 0, 'companies' => 0, 'vessels' => 0, 'birthdays' => 0, 'namedays' => 0];
    $s = one('SELECT COUNT(*) n, COUNT(DISTINCT COALESCE(customer_id, company)) companies FROM contacts WHERE is_active = 1' . ct_lock_sql('contacts')) ?: [];
    $s['vessels'] = (int)scalar('SELECT COUNT(DISTINCT vessel_id) FROM contact_vessels cv JOIN contacts ct ON ct.id = cv.contact_id AND ct.is_active = 1' . ct_lock_sql('ct'));
    $up = ct_upcoming(30);
    $s['birthdays'] = count(array_filter($up, fn($x) => $x['kind'] === 'birthday'));
    $s['namedays'] = count(array_filter($up, fn($x) => $x['kind'] === 'nameday'));
    return $s;
}

/* ------------------------------------------------------------ R97-466: contacts of people who left the company pass to the CEO */
/** The account of the CEO (active staff account with the role CEO), or null. */
/** R97-469: the account of the CEO. First the staff role named exactly CEO (as before); then a role whose name carries the title (CEO with other words, Chief Executive,
 *  Managing Director, Διευθύνων Σύμβουλος); then the Owner scope, only when exactly one active account holds it - with several owners nobody is guessed.
 *  Active staff accounts only, lowest id first. */
function ct_ceo_pick(array $rows): ?array {
    $out = fn(array $r) => ['id' => (int)$r['id'], 'full_name' => (string)($r['full_name'] ?? '')];
    $nm = fn(array $r) => trim(mb_strtolower((string)($r['role_name'] ?? ''), 'UTF-8'));
    foreach ($rows as $r) if ($nm($r) === 'ceo') return $out($r);
    foreach ($rows as $r) if (preg_match('/(^|[^a-z])ceo([^a-z]|$)|chief executive|managing director|διευθύνων σύμβουλος|διευθυνων συμβουλος/u', $nm($r))) return $out($r);
    $own = array_values(array_filter($rows, fn($r) => (string)($r['scope'] ?? '') === 'owner'));
    return count($own) === 1 ? $out($own[0]) : null;
}
function ct_ceo_account(): ?array { try { return ct_ceo_pick(all("SELECT cu.id, cu.full_name, sr.name AS role_name, COALESCE(sr.scope, '') AS scope FROM customer_users cu JOIN staff_roles sr ON sr.id = cu.staff_role_id WHERE cu.is_active = 1 AND cu.role <> 'customer' ORDER BY cu.id")); } catch (Throwable $e) { return null; } }
/**
 * When the relationship owner of a contact - or the person a private contact is locked by - has left the company, the contact passes to the CEO:
 * relationship owner = CEO; a private contact stays private and its lock is recorded on the CEO. «Left» = the staff account is closed and the person
 * is no longer employed in HR (or has no HR record), or the account no longer exists; an account that is only switched off while the person is still
 * employed is left alone. A note is written on each contact and the CEO gets one notice. Runs with the daily work and when HR ends an employment.
 */
function ct_leavers_to_ceo(): string {
    if (!ct_has() || !(bool) scalar("SHOW COLUMNS FROM contacts LIKE 'owner_id'")) return 'leavers -'; $ceo = ct_ceo_account(); if (!$ceo) return 'leavers no-ceo'; $cid = (int)$ceo['id'];
    try { $gone = all("SELECT cu.id, cu.full_name FROM customer_users cu LEFT JOIN hr_people hp ON hp.user_id = cu.id WHERE cu.role <> 'customer' AND cu.is_active = 0 AND (hp.id IS NULL OR hp.is_active = 0) GROUP BY cu.id, cu.full_name"); }
    catch (Throwable $e) { $gone = all("SELECT id, full_name FROM customer_users WHERE role <> 'customer' AND is_active = 0"); }
    $names = []; foreach ($gone as $g) $names[(int)$g['id']] = (string)$g['full_name']; unset($names[$cid]); $lock = ct_lock_has();
    $w = 'ct.owner_id IS NOT NULL AND ct.owner_id <> ' . $cid . ' AND (' . ($names ? 'ct.owner_id IN (' . implode(',', array_keys($names)) . ') OR ' : '') . 'NOT EXISTS (SELECT 1 FROM customer_users x WHERE x.id = ct.owner_id))';
    $rows = all('SELECT ct.id, ct.owner_id' . ($lock ? ', ct.is_locked, ct.locked_by' : ', 0 AS is_locked, NULL AS locked_by') . ' FROM contacts ct WHERE ' . $w . ' LIMIT 5000');
    if ($lock && $names) foreach (all('SELECT ct.id, ct.owner_id, ct.is_locked, ct.locked_by FROM contacts ct WHERE ct.is_locked = 1 AND ct.locked_by IN (' . implode(',', array_keys($names)) . ') AND (ct.owner_id IS NULL OR ct.owner_id = ' . $cid . ') LIMIT 5000') as $r) $rows[] = $r;
    if (!$rows) return 'leavers 0'; $n = 0; $np = 0; $seen = [];
    foreach ($rows as $r) { $id = (int)$r['id']; if (isset($seen[$id])) continue; $seen[$id] = 1; $who = $names[(int)$r['owner_id']] ?? ($names[(int)($r['locked_by'] ?? 0)] ?? '');
        q('UPDATE contacts SET owner_id = ? WHERE id = ?', [$cid, $id]);
        if ($lock && !empty($r['is_locked'])) { q('UPDATE contacts SET locked_by = ?, locked_by_name = ? WHERE id = ?', [$cid, (string)$ceo['full_name'], $id]); $np++; }
        try { q('INSERT INTO contact_notes (contact_id, author_id, body) VALUES (?,?,?)', [$id, $cid, t_in('ct.leaver_note', 'en', ['who' => $who !== '' ? $who : '—', 'ceo' => (string)$ceo['full_name']])]); } catch (Throwable $e) {}
        $n++; }
    try { if (function_exists('nf_push')) nf_push([$cid], 'contacts', 'ct:leavers:' . date('Ymd'), t('ct.leaver_nf_t', ['n' => $n]), t('ct.leaver_nf_b', ['n' => $n, 'p' => $np]), url('contacts'), null, 'Portal'); } catch (Throwable $e) {}
    return 'leavers ' . $n . ($np ? ' (' . $np . ' private)' : '');
}

/* ------------------------------------------------------------ save */
function ct_save_from_post(int $id): int {
    if (function_exists('ctp_check_post')) ctp_check_post();   // R97-463: a refused further address or number stops the save before anything is written
    require_staff(); $u = current_user();
    $str = fn(string $k, int $max) => ($v = trim((string)($_POST[$k] ?? ''))) === '' ? null : mb_substr($v, 0, $max);
    $name = $str('full_name', 120); if (!$name) throw new RuntimeException(t('ct.need_name'));
    $cid = (int)($_POST['customer_id'] ?? 0) ?: null;
    if ($cid && !scalar('SELECT COUNT(*) FROM customers WHERE id = ?', [$cid])) $cid = null;
    $coid = null; $coName = null;
    if (co_has()) {
        $coid = (int)($_POST['company_id'] ?? 0) ?: null;
        if (($_POST['company_id'] ?? '') === 'new' && ($nn = trim((string)($_POST['new_company'] ?? ''))) !== '' && ct_manage()) { $coid = co_find($nn, co_norm_kind((string)($_POST['new_company_kind'] ?? '')) ?? 'owner', true); }   // R85-001: new organisation from the person form
        if ($coid) { $co = co_load($coid); if (!$co) $coid = null; else { $coName = $co['name']; if (!$cid && $co['customer_id']) $cid = (int)$co['customer_id']; } }
        if (!$coid && $cid) { $coid = scalar('SELECT id FROM companies WHERE customer_id = ? LIMIT 1', [$cid]) ?: null; if ($coid) $coName = scalar('SELECT name FROM companies WHERE id = ?', [$coid]); }
    } else $coName = $str('company', 160);
    $channels = co_has() ? implode(',', array_intersect(array_keys(ct_channels()), (array)($_POST['channels'] ?? []))) : null;
    $subs = co_has() ? implode(',', array_intersect(array_keys(ct_subscriptions()), (array)($_POST['subscriptions'] ?? []))) : null;
    $cat = ct_norm_category((string)($_POST['category'] ?? '')) ?? 'other'; if ($cat === 'other' && ($gc = ct_cat_guess((string)($_POST['position'] ?? ''))) !== '') $cat = $gc;   // R97-040: a clear job title sets the category
    $email = $str('email', 190); if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException(t('ct.bad_email'));
    $bday = ct_parse_birthday((string)($_POST['birthday'] ?? ''));
    if (($bd = trim((string)($_POST['birthday_md'] ?? ''))) !== '' && !$bday) { $md = ct_parse_md($bd); $bday = $md ? '1900-' . $md : null; }
    $nd = ct_parse_md((string)($_POST['nameday'] ?? ''));
    $uid = (int)($_POST['user_id'] ?? 0) ?: null;
    $vals = [$cid, $coName, $name, $str('position', 120), $cat, $email ? strtolower($email) : null, $str('phone', 60), $str('mobile', 60), $bday, $nd, $str('interests', 4000), $uid, isset($_POST['is_active']) ? (int)!empty($_POST['is_active']) : 1];
    if ($id) {
        if (!one('SELECT id FROM contacts WHERE id = ?', [$id])) throw new RuntimeException(t('err.notfound'));
        ct_lock_guard($id);   // R97-409
        $vals[] = $id;
        q('UPDATE contacts SET customer_id = ?, company = ?, full_name = ?, position = ?, category = ?, email = ?, phone = ?, mobile = ?, birthday = ?, nameday_md = ?, interests = ?, user_id = ?, is_active = ? WHERE id = ?', $vals);
    } else {
        $vals[] = (int)$u['id'];
        q('INSERT INTO contacts (customer_id, company, full_name, position, category, email, phone, mobile, birthday, nameday_md, interests, user_id, is_active, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)', $vals);
        $id = (int) db()->lastInsertId();
    }
    if (ct_cats_has() && isset($_POST['cats_form'])) q('UPDATE contacts SET categories = ? WHERE id = ?', [ct_cats_tidy((array)($_POST['categories'] ?? []), $cat), $id]);   // R97-468: further categories
    if (cc_has()) { $others = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['other_companies'] ?? []))))); q('DELETE FROM contact_companies WHERE contact_id = ?', [$id]); foreach (array_unique(array_merge($coid ? [$coid] : [], $others)) as $oc) if (scalar('SELECT 1 FROM companies WHERE id = ?', [$oc])) q('INSERT IGNORE INTO contact_companies (contact_id, company_id) VALUES (?, ?)', [$id, $oc]); }   // R85-002: a person may belong to several organisations
    if (co_has()) q('UPDATE contacts SET company_id = ?, channels = ?, subscriptions = ? WHERE id = ?', [$coid, $channels ?: null, $subs ?: null, $id]);
    if (ct_origin_has()) q('UPDATE contacts SET needs_review = 0 WHERE id = ? AND needs_review = 1', [$id]);   // R97-040: saved by a person = reviewed
    if (!empty($_POST['lock_form']) && ct_lock_has() && ct_lock_sees()) ct_lock_set($id, !empty($_POST['is_locked']));   // R97-409
    if (!empty($_POST['grt_form']) && function_exists('grt_has') && grt_has()) { $ow = (int)($_POST['owner_id'] ?? 0); if ($ow && !scalar("SELECT 1 FROM customer_users WHERE id = ? AND is_active = 1 AND role IN ('staff','admin')", [$ow])) $ow = 0; q('UPDATE contacts SET owner_id = ?, greet_name = ? WHERE id = ?', [$ow ?: null, $str('greet_name', 60), $id]); grt_no_greet_set($id, !empty($_POST['no_greet']), t('grt.ng_why_form')); }   // R97-398: relationship owner, how to address, no greetings
    if (isset($_POST['nl_lang']) && function_exists('nl_tr_has') && nl_tr_has()) { $nlg = (string)$_POST['nl_lang']; q('UPDATE contacts SET nl_lang = ? WHERE id = ?', [isset(NL_LANGS[$nlg]) ? $nlg : null, $id]); }   // R97-203: the language this person receives newsletters in (empty = English)
    if (function_exists('kym_has') && kym_has() && isset($_POST['brands_form'])) kym_brand_set('contact', $id, (array)($_POST['brands'] ?? []));   // R97-050: the brand marking is set by hand on the form
    // vessels: vessel[] with role[vid] and primary
    if (isset($_POST['vessel'])) {
        q('DELETE FROM contact_vessels WHERE contact_id = ?', [$id]);
        $primary = (int)($_POST['primary_vessel'] ?? 0);
        foreach ((array)$_POST['vessel'] as $vid) {
            $vid = (int)$vid; if (!$vid || !scalar('SELECT COUNT(*) FROM vessels WHERE id = ?', [$vid])) continue;
            $role = mb_substr(trim((string)($_POST['vrole'][$vid] ?? '')), 0, 80) ?: null;
            q('INSERT IGNORE INTO contact_vessels (contact_id, vessel_id, role, is_primary) VALUES (?,?,?,?)', [$id, $vid, $role, (int)($vid === $primary)]);
        }
    }
    $note = trim((string)($_POST['note'] ?? ''));
    if ($note !== '') ct_note_add($id, $note);
    if (function_exists('crm_ct_track')) crm_ct_track($id);   // R97-406: a change of organisation or position is kept as history
    if (function_exists('ctp_save_from_post')) ctp_save_from_post($id);   // R97-463: further e-mail addresses and numbers
    return $id;
}
function ct_delete(int $id): void {
    require_ct_manage();   // R75-005
    ct_lock_guard($id);
    q('DELETE FROM contact_notes WHERE contact_id = ?', [$id]);
    q('DELETE FROM contact_vessels WHERE contact_id = ?', [$id]); if (function_exists('ctp_delete')) ctp_delete([$id]);
    q('DELETE FROM contacts WHERE id = ?', [$id]);
}
function ct_note_add(int $cid, string $body): int {
    ct_lock_guard($cid); $u = current_user();
    q('INSERT INTO contact_notes (contact_id, author_id, body) VALUES (?,?,?)', [$cid, (int)$u['id'], mb_substr($body, 0, 8000)]);
    return (int) db()->lastInsertId();
}
function ct_note_delete(int $nid): void {
    $u = current_user();
    $n = one('SELECT * FROM contact_notes WHERE id = ?', [$nid]); if (!$n) return;
    if ((int)$n['author_id'] !== (int)$u['id'] && !is_cp_admin()) throw new RuntimeException(t('err.notfound'));
    q('DELETE FROM contact_notes WHERE id = ?', [$nid]);
}

/** Vessel by name, IMO or a loose spelling ("MY GY-85-02" = "MY-GY-85-02" = "gy8502"). */
function ct_find_vessel(string $name): ?int {
    static $idx = null;
    $norm = fn(string $s) => preg_replace('/^(my|sy|mv|ms)/', '', preg_replace('/[^a-z0-9]/', '', mb_strtolower($s)));
    if ($idx === null) { $idx = []; foreach (all('SELECT id, name, imo FROM vessels') as $v) { $idx[$norm($v['name'])] = (int)$v['id']; if ($v['imo']) $idx[$norm((string)$v['imo'])] = (int)$v['id']; } }
    if (function_exists('vm_has') && vm_has()) { $vid = vm_find($name, preg_match('/^\d{7}$/', trim($name)) ? trim($name) : null); if ($vid) return $vid; }   // R30-001
    $k = $norm($name);
    return $k !== '' && isset($idx[$k]) ? $idx[$k] : null;
}

/* ------------------------------------------------------------ Excel import: contacts */
/** R97-177: category-only update. Contacts that exist (matched by e-mail) get the category of the file; nothing else is touched, no contact is created.
 *  A category the portal does not know leaves the contact as it is. Each change is listed, and a real run keeps the previous values in storage/private for a reversal. */
function ct_import_categories(string $path, bool $dry): array {
    if (!ct_has()) throw new RuntimeException(t('ct.need_r17'));
    $rows = xlsx_rows($path);
    $res = ['rows' => 0, 'contacts_upd' => 0, 'contacts_same' => 0, 'skipped' => [], 'warnings' => []];
    $hi = null; $ce = null; $cc = null; $cn = null;
    foreach (array_slice($rows, 0, 15, true) as $i => $r) {
        $e = $c = $n = null;
        foreach ($r as $k => $v) { $h = mb_strtolower(trim((string)$v)); if ($h === '') continue;
            if ($e === null && (str_contains($h, 'mail'))) $e = $k;
            if ($c === null && in_array($h, ['category', 'κατηγορία', 'categoria'], true)) $c = $k;
            if ($n === null && in_array($h, ['person', 'name', 'full name', 'contact', 'nome', 'όνομα'], true)) $n = $k; }
        if ($e !== null && $c !== null) { $hi = $i; $ce = $e; $cc = $c; $cn = $n; break; }
    }
    if ($hi === null) throw new RuntimeException(t('im.no_header', ['cols' => 'E-mail, Category']));
    $cats = ct_categories(); $undo = [];
    $out = pm_import_tx($dry, function () use ($rows, $hi, $ce, $cc, $cn, $cats, &$res, &$undo) {
        $seen = [];
        foreach (array_slice($rows, $hi + 1, null, true) as $i => $r) {
            if (!array_filter($r, fn($c) => trim((string)$c) !== '')) continue;
            $res['rows']++; $line = $i + 1;
            $email = strtolower(trim((string)($r[$ce] ?? ''))); $raw = trim((string)($r[$cc] ?? '')); $label = $cn !== null ? mb_substr(trim((string)($r[$cn] ?? '')), 0, 80) : '';
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { $res['skipped'][] = [$line, t('ct.im_bademail', ['v' => $label !== '' ? $label : '—'])]; continue; }
            if (isset($seen[$email])) continue; $seen[$email] = 1;
            if ($raw === '') { $res['contacts_same']++; continue; }
            $cat = ct_norm_category($raw);
            if ($cat === null) { $res['skipped'][] = [$line, t('ct.im_cat_unknown', ['v' => $raw, 'n' => $label])]; continue; }
            $c = one('SELECT id, full_name, category FROM contacts WHERE email = ? LIMIT 1', [$email]);
            if (!$c) { $res['skipped'][] = [$line, t('ct.im_cat_notfound', ['n' => $label !== '' ? $label : '—'])]; continue; }
            if ((string)$c['category'] === $cat) { $res['contacts_same']++; continue; }
            q('UPDATE contacts SET category = ? WHERE id = ?', [$cat, $c['id']]);
            $undo[] = [(int)$c['id'], (string)$c['category'], $cat];
            $res['contacts_upd']++; $res['warnings'][] = [$line, t('ct.im_cat_change', ['n' => (string)$c['full_name'], 'a' => $cats[$c['category']] ?? (string)$c['category'], 'b' => $cats[$cat]])];
        }
        return $res;
    });
    if (!$dry && $undo) { $d = dirname(__DIR__) . '/storage/private';   /* R97-178: CP_ROOT exists only in the API */ if (!is_dir($d)) @mkdir($d, 0700, true); @file_put_contents($d . '/ct_category_' . date('Ymd_His') . '.json', json_encode(['by' => (int)(current_user()['id'] ?? 0), 'changes' => $undo])); }
    return $out;
}

function ct_import(string $path, bool $dry): array {
    if (!ct_has()) throw new RuntimeException(t('ct.need_r17'));
    $rows = xlsx_rows($path);
    $res = ['rows' => 0, 'contacts_new' => 0, 'contacts_upd' => 0, 'companies_new' => 0, 'links_new' => 0, 'notes_new' => 0, 'skipped' => [], 'warnings' => []];
    $hdr = pm_import_header($rows, ['name' => ['Full name', 'Name', 'Contact', 'Full Name', 'Person']]);
    if ($hdr === null) throw new RuntimeException(t('im.no_header', ['cols' => 'Full name']));
    [$hi, $map] = $hdr;
    $map += xlsx_header_map($rows[$hi], ['company' => ['Company', 'Customer', 'Organisation', 'Organization', 'Owner', 'Firm'], 'category' => ['Category', 'Type', 'Kind', 'Group'], 'position' => ['Position', 'Title', 'Job title', 'Role', 'Function'],
                                         'email' => ['Email', 'E-mail', 'Mail', 'Email 1', 'E-mail 1'], 'phone' => ['Phone', 'Telephone', 'Tel', 'Office phone', 'Work phone', 'Phone 1'], 'mobile' => ['Mobile', 'Cell', 'GSM', 'Mobile phone', 'Mobile 1'],
                                         'private' => ['Private', 'Private contact', 'Locked'], 'rel_owner' => ['Relationship owner', 'Account owner', 'Kept by', 'Wishes from'],   /* R97-465 */
                                         'vessels' => ['Vessels', 'Vessel', 'Yachts', 'Yacht', 'Ships'], 'birthday' => ['Birthday', 'Date of birth', 'DOB', 'Birth date', 'Born'], 'nameday' => ['Name day', 'Nameday', 'Name-day', 'Saint day'], 'nl_lang' => ['Language', 'Lang', 'Newsletter language'],
                                         'interests' => ['Interests', 'Hobbies', 'Likes'], 'notes' => ['Notes', 'Note', 'Remarks', 'Comments', 'Comment'], 'active' => ['Active', 'Status'], 'country' => ['Country', 'Nation', 'Country of work'],
                                         'channels' => ['Channels', 'Communication', 'Communication methods', 'Contact by', 'Preferred channels'], 'subscriptions' => ['Subscriptions', 'Lists', 'Mailing lists', 'Opt-in', 'Campaigns']]);
    $g = fn(array $r, string $k) => ($map[$k] ?? null) !== null ? trim((string)($r[$map[$k]] ?? '')) : '';
    $u = current_user();
    /* R97-465: further addresses and numbers from numbered or named columns (Mobile 2, Email 2, Home phone, Other phone ... - the export of a phone) */
    $xcols = []; foreach ((array)$rows[$hi] as $ci => $hc) { $hn = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string)$hc))); if ($hn === '' || in_array($ci, $map, true)) continue;
        if (preg_match('/^(mobile|cell|gsm)( phone)? ?[2-9]$|^other mobile$/u', $hn)) $xcols[] = [$ci, 'mobile', '']; elseif (preg_match('/^e-?mail ?[2-9]$|^other e-?mail$/u', $hn)) $xcols[] = [$ci, 'email', ''];
        elseif (preg_match('/^(home|other|work|office) phone( ?[2-9])?$|^phone ?[2-9]$/u', $hn, $hm)) $xcols[] = [$ci, 'phone', in_array($hm[1] ?? '', ['home', 'other'], true) ? $hm[1] : '']; }
    return pm_import_tx($dry, function () use ($rows, $hi, $g, &$res, $u, $xcols) {
        foreach (array_slice($rows, $hi + 1, null, true) as $i => $r) {
            if (!array_filter($r, fn($c) => trim((string)$c) !== '')) continue;
            $res['rows']++; $line = $i + 1;
            $name = mb_substr($g($r, 'name'), 0, 120);
            if ($name === '') { $res['skipped'][] = [$line, t('ct.im_noname')]; continue; }
            $company = mb_substr($g($r, 'company'), 0, 160);
            $cid = $company !== '' ? scalar('SELECT id FROM customers WHERE LOWER(name) = LOWER(?) OR erp_code = ? ORDER BY is_active DESC LIMIT 1', [$company, $company]) : null;
            $cid = $cid ? (int)$cid : null;
            $coid = null;
            if (co_has() && $company !== '') {
                $before = $res['companies_new'] ?? 0;
                $coid = co_find($company, null, true, $res);
                if (($res['companies_new'] ?? 0) > $before) $res['warnings'][] = [$line, t('co.im_created', ['v' => $company])];
                if (!$cid && $coid) { $cc = scalar('SELECT customer_id FROM companies WHERE id = ?', [$coid]); if ($cc) $cid = (int)$cc; }
            }
            if ($coid && ($ctry = mb_substr($g($r, 'country'), 0, 80)) !== '') q("UPDATE companies SET country = ? WHERE id = ? AND (country IS NULL OR country = '')", [$ctry, $coid]);   // R97-041: the Country column fills the organisation's country when it has none
            $chRaw = $g($r, 'channels'); $channels = $chRaw === '' ? null : implode(',', ct_norm_set($chRaw, ct_channels(), 'ct.ch_'));
            $subRaw = $g($r, 'subscriptions'); $subs = $subRaw === '' ? null : implode(',', ct_norm_set($subRaw, ct_subscriptions(), 'ct.sub_'));
            $catRaw = $g($r, 'category'); $cat = null; $catMore = [];   // R97-468: several categories in the cell - the first is the main one
            if ($catRaw !== '') { [$ck_, $cb_] = ct_norm_categories($catRaw); foreach ($cb_ as $bv_) $res['warnings'][] = [$line, t('ct.im_badcat', ['v' => $bv_])]; $cat = $ck_[0] ?? 'other'; $catMore = array_slice($ck_, 1); }
            $email = strtolower(mb_substr($g($r, 'email'), 0, 190)) ?: null;
            if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) { $res['skipped'][] = [$line, t('ct.im_bademail', ['v' => $email])]; continue; }
            $bRaw = $g($r, 'birthday'); $bday = $bRaw === '' ? null : ct_parse_birthday($bRaw);
            if ($bRaw !== '' && !$bday) $res['warnings'][] = [$line, t('ct.im_baddate', ['v' => $bRaw])];
            $nRaw = $g($r, 'nameday'); $nd = $nRaw === '' ? null : ct_parse_md($nRaw);
            if ($nRaw !== '' && !$nd) $res['warnings'][] = [$line, t('ct.im_baddate', ['v' => $nRaw])];
            $activeRaw = mb_strtolower($g($r, 'active')); $active = $activeRaw === '' ? null : (in_array($activeRaw, ['0', 'no', 'n', 'false', 'inactive', 'όχι', 'ne', 'ні', 'не'], true) ? 0 : 1);
            $fields = ['company' => $company ?: null, 'position' => mb_substr($g($r, 'position'), 0, 120) ?: null, 'category' => $cat, 'email' => $email, 'phone' => mb_substr($g($r, 'phone'), 0, 60) ?: null,
                       'mobile' => mb_substr($g($r, 'mobile'), 0, 60) ?: null, 'birthday' => $bday, 'nameday_md' => $nd, 'interests' => mb_substr($g($r, 'interests'), 0, 4000) ?: null, 'is_active' => $active];
            // match: e-mail, else name + company (or name alone when unique)
            $c = $email ? one('SELECT * FROM contacts WHERE email = ? LIMIT 1', [$email]) : null;
            if (!$c) $c = one('SELECT * FROM contacts WHERE LOWER(full_name) = LOWER(?) AND (customer_id <=> ? OR LOWER(COALESCE(company, "")) = LOWER(?)' . (co_has() ? ' OR company_id <=> ?' : '') . ') LIMIT 1', co_has() ? [$name, $cid, $company, $coid] : [$name, $cid, $company]);
            if (!$c && $company === '') { $cands = all('SELECT * FROM contacts WHERE LOWER(full_name) = LOWER(?)', [$name]); if (count($cands) === 1) $c = $cands[0]; }
            if ($c && (ct_lock_hidden((int)$c['id']) || ct_lock_closed((int)$c['id']))) continue;   // R97-409, R97-410: an import never touches a private contact the importer may not see
            if ($c) {
                $fill = !empty($GLOBALS['ct_import_fill_only']);   // R97-041: for a contact that exists, fill only what is empty (category: only when still "Other")
                $blank = fn(string $k) => !isset($c[$k]) || trim((string)$c[$k]) === '' || ($k === 'category' && $c[$k] === 'other');
                $sets = []; $vals = []; if (!$fill) { $sets[] = 'full_name = ?'; $vals[] = $name; }
                if ($cid && (!$fill || empty($c['customer_id']))) { $sets[] = 'customer_id = ?'; $vals[] = $cid; }
                if (co_has()) { if ($coid && (int)($c['company_id'] ?? 0) !== (int)$coid && (!$fill || empty($c['company_id']))) { $sets[] = 'company_id = ?'; $vals[] = $coid; } if ($channels !== null && (!$fill || $blank('channels'))) { $sets[] = 'channels = ?'; $vals[] = $channels ?: null; } if ($subs !== null && (!$fill || $blank('subscriptions'))) { $sets[] = 'subscriptions = ?'; $vals[] = $subs ?: null; } }
                foreach ($fields as $k => $v) if ($v !== null && (string)($c[$k] ?? '') !== (string)$v && (!$fill || ($k !== 'is_active' && $blank($k)))) { $sets[] = "$k = ?"; $vals[] = $v; }
                if ($sets) { $vals[] = $c['id']; q('UPDATE contacts SET ' . implode(', ', $sets) . ' WHERE id = ?', $vals); $res['contacts_upd']++; } else $res['contacts_same'] = ($res['contacts_same'] ?? 0) + 1;
                $id = (int)$c['id'];
            } else {
                q('INSERT INTO contacts (customer_id, company, full_name, position, category, email, phone, mobile, birthday, nameday_md, interests, is_active, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
                  [$cid, $fields['company'], $name, $fields['position'], $cat ?: 'other', $email, $fields['phone'], $fields['mobile'], $bday, $nd, $fields['interests'], $active ?? 1, (int)$u['id']]);
                $id = (int) db()->lastInsertId(); $res['contacts_new']++;
                if (co_has()) q('UPDATE contacts SET company_id = ?, channels = ?, subscriptions = ? WHERE id = ?', [$coid, $channels ?: ($email ? 'email' : null), ($subs ?? ct_default_subs($email)) ?: null, $id]);   // R97-042: all four lists by default
            }
            if ($catMore && ct_cats_has()) { $cr_ = one('SELECT category, categories FROM contacts WHERE id = ?', [$id]); if ($cr_) { $nw_ = ct_cats_tidy(array_merge(array_slice(ct_cats_of($cr_), 1), $catMore), (string)$cr_['category']); if ((string)$nw_ !== (string)($cr_['categories'] ?? '')) { q('UPDATE contacts SET categories = ? WHERE id = ?', [$nw_, $id]); $res['cats_new'] = ($res['cats_new'] ?? 0) + 1; } } }   // R97-468: further categories are added, never taken away
            /* R97-465: further values, private mark and relationship owner */
            if ($xcols && function_exists('ctp_has') && ctp_has()) { $cur = one('SELECT email, mobile, phone FROM contacts WHERE id = ?', [$id]); $have = []; $nk = fn(string $k, string $v) => $k . ':' . ($k === 'email' ? strtolower($v) : preg_replace('/[^+\d]/', '', $v));
                foreach (CTP_KINDS as $k) if (trim((string)$cur[$k]) !== '') $have[$nk($k, (string)$cur[$k])] = 1; foreach (all('SELECT kind, value FROM contact_points WHERE contact_id = ?', [$id]) as $pr) $have[$nk((string)$pr['kind'], (string)$pr['value'])] = 1;
                foreach ($xcols as [$ci, $k, $lab]) { $v = ctp_clean($k, (string)($r[$ci] ?? '')); if ($v === '') continue;
                    if (($k === 'email' && !filter_var($v, FILTER_VALIDATE_EMAIL)) || ($k !== 'email' && !preg_match('/\d{3}/', $v))) { $res['warnings'][] = [$line, mb_substr($v, 0, 40)]; continue; }
                    if (isset($have[$nk($k, $v)])) continue; $have[$nk($k, $v)] = 1;
                    if (trim((string)$cur[$k]) === '') { q("UPDATE contacts SET $k = ? WHERE id = ?", [$v, $id]); $cur[$k] = $v; continue; }
                    if ((int) scalar('SELECT COUNT(*) FROM contact_points WHERE contact_id = ? AND kind = ?', [$id, $k]) >= CTP_MAX) continue;
                    q('INSERT INTO contact_points (contact_id, kind, value, label, sort_no) VALUES (?,?,?,?,?)', [$id, $k, $v, $lab !== '' ? $lab : null, 50]); $res['points_new'] = ($res['points_new'] ?? 0) + 1; } }
            $pvRaw = mb_strtolower($g($r, 'private'));
            if (in_array($pvRaw, ['1', 'yes', 'y', 'true', 'x', 'private', 'locked', 'ναι', 'si', 'sì'], true) && ct_lock_has()) {
                if (!ct_lock_sees()) $res['warnings'][] = [$line, 'Private: ' . t('err.noaccess')];
                elseif (!scalar('SELECT is_locked FROM contacts WHERE id = ?', [$id])) { q('UPDATE contacts SET is_locked = 1, locked_at = NOW(), locked_by = ?, locked_by_name = ? WHERE id = ?', [(int)$u['id'], (string)$u['full_name'], $id]); $res['locked_new'] = ($res['locked_new'] ?? 0) + 1;
                    if (!$c && co_has() && trim($g($r, 'subscriptions')) === '') q('UPDATE contacts SET subscriptions = NULL WHERE id = ?', [$id]);   // a new private contact is not put on the mailing lists unless the file says so
                    try { q('INSERT INTO contact_notes (contact_id, author_id, body) VALUES (?,?,?)', [$id, (int)$u['id'], t('ct.lock_note_on')]); } catch (Throwable $e) {} }
            }
            $owRaw = trim($g($r, 'rel_owner'));
            if ($owRaw !== '' && (bool) scalar("SHOW COLUMNS FROM contacts LIKE 'owner_id'")) {
                $ow = in_array(mb_strtolower($owRaw), ['me', 'myself', 'εγώ', 'io'], true) ? (int)$u['id'] : (int) scalar("SELECT id FROM customer_users WHERE role <> 'customer' AND is_active = 1 AND (LOWER(full_name) = LOWER(?) OR LOWER(email) = LOWER(?)) LIMIT 1", [$owRaw, $owRaw]);
                if (!$ow) $res['warnings'][] = [$line, 'Relationship owner: ' . mb_substr($owRaw, 0, 40)]; elseif (!($c && !empty($GLOBALS['ct_import_fill_only']) && !empty($c['owner_id']))) q('UPDATE contacts SET owner_id = ? WHERE id = ?', [$ow, $id]);
            }
            /* R97-203: optional column «Language» — the language of the newsletters for this person (code or name; empty leaves it as it is) */
            $lgRaw = mb_strtolower(trim($g($r, 'nl_lang'))); if ($lgRaw !== '' && function_exists('nl_tr_has') && nl_tr_has()) { $lg = ['gr' => 'el', 'greek' => 'el', 'ελληνικά' => 'el', 'ua' => 'uk', 'ukrainian' => 'uk', 'english' => 'en', 'italian' => 'it', 'italiano' => 'it', 'russian' => 'ru', 'german' => 'de', 'deutsch' => 'de', 'dutch' => 'nl', 'nederlands' => 'nl'][$lgRaw] ?? $lgRaw;
                if (!isset(NL_LANGS[$lg])) $res['warnings'][] = [$line, 'Language: ' . mb_substr($lgRaw, 0, 20)]; elseif (!($c && !empty($GLOBALS['ct_import_fill_only']) && trim((string)($c['nl_lang'] ?? '')) !== '')) q('UPDATE contacts SET nl_lang = ? WHERE id = ?', [$lg, $id]); }
            // vessels: "MY ALPHA (Captain); MY BETA (Owner's rep)" — existing vessels only
            $vs = $g($r, 'vessels');
            if ($vs !== '') {
                foreach (preg_split('/\s*[;\n|]\s*/u', $vs) as $one) {
                    if ($one === '') continue;
                    $role = null; $vname = $one;
                    if (preg_match('/^(.*?)\s*[\(\[]\s*(.+?)\s*[\)\]]\s*$/u', $one, $m)) { $vname = $m[1]; $role = mb_substr($m[2], 0, 80); }
                    $vid = ct_find_vessel($vname);
                    if (!$vid) { $res['warnings'][] = [$line, t('ct.im_badvessel', ['v' => $vname])]; continue; }
                    $ex = one('SELECT * FROM contact_vessels WHERE contact_id = ? AND vessel_id = ?', [$id, $vid]);
                    if ($ex) { if ($role) q('UPDATE contact_vessels SET role = ? WHERE contact_id = ? AND vessel_id = ?', [$role, $id, $vid]); }
                    else { q('INSERT INTO contact_vessels (contact_id, vessel_id, role, is_primary) VALUES (?,?,?,0)', [$id, $vid, $role]); $res['links_new']++; }
                }
            }
            $note = $g($r, 'notes');
            if ($note !== '' && !scalar('SELECT COUNT(*) FROM contact_notes WHERE contact_id = ? AND body = ?', [$id, mb_substr($note, 0, 8000)])) { ct_note_add($id, $note); $res['notes_new']++; }
        }
        return $res;
    });
}

/* ------------------------------------------------------------ Excel import: portal accounts (administrators) */
function au_import(string $path, bool $dry): array {
    require_cp_admin();
    $rows = xlsx_rows($path);
    $res = ['rows' => 0, 'users_new' => 0, 'users_upd' => 0, 'customers_new' => 0, 'skipped' => [], 'warnings' => [], 'generated' => []];
    $hdr = pm_import_header($rows, ['name' => ['Full name', 'Name', 'Full Name'], 'email' => ['Email', 'E-mail', 'Mail', 'Login']]);
    if ($hdr === null) throw new RuntimeException(t('im.no_header', ['cols' => 'Full name, Email']));
    [$hi, $map] = $hdr;
    $map += xlsx_header_map($rows[$hi], ['role' => ['Role', 'Access', 'Access role', 'Type'], 'customer' => ['Customer', 'Company', 'Owner', 'Organisation', 'Organization'], 'grole' => ['Golden A/S role', 'Golden role', 'Staff role', 'Position', 'Title'],
                                         'disc' => ['Discipline', 'Department'], 'calendar' => ['Working calendar', 'Calendar', 'Work calendar'], 'branch' => ['Branch', 'Home branch'], 'scope' => ['Branch scope', 'Scope'], 'subs' => ['Assigned sub-projects', 'Sub-projects', 'Assignments', 'Team'], 'locale' => ['Language', 'Locale', 'Lang'], 'password' => ['Password', 'Initial password', 'Pass'], 'twofa' => ['2FA', '2FA required', 'Two-factor', 'TOTP'], 'active' => ['Active', 'Status', 'Enabled'], 'manager' => ['Manager', 'Personal manager', 'Approver']]);
    $g = fn(array $r, string $k) => ($map[$k] ?? null) !== null ? trim((string)($r[$map[$k]] ?? '')) : '';
    $hasTotp = (bool)scalar("SHOW COLUMNS FROM customer_users LIKE 'twofa_required'"); $hasDisc = ts_has();
    $yes = fn(string $v) => in_array(mb_strtolower($v), ['1', 'yes', 'y', 'true', 'x', 'ναι', 'si', 'sì', 'так', 'да', 'on', 'required', 'active', 'enabled'], true);
    $no  = fn(string $v) => in_array(mb_strtolower($v), ['0', 'no', 'n', 'false', 'όχι', 'ні', 'не', 'off', 'exempt', 'inactive', 'disabled'], true);
    return pm_import_tx($dry, function () use ($rows, $hi, $g, &$res, $hasTotp, $hasDisc, $yes, $no) {
        foreach (array_slice($rows, $hi + 1, null, true) as $i => $r) {
            if (!array_filter($r, fn($c) => trim((string)$c) !== '')) continue;
            $res['rows']++; $line = $i + 1;
            $name = mb_substr($g($r, 'name'), 0, 120); $email = strtolower(mb_substr($g($r, 'email'), 0, 190));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { $res['skipped'][] = [$line, t('au.im_bademail', ['v' => $email])]; continue; }
            $x = one('SELECT * FROM customer_users WHERE email = ?', [$email]);
            if (!$x && $name === '') { $res['skipped'][] = [$line, t('au.im_noname')]; continue; }
            $roleRaw = mb_strtolower($g($r, 'role'));
            $role = match (true) { $roleRaw === '' => $x['role'] ?? 'customer', in_array($roleRaw, ['admin', 'administrator', 'διαχειριστής', 'amministratore'], true) => 'admin', in_array($roleRaw, ['staff', 'golden', 'golden a/s', 'engineer', 'employee', 'προσωπικό'], true) => 'staff', in_array($roleRaw, ['customer', 'owner', 'client', 'πελάτης', 'cliente'], true) => 'customer', default => null };
            if ($role === null) { $res['skipped'][] = [$line, t('au.im_badrole', ['v' => $roleRaw])]; continue; }
            $cid = $x['customer_id'] ?? null;
            if ($role === 'customer') {
                $cn = $g($r, 'customer');
                if ($cn !== '') $cid = pm_find_customer($cn, $res);
                if (!$cid) { $res['skipped'][] = [$line, t('au.need_customer')]; continue; }
            } else $cid = null;
            $srole = $x['staff_role_id'] ?? null;
            if ($role !== 'customer' && ($gr = $g($r, 'grole')) !== '') { $srole = scalar('SELECT id FROM staff_roles WHERE LOWER(name) = LOWER(?) LIMIT 1', [$gr]); if (!$srole) { q('INSERT INTO staff_roles (name, is_active, sort_order) VALUES (?, 1, 99)', [mb_substr($gr, 0, 120)]); $srole = (int) db()->lastInsertId(); $res['warnings'][] = [$line, t('au.im_newrole', ['v' => $gr])]; } }
            if ($role === 'customer') $srole = null;
            $locRaw = strtolower($g($r, 'locale')); $loc = $locRaw === '' ? ($x['locale'] ?? 'en') : (locale_valid($locRaw) ? $locRaw : (['greek' => 'el', 'ελληνικά' => 'el', 'english' => 'en', 'italian' => 'it', 'italiano' => 'it', 'ukrainian' => 'uk', 'bulgarian' => 'bg', 'gr' => 'el'][$locRaw] ?? null));
            if ($loc === null) { $res['warnings'][] = [$line, t('au.im_badlocale', ['v' => $locRaw])]; $loc = $x['locale'] ?? 'en'; }
            $pass = $g($r, 'password');
            if ($pass !== '' && strlen($pass) < 10) { $res['skipped'][] = [$line, t('a.pass_len')]; continue; }
            $twofaRaw = $g($r, 'twofa'); $twofa = $twofaRaw === '' ? null : ($yes($twofaRaw) ? 1 : ($no($twofaRaw) ? 0 : null));
            $activeRaw = $g($r, 'active'); $active = $activeRaw === '' ? null : ($yes($activeRaw) ? 1 : ($no($activeRaw) ? 0 : null));
            if ($x) {
                q('UPDATE customer_users SET full_name = ?, role = ?, customer_id = ?, staff_role_id = ?, locale = ? WHERE id = ?', [$name ?: $x['full_name'], $role, $cid, $srole, $loc, $x['id']]);
                if ($pass !== '') q('UPDATE customer_users SET password_hash = ?, failed_logins = 0, locked_until = NULL WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $x['id']]); if ($pass !== '' && function_exists('pwc_flag')) pwc_flag((int)$x['id'], true);   /* R97-167 */
                if ($active !== null) q('UPDATE customer_users SET is_active = ? WHERE id = ?', [$active, $x['id']]);
                $uid = (int)$x['id']; $res['users_upd']++;
            } else {
                $generated = false;
                if ($pass === '') { $pass = au_generate_password(); $generated = true; }
                q('INSERT INTO customer_users (customer_id, role, staff_role_id, full_name, email, password_hash, locale, is_active) VALUES (?,?,?,?,?,?,?,?)', [$cid, $role, $srole, $name, $email, password_hash($pass, PASSWORD_DEFAULT), $loc, $active ?? 1]);
                $uid = (int) db()->lastInsertId(); $res['users_new']++;
                if (function_exists('pwc_flag')) pwc_flag($uid, true);   // R97-167: an imported account sets its own password at the first sign-in
                if ($generated) $res['generated'][] = [$line, $name, $email, $pass];
                if ($twofa === null) $twofa = 1;
            }
            if ($hasTotp && $twofa !== null) q('UPDATE customer_users SET twofa_required = ? WHERE id = ?', [$twofa, $uid]);
            if (function_exists('sec_gm_sync')) sec_gm_sync($uid, $x ? ((int)($x['staff_role_id'] ?? 0) ?: null) : null, $srole ? (int)$srole : null);   // R97-255
            if ($hasDisc && $role !== 'customer') {
                $dn = $g($r, 'disc'); $mn = $g($r, 'manager');
                if ($dn !== '') { $did = scalar('SELECT id FROM disciplines WHERE LOWER(name) = LOWER(?) LIMIT 1', [$dn]); if ($did) q('UPDATE customer_users SET discipline_id = ? WHERE id = ?', [$did, $uid]); else $res['warnings'][] = [$line, t('au.im_baddisc', ['v' => $dn])]; }
                if ($mn !== '') { $mid = scalar("SELECT id FROM customer_users WHERE role IN ('staff','admin') AND (LOWER(email) = LOWER(?) OR LOWER(full_name) = LOWER(?)) AND id <> ? LIMIT 1", [$mn, $mn, $uid]); if ($mid) q('UPDATE customer_users SET manager_user_id = ? WHERE id = ?', [$mid, $uid]); else $res['warnings'][] = [$line, t('au.im_badmanager', ['v' => $mn])]; }
            } elseif ($hasDisc) q('UPDATE customer_users SET discipline_id = NULL, manager_user_id = NULL WHERE id = ?', [$uid]);
            if ($role !== 'customer' && function_exists('wc_has') && wc_has() && ($cal = strtoupper($g($r, 'calendar'))) !== '') { if (isset(wc_calendars()[$cal])) q('UPDATE customer_users SET work_calendar = ? WHERE id = ?', [$cal, $uid]); else $res['warnings'][] = [$line, t('au.im_badcal', ['v' => $cal])]; }   // R24-004
            if ($role !== 'customer' && function_exists('br_has') && br_has()) {
                if (($bc = strtoupper($g($r, 'branch'))) !== '') { $bid = null; foreach (br_all() as $bb) if (strtoupper($bb['code']) === $bc) $bid = (int)$bb['id']; if ($bid) q('UPDATE customer_users SET branch_id = ? WHERE id = ?', [$bid, $uid]); else $res['warnings'][] = [$line, t('au.im_badbranch', ['v' => $bc])]; }
                if (($sc = $g($r, 'scope')) !== '') q('UPDATE customer_users SET branch_scope = ? WHERE id = ?', [$yes($sc) ? 1 : 0, $uid]);
            }
            if ($role !== 'customer' && function_exists('tm_has') && tm_has() && ($map['subs'] ?? null) !== null) {          // R25-001: "GY-85-02 Y.01, GY-85-02 Y.03" — replaces the assignments
                $ids = [];
                foreach (array_filter(array_map('trim', preg_split('/[,;\n]+/', $g($r, 'subs')))) as $tok) {
                    $sid = scalar("SELECT s.id FROM subprojects s JOIN projects p ON p.id = s.project_id WHERE CONCAT(p.project_code, ' ', s.code) = ? OR CONCAT(p.erp_code, '.', s.code) = ? OR CONCAT(p.project_code, '.', s.code) = ? LIMIT 1", [$tok, $tok, $tok]);
                    if ($sid) $ids[] = (int)$sid; else $res['warnings'][] = [$line, t('au.im_badsub', ['v' => $tok])];
                }
                q('DELETE FROM sp_team WHERE user_id = ?', [$uid]);
                foreach (array_unique($ids) as $sid) q('INSERT IGNORE INTO sp_team (subproject_id, user_id, added_by) VALUES (?,?,?)', [$sid, $uid, (int)(current_user()['id'] ?? 0) ?: null]);
            }
            q('UPDATE projects SET project_manager = ? WHERE pm_user_id = ?', [$name ?: ($x['full_name'] ?? ''), $uid]);
        }
        return $res;
    });
}
/** 14 characters, unambiguous letters and digits plus one symbol. */
function au_generate_password(): string {
    $a = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789'; $s = '';
    for ($i = 0; $i < 13; $i++) $s .= $a[random_int(0, strlen($a) - 1)];
    return substr($s, 0, 5) . '-' . substr($s, 5, 4) . '-' . substr($s, 9) . '!';
}

/* ------------------------------------------------------------ Excel import: companies (administrators) */
function co_import(string $path, bool $dry): array {
    require_ct_manage();   // R75-005
    if (!co_has()) throw new RuntimeException(t('co.need_r17b'));
    $rows = xlsx_rows($path);
    $res = ['rows' => 0, 'companies_new' => 0, 'companies_upd' => 0, 'customers_new' => 0, 'skipped' => [], 'warnings' => []];
    $hdr = pm_import_header($rows, ['name' => ['Company', 'Name', 'Company name', 'Organisation', 'Organization']]);
    if ($hdr === null) throw new RuntimeException(t('im.no_header', ['cols' => 'Company']));
    [$hi, $map] = $hdr;
    $map += xlsx_header_map($rows[$hi], ['kind' => ['Kind', 'Type', 'Category'], 'customer' => ['Customer', 'Portal customer', 'Linked customer', 'ERP code'], 'country' => ['Country'], 'city' => ['City', 'Town'], 'website' => ['Website', 'Web', 'URL'],
                                         'email' => ['Email', 'E-mail', 'General email'], 'phone' => ['Phone', 'Telephone', 'Tel'], 'notes' => ['Notes', 'Remarks', 'Comments'], 'active' => ['Active', 'Status']]);
    $g = fn(array $r, string $k) => ($map[$k] ?? null) !== null ? trim((string)($r[$map[$k]] ?? '')) : '';
    return pm_import_tx($dry, function () use ($rows, $hi, $g, &$res) {
        foreach (array_slice($rows, $hi + 1, null, true) as $i => $r) {
            if (!array_filter($r, fn($c) => trim((string)$c) !== '')) continue;
            $res['rows']++; $line = $i + 1;
            $name = mb_substr($g($r, 'name'), 0, 160);
            if ($name === '') { $res['skipped'][] = [$line, t('co.im_noname')]; continue; }
            $kindRaw = $g($r, 'kind'); $kind = $kindRaw === '' ? null : co_norm_kind($kindRaw);
            if ($kindRaw !== '' && $kind === null) { $res['warnings'][] = [$line, t('co.im_badkind', ['v' => $kindRaw])]; $kind = 'other'; }
            $cid = null; $cn = $g($r, 'customer');
            if (mb_strtolower($cn) === 'yes' || mb_strtolower($cn) === 'x') $cn = $name;
            if ($cn !== '' && !in_array(mb_strtolower($cn), ['no', 'n', '-'], true)) $cid = pm_find_customer($cn, $res);
            $activeRaw = mb_strtolower($g($r, 'active')); $active = $activeRaw === '' ? null : (in_array($activeRaw, ['0', 'no', 'n', 'false', 'inactive', 'όχι', 'ні', 'не'], true) ? 0 : 1);
            $fields = ['kind' => $kind, 'customer_id' => $cid, 'country' => mb_substr($g($r, 'country'), 0, 80) ?: null, 'city' => mb_substr($g($r, 'city'), 0, 80) ?: null, 'website' => mb_substr($g($r, 'website'), 0, 190) ?: null,
                       'email' => mb_substr($g($r, 'email'), 0, 190) ?: null, 'phone' => mb_substr($g($r, 'phone'), 0, 60) ?: null, 'notes' => mb_substr($g($r, 'notes'), 0, 4000) ?: null, 'is_active' => $active];
            $id = co_find($name);
            if ($id) {
                $sets = ['name = ?']; $vals = [$name];
                foreach ($fields as $k => $v) if ($v !== null) { $sets[] = "$k = ?"; $vals[] = $v; }
                $vals[] = $id; q('UPDATE companies SET ' . implode(', ', $sets) . ' WHERE id = ?', $vals); $res['companies_upd']++;
            } elseif (function_exists('im_may_create') && !im_may_create()) { im_propose($res, 'company', $name, $kind ?: ''); continue;   // R95-002
            } else {
                q('INSERT INTO companies (name, kind, customer_id, country, city, website, email, phone, notes, is_active) VALUES (?,?,?,?,?,?,?,?,?,?)',
                  [$name, $kind ?: ($cid ? 'owner' : 'other'), $cid, $fields['country'], $fields['city'], $fields['website'], $fields['email'], $fields['phone'], $fields['notes'], $active ?? 1]);
                $id = (int) db()->lastInsertId(); $res['companies_new']++;
            }
            if ($cid) q('UPDATE contacts SET customer_id = ? WHERE company_id = ? AND customer_id IS NULL', [$cid, $id]);
        }
        return $res;
    });
}
