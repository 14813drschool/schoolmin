<?php
/**
 * mis/app/saraban.php
 * งานสารบรรณ (โมดูลบริหารงานทั่วไป): ออกหนังสือราชการ + ทะเบียนหนังสือส่ง
 * รูปแบบตามระเบียบสำนักนายกรัฐมนตรีว่าด้วยงานสารบรรณ พ.ศ. ๒๕๒๖ และที่แก้ไขเพิ่มเติม
 *   หนังสือภายนอก / บันทึกข้อความ (หนังสือภายใน) / หนังสือประทับตรา / คำสั่ง / ประกาศ / หนังสือรับรอง / คำร้อง
 *   ใบเสนอราคา (ในนามโรงเรียน หรือในนามร้านค้า/ผู้ขาย) ตารางรายการ VAT ๗% (ไม่มี/รวมแล้ว/บวกเพิ่ม) จำนวนเงินตัวอักษร
 *   ชั้นความเร็ว ปกติ / ด่วน / ด่วนมาก / ด่วนที่สุด (ตัวอักษรสีแดง ๓๒ พอยท์)
 *   กระดาษ A4 ขอบบน ๒.๕ ซม. (หน้าแรกครุฑห่างขอบบน ๑.๕ ซม.) ซ้าย ๓ ซม. ขวา ๒ ซม. ล่าง ๒ ซม.
 *   ฟอนต์ TH Sarabun New ๑๖ พอยท์ ย่อหน้า ๒.๕ ซม. ครุฑสูง ๓ ซม. (บันทึกข้อความ ๑.๕ ซม.)
 *   เลขหน้าตั้งแต่หน้า ๒ กึ่งกลางด้านบน "- ๒ -"
 * ข้อมูล: {mis_data} kind=sb_doc (r1=id, r2=ปี พ.ศ.), kind=sb_cfg (r1=main)
 * ตราครุฑ: datas/school/garuda.(png|jpg|gif) อัปโหลดที่ "ตั้งค่างานสารบรรณ"
 */
defined('MIS') or exit;

/** ประเภทหนังสือ => [ชื่อ, ทะเบียนเลขที่ (ใช้เลขชุดเดียวกัน)] */
const SB_TYPES = [
    'ext' => ['หนังสือภายนอก', 'out'],
    'memo' => ['บันทึกข้อความ (หนังสือภายใน)', 'memo'],
    'stamp' => ['หนังสือประทับตรา', 'out'],
    'order' => ['คำสั่ง', 'order'],
    'announce' => ['ประกาศ', 'announce'],
    'cert' => ['หนังสือรับรอง', 'out'],
    'petition' => ['คำร้อง', ''],
    'quote' => ['ใบเสนอราคา', 'quote'],
    'invoice' => ['ใบแจ้งหนี้', 'invoice'],
    'contract' => ['หนังสือสัญญา', 'contract'],
];

const CT_PLANS = ['month' => 'รายเดือน', 'year' => 'รายปี', 'once' => 'ครั้งเดียว'];

const SB_VAT = ['none' => 'ไม่มีภาษีมูลค่าเพิ่ม', 'incl' => 'ราคารวมภาษีมูลค่าเพิ่ม ๗% แล้ว', 'excl' => 'บวกภาษีมูลค่าเพิ่ม ๗% เพิ่ม'];

const SB_URGENCY = ['' => 'ปกติ', 'ด่วน' => 'ด่วน', 'ด่วนมาก' => 'ด่วนมาก', 'ด่วนที่สุด' => 'ด่วนที่สุด'];

/** ช่องในฟอร์มที่แต่ละประเภทใช้ */
const SB_FIELDS = [
    'no' => ['ext', 'memo', 'stamp', 'order', 'announce', 'cert', 'quote', 'invoice', 'contract'],
    'urgency' => ['ext', 'memo', 'stamp'],
    'org' => ['ext', 'cert'],
    'memo_org' => ['memo'],
    'org_name' => ['stamp', 'order', 'announce'],
    'place' => ['petition', 'contract'],
    'title' => ['ext', 'memo', 'order', 'announce', 'petition', 'quote', 'invoice', 'contract'],
    'to' => ['ext', 'memo', 'stamp', 'petition', 'quote', 'invoice'],
    'ref' => ['ext'],
    'encl' => ['ext'],
    'closing' => ['ext'],
    'sign_pid' => ['ext', 'memo', 'order', 'announce', 'cert', 'quote', 'invoice', 'contract'],
    'sign_name' => ['ext', 'memo', 'order', 'announce', 'cert', 'quote', 'invoice', 'contract'],
    'sign_pos' => ['ext', 'memo', 'order', 'announce', 'cert', 'quote', 'invoice', 'contract'],
    'sender' => ['petition'],
    'approve' => ['petition'],
    'dept' => ['ext', 'stamp'],
    'tel' => ['ext', 'stamp'],
    'fax' => ['ext', 'stamp'],
    'email' => ['ext', 'stamp'],
    'cc' => ['ext'],
    'q_issuer' => ['quote'],
    'q_vendor' => ['quote', 'invoice'],
    'q_cust' => ['quote', 'invoice'],
    'q_items' => ['quote', 'invoice'],
    'q_vat' => ['quote', 'invoice'],
    'inv_cust' => ['invoice'],
    'inv_due' => ['invoice'],
    'inv_pay' => ['invoice'],
    'inv_qr' => ['invoice'],
    'q_valid' => ['quote'],
    'q_deliver' => ['quote'],
    'q_plans' => ['quote'],
    'ct_cust' => ['contract'],
    'ct_logo' => ['ext', 'memo', 'stamp', 'order', 'announce', 'cert', 'petition', 'quote', 'invoice', 'contract'], // ติ๊กเปิด/ปิดตรา (ครุฑ / โลโก้โรงเรียน)
    'ct_a' => ['contract'],
    'ct_la' => ['contract'],
    'ct_b' => ['contract'],
    'ct_b_rep' => ['contract'],
    'ct_b_pos' => ['contract'],
    'ct_lb' => ['contract'],
    'ct_plan' => ['contract'],
    'ct_amount' => ['contract'],
    'ct_periods' => ['contract'],
    'ct_from' => ['contract'], // สัญญานี้เริ่มที่งวดที่เท่าไร (เว้นว่าง = งวดที่ 1)
    'ct_start' => ['contract'],
    'ct_w' => ['contract'],
    'ct_ws1' => ['contract'],
    'ct_ws2' => ['contract'],
];

/* ================================================================ ค่าตั้ง */

function sb_cfg(): array
{
    static $c = null;
    if ($c !== null) {
        return $c;
    }
    $saved = json_decode((string) md_get('sb_cfg', 'main'), true) ?: [];
    foreach (['org', 'memo_org', 'org_name', 'sign_pos', 'approve'] as $k) {
        if (isset($saved[$k]) && is_string($saved[$k])) {
            $saved[$k] = school_name_fix_text($saved[$k]); // ชื่อโรงเรียนขึ้นต้นด้วย "โรงเรียน" เสมอ
        }
    }
    return $c = $saved + sb_cfg_default();
}

function sb_cfg_default(): array
{
    $school = (string) cfg('school_name', 'โรงเรียนดรุณราษฎร์วิทยา');
    $no = trim((string) cfg('addr_no', ''));
    $moo = trim((string) cfg('addr_moo', ''));
    $tb = trim((string) cfg('addr_tambon', ''));
    $am = trim((string) cfg('addr_amphoe', ''));
    $pv = trim((string) cfg('addr_province', ''));
    $zip = trim((string) cfg('addr_zip', ''));
    if ($no.$tb.$am.$pv === '') {
        // ค่าเริ่มต้นตามที่อยู่โรงเรียนในระบบเดิม (ยังไม่ได้ตั้งค่าข้อมูลโรงเรียน)
        [$no, $moo, $tb, $am, $pv, $zip] = ['7', '3', 'เวียงพางคำ', 'แม่สาย', 'เชียงราย', '57130'];
    }
    $l1 = trim($no.($moo !== '' ? ' หมู่ '.$moo : '').($tb !== '' ? ' ตำบล'.$tb : ''));
    $l2 = trim(($am !== '' ? 'อำเภอ'.$am : '').($pv !== '' ? ' จังหวัด'.$pv : '').($zip !== '' ? ' '.$zip : ''));
    $phone = trim((string) cfg('phone', '')) ?: '0 5373 1268';
    $dir = function_exists('rpt_signer') ? rpt_signer('ผู้อำนวยการ') : '';
    return [
        'fmt_out' => '{n}/{y}', 'fmt_memo' => '{n}/{y}', 'fmt_order' => '{n}/{y}', 'fmt_announce' => '', 'fmt_quote' => '{n}/{y}', 'fmt_invoice' => '{n}/{y}', 'fmt_contract' => '{n}/{y}',
        'org' => implode("\n", array_filter([$school, $l1, $l2])),
        'memo_org' => $school.' โทร. '.$phone,
        'org_name' => $school,
        'dept' => 'กลุ่มบริหารงานทั่วไป', 'tel' => $phone, 'fax' => trim((string) cfg('fax', '')), 'email' => trim((string) cfg('email', '')),
        'sign_name' => $dir, 'sign_pos' => 'ผู้อำนวยการ'.$school,
        'closing' => 'ขอแสดงความนับถือ',
        'approve' => "ความเห็นของครูที่ปรึกษา\nความเห็นของรองผู้อำนวยการ\nคำสั่งผู้อำนวยการ",
        'thai_digits' => '1',
    ];
}

/** URL ตราครุฑ หรือ '' */
function sb_garuda(): string
{
    foreach (['png', 'jpg', 'gif'] as $e) {
        $f = ROOT_PATH.'datas/school/garuda.'.$e;
        if (is_file($f)) {
            return '/datas/school/garuda.'.$e.'?v='.filemtime($f);
        }
    }
    return '/mis/images/garuda.png?v=1'; // ตราครุฑมาตรฐาน (ค่าเริ่มต้น)
}

/** มีตราครุฑที่อัปโหลดเองหรือไม่ */
function sb_garuda_custom(): bool
{
    return strpos(sb_garuda(), '/datas/') === 0;
}

function adm_sb_settings(bool $post)
{
    $c = sb_cfg();
    if ($post) {
        $up = $_FILES['garuda'] ?? null;
        $del = !empty($_POST['garuda_del']);
        if ($del || ($up && (int) $up['error'] === 0 && (int) $up['size'] > 0)) {
            $ext = $del ? '' : (['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif'][(string) @mime_content_type($up['tmp_name'])] ?? '');
            if (!$del && ($ext === '' || (int) $up['size'] > 3 * 1024 * 1024)) {
                return msg_box('ไฟล์ตราครุฑต้องเป็น PNG/JPG/GIF ไม่เกิน 3 MB', false).sb_settings_form($c);
            }
            is_dir(ROOT_PATH.'datas/school') || mkdir(ROOT_PATH.'datas/school', 0777, true);
            foreach (['png', 'jpg', 'gif'] as $e) {
                is_file(ROOT_PATH.'datas/school/garuda.'.$e) && unlink(ROOT_PATH.'datas/school/garuda.'.$e);
            }
            if (!$del) {
                move_uploaded_file($up['tmp_name'], ROOT_PATH.'datas/school/garuda.'.$ext);
            }
        }
        $d = [];
        foreach (array_keys(sb_cfg_default()) as $k) {
            $d[$k] = mb_substr(trim(str_replace("\r", '', (string) ($_POST[$k] ?? ''))), 0, 600);
        }
        $d['thai_digits'] = !empty($_POST['thai_digits']) ? '1' : '0';
        md_set('sb_cfg', 'main', '', '', json_encode($d, JSON_UNESCAPED_UNICODE));
        admin_done('sb_settings');
    }
    return sb_settings_form($c);
}

function sb_settings_form(array $c): array
{
    $g = sb_garuda();
    $ta = fn($n, $h = 70) => '<textarea name="'.$n.'" class="general radius grayborder" style="width:520px;height:'.$h.'px">'.h($c[$n] ?? '').'</textarea>';
    $tip = fn($t) => '<div class="gray_12" style="font-size:11px;margin-top:2px">'.$t.'</div>';
    $rows = [
        ['ตราครุฑ', '<div style="display:flex;gap:14px;align-items:flex-start"><div style="width:90px;height:100px;border:1px solid #ccc;border-radius:3px;background:#fff;display:flex;align-items:center;justify-content:center">'
            .($g !== '' ? '<img src="'.h($g).'" style="max-width:84px;max-height:94px"/>' : '<span class="gray_12" style="text-align:center">ยังไม่มี<br>ตราครุฑ</span>').'</div><div>'
            .'<input type="file" name="garuda" accept="image/png,image/jpeg,image/gif" style="width:260px;font-size:12px"/>'
            .$tip('ไฟล์ภาพตราครุฑ (PNG พื้นหลังโปร่งใสดีที่สุด) ไม่เกิน 3 MB — ระบบย่อให้สูง ๓ ซม. (หนังสือภายนอก คำสั่ง ประกาศ) และ ๑.๕ ซม. (บันทึกข้อความ) ตามระเบียบ')
            .(sb_garuda_custom() ? '<label style="font-size:12px"><input type="checkbox" name="garuda_del" value="1" style="width:auto;height:auto;vertical-align:-2px"/> ลบไฟล์ที่อัปโหลด (กลับไปใช้ตราครุฑมาตรฐาน)</label>' : '<div style="font-size:12px;color:#27AE60">ใช้ตราครุฑมาตรฐานของระบบอยู่ — อัปโหลดเฉพาะเมื่อต้องการเปลี่ยนไฟล์</div>').'</div></div>', false],
        ['รูปแบบเลขที่ หนังสือภายนอก / ประทับตรา / รับรอง', inp('fmt_out', $c['fmt_out'], 260).$tip('{n} = เลขทะเบียนหนังสือส่ง (เริ่ม ๑ ใหม่ทุกปีปฏิทิน), {y} = ปี พ.ศ. เช่น <b>ศธ ๐๔๐๐๗.๖๓๔/{n}</b> หรือ <b>ดร {n}/{y}</b>'), false],
        ['รูปแบบเลขที่ บันทึกข้อความ', inp('fmt_memo', $c['fmt_memo'], 260).$tip('ใช้ทะเบียนแยกจากหนังสือภายนอก'), false],
        ['รูปแบบเลขที่ คำสั่ง', inp('fmt_order', $c['fmt_order'], 260).$tip('ตามระเบียบ: ที่ ลำดับ/ปี พ.ศ. เช่น {n}/{y}'), false],
        ['รูปแบบเลขที่ ประกาศ', inp('fmt_announce', $c['fmt_announce'], 260).$tip('เว้นว่าง = ประกาศไม่มีเลขที่'), false],
        ['รูปแบบเลขที่ หนังสือสัญญา', inp('fmt_contract', $c['fmt_contract'], 260), false],
        ['รูปแบบเลขที่ ใบเสนอราคา (ในนามโรงเรียน)', inp('fmt_quote', $c['fmt_quote'], 260).$tip('ใบเสนอราคาในนามร้านค้า ใช้เลขที่ของร้านที่พิมพ์เอง'), false],
        ['รูปแบบเลขที่ ใบแจ้งหนี้', inp('fmt_invoice', $c['fmt_invoice'], 260).$tip('เช่น <b>INV{n}/{y}</b> หรือ {n}/{y}'), false],
        ['ส่วนราชการเจ้าของหนังสือ (หนังสือภายนอก/รับรอง)', $ta('org').$tip('บรรทัดแรกชื่อโรงเรียน บรรทัดถัดไปที่ตั้ง — พิมพ์ชิดขวาบนหนังสือ'), false],
        ['ส่วนราชการ (บันทึกข้อความ)', inp('memo_org', $c['memo_org'], 520), false],
        ['ชื่อส่วนราชการ (คำสั่ง/ประกาศ/ประทับตรา)', inp('org_name', $c['org_name'], 520).$tip('ใช้ต่อท้าย "คำสั่ง..." "ประกาศ..." และตราชื่อส่วนราชการในหนังสือประทับตรา'), false],
        ['ส่วนราชการเจ้าของเรื่อง', inp('dept', $c['dept'], 300), false],
        ['โทรศัพท์', inp('tel', $c['tel'], 200), false],
        ['โทรสาร', inp('fax', $c['fax'], 200), false],
        ['ไปรษณีย์อิเล็กทรอนิกส์', inp('email', $c['email'], 300), false],
        ['ผู้ลงนาม (ค่าเริ่มต้น)', inp('sign_name', $c['sign_name'], 300), false],
        ['ตำแหน่งผู้ลงนาม', $ta('sign_pos', 50).$tip('ขึ้นบรรทัดใหม่ได้ เช่น ตำแหน่งบรรทัดที่สอง'), false],
        ['คำลงท้าย (ค่าเริ่มต้น)', inp('closing', $c['closing'], 300), false],
        ['ช่องความเห็นในคำร้อง', $ta('approve').$tip('บรรทัดละ ๑ ช่อง'), false],
        ['ตัวเลข', '<label><input type="checkbox" name="thai_digits" value="1"'.(($c['thai_digits'] ?? '1') === '1' ? ' checked' : '').' style="width:auto;height:auto;vertical-align:-2px"/> พิมพ์เป็นเลขไทย (๑ ๒ ๓)</label>', false],
    ];
    return ['ตั้งค่าตราครุฑ รูปแบบเลขที่หนังสือ และค่าเริ่มต้นของหนังสือราชการ', admin_form('ตั้งค่างานสารบรรณ', a_url('sb_settings'), $rows, a_url('sb_letter'))];
}

/* ================================================================ ทะเบียนหนังสือส่ง */

function sb_doc(string $id): array
{
    return json_decode((string) (md_rows('sb_doc', $id)[0]['value'] ?? ''), true) ?: [];
}

/** เลขทะเบียนถัดไปของชุดเลขในปี พ.ศ. */
function sb_next_num(string $series, int $by): int
{
    $max = 0;
    foreach (md_rows('sb_doc', null, (string) $by) as $r) {
        $d = json_decode((string) $r['value'], true) ?: [];
        if ((SB_TYPES[$d['type'] ?? ''][1] ?? '') === $series && !(($d['type'] ?? '') === 'quote' && ($d['q_issuer'] ?? '') === 'vendor')) {
            $max = max($max, (int) ($d['num'] ?? 0));
        }
    }
    return $max + 1;
}

function sb_format_no(string $fmt, int $n, int $by): string
{
    return strtr($fmt, ['{n}' => (string) $n, '{y}' => (string) $by]);
}

function adm_sb_letter(bool $post)
{
    $func = $_GET['func'] ?? '';
    if (isset($_GET['del'])) {
        md_rows('sb_doc', (string) $_GET['del']) && q('DELETE FROM {mis_data} WHERE `kind`=\'sb_doc\' AND `r1`=?', [(string) $_GET['del']]);
        admin_done('sb_letter');
    }
    if ($post && $func === 'Save') {
        return sb_save();
    }
    // สร้างยอดชำระตามงวดของหนังสือสัญญา (seed=<id> ตรวจที่มาของคำขอโดย mis_csrf_guard)
    if (isset($_GET['seed']) && ($cd = sb_doc((string) $_GET['seed'])) && ($cd['type'] ?? '') === 'contract') {
        $n = bill_from_contract((string) $_GET['seed'], $cd);
        redirect(a_url('bill', '&c='.rawurlencode((string) ($cd['ct_cust'] ?? '')).'&msg='.($n > 0 ? 'saved' : 'none')));
    }
    // ใบแจ้งหนี้ → ยอดชำระออนไลน์ของลูกค้า (ยอดเดียว; ยังไม่ชำระ = ปรับยอดตามใบแจ้งหนี้ล่าสุด)
    if (isset($_GET['seed']) && $cd && ($cd['type'] ?? '') === 'invoice') {
        $n = bill_from_invoice((string) $_GET['seed'], $cd);
        redirect(a_url('bill', '&c='.rawurlencode((string) ($cd['inv_cust'] ?? '')).'&msg='.($n > 0 ? 'saved' : 'none')));
    }
    // ล้างคำขอแก้ไข/ยกเลิกของผู้สมัคร (ctclear=<id> ตรวจที่มาของคำขอโดย mis_csrf_guard)
    if (isset($_GET['ctclear']) && function_exists('ct_sign_get') && ($r = ct_sign_get((string) $_GET['ctclear'])) && ($r['status'] ?? '') !== 'signed') {
        ct_sign_put((string) $_GET['ctclear'], null);
        admin_done('sb_letter');
    }
    if ($func === 'Edit') {
        return sb_form((string) ($_GET['id'] ?? ''), (string) ($_GET['type'] ?? ''));
    }
    $years = [];
    foreach (q('SELECT DISTINCT `r2` FROM {mis_data} WHERE `kind`=\'sb_doc\' ORDER BY `r2` DESC') as $r) {
        $years[(string) $r['r2']] = 'ปี พ.ศ. '.$r['r2'];
    }
    $cy = (string) ((int) date('Y') + 543);
    $years += [$cy => 'ปี พ.ศ. '.$cy];
    krsort($years);
    $y = isset($years[(string) ($_GET['y'] ?? '')]) ? (string) $_GET['y'] : $cy;
    $ty = isset(SB_TYPES[(string) ($_GET['t'] ?? '')]) ? (string) $_GET['t'] : '';
    $tOpts = ['' => '- ทุกประเภท -'] + array_map(fn($x) => $x[0], SB_TYPES);
    $list = [];
    foreach (md_rows('sb_doc', null, $y) as $r) {
        $d = json_decode((string) $r['value'], true) ?: [];
        if ($ty !== '' && ($d['type'] ?? '') !== $ty) {
            continue;
        }
        $list[] = [(string) $r['r1'], $d];
    }
    usort($list, fn($a, $b) => [$b[1]['date'] ?? '', $b[0]] <=> [$a[1]['date'] ?? '', $a[0]]);
    $rows = '';
    foreach ($list as $i => [$id, $d]) {
        $sbadge = '';
        $urg = (string) ($d['urgency'] ?? '');
        $pr = '<a href="'.h(a_url('sb_letter', '&func=Print&id='.rawurlencode($id))).'" target="_blank" class="icontooltip" title="พิมพ์ / ดูตัวอย่าง"><img src="../icon_tools/vec_print_dark.png" height="17"/></a>';
        if (($d['type'] ?? '') === 'invoice' && ($d['inv_cust'] ?? '') !== '' && ($d['inv_bill'] ?? '') === '' && sb_quote_calc($d)['total'] > 0) {
            $pr .= ' <a href="'.h(a_url('sb_letter', '&seed='.rawurlencode($id))).'" title="สร้างยอดให้ลูกค้าชำระออนไลน์ตามใบแจ้งหนี้นี้" style="font-size:11px;white-space:nowrap" onclick="return confirm(\'สร้างยอดชำระออนไลน์ตามใบแจ้งหนี้นี้ให้ลูกค้า? (สร้างแล้วจะไม่สร้างซ้ำ)\')">สร้างยอดชำระ</a>';
        }
        if (($d['type'] ?? '') === 'contract' && ($d['ct_cust'] ?? '') !== '' && function_exists('ct_sign_state')) {
            [$cst, $crec] = ct_sign_state($id, $d);
            $sbadge = '<div style="margin-top:3px">'.ct_sign_badge($cst, $crec)
                .(in_array($cst, ['edit', 'cancel'], true) && ($crec['note'] ?? '') !== '' ? '<div style="font-size:11px;color:#922B21;max-width:260px;white-space:normal">“'.h((string) $crec['note']).'”</div>' : '')
                .(in_array($cst, ['edit', 'cancel', 'revised'], true) ? ' <a href="'.h(a_url('sb_letter', '&ctclear='.rawurlencode($id))).'" style="font-size:11px" onclick="return confirm(\'ล้างคำขอนี้ ให้สถานะกลับเป็นรอผู้สมัครลงนาม?\')">ล้างคำขอ</a>' : '').'</div>';
        }
        if (($d['type'] ?? '') === 'contract' && ($d['ct_cust'] ?? '') !== '' && (float) ($d['ct_amount'] ?? 0) > 0) {
            $pr .= ' <a href="'.h(a_url('sb_letter', '&seed='.rawurlencode($id))).'" title="สร้างยอดชำระทุกงวดให้คู่สัญญา" style="font-size:11px;white-space:nowrap" onclick="return confirm(\'สร้างยอดชำระตามงวดของสัญญานี้? (งวดที่สร้างแล้วจะไม่สร้างซ้ำ ยอดที่ยังไม่ชำระจะปรับเลขงวดตามสัญญา)\')">สร้างยอดชำระ</a>';
        }
        $rows .= zrow([
            [$i + 1, ' align="center"'],
            [h($d['no'] ?? '') ?: '-', ' style="white-space:nowrap"'],
            [($d['date'] ?? '') !== '' ? th_date($d['date'], ' ') : '<span class="gray_12">ไม่ระบุวัน</span>', ' style="white-space:nowrap"'],
            h(SB_TYPES[$d['type'] ?? ''][0] ?? '').($urg !== '' ? ' <b style="color:#E00">'.h($urg).'</b>' : ''),
            ($d['type'] ?? '') === 'invoice' ? (h($d['title'] ?? '') ?: 'ใบแจ้งหนี้').' <span class="gray_12">('.number_format(sb_quote_calc($d)['total'], 2).' บาท'.(($d['inv_due'] ?? '') !== '' ? ' ชำระภายใน '.th_date($d['inv_due'], ' ') : '').')</span>'
            : (($d['type'] ?? '') === 'quote' ? h(trim(($d['title'] ?? '') !== '' ? $d['title'] : strtok((string) ($d['q_vendor'] ?? ''), "\n"))).' <span class="gray_12">('.number_format(sb_quote_calc($d)['total'], 2).' บาท)</span>'
                : (h($d['title'] ?? '') ?: '<span class="gray_12">'.h(mb_substr((string) ($d['body'] ?? ''), 0, 60)).'</span>')),
            h(($d['type'] ?? '') === 'contract' ? strtok((string) ($d['ct_b'] ?? ''), "\n") : ($d['to'] ?? '')).($sbadge ?? ''),
            h(($d['type'] ?? '') === 'petition' ? ($d['sender'] ?? '') : ($d['sign_name'] ?? '')),
            [$pr.' '.edit_link(a_url('sb_letter', '&func=Edit&id='.rawurlencode($id))).' '.del_link(a_url('sb_letter', '&del='.rawurlencode($id))), ' align="center" style="white-space:nowrap" width="80"'],
        ], $i);
    }
    $filter = pick_form('sb_letter', ['y' => ['ทะเบียน', $years, $y], 't' => ['ประเภท', $tOpts, $ty]]);
    $add = '';
    foreach (SB_TYPES as $k => [$name]) {
        $add .= '<a href="'.h(a_url('sb_letter', '&func=Edit&type='.$k)).'" style="display:inline-block;margin:0 6px 6px 0;padding:6px 12px;border:1px solid #9CD3F2;border-radius:4px;background:#F2FAFF;color:#0F5A9C;font-size:13px">'
            .'<img src="../icon_tools/vec_add_dark.png" height="13" style="vertical-align:-2px"/> '.h($name).'</a>';
    }
    $addBox = '<div style="width:983px;box-sizing:border-box;margin:0 auto 10px;text-align:left;padding:10px 12px 4px;border:1px dashed #33cc99;border-radius:4px;background:#FCFCFC">'
        .'<b style="display:block;margin-bottom:6px">ออกหนังสือใหม่</b>'.$add
        .'<a href="'.h(a_url('sb_settings')).'" style="float:right;font-size:12px;margin-top:6px">ตั้งค่าตราครุฑ / รูปแบบเลขที่</a>'
        .'<div style="clear:both"></div></div>';
    return ['ทะเบียนหนังสือส่ง ปี พ.ศ. '.$y, $addBox.$filter.list_table('ทะเบียนหนังสือส่ง ปี พ.ศ. '.h($y),
        [['#', ' style="width:30px"'], 'เลขที่', 'ลงวันที่', 'ประเภท', 'เรื่อง', 'เรียน/ถึง', 'ผู้ลงนาม/ผู้ร้อง', ['', ' style="width:80px"']], $rows, count($list).' รายการ')];
}

function sb_form(string $id, string $type): array
{
    $c = sb_cfg();
    $d = $id !== '' ? sb_doc($id) : [];
    if ($id !== '' && !$d) {
        return ['ไม่พบหนังสือ', msg_box('ไม่พบหนังสือที่ต้องการแก้ไข', false)];
    }
    $type = (string) ($d['type'] ?? $type);
    if (!isset(SB_TYPES[$type])) {
        $type = 'ext';
    }
    if (!$d) {
        $d = ['type' => $type, 'date' => date('Y-m-d'), 'urgency' => '', 'closing' => $c['closing'], 'org' => $c['org'], 'memo_org' => $c['memo_org'], 'org_name' => $c['org_name'],
            'dept' => $c['dept'], 'tel' => $c['tel'], 'fax' => $c['fax'], 'email' => $c['email'], 'sign_name' => $c['sign_name'], 'sign_pos' => $c['sign_pos'],
            'place' => cfg('school_name', 'โรงเรียนดรุณราษฎร์วิทยา'), 'to' => $type === 'petition' ? 'ผู้อำนวยการ'.cfg('school_name', 'โรงเรียนดรุณราษฎร์วิทยา') : '', 'approve' => $c['approve'],
            'sign_pid' => person_id_by_name($c['sign_name']), 'sign_hide' => '',
            'q_issuer' => 'school', 'q_vendor' => sb_quote_school(), 'q_vat' => 'none', 'q_valid' => '30', 'q_deliver' => '', 'q_items' => [], 'q_plans' => [],
            'ct_a' => implode(' ', array_filter(array_map('trim', explode("\n", $c['org'])))), 'ct_la' => 'ฝ่ายที่หนึ่ง', 'ct_lb' => 'ฝ่ายที่สอง', 'ct_plan' => 'month', 'ct_periods' => '12',
            'ct_start' => date('Y-m-d'), 'ct_logo' => '1'];
        if ($type === 'contract') {
            $d['place'] = $c['org_name'];
        }
        if ($type === 'invoice') {
            $d['inv_pay'] = sb_invoice_pay_default();
            $d['inv_qr'] = function_exists('pay_cfg') && pay_cfg()['promptpay'] !== '' ? '1' : '';
            $d['inv_due'] = date('Y-m-d', strtotime('+30 days'));
        }
    }
    $v = fn($k) => (string) ($d[$k] ?? '');
    $ta = fn($n, $hgt = 60, $ph = '') => '<textarea name="'.$n.'" class="general radius grayborder" style="width:640px;height:'.$hgt.'px;font-size:14px"'.($ph !== '' ? ' placeholder="'.h($ph).'"' : '').'>'.h($v($n)).'</textarea>';
    $tip = fn($t) => '<div class="gray_12" style="font-size:11px;margin-top:2px">'.$t.'</div>';
    $urg = '';
    foreach (SB_URGENCY as $k => $l) {
        $urg .= '<label style="margin-right:14px;white-space:nowrap'.($k !== '' ? ';color:#D00;font-weight:bold' : '').'"><input type="radio" name="urgency" value="'.h($k).'"'.($v('urgency') === $k ? ' checked' : '').' style="width:auto;height:auto;vertical-align:-2px"/> '.h($l).'</label>';
    }
    // ผู้ลงนาม: เลือกบุคลากรในระบบ (มีลายเซ็นขึ้นอัตโนมัติ) หรือบุคคลภายนอก (พิมพ์ชื่อเอง ไม่มีลายเซ็น)
    $pm = sb_signer_map();
    $pid = array_key_exists('sign_pid', $d) ? (int) $d['sign_pid'] : person_id_by_name($v('sign_name'));
    $pOpts = '<option value="0">- บุคคลภายนอก / พิมพ์ชื่อเอง (ไม่มีลายเซ็น) -</option>';
    foreach ($pm as $k => [$n, , $hasSig]) {
        $pOpts .= '<option value="'.$k.'"'.($pid === (int) $k ? ' selected' : '').'>'.h($n).($hasSig ? ' ✓ มีลายเซ็น' : '').'</option>';
    }
    $signSel = '<select name="sign_pid" id="sb_pid" class="general radius grayborder" style="width:420px;height:25px" onchange="sbPid()">'.$pOpts.'</select>'
        .'<label style="margin-left:12px;white-space:nowrap"><input type="checkbox" name="sign_hide" value="1"'.($v('sign_hide') !== '' ? ' checked' : '').' style="width:auto;height:auto;vertical-align:-2px"/> ไม่แสดงลายเซ็นในฉบับนี้</label>'
        .'<div id="sb_pid_t" class="gray_12" style="font-size:11px;margin-top:2px"></div>';
    $iss = $v('q_issuer') === 'vendor' ? 'vendor' : 'school';
    $issR = '';
    foreach (['school' => 'ในนามโรงเรียน (โรงเรียนเสนอราคาให้ผู้อื่น)', 'vendor' => 'ในนามร้านค้า/ผู้ขาย (เสนอราคาให้โรงเรียน)'] as $k => $l) {
        $issR .= '<label style="display:block;margin-bottom:3px"><input type="radio" name="q_issuer" value="'.$k.'"'.($iss === $k ? ' checked' : '').' onclick="qIss()" style="width:auto;height:auto;vertical-align:-2px"/> '.$l.'</label>';
    }
    $vatR = '';
    foreach (SB_VAT as $k => $l) {
        $vatR .= '<label style="margin-right:14px;white-space:nowrap"><input type="radio" name="q_vat" value="'.$k.'"'.(($v('q_vat') ?: 'none') === $k ? ' checked' : '').' onclick="qCalc()" style="width:auto;height:auto;vertical-align:-2px"/> '.$l.'</label>';
    }
    $items = is_array($d['q_items'] ?? null) && $d['q_items'] ? $d['q_items'] : [['', '', '', '']];
    $itRows = '';
    foreach ($items as $it) {
        $itRows .= sb_quote_row((string) ($it[0] ?? ''), (string) ($it[1] ?? ''), (string) ($it[2] ?? ''), (string) ($it[3] ?? ''));
    }
    $itHtml = '<table id="qit" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:13px"><thead><tr style="background:#EAF6FD">'
        .'<th style="padding:4px;width:26px">#</th><th style="padding:4px">รายการ</th><th style="padding:4px;width:70px">จำนวน</th><th style="padding:4px;width:70px">หน่วย</th><th style="padding:4px;width:95px">ราคา/หน่วย</th><th style="padding:4px;width:100px;text-align:right;white-space:nowrap">จำนวนเงิน</th><th style="width:24px"></th></tr></thead>'
        .'<tbody>'.$itRows.'</tbody></table>'
        .'<a href="javascript:void(0)" onclick="qAdd()" style="display:inline-block;margin-top:6px;font-size:13px"><img src="../icon_tools/vec_add_dark.png" height="12" style="vertical-align:-1px"/> เพิ่มรายการ</a>'
        .'<div id="qsum" style="margin-top:6px;font-size:13px;line-height:1.7"></div>';
    $rows = [
        'type' => ['ประเภทหนังสือ', sel('type', array_map(fn($x) => $x[0], SB_TYPES), $type, 'id="sb_type" style="width:300px;height:25px" onchange="sbType()"'), true],
        'no' => ['เลขที่', inp('no', $v('no'), 260, 'text', 'placeholder="เว้นว่าง = ออกเลขอัตโนมัติ"').$tip('เว้นว่างเพื่อออกเลขทะเบียนถัดไปอัตโนมัติ (ไม่ต้องพิมพ์คำว่า "ที่") — รูปแบบกำหนดที่ <a href="'.h(a_url('sb_settings')).'">ตั้งค่างานสารบรรณ</a>'), false],
        'urgency' => ['ชั้นความเร็ว', $urg, false],
        'date' => ['ลงวันที่', inp('date', $v('date') !== '' ? iso_to_be($v('date')) : '', 120, 'text', 'placeholder="วว/ดด/ปปปป"').$tip('เว้นว่าง = พิมพ์เดือน ปี ปัจจุบันแล้วเว้นช่องวันที่ไว้เขียนตอนลงนาม'), false],
        'org' => ['ส่วนราชการเจ้าของหนังสือ', $ta('org', 62).$tip('พิมพ์ชิดขวาด้านบน บรรทัดแรกชื่อส่วนราชการ บรรทัดถัดไปที่ตั้ง'), false],
        'memo_org' => ['ส่วนราชการ', inp('memo_org', $v('memo_org'), 640).$tip('ชื่อส่วนราชการเจ้าของเรื่อง/หน่วยงาน และหมายเลขโทรศัพท์'), false],
        'org_name' => ['ชื่อส่วนราชการ', inp('org_name', $v('org_name'), 640).$tip('คำสั่ง/ประกาศ พิมพ์เป็น "คำสั่ง<ชื่อส่วนราชการ>" — หนังสือประทับตรา พิมพ์เหนือวันที่เพื่อประทับตรา'), false],
        'place' => ['<span id="sb_place_l">เขียนที่</span>', inp('place', $v('place'), 400), false],
        'title' => ['<span id="sb_title_l">เรื่อง</span>', inp('title', $v('title'), 640, 'text', 'placeholder=""'), false],
        'to' => ['<span id="sb_to_l">เรียน</span>', inp('to', $v('to'), 640).$tip('คำขึ้นต้นและตำแหน่งผู้รับ เช่น ผู้อำนวยการสำนักงานคณะกรรมการส่งเสริมการศึกษาเอกชน'), false],
        'ref' => ['อ้างถึง', $ta('ref', 40).$tip('ถ้ามีหลายรายการ พิมพ์บรรทัดละรายการ (ใส่เลขลำดับเอง เช่น ๑. ...)'), false],
        'encl' => ['สิ่งที่ส่งมาด้วย', $ta('encl', 40).$tip('บรรทัดละรายการ เช่น ๑. ... จำนวน ๑ ฉบับ'), false],
        'body' => ['<span id="sb_body_l">ข้อความ</span>', $ta('body', 230).'<div id="sb_body_t">'.$tip('พิมพ์ย่อหน้าละ ๑ บรรทัด (กด Enter เมื่อขึ้นย่อหน้าใหม่) ระบบย่อหน้า ๒.๕ ซม. ให้อัตโนมัติ — บรรทัดว่างคือเว้นบรรทัด').'</div>'
            .'<div id="sb_body_ct" style="display:none">'.$tip('บรรทัดละ ๑ ข้อ ระบบใส่ "ข้อ ๑, ข้อ ๒ ..." ให้เอง — ข้อย่อยให้ขึ้นต้นบรรทัดด้วย <b>-</b> (ได้ ๑.๑, ๑.๒ ของข้อก่อนหน้า) หรือ <b>--</b> (ได้ ๑.๑.๑) หรือพิมพ์เลขเอง เช่น <b>๑.๑</b> ข้อความ').'</div>', true],
        'closing' => ['คำลงท้าย', inp('closing', $v('closing'), 300, 'text', 'list="sb_closing"').'<datalist id="sb_closing"><option value="ขอแสดงความนับถือ"><option value="ขอแสดงความนับถืออย่างยิ่ง"><option value="ขอแสดงความเคารพอย่างยิ่ง"><option value="ขอแสดงความเคารพอย่างสูง"></datalist>', false],
        'sign_pid' => ['ผู้ลงนาม', $signSel, false],
        'sign_name' => ['ชื่อผู้ลงนาม', inp('sign_name', $v('sign_name'), 300, 'text', 'list="sb_signers"').'<datalist id="sb_signers">'.implode('', array_map(fn($x) => '<option value="'.h($x[2]).'">', executives())).'</datalist>'.$tip('พิมพ์ในวงเล็บใต้ช่องลงชื่อ'), false],
        'sign_pos' => ['ตำแหน่ง', $ta('sign_pos', 40), false],
        'sender' => ['ชื่อผู้ร้อง', inp('sender', $v('sender'), 300), false],
        'approve' => ['ช่องความเห็น/คำสั่ง', $ta('approve', 60).$tip('บรรทัดละ ๑ ช่อง (เว้นว่าง = ไม่มีช่องความเห็น)'), false],
        'dept' => ['ส่วนราชการเจ้าของเรื่อง', inp('dept', $v('dept'), 300), false],
        'tel' => ['โทร.', inp('tel', $v('tel'), 200), false],
        'fax' => ['โทรสาร', inp('fax', $v('fax'), 200), false],
        'email' => ['ไปรษณีย์อิเล็กทรอนิกส์', inp('email', $v('email'), 300), false],
        'cc' => ['สำเนาส่ง', $ta('cc', 40).$tip('ถ้ามี — บรรทัดละรายการ'), false],
        'q_issuer' => ['ผู้เสนอราคา', $issR, true],
        'q_vendor' => ['<span id="sb_qv_l">ชื่อ/ที่อยู่ผู้เสนอราคา</span>', $ta('q_vendor', 75).$tip('บรรทัดแรกชื่อโรงเรียน/ร้าน/บริษัท บรรทัดถัดไป ที่อยู่ เลขประจำตัวผู้เสียภาษี โทร. — พิมพ์เป็นหัวกระดาษ'), true],
        'q_cust' => ['<span id="sb_qc_l">ที่อยู่ผู้รับข้อเสนอ</span>', $ta('q_cust', 45).$tip('ถ้ามี — พิมพ์ใต้บรรทัด "เรียน"'), false],
        'q_items' => ['รายการ', $itHtml, true],
        'q_vat' => ['ภาษีมูลค่าเพิ่ม', $vatR, false],
        'q_valid' => ['ยืนราคา', inp('q_valid', $v('q_valid'), 60).' วัน นับจากวันที่เสนอราคา', false],
        'q_plans' => ['ประมาณการค่าใช้จ่าย<br><span class="gray_12" style="font-weight:normal">(ไม่ใช่ยอดเรียกเก็บจริง)</span>', sb_plans_editor(is_array($d['q_plans'] ?? null) ? $d['q_plans'] : []), false],
        'inv_cust' => ['ลูกค้า (ผู้สมัคร/ผู้ซื้อบริการ)', sb_ct_cust_sel($v('inv_cust'), 'inv_cust').$tip('เลือกเพื่อเติมชื่อ/ที่อยู่ให้อัตโนมัติ และสร้างยอดให้ลูกค้าชำระออนไลน์ได้ (ปุ่ม "สร้างยอดชำระ" ในทะเบียนหนังสือ) — ไม่เลือกก็ได้ พิมพ์ชื่อลูกค้าเองที่ช่อง "เรียน"'), false],
        'inv_due' => ['กำหนดชำระภายในวันที่', inp('inv_due', $v('inv_due') !== '' ? iso_to_be($v('inv_due')) : '', 120, 'text', 'placeholder="วว/ดด/ปปปป"').$tip('เว้นว่าง = ไม่พิมพ์กำหนดชำระ'), false],
        'inv_pay' => ['ช่องทางการชำระเงิน', $ta('inv_pay', 62).$tip('เช่น ธนาคาร / ชื่อบัญชี / เลขที่บัญชี — ค่าเริ่มต้นจาก "ตั้งค่าบัญชีรับชำระเงิน" ของระบบ'), false],
        'inv_qr' => ['QR พร้อมเพย์', '<label><input type="checkbox" name="inv_qr" value="1"'.($v('inv_qr') !== '' ? ' checked' : '').' style="width:auto;height:auto;vertical-align:-2px"/> พิมพ์ QR พร้อมเพย์ตามยอดรวมทั้งสิ้นในใบแจ้งหนี้</label>'
            .(function_exists('pay_cfg') && pay_cfg()['promptpay'] === '' ? $tip('<span style="color:#C0392B">ยังไม่ได้ตั้งเบอร์/เลขพร้อมเพย์ — ตั้งที่ ระบบนักเรียน › ตั้งค่าบัญชีรับชำระเงิน</span>') : ''), false],
        'ct_cust' => ['ผู้สมัคร/ผู้ซื้อบริการ (คู่สัญญา)', sb_ct_cust_sel($v('ct_cust')).$tip('เลือกเพื่อเติมข้อมูลฝ่ายที่สอง และให้คู่สัญญาเห็นสัญญา/ยอดชำระในระบบ (เข้าระบบหน้าเดียวกับนักเรียน)'), false],
        'ct_logo' => ['<span id="sb_logo_l">ตราโรงเรียน</span>', '<label><input type="checkbox" name="ct_logo" value="1"'.($v('ct_logo') !== '0' ? ' checked' : '').' style="width:auto;height:auto;vertical-align:-2px"/> <span id="sb_logo_t">แสดงตราโรงเรียนกึ่งกลางหัวสัญญา</span></label>'
            .'<div class="gray_12" style="font-size:11px;margin-top:2px" id="sb_logo_tip"></div>', false],
        'ct_a' => ['ฝ่ายที่หนึ่ง (โรงเรียน)', $ta('ct_a', 45).$tip('ชื่อและที่ตั้ง — ผู้ลงนามแทนเลือกที่ช่อง "ผู้ลงนาม" ด้านล่าง (ลายเซ็นขึ้นได้)'), false],
        'ct_la' => ['เรียกฝ่ายที่หนึ่งว่า', inp('ct_la', $v('ct_la'), 200, 'text', 'list="ct_labels"').' และฝ่ายที่สองว่า '.inp('ct_lb', $v('ct_lb'), 200, 'text', 'list="ct_labels"')
            .'<datalist id="ct_labels"><option value="ฝ่ายที่หนึ่ง"><option value="ฝ่ายที่สอง"><option value="ผู้ให้บริการ"><option value="ผู้ใช้บริการ"><option value="ผู้ให้เช่า"><option value="ผู้เช่า"><option value="ผู้ว่าจ้าง"><option value="ผู้รับจ้าง"><option value="ผู้ขาย"><option value="ผู้ซื้อ"></datalist>', false],
        'ct_b' => ['ฝ่ายที่สอง (คู่สัญญา)', $ta('ct_b', 45).$tip('ชื่อ/หน่วยงาน ที่อยู่ เลขประจำตัวผู้เสียภาษีหรือบัตรประชาชน'), false],
        'ct_b_rep' => ['ผู้ลงนามฝ่ายที่สอง', inp('ct_b_rep', $v('ct_b_rep'), 300).' ตำแหน่ง '.inp('ct_b_pos', $v('ct_b_pos'), 250), false],
        'ct_plan' => ['ค่าตอบแทน / การชำระเงิน', sel('ct_plan', CT_PLANS, $v('ct_plan') ?: 'month', 'style="width:120px"').' งวดละ '.inp('ct_amount', $v('ct_amount'), 110, 'text', 'inputmode="decimal" placeholder="0.00"').' บาท'
            .' จำนวน '.inp('ct_periods', $v('ct_periods'), 50, 'text', 'inputmode="numeric"').' งวด'
            .'<div style="margin-top:6px">เริ่มที่<b>งวดที่</b> '.inp('ct_from', $v('ct_from'), 50, 'text', 'inputmode="numeric" placeholder="1"').' กำหนดชำระงวดนั้น '.inp('ct_start', $v('ct_start') !== '' ? iso_to_be($v('ct_start')) : '', 110, 'text', 'placeholder="วว/ดด/ปปปป"').'</div>'
            .$tip('ทำสัญญารอบต่อไป: ใส่เลขงวดที่ต่อจากสัญญาก่อน เช่น สัญญาแรกมี 12 งวด สัญญาใหม่ใส่ 13 — เว้นว่าง = เริ่มงวดที่ 1')
            .$tip('ใส่ยอดเงินเพื่อพิมพ์ข้อสัญญาเรื่องการชำระเงินให้อัตโนมัติ และสร้างยอดชำระทุกงวดให้คู่สัญญา (ปุ่ม "สร้างยอดชำระ" ในทะเบียนหนังสือ) — เว้นว่าง = ไม่มีข้อนี้'), false],
        'ct_w' => ['พยาน', $ta('ct_w', 40).$tip('บรรทัดละ ๑ คน (ไม่เกิน ๒ คน) เว้นว่างได้').sb_ct_wit_sel($v('ct_ws1'), $v('ct_ws2'), $id), false],
        'q_deliver' => ['กำหนดส่งมอบ', 'ภายใน '.inp('q_deliver', $v('q_deliver'), 60).' วัน นับจากวันที่ได้รับใบสั่งซื้อ/สั่งจ้าง'.$tip('เว้นว่าง = ไม่พิมพ์บรรทัดนี้'), false],
    ];
    // ลำดับช่อง (ช่องที่ไม่ใช้กับประเภทที่เลือกจะถูกซ่อน): ใบเสนอราคาเรียง ผู้เสนอ > เลขที่/วันที่ > เรียน > รายการ > หมายเหตุ > ผู้ลงนาม
    $seq = ['type', 'q_issuer', 'q_vendor', 'no', 'urgency', 'date', 'org', 'memo_org', 'org_name', 'place', 'title', 'inv_cust', 'to', 'q_cust', 'ref', 'encl',
        'ct_cust', 'ct_logo', 'ct_a', 'ct_b', 'ct_b_rep', 'ct_la', 'q_items', 'q_vat', 'q_plans', 'q_valid', 'q_deliver', 'inv_due', 'inv_pay', 'inv_qr', 'body', 'ct_plan'];
    $rows = array_merge(array_replace(array_flip($seq), array_intersect_key($rows, array_flip($seq))), $rows);
    $tr = '';
    foreach ($rows as $k => [$label, $html, $req]) {
        $cls = isset(SB_FIELDS[$k]) ? ' class="sbf '.implode(' ', array_map(fn($t) => 'sbf-'.$t, SB_FIELDS[$k])).'"' : '';
        $tr .= '<tr'.$cls.'><td valign="top" class="titleinputfill" style="padding:6px 10px;width:190px">'.$label.' <span class="'.($req ? 'warningfiilsign">*<span style=\'color:#000\'>:</span>' : 'nowarningfiilsign">:').'</span></td><td valign="top" class="columninputfill" style="padding:6px 0">'.$html.'</td></tr>';
    }
    $title = ($id === '' ? 'ออกหนังสือใหม่' : 'แก้ไขหนังสือ '.$v('no'));
    $html = '<div class="form_content"><form id="operationform" name="operationform" method="post" action="'.h(a_url('sb_letter', '&func=Save&id='.rawurlencode($id))).'" style="width:964px;margin:0 auto">'
        .'<input type="hidden" name="then" id="sb_then" value=""/>'
        .'<div class="formframeheader" style="width:970px"><div class="content_edit"><h1 style="margin-left:25px;margin-top:-3px">'.h($title).'</h1></div></div>'
        .'<div class="formframe" id="formframe" style="width:970px"><table width="900" border="0" cellpadding="0" cellspacing="0" class="black_12 adm-form" style="margin:10px 20px">'.$tr.'</table></div>'
        .'<div class="formframefooter" style="width:970px"><div style="padding-top:4px;float:right;padding-right:5px">'
        .'<span style="float:left;width:150px"><a href="javascript:void(0);" onclick="document.getElementById(\'sb_then\').value=\'print\';document.forms.operationform.submit();" id="Savebtns"><img src="../icon_tools/vec_print_white.png" border="0" height="16" style="margin-top:-5px"/> บันทึกและพิมพ์</a></span>'
        .'<span style="float:left;width:70px;margin-left:3px"><a href="javascript:void(0);" onclick="document.forms.operationform.submit();" id="Savebtns"><img src="../icon_tools/vec_add_white.png" border="0" height="18" style="margin-top:-5px"/> บันทึก</a></span>'
        .'<span style="margin-left:3px;float:left;width:65px"><a href="'.h(a_url('sb_letter')).'" id="Clearbtns"><img src="../icon_tools/vec_x_white.png" border="0" height="14" style="margin-top:-5px"/> กลับ</a></span></div></div></form></div>'
        .'<script>function sbType(){var t=document.getElementById("sb_type").value;var r=document.querySelectorAll("tr.sbf");for(var i=0;i<r.length;i++){r[i].style.display=r[i].classList.contains("sbf-"+t)?"":"none";}'
        .'document.getElementById("sb_to_l").textContent=t==="stamp"?"ถึง":"เรียน";'
        .'var qi=(t==="quote"||t==="invoice");document.getElementById("sb_body_l").textContent=qi?(t==="invoice"?"หมายเหตุ":"หมายเหตุ / เงื่อนไข"):(t==="contract"?"ข้อสัญญา (บรรทัดละ ๑ ข้อ / ข้อย่อยขึ้นต้นด้วย -)":"ข้อความ");document.getElementById("sb_body_t").style.display=(qi||t==="contract")?"none":"";document.getElementById("sb_body_ct").style.display=t==="contract"?"":"none";'
        .'document.getElementById("sb_qv_l").textContent=t==="invoice"?"ชื่อ/ที่อยู่ผู้ออกใบแจ้งหนี้":"ชื่อ/ที่อยู่ผู้เสนอราคา";document.getElementById("sb_qc_l").textContent=t==="invoice"?"ที่อยู่ลูกค้า / ผู้ชำระเงิน":"ที่อยู่ผู้รับข้อเสนอ";'
        .'var bs=document.getElementById("sb_body_l").parentNode.querySelector(".warningfiilsign");if(bs)bs.firstChild.nodeValue=(qi||t==="contract")?"":"*";'
        .'document.getElementById("sb_title_l").textContent=t==="contract"?"ชื่อสัญญา":"เรื่อง";document.getElementById("sb_place_l").textContent=t==="contract"?"ทำที่":"เขียนที่";'
        .'document.querySelector("textarea[name=body]").style.height=qi?"70px":"230px";'
        // ตรา: หนังสือราชการ = ตราครุฑ, คำร้อง/ใบเสนอราคา/ใบแจ้งหนี้/สัญญา = ตราโรงเรียน
        .'var kr=["ext","memo","stamp","order","announce","cert"].indexOf(t)>=0;document.getElementById("sb_logo_l").textContent=kr?"ตราครุฑ":"ตราโรงเรียน";'
        .'document.getElementById("sb_logo_t").textContent=kr?"พิมพ์ตราครุฑ":(t==="contract"?"แสดงตราโรงเรียนกึ่งกลางหัวสัญญา":(t==="petition"?"พิมพ์ตราโรงเรียน":"พิมพ์ตราโรงเรียนที่หัวเอกสาร"));'
        .'document.getElementById("sb_logo_tip").textContent=(kr||t==="petition")?"ไม่ติ๊ก = เว้นที่ว่างของตราไว้ (เช่น พิมพ์ลงกระดาษที่มีตราพิมพ์อยู่แล้ว)":(t==="quote"?"แสดงเมื่อผู้เสนอราคาคือโรงเรียน":"");}sbType();'
        // ใบเสนอราคา: สลับค่าเริ่มต้นเมื่อเปลี่ยนผู้เสนอราคา + คำนวณยอด
        .'var QD='.json_encode(['school' => ['q_vendor' => sb_quote_school(), 'sign_pid' => (string) person_id_by_name($c['sign_name']), 'sign_name' => $c['sign_name'], 'sign_pos' => $c['sign_pos'], 'to' => ''],
            'vendor' => ['q_vendor' => '', 'sign_pid' => '0', 'sign_name' => '', 'sign_pos' => '', 'to' => 'ผู้อำนวยการ'.cfg('school_name', 'โรงเรียนดรุณราษฎร์วิทยา')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP).';'
        .'function qIss(){var f=document.forms.operationform,s=f.querySelector("input[name=q_issuer]:checked").value,o=s==="school"?"vendor":"school";'
        .'for(var k in QD[s]){var e=f.elements[k];if(e&&(e.value===""||e.value===QD[o][k]||(k==="sign_pid"&&e.value==="0")))e.value=QD[s][k];}sbPidTip();}'
        // เลือกบุคลากร: เติมชื่อ/ตำแหน่ง — แก้ชื่อเองจนไม่ตรงกับบุคลากรที่เลือก = เปลี่ยนเป็นบุคคลภายนอก (ไม่ใช้ลายเซ็นของคนอื่น)
        .'var PM='.json_encode(array_map(fn($x) => [$x[0], $x[1], $x[2]], $pm) ?: new stdClass(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP).';'
        .'function sbPid(){var f=document.forms.operationform,p=f.elements.sign_pid.value;if(PM[p]){f.elements.sign_name.value=PM[p][0];f.elements.sign_pos.value=PM[p][1];}sbPidTip();}'
        .'function sbPidTip(){var f=document.forms.operationform,p=f.elements.sign_pid.value,t=document.getElementById("sb_pid_t");'
        .'t.textContent=p==="0"?"พิมพ์ชื่อและตำแหน่งเองด้านล่าง — ไม่มีลายเซ็นในเอกสาร":(PM[p]&&PM[p][2]?"ลายเซ็นของบุคลากรนี้จะขึ้นในเอกสาร (ติ๊ก \\"ไม่แสดงลายเซ็นในฉบับนี้\\" เพื่อเอาออกเฉพาะฉบับนี้)":"บุคลากรนี้ยังไม่ได้อัปโหลดลายเซ็น (อัปโหลดที่ กำหนดข้อมูลบุคลากร)");}'
        .'document.forms.operationform.elements.sign_name.addEventListener("input",function(){var f=document.forms.operationform,p=f.elements.sign_pid.value;'
        .'if(p!=="0"&&PM[p]&&this.value.replace(/\\s+/g,"")!==PM[p][0].replace(/\\s+/g,"")){f.elements.sign_pid.value="0";sbPidTip();}});sbPidTip();'
        .'function qNum(x){x=parseFloat(String(x).replace(/,/g,""));return isNaN(x)?0:x;}'
        .'function qFmt(x){return x.toLocaleString("en-US",{minimumFractionDigits:2,maximumFractionDigits:2});}'
        .'function qCalc(){var r=document.querySelectorAll("#qit tbody tr"),sum=0;for(var i=0;i<r.length;i++){r[i].cells[0].textContent=i+1;var q=r[i].querySelector("[name=\'it_qty[]\']").value,p=r[i].querySelector("[name=\'it_price[]\']").value,a=Math.round(qNum(q)*qNum(p)*100)/100;'
        .'r[i].querySelector(".qa").textContent=(q!==""||p!=="")?qFmt(a):"";sum+=a;}sum=Math.round(sum*100)/100;'
        .'var m=(document.querySelector("input[name=q_vat]:checked")||{}).value||"none",h="";'
        .'if(m==="excl"){var v=Math.round(sum*7)/100;h="รวมเป็นเงิน "+qFmt(sum)+" บาท<br>ภาษีมูลค่าเพิ่ม 7% "+qFmt(v)+" บาท<br><b>รวมทั้งสิ้น "+qFmt(sum+v)+" บาท</b>";}'
        .'else if(m==="incl"){var b=Math.round(sum*10000/107)/100;h="ราคาไม่รวมภาษี "+qFmt(b)+" บาท<br>ภาษีมูลค่าเพิ่ม 7% "+qFmt(Math.round((sum-b)*100)/100)+" บาท<br><b>รวมทั้งสิ้น "+qFmt(sum)+" บาท</b>";}'
        .'else h="<b>รวมทั้งสิ้น "+qFmt(sum)+" บาท</b>";document.getElementById("qsum").innerHTML=h;}'
        .'function qAdd(){var tb=document.querySelector("#qit tbody"),tr=tb.rows[tb.rows.length-1].cloneNode(true);var e=tr.querySelectorAll("input");for(var i=0;i<e.length;i++)e[i].value="";tb.appendChild(tr);qCalc();tr.querySelector("input").focus();}'
        .'function qDel(a){var tb=document.querySelector("#qit tbody");if(tb.rows.length>1)a.closest("tr").remove();else{var e=tb.rows[0].querySelectorAll("input");for(var i=0;i<e.length;i++)e[i].value="";}qCalc();}'
        .'document.getElementById("qit").addEventListener("input",qCalc);qCalc();</script>';
    return [$title, $html];
}

function sb_save()
{
    $id = (string) ($_GET['id'] ?? '');
    $old = $id !== '' ? sb_doc($id) : [];
    if ($id !== '' && !$old) {
        return ['ไม่พบหนังสือ', msg_box('ไม่พบหนังสือที่ต้องการแก้ไข', false)];
    }
    $type = isset(SB_TYPES[(string) ($_POST['type'] ?? '')]) ? (string) $_POST['type'] : 'ext';
    $long = ['org', 'ref', 'encl', 'sign_pos', 'approve', 'cc', 'q_vendor', 'q_cust', 'ct_a', 'ct_b', 'ct_w', 'inv_pay'];
    $d = ['type' => $type];
    foreach (array_keys(SB_FIELDS) as $k) {
        $val = str_replace("\r", '', (string) ($_POST[$k] ?? ''));
        $d[$k] = in_array($k, $long, true) ? mb_substr(trim($val), 0, 2000) : mb_substr(trim(preg_replace('/\s+/u', ' ', $val)), 0, 400);
    }
    $d['urgency'] = isset(SB_URGENCY[$d['urgency']]) ? $d['urgency'] : '';
    // ผู้ลงนามเป็นบุคลากร: ต้องมีในระบบ และชื่อตรงกับบุคลากรนั้น (ไม่ใช้ลายเซ็นของคนอื่นกับชื่อที่พิมพ์เอง)
    $sp = (int) $d['sign_pid'];
    $po = personnel_options();
    $d['sign_pid'] = isset($po[$sp]) && preg_replace('/\s+/u', '', (string) $po[$sp]) === preg_replace('/\s+/u', '', $d['sign_name']) ? $sp : 0;
    $d['sign_hide'] = !empty($_POST['sign_hide']) ? '1' : '';
    // พยานลงนามผ่านระบบ: บุคลากร (p:id) หรือผู้สมัคร/บุคคลภายนอกที่ลงทะเบียน (c:id)
    foreach (['ct_ws1', 'ct_ws2'] as $k) {
        $w = $d[$k];
        $ok = (preg_match('/^p:(\d+)$/', $w, $m) && isset($po[(int) $m[1]])) || (preg_match('/^c:(.+)$/', $w, $m) && function_exists('cust_get') && cust_get($m[1]));
        $d[$k] = $type === 'contract' && $ok ? $w : '';
    }
    if ($d['ct_ws1'] !== '' && $d['ct_ws1'] === $d['ct_ws2']) {
        $d['ct_ws2'] = '';
    }
    $d['body'] = mb_substr(rtrim(str_replace("\r", '', (string) ($_POST['body'] ?? ''))), 0, 20000);
    $dt = trim((string) ($_POST['date'] ?? ''));
    $d['date'] = $dt !== '' ? be_date_to_iso($dt, '') : '';
    if ($dt !== '' && $d['date'] === '') {
        return ['ออกหนังสือ', msg_box('รูปแบบวันที่ไม่ถูกต้อง (วว/ดด/ปปปป)', false).sb_form($id, $type)[1]];
    }
    $d['q_issuer'] = $type === 'quote' && $d['q_issuer'] === 'vendor' ? 'vendor' : 'school';
    $d['q_vat'] = isset(SB_VAT[$d['q_vat']]) ? $d['q_vat'] : 'none';
    $d['q_valid'] = preg_replace('/\D/', '', $d['q_valid']);
    $d['q_deliver'] = preg_replace('/\D/', '', $d['q_deliver']);
    $d['q_items'] = [];
    $qn = $type === 'invoice' ? 'ออกใบแจ้งหนี้' : 'ออกใบเสนอราคา';
    if ($type === 'quote' || $type === 'invoice') {
        $num = fn($x) => trim(str_replace([',', ' '], '', (string) $x));
        $ds = (array) ($_POST['it_desc'] ?? []);
        foreach ($ds as $i => $desc) {
            $desc = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $desc)), 0, 300);
            $qty = $num($_POST['it_qty'][$i] ?? '');
            $price = $num($_POST['it_price'][$i] ?? '');
            if ($desc === '' && $qty === '' && $price === '') {
                continue;
            }
            if (($qty !== '' && !is_numeric($qty)) || ($price !== '' && !is_numeric($price))) {
                $_POST['it_desc'] = $ds;
                return [$qn, msg_box('จำนวน/ราคาต่อหน่วย ต้องเป็นตัวเลข (รายการที่ '.($i + 1).')', false).sb_form($id, $type)[1]];
            }
            $d['q_items'][] = [$desc, $qty, mb_substr(trim((string) ($_POST['it_unit'][$i] ?? '')), 0, 40), $price];
            if (count($d['q_items']) >= 100) {
                break;
            }
        }
        $d['q_plans'] = [];
        foreach ($type === 'quote' ? (array) ($_POST['pl_name'] ?? []) : [] as $i => $pn) {
            $pn = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $pn)), 0, 200);
            $pp = $num($_POST['pl_price'][$i] ?? '');
            if ($pn === '' && $pp === '') {
                continue;
            }
            if ($pp !== '' && !is_numeric($pp)) {
                return ['ออกใบเสนอราคา', msg_box('ราคาในประมาณการค่าใช้จ่ายต้องเป็นตัวเลข (แผนที่ '.($i + 1).')', false).sb_form($id, $type)[1]];
            }
            $per = (string) ($_POST['pl_period'][$i] ?? 'month');
            $d['q_plans'][] = [$pn, isset(CT_PLANS[$per]) ? $per : 'month', $pp];
            if (count($d['q_plans']) >= 30) {
                break;
            }
        }
        if (!$d['q_items'] && !$d['q_plans']) {
            return [$qn, msg_box($type === 'invoice' ? 'กรุณาใส่รายการที่เรียกเก็บอย่างน้อย ๑ รายการ' : 'กรุณาใส่รายการ หรือประมาณการค่าใช้จ่าย อย่างน้อย ๑ รายการ', false).sb_form($id, $type)[1]];
        }
        if (trim($d['q_vendor']) === '') {
            return [$qn, msg_box($type === 'invoice' ? 'กรุณาใส่ชื่อ/ที่อยู่ผู้ออกใบแจ้งหนี้' : 'กรุณาใส่ชื่อ/ที่อยู่ผู้เสนอราคา', false).sb_form($id, $type)[1]];
        }
        if ($type === 'invoice') {
            $due = trim((string) ($_POST['inv_due'] ?? ''));
            $d['inv_due'] = $due !== '' ? be_date_to_iso($due, '') : '';
            if ($due !== '' && $d['inv_due'] === '') {
                return [$qn, msg_box('รูปแบบวันที่กำหนดชำระไม่ถูกต้อง (วว/ดด/ปปปป)', false).sb_form($id, $type)[1]];
            }
            $d['inv_cust'] = function_exists('cust_get') && cust_get($d['inv_cust']) ? $d['inv_cust'] : '';
            $d['inv_qr'] = !empty($_POST['inv_qr']) ? '1' : '';
            if (trim($d['to']) === '') {
                return [$qn, msg_box('กรุณาใส่ชื่อลูกค้า (ช่อง "เรียน") หรือเลือกลูกค้าจากรายชื่อ', false).sb_form($id, $type)[1]];
            }
        }
    } elseif ($type !== 'contract' && trim($d['body']) === '') {
        return ['ออกหนังสือ', msg_box('กรุณาพิมพ์ข้อความของหนังสือ', false).sb_form($id, $type)[1]];
    }
    // หนังสือสัญญา
    $d['ct_plan'] = isset(CT_PLANS[$d['ct_plan']]) ? $d['ct_plan'] : 'month';
    $d['ct_logo'] = !empty($_POST['ct_logo']) ? '1' : '0';
    $d['ct_amount'] = (string) round((float) str_replace([',', ' '], '', $d['ct_amount']), 2);
    $d['ct_periods'] = (string) max(1, min(120, (int) $d['ct_periods']));
    $fr = (int) preg_replace('/\D/', '', strtr($d['ct_from'], array_flip(SB_TH_DIGITS)));
    if ($fr > 0) {
        $d['ct_from'] = (string) min(999, $fr);
    } else {
        unset($d['ct_from']); // ไม่ระบุ: ไม่เก็บช่องนี้ (สัญญาเดิมที่ลงนามแล้วเนื้อหายังตรงเดิม ไม่ต้องลงนามใหม่)
    }
    $d['ct_start'] = $d['ct_start'] !== '' ? be_date_to_iso($d['ct_start'], '') : '';
    $d['ct_cust'] = function_exists('cust_get') && cust_get($d['ct_cust']) ? $d['ct_cust'] : '';
    if ($type === 'contract' && (trim($d['ct_b']) === '' || $d['title'] === '')) {
        return ['ออกหนังสือสัญญา', msg_box('กรุณากรอกชื่อสัญญา (เรื่อง) และข้อมูลฝ่ายที่สอง', false).sb_form($id, $type)[1]];
    }
    if ($type === 'contract' && (float) $d['ct_amount'] < 0) {
        $d['ct_amount'] = '0';
    }
    $by = (int) date('Y', $d['date'] !== '' ? strtotime($d['date']) : time()) + 543;
    $series = SB_TYPES[$type][1];
    if ($type === 'quote' && $d['q_issuer'] === 'vendor') {
        $series = ''; // ใบเสนอราคาของร้านค้า: ใช้เลขที่ของร้าน ไม่นับทะเบียนโรงเรียน
    }
    $d['num'] = 0;
    if ($d['no'] === '' && $series !== '') {
        if ($old && ($old['no'] ?? '') !== '' && (SB_TYPES[$old['type'] ?? ''][1] ?? '') === $series && (int) ($old['by'] ?? 0) === $by) {
            // แก้ไขหนังสือเดิมแล้วลบเลขที่ทิ้ง: คงเลขเดิม
            $d['no'] = $old['no'];
            $d['num'] = (int) ($old['num'] ?? 0);
        } else {
            $fmt = (string) (sb_cfg()['fmt_'.$series] ?? '');
            if ($fmt !== '') {
                $d['num'] = sb_next_num($series, $by);
                $d['no'] = sb_format_no($fmt, $d['num'], $by);
            }
        }
    } elseif ($old && $d['no'] === ($old['no'] ?? null)) {
        $d['num'] = (int) ($old['num'] ?? 0);
    } elseif (preg_match('/(\d+)\D*$/u', strtr($d['no'], array_flip(SB_TH_DIGITS)), $m) && $series !== '') {
        // เลขที่พิมพ์เอง: นับเป็นเลขทะเบียน เพื่อให้เลขอัตโนมัติถัดไปต่อจากเลขนี้ (เฉพาะรูปแบบ {n}/... หรือ .../{n})
        $fmt = (string) (sb_cfg()['fmt_'.$series] ?? '');
        if ($fmt !== '' && preg_match('/^'.str_replace(['\{n\}', '\{y\}'], ['(\d+)', '\d+'], preg_quote(strtr($fmt, array_flip(SB_TH_DIGITS)), '/')).'$/u', strtr($d['no'], array_flip(SB_TH_DIGITS)), $mm)) {
            $d['num'] = (int) $mm[1];
        }
    }
    $d['by'] = $by;
    $d['created_by'] = (int) ($old['created_by'] ?? (me()['id'] ?? 0));
    if (($old['inv_bill'] ?? '') !== '') {
        $d['inv_bill'] = $old['inv_bill']; // ใบแจ้งหนี้ที่สร้างจากยอดชำระ
    }
    if ($id === '') {
        $id = (string) round(microtime(true) * 1000);
    } elseif ((int) ($old['by'] ?? $by) !== $by) {
        q('DELETE FROM {mis_data} WHERE `kind`=\'sb_doc\' AND `r1`=?', [$id]); // ย้ายปีทะเบียน
    }
    md_set('sb_doc', $id, (string) $by, '', json_encode($d, JSON_UNESCAPED_UNICODE));
    if (($_POST['then'] ?? '') === 'print') {
        redirect(a_url('sb_letter', '&func=Print&id='.rawurlencode($id).'&back=1'));
    }
    admin_done('sb_letter', '&y='.$by);
}

/* ================================================================ ผู้ลงนาม / ลายเซ็น */

/** บุคลากรที่เลือกเป็นผู้ลงนามได้ [id => [ชื่อ, ตำแหน่งสำหรับลงนาม, มีลายเซ็น]] */
function sb_signer_map(): array
{
    static $m = null;
    if ($m !== null) {
        return $m;
    }
    $school = (string) cfg('school_name', 'โรงเรียนดรุณราษฎร์วิทยา');
    $ex = [];
    foreach (executives() as [$pid, $pos]) {
        $ex[(int) $pid] ??= $pos;
    }
    $m = [];
    foreach (personnel_rows() as $p) {
        $id = (int) $p['id'];
        $pos = trim((string) ($ex[$id] ?? cat('position', $p['position'] ?? 0, '')));
        if ($pos !== '' && preg_match('/ผู้อำนวยการ$/u', $pos) && mb_strpos($pos, 'โรงเรียน') === false) {
            $pos .= $school; // ผู้อำนวยการ / รองผู้อำนวยการ -> ...โรงเรียน<ชื่อ>
        }
        $m[$id] = [(string) $p['name'], $pos, person_sign_url($id) !== ''];
    }
    return $m;
}

/** URL ลายเซ็นของผู้ลงนามในเอกสารฉบับนี้ หรือ '' (บุคคลภายนอก / ติ๊กไม่แสดง / ยังไม่อัปโหลด) */
function sb_sign_url(array $d): string
{
    if (($d['sign_hide'] ?? '') !== '') {
        return '';
    }
    $pid = array_key_exists('sign_pid', $d) ? (int) $d['sign_pid'] : person_id_by_name((string) ($d['sign_name'] ?? ''));
    if ($pid <= 0) {
        return '';
    }
    $u = person_sign_url($pid);
    if ($u === '' && $pid === person_id_by_name(rpt_signer('ผู้อำนวยการ'))) {
        $u = director_sign_url(); // ลายเซ็นที่อัปโหลดไว้ในหน้าผู้บริหาร
    }
    return $u;
}

/* ================================================================ ประมาณการค่าใช้จ่าย / หนังสือสัญญา */

/** ตารางแผนค่าใช้จ่าย (ประมาณการ) ในฟอร์มใบเสนอราคา */
function sb_plans_editor(array $plans): string
{
    $row = fn($n, $per, $pr) => '<tr><td style="padding:2px"><input type="text" name="pl_name[]" value="'.h($n).'" class="general radius grayborder" style="width:300px;height:24px;font-size:13px" placeholder="เช่น แผนมาตรฐาน (ผู้ใช้ไม่เกิน 500 คน)"/></td>'
        .'<td style="padding:2px">'.sel('pl_period[]', CT_PLANS, $per ?: 'month', 'style="width:110px;height:26px"').'</td>'
        .'<td style="padding:2px"><input type="text" name="pl_price[]" value="'.h($pr).'" class="general radius grayborder" style="width:100px;height:24px;font-size:13px;text-align:right" inputmode="decimal"/></td>'
        .'<td><a href="javascript:void(0)" onclick="var tb=this.closest(\'tbody\');if(tb.rows.length>1)this.closest(\'tr\').remove();else tb.querySelectorAll(\'input\').forEach(function(e){e.value=\'\'});" title="ลบ"><img src="../icon_tools/vec_bin_dark.png" height="14"/></a></td></tr>';
    $rows = '';
    foreach ($plans ?: [['', 'month', '']] as $p) {
        $rows .= $row((string) ($p[0] ?? ''), (string) ($p[1] ?? 'month'), (string) ($p[2] ?? ''));
    }
    return '<table id="qpl" cellpadding="0" cellspacing="0" style="font-size:13px"><thead><tr style="background:#EAF6FD"><th style="padding:4px">แผน / รายการ</th><th style="padding:4px">รอบการชำระ</th><th style="padding:4px">ราคาต่อรอบ</th><th></th></tr></thead><tbody>'.$rows.'</tbody></table>'
        .'<a href="javascript:void(0)" onclick="var tb=document.querySelector(\'#qpl tbody\'),tr=tb.rows[tb.rows.length-1].cloneNode(true);tr.querySelectorAll(\'input\').forEach(function(e){e.value=\'\'});tb.appendChild(tr);" style="display:inline-block;margin-top:6px;font-size:13px"><img src="../icon_tools/vec_add_dark.png" height="12" style="vertical-align:-1px"/> เพิ่มแผน</a>'
        .'<div class="gray_12" style="font-size:11px;margin-top:2px">พิมพ์เป็นตาราง "ประมาณการค่าใช้จ่าย" พร้อมยอดเทียบต่อปี และหมายเหตุว่าไม่ใช่ยอดเรียกเก็บจริง (ยอดจริงเป็นไปตามสัญญา) — ใช้แทนหรือร่วมกับตารางรายการได้</div>';
}

function sb_plans_print(array $plans): string
{
    $tr = '';
    foreach ($plans as $i => [$n, $per, $pr]) {
        $price = $pr !== '' ? (float) $pr : null;
        $yr = $price === null ? null : ($per === 'month' ? $price * 12 : ($per === 'year' ? $price : null));
        $tr .= '<tr><td class="c">'.sb_t((string) ($i + 1)).'</td><td>'.sb_t((string) $n).'</td><td class="c">'.h(CT_PLANS[$per] ?? '').'</td><td class="r">'.sb_money($price).'</td><td class="r">'.($yr === null ? '-' : sb_money($yr)).'</td></tr>';
    }
    if ($tr === '') {
        return '';
    }
    return '<div class="b" style="margin-top:12pt">ประมาณการค่าใช้จ่าย</div>'
        .'<table class="qt" style="margin-top:4pt"><thead><tr><th style="width:1.2cm">ลำดับ</th><th>แผน / รายการ</th><th style="width:2.4cm">รอบการชำระ</th><th style="width:3cm">ราคาต่อรอบ<br>(บาท)</th><th style="width:3.2cm">ประมาณการต่อปี<br>(บาท)</th></tr></thead><tbody>'.$tr.'</tbody></table>'
        .'<div class="qnote">* ราคาข้างต้นเป็นราคาประมาณการเพื่อประกอบการพิจารณาเท่านั้น <b>ไม่ใช่ยอดเรียกเก็บจริง</b> ยอดที่ต้องชำระจริงเป็นไปตามสัญญาที่ตกลงกัน</div>';
}

/** เลือกผู้สมัครเป็นคู่สัญญา (เติมข้อมูลฝ่ายที่สองให้) */
function sb_ct_cust_sel(string $cur, string $name = 'ct_cust'): string
{
    $map = [];
    $opts = '<option value="">- ไม่เชื่อมกับผู้สมัคร (พิมพ์ข้อมูลเอง) -</option>';
    foreach (function_exists('cust_all') ? cust_all() : [] as $id => $c) {
        $id = (string) $id; // รหัสตัวเลขล้วนกลายเป็น int เมื่อเป็นคีย์อาร์เรย์ — เทียบแบบข้อความ
        if (($c['status'] ?? '') !== 'active' && $id !== $cur) {
            continue;
        }
        $tax = ($c['taxid'] ?? '') !== '' ? 'เลขประจำตัวผู้เสียภาษี/บัตรประชาชน '.$c['taxid'] : '';
        $b = trim(cust_label($c)."\n".trim((string) ($c['address'] ?? '')).($tax !== '' ? "\n".$tax : ''));
        $map[$id] = [$b, (string) ($c['name'] ?? ''), cust_label($c), trim(trim((string) ($c['address'] ?? ''))."\n".$tax)];
        $opts .= '<option value="'.h($id).'"'.($id === $cur ? ' selected' : '').'>'.h(cust_label($c)).'</option>';
    }
    $fill = $name === 'inv_cust' ? 'f.elements.to.value=m[2];f.elements.q_cust.value=m[3];' : 'f.elements.ct_b.value=m[0];f.elements.ct_b_rep.value=m[1];';
    return '<select name="'.h($name).'" class="general radius grayborder" style="width:420px;height:25px" onchange="var m='.h(json_encode($map ?: new stdClass(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)).'[this.value],f=this.form;if(m){'.$fill.'}">'.$opts.'</select>';
}

/** เลือกพยานที่ลงนามผ่านระบบ (บุคลากร / ผู้สมัครหรือบุคคลภายนอกที่ลงทะเบียน) + สถานะการลงนาม */
function sb_ct_wit_sel(string $w1, string $w2, string $docId): string
{
    $opt = function (string $cur) {
        $o = '<option value="">- เซ็นมือบนกระดาษ (ไม่ลงนามในระบบ) -</option><optgroup label="ครู / บุคลากร (ลงนามในระบบสารสนเทศ)">';
        foreach (personnel_options() as $id => $n) {
            $o .= '<option value="p:'.(int) $id.'"'.('p:'.$id === $cur ? ' selected' : '').'>'.h((string) $n).'</option>';
        }
        $o .= '</optgroup><optgroup label="บุคคลภายนอก (ลงทะเบียนผู้สมัคร แล้วลงนามในหน้าผู้สมัคร)">';
        foreach (function_exists('cust_all') ? cust_all() : [] as $id => $c) {
            $id = (string) $id;
            if (($c['status'] ?? '') === 'active' || 'c:'.$id === $cur) {
                $o .= '<option value="c:'.h($id).'"'.('c:'.$id === $cur ? ' selected' : '').'>'.h(cust_label($c)).'</option>';
            }
        }
        return $o.'</optgroup>';
    };
    $doc = $docId !== '' ? sb_doc($docId) : [];
    $st = function (int $n, string $who) use ($docId, $doc) {
        if ($who === '' || $docId === '' || ($doc['ct_ws'.$n] ?? '') !== $who) {
            return '';
        }
        return function_exists('ct_wit_sig') && ct_wit_sig($docId, $doc, $n) ? ' <span style="color:#1E8449;font-size:12px">✓ ลงนามแล้ว</span>' : ' <span style="color:#B9770E;font-size:12px">รอลงนาม</span>';
    };
    $sel = fn($name, $cur, $i) => '<select name="'.$name.'" class="general radius grayborder" style="width:330px;height:25px">'.$opt($cur).'</select>';
    return '<div style="margin-top:6px;font-size:13px">ลงนามผ่านระบบ: พยานคนที่ ๑ '.$sel('ct_ws1', $w1, 0).$st(1, $w1).'</div>'
        .'<div style="margin-top:4px;font-size:13px">ลงนามผ่านระบบ: พยานคนที่ ๒ '.$sel('ct_ws2', $w2, 1).$st(2, $w2).'</div>'
        .'<div class="gray_12" style="font-size:11px;margin-top:2px">เลือกครู/บุคลากร = ลงนามที่ระบบสารสนเทศ (งานรับผิดชอบหลัก &gt; ลงนามพยานสัญญา) · บุคคลภายนอกให้สมัครใช้บริการที่หน้าเข้าสู่ระบบนักเรียนก่อน แล้วลงนามที่เมนู "สัญญา" ของตนเอง · พยานที่เลือกใช้ชื่อตามข้อมูลในระบบ (ไม่ต้องพิมพ์ในช่องด้านบน) ช่องด้านบนใช้สำหรับพยานที่เซ็นมือ</div>';
}

/**
 * ข้อสัญญา บรรทัดละ ๑ ข้อ — ข้อย่อย:
 *   ขึ้นต้นด้วย "-" = ข้อย่อย ๑.๑, ๑.๒ ... ของข้อก่อนหน้า, "--" = ข้อย่อยชั้นที่สาม ๑.๑.๑
 *   หรือพิมพ์เลขเอง เช่น "๑.๑ ..." / "1.2 ..." / "ข้อ ๓ ..." (ระบบนับต่อจากเลขที่พิมพ์)
 * $n = เลขข้อหลักสุดท้าย (ใช้ต่อกับข้อการชำระเงิน)
 */
function sb_ct_clauses(string $body, ?int &$n = 0): string
{
    $ar = fn(string $x) => strtr($x, ['๐' => '0', '๑' => '1', '๒' => '2', '๓' => '3', '๔' => '4', '๕' => '5', '๖' => '6', '๗' => '7', '๘' => '8', '๙' => '9']);
    $n = 0;
    $sub = [];     // ตัวนับข้อย่อยแต่ละชั้น
    $out = '';
    foreach (explode("\n", str_replace("\r", '', $body)) as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        if (preg_match('/^(-{1,2})\s*(.*)$/u', $line, $m)) {            // ข้อย่อยแบบขีด
            $lv = strlen($m[1]);
            $txt = $m[2];
            if ($n === 0) {
                $n = 1;
            }
            $sub = array_slice($sub, 0, $lv);
            for ($i = 0; $i < $lv; $i++) {
                $sub[$i] = $sub[$i] ?? 0;
            }
            $sub[$lv - 1]++;
            $num = $n.'.'.implode('.', $sub);
        } elseif (preg_match('/^([0-9๐-๙]+(?:\.[0-9๐-๙]+){1,3})\.?\s+(.*)$/u', $line, $m)) { // ข้อย่อยพิมพ์เลขเอง
            $parts = array_map('intval', explode('.', $ar($m[1])));
            $n = $parts[0];
            $sub = array_slice($parts, 1);
            $lv = count($sub);
            $txt = $m[2];
            $num = $m[1];
        } elseif (preg_match('/^ข้อ\s*([0-9๐-๙]+)\.?\s*(.*)$/u', $line, $m)) {   // ข้อหลักพิมพ์เลขเอง
            $n = (int) $ar($m[1]);
            $sub = [];
            $out .= '<div class="p">'.sb_cn('ข้อ '.sb_t((string) $n)).sb_t(trim($m[2])).'</div>';
            continue;
        } else {
            $n++;
            $sub = [];
            $out .= '<div class="p">'.sb_cn('ข้อ '.sb_t((string) $n)).sb_t($line).'</div>';
            continue;
        }
        // ข้อย่อย: ย่อหน้าลึกขึ้นชั้นละ ๑ ซม.
        $out .= '<div class="p" style="text-indent:'.(2.5 + 1.0 * $lv).'cm;margin-top:2pt">'.sb_cn(sb_t($num)).sb_t(trim($txt)).'</div>';
    }
    return $out;
}

/**
 * เลขข้อ (ข้อ ๑ / ๑.๑) เป็นก้อนเดียว ไม่มีช่องว่างให้การจัดชิดขอบไปยืด
 * (ข้อความภาษาไทยมีช่องว่างน้อย เบราว์เซอร์จึงไปถ่างช่องว่างหลังเลขข้อจนห่างมาก)
 */
function sb_cn(string $numHtml): string
{
    return '<span class="cn">'.$numHtml.'</span>';
}

/** ข้อสัญญาเรื่องการชำระเงิน */
function sb_ct_pay_clause(array $d): string
{
    $amt = (float) ($d['ct_amount'] ?? 0);
    if ($amt <= 0) {
        return '';
    }
    $la = (string) ($d['ct_la'] ?: 'ฝ่ายที่หนึ่ง');
    $lb = (string) ($d['ct_lb'] ?: 'ฝ่ายที่สอง');
    $plan = (string) ($d['ct_plan'] ?? 'once');
    $n = $plan === 'once' ? 1 : max(1, (int) ($d['ct_periods'] ?? 1));
    $money = fn($x) => number_format($x, 2).' บาท ('.sb_bahttext($x).')';
    $start = (string) ($d['ct_start'] ?? '');
    $from = max(0, (int) ($d['ct_from'] ?? 0)); // 0 = ไม่ระบุ
    $no = $from ? ($n > 1 ? ' (งวดที่ '.$from.' ถึงงวดที่ '.($from + $n - 1).')' : ' (งวดที่ '.$from.')') : '';
    $due = $start !== '' ? ' โดยชำระ'.($from > 1 ? 'งวดที่ '.$from.' ' : 'งวดแรก').'ภายในวันที่ '.strip_tags(sb_date($start, 'be')) : '';
    $per = ['month' => 'เดือน', 'year' => 'ปี'][$plan] ?? '';
    $txt = $plan === 'once'
        ? $lb.'ตกลงชำระค่าตอบแทนตามสัญญานี้ให้แก่'.$la.' เป็นเงินจำนวน '.$money($amt).$no.$due
        : $lb.'ตกลงชำระค่าตอบแทนตามสัญญานี้ให้แก่'.$la.' เป็นราย'.$per.' '.$per.'ละ '.$money($amt).' จำนวน '.$n.' งวด'.$no.' รวมเป็นเงินทั้งสิ้น '.$money($amt * $n).$due
            .($start !== '' ? ' และงวดถัดไปภายในวันเดียวกันของทุก'.$per : '');
    return $txt.' ผ่านการชำระด้วย QR พร้อมเพย์ในระบบสารสนเทศของโรงเรียน หรือช่องทางอื่นที่'.$la.'กำหนด และแนบหลักฐานการชำระเงินทุกครั้ง';
}

function sb_contract_print(array $d): string
{
    $v = fn($k) => (string) ($d[$k] ?? '');
    $la = $v('ct_la') ?: 'ฝ่ายที่หนึ่ง';
    $lb = $v('ct_lb') ?: 'ฝ่ายที่สอง';
    $b = array_values(array_filter(array_map('trim', explode("\n", $v('ct_b'))), 'strlen'));
    $bName = $b[0] ?? '';
    $title = preg_replace('/^สัญญา/u', '', $v('title'));
    $pre = 'สัญญาฉบับนี้ทำขึ้น ณ '.$v('place').' เมื่อวันที่ '.strip_tags(sb_date($v('date'), 'be')).' ระหว่าง '.preg_replace('/\s+/u', ' ', $v('ct_a'))
        .($v('sign_name') !== '' ? ' โดย'.$v('sign_name').($v('sign_pos') !== '' ? ' ตำแหน่ง'.preg_replace('/\s+/u', ' ', $v('sign_pos')) : '') : '')
        .' ซึ่งต่อไปในสัญญานี้เรียกว่า “'.$la.'” ฝ่ายหนึ่ง กับ '.implode(' ', $b).($v('ct_b_rep') !== '' && $v('ct_b_rep') !== $bName ? ' โดย'.$v('ct_b_rep').($v('ct_b_pos') !== '' ? ' ตำแหน่ง'.$v('ct_b_pos') : '') : '')
        .' ซึ่งต่อไปในสัญญานี้เรียกว่า “'.$lb.'” อีกฝ่ายหนึ่ง';
    $cl = sb_ct_clauses($v('body'), $n);
    if (($pc = sb_ct_pay_clause($d)) !== '') {
        $n++;
        $cl .= '<div class="p">'.sb_cn('ข้อ '.sb_t((string) $n)).sb_t($pc).'</div>';
    }
    $sigA = sb_sign_url($d);
    $box = fn($role, $name, $pos = '', $sig = '') => '<div><span class="r1">ลงชื่อ <span class="ln">'.($sig !== '' ? '<img class="sgimg sgn" src="'.h($sig).'" alt="" style="bottom:-.2cm"/>' : '').'</span> '.h($role).'</span>'
        .'<br>('.($name !== '' ? sb_t($name) : '<span style="display:inline-block;width:5cm"></span>').')'.($pos !== '' ? '<br>'.sb_lines($pos) : '').'</div>';
    $w = array_slice(array_values(array_filter(array_map('trim', explode("\n", $v('ct_w'))), 'strlen')), 0, 2);
    // ฝ่ายที่สองลงนามผ่านระบบแล้ว (ตรงกับสัญญาฉบับนี้)
    $ps = function_exists('ct_party_sig') ? ct_party_sig($v('_id'), array_diff_key($d, ['_id' => 1])) : null;
    $sigB = $box($lb, $v('ct_b_rep') ?: $bName, $v('ct_b_pos'), $ps['src'] ?? '');
    if ($ps) {
        $t = strtotime($ps['at']);
        $sigB = substr($sigB, 0, -6).'<br><span style="font-size:12pt;color:#555">ลงนามผ่านระบบเมื่อ '.strip_tags(sb_date(date('Y-m-d', $t))).' เวลา '.sb_t(date('H:i', $t)).' น.</span></div>';
    }
    // พยาน: ลงนามผ่านระบบแล้ว (ตรงกับสัญญาฉบับนี้) แสดงลายเซ็น / ชื่อจากบุคลากรหรือผู้สมัครที่เลือก
    $wit = '';
    $typed = $w; // ชื่อที่พิมพ์ = พยานที่เซ็นมือ ใช้กับลำดับที่ไม่ได้เลือกผู้ลงนามผ่านระบบ
    foreach ([1, 2] as $n) {
        if ($v('ct_ws'.$n) !== '' && function_exists('ct_wit_name')) {
            $typed = array_values(array_filter($typed, fn($x) => preg_replace('/\s+/u', '', $x) !== preg_replace('/\s+/u', '', ct_wit_name($v('ct_ws'.$n)))));
        }
    }
    foreach ([1, 2] as $n) {
        $who = $v('ct_ws'.$n);
        $nm = $who !== '' && function_exists('ct_wit_name') ? ct_wit_name($who) : (string) array_shift($typed);
        $ws = $who !== '' && function_exists('ct_wit_sig') ? ct_wit_sig($v('_id'), array_diff_key($d, ['_id' => 1]), $n) : null;
        $bx = $box('พยาน', $nm, '', $ws['src'] ?? '');
        if ($ws) {
            $t = strtotime($ws['at']);
            $bx = substr($bx, 0, -6).'<br><span style="font-size:12pt;color:#555">ลงนามผ่านระบบเมื่อ '.strip_tags(sb_date(date('Y-m-d', $t))).' เวลา '.sb_t(date('H:i', $t)).' น.</span></div>';
        }
        $wit .= $bx;
    }
    $sigs = $box($la, $v('sign_name'), $v('sign_pos'), $sigA).$sigB.$wit;
    return (($d['ct_logo'] ?? '1') !== '0' ? '<div class="c"><img src="'.h(rpt_logo()).'" alt="" style="height:2.5cm;margin-bottom:6pt"/></div>' : '')
        .'<div class="c b" style="font-size:20pt">สัญญา'.sb_t($title).'</div>'
        .($v('no') !== '' ? '<div style="text-align:right;margin-top:4pt">สัญญาเลขที่ '.sb_t($v('no')).'</div>' : '')
        .'<div class="p" style="margin-top:12pt">'.sb_t($pre).'</div><div class="p">คู่สัญญาได้ตกลงกันมีข้อความดังต่อไปนี้</div>'.$cl
        .'<div class="p" style="margin-top:12pt">สัญญานี้ทำขึ้นเป็นสองฉบับ มีข้อความถูกต้องตรงกัน คู่สัญญาได้อ่านและเข้าใจข้อความโดยละเอียดตลอดแล้ว จึงได้ลงลายมือชื่อไว้เป็นสำคัญต่อหน้าพยาน และคู่สัญญาต่างยึดถือไว้ฝ่ายละหนึ่งฉบับ</div>'
        .'<div class="csig">'.$sigs.'</div>';
}

/* ================================================================ ใบเสนอราคา */

/** ชื่อ/ที่อยู่โรงเรียนสำหรับหัวใบเสนอราคา */
function sb_quote_school(): string
{
    $c = sb_cfg();
    return trim($c['org']."\n".($c['tel'] !== '' ? 'โทร. '.$c['tel'] : '').($c['email'] !== '' ? ' อีเมล '.$c['email'] : ''));
}

/** แถวรายการในฟอร์ม */
function sb_quote_row(string $desc, string $qty, string $unit, string $price): string
{
    $in = fn($n, $val, $w, $al = 'left') => '<input type="text" name="'.$n.'[]" value="'.h($val).'" class="general radius grayborder" style="width:'.$w.'px;height:24px;font-size:13px;text-align:'.$al.'"'.($al === 'right' ? ' inputmode="decimal"' : '').'/>';
    return '<tr><td style="padding:2px 4px;text-align:center;color:#888"></td><td style="padding:2px">'.$in('it_desc', $desc, 290).'</td><td style="padding:2px">'.$in('it_qty', $qty, 62, 'right').'</td>'
        .'<td style="padding:2px">'.$in('it_unit', $unit, 62).'</td><td style="padding:2px">'.$in('it_price', $price, 88, 'right').'</td>'
        .'<td class="qa" style="padding:2px 6px;text-align:right;white-space:nowrap"></td><td><a href="javascript:void(0)" onclick="qDel(this)" title="ลบรายการ"><img src="../icon_tools/vec_bin_dark.png" height="14"/></a></td></tr>';
}

/** ยอดเงิน: ['rows' => [[ลำดับ, รายการ, จำนวน, หน่วย, ราคา, จำนวนเงิน]], 'sum', 'base', 'vat', 'total'] */
function sb_quote_calc(array $d): array
{
    $rows = [];
    $sum = 0.0;
    foreach ((array) ($d['q_items'] ?? []) as $i => $it) {
        $q = (float) ($it[1] ?? 0);
        $p = (float) ($it[3] ?? 0);
        $a = round($q * $p, 2);
        $sum += $a;
        $rows[] = [$i + 1, (string) ($it[0] ?? ''), (string) ($it[1] ?? ''), (string) ($it[2] ?? ''), ($it[3] ?? '') !== '' ? $p : null, (($it[1] ?? '') !== '' || ($it[3] ?? '') !== '') ? $a : null];
    }
    $sum = round($sum, 2);
    $m = (string) ($d['q_vat'] ?? 'none');
    if ($m === 'excl') {
        $vat = round($sum * 0.07, 2);
        return ['rows' => $rows, 'sum' => $sum, 'base' => $sum, 'vat' => $vat, 'total' => round($sum + $vat, 2)];
    }
    if ($m === 'incl') {
        $base = round($sum * 100 / 107, 2);
        return ['rows' => $rows, 'sum' => $sum, 'base' => $base, 'vat' => round($sum - $base, 2), 'total' => $sum];
    }
    return ['rows' => $rows, 'sum' => $sum, 'base' => $sum, 'vat' => 0.0, 'total' => $sum];
}

/** อ่านจำนวนเต็มเป็นภาษาไทย (ไม่มีหน่วยเงิน) */
function sb_thai_int(int $n): string
{
    if ($n === 0) {
        return 'ศูนย์';
    }
    $dg = ['', 'หนึ่ง', 'สอง', 'สาม', 'สี่', 'ห้า', 'หก', 'เจ็ด', 'แปด', 'เก้า'];
    $pos = ['', 'สิบ', 'ร้อย', 'พัน', 'หมื่น', 'แสน'];
    $out = '';
    $mil = intdiv($n, 1000000);
    $rest = $n % 1000000;
    if ($mil > 0) {
        $out = sb_thai_int($mil).'ล้าน';
    }
    $str = (string) $rest;
    $len = strlen($str);
    for ($i = 0; $i < $len; $i++) {
        $x = (int) $str[$i];
        $p = $len - $i - 1;
        if ($x === 0) {
            continue;
        }
        if ($p === 1 && $x === 1) {
            $out .= 'สิบ';
        } elseif ($p === 1 && $x === 2) {
            $out .= 'ยี่สิบ';
        } elseif ($p === 0 && $x === 1 && ($n > 9)) {
            $out .= 'เอ็ด';
        } else {
            $out .= $dg[$x].$pos[$p];
        }
    }
    return $out;
}

/** จำนวนเงินเป็นตัวอักษร เช่น หนึ่งพันสองร้อยห้าสิบบาทห้าสิบสตางค์ / ...บาทถ้วน */
function sb_bahttext(float $amt): string
{
    $amt = round(abs($amt), 2);
    $baht = (int) floor($amt + 1e-9);
    $st = (int) round(($amt - $baht) * 100);
    if ($st === 100) {
        $baht++;
        $st = 0;
    }
    if ($baht === 0 && $st > 0) {
        return sb_thai_int($st).'สตางค์';
    }
    return sb_thai_int($baht).'บาท'.($st > 0 ? sb_thai_int($st).'สตางค์' : 'ถ้วน');
}

function sb_money(?float $x): string
{
    return $x === null ? '' : sb_t(number_format($x, 2));
}

/** เนื้อหาใบเสนอราคาสำหรับพิมพ์ */
function sb_quote_print(array $d): string
{
    $v = fn($k) => (string) ($d[$k] ?? '');
    $c = sb_quote_calc($d);
    $lines = array_values(array_filter(array_map('trim', explode("\n", $v('q_vendor'))), 'strlen'));
    $head = '<div class="qname">'.sb_t($lines[0] ?? '').'</div>'.(count($lines) > 1 ? '<div>'.implode('<br>', array_map('sb_t', array_slice($lines, 1))).'</div>' : '');
    $logo = $v('q_issuer') === 'school' && sb_logo_on() ? '<img src="'.h(rpt_logo()).'" alt="" class="qlogo"/>' : '';
    $tr = '';
    foreach ($c['rows'] as [$no, $desc, $qty, $unit, $price, $amt]) {
        $tr .= '<tr><td class="c">'.sb_t((string) $no).'</td><td>'.sb_t($desc).'</td><td class="r">'.sb_t($qty).'</td><td class="c">'.sb_t($unit).'</td><td class="r">'.sb_money($price).'</td><td class="r">'.sb_money($amt).'</td></tr>';
    }
    $m = $v('q_vat') ?: 'none';
    $tot = '';
    if ($m === 'excl') {
        $tot .= '<tr><td colspan="5" class="r">รวมเป็นเงิน</td><td class="r">'.sb_money($c['sum']).'</td></tr>'
            .'<tr><td colspan="5" class="r">ภาษีมูลค่าเพิ่ม '.sb_t('7').'%</td><td class="r">'.sb_money($c['vat']).'</td></tr>';
    } elseif ($m === 'incl') {
        $tot .= '<tr><td colspan="5" class="r">ราคาสินค้า/บริการ (ไม่รวมภาษีมูลค่าเพิ่ม)</td><td class="r">'.sb_money($c['base']).'</td></tr>'
            .'<tr><td colspan="5" class="r">ภาษีมูลค่าเพิ่ม '.sb_t('7').'%</td><td class="r">'.sb_money($c['vat']).'</td></tr>';
    }
    $tot .= '<tr class="qtot"><td colspan="3" class="c">('.sb_bahttext($c['total']).')</td><td colspan="2" class="r b">รวมเป็นเงินทั้งสิ้น'.($m === 'incl' ? '<br><span style="font-weight:normal;font-size:13pt">(รวมภาษีมูลค่าเพิ่มแล้ว)</span>' : '').'</td><td class="r b">'.sb_money($c['total']).'</td></tr>';
    $cond = '';
    if ($v('q_valid') !== '') {
        $cond .= '<div>ยืนราคา '.sb_t($v('q_valid')).' วัน นับจากวันที่เสนอราคา</div>';
    }
    if ($v('q_deliver') !== '') {
        $cond .= '<div>กำหนดส่งมอบภายใน '.sb_t($v('q_deliver')).' วัน นับจากวันที่ได้รับใบสั่งซื้อ/สั่งจ้าง</div>';
    }
    if (trim($v('body')) !== '') {
        $cond .= sb_row('หมายเหตุ', sb_lines($v('body')));
    }
    $sigName = $v('sign_name') !== '' ? sb_t($v('sign_name')) : '<span style="display:inline-block;width:5cm"></span>';
    return '<div class="qhead">'.$logo.'<div class="qorg">'.$head.'</div><div class="qtitle">ใบเสนอราคา</div></div>'
        .'<div class="qinfo"><div class="qto">'.sb_row('เรียน', sb_t($v('to')).(trim($v('q_cust')) !== '' ? '<br>'.sb_lines($v('q_cust')) : '')).'</div>'
        .'<div class="qno"><div>เลขที่ '.($v('no') !== '' ? sb_t($v('no')) : '<span style="display:inline-block;width:3cm"></span>').'</div><div>วันที่ '.sb_date($v('date')).'</div></div></div>'
        .($v('title') !== '' ? sb_row('เรื่อง', sb_t($v('title')), 'margin-top:6pt') : '')
        .'<div class="p" style="margin-top:8pt">'.($v('q_issuer') === 'vendor' ? 'ข้าพเจ้า ' : '').sb_t($lines[0] ?? '').($c['rows'] ? ' ขอเสนอราคาพัสดุ/บริการ ดังรายการต่อไปนี้' : ' ขอเสนอประมาณการค่าใช้จ่าย ดังต่อไปนี้').'</div>'
        .($c['rows'] ? '<table class="qt"><thead><tr><th style="width:1.2cm">ลำดับ</th><th>รายการ</th><th style="width:1.7cm">จำนวน</th><th style="width:1.6cm">หน่วย</th><th style="width:2.5cm">ราคาต่อหน่วย<br>(บาท)</th><th style="width:2.7cm">จำนวนเงิน<br>(บาท)</th></tr></thead>'
        .'<tbody>'.$tr.'</tbody><tfoot>'.$tot.'</tfoot></table>' : '')
        .sb_plans_print(is_array($d['q_plans'] ?? null) ? $d['q_plans'] : [])
        .($cond !== '' ? '<div class="qcond">'.$cond.'</div>' : '')
        .'<div class="sig"><div class="cl"><span class="ghost">ขอแสดงความนับถือ</span></div><div class="sw"><div class="si">'
        .'<div style="height:1.4cm"></div><div>ลงชื่อ<span class="dl in" style="width:5cm;position:relative">'.(($su = sb_sign_url($d)) !== '' ? '<img class="sgimg sgn" src="'.h($su).'" alt="" style="bottom:-.15cm"/>' : '').'</span>ผู้เสนอราคา</div><div>('.$sigName.')</div>'
        .($v('sign_pos') !== '' ? '<div>'.sb_lines($v('sign_pos')).'</div>' : '').'</div></div></div>';
}

/* ================================================================ ใบแจ้งหนี้ */

/** ช่องทางการชำระเงินเริ่มต้น จากตั้งค่าบัญชีรับชำระเงิน */
function sb_invoice_pay_default(): string
{
    if (!function_exists('pay_cfg')) {
        return '';
    }
    $c = pay_cfg();
    $l = [];
    if (trim((string) $c['bank']) !== '' || trim((string) $c['acc_no']) !== '') {
        $l[] = trim('โอนเข้าบัญชี'.($c['bank'] !== '' ? 'ธนาคาร'.preg_replace('/^ธนาคาร/u', '', (string) $c['bank']) : '').($c['branch'] !== '' ? ' สาขา'.preg_replace('/^สาขา/u', '', (string) $c['branch']) : ''));
        $l[] = trim(($c['acc_name'] !== '' ? 'ชื่อบัญชี '.$c['acc_name'] : '').($c['acc_no'] !== '' ? ' เลขที่บัญชี '.$c['acc_no'] : ''));
    }
    if (trim((string) $c['promptpay']) !== '') {
        $l[] = 'หรือสแกน QR พร้อมเพย์ ชื่อผู้รับเงิน '.pay_payee();
    }
    return implode("\n", array_filter($l, 'strlen'));
}

/** ตารางรายการ + ยอดรวม (ใช้ร่วม ใบแจ้งหนี้) */
function sb_items_table(array $d): string
{
    $c = sb_quote_calc($d);
    $tr = '';
    foreach ($c['rows'] as [$no, $desc, $qty, $unit, $price, $amt]) {
        $tr .= '<tr><td class="c">'.sb_t((string) $no).'</td><td>'.sb_t($desc).'</td><td class="r">'.sb_t($qty).'</td><td class="c">'.sb_t($unit).'</td><td class="r">'.sb_money($price).'</td><td class="r">'.sb_money($amt).'</td></tr>';
    }
    $m = (string) ($d['q_vat'] ?? '') ?: 'none';
    $tot = '';
    if ($m === 'excl') {
        $tot .= '<tr><td colspan="5" class="r">รวมเป็นเงิน</td><td class="r">'.sb_money($c['sum']).'</td></tr>'
            .'<tr><td colspan="5" class="r">ภาษีมูลค่าเพิ่ม '.sb_t('7').'%</td><td class="r">'.sb_money($c['vat']).'</td></tr>';
    } elseif ($m === 'incl') {
        $tot .= '<tr><td colspan="5" class="r">ราคาสินค้า/บริการ (ไม่รวมภาษีมูลค่าเพิ่ม)</td><td class="r">'.sb_money($c['base']).'</td></tr>'
            .'<tr><td colspan="5" class="r">ภาษีมูลค่าเพิ่ม '.sb_t('7').'%</td><td class="r">'.sb_money($c['vat']).'</td></tr>';
    }
    $tot .= '<tr class="qtot"><td colspan="3" class="c">('.sb_bahttext($c['total']).')</td><td colspan="2" class="r b">รวมเป็นเงินทั้งสิ้น'.($m === 'incl' ? '<br><span style="font-weight:normal;font-size:13pt">(รวมภาษีมูลค่าเพิ่มแล้ว)</span>' : '').'</td><td class="r b">'.sb_money($c['total']).'</td></tr>';
    return '<table class="qt"><thead><tr><th style="width:1.2cm">ลำดับ</th><th>รายการ</th><th style="width:1.7cm">จำนวน</th><th style="width:1.6cm">หน่วย</th><th style="width:2.5cm">ราคาต่อหน่วย<br>(บาท)</th><th style="width:2.7cm">จำนวนเงิน<br>(บาท)</th></tr></thead>'
        .'<tbody>'.$tr.'</tbody><tfoot>'.$tot.'</tfoot></table>';
}

/** เนื้อหาใบแจ้งหนี้สำหรับพิมพ์ */
function sb_invoice_print(array $d): string
{
    $v = fn($k) => (string) ($d[$k] ?? '');
    $c = sb_quote_calc($d);
    $lines = array_values(array_filter(array_map('trim', explode("\n", $v('q_vendor'))), 'strlen'));
    $head = '<div class="qname">'.sb_t($lines[0] ?? '').'</div>'.(count($lines) > 1 ? '<div>'.implode('<br>', array_map('sb_t', array_slice($lines, 1))).'</div>' : '');
    $no = $v('no') !== '' ? sb_t($v('no')) : '<span style="display:inline-block;width:3cm"></span>';
    $pay = trim($v('inv_pay'));
    $qr = $v('inv_qr') !== '' && function_exists('pay_cfg') && pay_cfg()['promptpay'] !== '' && $c['total'] > 0;
    $payBox = ($pay !== '' || $qr) ? '<div class="ivpay">'.($qr ? '<div class="ivqr">'.pay_qr_html($c['total'], 'ivqr').'</div>' : '')
        .'<div class="ivpt"><b>ช่องทางการชำระเงิน</b>'.($pay !== '' ? '<div>'.sb_lines($pay).'</div>' : '')
        .($qr ? '<div style="color:#C00;font-weight:bold;margin-top:4pt">โปรดตรวจสอบชื่อผู้รับเงินในแอปธนาคารให้ตรงกับ “'.sb_t(pay_payee()).'” ก่อนยืนยันการโอน</div>' : '').'</div></div>' : '';
    $sigName = $v('sign_name') !== '' ? sb_t($v('sign_name')) : '<span style="display:inline-block;width:5cm"></span>';
    return '<div class="qhead">'.(sb_logo_on() ? '<img src="'.h(rpt_logo()).'" alt="" class="qlogo"/>' : '').'<div class="qorg">'.$head.'</div><div class="qtitle">ใบแจ้งหนี้</div></div>'
        .'<div class="qinfo"><div class="qto">'.sb_row('เรียน', sb_t($v('to')).(trim($v('q_cust')) !== '' ? '<br>'.sb_lines($v('q_cust')) : '')).'</div>'
        .'<div class="qno"><div>เลขที่ '.$no.'</div><div>วันที่ '.sb_date($v('date')).'</div>'.($v('inv_due') !== '' ? '<div><b>กำหนดชำระ '.sb_date($v('inv_due')).'</b></div>' : '').'</div></div>'
        .($v('title') !== '' ? sb_row('เรื่อง', sb_t($v('title')), 'margin-top:6pt') : '')
        .'<div class="p" style="margin-top:8pt">'.sb_t($lines[0] ?? '').' ขอแจ้งยอดค่าสินค้า/บริการที่ต้องชำระ ดังรายการต่อไปนี้</div>'
        .sb_items_table($d)
        .$payBox
        .(trim($v('body')) !== '' ? '<div class="qcond">'.sb_row('หมายเหตุ', sb_lines($v('body'))).'</div>' : '')
        .'<div class="sig"><div class="cl"><span class="ghost">ขอแสดงความนับถือ</span></div><div class="sw"><div class="si">'
        .'<div style="height:1.4cm"></div><div>ลงชื่อ<span class="dl in" style="width:5cm;position:relative">'.(($su = sb_sign_url($d)) !== '' ? '<img class="sgimg sgn" src="'.h($su).'" alt="" style="bottom:-.15cm"/>' : '').'</span>ผู้แจ้งหนี้</div><div>('.$sigName.')</div>'
        .($v('sign_pos') !== '' ? '<div>'.sb_lines($v('sign_pos')).'</div>' : '').'</div></div></div>';
}

/* ================================================================ พิมพ์หนังสือ (A4) */

const SB_TH_DIGITS = ['0' => '๐', '1' => '๑', '2' => '๒', '3' => '๓', '4' => '๔', '5' => '๕', '6' => '๖', '7' => '๗', '8' => '๘', '9' => '๙'];

/** ข้อความสำหรับพิมพ์: escape + เลขไทย (ตามตั้งค่า) */
function sb_t(string $s): string
{
    $s = h($s);
    return (sb_cfg()['thai_digits'] ?? '1') === '1' ? strtr($s, SB_TH_DIGITS) : $s;
}

/** หลายบรรทัด -> <br> */
function sb_lines(string $s): string
{
    return implode('<br>', array_map('sb_t', explode("\n", trim($s))));
}

/** วันที่แบบหนังสือราชการ: $style = plain (๒๕ พฤศจิกายน ๒๕๖๙) | full (วันที่ ๒๕ เดือน พฤศจิกายน พ.ศ. ๒๕๖๙) | be (๒๕ พฤศจิกายน พ.ศ. ๒๕๖๙) */
function sb_date(string $iso, string $style = 'plain'): string
{
    $t = $iso !== '' ? strtotime($iso) : time();
    $day = $iso !== '' ? sb_t(date('j', $t)) : '<span style="display:inline-block;width:1.2cm"></span>';
    $mon = TH_MONTHS[(int) date('n', $t)];
    $yr = sb_t((string) ((int) date('Y', $t) + 543));
    return match ($style) {
        'full' => $day.' เดือน '.$mon.' พ.ศ. '.$yr,
        'be' => $day.' '.$mon.' พ.ศ. '.$yr,
        default => $day.' '.$mon.' '.$yr,
    };
}

/** ย่อหน้าข้อความ: บรรทัดละย่อหน้า ย่อหน้า ๒.๕ ซม. บรรทัดว่าง = เว้นบรรทัด */
function sb_paras(string $body, string $cls = 'p'): string
{
    $o = '';
    foreach (explode("\n", str_replace("\r", '', $body)) as $line) {
        $o .= trim($line) === '' ? '<div class="gap"></div>' : '<div class="'.$cls.'">'.sb_t(trim($line)).'</div>';
    }
    return $o;
}

/** แถวหัวข้อแบบห้อยบรรทัด (เรื่อง / เรียน / อ้างถึง / สิ่งที่ส่งมาด้วย) */
function sb_row(string $label, string $html, string $style = ''): string
{
    return '<div class="row"'.($style !== '' ? ' style="'.$style.'"' : '').'><span class="lb">'.$label.'</span><span class="tx">'.$html.'</span></div>';
}

/** พิมพ์ตรา (ครุฑ / โลโก้โรงเรียน) ในหนังสือที่กำลังพิมพ์หรือไม่ — ตั้งจากช่อง "ตรา" ของหนังสือ (ค่าเริ่มต้น = พิมพ์) */
function sb_logo_on(?bool $set = null): bool
{
    static $on = true;
    if ($set !== null) {
        $on = $set;
    }
    return $on;
}

/** ตราครุฑ (สูง $cm ซม.) — ปิดตรา = เว้นที่ว่างขนาดเดิมไว้ */
function sb_krut(float $cm, string $style): string
{
    if (!sb_logo_on()) {
        return '<div class="krut" style="height:'.$cm.'cm;width:'.round($cm * 0.9, 2).'cm;'.$style.';visibility:hidden"></div>';
    }
    $g = sb_garuda();
    return $g !== '' ? '<img class="krut" src="'.h($g).'" alt="ตราครุฑ" style="height:'.$cm.'cm;'.$style.'"/>'
        : '<div class="krut nokrut" style="height:'.$cm.'cm;width:'.round($cm * 0.9, 2).'cm;'.$style.'">ตราครุฑ</div>';
}

/** คำลงท้าย + ลงชื่อ: ชื่อในวงเล็บอยู่กึ่งกลางใต้คำลงท้าย (คำลงท้ายเริ่มตรงกึ่งกลางหน้ากระดาษ) */
function sb_sign(string $closing, string $name, string $pos, string $pre = '', string $sig = ''): string
{
    $anchor = $closing !== '' ? sb_t($closing) : '<span class="ghost">ขอแสดงความนับถือ</span>';
    $who = '<div style="height:1.9cm;position:relative">'.($sig !== '' ? '<img class="sgimg sgn" src="'.h($sig).'" alt=""/>' : '').'</div><div>('.($name !== '' ? sb_t($name) : '<span style="display:inline-block;width:5cm"></span>').')</div>'.($pos !== '' ? '<div>'.sb_lines($pos).'</div>' : '');
    return '<div class="sig"><div class="cl">'.$pre.$anchor.'</div><div class="sw"><div class="si">'.$who.'</div></div></div>';
}

/** ส่วนราชการเจ้าของเรื่อง โทร. โทรสาร อีเมล สำเนาส่ง */
function sb_contact(array $d): string
{
    $o = '';
    foreach ([['', 'dept'], ['โทร. ', 'tel'], ['โทรสาร ', 'fax'], ['ไปรษณีย์อิเล็กทรอนิกส์ ', 'email']] as [$l, $k]) {
        if (trim((string) ($d[$k] ?? '')) !== '') {
            $o .= '<div>'.$l.sb_t((string) $d[$k]).'</div>';
        }
    }
    $o = $o !== '' ? '<div class="contact">'.$o.'</div>' : '';
    if (trim((string) ($d['cc'] ?? '')) !== '') {
        $o .= '<div class="contact">'.sb_row('สำเนาส่ง', sb_lines((string) $d['cc'])).'</div>';
    }
    return $o;
}

function sb_urg(array $d, string $cls = 'urg'): string
{
    $u = (string) ($d['urgency'] ?? '');
    return $u !== '' ? '<div class="'.$cls.'">'.h($u).'</div>' : '';
}

function adm_sb_letter_Print(bool $post)
{
    $id = (string) ($_GET['id'] ?? '');
    $d = $id !== '' ? sb_doc($id) : [];
    if (!$d) {
        rpt_print('ไม่พบหนังสือ', '<div class="page">ไม่พบหนังสือ</div>');
    }
    sb_print_out($id, $d, null);
}

/** พิมพ์หนังสือ A4 — $bar = แถบปุ่มด้านบน (null = ปุ่มของผู้ดูแล: พิมพ์ / แก้ไข / กลับ) */
/** เนื้อหาหนังสือ (ใช้ทั้งหน้าพิมพ์ และไฟล์ PDF แนบอีเมล) */
function sb_doc_body(string $id, array $d): string
{
    $type = (string) ($d['type'] ?? 'ext');
    // หนังสือที่ออกตอนชื่อโรงเรียนยังไม่มีคำว่า "โรงเรียน": เติมให้ตอนพิมพ์
    foreach (['org', 'memo_org', 'org_name', 'place', 'to', 'sign_pos', 'ct_a', 'q_vendor', 'approve'] as $k) {
        if (isset($d[$k]) && is_string($d[$k])) {
            $d[$k] = school_name_fix_text($d[$k]);
        }
    }
    $v = fn($k) => (string) ($d[$k] ?? '');
    sb_logo_on(($d['ct_logo'] ?? '1') !== '0');
    $no = $v('no') !== '' ? sb_t($v('no')) : '<span style="display:inline-block;width:3cm"></span>';
    $body = '';
    switch ($type) {
        case 'memo':
            $body = sb_urg($d, 'urg-flow')
                .'<div class="mhead">'.sb_krut(1.5, 'position:absolute;left:0;top:0').'<div class="mtitle">บันทึกข้อความ</div></div>'
                .'<div class="mrow"><b class="ml">ส่วนราชการ</b><span class="mv">'.sb_t($v('memo_org')).'</span></div>'
                .'<div class="mrow"><span class="mh"><b class="ml">ที่</b><span class="mv">'.($v('no') !== '' ? sb_t($v('no')) : '&nbsp;').'</span></span>'
                .'<span class="mh2"><b class="ml">วันที่</b><span class="mv">'.sb_date($v('date')).'</span></span></div>'
                .'<div class="mrow"><b class="ml">เรื่อง</b><span class="mv">'.sb_t($v('title')).'</span></div>'
                .sb_row('เรียน', sb_t($v('to')), 'margin-top:8pt')
                .sb_paras($v('body'))
                .sb_sign('', $v('sign_name'), $v('sign_pos'), '', sb_sign_url($d));
            break;
        case 'order':
        case 'announce':
            $word = $type === 'order' ? 'คำสั่ง' : 'ประกาศ';
            $body = '<div class="c">'.sb_krut(3, 'display:block;margin:0 auto').'</div>'
                .'<div class="c b" style="margin-top:6pt">'.$word.sb_t($v('org_name')).'</div>'
                .($type === 'order' || $v('no') !== '' ? '<div class="c">ที่ '.$no.'</div>' : '')
                .($v('title') !== '' ? '<div class="c">เรื่อง '.sb_t($v('title')).'</div>' : '')
                .'<div class="c"><span class="dash"></span></div>'
                .sb_paras($v('body'))
                .'<div class="p" style="margin-top:12pt">'.($type === 'order' ? 'สั่ง' : 'ประกาศ').' ณ วันที่ '.sb_date($v('date'), 'be').'</div>'
                .sb_sign('', $v('sign_name'), $v('sign_pos'), '', sb_sign_url($d));
            break;
        case 'petition':
            $logo = rpt_logo();
            $appr = '';
            foreach (array_filter(array_map('trim', explode("\n", $v('approve')))) as $lab) {
                $appr .= '<div class="appr"><div class="b">'.sb_t($lab).'</div><div class="dl"></div><div class="dl"></div>'
                    .'<div class="asig">ลงชื่อ<span class="dl in" style="width:5.5cm"></span><br>(<span class="dl in" style="width:5.5cm"></span>)</div></div>';
            }
            $body = '<div class="c">'.(sb_logo_on() ? '<img src="'.h($logo).'" alt="" style="height:2.2cm"/>' : '<div style="height:2.2cm"></div>').'</div>'
                .'<div class="c b" style="font-size:20pt;margin-top:2pt">คำร้อง</div>'
                .'<div style="padding-left:7.5cm;margin-top:6pt">เขียนที่ '.sb_t($v('place')).'</div>'
                .'<div style="padding-left:7.5cm">วันที่ '.sb_date($v('date'), 'full').'</div>'
                .sb_row('เรื่อง', sb_t($v('title')), 'margin-top:8pt')
                .sb_row('เรียน', sb_t($v('to')))
                .sb_paras($v('body'))
                // ผู้ร้อง: ลงชื่อ .......... ผู้ร้อง / (ชื่อ)
                .'<div class="sig"><div class="cl"><span class="ghost">ขอแสดงความนับถือ</span></div><div class="sw"><div class="si">'
                .'<div style="height:1.2cm"></div><div>ลงชื่อ<span class="dl in" style="width:5cm"></span>ผู้ร้อง</div><div>('.($v('sender') !== '' ? sb_t($v('sender')) : '<span style="display:inline-block;width:5cm"></span>').')</div></div></div></div>'
                .($appr !== '' ? '<div class="apprs">'.$appr.'</div>' : '');
            break;
        case 'stamp':
            $body = sb_urg($d)
                .'<div class="c">'.sb_krut(3, 'display:block;margin:0 auto').'</div>'
                .'<div class="hdr"><div>ที่ '.$no.'</div></div>'
                .sb_row('ถึง', sb_t($v('to')), 'margin-top:8pt')
                .sb_paras($v('body'))
                .'<div class="sig"><div class="cl"><span class="ghost">ขอแสดงความนับถือ</span></div><div class="sw"><div class="si">'
                .'<div style="height:1.9cm"></div><div>'.sb_t($v('org_name')).'</div><div>'.sb_date($v('date')).'</div></div></div></div>'
                .sb_contact($d);
            break;
        case 'cert':
            $body = '<div class="c">'.sb_krut(3, 'display:block;margin:0 auto').'</div>'
                .'<div class="hdr"><div>ที่ '.$no.'</div><div class="org">'.sb_lines($v('org')).'</div></div>'
                .'<div class="p" style="margin-top:12pt">หนังสือฉบับนี้ให้ไว้เพื่อรับรองว่า</div>'
                .sb_paras($v('body'))
                .'<div class="p" style="margin-top:12pt">ให้ไว้ ณ วันที่ '.sb_date($v('date'), 'full').'</div>'
                .sb_sign('', $v('sign_name'), $v('sign_pos'), '', sb_sign_url($d));
            break;
        case 'quote':
            $body = sb_quote_print($d);
            break;
        case 'invoice':
            $body = sb_invoice_print($d);
            break;
        case 'contract':
            $body = sb_contract_print($d + ['_id' => $id]);
            break;
        default: // หนังสือภายนอก
            $encl = trim($v('encl'));
            $body = sb_urg($d)
                .'<div class="c">'.sb_krut(3, 'display:block;margin:0 auto').'</div>'
                .'<div class="hdr"><div>ที่ '.$no.'</div><div class="org">'.sb_lines($v('org')).'</div></div>'
                .'<div class="dt">'.sb_date($v('date')).'</div>'
                .sb_row('เรื่อง', sb_t($v('title')), 'margin-top:8pt')
                .sb_row('เรียน', sb_t($v('to')), 'margin-top:8pt')
                .(trim($v('ref')) !== '' ? sb_row('อ้างถึง', sb_lines($v('ref')), 'margin-top:8pt') : '')
                .($encl !== '' ? sb_row('สิ่งที่ส่งมาด้วย', sb_lines($encl), 'margin-top:8pt') : '')
                .sb_paras($v('body'))
                .sb_sign($v('closing'), $v('sign_name'), $v('sign_pos'), '', sb_sign_url($d))
                .sb_contact($d);
    }
    return $body;
}

function sb_print_out(string $id, array $d, ?string $bar): void
{
    $type = (string) ($d['type'] ?? 'ext');
    $v = fn($k) => (string) ($d[$k] ?? '');
    $body = sb_doc_body($id, $d);
    $thai = (sb_cfg()['thai_digits'] ?? '1') === '1';
    $back = !empty($_GET['back']) ? '<button onclick="location.href=\''.h(a_url('sb_letter')).'\'">กลับทะเบียนหนังสือ</button>' : '<button onclick="history.length>1?history.back():window.close()">กลับ</button>';
    mis_headers();
    echo '<!DOCTYPE html><html lang="th"><head><meta charset="UTF-8"><title>'.h((SB_TYPES[$type][0] ?? 'หนังสือ').($v('no') !== '' ? ' '.$v('no') : '').($v('title') !== '' ? ' '.$v('title') : '')).'</title>'
        .'<link rel="shortcut icon" href="/mis/images/favicon.ico"><link rel="stylesheet" href="/mis/css/sarabun.css"><style>'
        .'@page{size:A4;margin:2.5cm 2cm 2cm 3cm;@top-center{content:"- " counter(page'.($thai ? ',thai' : '').') " -";font-family:"TH Sarabun New";font-size:16pt;vertical-align:bottom;padding-bottom:.35cm}}'
        .'@page:first{margin-top:1.5cm;@top-center{content:none}}'
        .'*{box-sizing:border-box}body{margin:0;background:#808080}'
        .'.sheet{width:21cm;min-height:29.7cm;margin:12px auto;background:#fff;padding:1.5cm 2cm 2cm 3cm;box-shadow:0 2px 10px rgba(0,0,0,.35)}'
        .'.pg{position:relative;font-family:"TH Sarabun New",sans-serif;font-size:16pt;line-height:normal;color:#000;text-align:left}'
        .'.c{text-align:center}.b{font-weight:bold}'
        .'.krut{display:block}.nokrut{border:1px dashed #E74C3C;color:#E74C3C;font-size:11pt;display:flex;align-items:center;justify-content:center;text-align:center}'
        .'.urg{position:absolute;left:0;top:.75cm;color:#E00;font-weight:bold;font-size:32pt;line-height:1}.urg-flow{color:#E00;font-weight:bold;font-size:32pt;line-height:1.1}'
        .'.hdr{display:flex;justify-content:space-between;align-items:flex-start;margin-top:-.45cm}.hdr .org{max-width:7.2cm}'
        .'.dt{padding-left:7.5cm;margin-top:8pt}'
        .'.row{display:flex}.row .lb{white-space:nowrap;margin-right:.35cm}.row .tx{flex:1}'
        .'.p{text-indent:2.5cm;margin-top:8pt;text-align:justify;text-justify:inter-character}.cn{display:inline-block;text-indent:0;margin-right:.3em;white-space:nowrap}.gap{height:8pt}'
        .'.sig{margin-top:12pt;page-break-inside:avoid;break-inside:avoid}.sig .cl{margin-left:7.5cm;width:max-content}.sig .sw{margin-left:7.5cm;width:0;position:relative}'
        .'.ghost{visibility:hidden;display:block;height:0;overflow:hidden}.sig .si{width:11cm;text-align:center;margin-left:var(--half,1.65cm);transform:translateX(-50%)}'
        .'.contact{margin-top:14pt}.contact+.contact{margin-top:6pt}'
        .'.dash{display:inline-block;width:4.5cm;border-top:1px solid #000;vertical-align:middle;margin:6pt 0}'
        .'.mhead{position:relative;height:1.5cm;margin-bottom:2pt}.mtitle{text-align:center;font-weight:bold;font-size:29pt;line-height:1.5cm}'
        .'.mrow{display:flex;align-items:baseline;margin-top:2pt}.ml{font-size:20pt;white-space:nowrap;margin-right:.25cm}.mv{flex:1;border-bottom:1px dotted #000;padding-left:.1cm;min-height:1em}'
        .'.mh{display:flex;align-items:baseline;width:7.5cm;padding-right:.3cm}.mh2{display:flex;align-items:baseline;flex:1}'
        .'.dl{display:block;border-bottom:1px dotted #000;height:1.05em}.dl.in{display:inline-block;vertical-align:baseline;height:auto;margin:0 .15cm}'
        .'.apprs{margin-top:14pt;display:grid;grid-template-columns:1fr 1fr;gap:10pt 1cm}.appr{break-inside:avoid;page-break-inside:avoid}.asig{text-align:center;margin-top:6pt}'
        .'.qhead{display:flex;align-items:flex-start;gap:.4cm;border-bottom:1.5px solid #000;padding-bottom:6pt}.qlogo{height:2.2cm}.qorg{flex:1;line-height:1.15}.qname{font-weight:bold;font-size:20pt}'
        .'.qtitle{font-weight:bold;font-size:26pt;white-space:nowrap;align-self:center}'
        .'.qinfo{display:flex;justify-content:space-between;gap:.6cm;margin-top:10pt}.qto{flex:1}.qno{white-space:nowrap}'
        .'.ivpay{display:flex;gap:.5cm;align-items:center;margin-top:10pt;border:1px solid #000;padding:6pt 8pt;page-break-inside:avoid;break-inside:avoid;font-size:15pt}.ivqr{flex:0 0 5.2cm}.ivqr .ppqr{width:4.6cm!important;height:4.6cm!important}.ivqr div{font-size:12pt!important}.ivpt{flex:1;line-height:1.25}'
        .'.qt{width:100%;border-collapse:collapse;margin-top:8pt;font-size:15pt}.qt th,.qt td{border:1px solid #000;padding:1pt 5pt;vertical-align:top}.qt th{font-weight:bold;text-align:center;line-height:1.05;vertical-align:middle}'
        .'.qt .r{text-align:right;white-space:nowrap}.qt .c{text-align:center}.qt tr{break-inside:avoid}.qtot td{vertical-align:middle}'
        .'.qcond{margin-top:10pt}.qnote{font-size:14pt;margin-top:4pt}'
        .'.csig{display:grid;grid-template-columns:1fr 1fr;gap:22pt .8cm;margin-top:26pt;break-inside:avoid;text-align:center}.csig .ln{position:relative;display:inline-block;width:4.2cm;border-bottom:1px dotted #000;height:1.1em}.csig .r1{white-space:nowrap}'
        .'.sgimg{position:absolute;left:50%;bottom:.05cm;transform:translateX(-50%);height:1.5cm;max-width:5.5cm;object-fit:contain}'
        .'.bar{position:sticky;top:0;background:#333;color:#fff;padding:8px;text-align:center;z-index:9;font:13px Tahoma}.bar button{font:14px Tahoma;padding:4px 14px;margin:0 4px}'
        .'@media print{body{background:#fff}.sheet{width:auto;min-height:0;margin:0;padding:0;box-shadow:none}.bar{display:none}.nokrut{visibility:hidden}}'
        .'</style></head><body>'
        .'<div class="bar">'.($bar ?? '<button onclick="window.print()">🖨 พิมพ์ / บันทึกเป็น PDF</button><button onclick="location.href=\''.h(a_url('sb_letter', '&func=Edit&id='.rawurlencode($id))).'\'">แก้ไข</button>'.$back)
        .' <span style="font-size:12px">กระดาษ A4 แนวตั้ง · ระยะขอบ: ค่าเริ่มต้น · ปิด "หัวกระดาษและท้ายกระดาษ" · เปิด "กราฟิกพื้นหลัง"</span></div>'
        .'<div class="sheet"><div class="pg">'.$body.'</div></div>'
        // ชื่อในวงเล็บอยู่กึ่งกลางใต้คำลงท้าย: วัดความกว้างคำลงท้ายจริง
        .'<script>document.fonts&&document.fonts.ready.then(f);f();function f(){var s=document.querySelectorAll(".sig");for(var i=0;i<s.length;i++){var c=s[i].querySelector(".cl");s[i].querySelector(".si").style.setProperty("--half",(c.getBoundingClientRect().width/2)+"px");}}</script>'
        .sign_trim_js().'</body></html>';
    exit;
}
