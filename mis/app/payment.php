<?php
/**
 * mis/app/payment.php
 * ชำระเงินออนไลน์: QR พร้อมเพย์ตามยอด + แนบสลิป + ฝ่ายการเงินตรวจสอบ + ออกใบเสร็จอัตโนมัติ
 *  - ผู้สมัคร/ผู้ซื้อบริการ (kind=cust) สมัครเองที่หน้า /student/?p=signup แล้วแอดมินอนุมัติ เข้าระบบหน้าเดียวกับนักเรียน (เห็นเฉพาะการเงิน/สัญญา)
 *  - ยอดที่ต้องชำระ (kind=bill, r2=c<ผู้สมัคร>) กำหนดเอง หรือสร้างจากหนังสือสัญญา (งานสารบรรณ)
 *  - สลิป (kind=slip, r2=c<ผู้สมัคร> | s<นักเรียน>) ไฟล์อยู่ที่ datas/private/slip/ (เปิดตรงจากเว็บไม่ได้ ต้องผ่านสิทธิ์)
 *  - นักเรียนชำระค่าบำรุงการศึกษา: อนุมัติสลิปแล้วบันทึกการชำระ (kind=pay) ของภาคเรียนนั้นให้อัตโนมัติ
 * ตั้งค่าพร้อมเพย์/ชื่อผู้รับเงิน: เมนู "ตั้งค่าพร้อมเพย์ / ชื่อผู้รับเงิน" (หน้าเดียวกับบัญชีรับชำระเงินของระบบนักเรียน)
 */
defined('MIS') or exit;

/** ประเภทพร้อมเพย์ => [ชื่อ, จำนวนหลัก] */
const PP_TYPES = ['phone' => ['เบอร์โทรศัพท์มือถือ', 10], 'citizen' => ['เลขประจำตัวประชาชน', 13], 'tax' => ['เลขประจำตัวผู้เสียภาษี (นิติบุคคล/หน่วยงาน)', 13], 'ewallet' => ['เลข e-Wallet ID', 15]];
const BILL_STATUS = ['unpaid' => 'รอชำระ', 'pending' => 'รอตรวจสอบสลิป', 'paid' => 'ชำระแล้ว', 'cancel' => 'ยกเลิก', 'void' => 'ยกเลิก (ยืนยันทั้งสองฝ่าย)'];
const SLIP_STATUS = ['pending' => 'รอตรวจสอบ', 'approved' => 'อนุมัติแล้ว', 'rejected' => 'ไม่ผ่านการตรวจสอบ'];
const CUST_STATUS = ['pending' => 'รออนุมัติ', 'active' => 'ใช้งานได้', 'rejected' => 'ไม่อนุมัติ', 'suspended' => 'ระงับการใช้งาน'];
const SLIP_MAX = 4 * 1024 * 1024;

/* ================================================================ ตั้งค่า / QR */

function pay_cfg(): array
{
    return st_bank_cfg() + ['pp_type' => '', 'pp_name' => '', 'rc_fmt' => '{n}/{y}'];
}

/** ชื่อผู้รับเงินที่ผู้โอนต้องเห็นในแอปธนาคาร */
function pay_payee(): string
{
    $c = pay_cfg();
    return trim((string) ($c['pp_name'] ?: $c['acc_name'])) ?: (string) cfg('school_name', 'โรงเรียนดรุณราษฎร์วิทยา');
}

/** กล่องเตือนตรวจสอบชื่อผู้รับเงิน (ตัวหนาสีแดง) */
function pay_warn_html(): string
{
    return '<div class="ppwarn" style="border:2px solid #e00;background:#fff5f5;color:#d00000;font-weight:bold;padding:12px 14px;border-radius:6px;margin:12px 0;line-height:1.6;text-align:center">'
        .'!!! ก่อนกดยืนยันการโอน โปรดตรวจสอบชื่อผู้รับเงินปลายทางในแอปธนาคารให้ตรงกับ<br><span style="font-size:1.25em">“'.h(pay_payee()).'”</span><br>ถ้าชื่อไม่ตรง ห้ามโอน และติดต่อฝ่ายการเงินของโรงเรียน !!!</div>';
}

/** QR พร้อมเพย์ตามยอดเงิน (ใช้ /mis/scripts/qrcode.js) หรือรูป QR ที่อัปโหลด */
function pay_qr_html(float $amount, string $id = 'ppqr'): string
{
    $c = pay_cfg();
    if ($c['promptpay'] !== '') {
        return '<div id="'.h($id).'" class="ppqr" data-p="'.h(promptpay_payload($c['promptpay'], $amount)).'" style="width:220px;height:220px;margin:0 auto;background:#fff"></div>'
            .'<div style="text-align:center;font-size:14px;margin-top:4px">สแกนจ่ายผ่าน <b>PromptPay</b> ยอด <b>'.money($amount).'</b> บาท</div>'
            .'<script src="/mis/scripts/qrcode.js"></script><script>(function f(n){var e=document.getElementById('.json_encode($id).');if(!e)return;if(!window.qrcode){if((n||0)<100)setTimeout(function(){f((n||0)+1);},50);return;}'
            .'var q=qrcode(0,"M");q.addData(e.getAttribute("data-p"));q.make();e.innerHTML=q.createSvgTag({cellSize:4,margin:2,scalable:true});})();</script>';
    }
    if ($c['qr'] !== '') {
        return '<div style="text-align:center"><img src="/datas/mis/'.h($c['qr']).'" alt="QR ชำระเงิน" style="width:220px;height:220px;object-fit:contain"><div style="font-size:14px">ยอดที่ต้องโอน <b>'.money($amount).'</b> บาท</div></div>';
    }
    return '<div class="mut" style="text-align:center">ยังไม่ได้ตั้งค่าพร้อมเพย์ — ติดต่อฝ่ายการเงินของโรงเรียน</div>';
}

/** ตรวจหมายเลขพร้อมเพย์ตามประเภท: '' = ถูกต้อง */
function pay_check_pp(string $type, string $num): string
{
    if ($num === '') {
        return '';
    }
    $len = PP_TYPES[$type][1] ?? 0;
    if ($len && strlen($num) !== $len) {
        return 'หมายเลขพร้อมเพย์ประเภท "'.PP_TYPES[$type][0].'" ต้องมี '.$len.' หลัก (ใส่มา '.strlen($num).' หลัก)';
    }
    if ($type === 'phone' && $num[0] !== '0') {
        return 'เบอร์โทรศัพท์ต้องขึ้นต้นด้วย 0';
    }
    return '';
}

/* ================================================================ ผู้สมัคร / ผู้ซื้อบริการ */

function cust_login_key(string $u): string
{
    $u = trim(mb_strtolower($u));
    return str_contains($u, '@') ? $u : preg_replace('/\D/', '', $u);
}

function cust_all(): array
{
    $o = [];
    foreach (md_rows('cust') as $r) {
        $d = json_decode((string) $r['value'], true) ?: [];
        $d['id'] = (string) $r['r1'];
        $o[$d['id']] = $d;
    }
    uasort($o, fn($a, $b) => strcmp((string) ($b['created'] ?? ''), (string) ($a['created'] ?? '')));
    return $o;
}

function cust_get(string $id): ?array
{
    if ($id === '') {
        return null;
    }
    $r = md_rows('cust', $id)[0] ?? null;
    if (!$r) {
        return null;
    }
    $d = json_decode((string) $r['value'], true) ?: [];
    $d['id'] = $id;
    return $d;
}

function cust_put(string $id, array $d): void
{
    unset($d['id']);
    md_set('cust', $id, '', '', json_encode($d, JSON_UNESCAPED_UNICODE));
}

/** ชื่อที่แสดง: หน่วยงาน (ชื่อผู้ติดต่อ) */
function cust_label(array $c): string
{
    $org = trim((string) ($c['org'] ?? ''));
    $n = trim((string) ($c['name'] ?? ''));
    return $org !== '' ? $org.($n !== '' ? ' ('.$n.')' : '') : $n;
}

/** อีเมล/เบอร์โทรซ้ำกับบัญชีอื่น (ไม่นับที่ไม่อนุมัติ) */
function cust_taken(string $email, string $phone, string $except = ''): bool
{
    foreach (cust_all() as $id => $c) {
        if ((string) $id === $except || ($c['status'] ?? '') === 'rejected') {
            continue;
        }
        if (($email !== '' && ($c['email'] ?? '') === $email) || ($phone !== '' && ($c['phone'] ?? '') === $phone)) {
            return true;
        }
    }
    return false;
}

/** [บัญชี|null, ข้อความผิดพลาด] */
function cust_check_login(string $user, string $pass): array
{
    $k = cust_login_key($user);
    if ($k === '' || $pass === '') {
        return [null, ''];
    }
    foreach (cust_all() as $c) {
        if ($k !== ($c['email'] ?? '') && $k !== ($c['phone'] ?? '')) {
            continue;
        }
        if (!password_verify($pass, (string) ($c['pw'] ?? ''))) {
            return [null, ''];
        }
        return match ($c['status'] ?? '') {
            'active' => [$c, ''],
            'pending' => [null, 'บัญชีผู้สมัครอยู่ระหว่างรอการอนุมัติจากโรงเรียน'],
            'suspended' => [null, 'บัญชีนี้ถูกระงับการใช้งาน กรุณาติดต่อโรงเรียน'],
            default => [null, 'บัญชีนี้ไม่ได้รับการอนุมัติ กรุณาติดต่อโรงเรียน'],
        };
    }
    return [null, ''];
}

const CUST_COOKIE = 'mis_cust';

/** คีย์ session ในฐานข้อมูล (r1 ยาวได้ 40 ตัว) */
function cust_sess_key(string $tok): string
{
    return substr(hash('sha256', $tok), 0, 40);
}
const CUST_TTL = 8 * 3600;

function cust_login(string $cid): void
{
    $tok = bin2hex(random_bytes(24));
    md_set('cust_sess', cust_sess_key($tok), '', '', json_encode(['cid' => $cid, 'exp' => time() + CUST_TTL]));
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    setcookie(CUST_COOKIE, $tok, ['expires' => time() + CUST_TTL, 'path' => '/student/', 'secure' => $https, 'httponly' => true, 'samesite' => $https ? 'Strict' : 'Lax']);
    // ลบ session ที่หมดอายุ
    foreach (md_rows('cust_sess') as $r) {
        $d = json_decode((string) $r['value'], true) ?: [];
        if ((int) ($d['exp'] ?? 0) < time()) {
            md_set('cust_sess', $r['r1'], '', '', null);
        }
    }
}

/** บัญชีผู้สมัครที่เข้าระบบอยู่ (ใช้งานได้เท่านั้น) */
function cust_session(): ?array
{
    static $c = false;
    if ($c !== false) {
        return $c;
    }
    $tok = (string) ($_COOKIE[CUST_COOKIE] ?? '');
    if (!preg_match('/^[0-9a-f]{48}$/', $tok)) {
        return $c = null;
    }
    $s = json_decode((string) md_get('cust_sess', cust_sess_key($tok)), true) ?: [];
    if ((int) ($s['exp'] ?? 0) < time()) {
        return $c = null;
    }
    $u = cust_get((string) ($s['cid'] ?? ''));
    return $c = ($u && ($u['status'] ?? '') === 'active') ? $u : null;
}

function cust_logout(): void
{
    $tok = (string) ($_COOKIE[CUST_COOKIE] ?? '');
    if (preg_match('/^[0-9a-f]{48}$/', $tok)) {
        md_set('cust_sess', cust_sess_key($tok), '', '', null);
    }
    setcookie(CUST_COOKIE, '', ['expires' => time() - 3600, 'path' => '/student/']);
}

/* ================================================================ ยอดที่ต้องชำระ */

function bill_all(?string $cid = null): array
{
    $o = [];
    foreach (md_rows('bill', null, $cid === null ? null : 'c'.$cid) as $r) {
        $d = json_decode((string) $r['value'], true) ?: [];
        $d['id'] = (string) $r['r1'];
        $o[$d['id']] = $d;
    }
    uasort($o, fn($a, $b) => [(string) ($a['due'] ?? ''), $a['id']] <=> [(string) ($b['due'] ?? ''), $b['id']]);
    return $o;
}

function bill_get(string $id): ?array
{
    $r = $id !== '' ? (md_rows('bill', $id)[0] ?? null) : null;
    if (!$r) {
        return null;
    }
    $d = json_decode((string) $r['value'], true) ?: [];
    $d['id'] = $id;
    return $d;
}

function bill_put(string $id, array $d): void
{
    unset($d['id']);
    md_set('bill', $id, 'c'.($d['cid'] ?? ''), '', json_encode($d, JSON_UNESCAPED_UNICODE));
}

function new_id(): string
{
    return (string) round(microtime(true) * 1000).random_int(10, 99);
}

/** วันครบกำหนดถัดไปอีก $m เดือน: วันเดียวกันของเดือน ถ้าเดือนนั้นไม่มีวันนั้น (เช่น 30 ก.พ.) ใช้วันสุดท้ายของเดือน */
function bill_due_add(string $ymd, int $m): string
{
    $t = strtotime($ymd);
    $f = mktime(0, 0, 0, (int) date('n', $t) + $m, 1, (int) date('Y', $t));
    return date('Y-m-', $f).str_pad((string) min((int) date('j', $t), (int) date('t', $f)), 2, '0', STR_PAD_LEFT);
}

/** ปรับเลขงวดในชื่อรายการของยอดที่ยังไม่ชำระ และในใบแจ้งหนี้ที่ออกไว้แล้ว คืน true เมื่อมีการเปลี่ยน */
function bill_set_period(array $b, int $no): bool
{
    $old = (string) ($b['title'] ?? '');
    $new = preg_match('/งวดที่\s*\d+/u', $old) ? (string) preg_replace('/งวดที่\s*\d+/u', 'งวดที่ '.$no, $old, 1) : trim($old).' งวดที่ '.$no;
    if ($new === $old) {
        return false;
    }
    $b['title'] = $new;
    bill_put((string) $b['id'], $b);
    $iv = (string) ($b['invoice'] ?? '');
    if ($iv !== '' && function_exists('sb_doc') && ($doc = sb_doc($iv))) {
        $doc['title'] = str_replace($old, $new, (string) ($doc['title'] ?? ''));
        if (isset($doc['q_items'][0][0])) {
            $doc['q_items'][0][0] = str_replace($old, $new, (string) $doc['q_items'][0][0]);
        }
        unset($doc['id'], $doc['_id']);
        md_set('sb_doc', $iv, (string) ($doc['by'] ?? ''), '', json_encode($doc, JSON_UNESCAPED_UNICODE));
    }
    return true;
}

/** สร้างยอดชำระตามงวดของหนังสือสัญญา (ซ้ำได้: งวดที่สร้างแล้วไม่สร้างใหม่ แค่ปรับเลขงวดของยอดที่ยังไม่ชำระ) คืนจำนวนงวดที่สร้าง/ปรับ */
function bill_from_contract(string $docId, array $d): int
{
    $cid = (string) ($d['ct_cust'] ?? '');
    $amt = round((float) ($d['ct_amount'] ?? 0), 2);
    if ($cid === '' || $amt <= 0 || !cust_get($cid)) {
        return 0;
    }
    $plan = (string) ($d['ct_plan'] ?? 'once');
    $n = $plan === 'once' ? 1 : max(1, min(120, (int) ($d['ct_periods'] ?? 1)));
    $start = (string) ($d['ct_start'] ?? '') ?: date('Y-m-d');
    $from = max(0, (int) ($d['ct_from'] ?? 0)); // สัญญานี้เริ่มที่งวดที่เท่าไร (0 = ไม่ระบุ = งวดที่ 1)
    $made = 0;
    for ($k = 0; $k < $n; $k++) {
        $id = 'ct'.$docId.'-'.($k + 1);
        $no = ($from ?: 1) + $k;
        if ($b = bill_get($id)) {
            if ($from && ($b['status'] ?? '') === 'unpaid') {
                $made += bill_set_period($b, $no) ? 1 : 0;
            }
            continue;
        }
        $due = $plan === 'once' ? $start : bill_due_add($start, $plan === 'year' ? $k * 12 : $k);
        $t = strtotime($due);
        $period = $plan === 'month' ? 'งวดที่ '.$no.' (เดือน'.TH_MONTHS[(int) date('n', $t)].' '.((int) date('Y', $t) + 543).')'
            : ($plan === 'year' ? 'งวดที่ '.$no.' (ปี '.((int) date('Y', $t) + 543).')' : ($from ? 'งวดที่ '.$no : ''));
        bill_put($id, ['cid' => $cid, 'title' => trim('ค่า'.preg_replace('/^สัญญา/u', '', (string) ($d['title'] ?? 'ตามสัญญา')).' '.$period), 'amount' => $amt, 'due' => $due,
            'contract' => $docId, 'status' => 'unpaid', 'created' => date('Y-m-d H:i:s'), 'by' => (int) (me()['id'] ?? 0)]);
        $made++;
    }
    return $made;
}

/* ---------------------------------------------------------------- ลบ / ยกเลิกยอดชำระ
 * ลบได้เฉพาะยอดที่ยังไม่ชำระ (รอชำระ/ยกเลิก) — ยอดที่ชำระแล้วยกเลิกได้เมื่อทั้งสองฝ่ายยืนยัน:
 * ฝ่ายหนึ่งขอยกเลิก (bill.void = {by: school|cust, at, reason}) อีกฝ่ายกดยืนยัน → status void (ใบเสร็จขึ้นตรา "ยกเลิก") */

function bill_deletable(array $b): bool
{
    return in_array($b['status'] ?? '', ['unpaid', 'cancel'], true);
}

/** ขอ / ยืนยัน / ปฏิเสธ / ถอน การยกเลิกยอดที่ชำระแล้ว $side = school|cust คืนข้อความผิดพลาด ('' = สำเร็จ) */
function bill_void_action(string $id, string $side, string $act, string $reason = ''): string
{
    $b = bill_get($id);
    if (!$b || ($b['status'] ?? '') !== 'paid') {
        return 'ยกเลิกได้เฉพาะรายการที่ชำระแล้ว';
    }
    $req = (array) ($b['void'] ?? []);
    $log = (array) ($b['void_log'] ?? []);
    $now = date('Y-m-d H:i:s');
    $who = $side === 'school' ? (int) (me()['id'] ?? 0) : 0;
    switch ($act) {
        case 'request':
            $reason = mb_substr(trim($reason), 0, 500);
            if ($reason === '') {
                return 'กรุณาระบุเหตุผลที่ขอยกเลิก';
            }
            if ($req) {
                return 'มีคำขอยกเลิกรายการนี้อยู่แล้ว';
            }
            $b['void'] = ['by' => $side, 'at' => $now, 'reason' => $reason, 'who' => $who];
            $log[] = [$now, $side, 'request', $reason];
            break;
        case 'confirm':
            if (!$req || ($req['by'] ?? '') === $side) {
                return 'ต้องให้อีกฝ่ายเป็นผู้ยืนยันการยกเลิก';
            }
            $b['status'] = 'void';
            $b['void']['ok_by'] = $side;
            $b['void']['ok_at'] = $now;
            $b['void']['ok_who'] = $who;
            $log[] = [$now, $side, 'confirm', ''];
            if (($b['slip'] ?? '') !== '' && ($sl = slip_get((string) $b['slip']))) {
                $sl['voided'] = $now;
                slip_put($sl['id'], $sl);
            }
            break;
        case 'reject':
        case 'withdraw':
            if (!$req || (($req['by'] ?? '') === $side) !== ($act === 'withdraw')) {
                return $act === 'withdraw' ? 'ถอนได้เฉพาะคำขอของตนเอง' : 'ไม่มีคำขอจากอีกฝ่าย';
            }
            unset($b['void']);
            $log[] = [$now, $side, $act, mb_substr(trim($reason), 0, 500)];
            break;
        default:
            return 'คำสั่งไม่ถูกต้อง';
    }
    $b['void_log'] = array_slice($log, -20);
    bill_put($id, $b);
    return '';
}

/** สร้างยอดชำระจากใบแจ้งหนี้ (ยอดเดียว) — มีแล้วและยังไม่ชำระ: ปรับรายการ/ยอด/กำหนดชำระตามใบแจ้งหนี้ คืน 1 = สร้าง/ปรับ, 0 = ไม่ได้ทำ */
function bill_from_invoice(string $docId, array $d): int
{
    if (($d['inv_bill'] ?? '') !== '') {
        return 0; // ใบแจ้งหนี้ที่สร้างจากยอดชำระอยู่แล้ว ไม่สร้างยอดซ้ำ
    }
    $cid = (string) ($d['inv_cust'] ?? '');
    $amt = function_exists('sb_quote_calc') ? sb_quote_calc($d)['total'] : 0;
    if ($cid === '' || $amt <= 0 || !cust_get($cid)) {
        return 0;
    }
    $id = 'iv'.$docId;
    $old = bill_get($id);
    if ($old && ($old['status'] ?? '') !== 'unpaid') {
        return 0; // ชำระ/รอตรวจสลิปแล้ว ไม่แก้ยอด
    }
    $title = trim('ใบแจ้งหนี้'.(($d['no'] ?? '') !== '' ? ' เลขที่ '.$d['no'] : '').(($d['title'] ?? '') !== '' ? ' '.$d['title'] : ''));
    bill_put($id, ['cid' => $cid, 'title' => $title, 'amount' => $amt, 'due' => (string) ($d['inv_due'] ?? ''), 'contract' => '', 'invoice' => $docId, 'status' => 'unpaid',
        'created' => (string) ($old['created'] ?? date('Y-m-d H:i:s')), 'by' => (int) (me()['id'] ?? 0)]);
    return 1;
}

/* ================================================================ ลงนามสัญญาออนไลน์ (ผู้สมัคร/ผู้ซื้อบริการ)
 * md ct_sign r1=docId: {status: signed|edit|cancel, at, ip, ua, file, hash, note, cust, log:[[at, status, note]]}
 * ลายเซ็น: datas/private/ctsig/{hex}.png (ลงนามแต่ละครั้ง) และ datas/private/csig/{hex}.png (ลายเซ็นประจำตัวผู้สมัคร: cust.sig)
 * hash = เนื้อหาสัญญาตอนลงนาม — แอดมินแก้สัญญาหลังลงนาม = ลายเซ็นไม่ใช้กับฉบับใหม่ ต้องลงนามใหม่ */

const CT_SIGN_STATE = ['none' => 'รอผู้สมัครลงนาม', 'signed' => 'ลงนามแล้ว', 'stale' => 'แก้ไขหลังลงนาม — รอลงนามใหม่', 'edit' => 'ผู้สมัครขอแก้ไขสัญญา', 'cancel' => 'ผู้สมัครขอยกเลิกสัญญา', 'revised' => 'แก้ไขตามคำขอแล้ว — รอลงนาม'];

function ct_hash(array $d): string
{
    unset($d['_id'], $d['ct_ws1'], $d['ct_ws2']); // ผู้ลงนามเป็นพยานผ่านระบบ ไม่นับเป็นเนื้อหาสัญญา (เปลี่ยนแล้วลายเซ็นคู่สัญญาไม่ต้องลงใหม่)
    ksort($d);
    return substr(hash('sha256', json_encode($d, JSON_UNESCAPED_UNICODE)), 0, 40);
}

function ct_sign_get(string $docId): ?array
{
    $d = json_decode((string) md_get('ct_sign', $docId), true);
    return is_array($d) ? $d : null;
}

function ct_sign_put(string $docId, ?array $d): void
{
    md_set('ct_sign', $docId, '', '', $d === null ? null : json_encode($d, JSON_UNESCAPED_UNICODE));
}

/** สถานะการลงนามของสัญญา [state, record] */
function ct_sign_state(string $docId, array $doc): array
{
    $r = ct_sign_get($docId);
    if (!$r) {
        return ['none', null];
    }
    $same = ($r['hash'] ?? '') === ct_hash($doc);
    return match ($r['status'] ?? '') {
        'signed' => [$same ? 'signed' : 'stale', $r],
        'edit', 'cancel' => [$same ? $r['status'] : 'revised', $r],
        default => ['none', $r],
    };
}

/** ป้ายสถานะ (หน้าแอดมิน) */
function ct_sign_badge(string $state, ?array $r): string
{
    $col = ['none' => '#B9770E', 'signed' => '#1E8449', 'stale' => '#C0392B', 'edit' => '#C0392B', 'cancel' => '#7B241C', 'revised' => '#1F618D'][$state] ?? '#555';
    $tip = ($r['note'] ?? '') !== '' && in_array($state, ['edit', 'cancel', 'revised'], true) ? ' title="'.h((string) $r['note']).'"' : '';
    return '<span style="display:inline-block;padding:0 7px;border-radius:9px;background:'.$col.';color:#fff;font-size:11px;white-space:nowrap"'.$tip.'>'.h(CT_SIGN_STATE[$state] ?? $state).'</span>'
        .($state === 'signed' ? ' <span class="gray_12" style="font-size:11px">'.h(substr((string) ($r['at'] ?? ''), 0, 16)).'</span>' : '');
}

/** บันทึกลายเซ็นจาก data URL (PNG จาก canvas) คืน [ชื่อไฟล์, ข้อผิดพลาด] */
function sig_store_dataurl(string $url, string $sub): array
{
    if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', trim($url), $m)) {
        return ['', 'กรุณาวาดลายเซ็น'];
    }
    $bin = base64_decode($m[1], true);
    $info = $bin !== false && strlen($bin) <= 600 * 1024 ? @getimagesizefromstring($bin) : false;
    if (!$info || ($info[2] ?? 0) !== IMAGETYPE_PNG || $info[0] < 20 || $info[1] < 10 || $info[0] > 3000 || $info[1] > 2000) {
        return ['', 'ลายเซ็นไม่ถูกต้อง กรุณาวาดใหม่'];
    }
    return sig_write($bin, 'png', $sub);
}

/** บันทึกลายเซ็นจากไฟล์ที่อัปโหลด (PNG/JPG ไม่เกิน 2 MB) */
function sig_store_upload(?array $f, string $sub): array
{
    if (!$f || (int) ($f['error'] ?? 4) !== 0 || (int) ($f['size'] ?? 0) <= 0 || (int) $f['size'] > 2 * 1024 * 1024) {
        return ['', 'กรุณาเลือกไฟล์รูปลายเซ็น PNG/JPG ไม่เกิน 2 MB'];
    }
    $info = @getimagesize($f['tmp_name']);
    $ext = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg'][$info[2] ?? 0] ?? '';
    if ($ext === '') {
        return ['', 'ไฟล์ลายเซ็นต้องเป็นรูป PNG หรือ JPG'];
    }
    return sig_write((string) file_get_contents($f['tmp_name']), $ext, $sub);
}

function sig_write(string $bin, string $ext, string $sub): array
{
    $dir = ROOT_PATH.'datas/private/'.$sub;
    is_dir($dir) || mkdir($dir, 0777, true);
    $name = bin2hex(random_bytes(12)).'.'.$ext;
    return file_put_contents($dir.'/'.$name, $bin) ? [$name, ''] : ['', 'บันทึกลายเซ็นไม่สำเร็จ กรุณาลองใหม่'];
}

/** ลายเซ็นเป็น data URI (ไม่เปิดไฟล์ส่วนตัวเป็นลิงก์) */
function sig_data_uri(string $sub, string $name): string
{
    if (!preg_match('/^[0-9a-f]{24}\.(png|jpg)$/', $name) || !is_file($f = ROOT_PATH.'datas/private/'.$sub.'/'.$name)) {
        return '';
    }
    return 'data:image/'.(str_ends_with($name, '.png') ? 'png' : 'jpeg').';base64,'.base64_encode((string) file_get_contents($f));
}

/** ลายเซ็นฝ่ายที่สองที่ใช้ได้กับสัญญาฉบับปัจจุบัน ['src', 'at'] หรือ null */
function ct_party_sig(string $docId, array $doc): ?array
{
    if ($docId === '' || ($doc['ct_cust'] ?? '') === '') {
        return null;
    }
    [$st, $r] = ct_sign_state($docId, $doc);
    if ($st !== 'signed' || ($src = sig_data_uri('ctsig', (string) ($r['file'] ?? ''))) === '') {
        return null;
    }
    return ['src' => $src, 'at' => (string) ($r['at'] ?? '')];
}

/* ---------------------------------------------------------------- พยานลงนามผ่านระบบ
 * หนังสือสัญญา: ct_ws1 / ct_ws2 = "p:<id บุคลากร>" (ลงนามในระบบสารสนเทศ) หรือ "c:<id ผู้สมัคร>" (บุคคลภายนอกที่ลงทะเบียน ลงนามในหน้าผู้สมัคร)
 * md ct_wsig r1=เลขหนังสือ r2=ลำดับพยาน(1|2) = {who, file, at, hash, ip, ua} — ใช้ได้เมื่อพยานคนเดิมและสัญญาไม่ถูกแก้ไขหลังลงนาม */

/** ชื่อพยานจากรหัส p:/c: */
function ct_wit_name(string $who): string
{
    if (preg_match('/^p:(\d+)$/', $who, $m)) {
        return (string) (personnel_options()[(int) $m[1]] ?? '');
    }
    if (preg_match('/^c:(.+)$/', $who, $m) && function_exists('cust_get') && ($c = cust_get($m[1]))) {
        return (string) ($c['name'] ?? '');
    }
    return '';
}

/** ลายเซ็นพยานลำดับ $n ที่ใช้ได้กับสัญญาฉบับปัจจุบัน ['src','at'] หรือ null */
function ct_wit_sig(string $docId, array $doc, int $n): ?array
{
    $who = (string) ($doc['ct_ws'.$n] ?? '');
    if ($docId === '' || $who === '') {
        return null;
    }
    $r = json_decode((string) md_get('ct_wsig', $docId, (string) $n), true);
    if (!is_array($r) || ($r['who'] ?? '') !== $who || ($r['hash'] ?? '') !== ct_hash($doc) || ($src = sig_data_uri('ctsig', (string) ($r['file'] ?? ''))) === '') {
        return null;
    }
    return ['src' => $src, 'at' => (string) ($r['at'] ?? '')];
}

/** บันทึกการลงนามของพยาน */
function ct_wit_put(string $docId, array $doc, int $n, string $file): void
{
    md_set('ct_wsig', $docId, (string) $n, '', json_encode(['who' => (string) $doc['ct_ws'.$n], 'file' => $file, 'at' => date('Y-m-d H:i:s'), 'hash' => ct_hash($doc),
        'ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''), 'ua' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 160)], JSON_UNESCAPED_UNICODE));
}

/** สัญญาที่ $who เป็นพยาน [docId => ['doc' => สัญญา, 'slots' => [ลำดับ => ลงนามแล้ว?]]] */
function ct_wit_docs(string $who): array
{
    $o = [];
    if ($who === '') {
        return $o;
    }
    foreach (md_rows('sb_doc') as $r) {
        $d = json_decode((string) $r['value'], true) ?: [];
        if (($d['type'] ?? '') !== 'contract') {
            continue;
        }
        foreach ([1, 2] as $n) {
            if ((string) ($d['ct_ws'.$n] ?? '') === $who) {
                $o[(string) $r['r1']]['doc'] = $d;
                $o[(string) $r['r1']]['slots'][$n] = ct_wit_sig((string) $r['r1'], $d, $n) !== null;
            }
        }
    }
    return $o;
}

/** จำนวนสัญญาที่ยังรอ $who ลงนามเป็นพยาน */
function ct_wit_pending(string $who): int
{
    $n = 0;
    foreach (ct_wit_docs($who) as $x) {
        $n += in_array(false, $x['slots'], true) ? 1 : 0;
    }
    return $n;
}

/** แผ่นวาดลายเซ็น (เมาส์/นิ้ว/ปากกา) — ส่งเป็น PNG (ตัดขอบว่าง) ในช่อง hidden $field ตอนกดส่งฟอร์ม */
function sig_pad(string $field, string $id = 'sigpad'): string
{
    return '<div class="sigw"><canvas id="'.h($id).'" class="sigc"></canvas><div class="sigbar"><span class="mut" style="font-size:13px">เซ็นชื่อในกรอบด้วยนิ้ว ปากกา หรือเมาส์</span>'
        .'<button type="button" class="btn sm lt" data-clear="'.h($id).'"><i class="fa fa-eraser"></i> ล้าง</button></div><input type="hidden" name="'.h($field).'" data-pad="'.h($id).'"></div>'
        .'<script>(function(){var c=document.getElementById('.json_encode($id).');if(!c||c._ok)return;c._ok=1;var x=c.getContext("2d"),dr=false,used=false,lx=0,ly=0;'
        .'function fit(){var r=c.getBoundingClientRect(),d=window.devicePixelRatio||1,img=used?c.toDataURL():null;c.width=r.width*d;c.height=r.height*d;x.setTransform(d,0,0,d,0,0);x.lineWidth=2.4;x.lineCap="round";x.lineJoin="round";x.strokeStyle="#0B2E8A";'
        .'if(img){var i=new Image();i.onload=function(){x.drawImage(i,0,0,r.width,r.height);};i.src=img;}}fit();window.addEventListener("resize",fit);'
        .'function pt(e){var r=c.getBoundingClientRect();return [e.clientX-r.left,e.clientY-r.top];}'
        .'c.addEventListener("pointerdown",function(e){dr=true;used=true;c.setPointerCapture(e.pointerId);var p=pt(e);lx=p[0];ly=p[1];x.beginPath();x.arc(lx,ly,1.1,0,7);x.fillStyle="#0B2E8A";x.fill();e.preventDefault();});'
        .'c.addEventListener("pointermove",function(e){if(!dr)return;var p=pt(e);x.beginPath();x.moveTo(lx,ly);x.lineTo(p[0],p[1]);x.stroke();lx=p[0];ly=p[1];e.preventDefault();});'
        .'["pointerup","pointercancel","pointerleave"].forEach(function(t){c.addEventListener(t,function(){dr=false;});});'
        .'document.querySelector("[data-clear=\""+c.id+"\"]").addEventListener("click",function(){x.clearRect(0,0,c.width,c.height);used=false;});'
        .'c.exportPng=function(){if(!used)return "";var w=c.width,h=c.height,d=x.getImageData(0,0,w,h).data,a=w,b=h,e=-1,f=-1;for(var yy=0;yy<h;yy++)for(var xx=0;xx<w;xx++){if(d[(yy*w+xx)*4+3]>8){if(xx<a)a=xx;if(xx>e)e=xx;if(yy<b)b=yy;if(yy>f)f=yy;}}'
        .'if(e<0)return "";var m=6;a=Math.max(0,a-m);b=Math.max(0,b-m);e=Math.min(w-1,e+m);f=Math.min(h-1,f+m);var o=document.createElement("canvas");o.width=e-a+1;o.height=f-b+1;o.getContext("2d").drawImage(c,a,b,o.width,o.height,0,0,o.width,o.height);'
        .'if(o.width>1400){var s=1400/o.width,o2=document.createElement("canvas");o2.width=1400;o2.height=Math.round(o.height*s);o2.getContext("2d").drawImage(o,0,0,o2.width,o2.height);o=o2;}return o.toDataURL("image/png");};'
        .'var fm=c.closest("form");if(fm)fm.addEventListener("submit",function(){var h=fm.querySelector("[data-pad=\""+c.id+"\"]");if(h)h.value=c.exportPng();});})();</script>';
}

/* ================================================================ อีเมล (SMTP) + ใบแจ้งหนี้อัตโนมัติ + แจ้งเตือนผู้สมัคร
 * ทำงานเมื่อผู้ให้บริการกดปุ่มที่หน้า "ยอดที่ต้องชำระ" เท่านั้น (ไม่ส่ง/ไม่สร้างเอง)
 * md cfg/mail_smtp = {host, port, secure, user, pass, from, from_name}
 * md cust_note r1=ผู้สมัคร r2=id = {at, title, msg, bill, doc, read} */

const AUTO_DOC_NOTE = 'เอกสารฉบับนี้ออกโดยระบบอัตโนมัติ ขออภัยหากมีข้อผิดพลาด';

function mail_cfg(): array
{
    return (json_decode((string) md_get('cfg', 'mail_smtp'), true) ?: []) + ['host' => '', 'port' => '587', 'secure' => 'tls', 'user' => '', 'pass' => '', 'from' => '', 'from_name' => (string) cfg('school_name', 'โรงเรียนดรุณราษฎร์วิทยา')];
}

/** ส่งอีเมล HTML คืน '' = สำเร็จ หรือข้อความผิดพลาด — $files = [[ชื่อไฟล์, เนื้อไฟล์ PDF], ...] แนบไปด้วย
 *  $bcc = ผู้รับแบบสำเนาลับ (ส่งถึงหลายคนในฉบับเดียว ผู้รับไม่เห็นอีเมลกันและกัน) — ใช้คู่กับ $to = อีเมลผู้ส่งเอง */
function mail_send(string $to, string $subject, string $html, array $files = [], array $bcc = []): string
{
    $c = mail_cfg();
    if ($c['host'] === '' || $c['from'] === '') {
        return 'ยังไม่ได้ตั้งค่าอีเมลส่งเอกสาร (รับชำระเงิน › ตั้งค่าอีเมลส่งเอกสาร)';
    }
    if ($to === '' && $bcc) {
        $to = $c['from'];
    }
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return 'อีเมลผู้รับไม่ถูกต้อง';
    }
    include_once VENDOR_DIR.'PHPMailer/class.phpmailer.php';
    include_once VENDOR_DIR.'PHPMailer/class.smtp.php';
    try {
        $m = new \PHPMailer(true);
        $m->isSMTP();
        $m->CharSet = 'utf-8';
        $m->Host = $c['host'];
        $m->Port = (int) $c['port'] ?: 587;
        $m->SMTPSecure = in_array($c['secure'], ['tls', 'ssl'], true) ? $c['secure'] : '';
        $m->SMTPAutoTLS = $c['secure'] !== 'none';
        $m->SMTPAuth = $c['user'] !== '';
        $m->Username = $c['user'];
        $m->Password = $c['pass'];
        $m->Timeout = 20;
        $m->setFrom($c['from'], $c['from_name']);
        $m->addAddress($to);
        foreach ($bcc as $x) {
            if (filter_var($x, FILTER_VALIDATE_EMAIL)) {
                $m->addBCC($x);
            }
        }
        $m->isHTML(true);
        $m->Subject = $subject;
        $m->Body = $html;
        $m->AltBody = trim(html_entity_decode(strip_tags(preg_replace('#<(br|/p|/tr|/div|/h\d)[^>]*>#i', "\n", $html)), ENT_QUOTES, 'UTF-8'));
        foreach ($files as [$fname, $bytes]) {
            if ((string) $bytes !== '') {
                $m->addStringAttachment((string) $bytes, (string) $fname, 'base64', 'application/pdf');
            }
        }
        $m->send();
        return '';
    } catch (\Throwable $e) {
        return 'ส่งอีเมลไม่สำเร็จ: '.trim(strip_tags($e->getMessage()));
    }
}

/* ---------------------------------------------------------------- ผู้ลงนามในเอกสารที่ระบบออกอัตโนมัติ (ใบแจ้งหนี้) — เลือกในหน้าต่างก่อนสร้างเอกสาร */

/** ผู้ลงนาม: บุคลากรที่เลือก (ตำแหน่งตามข้อมูลบุคลากร) ไม่งั้น = ผู้ลงนามเริ่มต้นของงานสารบรรณ */
function auto_sign(int $pick = 0): array
{
    $sb = sb_cfg();
    if ($pick > 0 && isset(personnel_options()[$pick])) {
        $pos = '';
        foreach (personnel_rows() as $p) {
            if ((int) $p['id'] === $pick) {
                $pos = (string) cat('position', $p['position'] ?? '', '');
            }
        }
        return ['sign_name' => (string) personnel_options()[$pick], 'sign_pos' => $pos !== '' ? $pos : (string) $sb['sign_pos'], 'sign_pid' => $pick, 'sign_hide' => ''];
    }
    $name = (string) $sb['sign_name'];
    return ['sign_name' => $name, 'sign_pos' => (string) $sb['sign_pos'], 'sign_pid' => person_id_by_name($name), 'sign_hide' => ''];
}

/** ช่องเลือกผู้ลงนาม (บุคลากร พร้อมบอกว่ามีลายเซ็นหรือยัง) */
function sign_pick(string $name, int $sel, string $first, string $attr = ''): string
{
    $o = $first !== '' ? '<option value="0">'.h($first).'</option>' : '';
    foreach (personnel_options() as $id => $n) {
        $o .= '<option value="'.(int) $id.'"'.((int) $id === $sel ? ' selected' : '').'>'.h($n.(person_sign_url((int) $id) !== '' ? '  ✓ มีลายเซ็น' : '  (ยังไม่มีลายเซ็น)')).'</option>';
    }
    return '<select name="'.h($name).'" '.$attr.'>'.$o.'</select>';
}

/** หน้าตั้งค่าอีเมลส่งเอกสาร */
function adm_mail_cfg(bool $post)
{
    $c = mail_cfg();
    $msg = '';
    if ($post) {
        $n = [];
        foreach (['host', 'port', 'secure', 'user', 'from', 'from_name'] as $k) {
            $n[$k] = mb_substr(trim((string) ($_POST[$k] ?? '')), 0, 200);
        }
        $n['port'] = (string) max(1, min(65535, (int) $n['port'] ?: 587));
        $n['secure'] = in_array($n['secure'], ['tls', 'ssl', 'none'], true) ? $n['secure'] : 'tls';
        $pw = (string) ($_POST['pass'] ?? '');
        $n['pass'] = !empty($_POST['pass_clear']) ? '' : ($pw !== '' ? $pw : $c['pass']);
        if ($n['from'] !== '' && !filter_var($n['from'], FILTER_VALIDATE_EMAIL)) {
            $msg = msg_box('อีเมลผู้ส่งไม่ถูกต้อง', false);
        } else {
            md_set('cfg', 'mail_smtp', '', '', json_encode($n, JSON_UNESCAPED_UNICODE));
            $c = $n;
            $msg = msg_box('บันทึกการตั้งค่าแล้ว');
            $t = trim((string) ($_POST['test_to'] ?? ''));
            if ($t !== '') {
                $e = mail_send($t, 'ทดสอบการส่งอีเมลจากระบบสารสนเทศ '.cfg('school_name', ''), '<p>อีเมลทดสอบจากระบบสารสนเทศโรงเรียน ส่งเมื่อ '.h(date('d/m/Y H:i')).'</p><p>หากได้รับอีเมลนี้ แสดงว่าการตั้งค่าถูกต้อง</p>');
                $msg .= $e === '' ? msg_box('ส่งอีเมลทดสอบไปที่ '.h($t).' แล้ว — ตรวจสอบกล่องจดหมาย (และโฟลเดอร์สแปม)') : msg_box(h($e), false);
            }
        }
    }
    $tip = fn($t) => '<div class="gray_12" style="font-size:11px;margin-top:2px">'.$t.'</div>';
    $rows = [
        ['เซิร์ฟเวอร์ SMTP', inp('host', $c['host'], 260, 'text', 'placeholder="smtp.gmail.com"').$tip('Gmail / Google Workspace: smtp.gmail.com พอร์ต 587 TLS — ใช้ "รหัสผ่านสำหรับแอป" (App Password) ของบัญชีนั้น ไม่ใช่รหัสผ่านปกติ'), true],
        ['พอร์ต / การเข้ารหัส', inp('port', $c['port'], 70).' '.sel('secure', ['tls' => 'TLS (STARTTLS)', 'ssl' => 'SSL', 'none' => 'ไม่เข้ารหัส'], $c['secure'], 'style="width:160px"'), true],
        ['ชื่อผู้ใช้ (อีเมล)', inp('user', $c['user'], 300, 'text', 'autocomplete="off"'), false],
        ['รหัสผ่าน', '<input type="password" name="pass" value="" class="general radius" style="width:260px;height:25px" autocomplete="new-password" placeholder="'.($c['pass'] !== '' ? '•••••••• (บันทึกไว้แล้ว — เว้นว่าง = ใช้รหัสเดิม)' : '').'"/>'
            .($c['pass'] !== '' ? ' <label style="font-size:12px"><input type="checkbox" name="pass_clear" value="1" style="width:auto;height:auto;vertical-align:-2px"/> ลบรหัสผ่านที่บันทึกไว้</label>' : ''), false],
        ['อีเมลผู้ส่ง', inp('from', $c['from'], 300, 'text', 'placeholder="finance@school.ac.th"').$tip('ควรเป็นอีเมลเดียวกับชื่อผู้ใช้ (Gmail ไม่อนุญาตให้ส่งในนามอีเมลอื่น)'), true],
        ['ชื่อผู้ส่ง', inp('from_name', $c['from_name'], 300), false],
        ['ส่งอีเมลทดสอบไปที่', inp('test_to', '', 300, 'text', 'placeholder="เว้นว่าง = ไม่ส่งทดสอบ"').$tip('กรอกเพื่อส่งอีเมลทดสอบหลังบันทึก'), false],
    ];
    return ['ตั้งค่าอีเมลส่งเอกสาร / แจ้งเตือน', $msg.admin_form('ตั้งค่าอีเมลส่งเอกสาร (SMTP)', a_url('mail_cfg'), $rows, a_url('bill'))];
}

/** สร้างใบแจ้งหนี้ (งานสารบรรณ) จากยอดชำระ — มีแล้วไม่สร้างซ้ำ คืน [docId, ข้อผิดพลาด] */
function bill_make_invoice(string $billId, int $signPid = 0, array $over = []): array
{
    $b = bill_get($billId);
    if (!$b) {
        return ['', 'ไม่พบรายการ'];
    }
    if (($b['invoice'] ?? '') !== '' && function_exists('sb_doc') && sb_doc((string) $b['invoice'])) {
        return [(string) $b['invoice'], ''];
    }
    $c = cust_get((string) ($b['cid'] ?? ''));
    if (!$c) {
        return ['', 'ไม่พบผู้สมัครของรายการนี้'];
    }
    $cfg = sb_cfg();
    $by = (int) date('Y') + 543;
    $num = sb_next_num('invoice', $by);
    $fmt = (string) ($cfg['fmt_invoice'] ?? '{n}/{y}');
    $tax = ($c['taxid'] ?? '') !== '' ? 'เลขประจำตัวผู้เสียภาษี/บัตรประชาชน '.$c['taxid'] : '';
    $d = ['type' => 'invoice', 'no' => $fmt !== '' ? sb_format_no($fmt, $num, $by) : '', 'num' => $fmt !== '' ? $num : 0, 'date' => date('Y-m-d'), 'urgency' => '',
        'title' => (string) $b['title'], 'to' => cust_label($c), 'q_cust' => trim(trim((string) ($c['address'] ?? ''))."\n".$tax), 'q_vendor' => sb_quote_school(), 'q_issuer' => 'school',
        'q_items' => [[(string) $b['title'], '1', 'รายการ', (string) round((float) $b['amount'], 2)]], 'q_vat' => 'none', 'q_plans' => [],
        'inv_cust' => (string) $b['cid'], 'inv_due' => (string) ($b['due'] ?? ''), 'inv_pay' => sb_invoice_pay_default(), 'inv_qr' => pay_cfg()['promptpay'] !== '' ? '1' : '',
        'inv_bill' => $billId, 'body' => AUTO_DOC_NOTE] + auto_sign($signPid) + [
        'by' => $by, 'created_by' => (int) (me()['id'] ?? 0), 'auto' => '1'];
    $d = inv_apply_over($d, $over);
    $docId = (string) round(microtime(true) * 1000);
    md_set('sb_doc', $docId, (string) $by, '', json_encode($d, JSON_UNESCAPED_UNICODE));
    $b['invoice'] = $docId;
    bill_put($billId, $b);
    return [$docId, ''];
}

/** ลิงก์หน้าผู้สมัคร (เข้าระบบหน้าเดียวกับนักเรียน) */
function cust_portal_url(string $q = ''): string
{
    $proto = (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' || !empty($_SERVER['HTTPS'])) ? 'https' : 'http';
    $host = preg_replace('/[^A-Za-z0-9.:\-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    return $proto.'://'.$host.'/student/'.($q !== '' ? '?'.$q : '');
}


/* ---------------------------------------------------------------- หน้ากรอกรายละเอียดก่อนออกใบแจ้งหนี้ / ส่งแจ้งเตือน */

/** ตำแหน่งของบุคลากร (ชื่อตำแหน่ง) */
function person_pos(int $pid): string
{
    foreach (personnel_rows() as $p) {
        if ((int) $p['id'] === $pid) {
            return (string) cat('position', $p['position'] ?? '', '');
        }
    }
    return '';
}

/** ผู้ลงนามเริ่มต้นตอนออกเอกสาร = คนที่เข้าระบบอยู่ (ถ้าเป็นบุคลากร) ไม่งั้นผู้ลงนามเริ่มต้นของงานสารบรรณ */
function sign_default_pid(): int
{
    $me = (int) (me()['id'] ?? 0);
    return isset(personnel_options()[$me]) ? $me : (int) auto_sign()['sign_pid'];
}

/** ช่องผู้ลงนาม + ตำแหน่ง + ซ่อนลายเซ็น (เลือกคนแล้วเติมตำแหน่งให้) */
function sign_fields(string $pre, int $pid, string $pos, bool $hide, string $posLabel = 'ตำแหน่ง'): string
{
    $map = [];
    foreach (personnel_rows() as $p) {
        $map[(int) $p['id']] = (string) cat('position', $p['position'] ?? '', '');
    }
    $sid = $pre.'pid';
    return '<div style="margin:2px 0">'.sign_pick($pre.'pid', $pid, '', 'id="'.$sid.'" class="general radius grayborder" style="height:28px;max-width:460px" onchange="var m='.h(json_encode($map, JSON_UNESCAPED_UNICODE)).',t=document.getElementById(\''.$pre.'pos\');if(t&&m[this.value]!==undefined&&m[this.value]!==\'\')t.value=m[this.value]"').'</div>'
        .'<div style="margin:6px 0 2px">'.$posLabel.'<br><textarea name="'.$pre.'pos" id="'.$pre.'pos" class="general radius grayborder" style="width:460px;height:48px">'.h($pos).'</textarea></div>'
        .'<label style="font-size:13px"><input type="checkbox" name="'.$pre.'hide" value="1"'.($hide ? ' checked' : '').' style="width:auto;height:auto;vertical-align:-2px"/> ไม่แสดงลายเซ็น (เว้นที่ให้เซ็นมือ)</label>';
}

/** ค่าที่แก้ได้ในหน้ากรอกรายละเอียด => ฟิลด์ของใบแจ้งหนี้ */
function inv_apply_over(array $d, array $over): array
{
    foreach (['date', 'title', 'to', 'q_cust', 'inv_due', 'inv_pay', 'inv_qr', 'body', 'sign_name', 'sign_pos', 'sign_pid', 'sign_hide'] as $k) {
        if (array_key_exists($k, $over)) {
            $d[$k] = $over[$k];
        }
    }
    if (isset($over['item']) && !empty($d['q_items'][0])) {
        $d['q_items'][0][0] = (string) $over['item'];
    }
    return $d;
}

/** อ่านค่าจากฟอร์มหน้ากรอกรายละเอียดใบแจ้งหนี้ */
function inv_form_over(): array
{
    $t = fn($k, $n = 500) => mb_substr(trim(str_replace("\r", '', (string) ($_POST[$k] ?? ''))), 0, $n);
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $t('date')) ? $t('date') : date('Y-m-d');
    $pid = (int) ($_POST['s_pid'] ?? 0);
    $name = (string) (personnel_options()[$pid] ?? '');
    $o = ['date' => $date, 'title' => $t('title', 300), 'to' => $t('to', 300), 'q_cust' => $t('q_cust', 1000), 'item' => $t('item', 500),
        'inv_due' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $t('inv_due')) ? $t('inv_due') : '', 'inv_pay' => $t('inv_pay', 1500), 'inv_qr' => !empty($_POST['inv_qr']) ? '1' : '',
        'body' => $t('body', 2000), 'sign_hide' => !empty($_POST['s_hide']) ? '1' : ''];
    if ($name !== '') {
        $o += ['sign_name' => $name, 'sign_pid' => $pid, 'sign_pos' => $t('s_pos', 300)];
    }
    return $o;
}

/** หน้าต่าง popup สำหรับหน้าตรวจรายละเอียดใบแจ้งหนี้ (โหลดฟอร์มจาก ?func=Issue มาแสดง) */
function bill_issue_modal(): string
{
    return '<div id="issueModal" style="display:none;position:fixed;left:0;top:0;right:0;bottom:0;background:rgba(0,0,0,.45);z-index:9999;overflow:auto;-webkit-overflow-scrolling:touch">'
        .'<div style="background:#fff;width:1010px;max-width:calc(100% - 16px);margin:24px auto;border-radius:8px;padding:12px 10px 14px;position:relative;box-sizing:border-box">'
        .'<a href="#" id="issueX" title="ปิด" style="position:absolute;right:12px;top:4px;font-size:26px;line-height:1;text-decoration:none;color:#666">&times;</a>'
        .'<div id="issueBody" style="overflow-x:auto"></div></div></div>'
        .'<script>(function(){var M=document.getElementById("issueModal"),B=document.getElementById("issueBody");'
        .'function close(){M.style.display="none";B.innerHTML="";document.body.style.overflow="";}'
        .'document.getElementById("issueX").onclick=function(e){e.preventDefault();close();};'
        .'M.addEventListener("click",function(e){if(e.target===M)close();});'
        .'document.addEventListener("keydown",function(e){if(e.key==="Escape"&&M.style.display==="block")close();});'
        .'document.addEventListener("click",function(e){var a=e.target.closest&&e.target.closest("a.bill-issue");if(!a)return;e.preventDefault();'
        .'M.style.display="block";document.body.style.overflow="hidden";B.innerHTML="<div style=\"padding:30px;text-align:center;color:#666\">กำลังโหลด...</div>";'
        .'fetch(a.href,{credentials:"same-origin"}).then(function(r){return r.text();}).then(function(t){'
        .'var d=new DOMParser().parseFromString(t,"text/html"),fc=d.querySelector(".form_content");if(!fc||!fc.querySelector("form")){location.href=a.href;return;}'
        .'var nt=fc.previousElementSibling;B.innerHTML=(nt&&nt.classList.contains("gray_12")?nt.outerHTML:"")+fc.outerHTML;'
        .'var f=B.querySelector("form");f.removeAttribute("name");f.id="issueForm";'
        .'var s=B.querySelector("#Savebtns");if(s){s.removeAttribute("onclick");s.addEventListener("click",function(ev){ev.preventDefault();s.style.pointerEvents="none";s.style.opacity=".6";f.submit();});}'
        .'var c=B.querySelector("#Clearbtns");if(c)c.addEventListener("click",function(ev){ev.preventDefault();close();});'
        .'}).catch(function(){location.href=a.href;});});})();</script>';
}

/** หน้ากรอก/แก้รายละเอียดใบแจ้งหนี้ก่อนสร้าง หรือก่อนส่งแจ้งเตือน (?func=Issue&id=..&mode=make|notify) */
function adm_bill_Issue(bool $post)
{
    $bid = (string) ($_GET['id'] ?? '');
    $mode = ($_GET['mode'] ?? '') === 'notify' ? 'notify' : 'make';
    $b = bill_get($bid);
    if (!$b || ($b['status'] ?? '') !== 'unpaid') {
        return ['ออกใบแจ้งหนี้', msg_box('ไม่พบรายการ หรือรายการนี้ไม่ได้อยู่ในสถานะรอชำระ', false).'<p><a href="'.h(a_url('bill')).'">กลับ</a></p>'];
    }
    $c = cust_get((string) ($b['cid'] ?? '')) ?: [];
    $docId = (string) ($b['invoice'] ?? '');
    $doc = $docId !== '' && function_exists('sb_doc') ? (sb_doc($docId) ?: []) : [];
    if (!$doc) {
        $docId = '';
    }
    if ($post) {
        $over = inv_form_over();
        if ($doc) {
            // ใบแจ้งหนี้มีอยู่แล้ว: บันทึกการแก้ไขลงฉบับเดิม
            md_set('sb_doc', $docId, (string) ($doc['by'] ?? ''), '', json_encode(inv_apply_over($doc, $over), JSON_UNESCAPED_UNICODE));
            $err = '';
        } else {
            [$docId, $err] = bill_make_invoice($bid, (int) ($over['sign_pid'] ?? 0), $over);
        }
        if ($err !== '') {
            return ['ออกใบแจ้งหนี้', msg_box(h($err), false)];
        }
        $note = 'บันทึกใบแจ้งหนี้แล้ว';
        if ($mode === 'notify') {
            [$ok, $m] = bill_notify($bid, 0, !empty($_POST['send_mail']));
            $note = $m;
        }
        redirect(a_url('bill', '&issued='.rawurlencode($docId).'&note='.rawurlencode(mb_substr($note, 0, 200))));
    }
    // ค่าเริ่มต้น: จากใบแจ้งหนี้เดิม (ถ้ามี) ไม่งั้นค่าที่ระบบจะออกให้ — ผู้ลงนาม = คนที่เข้าระบบอยู่
    $tax = ($c['taxid'] ?? '') !== '' ? 'เลขประจำตัวผู้เสียภาษี/บัตรประชาชน '.$c['taxid'] : '';
    $v = $doc ?: ['date' => date('Y-m-d'), 'title' => (string) $b['title'], 'to' => $c ? cust_label($c) : '', 'q_cust' => trim(trim((string) ($c['address'] ?? ''))."\n".$tax),
        'q_items' => [[(string) $b['title']]], 'inv_due' => (string) ($b['due'] ?? ''), 'inv_pay' => sb_invoice_pay_default(), 'inv_qr' => pay_cfg()['promptpay'] !== '' ? '1' : '', 'body' => AUTO_DOC_NOTE];
    if (!$doc) {
        $as = auto_sign(sign_default_pid());
        $v += $as;
    }
    $spid = (int) ($v['sign_pid'] ?? 0) ?: sign_default_pid();
    $spos = (string) ($v['sign_pos'] ?? '');
    if ($spos === '') {
        $spos = person_pos($spid) ?: (string) sb_cfg()['sign_pos'];
    }
    $inp = fn($k, $val, $w = 460, $type = 'text') => '<input type="'.$type.'" name="'.$k.'" value="'.h((string) $val).'" class="general radius grayborder" style="width:'.$w.'px;height:28px"/>';
    $ta = fn($k, $val, $hgt = 60) => '<textarea name="'.$k.'" class="general radius grayborder" style="width:460px;height:'.$hgt.'px">'.h((string) $val).'</textarea>';
    $fmt = (string) (sb_cfg()['fmt_invoice'] ?? '{n}/{y}');
    $no = $doc ? (string) ($doc['no'] ?? '') : 'ออกเลขอัตโนมัติเมื่อบันทึก';
    $email = trim((string) ($c['email'] ?? ''));
    $mc = mail_cfg();
    $rows = [
        ['ผู้สมัคร / ผู้ซื้อบริการ', '<b>'.h($c ? cust_label($c) : '-').'</b>'.($email !== '' ? ' <span class="gray_12">'.h($email).'</span>' : ''), false],
        ['เลขที่ใบแจ้งหนี้', h($no), false],
        ['วันที่', $inp('date', (string) ($v['date'] ?? date('Y-m-d')), 180, 'date'), false],
        ['เรื่อง', $inp('title', (string) ($v['title'] ?? '')), false],
        ['เรียน', $inp('to', (string) ($v['to'] ?? '')), false],
        ['ที่อยู่ / ข้อมูลผู้ซื้อ', $ta('q_cust', (string) ($v['q_cust'] ?? '')), false],
        ['รายการ', $inp('item', (string) ($v['q_items'][0][0] ?? $b['title'])).'<div class="gray_12" style="font-size:11px">จำนวนเงิน <b>'.money($b['amount']).'</b> บาท (แก้ยอดเงินได้ที่รายการยอดที่ต้องชำระ)</div>', false],
        ['กำหนดชำระภายใน', $inp('inv_due', (string) ($v['inv_due'] ?? ''), 180, 'date'), false],
        ['ช่องทางการชำระเงิน', $ta('inv_pay', (string) ($v['inv_pay'] ?? ''), 80).'<br><label style="font-size:13px"><input type="checkbox" name="inv_qr" value="1"'.(($v['inv_qr'] ?? '') !== '' ? ' checked' : '').' style="width:auto;height:auto;vertical-align:-2px"/> แสดง QR พร้อมเพย์ในใบแจ้งหนี้</label>', false],
        ['หมายเหตุท้ายเอกสาร', $ta('body', (string) ($v['body'] ?? ''), 50), false],
        ['ผู้ลงนาม', sign_fields('s_', $spid, $spos, ($v['sign_hide'] ?? '') !== ''), false],
    ];
    if ($mode === 'notify') {
        $rows[] = ['การส่ง', '<label><input type="checkbox" name="send_mail" value="1"'.($email !== '' && $mc['host'] !== '' ? ' checked' : ' disabled').' style="width:auto;height:auto;vertical-align:-2px"/> ส่งอีเมลใบแจ้งหนี้'.($email !== '' ? ' ไปที่ <b>'.h($email).'</b>' : '').' พร้อมไฟล์ PDF'.(($b['contract'] ?? '') !== '' ? ' (ใบแจ้งหนี้ + หนังสือสัญญา)' : '').'</label>'
            .($email === '' ? '<div style="color:#C0392B;font-size:12px">ผู้สมัครไม่มีอีเมล — แจ้งเตือนในหน้าผู้สมัครได้อย่างเดียว</div>' : ($mc['host'] === '' ? '<div style="color:#B9770E;font-size:12px">ยังไม่ได้ตั้งค่าอีเมล (SMTP)</div>' : ''))
            .'<div class="gray_12" style="font-size:12px">ระบบจะแจ้งเตือนในหน้าผู้สมัครทุกครั้ง</div>', false];
    }
    $title = $mode === 'notify' ? 'ตรวจรายละเอียดใบแจ้งหนี้ก่อนส่งแจ้งเตือน' : ($doc ? 'แก้ไขรายละเอียดใบแจ้งหนี้' : 'ตรวจรายละเอียดก่อนสร้างใบแจ้งหนี้');
    $form = admin_form($title, a_url('bill', '&func=Issue&id='.rawurlencode($bid).'&mode='.$mode), $rows, a_url('bill'));
    $label = $mode === 'notify' ? '✓ บันทึกและส่งแจ้งเตือน' : ($doc ? '✓ บันทึกการแก้ไข' : '✓ สร้างใบแจ้งหนี้');
    $form = preg_replace('#<span style="float:left;width:70px">(<a [^>]*id="Savebtns">)(<img[^>]*/>).*?(</a>)#s', '<span style="float:left;margin-right:8px">$1$2 '.$label.'$3', $form, 1) ?? $form;
    return [$title, '<div style="width:983px;margin:0 auto 8px;text-align:left" class="gray_12">ตรวจและแก้ข้อมูลได้ในหน้านี้ที่เดียว แล้วกดปุ่มด้านล่าง'.($doc ? ' — <a href="'.h(a_url('sb_letter', '&func=Print&id='.rawurlencode($docId))).'" target="_blank">ดูใบแจ้งหนี้ปัจจุบัน</a>' : '').'</div>'.$form];
}


/** แจ้งเตือนผู้สมัคร: ในระบบ + อีเมล (สร้างใบแจ้งหนี้ให้ก่อนถ้ายังไม่มี) คืน [ส่งอีเมลสำเร็จ, ข้อความ] */
function bill_notify(string $billId, int $signPid = 0, bool $sendMail = true): array
{
    $b = bill_get($billId);
    if (!$b || ($b['status'] ?? '') !== 'unpaid') {
        return [false, 'แจ้งเตือนได้เฉพาะรายการที่รอชำระ'];
    }
    [$docId, $err] = bill_make_invoice($billId, $signPid);
    if ($err !== '') {
        return [false, $err];
    }
    $b = bill_get($billId);
    $c = cust_get((string) $b['cid']);
    $doc = sb_doc($docId);
    $school = (string) cfg('school_name', 'โรงเรียนดรุณราษฎร์วิทยา');
    $amt = money($b['amount']);
    $due = ($b['due'] ?? '') !== '' ? th_date((string) $b['due'], ' ') : '';
    $title = 'ใบแจ้งหนี้'.(($doc['no'] ?? '') !== '' ? ' เลขที่ '.$doc['no'] : '').': '.$b['title'];
    $msg = 'ยอดชำระ '.$amt.' บาท'.($due !== '' ? ' กำหนดชำระภายใน '.$due : '');
    // ในระบบ
    $nid = new_id();
    md_set('cust_note', (string) $b['cid'], $nid, '', json_encode(['at' => date('Y-m-d H:i:s'), 'title' => $title, 'msg' => $msg, 'bill' => $billId, 'doc' => $docId, 'read' => ''], JSON_UNESCAPED_UNICODE));
    // อีเมล
    $url = cust_portal_url();
    $pay = trim((string) ($doc['inv_pay'] ?? ''));
    $html = '<div style="font-family:Tahoma,Arial,sans-serif;font-size:15px;color:#222;max-width:600px;margin:0 auto;line-height:1.6">'
        .'<div style="border-bottom:3px solid #1F618D;padding-bottom:8px;margin-bottom:14px"><b style="font-size:18px">'.h($school).'</b><br><span style="color:#555">ใบแจ้งหนี้'.(($doc['no'] ?? '') !== '' ? ' เลขที่ '.h((string) $doc['no']) : '').'</span></div>'
        .'<p>เรียน '.h(cust_label($c)).'</p><p>'.h($school).' ขอแจ้งยอดค่าสินค้า/บริการที่ต้องชำระ ดังนี้</p>'
        .'<table cellpadding="8" cellspacing="0" style="border-collapse:collapse;width:100%;border:1px solid #ccc"><tr style="background:#EAF2F8"><th align="left" style="border:1px solid #ccc">รายการ</th><th align="right" style="border:1px solid #ccc">จำนวนเงิน (บาท)</th></tr>'
        .'<tr><td style="border:1px solid #ccc">'.h((string) $b['title']).'</td><td align="right" style="border:1px solid #ccc">'.$amt.'</td></tr>'
        .'<tr><td align="right" style="border:1px solid #ccc"><b>รวมทั้งสิ้น</b></td><td align="right" style="border:1px solid #ccc"><b>'.$amt.'</b></td></tr></table>'
        .($due !== '' ? '<p><b>กำหนดชำระภายใน '.h($due).'</b></p>' : '')
        .($pay !== '' ? '<p><b>ช่องทางการชำระเงิน</b><br>'.nl2br(h($pay)).'</p>' : '')
        .'<p style="margin:20px 0"><a href="'.h($url).'" style="background:#1E8449;color:#fff;padding:10px 18px;border-radius:5px;text-decoration:none;display:inline-block">เข้าสู่ระบบเพื่อดูใบแจ้งหนี้ / ชำระเงินด้วย QR</a></p>'
        .'<p style="font-size:13px;color:#555">เข้าสู่ระบบด้วยอีเมลหรือเบอร์โทรที่ใช้สมัคร: '.h($url).'</p>'
        .'<p style="color:#C00;font-weight:bold;font-size:14px">ก่อนโอนเงิน โปรดตรวจสอบชื่อผู้รับเงินในแอปธนาคารให้ตรงกับ “'.h(pay_payee()).'”</p>'
        .'<hr style="border:0;border-top:1px solid #ddd;margin:18px 0"><p style="font-size:13px;color:#777">'.h(AUTO_DOC_NOTE).' หากพบข้อผิดพลาดกรุณาติดต่อ'.h($school).(sb_cfg()['tel'] !== '' ? ' โทร. '.h(sb_cfg()['tel']) : '').'</p></div>';
    // แนบไฟล์ PDF: ใบแจ้งหนี้ และหนังสือสัญญา (ถ้ายอดนี้มาจากสัญญา)
    $files = [];
    if (function_exists('sb_pdf')) {
        if (($pdf = sb_pdf($docId)) !== '') {
            $files[] = [pdf_filename('ใบแจ้งหนี้'.(($doc['no'] ?? '') !== '' ? ' '.$doc['no'] : '')), $pdf];
        }
        $ctId = (string) ($b['contract'] ?? '');
        if ($ctId !== '' && ($ct = sb_doc($ctId)) && ($pdf = sb_pdf($ctId)) !== '') {
            $files[] = [pdf_filename('สัญญา'.(($ct['no'] ?? '') !== '' ? ' '.$ct['no'] : '')), $pdf];
        }
    }
    if ($files) {
        $html = str_replace('<p style="margin:20px 0"><a href="'.h($url).'"', '<p>แนบไฟล์ '.h(implode(' และ ', array_map(fn($f) => preg_replace('/(_.*)?\.pdf$/u', '', $f[0]), $files))).' (PDF) มาพร้อมอีเมลนี้</p><p style="margin:20px 0"><a href="'.h($url).'"', $html);
    }
    if (!$sendMail) {
        $b['notified'] = array_slice(array_merge((array) ($b['notified'] ?? []), [[date('Y-m-d H:i:s'), 'แจ้งเตือนในระบบ (ไม่ส่งอีเมล)']]), -10);
        bill_put($billId, $b);
        return [true, 'แจ้งเตือนในหน้าผู้สมัครแล้ว (ไม่ได้ส่งอีเมล)'];
    }
    $e = mail_send((string) ($c['email'] ?? ''), $title.' — '.$school, $html, $files);
    $b['notified'] = array_slice(array_merge((array) ($b['notified'] ?? []), [[date('Y-m-d H:i:s'), $e === '' ? 'ok' : $e]]), -10);
    bill_put($billId, $b);
    return [$e === '', $e === '' ? 'ส่งการแจ้งเตือนในระบบ และอีเมลไปที่ '.$c['email'].' แล้ว' : 'แจ้งเตือนในระบบแล้ว แต่ '.$e];
}

/* ================================================================ สลิป / ใบเสร็จ */

function slip_all(?string $owner = null): array
{
    $o = [];
    foreach (md_rows('slip', null, $owner) as $r) {
        $d = json_decode((string) $r['value'], true) ?: [];
        $d['id'] = (string) $r['r1'];
        $o[$d['id']] = $d;
    }
    uasort($o, fn($a, $b) => strcmp((string) ($b['at'] ?? ''), (string) ($a['at'] ?? '')));
    return $o;
}

function slip_get(string $id): ?array
{
    $r = $id !== '' ? (md_rows('slip', $id)[0] ?? null) : null;
    if (!$r) {
        return null;
    }
    $d = json_decode((string) $r['value'], true) ?: [];
    $d['id'] = $id;
    return $d;
}

function slip_put(string $id, array $d): void
{
    unset($d['id']);
    md_set('slip', $id, (string) $d['owner'], '', json_encode($d, JSON_UNESCAPED_UNICODE));
}

/** เก็บไฟล์สลิปที่อัปโหลด: [ชื่อไฟล์, ข้อความผิดพลาด] */
function slip_store(?array $f): array
{
    if (!$f || (int) ($f['error'] ?? 4) === 4 || (int) ($f['size'] ?? 0) === 0) {
        return ['', 'กรุณาแนบรูปสลิปการโอนเงิน'];
    }
    if ((int) $f['error'] !== 0 || (int) $f['size'] > SLIP_MAX) {
        return ['', 'ไฟล์สลิปต้องไม่เกิน 4 MB'];
    }
    $info = @getimagesize($f['tmp_name']);
    $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? '';
    if ($ext === '') {
        return ['', 'ไฟล์สลิปต้องเป็นรูปภาพ JPG / PNG / WEBP'];
    }
    $dir = ROOT_PATH.'datas/private/slip';
    is_dir($dir) || mkdir($dir, 0777, true);
    $name = bin2hex(random_bytes(12)).'.'.$ext;
    if (!move_uploaded_file($f['tmp_name'], $dir.'/'.$name)) {
        return ['', 'บันทึกไฟล์สลิปไม่สำเร็จ กรุณาลองใหม่'];
    }
    return [$name, ''];
}

/** ส่งไฟล์สลิป (เรียกหลังตรวจสิทธิ์แล้วเท่านั้น) */
function slip_output(array $s): void
{
    $name = (string) ($s['file'] ?? '');
    $f = ROOT_PATH.'datas/private/slip/'.$name;
    if (!preg_match('/^[0-9a-f]{24}\.(jpg|png|webp)$/', $name) || !is_file($f)) {
        http_response_code(404);
        exit('ไม่พบไฟล์');
    }
    header('Content-Type: '.['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][pathinfo($name, PATHINFO_EXTENSION)]);
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: '.filesize($f));
    readfile($f);
    exit;
}

/** ส่งสลิปใหม่ (ผู้สมัคร: ยอดชำระ / นักเรียน: ค่าบำรุงการศึกษาภาคเรียน) — คืนข้อความผิดพลาด หรือ '' */
function slip_submit(string $owner, string $ref, float $amount, string $title): string
{
    [$file, $err] = slip_store($_FILES['slip'] ?? null);
    if ($err !== '') {
        return $err;
    }
    $paid = trim((string) ($_POST['paid_at'] ?? ''));
    $paid = preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $paid) ? str_replace('T', ' ', $paid) : '';
    slip_put(new_id(), ['owner' => $owner, 'ref' => $ref, 'title' => mb_substr($title, 0, 200), 'amount' => round($amount, 2), 'file' => $file, 'paid_at' => $paid,
        'note' => mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 300), 'status' => 'pending', 'at' => date('Y-m-d H:i:s')]);
    return '';
}

/** เลขที่ใบเสร็จถัดไปของปี พ.ศ. */
function rc_next(int $by): int
{
    $max = 0;
    foreach (md_rows('slip') as $r) {
        $d = json_decode((string) $r['value'], true) ?: [];
        if ((int) ($d['rc_by'] ?? 0) === $by) {
            $max = max($max, (int) ($d['rc_num'] ?? 0));
        }
    }
    return $max + 1;
}

/** อนุมัติสลิป: ออกเลขใบเสร็จ + ปิดยอด (ผู้สมัคร) / บันทึกการชำระภาคเรียน (นักเรียน) */
/** รายละเอียดใบเสร็จที่แก้ได้ก่อนกดอนุมัติ (หน้าตรวจสลิป) — ผู้ลงนามเริ่มต้น = คนที่เข้าระบบอยู่ */
function slip_rc_fields(array $s): string
{
    $pid = sign_default_pid();
    if (str_starts_with((string) $s['owner'], 's')) {
        [$yy, $tt] = array_pad(explode('/', (string) $s['ref']), 2, '');
        $item = 'ค่าบำรุงการศึกษา ภาคเรียนที่ '.$tt.' ปีการศึกษา '.$yy;
    } else {
        $item = (string) ($s['title'] ?? '');
    }
    $o = (string) $s['owner'];
    $email = str_starts_with($o, 'c') ? trim((string) (cust_get(substr($o, 1))['email'] ?? '')) : (function_exists('stinfo') ? trim((string) (stinfo((int) substr($o, 1))['email'] ?? '')) : '');
    $mc = mail_cfg();
    $row = fn($k, $v) => '<tr><td style="padding:4px 10px 4px 0;width:150px;vertical-align:top;color:#555">'.$k.'</td><td style="padding:4px 0">'.$v.'</td></tr>';
    return '<div style="margin:4px 0 10px;padding:10px;border:1px solid #e3e3e3;border-radius:4px;background:#fff"><b>รายละเอียดใบเสร็จ</b> <span class="gray_12">(แก้ได้ก่อนกดอนุมัติ)</span><table style="font-size:13px;margin-top:4px">'
        .$row('วันที่ออกใบเสร็จ', '<input type="date" name="rc_date" value="'.date('Y-m-d').'" class="general radius grayborder" style="height:26px"/>')
        .$row('รายการ', '<input type="text" name="rc_item" value="'.h($item).'" class="general radius grayborder" style="width:460px;height:26px"/><div class="gray_12" style="font-size:11px">จำนวนเงิน '.money($s['amount']).' บาท ตามยอดที่ต้องชำระ</div>')
        .$row('ผู้ลงนาม (ผู้รับเงิน)', sign_fields('r_', $pid, 'ฝ่ายการเงิน', false, 'บรรทัดใต้ชื่อ'))
        .$row('อีเมล', '<label><input type="checkbox" name="rc_mail" value="1"'.($email !== '' && $mc['host'] !== '' ? ' checked' : ' disabled').' style="width:auto;height:auto;vertical-align:-2px"/> ส่งอีเมลใบเสร็จ (แนบ PDF)'.($email !== '' ? ' ไปที่ <b>'.h($email).'</b>' : '').'</label>'
            .($email === '' ? '<div class="gray_12" style="font-size:11px">ผู้ชำระไม่มีอีเมลในระบบ</div>' : ($mc['host'] === '' ? '<div style="color:#B9770E;font-size:11px">ยังไม่ได้ตั้งค่าอีเมล (SMTP)</div>' : '')))
        .'</table></div>';
}

/** อนุมัติสลิปและออกใบเสร็จ — $opt (จากหน้าตรวจสลิป): sign_pid, pos, hide, date, item, mail */
function slip_approve(string $id, int $signPid = 0, array $opt = []): string
{
    $s = slip_get($id);
    if (!$s || ($s['status'] ?? '') !== 'pending') {
        return 'สลิปนี้ถูกตรวจสอบไปแล้ว';
    }
    $by = (int) date('Y') + 543;
    $n = rc_next($by);
    $s['status'] = 'approved';
    $s['rc_by'] = $by;
    $s['rc_num'] = $n;
    $s['rc_no'] = strtr((string) (pay_cfg()['rc_fmt'] ?: '{n}/{y}'), ['{n}' => (string) $n, '{y}' => (string) $by]);
    $s['rc_date'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($opt['date'] ?? '')) ? (string) $opt['date'] : date('Y-m-d');
    foreach (['pos' => 'rc_pos', 'item' => 'rc_item'] as $k => $f) {
        if (trim((string) ($opt[$k] ?? '')) !== '') {
            $s[$f] = mb_substr(trim(str_replace("\r", '', (string) $opt[$k])), 0, 500);
        }
    }
    if (!empty($opt['hide'])) {
        $s['rc_hide'] = '1';
    }
    $s['done_by'] = (int) (me()['id'] ?? 0);
    $s['done_at'] = date('Y-m-d H:i:s');
    if ($signPid > 0 && isset(personnel_options()[$signPid])) {
        $s['rc_sign'] = $signPid;   // ผู้ลงนาม (ผู้รับเงิน) ที่เลือกตอนออกใบเสร็จ
    }
    if (str_starts_with((string) $s['owner'], 'c')) {
        $b = bill_get((string) $s['ref']);
        if ($b) {
            $b['status'] = 'paid';
            $b['slip'] = $id;
            bill_put($b['id'], $b);
        }
    } else {
        $sid = (int) substr((string) $s['owner'], 1);
        md_set('pay', $sid, (string) $s['ref'], '', json_encode(['amount' => (float) $s['amount'], 'date' => date('Y-m-d'), 'method' => 'transfer', 'book' => '', 'no' => $s['rc_no'],
            'ref' => 'slip:'.$id, 'by' => $s['done_by']], JSON_UNESCAPED_UNICODE));
    }
    slip_put($id, $s);
    if ($opt['mail'] ?? true) {
        slip_receipt_mail($id);
    }
    return '';
}

/** ส่งอีเมลแจ้งออกใบเสร็จให้ผู้ชำระ (ผู้สมัคร = อีเมลที่สมัคร, นักเรียน = อีเมลในข้อมูลนักเรียน) — ผลการส่งเก็บใน slip.mailed */
function slip_receipt_mail(string $id): void
{
    $s = slip_get($id);
    if (!$s || ($s['status'] ?? '') !== 'approved') {
        return;
    }
    $o = (string) ($s['owner'] ?? '');
    $isCust = str_starts_with($o, 'c');
    if ($isCust) {
        $c = cust_get(substr($o, 1));
        $to = trim((string) ($c['email'] ?? ''));
        $link = cust_portal_url('p=rc&id='.rawurlencode($id));
    } else {
        $to = function_exists('stinfo') ? trim((string) (stinfo((int) substr($o, 1))['email'] ?? '')) : '';
        $link = cust_portal_url('p=payonline&rc='.rawurlencode($id));
    }
    [$name] = slip_payer($s);
    if ($to === '') {
        $e = 'ไม่มีอีเมลของผู้ชำระในระบบ';
    } else {
        $school = (string) cfg('school_name', 'โรงเรียนดรุณราษฎร์วิทยา');
        $amt = money($s['amount']);
        $title = 'ใบเสร็จรับเงิน เลขที่ '.$s['rc_no'];
        $html = '<div style="font-family:Tahoma,Arial,sans-serif;font-size:15px;color:#222;max-width:600px;margin:0 auto;line-height:1.6">'
            .'<div style="border-bottom:3px solid #1E8449;padding-bottom:8px;margin-bottom:14px"><b style="font-size:18px">'.h($school).'</b><br><span style="color:#555">'.h($title).'</span></div>'
            .'<p>เรียน '.h($name).'</p><p>'.h($school).' ได้รับชำระเงินและออกใบเสร็จรับเงินเรียบร้อยแล้ว ดังนี้</p>'
            .'<table cellpadding="8" cellspacing="0" style="border-collapse:collapse;width:100%;border:1px solid #ccc">'
            .'<tr><td style="border:1px solid #ccc;background:#EAFAF1;width:40%">เลขที่ใบเสร็จ</td><td style="border:1px solid #ccc"><b>'.h((string) $s['rc_no']).'</b></td></tr>'
            .'<tr><td style="border:1px solid #ccc;background:#EAFAF1">วันที่ออกใบเสร็จ</td><td style="border:1px solid #ccc">'.h(th_date((string) $s['rc_date'], ' ')).'</td></tr>'
            .'<tr><td style="border:1px solid #ccc;background:#EAFAF1">รายการ</td><td style="border:1px solid #ccc">'.h((string) $s['title']).'</td></tr>'
            .'<tr><td style="border:1px solid #ccc;background:#EAFAF1">จำนวนเงิน</td><td style="border:1px solid #ccc"><b>'.$amt.' บาท</b></td></tr></table>'
            .'<p style="margin:20px 0"><a href="'.h($link).'" style="background:#1E8449;color:#fff;padding:10px 18px;border-radius:5px;text-decoration:none;display:inline-block">เปิด / พิมพ์ใบเสร็จรับเงิน</a></p>'
            .'<p style="font-size:13px;color:#555">ต้องเข้าสู่ระบบก่อนจึงจะเปิดใบเสร็จได้'.($isCust ? ' (เข้าสู่ระบบด้วยอีเมลหรือเบอร์โทรที่ใช้สมัคร)' : '').': '.h(cust_portal_url()).'</p>'
            .'<hr style="border:0;border-top:1px solid #ddd;margin:18px 0"><p style="font-size:13px;color:#777">'.h(AUTO_DOC_NOTE).' หากพบข้อผิดพลาดกรุณาติดต่อ'.h($school).(sb_cfg()['tel'] !== '' ? ' โทร. '.h(sb_cfg()['tel']) : '').'</p></div>';
        $pdf = function_exists('rc_pdf') ? rc_pdf($s) : '';
        if ($pdf !== '') {
            $html = str_replace('<p style="margin:20px 0"><a href="'.h($link).'"', '<p>แนบไฟล์ใบเสร็จรับเงิน (PDF) มาพร้อมอีเมลนี้</p><p style="margin:20px 0"><a href="'.h($link).'"', $html);
        }
        $e = mail_send($to, $title.' — '.$school, $html, $pdf !== '' ? [[pdf_filename('ใบเสร็จรับเงิน '.$s['rc_no']), $pdf]] : []);
    }
    $s['mailed'] = [date('Y-m-d H:i:s'), $to, $e === '' ? 'ok' : $e];
    slip_put($id, $s);
}

function slip_reject(string $id, string $reason): string
{
    $s = slip_get($id);
    if (!$s || ($s['status'] ?? '') !== 'pending') {
        return 'สลิปนี้ถูกตรวจสอบไปแล้ว';
    }
    $s['status'] = 'rejected';
    $s['reason'] = mb_substr(trim($reason), 0, 300) ?: 'ข้อมูลไม่ถูกต้อง';
    $s['done_by'] = (int) (me()['id'] ?? 0);
    $s['done_at'] = date('Y-m-d H:i:s');
    slip_put($id, $s);
    if (str_starts_with((string) $s['owner'], 'c') && ($b = bill_get((string) $s['ref'])) && ($b['status'] ?? '') === 'pending') {
        $b['status'] = 'unpaid';
        bill_put($b['id'], $b);
    }
    return '';
}

/** ข้อมูลผู้ชำระของสลิป: [ชื่อ, รายละเอียดบรรทัดล่าง] */
function slip_payer(array $s): array
{
    $o = (string) ($s['owner'] ?? '');
    if (str_starts_with($o, 'c')) {
        $c = cust_get(substr($o, 1));
        return $c ? [cust_label($c), trim((string) ($c['address'] ?? '')).(($c['taxid'] ?? '') !== '' ? "\nเลขประจำตัวผู้เสียภาษี/บัตรประชาชน ".$c['taxid'] : '')] : ['(ไม่พบผู้สมัคร)', ''];
    }
    $st = q1('SELECT S.`student_id`, S.`class`, S.`room`, U.`name` FROM {student} S JOIN {user} U ON U.`id`=S.`id` WHERE S.`id`=?', [(int) substr($o, 1)]);
    return $st ? [(string) $st['name'], 'เลขประจำตัวนักเรียน '.$st['student_id'].' ชั้น '.class_room_short($st['class'], $st['room'])] : ['(ไม่พบนักเรียน)', ''];
}

/** เอกสาร A4 (ใบเสร็จ) */
function pay_print_doc(string $title, string $body, string $bar): void
{
    mis_headers();
    echo '<!DOCTYPE html><html lang="th"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.h($title).'</title>'
        .'<link rel="shortcut icon" href="/mis/images/favicon.ico"><link rel="stylesheet" href="/mis/css/sarabun.css"><style>'
        .'@page{size:A4;margin:1.5cm 1.8cm 1.5cm 2cm}*{box-sizing:border-box}body{margin:0;background:#808080}'
        .'.sheet{width:21cm;min-height:14cm;margin:12px auto;background:#fff;padding:1.5cm 1.8cm 1.5cm 2cm;box-shadow:0 2px 10px rgba(0,0,0,.35);font-family:"TH Sarabun New",sans-serif;font-size:16pt;line-height:1.25;color:#000}'
        .'.rh{display:flex;gap:.4cm;align-items:center;border-bottom:1.5px solid #000;padding-bottom:6pt}.rh img{height:2cm}.rh .o{flex:1}.rh .o b{font-size:20pt}.rh .t{font-size:24pt;font-weight:bold;text-align:right}'
        .'.ri{display:flex;justify-content:space-between;gap:1cm;margin-top:10pt}.ri .n{white-space:nowrap;text-align:right}'
        .'table{width:100%;border-collapse:collapse;margin-top:10pt;font-size:15pt}th,td{border:1px solid #000;padding:2pt 6pt}th{text-align:center}.r{text-align:right;white-space:nowrap}.c{text-align:center}'
        .'.sg{display:flex;justify-content:flex-end;margin-top:22pt}.sg>div{width:8cm;text-align:center}.sgl{position:relative;display:inline-block}'
        .'.paid{display:inline-block;border:3px solid #1e8449;color:#1e8449;font-weight:bold;font-size:20pt;padding:0 12pt;border-radius:6pt;transform:rotate(-6deg)}'
        .'.bar{position:sticky;top:0;background:#333;color:#fff;padding:8px;text-align:center;z-index:9;font:13px Tahoma}.bar button,.bar a{font:14px Tahoma;padding:4px 14px;margin:0 4px}.bar a{color:#fff}'
        .'@media print{body{background:#fff}.sheet{width:auto;min-height:0;margin:0;padding:0;box-shadow:none}.bar{display:none}}'
        .'</style></head><body><div class="bar">'.$bar.'</div><div class="sheet">'.$body.'</div>'.sign_trim_js().'</body></html>';
    exit;
}

/** ใบเสร็จรับเงินของสลิปที่อนุมัติแล้ว */
function rc_html(array $s): string
{
    [$name, $detail] = slip_payer($s);
    $c = sb_cfg();
    $org = array_values(array_filter(array_map('trim', explode("\n", $c['org'])), 'strlen'));
    $items = '';
    $sum = (float) $s['amount'];
    if (str_starts_with((string) $s['owner'], 's')) {
        [$yy, $tt] = array_pad(explode('/', (string) $s['ref']), 2, '');
        $items = '<tr><td class="c">1</td><td>ค่าบำรุงการศึกษา ภาคเรียนที่ '.h($tt).' ปีการศึกษา '.h($yy).'</td><td class="r">'.money($sum).'</td></tr>';
    } else {
        $items = '<tr><td class="c">1</td><td>'.h((string) ($s['title'] ?? '')).'</td><td class="r">'.money($sum).'</td></tr>';
    }
    if (($s['rc_item'] ?? '') !== '') {   // รายการที่แก้ตอนออกใบเสร็จ
        $items = '<tr><td class="c">1</td><td>'.nl2br(h((string) $s['rc_item'])).'</td><td class="r">'.money($sum).'</td></tr>';
    }
    $who = (int) ($s['rc_sign'] ?? 0) ?: (int) ($s['done_by'] ?? 0);
    $wname = $who ? (string) (personnel_options()[$who] ?? q1('SELECT `name` FROM {user} WHERE `id`=?', [$who])['name'] ?? '') : '';
    $sig = $who && ($s['rc_hide'] ?? '') === '' ? sign_center(person_sign_url($who), 46, '-8px', 200) : '';
    return '<div class="rh"><img src="'.h(rpt_logo()).'" alt=""/><div class="o"><b>'.h($org[0] ?? cfg('school_name', '')).'</b><br>'.implode('<br>', array_map('h', array_slice($org, 1)))
        .($c['tel'] !== '' ? '<br>โทร. '.h($c['tel']) : '').'</div><div class="t">ใบเสร็จรับเงิน</div></div>'
        .'<div class="ri"><div>ได้รับเงินจาก <b>'.h($name).'</b>'.($detail !== '' ? '<br>'.nl2br(h($detail)) : '').'</div><div class="n">เลขที่ <b>'.h((string) $s['rc_no']).'</b><br>วันที่ '.th_date((string) $s['rc_date'], ' ').'</div></div>'
        .'<table><tr><th style="width:1.4cm">ลำดับ</th><th>รายการ</th><th style="width:3.6cm">จำนวนเงิน (บาท)</th></tr>'.$items
        .'<tr><td colspan="2" class="c">('.sb_bahttext($sum).')</td><td class="r"><b>'.money($sum).'</b></td></tr></table>'
        .'<div style="margin-top:8pt">ชำระโดย โอนเงินผ่าน QR พร้อมเพย์'.(($s['paid_at'] ?? '') !== '' ? ' เมื่อ '.th_date(substr((string) $s['paid_at'], 0, 10), ' ').' เวลา '.h(substr((string) $s['paid_at'], 11, 5)).' น.' : '')
        .' — ตรวจสอบหลักฐานการชำระเงินแล้ว'.(($s['voided'] ?? '') === '' ? ' <span class="paid" style="margin-left:10pt">ชำระแล้ว</span>' : '').'</div>'
        .'<div class="sg"><div>ลงชื่อ <span class="sgl">........................................'.$sig.'</span> ผู้รับเงิน<br>('.($wname !== '' ? h($wname) : str_repeat('&nbsp;', 30)).')<br>'.nl2br(h((string) ($s['rc_pos'] ?? '') !== '' ? (string) $s['rc_pos'] : 'ฝ่ายการเงิน')).'</div></div>'
        .'<div style="margin-top:14pt;font-size:13pt;color:#555">ใบเสร็จนี้ออกโดยระบบสารสนเทศเมื่อฝ่ายการเงินตรวจสอบหลักฐานการชำระเงินแล้ว</div>'
        .(($s['voided'] ?? '') !== '' ? '<div style="position:relative;height:0"><div style="position:absolute;left:50%;bottom:6cm;transform:translateX(-50%) rotate(-18deg);border:4px solid #C00;color:#C00;font-size:44pt;font-weight:bold;padding:2pt 22pt;opacity:.75;white-space:nowrap">ยกเลิก</div></div>'
            .'<div style="color:#C00;font-weight:bold;margin-top:6pt">รายการนี้ถูกยกเลิกเมื่อ '.th_date(substr((string) $s['voided'], 0, 10), ' ').' (ยืนยันทั้งสองฝ่าย)</div>' : '');
}

function rc_output(array $s, string $bar): void
{
    if (($s['status'] ?? '') !== 'approved') {
        http_response_code(404);
        exit('ยังไม่มีใบเสร็จ');
    }
    pay_print_doc('ใบเสร็จรับเงิน '.$s['rc_no'], rc_html($s), $bar);
}

/* ================================================================ หน้าผู้ดูแล (โมดูลรับชำระเงิน) */

function pay_badge(string $status, array $map): string
{
    $col = ['unpaid' => '#B9770E', 'pending' => '#1F618D', 'paid' => '#1E8449', 'approved' => '#1E8449', 'active' => '#1E8449', 'cancel' => '#7F8C8D', 'void' => '#7B241C', 'rejected' => '#C0392B', 'suspended' => '#C0392B'][$status] ?? '#555';
    return '<span style="display:inline-block;padding:1px 8px;border-radius:10px;font-size:12px;color:#fff;background:'.$col.'">'.h($map[$status] ?? $status).'</span>';
}

function adm_slip(bool $post)
{
    $st = isset(SLIP_STATUS[(string) ($_GET['s'] ?? '')]) ? (string) $_GET['s'] : 'pending';
    $rows = '';
    $i = 0;
    foreach (slip_all() as $id => $s) {
        if (($s['status'] ?? '') !== $st) {
            continue;
        }
        [$name] = slip_payer($s);
        $rows .= zrow([[$i + 1, ' align="center"'], h(substr((string) $s['at'], 0, 16)), (str_starts_with((string) $s['owner'], 's') ? 'นักเรียน: ' : 'ผู้สมัคร: ').h($name), h((string) $s['title']),
            [money($s['amount']), ' align="right"'], pay_badge((string) $s['status'], SLIP_STATUS).(($s['rc_no'] ?? '') !== '' ? ' <span class="gray_12">ใบเสร็จ '.h($s['rc_no']).'</span>' : ''),
            ['<a href="'.h(a_url('slip', '&func=View&id='.rawurlencode($id))).'">ตรวจสอบ</a>', ' align="center"']], $i++);
    }
    $tabs = '';
    foreach (SLIP_STATUS as $k => $l) {
        $tabs .= '<a href="'.h(a_url('slip', '&s='.$k)).'" style="display:inline-block;margin-right:6px;padding:5px 12px;border-radius:4px;border:1px solid #9CD3F2;'.($k === $st ? 'background:#2E86C1;color:#fff' : 'background:#F2FAFF').'">'.h($l).'</a>';
    }
    return ['ตรวจสอบสลิปการชำระเงิน', '<div style="width:983px;margin:0 auto 8px;text-align:left">'.$tabs.'</div>'
        .list_table('สลิปการชำระเงิน — '.SLIP_STATUS[$st], [['#', ' style="width:30px"'], 'ส่งเมื่อ', 'ผู้ชำระ', 'รายการ', 'ยอดเงิน', 'สถานะ', ['', ' style="width:70px"']], $rows, $i.' รายการ')];
}

function adm_slip_View(bool $post)
{
    $id = (string) ($_GET['id'] ?? '');
    $s = slip_get($id);
    if (!$s) {
        return ['ไม่พบสลิป', msg_box('ไม่พบสลิป', false)];
    }
    $err = '';
    if ($post) {
        $act = (string) ($_POST['act'] ?? '');
        if ($act === 'mail' && ($s['status'] ?? '') === 'approved') {
            // ส่งอีเมลแจ้งใบเสร็จ (ซ้ำ/ย้อนหลัง สำหรับใบเสร็จที่ออกก่อนมีระบบส่งอีเมล หรือส่งไม่สำเร็จ)
            slip_receipt_mail($id);
            redirect(a_url('slip', '&func=View&id='.rawurlencode($id)));
        }
        $err = $act === 'approve' ? slip_approve($id, (int) ($_POST['r_pid'] ?? 0), ['pos' => (string) ($_POST['r_pos'] ?? ''), 'hide' => !empty($_POST['r_hide']),
            'date' => (string) ($_POST['rc_date'] ?? ''), 'item' => (string) ($_POST['rc_item'] ?? ''), 'mail' => !empty($_POST['rc_mail'])]) : ($act === 'reject' ? slip_reject($id, (string) ($_POST['reason'] ?? '')) : 'คำสั่งไม่ถูกต้อง');
        if ($err === '') {
            redirect(a_url('slip', '&func=View&id='.rawurlencode($id).'&msg=saved'));
        }
        $s = slip_get($id);
    }
    [$name, $detail] = slip_payer($s);
    $img = h(a_url('slip', '&func=File&id='.rawurlencode($id)));
    $kv = fn($k, $v) => '<tr><td style="padding:5px 10px;width:170px;color:#555;vertical-align:top">'.$k.'</td><td style="padding:5px 0">'.$v.'</td></tr>';
    $info = '<table style="font-size:14px">'.$kv('ผู้ชำระ', '<b>'.h($name).'</b>'.($detail !== '' ? '<br><span class="gray_12">'.nl2br(h($detail)).'</span>' : ''))
        .$kv('รายการ', h((string) $s['title'])).$kv('ยอดที่ต้องชำระ', '<b style="font-size:18px">'.money($s['amount']).'</b> บาท')
        .$kv('วันเวลาที่โอน (ผู้ชำระแจ้ง)', h((string) ($s['paid_at'] ?: '-'))).$kv('หมายเหตุผู้ชำระ', h((string) ($s['note'] ?: '-'))).$kv('ส่งสลิปเมื่อ', h((string) $s['at']))
        .$kv('ชื่อผู้รับเงินที่ต้องตรงกับสลิป', '<b style="color:#C00">'.h(pay_payee()).'</b>')
        .$kv('สถานะ', pay_badge((string) $s['status'], SLIP_STATUS).(($s['reason'] ?? '') !== '' ? ' <span style="color:#C0392B">เหตุผล: '.h($s['reason']).'</span>' : '')
            .(($s['status'] ?? '') === 'approved' ? ' ใบเสร็จเลขที่ <b>'.h($s['rc_no']).'</b> <a href="'.h(a_url('slip', '&func=Receipt&id='.rawurlencode($id))).'" target="_blank">พิมพ์ใบเสร็จ</a>' : ''))
        .(($s['status'] ?? '') === 'approved' ? $kv('อีเมลแจ้งใบเสร็จ', (is_array($s['mailed'] ?? null) ? ($s['mailed'][2] === 'ok' ? '<span style="color:#1E8449">ส่งไปที่ '.h((string) $s['mailed'][1]).' แล้ว</span>' : '<span style="color:#C0392B">ไม่ได้ส่ง: '.h((string) $s['mailed'][2]).'</span>').' <span class="gray_12">'.h((string) $s['mailed'][0]).'</span>' : '<span class="gray_12">ยังไม่เคยส่ง</span>')
            .'<form method="post" action="'.h(a_url('slip', '&func=View&id='.rawurlencode($id))).'" style="display:inline;margin-left:8px"><button type="submit" name="act" value="mail" class="general radius" style="height:24px" onclick="return confirm(\'ส่งอีเมลแจ้งใบเสร็จให้ผู้ชำระ?\')">'.(is_array($s['mailed'] ?? null) ? 'ส่งอีเมลอีกครั้ง' : 'ส่งอีเมลใบเสร็จ').'</button></form>') : '').'</table>';
    $act = ($s['status'] ?? '') === 'pending' ? '<form method="post" action="'.h(a_url('slip', '&func=View&id='.rawurlencode($id))).'" style="margin-top:14px;padding:12px;border:1px dashed #33cc99;border-radius:4px;background:#FCFCFC">'
        .'<div style="margin-bottom:8px;font-size:13px">ตรวจสอบให้ตรงกัน: ยอดเงิน, ชื่อผู้รับเงินปลายทาง, วันเวลาโอน และเลขอ้างอิงในแอปธนาคารของโรงเรียน ก่อนอนุมัติ</div>'
        .slip_rc_fields($s)
        .'<button type="submit" name="act" value="approve" style="padding:6px 18px;background:#1E8449;color:#fff;border:0;border-radius:4px;font-size:14px;cursor:pointer" onclick="return confirm(\'ยืนยันอนุมัติสลิปนี้และออกใบเสร็จ?\')">✓ อนุมัติ และออกใบเสร็จ</button>'
        .' &nbsp; หรือ ไม่ผ่าน เพราะ <input type="text" name="reason" class="general radius grayborder" style="width:280px;height:26px" placeholder="เช่น ยอดเงินไม่ตรง / สลิปไม่ชัด"/>'
        .' <button type="submit" name="act" value="reject" style="padding:6px 14px;background:#C0392B;color:#fff;border:0;border-radius:4px;font-size:14px;cursor:pointer">✗ ไม่ผ่าน</button></form>' : '';
    return ['ตรวจสอบสลิป', ($err !== '' ? msg_box($err, false) : '').'<div style="width:983px;margin:0 auto;display:flex;gap:20px;text-align:left;background:#fff;border:1px solid #ddd;border-radius:4px;padding:16px;box-sizing:border-box">'
        .'<div style="width:330px;flex:none"><a href="'.$img.'" target="_blank"><img src="'.$img.'" alt="สลิป" style="width:330px;max-height:560px;object-fit:contain;border:1px solid #ccc;border-radius:4px;background:#f4f4f4"/></a><div class="gray_12" style="text-align:center">คลิกรูปเพื่อดูขนาดเต็ม</div></div>'
        .'<div style="flex:1">'.$info.$act.'<p style="margin-top:14px"><a href="'.h(a_url('slip', '&s='.$s['status'])).'">« กลับรายการสลิป</a></p></div></div>'];
}

function adm_slip_File(bool $post)
{
    $s = slip_get((string) ($_GET['id'] ?? ''));
    $s ? slip_output($s) : exit('ไม่พบไฟล์');
}

function adm_slip_Receipt(bool $post)
{
    $s = slip_get((string) ($_GET['id'] ?? ''));
    if (!$s) {
        exit('ไม่พบใบเสร็จ');
    }
    rc_output($s, '<button onclick="window.print()">🖨 พิมพ์ / บันทึกเป็น PDF</button><button onclick="history.length>1?history.back():window.close()">กลับ</button>');
}

/** เปิดรับสมัครผู้ซื้อบริการทางหน้าเข้าสู่ระบบหรือไม่ (ค่าเริ่มต้น = เปิด) */
function cust_signup_open(): bool
{
    return md_get('cfg', 'cust_signup') !== '0';
}

function adm_cust(bool $post)
{
    // open=1|0 เปิด/ปิดปุ่มสมัครใช้บริการ (ชื่อพารามิเตอร์อยู่ในรายการที่ mis_csrf_guard ตรวจที่มาของคำขอ)
    if (isset($_GET['open']) && in_array((string) $_GET['open'], ['0', '1'], true)) {
        md_set('cfg', 'cust_signup', '', '', (string) $_GET['open']);
        admin_done('cust', '&s='.rawurlencode((string) ($_GET['s'] ?? '')));
    }
    // toggle=<สถานะ> (ชื่อพารามิเตอร์อยู่ในรายการที่ mis_csrf_guard ตรวจที่มาของคำขอ)
    if (isset($_GET['toggle'], $_GET['id']) && isset(CUST_STATUS[(string) $_GET['toggle']]) && ($c = cust_get((string) $_GET['id']))) {
        $c['status'] = (string) $_GET['toggle'];
        $c['status_by'] = (int) (me()['id'] ?? 0);
        $c['status_at'] = date('Y-m-d H:i:s');
        cust_put($c['id'], $c);
        admin_done('cust', '&s='.rawurlencode((string) ($_GET['s'] ?? '')));
    }
    $st = isset(CUST_STATUS[(string) ($_GET['s'] ?? '')]) ? (string) $_GET['s'] : '';
    $rows = '';
    $i = 0;
    foreach (cust_all() as $id => $c) {
        if ($st !== '' && ($c['status'] ?? '') !== $st) {
            continue;
        }
        $bills = bill_all($id);
        $due = array_sum(array_map(fn($b) => in_array($b['status'] ?? '', ['unpaid', 'pending'], true) ? (float) $b['amount'] : 0, $bills));
        $a = fn($s, $l, $col) => '<a href="'.h(a_url('cust', '&toggle='.$s.'&id='.rawurlencode($id).'&s='.$st)).'" style="color:'.$col.'" onclick="return confirm(\''.$l.' ผู้สมัครนี้?\')">'.$l.'</a>';
        $acts = match ($c['status'] ?? '') {
            'pending' => $a('active', 'อนุมัติ', '#1E8449').' | '.$a('rejected', 'ไม่อนุมัติ', '#C0392B'),
            'active' => $a('suspended', 'ระงับ', '#C0392B'),
            default => $a('active', 'เปิดใช้งาน', '#1E8449'),
        };
        $rows .= zrow([[$i + 1, ' align="center"'], '<b>'.h(cust_label($c)).'</b><br><span class="gray_12">'.h((string) ($c['email'] ?? '')).' · '.h((string) ($c['phone'] ?? '')).'</span>',
            h(mb_substr((string) ($c['interest'] ?? ''), 0, 60)), h(substr((string) ($c['created'] ?? ''), 0, 16)), pay_badge((string) ($c['status'] ?? ''), CUST_STATUS),
            [money($due), ' align="right"'], [$acts.' | '.edit_link(a_url('cust', '&func=Edit&id='.rawurlencode($id))), ' align="center" style="white-space:nowrap"']], $i++);
    }
    $tabs = '<a href="'.h(a_url('cust')).'" style="display:inline-block;margin-right:6px;padding:5px 12px;border-radius:4px;border:1px solid #9CD3F2;'.($st === '' ? 'background:#2E86C1;color:#fff' : 'background:#F2FAFF').'">ทั้งหมด</a>';
    foreach (CUST_STATUS as $k => $l) {
        $tabs .= '<a href="'.h(a_url('cust', '&s='.$k)).'" style="display:inline-block;margin-right:6px;padding:5px 12px;border-radius:4px;border:1px solid #9CD3F2;'.($k === $st ? 'background:#2E86C1;color:#fff' : 'background:#F2FAFF').'">'.h($l).'</a>';
    }
    return ['ผู้สมัคร / ผู้ซื้อบริการ', '<p style="width:983px;margin:0 auto 8px;text-align:left" class="gray_12">ผู้สมัครลงทะเบียนเองที่หน้าระบบนักเรียน (ลิงก์ "สมัครใช้บริการ") — อนุมัติแล้วเข้าระบบด้วยอีเมลหรือเบอร์โทร เห็นเฉพาะหน้าการเงิน สัญญา และใบเสร็จของตนเอง</p>'
        .(cust_signup_open()
            ? '<div style="width:983px;box-sizing:border-box;margin:0 auto 10px;text-align:left;padding:10px 14px;border:1px solid #A9DFBF;background:#EAFAF1;border-radius:4px"><b style="color:#1E8449">✓ ปุ่มสมัครใช้บริการ: เปิดอยู่</b> — ผู้สมัครใหม่กดสมัครได้ที่หน้าเข้าสู่ระบบนักเรียน &nbsp;<a href="'.h(a_url('cust', '&open=0&s='.$st)).'" onclick="return confirm(\'ปิดปุ่มสมัครใช้บริการ? ผู้สมัครใหม่จะสมัครไม่ได้ (ผู้ที่มีบัญชีแล้วยังเข้าระบบได้ตามปกติ)\')" style="display:inline-block;padding:4px 12px;border-radius:4px;background:#C0392B;color:#fff">ปิดปุ่มสมัคร</a></div>'
            : '<div style="width:983px;box-sizing:border-box;margin:0 auto 10px;text-align:left;padding:10px 14px;border:1px solid #F5B7B1;background:#FDEDEC;border-radius:4px"><b style="color:#C0392B">✕ ปุ่มสมัครใช้บริการ: ปิดอยู่</b> — หน้าเข้าสู่ระบบไม่แสดงปุ่มสมัคร และหน้าสมัครจะแจ้งว่าปิดรับสมัคร &nbsp;<a href="'.h(a_url('cust', '&open=1&s='.$st)).'" style="display:inline-block;padding:4px 12px;border-radius:4px;background:#1E8449;color:#fff">เปิดปุ่มสมัคร</a></div>')
        .'<div style="width:983px;margin:0 auto 8px;text-align:left">'.$tabs.'</div>'
        .list_table('ผู้สมัคร / ผู้ซื้อบริการ', [['#', ' style="width:30px"'], 'ชื่อ / หน่วยงาน', 'บริการที่สนใจ', 'สมัครเมื่อ', 'สถานะ', 'ค้างชำระ', ['', ' style="width:170px"']], $rows, $i.' ราย',
            btn('เพิ่มผู้ซื้อ / ผู้สมัคร', a_url('cust', '&func=Edit'), 'add')), head_btn('เพิ่ม', a_url('cust', '&func=Edit'), 'add')];
}

function adm_cust_Edit(bool $post)
{
    $id = (string) ($_GET['id'] ?? '');
    $c = $id !== '' ? cust_get($id) : null;
    if ($id !== '' && !$c) {
        return ['ไม่พบผู้สมัคร', msg_box('ไม่พบผู้สมัคร', false)];
    }
    $c = $c ?? ['status' => 'active'];
    $err = '';
    if ($post) {
        [$d, $err] = cust_form_read($c, $id, true);
        if ($err === '') {
            $id = $id !== '' ? $id : new_id();
            $d['created'] ??= date('Y-m-d H:i:s');
            cust_put($id, $d);
            if ((string) ($_POST['password'] ?? '') !== '') {
                pw_flash((string) $d['name'], (string) $d['email'], (string) $_POST['password']);
            }
            admin_done('cust');
        }
        $c = $d + $c;
    }
    $v = fn($k) => (string) ($c[$k] ?? '');
    $rows = [['ชื่อ-นามสกุล ผู้ติดต่อ', inp('name', $v('name'), 320), true], ['หน่วยงาน / บริษัท / ร้าน', inp('org', $v('org'), 420), false],
        ['ที่อยู่', txt('address', $v('address'), 520), false], ['เลขประจำตัวผู้เสียภาษี / บัตรประชาชน', inp('taxid', $v('taxid'), 200), false],
        ['อีเมล (ใช้เข้าระบบ)', inp('email', $v('email'), 300, 'email'), true], ['เบอร์โทรศัพท์ (ใช้เข้าระบบได้)', inp('phone', $v('phone'), 200), true],
        ['บริการที่สนใจ / หมายเหตุ', txt('interest', $v('interest'), 520), false], ['สถานะ', sel('status', CUST_STATUS, $v('status') ?: 'active'), false],
        ['รหัสผ่านใหม่', pw_inp('password', 'placeholder="'.($id !== '' ? 'เว้นว่างถ้าไม่เปลี่ยน' : 'อย่างน้อย 8 ตัวอักษร').'"'), $id === '']];
    $billLink = $id !== '' ? '<p style="width:983px;margin:8px auto;text-align:left"><a href="'.h(a_url('bill', '&c='.rawurlencode($id))).'">ดูยอดที่ต้องชำระของผู้สมัครนี้ »</a></p>' : '';
    return [$id !== '' ? 'แก้ไขผู้สมัคร' : 'เพิ่มผู้สมัคร', ($err !== '' ? msg_box($err, false) : '').admin_form($id !== '' ? 'แก้ไขข้อมูลผู้สมัคร' : 'เพิ่มผู้สมัคร', a_url('cust', '&func=Edit&id='.rawurlencode($id)), $rows, a_url('cust')).$billLink];
}

/** อ่านฟอร์มข้อมูลผู้สมัคร: [ข้อมูล, ข้อความผิดพลาด] (ใช้ทั้งหน้าสมัครและหน้าแอดมิน) */
function cust_form_read(array $old, string $id, bool $admin): array
{
    $g = fn($k, $n = 200) => mb_substr(trim(str_replace("\r", '', (string) ($_POST[$k] ?? ''))), 0, $n);
    $d = $old;
    foreach (['name' => 120, 'org' => 160, 'address' => 400, 'taxid' => 20, 'interest' => 500] as $k => $n) {
        $d[$k] = $g($k, $n);
    }
    $d['email'] = cust_login_key($g('email', 120));
    $d['phone'] = preg_replace('/\D/', '', $g('phone', 20));
    $d['taxid'] = preg_replace('/\D/', '', $d['taxid']);
    if ($admin) {
        $d['status'] = isset(CUST_STATUS[(string) ($_POST['status'] ?? '')]) ? (string) $_POST['status'] : ($old['status'] ?? 'active');
    }
    $pw = (string) ($_POST['password'] ?? '');
    if ($d['name'] === '') {
        return [$d, 'กรุณากรอกชื่อ-นามสกุลผู้ติดต่อ'];
    }
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
        return [$d, 'รูปแบบอีเมลไม่ถูกต้อง'];
    }
    if (strlen($d['phone']) < 9 || strlen($d['phone']) > 10) {
        return [$d, 'เบอร์โทรศัพท์ต้องมี 9-10 หลัก'];
    }
    if (cust_taken($d['email'], $d['phone'], $id)) {
        return [$d, 'อีเมลหรือเบอร์โทรศัพท์นี้ถูกใช้สมัครแล้ว'];
    }
    if ($pw !== '' || $id === '') {
        if (strlen($pw) < 8) {
            return [$d, 'รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร'];
        }
        if (!$admin && $pw !== (string) ($_POST['password2'] ?? '')) {
            return [$d, 'ยืนยันรหัสผ่านไม่ตรงกัน'];
        }
        $d['pw'] = password_hash($pw, PASSWORD_DEFAULT);
    }
    return [$d, ''];
}

function adm_bill(bool $post)
{
    if (isset($_GET['cancel']) && ($b = bill_get((string) $_GET['cancel'])) && in_array($b['status'] ?? '', ['unpaid'], true)) {
        $b['status'] = 'cancel';
        bill_put($b['id'], $b);
        admin_done('bill');
    }
    // ลบ: เฉพาะยอดที่ยังไม่ชำระ (del=<id> ตรวจที่มาของคำขอโดย mis_csrf_guard)
    if (isset($_GET['del']) && ($b = bill_get((string) $_GET['del'])) && bill_deletable($b)) {
        q('DELETE FROM {mis_data} WHERE `kind`=? AND `r1`=?', ['bill', (string) $b['id']]);
        // สลิปที่ผูกกับรายการนี้ (ไม่ผ่านการตรวจ/ค้าง) ลบด้วย ไม่ให้ค้างในประวัติของผู้สมัคร
        foreach (slip_all('c'.($b['cid'] ?? '')) as $sid => $sl) {
            if ((string) ($sl['ref'] ?? '') === (string) $b['id'] && ($sl['status'] ?? '') !== 'approved') {
                $f = (string) ($sl['file'] ?? '');
                if (preg_match('/^[0-9a-f]{24}\.(jpg|png|webp|pdf)$/', $f) && is_file(ROOT_PATH.'datas/private/slip/'.$f)) {
                    @unlink(ROOT_PATH.'datas/private/slip/'.$f);
                }
                q('DELETE FROM {mis_data} WHERE `kind`=? AND `r1`=?', ['slip', (string) $sid]);
            }
        }
        admin_done('bill');
    }
    $verr = '';
    $bmsg = '';
    if (isset($_GET['issued'], $_GET['note']) && !$post) {
        [$bn, $bd] = [(string) $_GET['note'], preg_replace('/\D/', '', (string) $_GET['issued'])];
        $bmsg = msg_box(h((string) $bn).((string) $bd !== '' ? ' — <a href="'.h(a_url('sb_letter', '&func=Print&id='.rawurlencode((string) $bd))).'" target="_blank">ดู / พิมพ์ใบแจ้งหนี้</a>' : ''));
    }
    if ($post && isset($_POST['bill_act'])) {
        $bid = (string) ($_POST['id'] ?? '');
        if ($_POST['bill_act'] === 'make') {
            [$doc, $e] = bill_make_invoice($bid, (int) ($_POST['sign_pid'] ?? 0));
            $bmsg = $e === '' ? msg_box('สร้างใบแจ้งหนี้แล้ว — <a href="'.h(a_url('sb_letter', '&func=Print&id='.rawurlencode($doc))).'" target="_blank">ดู / พิมพ์</a> · <a href="'.h(a_url('sb_letter', '&func=Edit&id='.rawurlencode($doc))).'">แก้ไข</a>') : msg_box(h($e), false);
        } elseif ($_POST['bill_act'] === 'notify') {
            [$ok, $m] = bill_notify($bid, (int) ($_POST['sign_pid'] ?? 0));
            $bmsg = msg_box(h($m), $ok);
        }
    }
    if ($post && isset($_POST['void_act'])) {
        $verr = bill_void_action((string) ($_POST['id'] ?? ''), 'school', (string) $_POST['void_act'], (string) ($_POST['reason'] ?? ''));
        if ($verr === '') {
            admin_done('bill');
        }
    }
    $vform = fn(string $id, string $act, string $label, string $col, string $ask) => '<form method="post" action="'.h(a_url('bill')).'" style="display:inline;margin:0" onsubmit="'.h($ask).'">'
        .'<input type="hidden" name="id" value="'.h($id).'"/><input type="hidden" name="void_act" value="'.h($act).'"/><input type="hidden" name="reason" value=""/>'
        .'<a href="javascript:void(0)" onclick="var f=this.parentNode;if(f.onsubmit()!==false)f.submit();" style="color:'.$col.';white-space:nowrap">'.h($label).'</a></form>';
    $cf = (string) ($_GET['c'] ?? '');
    $st = isset(BILL_STATUS[(string) ($_GET['s'] ?? '')]) ? (string) $_GET['s'] : '';
    $custs = cust_all();
    $rows = '';
    $i = 0;
    $sum = 0.0;
    $need = in_array($_GET['need'] ?? '', ['doc', 'mail'], true) ? (string) $_GET['need'] : '';
    $cntDoc = $cntMail = 0;
    foreach (bill_all($cf !== '' ? $cf : null) as $b) {
        $nd = bill_needs($b);
        $cntDoc += $nd['doc'] ? 1 : 0;
        $cntMail += $nd['mail'] ? 1 : 0;
    }
    foreach (bill_all($cf !== '' ? $cf : null) as $id => $b) {
        if ($st !== '' && ($b['status'] ?? '') !== $st) {
            continue;
        }
        if ($need !== '' && !bill_needs($b)[$need]) {
            continue;
        }
        $sum += (float) $b['amount'];
        $c = $custs[(string) ($b['cid'] ?? '')] ?? null;
        $rows .= zrow([[$i + 1, ' align="center"'], $c ? h(cust_label($c)) : '<span class="gray_12">-</span>', h((string) $b['title']).(($b['contract'] ?? '') !== '' ? ' <span class="gray_12">(ตามสัญญา)</span>' : ''),
            [($b['due'] ?? '') !== '' ? th_date((string) $b['due'], ' ') : '-', ' style="white-space:nowrap"'], [money($b['amount']), ' align="right"'], pay_badge((string) ($b['status'] ?? ''), BILL_STATUS),
            [(($b['status'] ?? '') === 'unpaid' ? edit_link(a_url('bill', '&func=Edit&id='.rawurlencode($id))).' <a href="'.h(a_url('bill', '&cancel='.rawurlencode($id))).'" style="color:#C0392B" onclick="return confirm(\'ยกเลิกยอดนี้?\')">ยกเลิก</a>' : '')
                .(bill_deletable($b) ? ' '.del_link(a_url('bill', '&del='.rawurlencode($id))) : '')
                .(($b['slip'] ?? '') !== '' ? '<a href="'.h(a_url('slip', '&func=View&id='.rawurlencode((string) $b['slip']))).'">สลิป/ใบเสร็จ</a>' : '')
                .bill_void_cell($id, $b, $vform).bill_doc_cell($id, $b), ' align="center" style="white-space:nowrap"']], $i++);
    }
    $cOpts = ['' => '- ผู้สมัครทุกราย -'];
    foreach ($custs as $k => $c) {
        $cOpts[$k] = cust_label($c);
    }
    $filter = pick_form('bill', ['c' => ['ผู้สมัคร', $cOpts, $cf], 's' => ['สถานะ', ['' => '- ทุกสถานะ -'] + BILL_STATUS, $st]]);
    $q = ($cf !== '' ? '&c='.rawurlencode($cf) : '');
    $banner = ($cntDoc || $cntMail)
        ? '<div style="width:983px;box-sizing:border-box;margin:0 auto 10px;text-align:left;padding:10px 14px;border:1px solid #E6B0AA;border-left:5px solid #C0392B;background:#FDEDEC;border-radius:4px;font-size:14px">'
            .'<b style="color:#922B21"><i class="fa fa-exclamation-triangle"></i> รายการรอชำระที่ยังไม่ได้ดำเนินการ</b><br>'
            .($cntDoc ? '<a href="'.h(a_url('bill', $q.'&need=doc')).'" style="color:#C0392B;margin-right:18px">ยังไม่สร้างเอกสาร (ใบแจ้งหนี้) <b>'.$cntDoc.'</b> รายการ</a>' : '')
            .($cntMail ? '<a href="'.h(a_url('bill', $q.'&need=mail')).'" style="color:#B9770E;margin-right:18px">ยังไม่ส่งอีเมลแจ้งผู้สมัคร <b>'.$cntMail.'</b> รายการ</a>' : '')
            .($need !== '' ? '<a href="'.h(a_url('bill', $q)).'" style="font-size:12px">แสดงทั้งหมด</a>' : '').'</div>'
        : '<div style="width:983px;box-sizing:border-box;margin:0 auto 10px;text-align:left;padding:8px 14px;border-left:5px solid #1E8449;background:#EAFAF1;border-radius:4px;font-size:13px;color:#1E8449"><i class="fa fa-check-circle"></i> รายการรอชำระทุกรายการสร้างเอกสารและส่งอีเมลแจ้งผู้สมัครแล้ว</div>';
    $mc = mail_cfg();
    $mailNote = $mc['host'] === '' ? '<div style="width:983px;margin:0 auto 8px;text-align:left;font-size:12px;color:#B9770E">ยังไม่ได้ตั้งค่าอีเมล — ปุ่ม "ส่งแจ้งเตือน" จะแจ้งเตือนในหน้าผู้สมัครได้ แต่ยังส่งอีเมลไม่ได้ <a href="'.h(a_url('mail_cfg')).'">ตั้งค่าอีเมลส่งเอกสาร</a></div>' : '';
    return ['ยอดที่ต้องชำระ', bill_issue_modal().$bmsg.$banner.$mailNote.($verr !== '' ? msg_box(h($verr), false) : '').$filter.list_table('ยอดที่ต้องชำระของผู้สมัคร/ผู้ซื้อบริการ', [['#', ' style="width:30px"'], 'ผู้สมัคร', 'รายการ', 'กำหนดชำระ', 'ยอดเงิน', 'สถานะ', ['', ' style="width:110px"']], $rows,
        $i.' รายการ รวม '.money($sum).' บาท', btn('กำหนดยอดที่ต้องชำระ', a_url('bill', '&func=Edit'), 'add')), head_btn('เพิ่ม', a_url('bill', '&func=Edit'), 'add')];
}

/** สิ่งที่ยังไม่ได้ทำของยอดรอชำระ: ['doc' => ยังไม่สร้างเอกสาร, 'mail' => ยังไม่ส่งอีเมล (หรือส่งไม่สำเร็จ)] */
function bill_needs(array $b): array
{
    if (($b['status'] ?? '') !== 'unpaid') {
        return ['doc' => false, 'mail' => false];
    }
    $doc = (string) ($b['invoice'] ?? '');
    $sent = false;
    foreach ((array) ($b['notified'] ?? []) as $n) {
        $sent = $sent || (($n[1] ?? '') === 'ok');
    }
    return ['doc' => $doc === '' || !(function_exists('sb_doc') && sb_doc($doc)), 'mail' => !$sent];
}

/** ปุ่มสร้างใบแจ้งหนี้อัตโนมัติ / ส่งแจ้งเตือนผู้สมัคร (หน้าแอดมิน) */
function bill_doc_cell(string $id, array $b): string
{
    $f = fn(string $act, string $label, string $col, string $ask = '') => '<form method="post" action="'.h(a_url('bill')).'" style="display:inline;margin:0"'.($ask !== '' ? ' onsubmit="return confirm('.h(json_encode($ask, JSON_UNESCAPED_UNICODE)).')"' : '').'>'
        .'<input type="hidden" name="id" value="'.h($id).'"/><input type="hidden" name="bill_act" value="'.$act.'"/><input type="hidden" name="sign_pid" class="bsign" value="0"/><button type="submit" style="font-size:11px;padding:1px 6px;margin:2px 1px;cursor:pointer;color:'.$col.'">'.h($label).'</button></form>';
    $doc = (string) ($b['invoice'] ?? '');
    $has = $doc !== '' && function_exists('sb_doc') && sb_doc($doc);
    $nd = bill_needs($b);
    $warn = ($nd['doc'] ? '<span style="display:inline-block;background:#C0392B;color:#fff;border-radius:8px;padding:0 6px;font-size:10px;margin:1px">ยังไม่สร้างเอกสาร</span>' : '')
        .($nd['mail'] ? '<span style="display:inline-block;background:#B9770E;color:#fff;border-radius:8px;padding:0 6px;font-size:10px;margin:1px">ยังไม่ส่งอีเมล</span>' : '');
    $o = ($warn !== '' ? '<div>'.$warn.'</div>' : '').'<div style="margin-top:3px">'.($has ? '<a href="'.h(a_url('sb_letter', '&func=Print&id='.rawurlencode($doc))).'" target="_blank" style="font-size:11px">ใบแจ้งหนี้</a>' : '');
    if (($b['status'] ?? '') === 'unpaid') {
        // เปิดหน้ากรอก/ตรวจรายละเอียดก่อนสร้างหรือส่ง
        $lk = fn($mode, $label, $col) => '<a class="bill-issue" href="'.h(a_url('bill', '&func=Issue&id='.rawurlencode($id).'&mode='.$mode)).'" style="display:inline-block;font-size:11px;padding:1px 6px;margin:2px 1px;border:1px solid #bbb;border-radius:3px;background:#f6f6f6;color:'.$col.';text-decoration:none">'.$label.'</a>';
        $o .= ($has ? '' : $lk('make', 'สร้างเอกสารอัตโนมัติ', '#1F618D')).$lk('notify', 'ส่งแจ้งเตือน', '#1E8449');
    }
    $n = (array) ($b['notified'] ?? []);
    if ($n) {
        [$at, $r] = $n[count($n) - 1];
        $o .= '<div style="font-size:10px;color:'.($r === 'ok' ? '#1E8449' : '#C0392B').';white-space:normal">แจ้งเตือนล่าสุด '.h(substr((string) $at, 0, 16)).($r === 'ok' ? ' (อีเมลแล้ว)' : ' (อีเมลไม่สำเร็จ)').'</div>';
    }
    return $o.'</div>';
}

/** ช่องจัดการการยกเลิกยอดที่ชำระแล้ว (หน้าแอดมิน) */
function bill_void_cell(string $id, array $b, callable $vform): string
{
    $st = (string) ($b['status'] ?? '');
    if ($st === 'void') {
        return '<div style="font-size:11px;color:#7B241C;white-space:normal">ยกเลิกเมื่อ '.h(substr((string) ($b['void']['ok_at'] ?? ''), 0, 16)).'<br>เหตุผล: '.h((string) ($b['void']['reason'] ?? '')).'</div>';
    }
    if ($st !== 'paid') {
        return $st === 'pending' ? '<div style="font-size:11px;color:#888;white-space:normal">ตรวจสลิปก่อน (อนุมัติ/ไม่อนุมัติ)</div>' : '';
    }
    $req = (array) ($b['void'] ?? []);
    if (!$req) {
        return '<div style="margin-top:3px">'.$vform($id, 'request', 'ขอยกเลิก (ชำระแล้ว)', '#C0392B',
            "var r=prompt('เหตุผลที่ขอยกเลิกรายการที่ชำระแล้ว (ผู้สมัครต้องยืนยันก่อนจึงจะยกเลิก)');if(!r)return false;this.elements.reason.value=r;return true;").'</div>';
    }
    if (($req['by'] ?? '') === 'school') {
        return '<div style="font-size:11px;color:#B9770E;white-space:normal;margin-top:3px">ขอยกเลิกแล้ว รอผู้สมัครยืนยัน<br>“'.h((string) $req['reason']).'”</div>'
            .$vform($id, 'withdraw', 'ถอนคำขอ', '#555', "return confirm('ถอนคำขอยกเลิก?');");
    }
    return '<div style="font-size:11px;color:#C0392B;white-space:normal;margin-top:3px"><b>ผู้สมัครขอยกเลิก</b><br>“'.h((string) $req['reason']).'”</div>'
        .$vform($id, 'confirm', 'ยืนยันยกเลิก', '#C0392B', "return confirm('ยืนยันยกเลิกรายการที่ชำระแล้วนี้? (ใบเสร็จจะถูกประทับว่ายกเลิก)');").' · '
        .$vform($id, 'reject', 'ไม่ยืนยัน', '#555', "var r=prompt('เหตุผลที่ไม่ยืนยัน (ไม่บังคับ)','');if(r===null)return false;this.elements.reason.value=r;return true;");
}

function adm_bill_Edit(bool $post)
{
    $id = (string) ($_GET['id'] ?? '');
    $b = $id !== '' ? bill_get($id) : null;
    if ($id !== '' && (!$b || ($b['status'] ?? '') !== 'unpaid')) {
        return ['แก้ไขยอด', msg_box('แก้ไขได้เฉพาะยอดที่ยังรอชำระ', false)];
    }
    $custs = array_filter(cust_all(), fn($c) => ($c['status'] ?? '') === 'active' || ($b && $c['id'] === ($b['cid'] ?? '')));
    $err = '';
    if ($post) {
        $cid = (string) ($_POST['cid'] ?? '');
        $amt = round((float) str_replace(',', '', (string) ($_POST['amount'] ?? '0')), 2);
        $due = be_date_to_iso(trim((string) ($_POST['due'] ?? '')), '');
        $title = mb_substr(trim((string) ($_POST['title'] ?? '')), 0, 200);
        if (!isset($custs[$cid])) {
            $err = 'กรุณาเลือกผู้สมัคร (ที่อนุมัติแล้ว)';
        } elseif ($title === '' || $amt <= 0) {
            $err = 'กรุณากรอกรายการและยอดเงินที่มากกว่า 0';
        } else {
            bill_put($id !== '' ? $id : new_id(), ['cid' => $cid, 'title' => $title, 'amount' => $amt, 'due' => $due, 'contract' => $b['contract'] ?? '', 'status' => 'unpaid',
                'created' => $b['created'] ?? date('Y-m-d H:i:s'), 'by' => (int) (me()['id'] ?? 0)]);
            admin_done('bill', '&c='.rawurlencode($cid));
        }
    }
    $b = $b ?? ['cid' => (string) ($_GET['c'] ?? ''), 'due' => date('Y-m-d')];
    $opts = ['' => '- เลือกผู้สมัคร -'];
    foreach ($custs as $k => $c) {
        $opts[$k] = cust_label($c);
    }
    $rows = [['ผู้สมัคร / ผู้ซื้อบริการ', sel('cid', $opts, (string) ($_POST['cid'] ?? $b['cid'] ?? ''), 'style="width:420px"'), true],
        ['รายการ', inp('title', (string) ($_POST['title'] ?? $b['title'] ?? ''), 520), true],
        ['ยอดเงิน (บาท)', inp('amount', (string) ($_POST['amount'] ?? $b['amount'] ?? ''), 140), true],
        ['กำหนดชำระ', inp('due', ($b['due'] ?? '') !== '' ? iso_to_be((string) $b['due']) : '', 120, 'text', 'placeholder="วว/ดด/ปปปป"'), false]];
    return [$id !== '' ? 'แก้ไขยอดที่ต้องชำระ' : 'กำหนดยอดที่ต้องชำระ', ($err !== '' ? msg_box($err, false) : '').admin_form('ยอดที่ต้องชำระ', a_url('bill', '&func=Edit&id='.rawurlencode($id)), $rows, a_url('bill'))
        .'<p style="width:983px;margin:8px auto;text-align:left" class="gray_12">ยอดตามสัญญารายเดือน/รายปี: ออกหนังสือสัญญาที่งานสารบรรณ แล้วกด "สร้างยอดชำระตามสัญญา" ในทะเบียนหนังสือ ระบบจะสร้างยอดทุกงวดให้</p>'];
}
