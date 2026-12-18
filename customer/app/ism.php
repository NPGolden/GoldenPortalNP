<?php
/**
 * IT & Cybersecurity › ISO 27001 — the information security management system (ISMS) of Golden A/S.   GAS-CP-R97-080
 *
 * The filing and reporting ISO/IEC 27001:2022 asks for, as registers of one shape: documented information, risks, statement of
 * applicability (the 93 controls of Annex A), assets, incidents, audits and reviews, nonconformities, objectives, suppliers,
 * training, legal requirements. Every record has a code, title, status, owner, due / review date, the fields of its register,
 * attached files and a history. One table for the records (ism_records, the fields of a register in `data` as JSON), one for
 * files (ism_files, stored under storage/isms), one for the history (ism_events).
 *
 * Access: administrators, management and the ISMS team (setting ism_team). Any staff member can report a security event.
 * Nothing in this module is sent to the assistant.
 *
 * GAS-CP-R97-081 — Marine cyber safety (IACS UR E26 / E27), a second area of the same module: the computer-based systems (CBS) we
 * produce in our projects (register mprod), the documents UR E27 3.1 asks for each of them (mdoc, children of a product) and the
 * software releases of the programming team with their approval and life cycle (msw, children of a product). A product is linked
 * to a project, a sub-project and a vessel; its documents and releases follow it. Access to this area: those of the ISMS plus the
 * programming team (setting ism_mteam). A release is approved by somebody other than its developer.
 */

const ISM_MAX_FILE = 26214400;   // 25 MB
const ISM_EXT = ['pdf', 'docx', 'doc', 'xlsx', 'xls', 'pptx', 'ppt', 'txt', 'csv', 'png', 'jpg', 'jpeg', 'msg', 'eml', 'zip'];

function ism_has(): bool { static $h = null; if ($h === null) { try { $h = (bool) scalar("SHOW TABLES LIKE 'ism_records'"); } catch (Throwable $e) { $h = false; } } return $h; }
function ism_team(): array { $v = json_decode((string) cp_setting('ism_team', '[]'), true); return is_array($v) ? array_values(array_unique(array_map('intval', $v))) : []; }
/** R97-083: who may decide which positions have access — the CEO and the General Manager only (staff role names). */
function ism_top(): bool { static $v = null; if ($v === null) $v = is_staff() && function_exists('cp_role_name') && in_array(cp_role_name(), ['ceo', 'coo', 'general manager'], true); return $v; }
function ism_manage(): bool { return is_staff() && (is_cp_admin() || mgmt_can()); }
function ism_has_links(): bool { static $h = null; if ($h === null) { try { $h = ism_has() && (bool) scalar("SHOW COLUMNS FROM ism_records LIKE 'parent_id'"); } catch (Throwable $e) { $h = false; } } return $h; }
function ism_has_ext(): bool { static $h = null; if ($h === null) { try { $h = ism_has_links() && (bool) scalar("SHOW COLUMNS FROM ism_records LIKE 'supplier_id'"); } catch (Throwable $e) { $h = false; } } return $h; }
function ism_mteam(): array { $v = json_decode((string) cp_setting('ism_mteam', '[]'), true); return is_array($v) ? array_values(array_unique(array_map('intval', $v))) : []; }
/** Marine cyber safety area: the ISMS people and the programming team. */
function ism_can_marine(): bool { static $v = null; if ($v === null) $v = ism_has_links() && is_staff() && (ism_can() || in_array((int)(current_user()['id'] ?? 0), ism_mteam(), true)); return $v; }
function ism_grp(string $reg): string { return (string)(ism_regs()[$reg]['grp'] ?? 'iso'); }
function ism_can_reg(string $reg): bool { $g = ism_grp($reg); return $g === 'marine' ? ism_can_marine() : ($g === 'qhse' ? qh_can() : ism_can()); }
/* ---- R97-086 — QHSE area: management, administrators, the QHSE team, and the staff roles / disciplines ticked by the CEO or the General Manager (by name until saved: QHSE, HSE, Quality). */
const QH_RX = '/\b(qhse|hse|ehs|quality|qa|qc)\b|ποιότητ|ασφάλεια[ςσ]? και υγε/u';
const QH_STD = ['ims' => 'IMS', '9001' => 'ISO 9001', '14001' => 'ISO 14001', '45001' => 'ISO 45001', '22301' => 'ISO 22301'];
function qh_team(): array { $v = json_decode((string) cp_setting('qh_team', '[]'), true); return is_array($v) ? array_values(array_unique(array_map('intval', $v))) : []; }
function qh_access(): array {
    static $A = null; if ($A !== null) return $A; $s = json_decode((string) cp_setting('qh_access', ''), true);
    if (is_array($s) && isset($s['roles'], $s['disc'])) return $A = ['roles' => array_map('intval', (array)$s['roles']), 'disc' => array_map('intval', (array)$s['disc']), 'saved' => true];
    $A = ['roles' => [], 'disc' => [], 'saved' => false];
    try { foreach (all('SELECT id, name FROM staff_roles WHERE is_active = 1') as $r) if (preg_match(QH_RX, mb_strtolower((string)$r['name']))) $A['roles'][] = (int)$r['id'];
          foreach (all('SELECT id, name FROM disciplines WHERE is_active = 1') as $r) if (preg_match(QH_RX, mb_strtolower((string)$r['name']))) $A['disc'][] = (int)$r['id']; } catch (Throwable $e) {}
    return $A;
}
function qh_can(): bool {
    static $v = null; if ($v !== null) return $v; $u = current_user(); if (!$u || !is_staff() || !ism_has_ext()) return $v = false;
    if (ism_manage() || in_array((int)$u['id'], qh_team(), true)) return $v = true; $A = qh_access();
    return $v = (!empty($u['staff_role_id']) && in_array((int)$u['staff_role_id'], $A['roles'], true)) || (!empty($u['discipline_id']) && in_array((int)$u['discipline_id'], $A['disc'], true));
}
function qh_regs(string $std): array { return array_filter(ism_regs('qhse'), fn($R) => $R['std'] === $std); }
/** The page of an area: 'isms' (ISO 27001) or 'mcs' (marine cyber safety). */
function ism_page(string $reg): string { $g = ism_grp($reg); return $g === 'marine' ? 'mcs' : ($g === 'qhse' ? 'qhse' : 'isms'); }
/**
 * R97-082 — access by position: the staff roles and the disciplines whose people have the whole of IT & Cybersecurity.
 * Until management saves a choice, the names decide: top management and QHSE, project managers, IT, automation and electrical engineers.
 * Returns ['roles' => [ids], 'disc' => [ids], 'saved' => bool].
 */
const ISM_ROLE_RX = '/\b(ceo|owner|general manager|managing director|director|technical manager|cto|coo|qhse|hse|quality|project manager|pm|it|ict|cyber|automation|electrical|programmer|software)\b|διευθ|ποιότητ|αυτοματ|ηλεκτρολ|πληροφορ|έργου/u';
const ISM_DISC_RX = '/\b(automation|electrical|it|ict|information technology|software|programming|cyber|project management|qhse|quality|management)\b|αυτοματ|ηλεκτρολ|πληροφορ|ποιότητ|διαχείριση έργ/u';
function ism_access(): array {
    static $A = null; if ($A !== null) return $A;
    $s = json_decode((string) cp_setting('ism_access', ''), true);
    if (is_array($s) && isset($s['roles'], $s['disc'])) return $A = ['roles' => array_map('intval', (array)$s['roles']), 'disc' => array_map('intval', (array)$s['disc']), 'saved' => true];
    $A = ['roles' => [], 'disc' => [], 'saved' => false];
    try { foreach (all('SELECT id, name FROM staff_roles WHERE is_active = 1') as $r) if (preg_match(ISM_ROLE_RX, mb_strtolower((string)$r['name']))) $A['roles'][] = (int)$r['id'];
          foreach (all('SELECT id, name FROM disciplines WHERE is_active = 1') as $r) if (preg_match(ISM_DISC_RX, mb_strtolower((string)$r['name']))) $A['disc'][] = (int)$r['id']; } catch (Throwable $e) {}
    return $A;
}
function ism_by_position(): bool { $u = current_user(); if (!$u) return false; $A = ism_access(); return (!empty($u['staff_role_id']) && in_array((int)$u['staff_role_id'], $A['roles'], true)) || (!empty($u['discipline_id']) && in_array((int)$u['discipline_id'], $A['disc'], true)); }
function ism_can(): bool { static $v = null; if ($v === null) $v = ism_has() && is_staff() && (ism_manage() || in_array((int)(current_user()['id'] ?? 0), ism_team(), true) || ism_by_position() || qh_role()); return $v; }
/** R97-091: the quality / QHSE manager (a staff role named QHSE, HSE or Quality — the same test that closes the financial data) works in ISO 27001 and marine cyber safety without being ticked. */
function qh_role(): bool { return is_staff() && function_exists('fin_blocked') && fin_blocked(); }

/**
 * The registers. 'st' statuses [key => tone], 'closed' the statuses that need no further action, 'f' the own fields
 * [key => type]: text · area · date · num · score (1–5) · sel:<option list>. Labels come from the language files (ism.f_*, ism.s_*, ism.o_*).
 */
function ism_regs(?string $grp = null): array {
    static $all = null; if ($all !== null) return $grp === null ? $all : array_filter($all, fn($R) => ($R['grp'] ?? 'iso') === $grp);
    $all = [
        'doc'       => ['icon' => '📄', 'clause' => '7.5',           'prefix' => 'ISMS', 'st' => ['draft' => 'mute', 'review' => 'gold', 'approved' => 'green', 'obsolete' => 'mute'], 'closed' => ['approved', 'obsolete'],
                        'f' => ['version' => 'text', 'approved_by' => 'text', 'approved_on' => 'date', 'summary' => 'area'], 'ref' => true, 'due' => false, 'review' => true],
        'risk'      => ['icon' => '⚠', 'clause' => '6.1.2 · 8.2 · 8.3', 'prefix' => 'RSK', 'score' => true, 'st' => ['open' => 'bad', 'treating' => 'gold', 'accepted' => 'navy', 'closed' => 'green'], 'closed' => ['accepted', 'closed'],
                        'f' => ['asset' => 'text', 'threat' => 'area', 'vulnerability' => 'area', 'likelihood' => 'score', 'impact' => 'score', 'treatment' => 'sel:mitigate,accept,transfer,avoid', 'plan' => 'area', 'res_likelihood' => 'score', 'res_impact' => 'score'], 'ref' => true, 'due' => true, 'review' => true],
        'soa'       => ['icon' => '☑', 'clause' => '6.1.3 d',        'prefix' => 'A',   'st' => ['planned' => 'bad', 'partial' => 'gold', 'done' => 'green', 'na' => 'mute'], 'closed' => ['done', 'na'],
                        'f' => ['justification' => 'area', 'how' => 'area'], 'ref' => false, 'due' => true, 'review' => true],
        'asset'     => ['icon' => '🖥', 'clause' => 'A 5.9',          'prefix' => 'AST', 'st' => ['in_use' => 'green', 'retired' => 'mute'], 'closed' => ['in_use', 'retired'],
                        'f' => ['type' => 'sel:hardware,software,information,service,site,people', 'classification' => 'sel:public,internal,confidential,restricted', 'location' => 'text', 'criticality' => 'score', 'notes' => 'area'], 'ref' => false, 'due' => false, 'review' => true],
        'incident'  => ['icon' => '🚨', 'clause' => 'A 5.24 – 5.28',  'prefix' => 'INC', 'st' => ['reported' => 'bad', 'assessing' => 'gold', 'contained' => 'navy', 'closed' => 'green'], 'closed' => ['closed'],
                        'f' => ['occurred_on' => 'date', 'occurred_time' => 'time', 'reported_by' => 'text', 'category' => 'msel:malware,phishing,access,data,availability,physical,policy,other', 'severity' => 'sel:low,medium,high,critical', 'affected' => 'text', 'risk_id' => 'rec:risk', 'description' => 'area', 'initial_impact' => 'area', 'business_impact' => 'area', 'containment' => 'area', 'actions_taken' => 'area', 'actions_by' => 'text', 'root' => 'sel:root_human,root_technical,root_process,root_third,root_malicious,root_unknown', 'root_cause' => 'area', 'residual_risk' => 'sel:low,medium,high,critical', 'lessons' => 'area', 'notified' => 'text', 'closed_on' => 'date']   /* R97-346: time, several categories, impact, actions, origin, residual risk, link to a risk */, 'ref' => false, 'due' => true, 'review' => false],
        'audit'     => ['icon' => '🔍', 'clause' => '9.2 · 9.3',      'prefix' => 'AUD', 'st' => ['planned' => 'gold', 'done' => 'green', 'cancelled' => 'mute'], 'closed' => ['done', 'cancelled'],
                        'f' => ['kind' => 'sel:internal_audit,management_review,external_audit,supplier_audit,access_review,restore_test,continuity_test', 'done_on' => 'date', 'scope' => 'area', 'auditor' => 'text', 'result' => 'area', 'findings' => 'num'], 'ref' => true, 'due' => true, 'review' => false],
        'nc'        => ['icon' => '🛠', 'clause' => '10.2',           'prefix' => 'NC',  'st' => ['open' => 'bad', 'action' => 'gold', 'verify' => 'navy', 'closed' => 'green'], 'closed' => ['closed'],
                        'f' => ['source' => 'sel:internal_audit,external_audit,incident,management_review,other', 'description' => 'area', 'root_cause' => 'area', 'correction' => 'area', 'action' => 'area', 'effectiveness' => 'area', 'closed_on' => 'date'], 'ref' => true, 'due' => true, 'review' => false],
        'objective' => ['icon' => '🎯', 'clause' => '6.2 · 9.1',      'prefix' => 'OBJ', 'st' => ['active' => 'gold', 'met' => 'green', 'missed' => 'bad', 'dropped' => 'mute'], 'closed' => ['met', 'missed', 'dropped'],
                        'f' => ['measure' => 'text', 'target' => 'text', 'result' => 'text', 'notes' => 'area'], 'ref' => false, 'due' => true, 'review' => true],
        'supplier'  => ['icon' => '🤝', 'clause' => 'A 5.19 – 5.22',  'prefix' => 'SUP', 'st' => ['candidate' => 'gold', 'active' => 'green', 'conditional' => 'gold', 'blocked' => 'bad', 'ended' => 'mute'], 'closed' => ['active', 'conditional', 'blocked', 'ended'],
                        'f' => ['service' => 'text', 'data_access' => 'sel:none,internal,confidential,personal', 'criticality' => 'score', 'agreement' => 'text', 'last_review' => 'date', 'notes' => 'area'], 'ref' => false, 'due' => false, 'review' => true, 'auto' => ['rating', 'rating_result']],
        /* R97-083 — evaluation of a supplier of the register (A 5.19 – 5.22): six criteria 1–5, a result; the last one sets the state of the supplier and its next evaluation */
        'supeval'   => ['icon' => '📝', 'clause' => 'A 5.19 – 5.22',  'prefix' => 'SEV', 'st' => ['planned' => 'gold', 'done' => 'green', 'cancelled' => 'mute'], 'closed' => ['done', 'cancelled'],
                        'f' => ['eval_kind' => 'sel:initial,periodic,after_incident', 'evaluated_on' => 'date', 'evaluator' => 'text', 'c_agreement' => 'score', 'c_certification' => 'score', 'c_access' => 'score', 'c_incidents' => 'score', 'c_continuity' => 'score', 'c_quality' => 'score', 'eval_result' => 'sel:res_approved,res_conditional,res_rejected', 'conditions' => 'area', 'notes' => 'area'], 'ref' => false, 'due' => true, 'review' => false, 'parent' => 'supplier', 'auto' => ['rating']],
        'training'  => ['hrtr' => true, 'icon' => '🎓', 'clause' => '7.2 · 7.3 · A 6.3', 'prefix' => 'TRN', 'st' => ['planned' => 'gold', 'done' => 'green'], 'closed' => ['done'],
                        'f' => ['audience' => 'text', 'attendees' => 'num', 'trainer' => 'text', 'notes' => 'area'], 'ref' => false, 'due' => true, 'review' => false],
        'party'     => ['icon' => '👥', 'clause' => '4.2', 'prefix' => 'IP', 'st' => ['active' => 'green', 'ended' => 'mute'], 'closed' => ['active', 'ended'],
                        'f' => ['party_type' => 'sel:customer_p,authority,class_soc,supplier_p,employee_p,owner_p,community', 'needs' => 'area', 'how' => 'area'], 'ref' => false, 'due' => false, 'review' => true],   // R97-089: interested parties and their requirements
        'legal'     => ['icon' => '⚖', 'clause' => 'A 5.31',         'prefix' => 'LEG', 'st' => ['applicable' => 'green', 'not_applicable' => 'mute'], 'closed' => ['applicable', 'not_applicable'],
                        'f' => ['source' => 'text', 'obligation' => 'area', 'how' => 'area'], 'ref' => false, 'due' => false, 'review' => true],
        /* R97-081 — marine cyber safety (IACS UR E26 / E27) */
        'mprod'     => ['grp' => 'marine', 'icon' => '🚢', 'clause' => 'UR E27 · UR E26 · UR E22', 'prefix' => 'CBS', 'st' => ['preparing' => 'gold', 'submitted' => 'navy', 'comments' => 'bad', 'approved' => 'green', 'in_service' => 'green', 'retired' => 'mute'], 'closed' => ['approved', 'in_service', 'retired'],
                        'f' => ['system' => 'text', 'maker_model' => 'text', 'platform' => 'text', 'cbs_cat' => 'sel:cat_i,cat_ii,cat_iii', 'zone' => 'text', 'untrusted' => 'sel:no,yes', 'class_society' => 'sel:lr,bv,dnv,abs,rina,nk,kr,ccs,other', 'route' => 'sel:plan_approval,type_approval', 'class_ref' => 'text', 'cert_no' => 'text', 'cert_valid' => 'date', 'description' => 'area', 'notes' => 'area'], 'ref' => false, 'due' => true, 'review' => true, 'links' => true],
        'mdoc'      => ['grp' => 'marine', 'icon' => '📑', 'clause' => 'UR E27 3.1', 'prefix' => 'CD', 'st' => ['missing' => 'bad', 'draft' => 'gold', 'internal_review' => 'gold', 'submitted' => 'navy', 'comments' => 'bad', 'approved' => 'green', 'na' => 'mute'], 'closed' => ['approved', 'na'],
                        'f' => ['doc_no' => 'text', 'revision' => 'text', 'submitted_on' => 'date', 'approved_on' => 'date', 'class_comments' => 'area', 'notes' => 'area'], 'ref' => true, 'due' => true, 'review' => false, 'parent' => 'mprod'],
        'msw'       => ['grp' => 'marine', 'icon' => '💾', 'clause' => 'UR E27 5 · 3.1.9 · UR E22', 'prefix' => 'SW', 'st' => ['development' => 'mute', 'testing' => 'gold', 'review' => 'gold', 'approved' => 'navy', 'released' => 'green', 'installed' => 'green', 'superseded' => 'mute', 'withdrawn' => 'bad'], 'closed' => ['installed', 'superseded', 'withdrawn'],
                        'f' => ['version' => 'text', 'component' => 'sel:plc,hmi,scada,firmware,network,os,other', 'change_type' => 'sel:first_issue,feature,bugfix,security_update,config', 'change' => 'area', 'moc_ref' => 'text', 'repo_ref' => 'text', 'checksum' => 'text', 'tested_by' => 'text', 'test_ref' => 'text', 'class_notify' => 'sel:not_needed,needed,notified,accepted', 'installed_on' => 'date', 'installed_by' => 'text', 'rollback' => 'area', 'notes' => 'area'], 'ref' => false, 'due' => true, 'review' => false, 'parent' => 'mprod', 'auto' => ['approved_by', 'approved_on']],
        /* R97-086 — QHSE: ISO 9001, ISO 14001, ISO 45001, ISO 22301. 'std' = the tab of the QHSE page the register stands under ('ims' = common to all four). */
        'qdoc'      => ['grp' => 'qhse', 'std' => 'ims', 'icon' => '📄', 'clause' => '7.5', 'prefix' => 'QD', 'st' => ['draft' => 'mute', 'review' => 'gold', 'approved' => 'green', 'obsolete' => 'mute'], 'closed' => ['approved', 'obsolete'],
                        'f' => ['std' => 'sel:all_std,s9001,s14001,s45001,s22301', 'doc_type' => 'sel:manual,policy_d,procedure,instruction,form,record_t,plan_t', 'version' => 'text', 'approved_by' => 'text', 'approved_on' => 'date', 'summary' => 'area'], 'ref' => true, 'due' => false, 'review' => true],
        'qrisk'     => ['grp' => 'qhse', 'std' => 'ims', 'icon' => '⚠', 'clause' => '6.1', 'prefix' => 'QR', 'st' => ['open' => 'bad', 'treating' => 'gold', 'accepted' => 'navy', 'closed' => 'green'], 'closed' => ['accepted', 'closed'], 'score' => true,
                        'f' => ['std' => 'sel:all_std,s9001,s14001,s45001,s22301', 'ro_kind' => 'sel:risk_k,opportunity', 'process' => 'text', 'description' => 'area', 'likelihood' => 'score', 'impact' => 'score', 'treatment' => 'sel:mitigate,accept,transfer,avoid', 'plan' => 'area', 'res_likelihood' => 'score', 'res_impact' => 'score'], 'ref' => false, 'due' => true, 'review' => true],
        'qobj'      => ['grp' => 'qhse', 'std' => 'ims', 'icon' => '🎯', 'clause' => '6.2', 'prefix' => 'QO', 'st' => ['active' => 'gold', 'met' => 'green', 'missed' => 'bad', 'dropped' => 'mute'], 'closed' => ['met', 'missed', 'dropped'],
                        'f' => ['std' => 'sel:all_std,s9001,s14001,s45001,s22301', 'measure' => 'text', 'target' => 'text', 'result' => 'area'], 'ref' => false, 'due' => true, 'review' => false],
        'qaudit'    => ['grp' => 'qhse', 'std' => 'ims', 'icon' => '🔍', 'clause' => '9.2 · 9.3', 'prefix' => 'QA', 'st' => ['planned' => 'gold', 'done' => 'green', 'cancelled' => 'mute'], 'closed' => ['done', 'cancelled'],
                        'f' => ['std' => 'sel:all_std,s9001,s14001,s45001,s22301', 'kind' => 'sel:internal_audit,management_review,external_audit,supplier_audit,inspection,drill', 'done_on' => 'date', 'scope' => 'text', 'auditor' => 'text', 'result' => 'area', 'findings' => 'num'], 'ref' => false, 'due' => true, 'review' => false],
        'qnc'       => ['grp' => 'qhse', 'std' => 'ims', 'icon' => '🛠', 'clause' => '10.2', 'prefix' => 'QN', 'st' => ['open' => 'bad', 'action' => 'gold', 'verify' => 'navy', 'closed' => 'green'], 'closed' => ['closed'],
                        'f' => ['std' => 'sel:all_std,s9001,s14001,s45001,s22301', 'source' => 'text', 'description' => 'area', 'root_cause' => 'area', 'correction' => 'area', 'action' => 'area', 'effectiveness' => 'area', 'closed_on' => 'date'], 'ref' => false, 'due' => true, 'review' => false, 'links' => true],
        'qlegal'    => ['grp' => 'qhse', 'std' => 'ims', 'icon' => '⚖', 'clause' => '6.1.3 · 9.1.2', 'prefix' => 'QL', 'st' => ['applicable' => 'green', 'not_applicable' => 'mute'], 'closed' => ['applicable', 'not_applicable'],
                        'f' => ['std' => 'sel:all_std,s9001,s14001,s45001,s22301', 'source' => 'text', 'obligation' => 'area', 'how' => 'area'], 'ref' => false, 'due' => false, 'review' => true],
        'qtrain'    => ['grp' => 'qhse', 'std' => 'ims', 'icon' => '🎓', 'clause' => '7.2 · 7.3', 'prefix' => 'QT', 'st' => ['planned' => 'gold', 'done' => 'green', 'cancelled' => 'mute'], 'closed' => ['done', 'cancelled'], 'hrtr' => true,
                        'f' => ['std' => 'sel:all_std,s9001,s14001,s45001,s22301', 'audience' => 'text', 'attendees' => 'num', 'trainer' => 'text', 'notes' => 'area'], 'ref' => false, 'due' => true, 'review' => false],
        'qparty'    => ['grp' => 'qhse', 'std' => 'ims', 'icon' => '👥', 'clause' => '4.1 · 4.2', 'prefix' => 'QP', 'st' => ['active' => 'green', 'ended' => 'mute'], 'closed' => ['active', 'ended'],
                        'f' => ['party_type' => 'sel:customer_p,authority,class_soc,supplier_p,employee_p,owner_p,community', 'needs' => 'area', 'how' => 'area'], 'ref' => false, 'due' => false, 'review' => true],
        'qcomplaint' => ['grp' => 'qhse', 'std' => '9001', 'icon' => '💬', 'clause' => '9.1.2 · 8.2.1', 'prefix' => 'QC', 'st' => ['open' => 'bad', 'action' => 'gold', 'verify' => 'navy', 'closed' => 'green'], 'closed' => ['closed'],
                        'f' => ['fb_kind' => 'sel:complaint,feedback,praise', 'customer' => 'text', 'received_on' => 'date', 'description' => 'area', 'root_cause' => 'area', 'correction' => 'area', 'action' => 'area', 'closed_on' => 'date'], 'ref' => false, 'due' => true, 'review' => false, 'links' => true],
        'qequip'    => ['grp' => 'qhse', 'std' => '9001', 'icon' => '📏', 'clause' => '7.1.5', 'prefix' => 'EQ', 'st' => ['in_use' => 'green', 'out_of_service' => 'bad', 'retired' => 'mute'], 'closed' => ['in_use', 'retired'], 'remind' => 30,
                        'f' => ['eq_type' => 'text', 'maker_model' => 'text', 'serial' => 'text', 'range' => 'text', 'location' => 'text', 'cal_needed' => 'sel:yes,no', 'cal_interval' => 'num', 'notes' => 'area'], 'ref' => false, 'due' => false, 'review' => true, 'auto' => ['last_cal', 'cert_no', 'cal_result', 'lab']],
        'qcal'      => ['grp' => 'qhse', 'std' => '9001', 'icon' => '🧪', 'clause' => '7.1.5.2', 'prefix' => 'CAL', 'st' => ['planned' => 'gold', 'at_lab' => 'navy', 'done' => 'green', 'failed' => 'bad', 'cancelled' => 'mute'], 'closed' => ['done', 'failed', 'cancelled'],
                        'f' => ['cal_date' => 'date', 'lab' => 'text', 'accredited' => 'sel:yes,no', 'cert_no' => 'text', 'cal_result' => 'sel:cal_pass,cal_adjusted,cal_limited,cal_fail', 'valid_until' => 'date', 'standard_used' => 'text', 'uncertainty' => 'text', 'notes' => 'area'], 'ref' => false, 'due' => true, 'review' => false, 'parent' => 'qequip'],
        /* R97-087 — approved suppliers (ISO 9001 8.4): a supplier of the supplier list, evaluated; procurement orders from this list */
        'qsup'      => ['grp' => 'qhse', 'std' => '9001', 'icon' => '🤝', 'clause' => '8.4', 'prefix' => 'AS', 'st' => ['candidate' => 'gold', 'active' => 'green', 'conditional' => 'gold', 'blocked' => 'bad', 'ended' => 'mute'], 'closed' => ['active', 'conditional', 'blocked', 'ended'],
                        'f' => ['sup_category' => 'sel:material,equipment_s,subcontractor,service_s,calibration_lab,logistics_s', 'supplies' => 'text', 'critical' => 'sel:yes,no', 'agreement' => 'text', 'last_review' => 'date', 'notes' => 'area'], 'ref' => false, 'due' => false, 'review' => true, 'auto' => ['rating', 'rating_result']],
        'qsupeval'  => ['grp' => 'qhse', 'std' => '9001', 'icon' => '📝', 'clause' => '8.4.1', 'prefix' => 'SE', 'st' => ['planned' => 'gold', 'done' => 'green', 'cancelled' => 'mute'], 'closed' => ['done', 'cancelled'],
                        'f' => ['eval_kind' => 'sel:initial,periodic,after_incident', 'evaluated_on' => 'date', 'evaluator' => 'text', 'c_q_quality' => 'score', 'c_q_delivery' => 'score', 'c_q_docs' => 'score', 'c_q_response' => 'score', 'c_q_terms' => 'score', 'c_q_hse' => 'score', 'eval_result' => 'sel:res_approved,res_conditional,res_rejected', 'conditions' => 'area', 'notes' => 'area'], 'ref' => false, 'due' => true, 'review' => false, 'parent' => 'qsup', 'auto' => ['rating']],
        'qaspect'   => ['grp' => 'qhse', 'std' => '14001', 'icon' => '🌍', 'clause' => '6.1.2', 'prefix' => 'EA', 'st' => ['open' => 'bad', 'treating' => 'gold', 'accepted' => 'navy', 'closed' => 'green'], 'closed' => ['accepted', 'closed'], 'score' => true,
                        'f' => ['activity' => 'text', 'aspect' => 'text', 'env_impact' => 'text', 'condition' => 'sel:normal,abnormal,emergency', 'likelihood' => 'score', 'impact' => 'score', 'controls' => 'area', 'res_likelihood' => 'score', 'res_impact' => 'score'], 'ref' => false, 'due' => false, 'review' => true],
        'qwaste'    => ['grp' => 'qhse', 'std' => '14001', 'icon' => '♻', 'clause' => '8.1 · 9.1', 'prefix' => 'WR', 'st' => ['open' => 'gold', 'closed' => 'green'], 'closed' => ['closed'],
                        'f' => ['waste_type' => 'text', 'ewc' => 'text', 'quantity' => 'num', 'unit_w' => 'sel:kg,litre,pcs_w,m3', 'handed_on' => 'date', 'carrier' => 'text', 'doc_ref' => 'text', 'notes' => 'area'], 'ref' => false, 'due' => false, 'review' => false, 'links' => true],
        'qhazard'   => ['grp' => 'qhse', 'std' => '45001', 'icon' => '⛑', 'clause' => '6.1.2', 'prefix' => 'HZ', 'st' => ['open' => 'bad', 'treating' => 'gold', 'accepted' => 'navy', 'closed' => 'green'], 'closed' => ['accepted', 'closed'], 'score' => true,
                        'three' => true,   /* R97-414: three factors — likelihood × impact × severity */
                        'f' => ['activity' => 'text', 'hazard' => 'text', 'who_exposed' => 'text', 'likelihood' => 'score', 'impact' => 'score', 'severity' => 'score', 'controls' => 'area', 'ppe' => 'text', 'res_likelihood' => 'score', 'res_impact' => 'score', 'res_severity' => 'score'], 'ref' => false, 'due' => false, 'review' => true, 'links' => true],
        'qhsinc'    => ['grp' => 'qhse', 'std' => '45001', 'icon' => '🚑', 'clause' => '10.2', 'prefix' => 'HS', 'st' => ['reported' => 'bad', 'assessing' => 'gold', 'action' => 'gold', 'closed' => 'green'], 'closed' => ['closed'],
                        'f' => ['hs_kind' => 'sel:near_miss,unsafe_condition,first_aid,medical,lost_time,property,environmental', 'occurred_on' => 'date', 'location' => 'text', 'involved' => 'text', 'description' => 'area', 'containment' => 'area', 'root_cause' => 'area', 'action' => 'area', 'lost_days' => 'num', 'notified' => 'text', 'closed_on' => 'date'], 'ref' => false, 'due' => true, 'review' => false, 'links' => true],
        'qbia'      => ['grp' => 'qhse', 'std' => '22301', 'icon' => '📉', 'clause' => '8.2.2', 'prefix' => 'BI', 'st' => ['draft' => 'mute', 'approved' => 'green', 'obsolete' => 'mute'], 'closed' => ['approved', 'obsolete'],
                        'f' => ['process' => 'text', 'impact_desc' => 'area', 'mtpd' => 'text', 'rto' => 'text', 'rpo' => 'text', 'dependencies' => 'area', 'criticality' => 'score'], 'ref' => false, 'due' => false, 'review' => true],
        'qbcp'      => ['grp' => 'qhse', 'std' => '22301', 'icon' => '🧭', 'clause' => '8.3 · 8.4', 'prefix' => 'BC', 'st' => ['draft' => 'mute', 'review' => 'gold', 'approved' => 'green', 'obsolete' => 'mute'], 'closed' => ['approved', 'obsolete'],
                        'f' => ['scenario' => 'text', 'strategy' => 'area', 'version' => 'text', 'approved_by' => 'text', 'approved_on' => 'date', 'last_tested' => 'date'], 'ref' => false, 'due' => false, 'review' => true],
        'qexercise' => ['grp' => 'qhse', 'std' => '22301', 'icon' => '🏋', 'clause' => '8.5', 'prefix' => 'BX', 'st' => ['planned' => 'gold', 'done' => 'green', 'cancelled' => 'mute'], 'closed' => ['done', 'cancelled'],
                        'f' => ['scenario' => 'text', 'done_on' => 'date', 'scope' => 'text', 'result' => 'area', 'lessons' => 'area', 'findings' => 'num'], 'ref' => false, 'due' => true, 'review' => false],
    ];
    return $grp === null ? $all : array_filter($all, fn($R) => ($R['grp'] ?? 'iso') === $grp);
}
const ISM_EVAL_CRIT = ['c_agreement', 'c_certification', 'c_access', 'c_incidents', 'c_continuity', 'c_quality'];
/** R97-087: supplier registers and their evaluation registers; the criteria of each evaluation. */
const ISM_SUP = ['supplier' => 'supeval', 'qsup' => 'qsupeval'];
/** R97-430: registers whose record may name a supplier of the supplier list — any number of records for one supplier (a customer complaint traced to its supplier). */
const ISM_SUPLINK = ['qcomplaint'];
function ism_suplink(string $reg): bool { return in_array($reg, ISM_SUPLINK, true) && ism_has_ext(); }
const ISM_EVAL = ['supeval' => ISM_EVAL_CRIT, 'qsupeval' => ['c_q_quality', 'c_q_delivery', 'c_q_docs', 'c_q_response', 'c_q_terms', 'c_q_hse']];
/** The ten documents UR E27 (Rev.1) 3.1 asks for a computer-based system. */
const ISM_E27_DOCS = [['3.1.1', 'CBS asset inventory'], ['3.1.2', 'Topology diagrams'], ['3.1.3', 'Description of security capabilities'], ['3.1.4', 'Test procedure of security capabilities'], ['3.1.5', 'Security configuration guidelines'], ['3.1.6', 'Secure development lifecycle documents'], ['3.1.7', 'Plans for maintenance and verification of the CBS'], ['3.1.8', 'Information supporting the owner\'s incident response and recovery plan'], ['3.1.9', 'Management of change plan'], ['3.1.10', 'Test reports']];
function ism_reg(string $k): ?array { $r = ism_regs()[$k] ?? null; if ($r) $r['key'] = $k; return $r; }
function ism_reg_title(string $k): string { return t('ism.r_' . $k); }
function ism_status_pill(string $reg, string $st): string { $R = ism_reg($reg); return pill($R['st'][$st] ?? 'mute', t('ism.s_' . $st)); }
function ism_opts(string $type): array { return str_starts_with($type, 'sel:') ? explode(',', substr($type, 4)) : (str_starts_with($type, 'msel:') ? explode(',', substr($type, 5)) : []); }
/** R97-346: the records of another register a field may point at (type 'rec:<register>'): id => 'CODE Title'. */
function ism_rec_opts(string $type): array { static $c = []; $reg = substr($type, 4); if (isset($c[$reg])) return $c[$reg]; $o = []; if (ism_reg($reg)) foreach (all('SELECT id, code, title FROM ism_records WHERE reg = ? ORDER BY code LIMIT 3000', [$reg]) as $x) $o[(int)$x['id']] = trim((string)$x['code'] . ' ' . (string)$x['title']); return $c[$reg] = $o; }
/** R97-346: a field value as people read it — the label of a choice, the labels of several choices, the record a link points at. */
function ism_fval(string $type, $v): string {
    $v = (string)$v; if ($v === '') return '';
    if (str_starts_with($type, 'sel:')) return t('ism.o_' . $v);
    if (str_starts_with($type, 'msel:')) return implode(', ', array_map(fn($o) => t('ism.o_' . $o), array_values(array_intersect(ism_opts($type), explode(',', $v)))));
    if (str_starts_with($type, 'rec:')) return (string)(ism_rec_opts($type)[(int)$v] ?? '');
    return $v;
}
function ism_data(array $r): array { $d = json_decode((string)($r['data'] ?? ''), true); return is_array($d) ? $d : []; }
function ism_score(array $d, string $pre = ''): int { return (int)($d[$pre . 'likelihood'] ?? 0) * (int)($d[$pre . 'impact'] ?? 0); }
function ism_level(int $score): array { return $score >= 15 ? ['bad', t('ism.lv_high')] : ($score >= 8 ? ['gold', t('ism.lv_medium')] : ($score > 0 ? ['green', t('ism.lv_low')] : ['mute', '—'])); }
/** R97-089 — the risk matrix of the company's Risk Assessment & Treatment Methodology (ISMS-TIER1-004 §5), used by the ISO 27001 risk register:
 *  rows = likelihood 1–5, columns = impact 1–5. An impact of 5 is at least High, and Critical from likelihood 3. */
const ISM_MATRIX = [1 => ['low', 'low', 'low', 'medium', 'high'], 2 => ['low', 'low', 'medium', 'medium', 'high'], 3 => ['low', 'medium', 'medium', 'high', 'critical'], 4 => ['low', 'medium', 'high', 'critical', 'critical'], 5 => ['medium', 'high', 'critical', 'critical', 'critical']];
const ISM_LV_TONE = ['low' => 'green', 'medium' => 'gold', 'high' => 'bad', 'critical' => 'bad'];
function ism_matrix_level(array $d, string $pre = ''): string { $l = (int)($d[$pre . 'likelihood'] ?? 0); $i = (int)($d[$pre . 'impact'] ?? 0); return ($l >= 1 && $l <= 5 && $i >= 1 && $i <= 5) ? ISM_MATRIX[$l][$i - 1] : ''; }
/* ---- R97-414: three-factor risk assessment (likelihood × impact × severity, each 1–5, score 1–125) of the registers marked 'three' (Hazards & risk assessment).
 * The two limits of the levels are a setting, so that they follow the Risk Assessment study of the company: below the first = low, from the first = medium, from the second = high. */
const ISM_SEV_DEF = [27, 64];
function ism_three(string $reg): bool { return !empty(ism_regs()[$reg]['three']); }
function ism_sev_bands(): array { $p = array_map('intval', explode(',', (string) cp_setting('ism_sev_bands', ''))); return (count($p) === 2 && $p[0] >= 2 && $p[1] > $p[0] && $p[1] <= 125) ? $p : ISM_SEV_DEF; }
function ism_sev_bands_save_from_post(): array { if (!ism_manage()) throw new RuntimeException(t('err.noaccess')); $m = (int)($_POST['medium'] ?? 0); $h = (int)($_POST['high'] ?? 0); if ($m < 2 || $h <= $m || $h > 125) throw new RuntimeException(t('ism.sev_e_bands')); cp_setting_set('ism_sev_bands', $m . ',' . $h); return [$m, $h]; }
function ism_score3(array $d, string $pre = ''): int { return (int)($d[$pre . 'likelihood'] ?? 0) * (int)($d[$pre . 'impact'] ?? 0) * (int)($d[$pre . 'severity'] ?? 0); }
function ism_level3(int $score): array { [$m, $h] = ism_sev_bands(); return $score >= $h ? ['bad', t('ism.lv_high')] : ($score >= $m ? ['gold', t('ism.lv_medium')] : ($score > 0 ? ['green', t('ism.lv_low')] : ['mute', '—'])); }
/** Pill of the risk level of a record: the matrix for the ISO 27001 risk register, three factors for the registers marked so, likelihood × impact for the other scored registers. '' when not scored. */
function ism_level_pill(string $reg, array $d, string $pre = ''): string {
    if (ism_three($reg)) { $l = (int)($d[$pre . 'likelihood'] ?? 0); $i = (int)($d[$pre . 'impact'] ?? 0); $sv = (int)($d[$pre . 'severity'] ?? 0); if (!$l && !$i && !$sv) return '';
        if (!$l || !$i || !$sv) return pill('mute', ($l ?: '?') . ' × ' . ($i ?: '?') . ' × ' . ($sv ?: '?') . ' · ' . t('ism.sev_missing'));   /* a record assessed with two factors before: never shown with a level it did not get */
        $s = $l * $i * $sv; [$tone, $lab] = ism_level3($s); return pill($tone, $l . ' × ' . $i . ' × ' . $sv . ' = ' . $s . ' · ' . $lab); }
    if ($reg === 'risk') { $lv = ism_matrix_level($d, $pre); return $lv === '' ? '' : pill(ISM_LV_TONE[$lv], (int)$d[$pre . 'likelihood'] . ' × ' . (int)$d[$pre . 'impact'] . ' · ' . t('ism.lv_' . $lv)) . ($lv === 'critical' ? ' ⚠' : ''); }
    $s = ism_score($d, $pre); if (!$s) return ''; [$tone, $lab] = ism_level($s); return pill($tone, $s . ' · ' . $lab);
}
/** Is something due on the record: its status still needs action and the due date has passed, or the review date has passed. */
function ism_due(array $r): ?string {
    $R = ism_reg((string)$r['reg']); $today = date('Y-m-d'); if (!$R) return null;
    if ($r['due_date'] && $r['due_date'] < $today && !in_array($r['status'], $R['closed'], true)) return 'due';
    if ($r['review_date'] && $r['review_date'] <= $today && !in_array($r['status'], ['obsolete', 'retired', 'ended', 'dropped', 'na', 'not_applicable', 'cancelled'], true)) return 'review';
    return null;
}

/** Columns and joins of the links: a document or a release takes project, sub-project and vessel from its product. */
function ism_link_sql(): array {
    if (!ism_has_links()) return ['', ''];
    $x = ism_has_ext() ? [', sc.name AS supplier_name', ' LEFT JOIN companies sc ON sc.id = COALESCE(r.supplier_id, pr.supplier_id)'] : ['', ''];
    return [$x[0] . ", pr.code AS parent_code, pr.title AS parent_title, pr.status AS parent_status, COALESCE(r.project_id, pr.project_id) AS x_project, COALESCE(r.subproject_id, pr.subproject_id) AS x_sub, COALESCE(r.vessel_id, pr.vessel_id) AS x_vessel, pj.name AS project_name, pj.project_code AS project_code, sb.code AS sub_code, sb.name AS sub_name, vs.name AS vessel_name",
            " LEFT JOIN ism_records pr ON pr.id = r.parent_id LEFT JOIN projects pj ON pj.id = COALESCE(r.project_id, pr.project_id) LEFT JOIN subprojects sb ON sb.id = COALESCE(r.subproject_id, pr.subproject_id) LEFT JOIN vessels vs ON vs.id = COALESCE(r.vessel_id, pr.vessel_id)" . $x[1]];
}
function ism_get(int $id): ?array { if (!ism_has() || !$id) return null; [$c, $j] = ism_link_sql(); return one('SELECT r.*, (SELECT COUNT(*) FROM ism_files f WHERE f.record_id = r.id) AS n_files' . $c . ' FROM ism_records r' . $j . ' WHERE r.id = ?', [$id]) ?: null; }
function ism_children(int $pid, string $reg): array { return ism_has_links() ? all('SELECT r.*, (SELECT COUNT(*) FROM ism_files f WHERE f.record_id = r.id) AS n_files FROM ism_records r WHERE r.parent_id = ? AND r.reg = ? ORDER BY r.sort, r.id', [$pid, $reg]) : []; }
function ism_list(string $reg, array $f = []): array {
    $w = ['r.reg = ?']; $a = [$reg];
    if (($f['status'] ?? '') !== '') { $w[] = 'r.status = ?'; $a[] = $f['status']; }
    if (!empty($f['owner'])) { if (function_exists('isd_owners_has') && isd_owners_has()) { $w[] = '(r.owner_user_id = ? OR r.owners LIKE ?)'; $a[] = (int)$f['owner']; $a[] = '%,' . (int)$f['owner'] . ',%'; } else { $w[] = 'r.owner_user_id = ?'; $a[] = (int)$f['owner']; } }   // R97-325: also as a further owner
    if (($f['q'] ?? '') !== '') { $w[] = '(r.code LIKE ? OR r.title LIKE ? OR r.ref LIKE ? OR r.data LIKE ?)'; $l = '%' . $f['q'] . '%'; array_push($a, $l, $l, $l, $l); }
    [$c, $j] = ism_link_sql();
    if ($j !== '') { foreach (['vessel' => 'vessel_id', 'project' => 'project_id', 'sub' => 'subproject_id'] as $k => $col) if (!empty($f[$k])) { $w[] = "COALESCE(r.$col, pr.$col) = ?"; $a[] = (int)$f[$k]; } if (!empty($f['parent'])) { $w[] = 'r.parent_id = ?'; $a[] = (int)$f['parent']; } }
    if (!empty($f['supplier']) && ism_has_ext()) { if ((int)$f['supplier'] < 0) $w[] = 'r.supplier_id IS NULL'; else { $w[] = 'r.supplier_id = ?'; $a[] = (int)$f['supplier']; } }   // R97-430
    $rows = all('SELECT r.*, (SELECT COUNT(*) FROM ism_files f WHERE f.record_id = r.id) AS n_files' . $c . ' FROM ism_records r' . $j . ' WHERE ' . implode(' AND ', $w) . ' ORDER BY r.sort, r.code, r.id', $a);
    $R = ism_reg($reg); $show = (string)($f['show'] ?? '');
    if ($show === 'open') $rows = array_values(array_filter($rows, fn($r) => !in_array($r['status'], $R['closed'], true)));
    if ($show === 'due') $rows = array_values(array_filter($rows, fn($r) => ism_due($r) !== null));
    return $rows;
}
/** R97-085: the number a new record gets by default. A record that belongs to a product or a supplier is numbered under it: CBS-001-D11, CBS-001-SW02, SUP-003-E01. */
const ISM_CHILD_SFX = ['mdoc' => 'D', 'msw' => 'SW', 'supeval' => 'E', 'qcal' => 'C', 'qsupeval' => 'E'];
function ism_next_code(string $reg, int $parentId = 0): string {
    $R = ism_reg($reg); $max = 0;
    if ($parentId && isset(ISM_CHILD_SFX[$reg]) && ($pc = (string) scalar('SELECT code FROM ism_records WHERE id = ?', [$parentId])) !== '') {
        $stem = $pc . '-' . ISM_CHILD_SFX[$reg]; foreach (all('SELECT code FROM ism_records WHERE reg = ? AND parent_id = ?', [$reg, $parentId]) as $x) if (preg_match('/^' . preg_quote($stem, '/') . '(\d+)$/', (string)$x['code'], $m)) $max = max($max, (int)$m[1]);
        do { $c = $stem . str_pad((string)(++$max), 2, '0', STR_PAD_LEFT); } while (scalar('SELECT COUNT(*) FROM ism_records WHERE reg = ? AND code = ?', [$reg, $c])); return $c;
    }
    foreach (all('SELECT code FROM ism_records WHERE reg = ?', [$reg]) as $x) if (preg_match('/^' . preg_quote($R['prefix'], '/') . '-(\d+)$/', (string)$x['code'], $m)) $max = max($max, (int)$m[1]);
    return $R['prefix'] . '-' . str_pad((string)($max + 1), 3, '0', STR_PAD_LEFT);
}
function ism_event(int $rid, string $ev, ?string $note = null): void { $u = current_user(); q('INSERT INTO ism_events (record_id, event, user_id, user_name, note) VALUES (?,?,?,?,?)', [$rid, mb_substr($ev, 0, 24), (int)($u['id'] ?? 0) ?: null, mb_substr((string)($u['full_name'] ?? ''), 0, 120), $note !== null ? mb_substr($note, 0, 600) : null]); }
function ism_events(int $rid): array { return all('SELECT * FROM ism_events WHERE record_id = ? ORDER BY id DESC LIMIT 200', [$rid]); }
function ism_files(int $rid): array { return all('SELECT * FROM ism_files WHERE record_id = ? ORDER BY id DESC', [$rid]); }
function ism_users(): array { $r = all("SELECT id, full_name FROM customer_users WHERE is_active = 1 AND role <> 'customer' ORDER BY full_name"); return function_exists('hr_here') ? hr_here($r) : $r; }   // R97-093: without the people who left

/** Save a record from the form. Returns its id. */
function ism_save_from_post(): int {
    $reg = (string)($_POST['reg'] ?? ''); $R = ism_reg($reg); if (!$R) throw new RuntimeException(t('err.notfound'));
    if (!ism_can_reg($reg) && !($reg === 'qequip' && !empty($GLOBALS['eqp_sys_qequip']) && empty($_POST['id']))) throw new RuntimeException(t('err.noaccess'));   // R97-304: a new tool of Company Tools is written in the register for QHSE to check
    $id = (int)($_POST['id'] ?? 0); $old = $id ? ism_get($id) : null; if ($id && (!$old || $old['reg'] !== $reg)) throw new RuntimeException(t('err.notfound'));
    $S = fn(string $k, int $max) => mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max);
    $D = function (string $k): ?string { $v = trim((string)($_POST[$k] ?? '')); return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4)) ? $v : null; };
    if ($reg === 'mprod' && ism_has_eq() && ($eqp = (int)($_POST['equipment_id'] ?? 0)) && scalar("SELECT COUNT(*) FROM ism_records WHERE reg = 'mprod' AND equipment_id = ? AND id <> ?", [$eqp, $id])) throw new RuntimeException(t('ism.e_eq_twice'));   // R97-093: before anything is written
    $title = $S('title', 255);
    /* R97-083: a supplier of the register is a company of the supplier list — once only; its name is the title when none is typed */
    $supId = null; if (isset(ISM_SUP[$reg]) && ism_has_ext()) { $supId = (int)($_POST['supplier_id'] ?? 0) ?: null;
        if ($supId) { $co = one('SELECT co.id, co.name FROM companies co WHERE co.id = ? AND ' . sup_where(), [$supId]); if (!$co) $supId = null; else { if ($title === '') $title = mb_substr((string)$co['name'], 0, 255); if (scalar('SELECT COUNT(*) FROM ism_records WHERE reg = ? AND supplier_id = ? AND id <> ?', [$reg, $supId, $id])) throw new RuntimeException(t('ism.e_sup_twice')); } } }
    $supLink = ism_suplink($reg); if ($supLink) { $supId = (int)(is_scalar($_POST['supplier_id'] ?? null) ? $_POST['supplier_id'] : 0) ?: null; if ($supId && !scalar('SELECT COUNT(*) FROM companies co WHERE co.id = ? AND ' . sup_where(), [$supId])) throw new RuntimeException(t('ism.e_sup_unknown')); }   // R97-430
    if ($reg === 'qcal' && $title === '') { $pp = ism_get((int)($_POST['parent_id'] ?? ($old['parent_id'] ?? 0))); if ($pp) $title = mb_substr((string)$pp['title'], 0, 255); }
    if (isset(ISM_EVAL[$reg]) && $title === '') { $pp = ism_get((int)($_POST['parent_id'] ?? ($old['parent_id'] ?? 0))); if ($pp) $title = mb_substr((string)$pp['title'], 0, 255); }
    if ($title === '') throw new RuntimeException(t('ism.e_title'));
    $status = (string)($_POST['status'] ?? ''); if (!isset($R['st'][$status])) $status = (string) array_key_first($R['st']);
    $owner = (int)($_POST['owner_user_id'] ?? 0); $ownerName = $owner ? (string) scalar("SELECT full_name FROM customer_users WHERE id = ? AND role <> 'customer'", [$owner]) : ''; if ($ownerName === '') $owner = 0;
    $data = [];
    foreach ($R['f'] as $k => $type) {
        $raw = $_POST['d'][$k] ?? '';
        if (str_starts_with($type, 'msel:')) { $raw = is_array($raw) ? $raw : preg_split('/\s*[,;]\s*/', (string)$raw); $v = implode(',', array_values(array_intersect(ism_opts($type), array_map('strval', $raw)))); if ($v !== '') $data[$k] = $v; continue; }   // R97-346: several choices, kept in the order of the list
        $v = is_array($raw) ? '' : trim((string)$raw);
        if (str_starts_with($type, 'rec:')) { $v = (int)$v > 0 && scalar('SELECT COUNT(*) FROM ism_records WHERE id = ? AND reg = ?', [(int)$v, substr($type, 4)]) ? (string)(int)$v : ''; if ($v !== '') $data[$k] = (int)$v; continue; }
        if ($type === 'time') $v = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : '';
        elseif ($type === 'date') $v = preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
        elseif ($type === 'score') $v = in_array($v, ['1', '2', '3', '4', '5'], true) ? (int)$v : '';
        elseif ($type === 'num') $v = is_numeric($v) ? 0 + $v : '';
        elseif (str_starts_with($type, 'sel:')) $v = in_array($v, ism_opts($type), true) ? $v : '';
        else $v = mb_substr($v, 0, $type === 'area' ? 6000 : 255);
        if ($v !== '') $data[$k] = $v;
    }
    $od0 = $old ? ism_data($old) : []; $u0 = current_user();
    /* links: a product to project / sub-project / vessel; a document or a release to its product */
    $L = ['parent_id' => null, 'project_id' => null, 'subproject_id' => null, 'vessel_id' => null];
    if (!empty($R['parent'])) { $pid = (int)($_POST['parent_id'] ?? ($old['parent_id'] ?? 0)); $P = $pid ? ism_get($pid) : null; if (!$P || $P['reg'] !== $R['parent']) throw new RuntimeException(t('ism.e_parent')); $L['parent_id'] = $pid; }
    if (!empty($R['links'])) {
        $pj = (int)($_POST['project_id'] ?? 0); $sb = (int)($_POST['subproject_id'] ?? 0); $vs = (int)($_POST['vessel_id'] ?? 0);
        if ($sb) { $x = one('SELECT id, project_id FROM subprojects WHERE id = ?', [$sb]); if (!$x || ($pj && (int)$x['project_id'] !== $pj)) $sb = 0; elseif (!$pj) $pj = (int)$x['project_id']; }
        if ($pj) { $x = one('SELECT id, vessel_id FROM projects WHERE id = ?', [$pj]); if (!$x) { $pj = 0; $sb = 0; } elseif (!$vs && $x['vessel_id']) $vs = (int)$x['vessel_id']; }
        if ($vs && !scalar('SELECT id FROM vessels WHERE id = ?', [$vs])) $vs = 0;
        $L = ['parent_id' => null, 'project_id' => $pj ?: null, 'subproject_id' => $sb ?: null, 'vessel_id' => $vs ?: null];
    }
    /* software release: approved by somebody other than the developer; no release or installation without an approval */
    if ($reg === 'msw') {
        foreach (['approved_by', 'approved_on'] as $k) if (isset($od0[$k])) $data[$k] = $od0[$k];
        $was = (string)($old['status'] ?? ''); $order = array_keys($R['st']); $ix = fn($s) => (int) array_search($s, $order, true);
        if (($data['version'] ?? '') === '') throw new RuntimeException(t('ism.e_version'));
        if ($status === 'approved' && $was !== 'approved') {
            if ($owner && $owner === (int)($u0['id'] ?? 0) && !ism_manage()) throw new RuntimeException(t('ism.e_own_release'));
            $data['approved_by'] = (string)($u0['full_name'] ?? ''); $data['approved_on'] = date('Y-m-d');
        }
        if (in_array($status, ['released', 'installed'], true) && empty($data['approved_by'])) throw new RuntimeException(t('ism.e_not_approved'));
        if ($ix($status) < $ix('approved')) unset($data['approved_by'], $data['approved_on']);   // back to development or test: the approval no longer stands
        if ($status === 'installed' && empty($data['installed_on'])) $data['installed_on'] = date('Y-m-d');
    }
    if (isset(ISM_SUP[$reg])) foreach (['rating', 'rating_result'] as $k) if (isset($od0[$k])) $data[$k] = $od0[$k];
    if ($reg === 'qequip') foreach (['last_cal', 'cert_no', 'cal_result', 'lab'] as $k) if (isset($od0[$k])) $data[$k] = $od0[$k];
    if ($reg === 'qcal' && in_array($status, ['done', 'failed'], true)) {   // R97-086: a finished calibration needs its date, certificate and result; a failed result is a failed calibration
        if (empty($data['cal_date']) || empty($data['cert_no']) || empty($data['cal_result'])) throw new RuntimeException(t('ism.e_cal_done'));
        $status = $data['cal_result'] === 'cal_fail' ? 'failed' : 'done';
    }
    if (isset(ISM_EVAL[$reg])) {
        $cr = array_filter(array_map(fn($k) => (int)($data[$k] ?? 0), ISM_EVAL[$reg])); if ($cr) $data['rating'] = (int) round(100 * array_sum($cr) / (5 * count($cr)));
        if ($status === 'done') { if (count($cr) < count(ISM_EVAL[$reg])) throw new RuntimeException(t('ism.e_eval_scores')); if (empty($data['evaluated_on'])) $data['evaluated_on'] = date('Y-m-d'); if (empty($data['evaluator'])) $data['evaluator'] = (string)($u0['full_name'] ?? '');
            if (empty($data['eval_result'])) $data['eval_result'] = $data['rating'] >= 70 ? 'res_approved' : ($data['rating'] >= 50 ? 'res_conditional' : 'res_rejected'); }
    }
    $code = $S('code', 40);
    if (!$old && ($code === '' || $code === $S('code_auto', 40))) $code = ism_next_code($reg, (int)($L['parent_id'] ?? 0));   // R97-085: the number was not changed by hand — it is taken again now, for the product or supplier actually chosen
    elseif ($code === '') $code = (string)$old['code'];
    if (scalar('SELECT COUNT(*) FROM ism_records WHERE reg = ? AND code = ? AND id <> ?', [$reg, $code, $id])) throw new RuntimeException(t('ism.e_code', ['c' => $code]));
    $u = current_user(); $row = [$code, $title, $status, $owner ?: null, $ownerName ?: null, !empty($R['due']) ? $D('due_date') : null, !empty($R['review']) ? $D('review_date') : null, $S('ref', 60) ?: null, json_encode($data, JSON_UNESCAPED_UNICODE), mb_substr((string)($u['full_name'] ?? ''), 0, 120)];
    if ($old) {
        q('UPDATE ism_records SET code = ?, title = ?, status = ?, owner_user_id = ?, owner_name = ?, due_date = ?, review_date = ?, ref = ?, data = ?, updated_name = ?, updated_at = NOW() WHERE id = ?', array_merge($row, [$id]));
        $ch = []; if ($old['status'] !== $status) $ch[] = t('ism.s_' . $old['status']) . ' → ' . t('ism.s_' . $status);
        foreach (['title', 'code', 'ref', 'due_date', 'review_date'] as $k) if ((string)($old[$k] ?? '') !== (string)(['title' => $title, 'code' => $code, 'ref' => $row[7], 'due_date' => $row[5], 'review_date' => $row[6]][$k] ?? '')) $ch[] = $k;
        if ((int)$old['owner_user_id'] !== $owner) $ch[] = 'owner';
        $od = ism_data($old); foreach ($R['f'] as $k => $_) if ((string)($od[$k] ?? '') !== (string)($data[$k] ?? '')) $ch[] = $k;
        if (ism_has_links()) { q('UPDATE ism_records SET parent_id = ?, project_id = ?, subproject_id = ?, vessel_id = ? WHERE id = ?', array_merge(array_values($L), [$id])); foreach (['project_id' => 'project', 'subproject_id' => 'sub-project', 'vessel_id' => 'vessel'] as $k => $lab) if (!empty($R['links']) && (int)($old[$k] ?? 0) !== (int)$L[$k]) $ch[] = $lab; if ($reg === 'mprod' && ism_eq_apply($id, (int)($old['equipment_id'] ?? 0))) $ch[] = 'serial number'; }
        if ($supLink && (int)($old['supplier_id'] ?? 0) !== (int)$supId) $ch[] = 'supplier';
        if ($ch) ism_event($id, $old['status'] !== $status ? 'status' : 'update', implode(' · ', $ch));
        if ($supId !== null || isset(ISM_SUP[$reg]) || $supLink) { if (ism_has_ext()) q('UPDATE ism_records SET supplier_id = ? WHERE id = ?', [$supId, $id]); }
        if ($reg === 'msw' && $old['status'] !== $status) ism_release_notify($id, $code, $title, (string)($data['version'] ?? ''), $status, $owner);
    } else {
        q('INSERT INTO ism_records (reg, code, title, status, owner_user_id, owner_name, due_date, review_date, ref, data, updated_name, created_by, created_name) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)', array_merge([$reg], $row, [(int)($u['id'] ?? 0) ?: null, $row[9]]));
        $id = (int) db()->lastInsertId(); ism_event($id, 'create', $code);
        if (ism_has_links()) { q('UPDATE ism_records SET parent_id = ?, project_id = ?, subproject_id = ?, vessel_id = ? WHERE id = ?', array_merge(array_values($L), [$id])); if ($reg === 'mprod') ism_eq_apply($id, 0); }
        if ($supId !== null && ism_has_ext()) q('UPDATE ism_records SET supplier_id = ? WHERE id = ?', [$supId, $id]);
        if ($reg === 'mprod') foreach (ISM_E27_DOCS as $i => [$ref, $tt]) q("INSERT INTO ism_records (reg, code, title, status, ref, sort, data, parent_id, created_name) VALUES ('mdoc', ?, ?, 'missing', ?, ?, '{}', ?, 'IACS UR E27')", [$code . '-D' . str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT), $tt, 'UR E27 ' . $ref, $i + 1, $id]);
        if ($reg === 'msw' && $status !== 'development') ism_release_notify($id, $code, $title, (string)($data['version'] ?? ''), $status, $owner);
    }
    if (isset(ISM_EVAL[$reg]) && $status === 'done') ism_eval_apply((int)$L['parent_id']);
    if ($reg === 'qcal' && in_array($status, ['done', 'failed'], true)) ism_cal_apply((int)$L['parent_id']);
    return $id;
}
/** A release that waits for review goes to the programming team and the ISMS people; an approved, released or installed one to its developer. */
function ism_release_notify(int $id, string $code, string $title, string $ver, string $status, int $owner): void {
    if (!function_exists('nf_push') || !in_array($status, ['review', 'approved', 'released', 'installed', 'withdrawn'], true)) return; $u = current_user();
    $to = $status === 'review' ? array_values(array_unique(array_merge(ism_mteam(), ism_team(), array_map('intval', array_column(all("SELECT id FROM customer_users WHERE is_active = 1 AND role = 'admin' LIMIT 5"), 'id'))))) : ($owner ? [$owner] : []); if (!$to) return;
    try { nf_push($to, 'ism:release', 'ism:' . $id . ':' . $status, t('ism.nf_release', ['c' => $code, 't' => mb_substr($title, 0, 70), 'v' => $ver, 's' => t('ism.s_' . $status)]), null, url('isms_rec', ['id' => $id]), (int)($u['id'] ?? 0), (string)($u['full_name'] ?? '')); } catch (Throwable $e) {}
}
function ism_delete(int $id): string { if (!ism_manage()) throw new RuntimeException(t('err.noaccess')); $r = ism_get($id); if (!$r) throw new RuntimeException(t('err.notfound'));
    if (ism_has_links()) foreach (all('SELECT id FROM ism_records WHERE parent_id = ?', [$id]) as $c) ism_delete((int)$c['id']);   // a product goes with its documents and releases
    foreach (ism_files($id) as $f) @unlink(ism_dir() . '/' . $f['stored_name']); q('DELETE FROM ism_files WHERE record_id = ?', [$id]); q('DELETE FROM ism_events WHERE record_id = ?', [$id]); q('DELETE FROM ism_records WHERE id = ?', [$id]); return (string)$r['reg']; }

/* ------------------------------------------------------------ files */
function ism_dir(): string { $d = dirname(__DIR__) . '/storage/isms'; if (!is_dir($d)) @mkdir($d, 0750, true); return $d; }
function ism_file_add(int $rid, ?array $up, string $note): void {
    $r = ism_get($rid); if (!$r) throw new RuntimeException(t('err.notfound')); if (!ism_can_reg((string)$r['reg'])) throw new RuntimeException(t('err.noaccess'));
    if (!$up || ($up['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$up['tmp_name'])) throw new RuntimeException(t('ism.e_file'));
    $ext = strtolower(pathinfo((string)$up['name'], PATHINFO_EXTENSION)); if ((int)$up['size'] > ISM_MAX_FILE || !in_array($ext, ISM_EXT, true)) throw new RuntimeException(t('ism.e_file'));
    $stored = bin2hex(random_bytes(16)) . '.' . $ext; if (!@move_uploaded_file((string)$up['tmp_name'], ism_dir() . '/' . $stored)) throw new RuntimeException(t('ism.e_file'));
    $u = current_user(); $name = mb_substr(preg_replace('/[^\p{L}\p{N} ._()\-]+/u', '_', basename((string)$up['name'])), 0, 190);
    q('INSERT INTO ism_files (record_id, stored_name, original_name, size_bytes, sha256, note, uploaded_by, uploaded_name) VALUES (?,?,?,?,?,?,?,?)', [$rid, $stored, $name, (int)$up['size'], (string) hash_file('sha256', ism_dir() . '/' . $stored), mb_substr(trim($note), 0, 255) ?: null, (int)($u['id'] ?? 0) ?: null, mb_substr((string)($u['full_name'] ?? ''), 0, 120)]);
    ism_event($rid, 'file', $name);
}
function ism_file_delete(int $fid): int { $f = one('SELECT f.*, r.reg FROM ism_files f JOIN ism_records r ON r.id = f.record_id WHERE f.id = ?', [$fid]); if (!$f) throw new RuntimeException(t('err.notfound')); if (!ism_can_reg((string)$f['reg'])) throw new RuntimeException(t('err.noaccess')); $row = $f; unset($row['reg']); ft_trash_row('ism_files', $row, ism_dir() . '/' . $f['stored_name'], (string)$f['original_name'], 'ISMS · ' . (string)$f['reg'] . ' #' . (int)$f['record_id']);   /* R97-190: to the recycle bin */ ism_event((int)$f['record_id'], 'file_del', (string)$f['original_name']); return (int)$f['record_id']; }
function ism_file_send(int $fid): void {
    $f = one('SELECT f.*, r.reg FROM ism_files f JOIN ism_records r ON r.id = f.record_id WHERE f.id = ?', [$fid]); if (!$f || !ism_can_reg((string)$f['reg'])) { http_response_code(403); exit; } $p = ism_dir() . '/' . $f['stored_name']; if (!is_file($p)) { http_response_code(404); exit; }
    header('Content-Type: application/octet-stream'); header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', (string)$f['original_name']) . '"'); header('Content-Length: ' . filesize($p)); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store'); readfile($p); exit;
}

/* ------------------------------------------------------------ first filling: the documents ISO 27001 asks for and the 93 controls of Annex A */
function ism_seed(): int {
    if (!ism_has() || cp_setting('ism_seeded', '') === '1') return 0; $n = 0;
    $docs = [['4.3', 'Scope of the ISMS'], ['5.2', 'Information security policy'], ['5.3', 'Roles, responsibilities and authorities'], ['6.1.2', 'Risk assessment and risk treatment methodology'], ['6.1.3 d', 'Statement of Applicability'], ['6.1.3 e · 8.3', 'Risk treatment plan'], ['6.2', 'Information security objectives'], ['7.2', 'Evidence of competence'], ['7.5', 'Control of documented information'], ['8.1', 'Operational planning and control'], ['8.2', 'Risk assessment results'], ['9.1', 'Monitoring and measurement results'], ['9.2', 'Internal audit programme and results'], ['9.3', 'Management review results'], ['10.2', 'Nonconformities and corrective actions'],
             ['A 5.9', 'Inventory of information and other associated assets'], ['A 5.10', 'Acceptable use of information and assets'], ['A 5.12', 'Information classification and labelling'], ['A 5.14', 'Information transfer rules'], ['A 5.15', 'Access control policy'], ['A 5.19', 'Supplier security policy'], ['A 5.24 · 5.26', 'Incident management procedure'], ['A 5.29 · 5.30', 'Business continuity and ICT readiness plan'], ['A 5.31', 'Legal, regulatory and contractual requirements'], ['A 5.37', 'Documented operating procedures'], ['A 6.6', 'Confidentiality / non-disclosure agreement'], ['A 6.7', 'Remote working policy'], ['A 8.13', 'Backup policy'], ['A 8.15', 'Logging and monitoring'], ['A 8.24', 'Use of cryptography'], ['A 8.25', 'Secure development policy'], ['A 8.32', 'Change management procedure']];
    if (!(int) scalar("SELECT COUNT(*) FROM ism_records WHERE reg = 'doc'")) foreach ($docs as $i => [$ref, $title]) { q("INSERT INTO ism_records (reg, code, title, status, ref, sort, data, created_name) VALUES ('doc', ?, ?, 'draft', ?, ?, '{}', 'ISO/IEC 27001:2022')", ['ISMS-' . str_pad((string)($i + 1), 3, '0', STR_PAD_LEFT), $title, $ref, $i + 1]); $n++; }
    $A = ['5' => ['Policies for information security', 'Information security roles and responsibilities', 'Segregation of duties', 'Management responsibilities', 'Contact with authorities', 'Contact with special interest groups', 'Threat intelligence', 'Information security in project management', 'Inventory of information and other associated assets', 'Acceptable use of information and other associated assets', 'Return of assets', 'Classification of information', 'Labelling of information', 'Information transfer', 'Access control', 'Identity management', 'Authentication information', 'Access rights', 'Information security in supplier relationships', 'Addressing information security within supplier agreements', 'Managing information security in the ICT supply chain', 'Monitoring, review and change management of supplier services', 'Information security for use of cloud services', 'Information security incident management planning and preparation', 'Assessment and decision on information security events', 'Response to information security incidents', 'Learning from information security incidents', 'Collection of evidence', 'Information security during disruption', 'ICT readiness for business continuity', 'Legal, statutory, regulatory and contractual requirements', 'Intellectual property rights', 'Protection of records', 'Privacy and protection of PII', 'Independent review of information security', 'Compliance with policies, rules and standards for information security', 'Documented operating procedures'],
          '6' => ['Screening', 'Terms and conditions of employment', 'Information security awareness, education and training', 'Disciplinary process', 'Responsibilities after termination or change of employment', 'Confidentiality or non-disclosure agreements', 'Remote working', 'Information security event reporting'],
          '7' => ['Physical security perimeters', 'Physical entry', 'Securing offices, rooms and facilities', 'Physical security monitoring', 'Protecting against physical and environmental threats', 'Working in secure areas', 'Clear desk and clear screen', 'Equipment siting and protection', 'Security of assets off-premises', 'Storage media', 'Supporting utilities', 'Cabling security', 'Equipment maintenance', 'Secure disposal or re-use of equipment'],
          '8' => ['User endpoint devices', 'Privileged access rights', 'Information access restriction', 'Access to source code', 'Secure authentication', 'Capacity management', 'Protection against malware', 'Management of technical vulnerabilities', 'Configuration management', 'Information deletion', 'Data masking', 'Data leakage prevention', 'Information backup', 'Redundancy of information processing facilities', 'Logging', 'Monitoring activities', 'Clock synchronization', 'Use of privileged utility programs', 'Installation of software on operational systems', 'Networks security', 'Security of network services', 'Segregation of networks', 'Web filtering', 'Use of cryptography', 'Secure development life cycle', 'Application security requirements', 'Secure system architecture and engineering principles', 'Secure coding', 'Security testing in development and acceptance', 'Outsourced development', 'Separation of development, test and production environments', 'Change management', 'Test information', 'Protection of information systems during audit testing']];
    if (!(int) scalar("SELECT COUNT(*) FROM ism_records WHERE reg = 'soa'")) { $s = 0; foreach ($A as $th => $list) foreach ($list as $i => $title) { q("INSERT INTO ism_records (reg, code, title, status, ref, sort, data, created_name) VALUES ('soa', ?, ?, 'planned', ?, ?, '{}', 'ISO/IEC 27001:2022 Annex A')", ['A ' . $th . '.' . ($i + 1), $title, ['5' => 'Organizational', '6' => 'People', '7' => 'Physical', '8' => 'Technological'][$th], ++$s]); $n++; } }
    cp_setting_set('ism_seeded', '1'); return $n;
}

/* ------------------------------------------------------------ overview, report, reminders */
function ism_overview(): array {
    $O = ['regs' => [], 'due' => [], 'soa' => ['applicable' => 0, 'done' => 0, 'partial' => 0, 'planned' => 0, 'na' => 0], 'risk' => ['high' => 0, 'medium' => 0, 'low' => 0, 'open' => 0], 'next' => []];
    foreach (ism_regs('iso') as $k => $R) $O['regs'][$k] = ['n' => 0, 'open' => 0, 'due' => 0, 'st' => array_fill_keys(array_keys($R['st']), 0)];
    foreach (all('SELECT * FROM ism_records ORDER BY COALESCE(due_date, review_date), id') as $r) {
        $k = (string)$r['reg']; $R = ism_reg($k); if (!$R || !isset($O['regs'][$k])) continue; $x = &$O['regs'][$k]; $x['n']++; if (isset($x['st'][$r['status']])) $x['st'][$r['status']]++;
        $open = !in_array($r['status'], $R['closed'], true); if ($open) $x['open']++; $d = ism_due($r); if ($d) { $x['due']++; if (count($O['due']) < 40) $O['due'][] = $r + ['_why' => $d]; } unset($x);
        if ($k === 'soa') { if (isset($O['soa'][$r['status']])) $O['soa'][$r['status']]++; if ($r['status'] !== 'na') $O['soa']['applicable']++; }
        if ($k === 'risk' && $open) { $O['risk']['open']++; $lv = ism_matrix_level(ism_data($r)); if ($lv !== '') $O['risk'][$lv] = ($O['risk'][$lv] ?? 0) + 1; else $O['risk']['unscored'] = ($O['risk']['unscored'] ?? 0) + 1; }
        if ($k === 'audit' && $r['status'] === 'planned' && $r['due_date'] && count($O['next']) < 6) $O['next'][] = $r;
    }
    return $O;
}
/** Every register as a sheet of one workbook — the filing for an audit or a management review. */
function ism_export(): void {
    if (!ism_can()) throw new RuntimeException(t('err.noaccess')); require_once __DIR__ . '/xlsxw.php'; $sheets = []; $O = ism_overview(); $sum = [];
    foreach (ism_regs('iso') as $k => $R) { $x = $O['regs'][$k]; $sum[] = [ism_reg_title($k), $R['clause'], $x['n'], $x['open'], $x['due']]; }
    $sheets[] = ['name' => 'Summary', 'first' => true, 'header' => [t('ism.register'), t('ism.clause'), t('ism.n_records'), t('ism.n_open'), t('ism.n_due')], 'rows' => $sum, 'widths' => [38, 20, 12, 12, 12]];
    foreach (ism_regs('iso') as $k => $R) {
        $h = [t('ism.code'), t('ism.title_f'), t('ism.ref'), t('th.status'), t('ism.owner'), t('ism.due_date'), t('ism.review_date')]; foreach ($R['f'] as $fk => $_) $h[] = t('ism.f_' . $fk); if ($k === 'risk') { $h[] = t('ism.score'); $h[] = t('ism.res_score'); } $h[] = t('ism.files'); $rows = [];
        foreach (ism_list($k) as $r) { $d = ism_data($r); $row = [$r['code'], $r['title'], (string)$r['ref'], t('ism.s_' . $r['status']), (string)$r['owner_name'], (string)$r['due_date'], (string)$r['review_date']]; foreach ($R['f'] as $fk => $type) { $v = $d[$fk] ?? ''; $row[] = ism_fval($type, $v); } if ($k === 'risk') { $row[] = ism_score($d) ?: ''; $row[] = ism_score($d, 'res_') ?: ''; } $row[] = (int)$r['n_files']; $rows[] = $row; }
        $sheets[] = ['name' => mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', ism_reg_title($k)), 0, 31), 'header' => $h, 'rows' => $rows, 'widths' => array_merge([12, 46, 16, 16, 22, 12, 12], array_fill(0, count($h) - 7, 24))];
    }
    xlsx_download('GAS-ISMS-registers_' . date('Y-m-d') . '.xlsx', $sheets);
}
/** Hourly: tell the owner (or the ISMS team) once about a record whose due or review date is within 14 days or has passed. */
function ism_sweep(): int {
    if (!ism_has() || time() - (int) cp_setting('ism_sweep_at', '0') < 3600 || !function_exists('nf_push')) return 0; cp_setting_set('ism_sweep_at', (string) time()); $n = 0; $lim = date('Y-m-d', strtotime('+30 days')); $lim14 = date('Y-m-d', strtotime('+14 days')); $team = array_values(array_unique(array_merge(ism_team(), array_map('intval', array_column(all("SELECT cu.id FROM customer_users cu WHERE cu.is_active = 1 AND cu.role = 'admin' LIMIT 5"), 'id')))));
    foreach (all("SELECT * FROM ism_records WHERE (due_date IS NOT NULL AND due_date <= ?) OR (review_date IS NOT NULL AND review_date <= ?)", [$lim, $lim]) as $r) {
        $R = ism_reg((string)$r['reg']); if (!$R) continue; $open = !in_array($r['status'], $R['closed'], true);
        foreach ([['due_date', $open, 'ism.nf_due'], ['review_date', !in_array($r['status'], ['obsolete', 'retired', 'ended', 'dropped', 'na', 'not_applicable', 'cancelled'], true), 'ism.nf_review']] as [$col, $want, $key]) {
            if (!$want || !$r[$col] || $r[$col] > (isset($R['remind']) ? $lim : $lim14)) continue; if ($r['reg'] === 'qequip' && (ism_data($r)['cal_needed'] ?? 'yes') === 'no') continue;
            $to = $r['owner_user_id'] ? (function_exists('isd_all_owner_ids') ? isd_all_owner_ids($r) : [(int)$r['owner_user_id']]) : (($R['grp'] ?? '') === 'qhse' ? array_values(array_unique(array_merge(qh_team(), $team))) : (($R['grp'] ?? '') === 'marine' ? array_values(array_unique(array_merge(ism_mteam(), $team))) : $team)); if (!$to) continue;
            if ($r['reg'] === 'mdoc' && $r['status'] === 'missing' && !$r['due_date']) continue;
            $to = nf_untold($to, 'ism:' . $r['id'] . ':' . $col . ':' . $r[$col]); if (!$to) continue;   // R97-294: once per person and date — it used to come back every hour
            $n += (int) nf_push($to, 'ism:due', 'ism:' . $r['id'] . ':' . $col . ':' . $r[$col], t($key, ['c' => $r['code'], 't' => mb_substr((string)$r['title'], 0, 80), 'd' => fmt_date($r[$col])]), null, url('isms_rec', ['id' => (int)$r['id']]), null, null);
        }
    }
    return $n;
}

/* ------------------------------------------------------------ actions */
function ism_handle_action(string $action): bool {
    if (!str_starts_with($action, 'ism_') && !str_starts_with($action, 'qh_')) return false;   // R97-087: the QHSE actions (team, access) were not taken up — fixed
    if (!ism_has() || !is_staff()) throw new RuntimeException(t('err.noaccess'));
    if ($action === 'ism_report') {   // any staff member reports a security event (A 6.8)
        $what = mb_substr(trim((string)($_POST['what'] ?? '')), 0, 6000); $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 200); if ($title === '' || $what === '') throw new RuntimeException(t('ism.e_report'));
        $u = current_user(); $when = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST['when'] ?? '')) ? (string)$_POST['when'] : date('Y-m-d'); $code = ism_next_code('incident');
        q("INSERT INTO ism_records (reg, code, title, status, data, created_by, created_name, updated_name) VALUES ('incident', ?, ?, 'reported', ?, ?, ?, ?)", [$code, $title, json_encode(['occurred_on' => $when, 'reported_by' => (string)($u['full_name'] ?? ''), 'affected' => mb_substr(trim((string)($_POST['affected'] ?? '')), 0, 255), 'description' => $what], JSON_UNESCAPED_UNICODE), (int)$u['id'], (string)$u['full_name'], (string)$u['full_name']]);
        $rid = (int) db()->lastInsertId(); ism_event($rid, 'create', $code);
        $to = array_values(array_unique(array_merge(ism_team(), array_map('intval', array_column(all("SELECT id FROM customer_users WHERE is_active = 1 AND role = 'admin' LIMIT 5"), 'id')))));
        if ($to && function_exists('nf_push')) nf_push($to, 'ism:incident', 'ism:' . $rid, t('ism.nf_incident', ['c' => $code, 't' => $title]), null, url('isms_rec', ['id' => $rid]), (int)$u['id'], (string)$u['full_name']);
        flash('good', t('ism.report_ok', ['c' => $code])); redirect('isms_report', ['sent' => 1]);
    }
    if (!ism_can() && !ism_can_marine() && !qh_can()) throw new RuntimeException(t('err.noaccess'));
    switch ($action) {
        case 'ism_sev_bands': [$m_, $h_] = ism_sev_bands_save_from_post(); flash('good', t('ism.sev_saved', ['m' => $m_, 'h' => $h_])); redirect('qhse', ['reg' => 'qhazard', '_r' => uniqid()]);   // R97-414
        case 'ism_eq_add': $rid = ism_eq_add((int)($_POST['equipment_id'] ?? 0)); flash('good', t('ism.eq_added')); redirect('isms_rec', ['id' => $rid]);   // R97-093
        case 'qh_access_save': if (!ism_top()) throw new RuntimeException(t('err.noaccess'));
            $rs = array_map('intval', array_column(all('SELECT id FROM staff_roles'), 'id')); $ds = array_map('intval', array_column(all('SELECT id FROM disciplines'), 'id'));
            cp_setting_set('qh_access', json_encode(['roles' => array_values(array_intersect(array_map('intval', (array)($_POST['roles'] ?? [])), $rs)), 'disc' => array_values(array_intersect(array_map('intval', (array)($_POST['disc'] ?? [])), $ds))])); flash('good', t('ism.saved')); redirect('qhse', [], '#access');
        case 'qh_team_save': if (!ism_manage()) throw new RuntimeException(t('err.noaccess')); $ok = array_map('intval', array_column(ism_users(), 'id')); cp_setting_set('qh_team', json_encode(array_values(array_intersect(array_map('intval', (array)($_POST['team'] ?? [])), $ok)))); flash('good', t('ism.saved')); redirect('qhse', [], '#team');
        case 'ism_save': $id = ism_save_from_post(); if (function_exists('isd_owners_from_post')) isd_owners_from_post($id);   /* R97-325: several owners of an incident */ flash('good', t('ism.saved')); redirect('isms_rec', ['id' => $id]);
        case 'ism_delete': $x = ism_get((int)($_POST['id'] ?? 0)); $reg = ism_delete((int)($_POST['id'] ?? 0)); flash('good', t('ism.deleted')); if ($x && $x['parent_id']) redirect('isms_rec', ['id' => (int)$x['parent_id']]); redirect(ism_page($reg), ['reg' => $reg]);
        case 'ism_import': $reg = (string)($_POST['reg'] ?? ''); [$n, $skip, $errs] = ism_import($reg, $_FILES['file'] ?? []); flash($errs ? 'warn' : 'good', t('ism.imp_done', ['n' => $n, 's' => $skip]) . ($errs ? ' — ' . implode(' · ', array_slice($errs, 0, 5)) : '')); redirect(ism_page($reg), ['reg' => $reg]);
        case 'ism_tr_create': $rid = ism_tr_create((int)($_POST['id'] ?? 0)); flash('good', t('ism.tr_created')); redirect('isms_rec', ['id' => $rid], '#hrtr');
        case 'ism_tr_link': $rid = ism_tr_link((int)($_POST['id'] ?? 0), (int)($_POST['hr_training_id'] ?? 0)); flash('good', t('ism.saved')); redirect('isms_rec', ['id' => $rid], '#hrtr');
        case 'ism_tr_attend': $rid = (int)($_POST['id'] ?? 0); $n = ism_tr_attend($rid, (array)($_POST['pid'] ?? []), !empty($_POST['close'])); flash('good', t('ism.tr_attended', ['n' => $n])); redirect('isms_rec', ['id' => $rid], '#hrtr');
        case 'ism_mteam_save': if (!ism_manage()) throw new RuntimeException(t('err.noaccess')); $ok = array_map('intval', array_column(ism_users(), 'id')); cp_setting_set('ism_mteam', json_encode(array_values(array_intersect(array_map('intval', (array)($_POST['team'] ?? [])), $ok)))); flash('good', t('ism.saved')); redirect('mcs');
        case 'ism_file_add': $rid = (int)($_POST['id'] ?? 0); ism_file_add($rid, $_FILES['file'] ?? null, (string)($_POST['note'] ?? '')); flash('good', t('ism.file_ok')); redirect('isms_rec', ['id' => $rid], '#files');
        case 'ism_file_del': $rid = ism_file_delete((int)($_POST['file_id'] ?? 0)); flash('good', t('ism.file_deleted')); redirect('isms_rec', ['id' => $rid], '#files');
        case 'ism_access_save': if (!ism_top()) throw new RuntimeException(t('err.noaccess'));
            $rs = array_map('intval', array_column(all('SELECT id FROM staff_roles'), 'id')); $ds = array_map('intval', array_column(all('SELECT id FROM disciplines'), 'id'));
            cp_setting_set('ism_access', json_encode(['roles' => array_values(array_intersect(array_map('intval', (array)($_POST['roles'] ?? [])), $rs)), 'disc' => array_values(array_intersect(array_map('intval', (array)($_POST['disc'] ?? [])), $ds))])); flash('good', t('ism.saved')); redirect('isms', [], '#access');
        case 'ism_team_save': if (!ism_can()) throw new RuntimeException(t('err.noaccess')); if (!ism_manage()) throw new RuntimeException(t('err.noaccess')); $ok = array_map('intval', array_column(ism_users(), 'id')); cp_setting_set('ism_team', json_encode(array_values(array_intersect(array_map('intval', (array)($_POST['team'] ?? [])), $ok)))); flash('good', t('ism.saved')); redirect('isms');
        default: throw new RuntimeException(t('err.notfound'));
    }
    return true;
}

/* ------------------------------------------------------------ R97-081 — marine cyber safety: overview, export, cards on the sub-project and vessel pages */
/** Every product with the state of its ten documents and of its software. $f: vessel, project, sub (ids). */
function ism_marine_products(array $f = []): array {
    if (!ism_has_links()) return []; $P = ism_list('mprod', $f); if (!$P) return [];
    $ids = array_map(fn($p) => (int)$p['id'], $P); $in = implode(',', $ids); $by = array_fill_keys($ids, ['docs' => 0, 'docs_ok' => 0, 'docs_na' => 0, 'sw' => null, 'pending' => 0, 'n_sw' => 0]);
    foreach (all("SELECT parent_id, reg, status, data, id FROM ism_records WHERE parent_id IN ($in) AND reg IN ('mdoc','msw') ORDER BY id") as $c) {
        $x = &$by[(int)$c['parent_id']];
        if ($c['reg'] === 'mdoc') { if ($c['status'] === 'na') $x['docs_na']++; else { $x['docs']++; if ($c['status'] === 'approved') $x['docs_ok']++; } }
        else { $x['n_sw']++; $d = ism_data($c); if (in_array($c['status'], ['released', 'installed'], true)) $x['sw'] = ['v' => (string)($d['version'] ?? ''), 'status' => (string)$c['status'], 'id' => (int)$c['id']]; elseif (in_array($c['status'], ['development', 'testing', 'review', 'approved'], true)) $x['pending']++; }
        unset($x);
    }
    $sn = []; if (ism_has_eq() && ($eq = array_filter(array_map(fn($p) => (int)($p['equipment_id'] ?? 0), $P)))) foreach (all('SELECT id, serial_no FROM equipment WHERE id IN (' . implode(',', $eq) . ')') as $e) $sn[(int)$e['id']] = (string)$e['serial_no'];   // R97-093
    foreach ($P as &$p) { $p['_m'] = $by[(int)$p['id']]; $p['_sn'] = $sn[(int)($p['equipment_id'] ?? 0)] ?? ''; } unset($p);
    return $P;
}
function ism_marine_export(): void {
    if (!ism_can_marine()) throw new RuntimeException(t('err.noaccess')); require_once __DIR__ . '/xlsxw.php'; $sheets = [];
    $rows = []; foreach (ism_marine_products() as $p) { $d = ism_data($p); $m = $p['_m']; $rows[] = [$p['code'], $p['title'], (string)$p['vessel_name'], trim((string)$p['project_code'] . ' ' . (string)$p['project_name']), trim((string)$p['sub_code'] . ' ' . (string)$p['sub_name']), !empty($d['class_society']) ? t('ism.o_' . $d['class_society']) : '', !empty($d['route']) ? t('ism.o_' . $d['route']) : '', t('ism.s_' . $p['status']), (string)($d['class_ref'] ?? ''), (string)($d['cert_no'] ?? ''), (string)($d['cert_valid'] ?? ''), $m['docs_ok'] . ' / ' . $m['docs'], $m['sw'] ? $m['sw']['v'] : '', $m['pending'], (string)$p['owner_name'], (string)$p['due_date']]; }
    $sheets[] = ['name' => 'Products', 'first' => true, 'header' => [t('ism.code'), t('ism.title_f'), t('ism.vessel'), t('ism.project'), t('ism.subproject'), t('ism.f_class_society'), t('ism.f_route'), t('th.status'), t('ism.f_class_ref'), t('ism.f_cert_no'), t('ism.f_cert_valid'), t('ism.m_docs'), t('ism.m_sw'), t('ism.m_pending'), t('ism.owner'), t('ism.due_date')], 'rows' => $rows, 'widths' => [12, 40, 22, 30, 30, 14, 18, 16, 18, 18, 12, 12, 14, 10, 22, 12]];
    foreach (['mdoc', 'msw'] as $k) { $R = ism_reg($k);
        $h = [t('ism.product'), t('ism.vessel'), t('ism.project'), t('ism.code'), t('ism.title_f'), t('ism.ref'), t('th.status'), t($k === 'msw' ? 'ism.own_msw' : 'ism.owner'), t('ism.due_date')]; foreach ($R['f'] as $fk => $_) $h[] = t('ism.f_' . $fk); if ($k === 'msw') { $h[] = t('ism.f_approved_by'); $h[] = t('ism.f_approved_on'); } $h[] = t('ism.files'); $rows = [];
        foreach (ism_list($k) as $r) { $d = ism_data($r); $row = [trim((string)$r['parent_code'] . ' ' . (string)$r['parent_title']), (string)$r['vessel_name'], trim((string)$r['project_code'] . ' ' . (string)$r['project_name']), $r['code'], $r['title'], (string)$r['ref'], t('ism.s_' . $r['status']), (string)$r['owner_name'], (string)$r['due_date']]; foreach ($R['f'] as $fk => $type) { $v = $d[$fk] ?? ''; $row[] = str_starts_with($type, 'sel:') && $v !== '' ? t('ism.o_' . $v) : $v; } if ($k === 'msw') { $row[] = (string)($d['approved_by'] ?? ''); $row[] = (string)($d['approved_on'] ?? ''); } $row[] = (int)$r['n_files']; $rows[] = $row; }
        $sheets[] = ['name' => mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', ism_reg_title($k)), 0, 31), 'header' => $h, 'rows' => $rows, 'widths' => array_merge([34, 22, 28, 14, 40, 14, 16, 22, 12], array_fill(0, count($h) - 9, 22))];
    }
    xlsx_download('GAS-marine-cyber-safety_' . date('Y-m-d') . '.xlsx', $sheets);
}
/** Card on the sub-project page ($f = ['sub' => id, 'project' => id, 'vessel' => id]) and on the vessel page ($f = ['vessel' => id]). Nothing for those without access. */
function ism_marine_card(array $f): void {
    if (!function_exists('ism_can_marine') || !ism_can_marine()) return;
    $new = array_filter(['reg' => 'mprod', 'project' => (int)($f['project'] ?? 0), 'sub' => (int)($f['sub'] ?? 0), 'vessel' => (int)($f['vessel'] ?? 0)]);
    if (!empty($f['sub'])) { $P = array_merge(ism_marine_products(['sub' => (int)$f['sub']]), array_values(array_filter(ism_marine_products(['project' => (int)($f['project'] ?? 0)]), fn($p) => !$p['x_sub']))); } else $P = ism_marine_products(['vessel' => (int)($f['vessel'] ?? 0)]);
    echo '<div class="card" id="mcs"><div class="card-head"><h2>🚢 ' . tt('ism.m_card') . ' <span class="count">' . count($P) . '</span></h2><div class="btn-row"><a class="btn btn--ghost btn--sm" href="' . url('isms_rec', $new) . '">+ ' . tt('ism.m_new') . '</a></div></div>';
    if (!$P) echo '<p class="hint">' . tt('ism.m_card_none') . '</p>';
    else { echo '<div class="table-scroll"><table class="tbl tbl--wrap"><thead><tr><th>' . tt('ism.product') . '</th>' . (empty($f['sub']) ? '<th>' . tt('ism.project') . '</th>' : '') . '<th>' . tt('th.status') . '</th><th>' . tt('ism.m_docs') . '</th><th>' . tt('ism.m_sw') . '</th></tr></thead><tbody>';
        foreach ($P as $p) { $m = $p['_m']; echo '<tr><td><a href="' . url('isms_rec', ['id' => (int)$p['id']]) . '"><b class="mono">' . e($p['code']) . '</b> ' . e($p['title']) . '</a>' . ($p['_sn'] !== '' ? '<br><span class="hint">' . tt('eq.sn') . ' <a class="mono" href="' . url('equipment_view', ['id' => (int)$p['equipment_id']]) . '">' . e($p['_sn']) . '</a></span>' : '') . '</td>' . (empty($f['sub']) ? '<td>' . ($p['x_sub'] ? '<a href="' . url('subproject', ['id' => (int)$p['x_sub']]) . '">' . e(trim((string)$p['sub_code'] . ' ' . (string)$p['sub_name'])) . '</a>' : e((string)$p['project_name'])) . '</td>' : '') . '<td>' . ism_status_pill('mprod', (string)$p['status']) . '</td><td>' . pill($m['docs'] && $m['docs_ok'] === $m['docs'] ? 'green' : 'gold', $m['docs_ok'] . ' / ' . $m['docs']) . '</td><td>' . ($m['sw'] ? '<span class="mono">' . e($m['sw']['v']) . '</span>' : '<span class="hint">—</span>') . ($m['pending'] ? ' ' . pill('gold', '+' . $m['pending']) : '') . '</td></tr>'; }
        echo '</tbody></table></div>'; }
    echo '</div>';
}

/* ------------------------------------------------------------ R97-083 — suppliers of the supplier list and their evaluation; training kept in HR › Training */
/** The last finished evaluation of a supplier sets its rating, its state and the date of the next evaluation (12 months when critical or with access to confidential / personal information, else 24). */
function ism_eval_apply(int $supRecId): void {
    $S = ism_get($supRecId); if (!$S || !isset(ISM_SUP[$S['reg']])) return; $last = null;
    foreach (ism_children($supRecId, ISM_SUP[$S['reg']]) as $e) { if ($e['status'] !== 'done') continue; $d = ism_data($e); if (!$last || (string)($d['evaluated_on'] ?? '') >= (string)(ism_data($last)['evaluated_on'] ?? '')) $last = $e; }
    if (!$last) return; $d = ism_data($last); $sd = ism_data($S); $on = (string)($d['evaluated_on'] ?? date('Y-m-d'));
    $sd['rating'] = (int)($d['rating'] ?? 0); $sd['rating_result'] = (string)($d['eval_result'] ?? ''); $sd['last_review'] = $on;
    $months = ((int)($sd['criticality'] ?? 0) >= 4 || in_array($sd['data_access'] ?? '', ['confidential', 'personal'], true) || ($sd['critical'] ?? '') === 'yes') ? 12 : 24;
    $st = $S['status'] === 'ended' ? 'ended' : (['res_approved' => 'active', 'res_conditional' => 'conditional', 'res_rejected' => 'blocked'][$sd['rating_result']] ?? $S['status']);
    q('UPDATE ism_records SET data = ?, status = ?, review_date = ?, updated_at = NOW() WHERE id = ?', [json_encode($sd, JSON_UNESCAPED_UNICODE), $st, date('Y-m-d', strtotime($on . ' +' . $months . ' months')), $supRecId]);
    ism_event($supRecId, $st !== $S['status'] ? 'status' : 'update', $last['code'] . ' · ' . $sd['rating'] . ' % · ' . ($sd['rating_result'] ? t('ism.o_' . $sd['rating_result']) : '') . ($st !== $S['status'] ? ' · ' . t('ism.s_' . $S['status']) . ' → ' . t('ism.s_' . $st) : ''));
}
/** The suppliers of the supplier list (Procurement › Suppliers) that can be chosen. */
function ism_supplier_options(): array { try { return function_exists('sup_where') ? all('SELECT co.id, co.name, co.city, co.country, co.is_active FROM companies co WHERE ' . sup_where() . ' ORDER BY co.name') : []; } catch (Throwable $e) { return []; } }
/** Card on Procurement › Suppliers for those of the ISMS: the state of the supplier in the ISO 27001 register. */
function ism_supplier_card(int $companyId): void {
    if (function_exists('qh_has_sup') && ism_has_ext() && $companyId && ((function_exists('pr_can') && pr_can()) || qh_can())) {   // R97-087: approval of the supplier (ISO 9001) — shown to procurement, edited by QHSE
        $q = one("SELECT * FROM ism_records WHERE reg = 'qsup' AND supplier_id = ?", [$companyId]); [$st, $tone] = sup_approval($companyId);
        echo '<div class="card" id="approval"><h2>✅ ' . tt('qh.sup_card') . '</h2><p>' . pill($tone, t('qh.ap_' . $st));
        if ($q) { $d = ism_data($q); echo (isset($d['rating']) ? ' ' . pill((int)$d['rating'] >= 70 ? 'green' : ((int)$d['rating'] >= 50 ? 'gold' : 'bad'), (int)$d['rating'] . ' %') : '') . (ism_due($q) ? ' ' . pill('bad', t('ism.sup_eval_due')) : '') . (qh_can() ? ' <a href="' . url('isms_rec', ['id' => (int)$q['id']]) . '"><b class="mono">' . e($q['code']) . '</b></a>' : ' <span class="mono">' . e($q['code']) . '</span>') . '</p><p class="hint">' . (!empty($d['last_review']) ? tt('ism.f_last_review') . ': ' . e(fmt_date($d['last_review'])) . ' · ' : '') . ($q['review_date'] ? tt('ism.sup_next') . ': ' . e(fmt_date($q['review_date'])) : tt('ism.sup_never')) . '</p>'; }
        else echo '</p><p class="hint">' . tt('qh.sup_card_none') . '</p>' . (qh_can() ? '<a class="btn btn--ghost btn--sm" href="' . url('isms_rec', ['reg' => 'qsup', 'supplier' => $companyId]) . '">+ ' . tt('qh.sup_card_add') . '</a>' : '');
        echo '</div>';
    }
    if (!function_exists('ism_can') || !ism_can() || !ism_has_ext() || !$companyId) return;
    $r = one("SELECT * FROM ism_records WHERE reg = 'supplier' AND supplier_id = ?", [$companyId]);
    echo '<div class="card" id="isms"><h2>🛡 ' . tt('ism.sup_card') . '</h2>';
    if (!$r) echo '<p class="hint">' . tt('ism.sup_card_none') . '</p><a class="btn btn--ghost btn--sm" href="' . url('isms_rec', ['reg' => 'supplier', 'supplier' => $companyId]) . '">+ ' . tt('ism.sup_card_add') . '</a>';
    else { $d = ism_data($r); $why = ism_due($r); echo '<p><a href="' . url('isms_rec', ['id' => (int)$r['id']]) . '"><b class="mono">' . e($r['code']) . '</b></a> ' . ism_status_pill('supplier', (string)$r['status']) . (isset($d['rating']) ? ' ' . pill((int)$d['rating'] >= 70 ? 'green' : ((int)$d['rating'] >= 50 ? 'gold' : 'bad'), (int)$d['rating'] . ' %') : '') . ($why ? ' ' . pill('bad', t('ism.sup_eval_due')) : '') . '</p><p class="hint">' . (!empty($d['last_review']) ? tt('ism.f_last_review') . ': ' . e(fmt_date($d['last_review'])) . ' · ' : '') . ($r['review_date'] ? tt('ism.sup_next') . ': ' . e(fmt_date($r['review_date'])) : tt('ism.sup_never')) . '</p>'; }
    echo '</div>';
}
/** R97-430 — customer complaints per supplier: [supplier id => name, n (complaints), open, year (complaints received this year), fb (feedback and praise)], most complaints first. */
function ism_cpl_by_supplier(): array {
    if (!ism_suplink('qcomplaint')) return []; $out = []; $y = date('Y');
    foreach (all("SELECT r.supplier_id, r.status, r.data, r.created_at, co.name FROM ism_records r JOIN companies co ON co.id = r.supplier_id WHERE r.reg = 'qcomplaint' AND r.supplier_id IS NOT NULL") as $r) {
        $d = json_decode((string)$r['data'], true) ?: []; $k = (int)$r['supplier_id']; $out[$k] ??= ['id' => $k, 'name' => (string)$r['name'], 'n' => 0, 'open' => 0, 'year' => 0, 'fb' => 0];
        if (($d['fb_kind'] ?? 'complaint') !== 'complaint') { $out[$k]['fb']++; continue; }
        $out[$k]['n']++; if ($r['status'] !== 'closed') $out[$k]['open']++; if (substr((string)(($d['received_on'] ?? '') ?: $r['created_at']), 0, 4) === $y) $out[$k]['year']++;
    }
    usort($out, fn($a, $b) => [$b['n'], $b['open'], $a['name']] <=> [$a['n'], $a['open'], $b['name']]); return $out;
}
/** R97-430 — card on Procurement › Suppliers: the customer complaints and feedback that name this supplier. Shown to procurement and QHSE; the record opens for QHSE only. */
function ism_supplier_cpl_card(int $companyId): void {
    if (!$companyId || !ism_suplink('qcomplaint') || !((function_exists('pr_can') && pr_can()) || qh_can())) return;
    $rows = all("SELECT r.id, r.code, r.title, r.status, r.data, r.created_at, v.name AS vessel FROM ism_records r LEFT JOIN vessels v ON v.id = r.vessel_id WHERE r.reg = 'qcomplaint' AND r.supplier_id = ? ORDER BY r.id DESC LIMIT 200", [$companyId]);
    $n = 0; $open = 0; foreach ($rows as &$r) { $d = json_decode((string)$r['data'], true) ?: []; $r['k'] = in_array($d['fb_kind'] ?? '', ['complaint', 'feedback', 'praise'], true) ? $d['fb_kind'] : 'complaint'; $r['on'] = (string)(($d['received_on'] ?? '') ?: substr((string)$r['created_at'], 0, 10)); if ($r['k'] === 'complaint') { $n++; if ($r['status'] !== 'closed') $open++; } } unset($r);
    $qh = qh_can(); echo '<div class="card" id="complaints"><div class="card-head"><h2>💬 ' . tt('ism.supc_card') . ' <span class="count">' . count($rows) . '</span></h2>' . ($qh && $rows ? '<a class="btn btn--ghost btn--sm" href="' . url('qhse', ['std' => '9001', 'reg' => 'qcomplaint', 'supplier' => $companyId]) . '">' . tt('ism.supc_all') . ' →</a>' : '') . '</div>';
    if (!$rows) { echo '<p class="hint">' . tt('ism.supc_none') . '</p></div>'; return; }
    echo '<p>' . pill($open ? 'bad' : 'green', t('ism.supc_open', ['n' => $open])) . ' ' . pill('mute', t('ism.supc_total', ['n' => $n])) . '</p><div style="max-height:260px;overflow:auto;"><table class="tbl tbl--compact tbl--wrap" style="width:100%;min-width:0;"><tbody>';
    foreach ($rows as $r) echo '<tr><td style="white-space:nowrap;">' . ($qh ? '<a class="mono" href="' . url('isms_rec', ['id' => (int)$r['id']]) . '">' . e((string)$r['code']) . '</a>' : '<span class="mono">' . e((string)$r['code']) . '</span>') . '</td><td>' . e((string)$r['title']) . '<br><span class="hint">' . tt('ism.o_' . $r['k']) . ' · ' . e(fmt_date($r['on'])) . ($r['vessel'] ? ' · ⚓ ' . e((string)$r['vessel']) : '') . '</span></td><td style="text-align:right;">' . ism_status_pill('qcomplaint', (string)$r['status']) . '</td></tr>';
    echo '</tbody></table></div></div>';
}
/** HR training behind an ISO training record, with its members. */
function ism_tr(array $r): ?array { if (!ism_has_ext() || empty($r['hr_training_id']) || !function_exists('hr_tr_has') || !hr_tr_has()) return null; $t = one('SELECT * FROM hr_trainings WHERE id = ?', [(int)$r['hr_training_id']]); if (!$t) return null; $t['members'] = all('SELECT m.person_id, m.status, p.name_en FROM hr_training_members m JOIN hr_people p ON p.id = m.person_id WHERE m.training_id = ? ORDER BY p.name_en', [(int)$t['id']]); return $t; }
function ism_tr_rec(int $rid): array { $r = ism_get($rid); if (!$r || empty(ism_reg((string)$r['reg'])['hrtr']) || !ism_can_reg((string)$r['reg']) || !ism_has_ext() || !function_exists('hr_tr_has') || !hr_tr_has()) throw new RuntimeException(t('err.noaccess')); return $r; }
/** Create the training in HR › Training from the ISO record (internal, offered to everybody) and link the two. */
function ism_tr_create(int $rid): int {
    $r = ism_tr_rec($rid); if (!empty($r['hr_training_id']) && scalar('SELECT id FROM hr_trainings WHERE id = ?', [(int)$r['hr_training_id']])) return $rid; $d = ism_data($r); $u = current_user();
    q("INSERT INTO hr_trainings (kind, title, provider, trainer, date_from, date_to, description, target, status, created_by) VALUES ('internal', ?, ?, ?, ?, ?, ?, 'all', ?, ?)", [mb_substr((string)$r['title'], 0, 160), $r['reg'] === 'qtrain' ? 'Golden A/S — QHSE' : 'Golden A/S — ISO 27001', mb_substr((string)($d['trainer'] ?? ''), 0, 120) ?: null, $r['due_date'], $r['due_date'], mb_substr(trim(($r['reg'] === 'qtrain' ? 'QHSE — ' : 'ISO/IEC 27001 — ') . $r['code'] . "\n" . (string)($d['audience'] ?? '') . "\n" . (string)($d['notes'] ?? '')), 0, 8000), $r['status'] === 'done' ? 'done' : 'closed', (int)($u['id'] ?? 0) ?: null]);
    $tid = (int) db()->lastInsertId(); q('UPDATE ism_records SET hr_training_id = ? WHERE id = ?', [$tid, $rid]); ism_event($rid, 'update', 'HR › Training #' . $tid); return $rid;
}
function ism_tr_link(int $rid, int $tid): int { $r = ism_tr_rec($rid); if ($tid && !scalar('SELECT id FROM hr_trainings WHERE id = ?', [$tid])) throw new RuntimeException(t('err.notfound')); q('UPDATE ism_records SET hr_training_id = ? WHERE id = ?', [$tid ?: null, $rid]); ism_event($rid, 'update', 'HR › Training ' . ($tid ? '#' . $tid : '—')); return $rid; }
/** Attendance: the ticked people attended (written to HR › Training, so it shows in each personnel record); those un-ticked who were marked attended become absent. Returns the number who attended. */
function ism_tr_attend(int $rid, array $pids, bool $close): int {
    $r = ism_tr_rec($rid); $t = ism_tr($r); if (!$t) throw new RuntimeException(t('err.notfound')); $tid = (int)$t['id']; $me = (int)(current_user()['id'] ?? 0);
    $ok = array_map('intval', array_column(all('SELECT id FROM hr_people WHERE is_active = 1'), 'id')); $pids = array_values(array_intersect(array_unique(array_map('intval', $pids)), $ok));
    foreach ($pids as $pid) q("INSERT INTO hr_training_members (training_id, person_id, status, applied_at, decided_by, decided_at) VALUES (?, ?, 'attended', NOW(), ?, NOW()) ON DUPLICATE KEY UPDATE status = 'attended', decided_by = VALUES(decided_by), decided_at = NOW()", [$tid, $pid, $me ?: null]);
    foreach ($t['members'] as $m) if ($m['status'] === 'attended' && !in_array((int)$m['person_id'], $pids, true)) q("UPDATE hr_training_members SET status = 'absent', decided_by = ?, decided_at = NOW() WHERE training_id = ? AND person_id = ?", [$me ?: null, $tid, (int)$m['person_id']]);
    $n = (int) scalar("SELECT COUNT(*) FROM hr_training_members WHERE training_id = ? AND status = 'attended'", [$tid]); $d = ism_data($r); $d['attendees'] = $n;
    q('UPDATE ism_records SET data = ?' . ($close ? ", status = 'done'" : '') . ', updated_at = NOW() WHERE id = ?', [json_encode($d, JSON_UNESCAPED_UNICODE), $rid]); if ($close) q("UPDATE hr_trainings SET status = 'done' WHERE id = ?", [$tid]);
    ism_event($rid, $close && $r['status'] !== 'done' ? 'status' : 'update', t('ism.f_attendees') . ': ' . $n . ($close && $r['status'] !== 'done' ? ' · ' . t('ism.s_' . $r['status']) . ' → ' . t('ism.s_done') : '')); return $n;
}
/** Line on the HR training page: the ISO 27001 record it belongs to. */
function ism_tr_badge(int $hrTrainingId): string { if (!function_exists('ism_has_ext') || !ism_has_ext()) return ''; $r = one("SELECT id, code, title, reg FROM ism_records WHERE reg IN ('training','qtrain') AND hr_training_id = ?", [$hrTrainingId]); if (!$r) return ''; return '<p class="hint">🛡 ' . tt($r['reg'] === 'qtrain' ? 'ism.tr_badge_q' : 'ism.tr_badge') . ' ' . (ism_can_reg((string)$r['reg']) ? '<a href="' . url('isms_rec', ['id' => (int)$r['id']]) . '">' . e($r['code']) . '</a>' : e($r['code'])) . '</p>'; }

/* ------------------------------------------------------------ R97-086 — QHSE: calibration of measuring equipment, statistics, export */
/** The latest finished calibration of an instrument sets its last calibration, certificate, result and the date its certificate is valid until
 *  (the date on the certificate, else calibration date + the interval of the instrument); a failed one takes the instrument out of service. */
function ism_cal_apply(int $eqId): void {
    $E = ism_get($eqId); if (!$E || $E['reg'] !== 'qequip') return; $last = null;
    foreach (ism_children($eqId, 'qcal') as $c) { if (!in_array($c['status'], ['done', 'failed'], true)) continue; if (!$last || (string)(ism_data($c)['cal_date'] ?? '') >= (string)(ism_data($last)['cal_date'] ?? '')) $last = $c; }
    if (!$last) return; $d = ism_data($last); $ed = ism_data($E); $on = (string)$d['cal_date'];
    $ed['last_cal'] = $on; $ed['cert_no'] = (string)($d['cert_no'] ?? ''); $ed['cal_result'] = (string)($d['cal_result'] ?? ''); $ed['lab'] = (string)($d['lab'] ?? '');
    $until = !empty($d['valid_until']) ? (string)$d['valid_until'] : ((int)($ed['cal_interval'] ?? 0) > 0 ? date('Y-m-d', strtotime($on . ' +' . (int)$ed['cal_interval'] . ' months')) : null);
    $st = $E['status'] === 'retired' ? 'retired' : ($last['status'] === 'failed' ? 'out_of_service' : 'in_use');
    q('UPDATE ism_records SET data = ?, status = ?, review_date = ?, updated_at = NOW() WHERE id = ?', [json_encode($ed, JSON_UNESCAPED_UNICODE), $st, $last['status'] === 'failed' ? $E['review_date'] : $until, $eqId]);
    ism_event($eqId, $st !== $E['status'] ? 'status' : 'update', $last['code'] . ' · ' . $ed['cert_no'] . ' · ' . t('ism.o_' . $ed['cal_result']) . ($until && $last['status'] !== 'failed' ? ' · → ' . fmt_date($until) : '') . ($st !== $E['status'] ? ' · ' . t('ism.s_' . $E['status']) . ' → ' . t('ism.s_' . $st) : ''));
}
/** State of the calibration of an instrument: ['none'|'na'|'valid'|'soon'|'expired'|'out', tone]. */
function ism_cal_state(array $r): array {
    $d = ism_data($r); if ($r['status'] === 'retired') return ['na', 'mute']; if ($r['status'] === 'out_of_service') return ['out', 'bad']; if (($d['cal_needed'] ?? 'yes') === 'no') return ['na', 'mute'];
    if (!$r['review_date']) return ['none', 'bad']; $t = date('Y-m-d'); if ($r['review_date'] < $t) return ['expired', 'bad']; return $r['review_date'] <= date('Y-m-d', strtotime('+30 days')) ? ['soon', 'gold'] : ['valid', 'green'];
}
/** Per register of a QHSE tab: records, open, overdue; and the list of what needs attention. */
function qh_stats(string $std): array {
    $regs = qh_regs($std); $O = ['regs' => [], 'due' => []]; foreach ($regs as $k => $R) $O['regs'][$k] = ['n' => 0, 'open' => 0, 'due' => 0]; if (!$regs) return $O;
    foreach (all("SELECT * FROM ism_records WHERE reg IN ('" . implode("','", array_keys($regs)) . "') ORDER BY COALESCE(due_date, review_date), id") as $r) {
        $k = (string)$r['reg']; $O['regs'][$k]['n']++; if (!in_array($r['status'], $regs[$k]['closed'], true)) $O['regs'][$k]['open']++;
        if ($k === 'qequip') { $cs = ism_cal_state($r)[0]; $why = in_array($cs, ['expired', 'none'], true) ? 'review' : null; } else $why = ism_due($r);
        if ($why) { $O['regs'][$k]['due']++; if (count($O['due']) < 40) $O['due'][] = $r + ['_why' => $why]; }
    }
    return $O;
}
function qh_export(string $std): void {
    if (!qh_can()) throw new RuntimeException(t('err.noaccess')); require_once __DIR__ . '/xlsxw.php'; $sheets = []; $all = $std === 'all' ? ism_regs('qhse') : qh_regs($std); $sum = []; $cnt = [];
    foreach (QH_STD as $sk => $_) { $S = qh_stats($sk); foreach ($S['regs'] as $k => $x) $cnt[$k] = $x; }
    foreach ($all as $k => $R) $sum[] = [QH_STD[$R['std']], ism_reg_title($k), $R['clause'], $cnt[$k]['n'], $cnt[$k]['open'], $cnt[$k]['due']];
    $sheets[] = ['name' => 'Summary', 'first' => true, 'header' => [t('qh.std'), t('ism.register'), t('ism.clause'), t('ism.n_records'), t('ism.n_open'), t('ism.n_due')], 'rows' => $sum, 'widths' => [14, 38, 16, 12, 12, 12]];
    foreach ($all as $k => $R) {
        $h = [t('ism.code'), t('ism.title_f')]; if (!empty($R['parent'])) $h[] = t('ism.par_' . $R['parent']); if (!empty($R['links'])) { $h[] = t('ism.vessel'); $h[] = t('ism.project'); }
        array_push($h, t('th.status'), t('ism.owner'), t('ism.due_date'), t('ism.review_date')); $F = array_merge($R['f'], array_fill_keys($R['auto'] ?? [], 'text')); foreach ($F as $fk => $_) $h[] = t('ism.f_' . $fk); if (!empty($R['three'])) { $h[] = t('ism.score'); $h[] = t('ism.res_score'); } $h[] = t('ism.files'); $rows = [];
        foreach (ism_list($k) as $r) { $d = ism_data($r); $row = [$r['code'], $r['title']]; if (!empty($R['parent'])) $row[] = trim((string)$r['parent_code'] . ' ' . (string)$r['parent_title']); if (!empty($R['links'])) { $row[] = (string)$r['vessel_name']; $row[] = trim((string)$r['project_code'] . ' ' . (string)$r['project_name']); }
            array_push($row, t('ism.s_' . $r['status']), (string)$r['owner_name'], (string)$r['due_date'], (string)$r['review_date']); foreach ($F as $fk => $type) { $v = $d[$fk] ?? ''; $row[] = $fk === 'cal_result' && $v !== '' ? t('ism.o_' . $v) : ism_fval($type, $v); } if (!empty($R['three'])) { $row[] = ism_score3($d) ?: ''; $row[] = ism_score3($d, 'res_') ?: ''; } $row[] = (int)$r['n_files']; $rows[] = $row; }
        $sheets[] = ['name' => mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', ism_reg_title($k)), 0, 31), 'header' => $h, 'rows' => $rows, 'widths' => array_merge([14, 40], array_fill(0, count($h) - 2, 20))];
    }
    xlsx_download('GAS-QHSE_' . ($std === 'all' ? 'all' : $std) . '_' . date('Y-m-d') . '.xlsx', $sheets);
}

/* ------------------------------------------------------------ R97-087 — approved suppliers for procurement, Excel import, read-only library */
function qh_has_sup(): bool { return ism_has_ext(); }
/** R97-125 — a new supplier of the supplier list gets its record in "Approved suppliers" (to evaluate) and a planned initial evaluation
 *  (ISO 9001, 8.4.1) due in 14 days; the QHSE team is told. Returns the id of the evaluation, or null when nothing was needed. */
function qh_supplier_new(int $companyId): ?int {
    if (!ism_has_ext() || $companyId <= 0) return null;
    try {
        $co = one('SELECT co.id, co.name FROM companies co WHERE co.id = ? AND co.is_active = 1 AND ' . sup_where(), [$companyId]); if (!$co) return null;
        $u = current_user(); $by = mb_substr((string)($u['full_name'] ?? 'Portal'), 0, 120); $uid = (int)($u['id'] ?? 0) ?: null; $name = mb_substr((string)$co['name'], 0, 255);
        $sup = one("SELECT id, code, status FROM ism_records WHERE reg = 'qsup' AND supplier_id = ?", [$companyId]);
        if ($sup && $sup['status'] !== 'candidate') return null;                       // already evaluated once: the periodic review takes over
        if (!$sup) {
            $code = ism_next_code('qsup');
            q("INSERT INTO ism_records (reg, code, title, status, data, updated_name, created_by, created_name) VALUES ('qsup', ?, ?, 'candidate', '{}', ?, ?, ?)", [$code, $name, $by, $uid, $by]);
            $sid = (int) db()->lastInsertId(); q('UPDATE ism_records SET supplier_id = ? WHERE id = ?', [$companyId, $sid]); ism_event($sid, 'create', $code . ' — ' . t('qh.sup_auto'));
        } else $sid = (int)$sup['id'];
        if (scalar("SELECT COUNT(*) FROM ism_records WHERE reg = 'qsupeval' AND parent_id = ? AND status = 'planned'", [$sid])) return null;
        $ecode = ism_next_code('qsupeval', $sid); $due = date('Y-m-d', strtotime('+14 days'));
        q("INSERT INTO ism_records (reg, code, title, status, due_date, data, updated_name, created_by, created_name) VALUES ('qsupeval', ?, ?, 'planned', ?, ?, ?, ?, ?)", [$ecode, mb_substr(t('qh.sup_eval_title', ['n' => $name]), 0, 255), $due, json_encode(['eval_kind' => 'initial'], JSON_UNESCAPED_UNICODE), $by, $uid, $by]);
        $eid = (int) db()->lastInsertId(); q('UPDATE ism_records SET parent_id = ? WHERE id = ?', [$sid, $eid]); ism_event($eid, 'create', $ecode . ' — ' . t('qh.sup_auto'));
        if (function_exists('nf_push')) { $to = qh_notify_uids(); if ($to) nf_push($to, 'ism:due', 'qh:supnew:' . $companyId, t('qh.nf_sup_new', ['n' => mb_substr($name, 0, 80), 'c' => $ecode]), t('qh.nf_sup_new_body', ['d' => fmt_date($due)]), url('isms_rec', ['id' => $eid]), $uid, $uid ? $by : null); }
        return $eid;
    } catch (Throwable $e) { error_log('qh_supplier_new: ' . $e->getMessage()); return null; }
}
/** Who is told about QHSE work: the QHSE team, and the people whose role or discipline gives them QHSE. */
function qh_notify_uids(): array {
    $to = qh_team(); $A = qh_access();
    try { if ($A['roles'] || $A['disc']) { $w = []; if ($A['roles']) $w[] = 'staff_role_id IN (' . implode(',', array_map('intval', $A['roles'])) . ')'; if ($A['disc']) $w[] = 'discipline_id IN (' . implode(',', array_map('intval', $A['disc'])) . ')';
        $to = array_merge($to, array_map('intval', array_column(all("SELECT id FROM customer_users WHERE is_active = 1 AND role <> 'customer' AND (" . implode(' OR ', $w) . ') LIMIT 40'), 'id'))); } } catch (Throwable $e) {}
    $to = array_values(array_unique(array_filter($to)));
    if (!$to) { try { $to = array_map('intval', array_column(all("SELECT id FROM customer_users WHERE is_active = 1 AND role = 'admin' LIMIT 5"), 'id')); } catch (Throwable $e) {} }   // nobody named for QHSE yet: the administrators
    return $to;
}
/** Daily: suppliers that entered the list by another way (import, ERP, accounting) since this function exists. Older suppliers are not touched. */
function qh_supplier_sweep(): int {
    if (!ism_has_ext()) return 0; $from = (string) cp_setting('qh_supeval_from', '');
    if ($from === '') { cp_setting_set('qh_supeval_from', gmdate('Y-m-d H:i:s')); return 0; }
    $n = 0; try { foreach (all('SELECT co.id FROM companies co WHERE co.is_active = 1 AND ' . sup_where() . " AND co.created_at >= ? AND NOT EXISTS (SELECT 1 FROM ism_records r WHERE r.reg = 'qsup' AND r.supplier_id = co.id) ORDER BY co.id LIMIT 25", [$from]) as $c) if (qh_supplier_new((int)$c['id'])) $n++; } catch (Throwable $e) {}
    return $n;
}
/** Approval of a supplier of the supplier list (ISO 9001 8.4): ['approved'|'conditional'|'blocked'|'candidate'|'ended'|'none', tone]. */
function sup_approval(int $companyId): array {
    static $M = null; if ($M === null) { $M = []; try { if (function_exists('ism_has_ext') && ism_has_ext()) foreach (all("SELECT supplier_id, status FROM ism_records WHERE reg = 'qsup' AND supplier_id IS NOT NULL") as $r) $M[(int)$r['supplier_id']] = (string)$r['status']; } catch (Throwable $e) {} }
    $s = $M[$companyId] ?? ''; return ['active' => ['approved', 'green'], 'conditional' => ['conditional', 'gold'], 'blocked' => ['blocked', 'bad'], 'candidate' => ['candidate', 'gold'], 'ended' => ['ended', 'mute']][$s] ?? ['none', 'mute'];
}
/** Purchase orders only to approved suppliers? (Settings › Procurement) */
function sup_po_strict(): bool { return (string) cp_setting('po_approved_only', '0') === '1'; }
/** May a purchase order go to this supplier? A supplier that is Not approved never; with the rule switched on only an approved one (or approved with conditions). */
function sup_po_check(int $companyId): void {
    [$st] = sup_approval($companyId); if ($st === 'blocked') throw new RuntimeException(t('qh.e_po_blocked'));
    if (sup_po_strict() && !in_array($st, ['approved', 'conditional'], true)) throw new RuntimeException(t('qh.e_po_not_approved'));
}
/** The approved supplier list as a workbook — for procurement and for the auditor. */
function qh_asl_export(): void {
    if (!((function_exists('pr_can') && pr_can()) || qh_can())) throw new RuntimeException(t('err.noaccess')); require_once __DIR__ . '/xlsxw.php'; $rows = [];
    foreach (ism_list('qsup') as $r) { $d = ism_data($r); $rows[] = [$r['code'], (string)($r['supplier_name'] ?: $r['title']), !empty($d['sup_category']) ? t('ism.o_' . $d['sup_category']) : '', (string)($d['supplies'] ?? ''), t('ism.s_' . $r['status']), isset($d['rating']) ? (int)$d['rating'] : '', (string)($d['last_review'] ?? ''), (string)$r['review_date'], !empty($d['critical']) ? t('ism.o_' . $d['critical']) : '']; }
    xlsx_download('GAS-approved-suppliers_' . date('Y-m-d') . '.xlsx', [['name' => 'Approved suppliers', 'first' => true, 'header' => [t('ism.code'), t('ism.supplier'), t('ism.f_sup_category'), t('ism.f_supplies'), t('th.status'), t('ism.f_rating') . ' %', t('ism.f_last_review'), t('ism.sup_next'), t('ism.f_critical')], 'rows' => $rows, 'widths' => [10, 40, 20, 34, 24, 10, 14, 14, 10]]]);
}

/** Columns of the import of a register: [key, label, type]. Core columns first, then the fields; for instruments the last calibration too. */
function ism_import_cols(string $reg): array {
    $R = ism_reg($reg); $C = [['code', t('ism.code'), 'text'], ['title', t('ism.title_f'), 'text'], ['status', t('th.status'), 'status'], ['owner', t('ism.owner'), 'owner']];
    if (!empty($R['ref'])) $C[] = ['ref', t('ism.ref'), 'text']; if (!empty($R['due'])) $C[] = ['due_date', t('ism.due_date'), 'date']; if (!empty($R['review']) && $reg !== 'qequip') $C[] = ['review_date', t('ism.review_date'), 'date'];
    foreach ($R['f'] as $k => $type) $C[] = ['d:' . $k, t('ism.f_' . $k), $type];
    if ($reg === 'qequip') foreach ([['c:cal_date', t('ism.f_last_cal'), 'date'], ['c:cert_no', t('ism.f_cert_no'), 'text'], ['c:lab', t('ism.f_lab'), 'text'], ['c:valid_until', t('ism.f_valid_until'), 'date']] as $x) $C[] = $x;
    return $C;
}
function ism_importable(string $reg): bool { $R = ism_reg($reg); return $R && empty($R['parent']) && $reg !== 'qsup' && ism_can_reg($reg); }   // R97-090: the Statement of Applicability too — its rows fill the 93 controls instead of adding records
/** The number of an Annex A control as written in the register: 'A.5.1', 'a 5.1' and '5.1' all become 'A 5.1'. */
function ism_soa_code(string $c): string { return preg_match('/^\s*(?:A)?[\s.]*([5-8])\s*\.\s*(\d{1,2})\s*$/i', $c, $m) ? 'A ' . $m[1] . '.' . (int)$m[2] : trim($c); }   // R97-089: the ISO 27001 supplier register can be imported (the link to the supplier list is chosen afterwards)
function ism_template(string $reg): void {
    if (!ism_importable($reg)) throw new RuntimeException(t('err.noaccess')); require_once __DIR__ . '/xlsxw.php'; $R = ism_reg($reg); $C = ism_import_cols($reg); $lists = [[t('th.status'), implode(' · ', array_map(fn($s) => t('ism.s_' . $s), array_keys($R['st'])))]];
    foreach ($R['f'] as $k => $type) { if (str_starts_with($type, 'sel:') || str_starts_with($type, 'msel:')) $lists[] = [t('ism.f_' . $k), implode(' · ', array_map(fn($o) => t('ism.o_' . $o), ism_opts($type))) . (str_starts_with($type, 'msel:') ? ' — ' . t('ism.imp_msel') : '')]; elseif (str_starts_with($type, 'rec:')) $lists[] = [t('ism.f_' . $k), t('ism.imp_rec')]; elseif ($type === 'time') $lists[] = [t('ism.f_' . $k), 'hh:mm']; elseif ($type === 'score') $lists[] = [t('ism.f_' . $k), '1 – 5']; }
    foreach ([t('ism.imp_n1'), t('ism.imp_n2'), t('ism.imp_n3'), t('ism.imp_n4')] as $n) $lists[] = ['', $n]; if ($reg === 'qequip') $lists[] = ['', t('ism.imp_n_eq')]; if ($reg === 'soa') $lists[] = ['', t('ism.imp_n_soa')];
    $rows = []; if ($reg === 'soa') { $un = []; foreach (ism_users() as $x) $un[(int)$x['id']] = (string)$x['full_name'];   // the template of the Statement of Applicability is the list of the controls as it stands
        foreach (all("SELECT * FROM ism_records WHERE reg = 'soa' ORDER BY sort, id") as $r) { $d = ism_data($r); $row = []; foreach ($C as [$k]) $row[] = match (true) { $k === 'code' => $r['code'], $k === 'title' => $r['title'], $k === 'status' => t('ism.s_' . $r['status']), $k === 'owner' => $un[(int)$r['owner_user_id']] ?? '', $k === 'due_date' => (string)$r['due_date'], $k === 'review_date' => (string)$r['review_date'], str_starts_with($k, 'd:') => (string)($d[substr($k, 2)] ?? ''), default => '' }; $rows[] = $row; } }
    xlsx_download('GAS-import-' . $reg . '.xlsx', [['name' => 'Records', 'first' => true, 'header' => array_column($C, 1), 'rows' => $rows, 'widths' => array_map(fn($c) => in_array($c[0], ['title'], true) ? 40 : 20, $C)], ['name' => 'Lists and rules', 'header' => [t('ism.imp_col'), t('ism.imp_vals')], 'rows' => $lists, 'widths' => [34, 110]]]);
}
/** Import records of one register from the template. Returns [imported, skipped, errors]. A code already in the register is skipped — nothing is overwritten. */
function ism_import(string $reg, array $file): array {
    if (!ism_importable($reg)) throw new RuntimeException(t('err.noaccess')); if (($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '') || strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION)) !== 'xlsx' || (int)$file['size'] > 8 * 1048576) throw new RuntimeException(t('ism.imp_e_file'));
    require_once __DIR__ . '/xlsx.php'; $rows = xlsx_rows($file['tmp_name']); if (count($rows) < 2) throw new RuntimeException(t('ism.imp_e_file')); $R = ism_reg($reg); $C = ism_import_cols($reg);
    $norm = fn($s) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string)$s))); $head = array_map($norm, $rows[0]); $col = [];   // rows come keyed by column — empty cells are simply absent
    foreach ($C as $i => [$k, $lab]) { $p = array_search($norm($lab), $head, true); $col[$k] = $p !== false ? $p : (count($head) === count($C) ? $i : null); }
    if ($col['title'] === null) throw new RuntimeException(t('ism.imp_e_head'));
    $users = []; foreach (ism_users() as $x) $users[$norm($x['full_name'])] = (int)$x['id']; $stMap = []; foreach ($R['st'] as $s => $_) { $stMap[$norm(t('ism.s_' . $s))] = $s; $stMap[$s] = $s; }
    $date = function ($v) { $v = trim((string)$v); if ($v === '') return ''; if (preg_match('/^\d{4}-\d{2}-\d{2}/', $v)) return substr($v, 0, 10); if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})$#', $v, $m)) return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]); if (is_numeric($v) && function_exists('xlsx_date')) return (string)(xlsx_date($v) ?? ''); return ''; };
    $n = 0; $skip = 0; $errs = []; $keep = $_POST;
    foreach (array_slice($rows, 1, 2000) as $ri => $row) {
        $get = fn($k) => isset($col[$k]) && $col[$k] !== null ? trim((string)($row[$col[$k]] ?? '')) : ''; $title = $get('title'); if ($title === '') continue;
        $code = $get('code');
        if ($reg === 'soa') {   // R97-090: a row fills its control (found by number); a control somebody already worked on is left as it is
            $o = one("SELECT * FROM ism_records WHERE reg = 'soa' AND code = ?", [ism_soa_code($code)]); if (!$o) { $skip++; if (count($errs) < 8) $errs[] = t('ism.imp_row', ['n' => $ri + 2]) . ': ' . t('ism.imp_e_soa', ['c' => $code]); continue; }
            $od = ism_data($o); $st = $stMap[$norm($get('status'))] ?? ''; $ju = $get('d:justification'); $hw = $get('d:how');
            if ($o['status'] !== 'planned' || trim((string)($od['justification'] ?? '')) !== '' || trim((string)($od['how'] ?? '')) !== '' || ($st === '' && $ju === '' && $hw === '') || ($st === 'planned' && $ju === '' && $hw === '')) { $skip++; continue; }
            try { $_POST = ['reg' => 'soa', 'id' => (int)$o['id'], 'title' => $o['title'], 'code' => $o['code'], 'ref' => (string)$o['ref'], 'status' => $st ?: 'planned', 'owner_user_id' => ($users[$norm($get('owner'))] ?? 0) ?: (int)$o['owner_user_id'], 'due_date' => $date($get('due_date')) ?: (string)$o['due_date'], 'review_date' => $date($get('review_date')) ?: (string)$o['review_date'], 'd' => array_filter(['justification' => $ju, 'how' => $hw], fn($v) => $v !== '')]; ism_save_from_post(); $n++; }
            catch (Throwable $e) { $skip++; if (count($errs) < 8) $errs[] = t('ism.imp_row', ['n' => $ri + 2]) . ': ' . $e->getMessage(); }
            continue;
        }
        if ($code !== '' && scalar('SELECT COUNT(*) FROM ism_records WHERE reg = ? AND code = ?', [$reg, $code])) { $skip++; continue; }
        if (scalar('SELECT COUNT(*) FROM ism_records WHERE reg = ? AND LOWER(title) = LOWER(?)', [$reg, $title])) { $skip++; continue; }   // the same title is already in the register — the file was probably imported before
        $P = ['reg' => $reg, 'title' => $title, 'code' => $code, 'status' => $stMap[$norm($get('status'))] ?? array_key_first($R['st']), 'owner_user_id' => $users[$norm($get('owner'))] ?? 0, 'ref' => $get('ref'), 'due_date' => $date($get('due_date')), 'review_date' => $date($get('review_date')), 'd' => []];
        foreach ($R['f'] as $k => $type) { $v = $get('d:' . $k); if ($v === '') continue;
            if (str_starts_with($type, 'sel:')) { $hit = ''; foreach (ism_opts($type) as $o) if ($norm(t('ism.o_' . $o)) === $norm($v) || $o === $norm($v)) { $hit = $o; break; } $v = $hit; }
            elseif (str_starts_with($type, 'msel:')) { $hit = []; foreach (preg_split('/\s*[;,]\s*/', $v) as $one) foreach (ism_opts($type) as $o) if ($norm(t('ism.o_' . $o)) === $norm($one) || $o === $norm($one)) { $hit[] = $o; break; } $v = implode(',', $hit); }   // R97-346
            elseif (str_starts_with($type, 'rec:')) { $c0 = strtoupper(trim(explode(' ', trim($v))[0])); $v = (string)((int) scalar('SELECT id FROM ism_records WHERE reg = ? AND UPPER(code) = ? LIMIT 1', [substr($type, 4), $c0]) ?: ''); }
            elseif ($type === 'time') { $v = preg_match('/^(\d{1,2})[:.](\d{2})/', $v, $m_) ? sprintf('%02d:%02d', $m_[1], $m_[2]) : ''; }
            elseif ($type === 'date') $v = $date($v); elseif ($type === 'num' || $type === 'score') $v = str_replace(',', '.', $v);
            if ($v !== '') $P['d'][$k] = $v; }
        try { $_POST = $P; $id = ism_save_from_post(); $n++;
            if ($reg === 'qequip' && ($cd = $date($get('c:cal_date'))) !== '' && $get('c:cert_no') !== '') { $_POST = ['reg' => 'qcal', 'parent_id' => $id, 'title' => '', 'code' => '', 'status' => 'done', 'd' => array_filter(['cal_date' => $cd, 'cert_no' => $get('c:cert_no'), 'lab' => $get('c:lab'), 'valid_until' => $date($get('c:valid_until')), 'cal_result' => 'cal_pass', 'notes' => t('ism.imp_cal_note')])]; ism_save_from_post(); }
        } catch (Throwable $e) { $skip++; if (count($errs) < 8) $errs[] = t('ism.imp_row', ['n' => $ri + 2]) . ': ' . $e->getMessage(); }
    }
    $_POST = $keep; return [$n, $skip, $errs];
}

/** Read-only library for all staff: the approved documents of the QHSE systems with their files. */
function qh_library(array $f = []): array {
    if (!is_staff() || !ism_has_ext()) return []; $rows = [];
    foreach (all("SELECT r.* FROM ism_records r WHERE r.reg = 'qdoc' AND r.status = 'approved' ORDER BY r.code") as $r) { $d = ism_data($r);
        if (!empty($f['std']) && !in_array($d['std'] ?? 'all_std', [$f['std'], 'all_std', ''], true)) continue; if (!empty($f['type']) && ($d['doc_type'] ?? '') !== $f['type']) continue;
        if (!empty($f['q']) && mb_stripos($r['code'] . ' ' . $r['title'] . ' ' . ($d['summary'] ?? '') . ' ' . $r['ref'], (string)$f['q']) === false) continue; $rows[] = $r + ['_d' => $d]; }
    if ($rows) { $by = []; foreach (all('SELECT id, record_id, original_name, size_bytes, note, created_at FROM ism_files WHERE record_id IN (' . implode(',', array_map(fn($r) => (int)$r['id'], $rows)) . ') ORDER BY id DESC') as $x) $by[(int)$x['record_id']][] = $x; foreach ($rows as &$r) $r['_files'] = $by[(int)$r['id']] ?? []; unset($r); }
    return $rows;
}
/** A file of an approved QHSE document, for any member of staff. */
function qh_library_send(int $fid): void {
    $f = is_staff() ? one("SELECT f.* FROM ism_files f JOIN ism_records r ON r.id = f.record_id WHERE f.id = ? AND r.reg = 'qdoc' AND r.status = 'approved'", [$fid]) : null; if (!$f) { http_response_code(403); exit; } $p = ism_dir() . '/' . $f['stored_name']; if (!is_file($p)) { http_response_code(404); exit; }
    header('Content-Type: application/octet-stream'); header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', (string)$f['original_name']) . '"'); header('Content-Length: ' . filesize($p)); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store'); readfile($p); exit;
}

/* ------------------------------------------------------------ R97-089 — the company's own ISMS documents take the place of the generic entries */
/** Once: the five documents issued by the IT department (ISMS Manual and the four Tier-1 documents, version 1.0, in force 01/08/2026) replace the generic
 *  entries of the pre-filled list — number, title in English and Greek, version, approval and next review. Only entries nobody has worked on are touched
 *  (still Draft, no file); the files themselves are attached in the portal — they are confidential and are not part of the program. */
function ism_docs_align(): int {
    if (!ism_has() || cp_setting('ism_docs_gas1', '') === '1') return 0; $n = 0;
    $D = [['Scope of the ISMS', 'ISMS-TIER1-002', 'ISMS Scope Statement — Δήλωση Πεδίου Εφαρμογής ΣΔΑΠ', '4.3', 'Defines the boundaries of the ISMS: the organisational units, sites, systems and services that are in scope, what is excluded and why. Basis of the Statement of Applicability.'],
          ['Information security policy', 'ISMS-TIER1-001', 'Information Security Policy — Πολιτική Ασφάλειας Πληροφοριών', '5.2 · A 5.1', 'The commitment of top management to information security and the framework for the objectives. The highest document of the ISMS; all policies, procedures and registers derive from it.'],
          ['Roles, responsibilities and authorities', 'ISMS-TIER1-003', 'Information Security Roles & Responsibilities — Ρόλοι & Αρμοδιότητες Ασφάλειας Πληροφοριών', '5.3 · A 5.2', 'Roles, responsibilities and authorities for information security, segregation of duties and the compensating controls where full segregation is not possible.'],
          ['Risk assessment and risk treatment methodology', 'ISMS-TIER1-004', 'Risk Assessment & Treatment Methodology — Μεθοδολογία Εκτίμησης & Αντιμετώπισης Κινδύνου', '6.1.2 · 6.1.3 · 8.2 · 8.3', 'How risks are identified, analysed, evaluated and treated: likelihood and impact scales, the risk matrix (Low, Medium, High, Critical), acceptance criteria, treatment options, residual risk, frequency.']];
    $data = fn(string $sum) => json_encode(['version' => '1.0', 'approved_by' => 'CEO', 'approved_on' => '2026-08-01', 'summary' => $sum], JSON_UNESCAPED_UNICODE);
    foreach ($D as [$old, $code, $title, $ref, $sum]) {
        if (scalar("SELECT COUNT(*) FROM ism_records WHERE reg = 'doc' AND code = ?", [$code])) continue;
        $r = one("SELECT r.id FROM ism_records r WHERE r.reg = 'doc' AND r.title = ? AND r.status = 'draft' AND r.updated_at IS NULL AND NOT EXISTS (SELECT 1 FROM ism_files f WHERE f.record_id = r.id) LIMIT 1", [$old]);
        if ($r) { q("UPDATE ism_records SET code = ?, title = ?, ref = ?, status = 'approved', review_date = '2027-08-01', data = ?, updated_at = NOW(), updated_name = 'ISMS documents v1.0' WHERE id = ?", [$code, $title, $ref, $data($sum), (int)$r['id']]); $id = (int)$r['id']; }
        else { q("INSERT INTO ism_records (reg, code, title, status, ref, sort, review_date, data, created_name) VALUES ('doc', ?, ?, 'approved', ?, 0, '2027-08-01', ?, 'ISMS documents v1.0')", [$code, $title, $ref, $data($sum)]); $id = (int) db()->lastInsertId(); }
        q("INSERT INTO ism_events (record_id, event, user_name, note) VALUES (?, 'update', 'ISMS documents v1.0', ?)", [$id, $code . ' · v1.0 · 01/08/2026']); $n++;
    }
    if (!scalar("SELECT COUNT(*) FROM ism_records WHERE reg = 'doc' AND code = 'ISMS-MAN-001'")) { q("INSERT INTO ism_records (reg, code, title, status, ref, sort, review_date, data, created_name) VALUES ('doc', 'ISMS-MAN-001', 'ISMS Manual — Εγχειρίδιο ΣΔΑΠ', 'approved', '4 – 10', 0, '2027-08-01', ?, 'ISMS documents v1.0')", [$data('How the company meets clauses 4 to 10 of ISO/IEC 27001:2022: context and scope, leadership, planning, support, operation, performance evaluation and improvement. The top document of the ISMS.')]); q("INSERT INTO ism_events (record_id, event, user_name, note) VALUES (?, 'create', 'ISMS documents v1.0', 'ISMS-MAN-001 · v1.0 · 01/08/2026')", [(int) db()->lastInsertId()]); $n++; }
    cp_setting_set('ism_docs_gas1', '1'); return $n;
}

/* ------------------------------------------------------------ R97-093 — marine cyber safety speaks of equipment: a record is a serial number of the Equipment register */
function ism_has_eq(): bool { static $h = null; if ($h === null) { try { $h = ism_has_links() && function_exists('eq_has') && eq_has() && (bool) scalar("SHOW COLUMNS FROM ism_records LIKE 'equipment_id'"); } catch (Throwable $e) { $h = false; } } return $h; }
/** Store the serial number chosen on the form (once per serial); the vessel of the equipment is taken when the record has none. True when it changed. */
function ism_eq_apply(int $id, int $was): bool {
    if (!ism_has_eq() || !array_key_exists('equipment_id', $_POST)) return false; $eq = (int)$_POST['equipment_id'] ?: null; $e = null;
    if ($eq) { $e = one('SELECT id, vessel_id FROM equipment WHERE id = ?', [$eq]); if (!$e) $eq = null; elseif (scalar("SELECT COUNT(*) FROM ism_records WHERE reg = 'mprod' AND equipment_id = ? AND id <> ?", [$eq, $id])) throw new RuntimeException(t('ism.e_eq_twice')); }
    q('UPDATE ism_records SET equipment_id = ?' . ($e && $e['vessel_id'] ? ', vessel_id = COALESCE(vessel_id, ' . (int)$e['vessel_id'] . ')' : '') . ' WHERE id = ?', [$eq, $id]);
    return (int)$eq !== $was;
}
/** The cyber safety record of a serial number, with its documents and software, or null. */
function ism_eq_of(int $eqId): ?array { if (!ism_has_eq() || !$eqId) return null; $id = (int) scalar("SELECT id FROM ism_records WHERE reg = 'mprod' AND equipment_id = ? LIMIT 1", [$eqId]); if (!$id) return null; foreach (ism_marine_products() as $p) if ((int)$p['id'] === $id) return $p; return null; }
/** Serial numbers to choose on the form: what we produced or sold, not yet in cyber safety, plus the one of the record. */
function ism_eq_options(int $cur = 0): array {
    if (!ism_has_eq()) return [];
    return all("SELECT e.id, e.serial_no, e.maker, e.family, e.model, v.name AS vessel FROM equipment e LEFT JOIN vessels v ON v.id = e.vessel_id
                WHERE e.id = ? OR (e.retired = 0 AND (e.sold_by_us = 1 OR EXISTS (SELECT 1 FROM production_units u WHERE u.equipment_id = e.id)) AND NOT EXISTS (SELECT 1 FROM ism_records r WHERE r.reg = 'mprod' AND r.equipment_id = e.id)) ORDER BY e.id = ? DESC, e.id DESC LIMIT 400", [$cur, $cur]);
}
/** Equipment we produced (a production order) that has no cyber safety record yet — shown on the overview. */
function ism_eq_unlinked(int $limit = 40): array {
    if (!ism_has_eq() || !function_exists('pd_cyber_has') || !pd_cyber_has()) return [];   // R97-095: only orders marked for the cyber safety approval
    return all("SELECT e.id, e.serial_no, e.maker, e.family, e.model, e.kind, v.name AS vessel, e.vessel_id, o.po_no, o.id AS order_id FROM equipment e JOIN production_units u ON u.equipment_id = e.id JOIN production_orders o ON o.id = u.order_id LEFT JOIN vessels v ON v.id = e.vessel_id
                WHERE e.retired = 0 AND o.status <> 'cancelled' AND o.cyber_e27 = 1 AND NOT EXISTS (SELECT 1 FROM ism_records r WHERE r.reg = 'mprod' AND r.equipment_id = e.id) GROUP BY e.id ORDER BY e.id DESC LIMIT " . max(1, min(200, $limit)));
}
/** Take a serial number into marine cyber safety: a record with its ten UR E27 documents, linked to the vessel and — when it came from production — to the project and sub-project of its order. */
function ism_eq_add(int $eqId): int {
    if (!ism_has_eq() || !ism_can_marine()) throw new RuntimeException(t('err.noaccess'));
    $e = one('SELECT * FROM equipment WHERE id = ?', [$eqId]); if (!$e) throw new RuntimeException(t('err.notfound'));
    if ($x = scalar("SELECT id FROM ism_records WHERE reg = 'mprod' AND equipment_id = ? LIMIT 1", [$eqId])) return (int)$x;
    $o = function_exists('pd_has') && pd_has() ? one('SELECT o.project_id, o.subproject_id, o.title FROM production_units u JOIN production_orders o ON o.id = u.order_id WHERE u.equipment_id = ? ORDER BY o.id DESC LIMIT 1', [$eqId]) : null;
    $mm = trim((string)$e['maker'] . ' ' . (string)($e['model'] ?: $e['family'])); $title = mb_substr(($o['title'] ?? '') ?: ($mm ?: (string)$e['serial_no']), 0, 255);
    $keep = $_POST; $_POST = ['reg' => 'mprod', 'title' => $title, 'status' => 'preparing', 'vessel_id' => (int)$e['vessel_id'], 'project_id' => (int)($o['project_id'] ?? 0), 'subproject_id' => (int)($o['subproject_id'] ?? 0), 'equipment_id' => $eqId,
        'd' => ['maker_model' => $mm, 'system' => (string)($e['family'] ?: (function_exists('eq_kinds') ? (eq_kinds()[$e['kind']] ?? '') : ''))]];
    try { $id = ism_save_from_post(); } finally { $_POST = $keep; }
    return $id;
}
/** The card on the page of a serial number. */
function ism_eq_card(array $e): void {
    if (!function_exists('ism_can_marine') || !ism_can_marine() || !ism_has_eq()) return; $p = ism_eq_of((int)$e['id']);
    echo '<div class="card" id="mcs"><div class="card-head"><h2>🚢 ' . tt('ism.m_card') . '</h2>';
    if (!$p) { echo '<form method="post" action="' . url('equipment_view', ['id' => (int)$e['id']]) . '" class="inline" data-lock>' . csrf_field() . '<input type="hidden" name="action" value="ism_eq_add"><input type="hidden" name="equipment_id" value="' . (int)$e['id'] . '"><button class="btn btn--ghost btn--sm" type="submit">+ ' . tt('ism.eq_add') . '</button></form></div><p class="hint">' . tt('ism.eq_card_none') . '</p></div>'; return; }
    $m = $p['_m']; $d = ism_data($p);
    echo '<a class="btn btn--ghost btn--sm" href="' . url('isms_rec', ['id' => (int)$p['id']]) . '">' . e($p['code']) . ' ›</a></div><table class="kv"><tbody>'
       . '<tr><th>' . tt('th.status') . '</th><td>' . ism_status_pill('mprod', (string)$p['status']) . (!empty($d['class_society']) ? ' · ' . tt('ism.o_' . $d['class_society']) : '') . (!empty($d['cbs_cat']) ? ' · ' . tt('ism.o_' . $d['cbs_cat']) : '') . '</td></tr>'
       . '<tr><th>' . tt('ism.m_docs') . '</th><td><a href="' . url('mcs', ['reg' => 'mdoc', 'parent' => (int)$p['id']]) . '">' . pill($m['docs'] && $m['docs_ok'] === $m['docs'] ? 'green' : ($m['docs_ok'] ? 'gold' : 'bad'), $m['docs_ok'] . ' / ' . $m['docs']) . '</a></td></tr>'
       . '<tr><th>' . tt('ism.m_sw') . '</th><td>' . ($m['sw'] ? '<a class="mono" href="' . url('isms_rec', ['id' => $m['sw']['id']]) . '">' . e($m['sw']['v']) . '</a> <span class="hint">' . tt('ism.s_' . $m['sw']['status']) . '</span>' : '<span class="hint">—</span>') . ($m['pending'] ? ' ' . pill('gold', t('ism.m_pending_n', ['n' => $m['pending']])) : '') . '</td></tr>'
       . (!empty($d['cert_no']) ? '<tr><th>' . tt('ism.f_cert_no') . '</th><td>' . e((string)$d['cert_no']) . (!empty($d['cert_valid']) ? ' · ' . e(fmt_date((string)$d['cert_valid'])) : '') . '</td></tr>' : '') . '</tbody></table></div>';
}
