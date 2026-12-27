<?php
/**
 * mis/app/ppdocs.php
 * หลักฐานการศึกษา (ปพ.) รูปแบบทางการตามแบบพิมพ์หลักสูตรแกนกลางการศึกษาขั้นพื้นฐาน พ.ศ. 2551
 * ใช้ได้ทั้งผู้ดูแลระบบและฝ่ายวิชาการ (เมนู บริหารงานวิชาการ > หลักฐานการศึกษา)
 * พิมพ์ได้ทั้งรายคน ทั้งห้อง (ครั้งเดียว แต่ละคนขึ้นหน้าใหม่) และผู้สำเร็จการศึกษาตามระดับ/ปีที่จบ
 *  ปพ.1 ระเบียนแสดงผลการเรียน (ปพ.1:ป / ปพ.1:บ / ปพ.1:พ ตามช่วงชั้น) 2 หน้า: ข้อมูล+ผลการเรียนรายวิชา / สรุปผลการประเมิน
 *  ปพ.2 ประกาศนียบัตร (ปพ.2:บ ภาคบังคับ / ปพ.2:พ มัธยมศึกษาตอนปลาย)
 *  ปพ.3 แบบรายงานผู้สำเร็จการศึกษา (A4 แนวนอน)
 *  ปพ.4 แบบแสดงผลการประเมินคุณลักษณะอันพึงประสงค์ (รายปีตลอดช่วงชั้น)
 *  ปพ.5 / ปพ.6 ใช้หน้าที่มีอยู่ของครู (เมนูเชื่อมไปหน้าเดิม)
 *  ปพ.7 ใบรับรองผลการศึกษา
 */
defined('MIS') or exit;

const PPD_GRAD = ['j' => 'จบการศึกษาภาคบังคับ', 's' => 'จบการศึกษาระดับมัธยมศึกษาตอนปลาย'];
const PPD_CODE = ['p' => 'ป', 'j' => 'บ', 's' => 'พ'];
const PPD_SARA = ['ท' => 'ภาษาไทย', 'ค' => 'คณิตศาสตร์', 'ว' => 'วิทยาศาสตร์และเทคโนโลยี', 'ส' => 'สังคมศึกษา ศาสนาและวัฒนธรรม', 'พ' => 'สุขศึกษาและพลศึกษา', 'ศ' => 'ศิลปะ', 'ง' => 'การงานอาชีพ', 'ต' => 'ภาษาต่างประเทศ'];
const PPD_ACT = [1 => 'กิจกรรมแนะแนว', 2 => 'กิจกรรมนักเรียน (ลูกเสือ-เนตรนารี / ยุวกาชาด / ผู้บำเพ็ญประโยชน์ / นักศึกษาวิชาทหาร)', 3 => 'กิจกรรมนักเรียน (ชุมนุม)', 4 => 'กิจกรรมเพื่อสังคมและสาธารณประโยชน์'];

/* ================================================================ ข้อมูล */

function ppd_school(): array
{
    return ['name' => cfg('school_name', 'โรงเรียนดรุณราษฎร์วิทยา'), 'aff' => cfg('affiliation', ''), 'area' => cfg('school_area', ''),
        'tambon' => cfg('addr_tambon', ''), 'amphoe' => cfg('addr_amphoe', cfg('school_amphoe', '')), 'province' => cfg('addr_province', cfg('school_province', ''))];
}

/** ช่วงชั้นของนักเรียน p / j / s */
function ppd_band(array $s): string
{
    return class_level($s['class']) ?: 'j';
}

/** ปีการศึกษา (พ.ศ.) ของวันที่ (พ.ค. ขึ้นปีการศึกษาใหม่) */
function ppd_acyear(string $iso): int
{
    if (!preg_match('/^(\d{4})-(\d{2})/', $iso, $m)) {
        return 0;
    }
    $y = (int) $m[1] < 2400 ? (int) $m[1] + 543 : (int) $m[1];
    return (int) $m[2] >= 5 ? $y : $y - 1;
}

/** วันที่จาก GET (YYYY-MM-DD) หรือค่าเริ่มต้น */
function ppd_date(string $key, string $def = ''): string
{
    $v = (string) ($_GET[$key] ?? '');
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : $def;
}

function ppd_thdate(string $iso): string
{
    return $iso !== '' && preg_match('/^\d{4}-\d{2}-\d{2}/', $iso) && (int) $iso > 1900 ? th_date(substr($iso, 0, 10), ' ') : '';
}

/** นักเรียนทั้งหมดที่เลือกพิมพ์ได้ (กำลังศึกษา + ผู้สำเร็จการศึกษา) */
function ppd_student_options(): array
{
    $st = student_status();
    $o = [];
    foreach (q('SELECT S.`id`, S.`student_id`, S.`class`, S.`room`, U.`name`, U.`active` FROM {student} S JOIN {user} U ON U.`id`=S.`id` ORDER BY S.`class`, S.`room`, S.`number`, S.`student_id`') as $s) {
        $status = $st[(int) $s['id']]['status'] ?? '';
        if ((int) $s['active'] === 1 || in_array($status, GRAD_STATUS, true)) {
            $o[$s['id']] = $s['student_id'].' '.$s['name'].' ('.class_room_short($s['class'], $s['room']).')'.(in_array($status, GRAD_STATUS, true) ? ' - '.$status : '');
        }
    }
    return $o;
}

/** ปีการศึกษาที่มีผู้สำเร็จการศึกษา [ปี => ปี] */
function ppd_grad_years(): array
{
    $o = [];
    foreach (student_status() as $d) {
        if (in_array($d['status'] ?? '', GRAD_STATUS, true) && ($y = ppd_acyear((string) ($d['date'] ?? '')))) {
            $o[$y] = 'ปีการศึกษา '.$y;
        }
    }
    krsort($o);
    return $o;
}

/** นักเรียนที่จะพิมพ์ (ใช้ข้อมูล "บันทึกข้อมูลนักเรียนสำหรับ ปพ." แทนข้อมูลทะเบียนเมื่อกรอกไว้) */
function ppd_students(): array
{
    return array_map('ppd_apply', ppd_students_raw());
}

/** นักเรียนที่เลือก: by=student (รายคน) / room (ทั้งห้อง) / grad (ผู้สำเร็จการศึกษา) */
function ppd_students_raw(): array
{
    $cols = 'S.*, U.`name`, U.`sex`, U.`birthday`, U.`phone`, U.`active`';
    $by = (string) ($_GET['by'] ?? '');
    if ($by === '') {
        $by = !empty($_GET['student']) ? 'student' : (!empty($_GET['room']) ? 'room' : 'grad');
    }
    if ($by === 'student' && ($sid = (int) ($_GET['student'] ?? 0))) {
        return q('SELECT '.$cols.' FROM {student} S JOIN {user} U ON U.`id`=S.`id` WHERE S.`id`=?', [$sid]);
    }
    if ($by === 'room' && ($room = (int) ($_GET['room'] ?? 0))) {
        return q('SELECT '.$cols.' FROM {student} S JOIN {user} U ON U.`id`=S.`id` WHERE S.`room`=? AND U.`active`=1 ORDER BY S.`number`, S.`student_id`', [$room]);
    }
    $g = (string) ($_GET['grad'] ?? '');
    if ($by === 'grad' && isset(PPD_GRAD[$g])) {
        $gy = (int) ($_GET['gy'] ?? 0);
        $ids = [];
        foreach (student_status() as $id => $d) {
            if (($d['status'] ?? '') === PPD_GRAD[$g] && (!$gy || ppd_acyear((string) ($d['date'] ?? '')) === $gy)) {
                $ids[] = (int) $id;
            }
        }
        return $ids ? q('SELECT '.$cols.' FROM {student} S JOIN {user} U ON U.`id`=S.`id` WHERE S.`id` IN ('.implode(',', $ids).') ORDER BY S.`class`, S.`room`, S.`number`, S.`student_id`') : [];
    }
    return [];
}

/** ผลการเรียนในช่วงชั้นของนักเรียน (รายวิชา และกิจกรรม) */
function ppd_band_grades(array $s): array
{
    $band = ppd_band($s);
    return array_values(array_filter(student_grades((int) $s['id']), fn($g) => in_array(grade_level($g), [$band, ''], true)));
}

/** ระดับชั้นสั้นของปีที่เรียน เช่น ม.1 จากรายวิชา */
function ppd_cls(array $g): string
{
    return (string) class_short($g['cclass']);
}

/** กลุ่มสาระจากรหัสวิชา (อักษรตัวแรก) */
function ppd_sara(string $code): string
{
    $c = mb_substr(trim($code), 0, 1);
    return isset(PPD_SARA[$c]) ? $c : (preg_match('/^[อจญมฝซ]/u', $c) ? 'ต' : '');
}

/** สรุปผลการเรียน: [หน่วยกิตพื้นฐาน, เพิ่มเติม, ได้, GPAX, [สาระ => [พื้นฐาน, เพิ่มเติม, GPA]]] */
function ppd_summary(array $grades): array
{
    $courses = array_filter($grades, fn($g) => (int) $g['ctype'] !== 9);
    $by = [];
    $cr = [1 => 0.0, 2 => 0.0];
    $got = 0.0;
    foreach ($courses as $g) {
        $k = ppd_sara((string) $g['course_code']);
        $t = (int) $g['ctype'] === 2 ? 2 : 1;
        $by[$k][] = $g;
        $cr[$t] += (float) $g['credit'];
        if (is_numeric($g['grade']) && (float) $g['grade'] > 0) {
            $got += (float) $g['credit'];
        }
    }
    $sara = [];
    foreach (array_merge(array_keys(PPD_SARA), array_diff(array_keys($by), array_keys(PPD_SARA))) as $k) {
        $gs = $by[$k] ?? [];
        $sara[$k] = [array_sum(array_map(fn($g) => (int) $g['ctype'] !== 2 ? (float) $g['credit'] : 0, $gs)), array_sum(array_map(fn($g) => (int) $g['ctype'] === 2 ? (float) $g['credit'] : 0, $gs)), gpa_of($gs)];
    }
    return [$cr[1], $cr[2], $got, gpa_of($courses), $sara];
}

/** ผลการประเมินกิจกรรมพัฒนาผู้เรียนตามประเภท [ประเภท => [ชื่อ, ชั่วโมง, ผล]] */
function ppd_acts(array $grades): array
{
    $acts = array_filter($grades, fn($g) => (int) $g['ctype'] === 9);
    $hr = act_hours(array_map(fn($g) => (int) $g['id'], $acts));
    $o = [];
    foreach ($acts as $g) {
        $k = act_rank((string) $g['course_name']);
        $o[$k] ??= [PPD_ACT[$k] ?? (string) $g['course_name'], 0.0, []];
        $o[$k][1] += (float) ($hr[(int) $g['id']] ?? $g['period'] ?? 0);
        if ((string) $g['grade'] !== '') {
            $o[$k][2][] = (string) $g['grade'];
        }
    }
    ksort($o);
    foreach ($o as &$a) {
        $a[2] = !$a[2] ? '' : (array_intersect($a[2], ['มผ', '0', 'ไม่ผ่าน']) ? 'ไม่ผ่าน' : 'ผ่าน');
    }
    return $o;
}

/** ระดับผลการประเมิน (คุณลักษณะ/อ่านคิดเขียน) [ปี => [ข้อ => ระดับเฉลี่ย]] */
function ppd_eval(string $kind, int $sid, array $years): array
{
    $o = [];
    foreach (md_rows($kind, [$sid]) as $r) {
        $y = (int) explode('/', (string) $r['r2'])[0];
        if (isset($years[$y]) && is_numeric($r['value'])) {
            $o[$y][(int) $r['r3']][] = (int) $r['value'];
        }
    }
    foreach ($o as &$items) {
        foreach ($items as &$v) {
            $v = array_sum($v) / count($v);
        }
    }
    return $o;
}

/** ผลรวมทั้งช่วงชั้น -> ดีเยี่ยม/ดี/ผ่าน/ไม่ผ่าน หรือ '' */
function ppd_eval_all(array $ev): string
{
    $all = [];
    foreach ($ev as $items) {
        array_push($all, ...array_values($items));
    }
    return $all ? level_text(array_sum($all) / count($all)) : '';
}

function ppd_photo(int $sid): string
{
    $u = avatar_url($sid);
    return strpos($u, 'nopic') === false ? '<img src="'.h($u).'" alt=""/>' : '<span>ติดรูปถ่าย<br>ขนาด 3 x 4 ซม.</span>';
}

/* ================================================================ หน้ากระดาษ */

/** ช่องข้อมูลเส้นประ */
function ppd_dl($v, string $w = '', string $cls = 'dl'): string
{
    $v = (string) $v;
    return '<span class="'.$cls.'"'.($w !== '' ? ' style="min-width:'.$w.'"' : '').'>'.($v !== '' ? $v : '&nbsp;').'</span>';
}

/** ช่องลงนาม */
function ppd_sign(string $role, string $name, string $sig = ''): string
{
    return '<div class="sg"><div>ลงชื่อ<span class="sl">'.$sig.'</span></div><div>( '.($name !== '' ? h($name) : str_repeat('&nbsp;', 46)).' )</div><div>'.h($role).'</div></div>';
}

function ppd_signs_reg_dir(): string
{
    $reg = registrar_name();
    return '<div class="sgs">'.ppd_sign('นายทะเบียน', $reg, person_sign_center($reg, 44, '-6px', 160)).ppd_sign('ผู้อำนวยการ'.cfg('school_name', 'โรงเรียน'), rpt_signer('ผู้อำนวยการ'), director_sign_center(44, '-6px', 160)).'</div>';
}

/** หน้าแสดงตัวอย่างและพิมพ์ */
function ppd_print(string $title, array $pages, bool $landscape = false, string $css = ''): void
{
    mis_headers();
    $w = $landscape ? '297mm' : '210mm';
    $hgt = $landscape ? '210mm' : '297mm';
    if (!$pages) {
        $pages = ['<div style="padding:30mm 0;text-align:center;font-size:20pt">ไม่พบนักเรียนตามที่เลือก</div>'];
    }
    echo '<!DOCTYPE html><html lang="th"><head><meta charset="UTF-8"><title>'.h($title).'</title><link rel="shortcut icon" href="/mis/images/favicon.ico"><link rel="stylesheet" href="/mis/css/sarabun.css"><style>'
        .'@page{size:A4 '.($landscape ? 'landscape' : 'portrait').';margin:0}*{box-sizing:border-box}html,body{margin:0;padding:0}body{background:#7d7d7d;color:#000;font-family:"TH Sarabun New",sans-serif;font-size:16pt;line-height:1.2}'
        .'.pg{width:'.$w.';height:'.$hgt.';margin:10px auto;background:#fff;padding:12mm 14mm;position:relative;overflow:hidden;page-break-after:always;break-after:page}.pg:last-child{page-break-after:auto;break-after:auto}'
        .'table{border-collapse:collapse}.bt td,.bt th{border:1px solid #000;padding:0 4px;vertical-align:middle}.bt th{font-weight:bold;text-align:center}.c{text-align:center}.r{text-align:right}.b{font-weight:bold}'
        .'.dl{display:inline-block;border-bottom:1px dotted #000;padding:0 6px;min-width:20mm;text-align:center;line-height:1.05;white-space:nowrap}'
        .'.code{position:absolute;top:8mm;right:14mm;font-weight:bold;font-size:16pt}.no{position:absolute;top:8mm;left:14mm;font-size:14pt}'
        .'.photo{width:30mm;height:40mm;border:1px solid #000;display:flex;align-items:center;justify-content:center;text-align:center;font-size:11pt;flex:none;line-height:1.1;overflow:hidden}.photo img{width:100%;height:100%;object-fit:cover}'
        .'.sgs{display:flex;justify-content:space-around;margin-top:8mm}.sg{text-align:center;line-height:1.35}.sl{display:inline-block;width:52mm;border-bottom:1px dotted #000;position:relative;height:1.1em;margin:0 4px}'
        .'.bar{position:sticky;top:0;z-index:9;background:#333;color:#fff;padding:8px;text-align:center;font:14px Tahoma,sans-serif}.bar button{font:14px Tahoma,sans-serif;padding:4px 14px;margin:0 4px;cursor:pointer}'
        .'@media print{body{background:#fff}.bar{display:none}.pg{margin:0}}'.$css.'</style></head><body>'
        .'<div class="bar"><button onclick="window.print()">🖨 พิมพ์</button><button onclick="history.length>1?history.back():window.close()">กลับ</button> '.count($pages).' หน้า · กระดาษ A4 '.($landscape ? 'แนวนอน' : 'แนวตั้ง').' (ระยะขอบ 0 / ไม่มีหัวกระดาษ-ท้ายกระดาษ)</div>'
        .implode('', array_map(fn($p) => '<div class="pg">'.$p.'</div>', $pages)).sign_trim_js().'</body></html>';
    exit;
}

/** ฟอร์มเลือกนักเรียนก่อนพิมพ์ (รายคน / ทั้งห้อง / ผู้สำเร็จการศึกษา) */
function ppd_pick(string $opt, string $title, string $note, string $extra = '', bool $grad = false, bool $single = true): string
{
    $rooms = [];
    foreach (rooms_by_class() as $cid => $rs) {
        foreach ($rs as $rid => $n) {
            $rooms[$rid] = $cid ? class_room_short($cid, $rid) : $n;
        }
    }
    $btn = fn($v, $l) => '<button type="submit" name="by" value="'.$v.'" class="general radius" style="height:26px;padding:0 14px;cursor:pointer"><i class="fa fa-print"></i> '.$l.'</button>';
    $row = fn($l, $in, $b) => '<tr><th style="width:170px;text-align:left;background:#F1F8FD;padding:8px 10px;border:1px solid #c6d5e1">'.$l.'</th><td style="padding:8px 10px;border:1px solid #c6d5e1">'.$in.'</td><td style="width:150px;padding:8px 10px;border:1px solid #c6d5e1;text-align:center">'.$b.'</td></tr>';
    $rows = '';
    if ($single) {
        $rows .= $row('พิมพ์รายบุคคล', sel('student', ['' => '- เลือกนักเรียน -'] + ppd_student_options(), (string) ($_GET['student'] ?? ''), 'style="width:100%;max-width:520px;height:26px"'), $btn('student', 'พิมพ์'));
    }
    $rows .= $row('พิมพ์ทั้งห้อง', sel('room', ['' => '- เลือกห้องเรียน -'] + $rooms, '', 'style="height:26px;min-width:200px"').' <span class="gray_12">พิมพ์ทุกคนในห้องครั้งเดียว (แต่ละคนขึ้นหน้าใหม่)</span>', $btn('room', 'พิมพ์ทั้งห้อง'));
    if ($grad) {
        $rows .= $row('ผู้สำเร็จการศึกษา', sel('grad', ['j' => 'ภาคบังคับ (ม.3)', 's' => 'มัธยมศึกษาตอนปลาย (ม.6)'], '', 'style="height:26px"').' '.sel('gy', ['' => '- ทุกปีการศึกษา -'] + ppd_grad_years(), '', 'style="height:26px"')
            .' <span class="gray_12">ตามสถานภาพ "จบการศึกษา"</span>', $btn('grad', 'พิมพ์'));
    }
    return '<div style="width:983px;margin:0 auto;text-align:left">'
        .'<form method="get" target="_blank"><input type="hidden" name="module" value="admin"/><input type="hidden" name="option" value="'.h($opt).'"/><input type="hidden" name="print" value="1"/>'
        .'<table style="width:100%;border-collapse:collapse;background:#fff;font-size:13px">'.$rows.$extra.'</table></form>'
        .'<p class="gray_12" style="margin-top:8px">'.$note.'</p></div>';
}

/** แถวตัวเลือกเพิ่มเติมของฟอร์มพิมพ์ */
function ppd_opt_row(string $label, string $input): string
{
    return '<tr><th style="text-align:left;background:#FAFAFA;padding:8px 10px;border:1px solid #c6d5e1;font-weight:normal">'.$label.'</th><td colspan="2" style="padding:8px 10px;border:1px solid #c6d5e1">'.$input.'</td></tr>';
}

function ppd_date_in(string $name, string $val = ''): string
{
    return '<input type="date" name="'.h($name).'" value="'.h($val).'" class="general radius" style="height:24px"/>';
}

/** หัวเอกสาร: ตราครุฑ + ชื่อแบบ */
function ppd_garuda(int $h = 26): string
{
    return '<div class="c"><img src="'.h(function_exists('sb_garuda') ? sb_garuda() : rpt_logo()).'" style="height:'.$h.'mm" alt=""/></div>';
}

/* ================================================================ ปพ.1 ระเบียนแสดงผลการเรียน
 * ตามแบบพิมพ์ ปพ.1 (2 หน้า หน้า-หลัง) ตำแหน่งเป็นมิลลิเมตรบนกระดาษ A4
 *  สำเนา (ver=copy)  : พิมพ์หัวครบ (ตราครุฑ ชื่อแบบ ปพ.1:x ชุดที่ เลขที่) + ชื่อนายทะเบียน/ผู้อำนวยการ/วันที่
 *  ฉบับจริง (ver=real): พิมพ์ลงแบบพิมพ์ที่มีหัวอยู่แล้ว — เว้นหัวว่าง และเว้นชื่อผู้ลงนามให้ลงนามเอง
 */

const PPD_IS = 'การศึกษาค้นคว้าด้วยตนเอง (IS)';

function adm_pp1(bool $post)
{
    if (isset($_GET['print'])) {
        $o = [
            'copy' => ($_GET['ver'] ?? 'copy') !== 'real',
            'photo' => ($_GET['ver'] ?? 'copy') !== 'real' && ($_GET['photo'] ?? '1') === '1', // ฉบับจริงไม่พิมพ์รูป / สำเนาเลือกได้
            'set' => mb_substr(trim((string) ($_GET['set'] ?? '')), 0, 20),
            'no' => mb_substr(trim((string) ($_GET['no'] ?? '')), 0, 20),
            'date' => ppd_date('idate'),
            'note' => mb_substr(trim((string) ($_GET['note'] ?? '')), 0, 300),
        ];
        $pages = [];
        foreach (ppd_students() as $s) {
            array_push($pages, ...ppd_pp1($s, $o));
            // เลขที่ถัดไป (คงจำนวนหลักเดิม เช่น 000001 -> 000002)
            if (preg_match('/^(.*?)(\d+)$/', $o['no'], $m)) {
                $o['no'] = $m[1].str_pad((string) ((int) $m[2] + 1), strlen($m[2]), '0', STR_PAD_LEFT);
            }
        }
        ppd_print('ปพ.1 ระเบียนแสดงผลการเรียน', $pages, false, ppd_pp1_css());
    }
    $radio = fn($v, $l, $on) => '<label style="margin-right:18px;cursor:pointer"><input type="radio" name="ver" value="'.$v.'"'.($on ? ' checked' : '').' onchange="var c=document.getElementById(\'pp1photo\');c.disabled=this.value===\'real\';c.parentNode.style.opacity=c.disabled?.45:1"/> '.$l.'</label>';
    return ppd_pick('pp1', 'ระเบียนแสดงผลการเรียน (ปพ.1)', 'พิมพ์ตามแบบ ปพ.1 (ปพ.1:ป ประถมศึกษา / ปพ.1:บ มัธยมศึกษาตอนต้น / ปพ.1:พ มัธยมศึกษาตอนปลาย ตามช่วงชั้นของนักเรียน) ใบละ 2 หน้า (พิมพ์หน้า-หลัง) '
        .'— <b>สำเนา</b> พิมพ์หัวเอกสารครบ / <b>ฉบับจริง</b> สำหรับพิมพ์ลงแบบพิมพ์ ปพ.1 ที่มีหัวอยู่แล้ว (เว้นหัวว่าง และเว้นชื่อผู้ลงนาม) '
        .'— ผลการประเมินการอ่านฯ คุณลักษณะฯ กิจกรรม ผลการตัดสิน และวันอนุมัติการจบ จะแสดงเมื่อนักเรียนมีสถานภาพ "จบการศึกษา" '
        .'— วันเข้าเรียน โรงเรียนเดิม ชั้นเรียนสุดท้าย ชื่อบิดา มารดา สัญชาติ ศาสนา กรอกได้ที่ "บันทึกข้อมูล ปพ.6"',
        ppd_opt_row('แบบพิมพ์', $radio('copy', 'สำเนา (มีหัวเอกสารครบ)', true).$radio('real', 'ฉบับจริง (พิมพ์ลงแบบพิมพ์ ไม่มีหัว)', false))
        .ppd_opt_row('รูปนักเรียน', '<input type="hidden" name="photo" value="0"/><label style="cursor:pointer"><input type="checkbox" id="pp1photo" name="photo" value="1" checked/> แสดงรูปนักเรียน (เฉพาะสำเนา)</label> <span class="gray_12">ฉบับจริงไม่พิมพ์รูป (เว้นช่องติดรูป 3x4 ซม.)</span>')
        .ppd_opt_row('ชุดที่ / เลขที่', 'ชุดที่ <input type="text" name="set" value="" placeholder="00001" class="general radius" style="width:90px;height:24px"/> &nbsp; เลขที่เริ่มต้น <input type="text" name="no" value="" placeholder="000001" class="general radius" style="width:110px;height:24px"/> <span class="gray_12">พิมพ์ทั้งห้อง เลขที่จะเพิ่มทีละ 1 ตามลำดับนักเรียน (เว้นว่างได้)</span>')
        .ppd_opt_row('วันที่ (ผู้อำนวยการ)', ppd_date_in('idate').' <span class="gray_12">เว้นว่าง = ใช้วันอนุมัติการจบ (ถ้ามี)</span>')
        .ppd_opt_row('หมายเหตุ', '<input type="text" name="note" value="" placeholder="เช่น * เป็นโรงเรียนมาตรฐานสากลตามประกาศ สพฐ." class="general radius" style="width:520px;height:24px"/>'), true);
}

function ppd_pp1_css(): string
{
    return '.pg{padding:0}.pg .a{position:absolute;white-space:nowrap}'
        .'.ir{position:absolute;display:flex;align-items:flex-end;height:5.5mm;font-size:13pt;line-height:1}.ir .lb{flex:none;padding-right:1.5mm}.ir .v{border-bottom:1px solid #000;height:5mm;line-height:5.6mm;padding:0 1.5mm;white-space:nowrap;overflow:hidden;flex:none}.ir .f{flex:1}.ir .cc{text-align:center}'
        .'.gt{position:absolute;border-collapse:collapse;table-layout:fixed;border:1.3px solid #000}.gt th{border:1px solid #000;font-weight:bold;padding:0;text-align:center;vertical-align:middle}'
        .'.gt td{border-left:1px solid #000;border-right:1px solid #000;vertical-align:top;padding:0;overflow:hidden}.gt .vt{writing-mode:vertical-rl;transform:rotate(180deg);white-space:nowrap;display:inline-block;line-height:1}'
        .'.ln{white-space:nowrap;overflow:hidden;padding:0 1mm;font-size:10.5pt}.ln.c{text-align:center;padding:0}.ln.b{font-weight:bold}'
        .'.bx{position:absolute;border:1.3px solid #000}.hl{position:absolute;border-top:1px solid #000;height:0}.vl{position:absolute;border-left:1px solid #000;width:0}'
        .'.ul{display:inline-block;border-bottom:1px solid #000;text-align:center;height:5mm;line-height:5.6mm;vertical-align:bottom}'
        .'.s12{font-size:12pt}.s13{font-size:13pt}.s9{font-size:9pt}.bd{font-weight:bold}';
}

/** วันที่แยกส่วน [วัน, เดือน, ปี พ.ศ.] */
function ppd_dparts(string $iso): array
{
    $t = ppd_thdate($iso);
    return $t === '' ? ['', '', ''] : explode(' ', $t) + ['', '', ''];
}

/** ช่องข้อมูล 1 แถวของ ปพ.1: [[label, value, widthMm|0=ยืด, center]] */
function ppd_irow(float $x, float $y, float $w, array $parts): string
{
    $o = '<div class="ir" style="left:'.$x.'mm;top:'.$y.'mm;width:'.$w.'mm">';
    foreach ($parts as $p) {
        [$l, $v, $vw, $c] = $p + ['', '', 0, false];
        $o .= ($l !== '' ? '<span class="lb">'.$l.'</span>' : '').'<span class="v'.($vw ? '' : ' f').($c ? ' cc' : '').'"'.($vw ? ' style="width:'.$vw.'mm"' : '').'>'.($v !== '' ? h($v) : '&nbsp;').'</span>'.($vw ? '<span style="width:2mm;flex:none"></span>' : '');
    }
    return $o.'</div>';
}

/** ตาราง 3 กลุ่มคอลัมน์ (ผลการเรียน / กิจกรรม) — $cols[g] = [[ชนิด, ข้อความ, ช่อง2, ช่อง3], ...] */
function ppd_grid(float $top, float $height, float $headH, float $rowH, string $h1, string $h2, string $h3, array $cols, float $fs2 = 10.5): string
{
    $o = '<table class="gt" style="left:10mm;top:'.$top.'mm;width:189mm;height:'.$height.'mm"><colgroup>'.str_repeat('<col style="width:45.5mm"><col style="width:8.8mm"><col style="width:8.7mm">', 3).'</colgroup><tr style="height:'.$headH.'mm">';
    for ($g = 0; $g < 3; $g++) {
        $o .= '<th class="s13">'.$h1.'</th><th><span class="vt" style="font-size:10pt">'.$h2.'</span></th><th><span class="vt" style="font-size:'.$fs2.'pt">'.$h3.'</span></th>';
    }
    $o .= '</tr><tr>';
    for ($g = 0; $g < 3; $g++) {
        $a = $b = $c = '';
        foreach ($cols[$g] ?? [] as $l) {
            $st = ' style="height:'.$rowH.'mm;line-height:'.($rowH + 0.4).'mm"';
            $bold = $l[0] === 'h' || $l[0] === 's';
            $a .= '<div class="ln'.($bold ? ' b' : '').'"'.$st.'>'.h($l[1]).'</div>';
            $b .= '<div class="ln c"'.$st.'>'.h((string) ($l[2] ?? '')).'</div>';
            $c .= '<div class="ln c"'.$st.'>'.h((string) ($l[3] ?? '')).'</div>';
        }
        $o .= '<td>'.$a.'</td><td>'.$b.'</td><td>'.$c.'</td>';
    }
    return $o.'</tr></table>';
}

/** แบ่งบรรทัดลง 3 คอลัมน์: คอลัมน์ละ 1 ปีการศึกษา (ไม่เกิน 3 ปี) ไม่งั้นต่อเนื่องเท่า ๆ กัน */
function ppd_split3(array $byYear, array $caps): array
{
    $cols = array_values($byYear);
    $fit = count($cols) <= 3;
    foreach ($cols as $i => $c) {
        $fit = $fit && count($c) <= ($caps[$i] ?? $caps[2]);
    }
    if ($fit) {
        return $cols;
    }
    $all = array_merge(...($cols ?: [[]]));
    $out = [[], [], []];
    $g = 0;
    foreach ($all as $l) {
        if ($g < 2 && count($out[$g]) >= $caps[$g]) {
            $g++;
        }
        $out[$g][] = $l;
    }
    return $out;
}

/** ปพ.1 ของนักเรียน 1 คน = 2 หน้า */
function ppd_pp1(array $s, array $o): array
{
    $sid = (int) $s['id'];
    $band = ppd_band($s);
    $code = 'ปพ.1:'.PPD_CODE[$band];
    $copy = $o['copy'];
    $sc = ppd_school();
    $p = ppd_person($s);
    $info = stinfo($sid);
    $st = student_status()[$sid] ?? [];
    $status = (string) (($st['status'] ?? '') ?: 'ศึกษาอยู่');
    $graduated = in_array($status, GRAD_STATUS, true);
    [$pre, $fn, $sn] = pp6_name_parts((string) $s['name']);
    $grades = ppd_band_grades($s);
    $levelName = LEVEL_NAME[$band] ?? '';
    $sign = fn($n) => $copy ? $n : '';

    /* ---------- หน้า 1 ---------- */
    $hd = '';
    $setNo = '<span class="a bd" style="left:57mm;top:%smm;font-size:14pt">ชุดที่</span><span class="a ul" style="left:68mm;top:%smm;width:37mm;font-size:16pt">'.h($o['set']).'</span>'
        .'<span class="a bd" style="left:106mm;top:%smm;font-size:14pt">เลขที่</span><span class="a ul" style="left:114mm;top:%smm;width:44mm;font-size:16pt">'.h($o['no']).'</span>';
    if ($copy) {
        $hd = '<img src="'.h(function_exists('sb_garuda') ? sb_garuda() : rpt_logo()).'" style="position:absolute;left:11mm;top:9.5mm;height:12mm" alt=""/>'
            .'<span class="a bd" style="left:29mm;top:10mm;font-size:15.5pt">ระเบียนแสดงผลการเรียนหลักสูตรแกนกลางการศึกษาขั้นพื้นฐาน ระดับ'.h($levelName).'</span>'
            .'<span class="a bd" style="left:29mm;top:18.5mm;font-size:14pt">'.h($code).'</span>'.sprintf($setNo, 18.5, 17.5, 18.5, 17.5);
    }
    $photo = '<div style="position:absolute;left:175.5mm;top:20.5mm;width:22.5mm;height:30mm;border:1px dashed #000;text-align:right;overflow:hidden">'
        .($o['photo'] && strpos(avatar_url($sid), 'nopic') === false ? '<img src="'.h(avatar_url($sid)).'" style="width:100%;height:100%;object-fit:cover" alt=""/>' : '<span class="bd s12" style="padding:1mm 1.5mm;display:inline-block">3x4 ซม.</span>').'</div>';
    $bd = !empty($s['birthday']) && (int) $s['birthday'] > 1900 ? ppd_dparts((string) $s['birthday']) : ['', '', ''];
    $entry = trim((string) ($p['entry_date'] ?? '')) ?: (($info['entry_year'] ?? '') !== '' ? 'ปีการศึกษา '.$info['entry_year'] : '');
    $L = 10;
    $R = 104;
    $y = 26;
    $rh = 5.6;
    $inf = ppd_irow($L, $y, 165, [['โรงเรียน', preg_replace('/^โรงเรียน\s*/u', '', $sc['name'])]]) // ชื่อในตั้งค่ามีคำว่า "โรงเรียน" อยู่แล้ว ไม่ให้ซ้ำ
        .ppd_irow($L, $y + $rh, 165, [['สังกัด', $sc['aff']]])
        .ppd_irow($L, $y + 2 * $rh, 90, [['ตำบล/แขวง', $sc['tambon']]]).ppd_irow($R, $y + 2 * $rh, 71, [['ชื่อ', $pre.$fn]])
        .ppd_irow($L, $y + 3 * $rh, 90, [['อำเภอ/เขต', $sc['amphoe']]]).ppd_irow($R, $y + 3 * $rh, 71, [['ชื่อสกุล', $sn]])
        .ppd_irow($L, $y + 4 * $rh, 90, [['จังหวัด', $sc['province']]]).ppd_irow($R, $y + 4 * $rh, 73, [['เลขประจำตัวนักเรียน', (string) $s['student_id']]])
        .ppd_irow($L, $y + 5 * $rh, 90, [['สำนักงานเขตพื้นที่การศึกษา', $sc['area']]]).ppd_irow($R, $y + 5 * $rh, 73, [['เลขประจำตัวประชาชน', pp6_idcard((string) $s['id_card'])]])
        .ppd_irow($L, $y + 6 * $rh, 90, [['วันเข้าเรียน', $entry]]).ppd_irow($R, $y + 6 * $rh, 95, [['เกิดวันที่', $bd[0], 11, true], ['เดือน', $bd[1], 24, true], ['พ. ศ.', $bd[2], 0, true]])
        .ppd_irow($L, $y + 7 * $rh, 90, [['โรงเรียนเดิม', (string) ($p['prev_school'] ?? '')]]).ppd_irow($R, $y + 7 * $rh, 95, [['เพศ', ['m' => 'ชาย', 'f' => 'หญิง'][$s['sex'] ?? ''] ?? '', 13, true], ['สัญชาติ', (string) $p['nation'], 20, true], ['ศาสนา', (string) $p['religion'], 0, true]])
        .ppd_irow($L, $y + 8 * $rh, 90, [['จังหวัด', (string) ($p['prev_province'] ?? '')]]).ppd_irow($R, $y + 8 * $rh, 95, [['ชื่อ-ชื่อสกุลบิดา', (string) ($p['father'] ?? '')]])
        .ppd_irow($L, $y + 9 * $rh, 90, [['ชั้นเรียนสุดท้าย', (string) ($p['prev_class'] ?? '')]]).ppd_irow($R, $y + 9 * $rh, 95, [['ชื่อ-ชื่อสกุลมารดา', (string) ($p['mother'] ?? '')]]);

    // ผลการเรียนรายวิชา: คอลัมน์ละ 1 ปีการศึกษา (ภาคเรียนที่ 1 แล้ว 2) แยกรายวิชาพื้นฐาน / เพิ่มเติม
    $byTerm = [];
    foreach ($grades as $g) {
        if ((int) $g['ctype'] !== 9) {
            $byTerm[(int) $g['year']][(int) $g['term']][] = $g;
        }
    }
    ksort($byTerm);
    $byYear = [];
    foreach ($byTerm as $yy => $terms) {
        ksort($terms);
        foreach ($terms as $tt => $gs) {
            usort($gs, fn($a, $b) => [sara_rank((string) $a['course_code']), (string) $a['course_code']] <=> [sara_rank((string) $b['course_code']), (string) $b['course_code']]);
            $byYear[$yy][] = ['h', 'ปีการศึกษา '.$yy.'  ภาคเรียนที่ '.$tt];
            foreach ([1 => 'รายวิชาพื้นฐาน', 2 => 'รายวิชาเพิ่มเติม'] as $type => $lab) {
                $part = array_filter($gs, fn($g) => ((int) $g['ctype'] === 2 ? 2 : 1) === $type);
                if ($part) {
                    $byYear[$yy][] = ['s', $lab];
                    foreach ($part as $g) {
                        $byYear[$yy][] = ['c', $g['course_code'].'  '.$g['course_name'], rp_num($g['credit'], 1), (string) $g['grade']];
                    }
                }
            }
        }
    }
    $cols = ppd_split3($byYear, [44, 44, 39]);
    $tbl = ppd_grid(90.5, 197.5, 11.8, 4.2, 'รหัส/รายวิชา', 'หน่วยกิต', 'ผลการเรียน', $cols, 7);
    $regSign = '<div style="position:absolute;left:136mm;top:267.3mm;width:62.2mm;height:20mm;border-top:1px solid #000;background:#fff">'
        .'<span class="a s13" style="left:3mm;top:10mm">(</span><span class="a ul s13" style="left:6mm;top:9.6mm;width:50mm">'.h($sign(registrar_name())).'</span><span class="a s13" style="left:57.5mm;top:10mm">)</span>'
        .'<span class="a s13" style="left:0;width:62.8mm;text-align:center;top:15mm">นายทะเบียน</span></div>';
    $page1 = $hd.$photo.$inf.'<div class="a bd" style="left:10mm;width:189mm;text-align:center;top:84.2mm;font-size:14pt">ผลการเรียนรายวิชา</div>'.$tbl.$regSign;

    /* ---------- หน้า 2 ---------- */
    $hd2 = $copy ? '<span class="a bd" style="left:27mm;top:21.5mm;font-size:14pt">'.h($code).'</span>'.sprintf($setNo, 21.5, 20.5, 21.5, 20.5) : '';
    // กิจกรรมพัฒนาผู้เรียน (คอลัมน์ละ 1 ปี)
    $actYear = [];
    $acts = array_filter($grades, fn($g) => (int) $g['ctype'] === 9);
    $hr = act_hours(array_map(fn($g) => (int) $g['id'], $acts));
    $byT = [];
    foreach ($acts as $g) {
        $byT[(int) $g['year']][(int) $g['term']][] = $g;
    }
    ksort($byT);
    $actRes = [];
    foreach ($byT as $yy => $terms) {
        ksort($terms);
        foreach ($terms as $tt => $gs) {
            $actYear[$yy][] = ['h', 'ปีการศึกษา '.$yy.'  ภาคเรียนที่ '.$tt];
            foreach ($gs as $g) {
                $actYear[$yy][] = ['c', (string) $g['course_name'], rp_num($hr[(int) $g['id']] ?? $g['period'], 1), (string) $g['grade']];
                $actRes[] = (string) $g['grade'];
            }
        }
    }
    $actTbl = ppd_grid(34, 69.5, 12.2, 4.75, 'กิจกรรม', 'เวลา<br>(ชั่วโมง)', 'ผลการ<br>ประเมิน', ppd_split3($actYear, [12, 12, 12]), 11);
    $actAll = $actRes ? (array_intersect($actRes, ['มผ', '0', 'ไม่ผ่าน']) ? 'ไม่ผ่าน' : (in_array('', $actRes, true) ? '' : 'ผ่าน')) : '';

    // หน่วยกิต / รายกลุ่มสาระ
    $courses = array_filter($grades, fn($g) => (int) $g['ctype'] !== 9);
    $cr = [1 => [0.0, 0.0], 2 => [0.0, 0.0]];
    $sara = [];
    foreach ($courses as $g) {
        $t = (int) $g['ctype'] === 2 ? 2 : 1;
        $cr[$t][0] += (float) $g['credit'];
        if (is_numeric($g['grade']) && (float) $g['grade'] > 0) {
            $cr[$t][1] += (float) $g['credit'];
        }
        $k = preg_match('/^I/i', trim((string) $g['course_code'])) ? 'I' : ppd_sara((string) $g['course_code']);
        $sara[$k][] = $g;
    }
    $gpax = gpa_of($courses);
    $f1 = fn($v) => number_format((float) $v, 1);
    $years = pp6_years($s);
    $skill = $graduated ? ppd_eval_all(ppd_eval('skill', $sid, $years)) : '';
    $char = $graduated ? ppd_eval_all(ppd_eval('char', $sid, $years)) : '';
    $pass = $graduated ? 'ผ่าน' : '';
    $ps = ppd_status($s);
    $gd = ppd_dparts($ps['grad']);
    $left = ppd_dparts($ps['left']);
    $why = $ps['reason'];
    $dirDate = ppd_dparts($o['date'] !== '' ? $o['date'] : $ps['grad']);

    $T = 105;
    $ul = fn($x, $yy, $w, $v, $cls = 's13') => '<span class="a ul '.$cls.'" style="left:'.$x.'mm;top:'.$yy.'mm;width:'.$w.'mm">'.h($v).'</span>';
    $tx = fn($x, $yy, $v, $cls = 's13 bd', $st2 = '') => '<span class="a '.$cls.'" style="left:'.$x.'mm;top:'.$yy.'mm;'.$st2.'">'.$v.'</span>';
    $ctr = fn($x, $w, $yy, $v, $cls = 's13 bd') => '<span class="a '.$cls.'" style="left:'.$x.'mm;width:'.$w.'mm;text-align:center;top:'.$yy.'mm">'.$v.'</span>';
    $b = '<div class="bx" style="left:10mm;top:'.$T.'mm;width:189mm;height:183mm"></div>'
        .'<div class="vl" style="left:135.5mm;top:'.$T.'mm;height:183mm"></div>'
        // สรุปผลการประเมิน
        .$ctr(10, 99, $T + 0.6, 'สรุปผลการประเมิน').$ctr(109, 26.5, $T + 0.6, 'ผลการตัดสิน')
        .'<div class="vl" style="left:109mm;top:'.$T.'mm;height:41.6mm"></div><div class="hl" style="left:10mm;top:'.($T + 5.8).'mm;width:125.5mm"></div>';
    $ry = $T + 6.6;
    $b .= $tx(11.5, $ry, '1.&nbsp; จำนวนหน่วยกิตรายวิชาพื้นฐานที่เรียน').$ul(70, $ry - 0.4, 15, $f1($cr[1][0])).$tx(88, $ry, 'ได้').$ul(94, $ry - 0.4, 14, $f1($cr[1][1])).$ctr(109, 26.5, $ry, $pass, 's13')
        .$tx(16.5, $ry + 5.6, 'จำนวนหน่วยกิตรายวิชาเพิ่มเติมที่เรียน').$ul(70, $ry + 5.2, 15, $f1($cr[2][0])).$tx(88, $ry + 5.6, 'ได้').$ul(94, $ry + 5.2, 14, $f1($cr[2][1])).$ctr(109, 26.5, $ry + 5.6, $pass, 's13')
        .$tx(11.5, $ry + 11.2, '2.&nbsp; ผลการประเมินการอ่าน คิดวิเคราะห์ และเขียน').$tx(88, $ry + 11.2, 'ได้').$ul(94, $ry + 10.8, 14, $skill).$ctr(109, 26.5, $ry + 11.2, $skill !== '' ? ($skill === 'ไม่ผ่าน' ? 'ไม่ผ่าน' : 'ผ่าน') : '', 's13')
        .$tx(11.5, $ry + 16.8, '3.&nbsp; ผลการประเมินคุณลักษณะอันพึงประสงค์').$tx(88, $ry + 16.8, 'ได้').$ul(94, $ry + 16.4, 14, $char).$ctr(109, 26.5, $ry + 16.8, $char !== '' ? ($char === 'ไม่ผ่าน' ? 'ไม่ผ่าน' : 'ผ่าน') : '', 's13')
        .$tx(11.5, $ry + 22.4, '4.&nbsp; ผลการประเมินกิจกรรมพัฒนาผู้เรียน').$tx(88, $ry + 22.4, 'ได้').$ul(94, $ry + 22, 14, $graduated ? $actAll : '').$ctr(109, 26.5, $ry + 22.4, $graduated ? $actAll : '', 's13')
        .'<div class="hl" style="left:10mm;top:'.($T + 41.6).'mm;width:125.5mm"></div>'
        // วันอนุมัติการจบ / ออกจากโรงเรียน
        .$tx(11, $T + 47.6, 'วันอนุมัติการจบ').$ctr(46, 10, $T + 47.6, h($gd[0]), 's13').$ctr(58, 22, $T + 47.6, h($gd[1] !== '' ? $gd[1] : ($graduated ? '' : '-')), 's13').$ctr(82, 14, $T + 47.6, h($gd[2]), 's13')
        .$tx(11, $T + 53.2, 'วันออกจากโรงเรียน').$ctr(46, 10, $T + 53.2, h($left[0]), 's13').$ctr(58, 22, $T + 53.2, h($left[1]), 's13').$ctr(82, 14, $T + 53.2, h($left[2]), 's13')
        .$tx(11, $T + 58.8, 'สาเหตุที่ออกจากโรงเรียน').$ul(52, $T + 58.4, 81, $why).'<div class="hl" style="left:52mm;top:'.($T + 69).'mm;width:81mm"></div>'
        .'<div class="hl" style="left:10mm;top:'.($T + 70.6).'mm;width:125.5mm"></div>';
    // ผลการทดสอบระดับชาติ
    $oy = $T + 70.6;
    $onetLv = $band === 's' ? 'มัธยมศึกษาปีที่ 6' : ($band === 'p' ? 'ประถมศึกษาปีที่ 6' : 'มัธยมศึกษาปีที่ 3');
    $b .= $ctr(10, 125.5, $oy + 0.6, 'ผลการทดสอบระดับชาติ').$tx(10.5, $oy + 6, 'O-NET ระดับชั้น'.$onetLv, 's13');
    $on = onet_get($sid);
    $os = fn($k) => isset($on[$k]) && $on[$k] !== '' ? number_format((float) $on[$k], 2) : '';
    foreach ([['ภาษาไทย', 'th', 'สุขศึกษา ฯ', 'he'], ['คณิตศาสตร์', 'ma', 'ศิลปะ', 'ar'], ['วิทยาศาสตร์', 'sc', 'การงานอาชีพ ฯ', 'ca'], ['สังคมศึกษาฯ', 'so', 'ภาษาอังกฤษ', 'en']] as $i => [$s1, $k1, $s2, $k2]) {
        $yy = $oy + 11.8 + $i * 5.6;
        $b .= $tx(10.5, $yy, $s1, 's12').$tx(28, $yy, 'คะแนนเต็ม', 's12').$tx(48, $yy, '100', 's12').$tx(54, $yy, 'ได้', 's12').$ul(59, $yy - 0.6, 10, $os($k1), 's12')
            .$tx(72, $yy, $s2, 's12').$tx(97, $yy, 'คะแนนเต็ม', 's12').$tx(117, $yy, '100', 's12').$tx(123, $yy, 'ได้', 's12').$ul(127.5, $yy - 0.6, 8.5, $os($k2), 's12');
    }
    $b .= '<div class="hl" style="left:10mm;top:'.($oy + 33.6).'mm;width:125.5mm"></div>';
    // สัดส่วนผลการเรียนและผลการทดสอบระดับชาติ
    $py = $oy + 33.6;
    $g80 = $gpax === null ? null : round($gpax * 0.8, 2);
    $o20 = onet_part($on);
    $o20 = $o20 === null ? 0.0 : round($o20 * 0.2, 2);
    $b .= $ctr(10, 125.5, $py + 0.4, 'สัดส่วนผลการเรียนและผลการทดสอบระดับชาติ')
        .$tx(10.5, $py + 6, '1. ร้อยละ', 's12 bd').$tx(25, $py + 6, '80', 's12').$tx(32, $py + 6, 'ของผลการเรียนเฉลี่ยตลอดหลักสูตร', 's12 bd').$tx(100, $py + 6, '=', 's12').$ul(110, $py + 5.4, 17, $g80 === null ? '' : number_format($g80, 2), 's12')
        .$tx(10.5, $py + 11.4, '2. ร้อยละ', 's12 bd').$tx(25, $py + 11.4, '20', 's12').$tx(32, $py + 11.4, 'ของผลการทดสอบทางการศึกษาระดับชาติขั้นพื้นฐาน', 's12 bd').$tx(100, $py + 11.4, '=', 's12').$ul(110, $py + 10.8, 17, $g80 === null && !$o20 ? '' : number_format($o20, 2), 's12')
        .$tx(10.5, $py + 16.8, '3. ผลการเรียนเฉลี่ยรวม', 's12 bd').$tx(100, $py + 16.8, '=', 's12').$ul(110, $py + 16.2, 17, $g80 === null && !$o20 ? '' : number_format((float) $g80 + $o20, 2), 's12')
        .'<div class="hl" style="left:10mm;top:'.($py + 23.4).'mm;width:125.5mm"></div>';
    // เกณฑ์การประเมินของสถานศึกษา
    $ky = $py + 23.4;
    $crit = $band === 's' ? ['ผู้เรียนเรียนรายวิชาพื้นฐานและเพิ่มเติม โดยเป็นรายวิชาพื้นฐาน 41 หน่วยกิต และรายวิชาเพิ่มเติมตามที่สถานศึกษากำหนด',
        'ผู้เรียนต้องได้หน่วยกิตตลอดหลักสูตรไม่น้อยกว่า 77 หน่วยกิต รายวิชาพื้นฐาน 41 หน่วยกิตและรายวิชาเพิ่มเติมไม่น้อยกว่า 36 หน่วยกิต']
        : ($band === 'p' ? ['ผู้เรียนเรียนรายวิชาพื้นฐานและรายวิชา/กิจกรรมเพิ่มเติม ตามโครงสร้างเวลาเรียนที่หลักสูตรแกนกลางฯ กำหนด', 'ผู้เรียนต้องมีผลการประเมินรายวิชาพื้นฐานผ่านเกณฑ์การประเมินตามที่สถานศึกษากำหนด']
        : ['ผู้เรียนเรียนรายวิชาพื้นฐานและเพิ่มเติม 81 หน่วยกิต รายวิชาพื้นฐาน 66 หน่วยกิต และรายวิชาเพิ่มเติม 15 หน่วยกิต',
        'ผู้เรียนต้องได้หน่วยกิตตลอดหลักสูตรไม่น้อยกว่า 77 หน่วยกิต รายวิชาพื้นฐาน 66 หน่วยกิตและรายวิชาเพิ่มเติมไม่น้อยกว่า 11 หน่วยกิต']);
    $crit = array_merge($crit, ['ผู้เรียนมีผลการประเมินการอ่าน คิดวิเคราะห์ และเขียน ผ่านเกณฑ์การประเมินในระดับดีเยี่ยม/ดี/ผ่าน', 'ผู้เรียนมีผลการประเมินคุณลักษณะอันพึงประสงค์ ผ่านเกณฑ์การประเมินในระดับดีเยี่ยม/ดี/ผ่าน',
        'ผู้เรียนเข้าร่วมกิจกรรมพัฒนาผู้เรียน โดยมีเวลาเข้าร่วมกิจกรรมปีละ 120 ชั่วโมง และได้ผลการประเมิน "ผ" ทุกกิจกรรม']);
    $b .= $ctr(10, 125.5, $ky + 0.6, 'เกณฑ์การประเมินของสถานศึกษา').$tx(10.5, $ky + 6.2, 'เกณฑ์การจบการศึกษาระดับ'.h($levelName), 's12 bd');
    foreach ($crit as $i => $c) {
        $b .= $tx(13, $ky + 11.4 + $i * 4.4, ($i + 1).'.&nbsp; '.h($c), 's9');
    }
    $b .= $tx(10.5, $ky + 33.6, 'คำอธิบายเกณฑ์ ผลการประเมินรายวิชา', 's12 bd');
    $leg = [['4', 'ดีเยี่ยม', '2.5', 'ค่อนข้างดี', '1', 'ผ่านเกณฑ์ขั้นต่ำ', 'ผ', 'ผ่าน'], ['3.5', 'ดีมาก', '2', 'ปานกลาง', '0', 'ต่ำกว่าเกณฑ์', 'มผ', 'ไม่ผ่าน'], ['3', 'ดี', '1.5', 'พอใช้', 'ร', 'รอการตัดสินผลการเรียน', '', '']];
    foreach ($leg as $i => $r) {
        $yy = $ky + 38.6 + $i * 4.3;
        foreach ([13, 43, 73, 105] as $j => $x) {
            if ($r[$j * 2] !== '') {
                $b .= $tx($x, $yy, h($r[$j * 2]), 's9', 'width:6mm;text-align:center').$tx($x + 6.5, $yy, 'หมายถึง&nbsp; '.h($r[$j * 2 + 1]), 's9');
            }
        }
    }
    // ขวา: รายกลุ่มสาระ
    $X = 135.5;
    $b .= '<div class="vl" style="left:181.4mm;top:'.$T.'mm;height:76.3mm"></div><div class="vl" style="left:190.3mm;top:'.$T.'mm;height:76.3mm"></div>'
        .'<div class="a s13 bd" style="left:'.$X.'mm;width:45.9mm;top:'.$T.'mm;height:17.4mm;display:flex;align-items:center;justify-content:center;text-align:center;line-height:1.35;white-space:normal">กลุ่มสาระการเรียนรู้/<br>การศึกษาค้นคว้าด้วยตนเอง</div>'
        .'<span class="a bd" style="left:181.4mm;width:8.9mm;top:'.$T.'mm;height:17.4mm;display:flex;align-items:center;justify-content:center"><span style="writing-mode:vertical-rl;transform:rotate(180deg);font-size:10.5pt;line-height:1;text-align:center">หน่วยกิต<br>รวม</span></span>'
        .'<span class="a bd" style="left:190.3mm;width:8.7mm;top:'.$T.'mm;height:17.4mm;display:flex;align-items:center;justify-content:center"><span style="writing-mode:vertical-rl;transform:rotate(180deg);font-size:10.5pt;line-height:1;text-align:center">ผลการเรียน<br>เฉลี่ย</span></span>'
        .'<div class="hl" style="left:'.$X.'mm;top:'.($T + 17.4).'mm;width:63.5mm"></div>';
    $i = 0;
    foreach (PPD_SARA + ['I' => PPD_IS] as $k => $name) {
        $gs = $sara[$k] ?? [];
        $c = array_sum(array_map(fn($g) => (float) $g['credit'], $gs));
        $gp = gpa_of($gs);
        $yy = $T + 18.8 + $i++ * 5.68;
        $b .= $tx($X + 2.5, $yy, h($name), 's12 bd').$ctr(181.4, 8.9, $yy, $gs ? $f1($c) : '', 's12').$ctr(190.3, 8.7, $yy, $gp === null ? '' : number_format($gp, 2), 's12');
    }
    $b .= '<div class="hl" style="left:'.$X.'mm;top:'.($T + 70.4).'mm;width:63.5mm"></div>'
        .$tx($X + 2.5, $T + 71, 'ผลการเรียนเฉลี่ยตลอดหลักสูตร', 's12 bd').$ctr(181.4, 8.9, $T + 71, $courses ? $f1($cr[1][0] + $cr[2][0]) : '', 's12').$ctr(190.3, 8.7, $T + 71, $gpax === null ? '' : number_format($gpax, 2), 's12')
        .'<div class="hl" style="left:'.$X.'mm;top:'.($T + 76.3).'mm;width:63.5mm"></div>'
        // ลงนาม
        .$tx(140, $T + 88.4, '(', 's13').$ul(144, $T + 88, 47, $sign(registrar_name())).$tx(193, $T + 88.4, ')', 's13').$ctr(140, 55, $T + 94, 'นายทะเบียน', 's13')
        .$tx(140, $T + 122, '(', 's13').$ul(144, $T + 121.6, 47, $sign(rpt_signer('ผู้อำนวยการ'))).$tx(193, $T + 122, ')', 's13')
        .$tx(141, $T + 127.6, $copy ? 'ผู้อำนวยการโรงเรียน' : 'ผู้อำนวยการ', 's13')
        .$tx(141, $T + 133.4, 'วันที่', 's13').$ul(150, $T + 133, 11, $sign($dirDate[0])).$ul(162, $T + 133, 20, $sign($dirDate[1])).$ul(183, $T + 133, 13, $sign($dirDate[2]))
        // หมายเหตุ
        .'<div class="hl" style="left:'.$X.'mm;top:'.($T + 141).'mm;width:63.5mm"></div>'
        .$tx($X + 1, $T + 143, 'หมายเหตุ', 's13 bd')
        .'<div class="a s12" style="left:'.($X + 3).'mm;top:'.($T + 149).'mm;width:58mm;white-space:normal;line-height:1.25">'.h(($ppNote = (string) (ppi_get($sid)['note'] ?? '')) !== '' ? $ppNote : $o['note']).'</div>'
        .($copy ? '<div class="a s12 bd" style="left:'.($X + 1).'mm;top:'.($T + 172.4).'mm;width:62mm;white-space:normal;line-height:1.3">เอกสารฉบับนี้เป็นเอกสารคู่ฉบับของเอกสารต้นฉบับ<br>ชุดที่&nbsp; '.h($o['set']).'&nbsp; เลขที่&nbsp; '.h($o['no']).'</div>' : '');
    $page2 = $hd2.'<div class="a bd" style="left:10mm;width:189mm;text-align:center;top:28.4mm;font-size:14pt">ผลการประเมินกิจกรรมพัฒนาผู้เรียน</div>'.$actTbl.$b;
    return [$page1, $page2];
}

/* ================================================================ ปพ.2 ประกาศนียบัตร */

function adm_pp2(bool $post)
{
    if (isset($_GET['print'])) {
        $pages = [];
        foreach (ppd_students() as $s) {
            $pages[] = ppd_pp2($s);
        }
        ppd_print('ปพ.2 ประกาศนียบัตร', $pages, false, '.pg{padding:14mm 18mm}.ln{font-size:20pt;line-height:1.55;text-align:center}');
    }
    return ppd_pick('pp2', 'ประกาศนียบัตร (ปพ.2)', 'พิมพ์ตามแบบ ปพ.2:บ (การศึกษาภาคบังคับ ม.3) / ปพ.2:พ (มัธยมศึกษาตอนปลาย ม.6) ตามช่วงชั้นของนักเรียน — วันที่สำเร็จการศึกษาใช้วันที่ในสถานภาพ "จบการศึกษา" ของนักเรียน (ถ้าไม่ได้กำหนดวันที่ด้านล่าง)',
        ppd_opt_row('วันที่สำเร็จการศึกษา', ppd_date_in('gdate').' <span class="gray_12">เว้นว่าง = ใช้วันที่จบตามสถานภาพนักเรียน</span>').ppd_opt_row('ให้ไว้ ณ วันที่', ppd_date_in('idate', date('Y-m-d'))), true);
}

function ppd_pp2(array $s): string
{
    $sid = (int) $s['id'];
    $band = ppd_band($s);
    $band = $band === 'p' ? 'j' : $band;
    $sc = ppd_school();
    $st = student_status()[$sid] ?? [];
    $gdate = ppd_date('gdate', ppd_status($s)['grad']);
    $issue = ppd_date('idate', date('Y-m-d'));
    $bd = !empty($s['birthday']) && (int) $s['birthday'] > 1900 ? explode(' ', th_date((string) $s['birthday'], ' ')) : ['', '', ''];
    $lvl = $band === 's' ? 'มัธยมศึกษาตอนปลาย' : 'การศึกษาภาคบังคับ';
    return '<div class="no">เลขที่ '.ppd_dl('', '28mm').'</div><div class="code">ปพ.2 : '.PPD_CODE[$band].'</div>'
        .'<div style="margin-top:6mm">'.ppd_garuda(32).'</div>'
        .'<div class="c b" style="font-size:36pt;margin-top:4mm;letter-spacing:1px">ประกาศนียบัตร</div>'
        .'<div class="c b" style="font-size:20pt">หลักสูตรแกนกลางการศึกษาขั้นพื้นฐาน พุทธศักราช ๒๕๕๑</div>'
        .'<div class="c b" style="font-size:20pt">ระดับ'.h($lvl).'</div>'
        .'<div class="ln" style="margin-top:6mm">'.h($sc['name']).($sc['aff'] !== '' ? ' สังกัด'.h($sc['aff']) : '').'<br>ตำบล'.h($sc['tambon']).' อำเภอ'.h($sc['amphoe']).' จังหวัด'.h($sc['province']).'</div>'
        .'<div class="ln" style="margin-top:6mm">ให้ไว้เพื่อแสดงว่า</div>'
        .'<div class="c b" style="font-size:30pt;margin:2mm 0">'.h((string) $s['name']).'</div>'
        .'<div class="ln">เลขประจำตัวประชาชน '.ppd_dl(h(pp6_idcard((string) $s['id_card'])), '55mm').' เลขประจำตัวนักเรียน '.ppd_dl(h((string) $s['student_id']), '25mm').'<br>'
        .'เกิดวันที่ '.ppd_dl(h($bd[0]), '12mm').' เดือน '.ppd_dl(h($bd[1] ?? ''), '30mm').' พุทธศักราช '.ppd_dl(h($bd[2] ?? ''), '20mm').'<br>'
        .'ได้สำเร็จ'.($band === 's' ? 'การศึกษาระดับมัธยมศึกษาตอนปลาย' : 'การศึกษาภาคบังคับ').' ตามหลักสูตรแกนกลางการศึกษาขั้นพื้นฐาน<br>เมื่อวันที่ '.ppd_dl(h(ppd_thdate($gdate)), '60mm').'</div>'
        .'<div class="ln" style="margin-top:6mm">ให้ไว้ ณ วันที่ '.ppd_dl(h(ppd_thdate($issue)), '60mm').'</div>'
        .'<div style="position:absolute;left:18mm;right:18mm;bottom:22mm;display:flex;align-items:flex-end;justify-content:space-between">'
        .'<div class="photo" style="width:30mm;height:40mm">'.ppd_photo($sid).'</div>'
        .'<div style="flex:1;display:flex;justify-content:space-around;font-size:18pt">'
        .ppd_sign('นายทะเบียน', registrar_name(), person_sign_center(registrar_name(), 44, '-6px', 160))
        .ppd_sign('ผู้อำนวยการ'.$sc['name'], rpt_signer('ผู้อำนวยการ'), director_sign_center(48, '-6px', 170)).'</div></div>';
}

/* ================================================================ ปพ.3 แบบรายงานผู้สำเร็จการศึกษา */

function adm_pp3(bool $post)
{
    if (isset($_GET['print'])) {
        ppd_pp3(ppd_students());
    }
    return ppd_pick('pp3', 'แบบรายงานผู้สำเร็จการศึกษา (ปพ.3)', 'พิมพ์ตามแบบ ปพ.3 (กระดาษ A4 แนวนอน หน้าละ 15 คน) แสดงผลการเรียนเฉลี่ยรายกลุ่มสาระ 8 กลุ่ม หน่วยกิต ผลการเรียนเฉลี่ยตลอดหลักสูตร และผลการประเมินการอ่านฯ คุณลักษณะฯ กิจกรรมพัฒนาผู้เรียน '
        .'— เลือก "ผู้สำเร็จการศึกษา" ตามสถานภาพนักเรียน (กำหนดได้ที่ <a href="'.a_url('sstatus').'">กำหนดสถานภาพนักเรียน</a>) หรือเลือกทั้งห้อง ม.3 / ม.6 ก่อนกำหนดสถานภาพ',
        ppd_opt_row('วันอนุมัติการจบ', ppd_date_in('adate').' <span class="gray_12">เว้นว่าง = ใช้วันที่จบตามสถานภาพนักเรียนคนแรก</span>'), true, false);
}

function ppd_pp3(array $students): void
{
    $sc = ppd_school();
    $first = $students[0] ?? null;
    $band = $first ? ppd_band($first) : ((string) ($_GET['grad'] ?? 'j') === 's' ? 's' : 'j');
    $sts = student_status();
    $adate = ppd_date('adate', $first ? ppd_status($first)['grad'] : '');
    $year = (int) ($_GET['gy'] ?? 0) ?: ($adate !== '' ? ppd_acyear($adate) : term()[0]); // ปีการศึกษาที่ผู้ใช้เลือกดูอยู่
    $rows = [];
    $cnt = ['m' => 0, 'f' => 0];
    foreach ($students as $i => $s) {
        $grades = ppd_band_grades($s);
        [$crB, $crA, $got, $gpax, $sara] = ppd_summary($grades);
        $years = pp6_years($s);
        $acts = ppd_acts($grades);
        $actRes = $acts ? (in_array('ไม่ผ่าน', array_column($acts, 2), true) ? 'ไม่ผ่าน' : (in_array('', array_column($acts, 2), true) ? '-' : 'ผ่าน')) : '-';
        $sx = (string) ($s['sex'] ?? '');
        if (isset($cnt[$sx])) {
            $cnt[$sx]++;
        }
        $bd = !empty($s['birthday']) && (int) $s['birthday'] > 1900 ? pp6_birth((string) $s['birthday']) : '';
        $r = '<tr><td class="c">'.($i + 1).'</td><td class="c">'.h((string) $s['student_id']).'</td><td class="c" style="white-space:nowrap">'.h(pp6_idcard((string) $s['id_card'])).'</td><td style="white-space:nowrap">'.h((string) $s['name']).'</td>'
            .'<td class="c">'.(['m' => 'ช', 'f' => 'ญ'][$sx] ?? '').'</td><td class="c" style="white-space:nowrap">'.h($bd).'</td>';
        foreach (array_keys(PPD_SARA) as $k) {
            $g = $sara[$k][2] ?? null;
            $r .= '<td class="c">'.($g === null ? '-' : number_format($g, 2)).'</td>';
        }
        $r .= '<td class="c">'.rp_num($crB + $crA, 1).'</td><td class="c">'.rp_num($got, 1).'</td><td class="c b">'.($gpax === null ? '-' : number_format($gpax, 2)).'</td>'
            .'<td class="c">'.h(ppd_eval_all(ppd_eval('skill', (int) $s['id'], $years)) ?: '-').'</td><td class="c">'.h(ppd_eval_all(ppd_eval('char', (int) $s['id'], $years)) ?: '-').'</td><td class="c">'.h($actRes).'</td><td></td></tr>';
        $rows[] = $r;
    }
    $lvl = $band === 's' ? 'มัธยมศึกษาตอนปลาย' : ($band === 'p' ? 'ประถมศึกษา' : 'การศึกษาภาคบังคับ (มัธยมศึกษาตอนต้น)');
    $th = '<tr><th rowspan="2" style="width:7mm">ที่</th><th rowspan="2" style="width:15mm">เลขประจำตัว<br>นักเรียน</th><th rowspan="2" style="width:30mm">เลขประจำตัวประชาชน</th><th rowspan="2">ชื่อ - ชื่อสกุล</th><th rowspan="2" style="width:7mm">เพศ</th><th rowspan="2" style="width:15mm">วัน เดือน<br>ปีเกิด</th>'
        .'<th colspan="8">ผลการเรียนเฉลี่ยรายกลุ่มสาระการเรียนรู้</th><th colspan="2">หน่วยกิต</th><th rowspan="2" style="width:11mm">ผลการ<br>เรียน<br>เฉลี่ย</th><th colspan="3">ผลการประเมิน</th><th rowspan="2" style="width:13mm">หมายเหตุ</th></tr><tr>'
        .implode('', array_map(fn($k) => '<th style="width:8mm">'.$k.'</th>', array_keys(PPD_SARA))).'<th style="width:9mm">ที่เรียน</th><th style="width:9mm">ที่ได้</th><th style="width:13mm">อ่าน คิด<br>เขียน</th><th style="width:13mm">คุณ<br>ลักษณะ</th><th style="width:11mm">กิจกรรม</th></tr>';
    $head = '<div class="code" style="right:12mm">ปพ.3</div><div class="c b" style="font-size:20pt;line-height:1.1">แบบรายงานผู้สำเร็จการศึกษา</div><div class="c b" style="font-size:16pt;line-height:1.15">หลักสูตรแกนกลางการศึกษาขั้นพื้นฐาน ระดับ'.h($lvl).'</div>'
        .'<div class="c" style="font-size:14pt;line-height:1.25">โรงเรียน'.ppd_dl(h(preg_replace('/^โรงเรียน/u', '', $sc['name'])), '50mm').' สังกัด'.ppd_dl(h($sc['aff']), '40mm').' ตำบล/แขวง'.ppd_dl(h($sc['tambon']), '25mm').' อำเภอ/เขต'.ppd_dl(h($sc['amphoe']), '25mm').' จังหวัด'.ppd_dl(h($sc['province']), '25mm')
        .'<br>ปีการศึกษา '.ppd_dl((string) $year, '15mm').' วันอนุมัติการจบ '.ppd_dl(h(ppd_thdate($adate)), '45mm').' สำนักงานเขตพื้นที่การศึกษา'.ppd_dl(h($sc['area']), '30mm').'</div>';
    $cg = '<colgroup>'.implode('', array_map(fn($w) => '<col'.($w ? ' style="width:'.$w.'mm"' : '').'>', [7, 15, 29, 0, 7, 15, 8, 8, 8, 8, 8, 8, 8, 8, 9, 9, 11, 13, 13, 11, 13])).'</colgroup>';
    $chunks = array_chunk($rows, 15) ?: [[]];
    $pages = [];
    $n = count($chunks);
    foreach ($chunks as $pi => $ch) {
        $body = $head.'<table class="bt t3" style="width:100%;margin-top:2mm;table-layout:fixed">'.$cg.$th.implode('', $ch).str_repeat('<tr>'.str_repeat('<td>&nbsp;</td>', 21).'</tr>', max(0, 15 - count($ch))).'</table>';
        if ($pi === $n - 1) {
            $body .= '<div style="font-size:14pt;margin-top:2mm">ผู้สำเร็จการศึกษา ชาย '.ppd_dl((string) $cnt['m'], '12mm').' คน หญิง '.ppd_dl((string) $cnt['f'], '12mm').' คน รวม '.ppd_dl((string) count($students), '12mm').' คน</div>'
                .'<div class="sgs" style="margin-top:3mm;font-size:14pt">'.ppd_sign('นายทะเบียน', registrar_name(), person_sign_center(registrar_name(), 36, '-6px', 140))
                .ppd_sign('ผู้อำนวยการ'.$sc['name'].' (ผู้อนุมัติ)', rpt_signer('ผู้อำนวยการ'), director_sign_center(36, '-6px', 150)).'</div>';
        }
        $body .= '<div style="position:absolute;bottom:6mm;right:12mm;font-size:12pt">แผ่นที่ '.($pi + 1).'/'.$n.'</div>';
        $pages[] = $body;
    }
    ppd_print('ปพ.3 แบบรายงานผู้สำเร็จการศึกษา', $pages, true, '.pg{padding:10mm 12mm}.t3 td,.t3 th{font-size:12.5pt;line-height:1.05;padding:0 2px;height:6.6mm}.t3 th{font-size:12pt}.sl{width:45mm}');
}

/* ================================================================ ปพ.4 แบบแสดงผลการประเมินคุณลักษณะอันพึงประสงค์ */

function adm_pp4(bool $post)
{
    if (isset($_GET['print'])) {
        $pages = [];
        foreach (ppd_students() as $s) {
            $pages[] = ppd_pp4($s);
        }
        ppd_print('ปพ.4 แบบแสดงผลการประเมินคุณลักษณะอันพึงประสงค์', $pages, false, '.t4 td,.t4 th{font-size:15pt;line-height:1.2;padding:2px 5px}');
    }
    return ppd_pick('pp4', 'แบบแสดงผลการประเมินคุณลักษณะอันพึงประสงค์ (ปพ.4)', 'พิมพ์ผลการประเมินคุณลักษณะอันพึงประสงค์ 8 ประการ รายปีตลอดช่วงชั้น (เฉลี่ยจากผลการประเมินรายภาคที่ครูบันทึกใน "บันทึกคุณลักษณะอันพึงประสงค์") พร้อมผลการประเมินสรุปตลอดหลักสูตร', '', true);
}

function ppd_pp4(array $s): string
{
    $sid = (int) $s['id'];
    $sc = ppd_school();
    $band = ppd_band($s);
    $years = pp6_years($s);
    $ev = ppd_eval('char', $sid, $years);
    $hdr = '';
    foreach ($years as $y => $n) {
        $hdr .= '<th style="width:22mm">'.h(pp6_level((int) $s['class'])[0].'.'.$n).'<br><span style="font-weight:normal;font-size:12pt">ปีการศึกษา '.$y.'</span></th>';
    }
    $tr = '';
    $all = [];
    foreach (SCORE_SETS['char']['items'] as $k => $name) {
        $tr .= '<tr><td class="c">'.($k + 1).'</td><td>'.h($name).'</td>';
        $vals = [];
        foreach ($years as $y => $n) {
            $v = $ev[$y][$k] ?? null;
            if ($v !== null) {
                $vals[] = $v;
                $all[] = $v;
            }
            $tr .= '<td class="c">'.($v === null ? '-' : h(level_text($v))).'</td>';
        }
        $tr .= '<td class="c b">'.($vals ? h(level_text(array_sum($vals) / count($vals))) : '-').'</td></tr>';
    }
    $yearAll = '';
    foreach ($years as $y => $n) {
        $yearAll .= '<td class="c b">'.(!empty($ev[$y]) ? h(level_text(array_sum($ev[$y]) / count($ev[$y]))) : '-').'</td>';
    }
    $adv = pp6_advisors($s);
    $advName = (string) (end($adv)[2] ?? '');
    $advName = explode(', ', $advName)[0];
    return '<div class="code">ปพ.4</div><div class="c"><img src="'.h(rpt_logo()).'" style="height:22mm" alt=""/></div>'
        .'<div class="c b" style="font-size:20pt;line-height:1.2;margin-top:2mm">แบบแสดงผลการประเมินคุณลักษณะอันพึงประสงค์</div>'
        .'<div class="c b" style="font-size:17pt;line-height:1.2">ระดับ'.h(LEVEL_NAME[$band] ?? '').' '.h($sc['name']).'</div>'
        .'<div class="c" style="font-size:15pt;line-height:1.2">อำเภอ'.h($sc['amphoe']).' จังหวัด'.h($sc['province']).($sc['area'] !== '' ? ' สำนักงานเขตพื้นที่การศึกษา'.h($sc['area']) : '').'</div>'
        .'<div style="font-size:16pt;margin-top:4mm">ชื่อ-ชื่อสกุล '.ppd_dl(h((string) $s['name']), '70mm').' เลขประจำตัวนักเรียน '.ppd_dl(h((string) $s['student_id']), '25mm').' ชั้น '.ppd_dl(h(class_room_short($s['class'], $s['room'])), '20mm').'</div>'
        .'<div style="font-size:16pt">เลขประจำตัวประชาชน '.ppd_dl(h(pp6_idcard((string) $s['id_card'])), '50mm').' วันเกิด '.ppd_dl(h(ppd_thdate((string) ($s['birthday'] ?? ''))), '45mm').'</div>'
        .'<table class="bt t4" style="width:100%;margin-top:4mm"><tr><th rowspan="2" style="width:10mm">ที่</th><th rowspan="2">คุณลักษณะอันพึงประสงค์</th><th colspan="'.count($years).'">ผลการประเมินรายปี</th><th rowspan="2" style="width:26mm">ผลการประเมิน<br>ตลอดหลักสูตร</th></tr><tr>'.$hdr.'</tr>'
        .$tr.'<tr><td colspan="2" class="r b">สรุปผลการประเมิน</td>'.$yearAll.'<td class="c b">'.($all ? h(level_text(array_sum($all) / count($all))) : '-').'</td></tr></table>'
        .'<div class="b" style="font-size:16pt;margin-top:4mm">เกณฑ์การประเมิน</div><table class="bt t4" style="width:100%"><tr><th style="width:30mm">ระดับ</th><th>ความหมาย</th></tr>'
        .'<tr><td class="c">ดีเยี่ยม (๓)</td><td>ผู้เรียนปฏิบัติตนตามคุณลักษณะจนเป็นนิสัย และนำไปใช้ในชีวิตประจำวันเพื่อประโยชน์สุขของตนเองและสังคม</td></tr>'
        .'<tr><td class="c">ดี (๒)</td><td>ผู้เรียนมีคุณลักษณะในการปฏิบัติตามกฎเกณฑ์ เพื่อให้เป็นการยอมรับของสังคม</td></tr>'
        .'<tr><td class="c">ผ่าน (๑)</td><td>ผู้เรียนรับรู้และปฏิบัติตามกฎเกณฑ์และเงื่อนไขที่สถานศึกษากำหนด</td></tr>'
        .'<tr><td class="c">ไม่ผ่าน (๐)</td><td>ผู้เรียนไม่รับรู้และไม่ปฏิบัติตามกฎเกณฑ์และเงื่อนไขที่สถานศึกษากำหนด</td></tr></table>'
        .'<div class="sgs" style="margin-top:12mm">'.ppd_sign('ครูประจำชั้น', $advName, person_sign_center($advName, 44, '-6px', 160))
        .ppd_sign('ผู้อำนวยการ'.$sc['name'], rpt_signer('ผู้อำนวยการ'), director_sign_center(44, '-6px', 160)).'</div>'
        .'<div style="margin-top:6mm;font-size:15pt" class="c">ออกให้ ณ วันที่ '.h(ppd_thdate(date('Y-m-d'))).'</div>';
}

/* ================================================================ ปพ.7 ใบรับรองผลการเรียน
 * ตามแบบที่โรงเรียนใช้ (โลโก้โรงเรียน ไม่ใช้ตราครุฑ) ตำแหน่งเป็นมิลลิเมตรบนกระดาษ A4
 */

function adm_pp7(bool $post)
{
    if (isset($_GET['print'])) {
        $o = [
            'no' => mb_substr(trim((string) ($_GET['no'] ?? '')), 0, 20),
            'l1' => mb_substr(trim((string) ($_GET['l1'] ?? '')), 0, 120),
            'l2' => mb_substr(trim((string) ($_GET['l2'] ?? '')), 0, 120),
            'l3' => mb_substr(trim((string) ($_GET['l3'] ?? '')), 0, 120),
            'date' => ppd_date('idate', date('Y-m-d')),
            'valid' => max(0, min(999, (int) ($_GET['valid'] ?? 120))),
            'garuda' => ($_GET['mark'] ?? 'logo') === 'garuda',
        ];
        $pages = [];
        foreach (ppd_students() as $s) {
            $pages[] = ppd_pp7($s, $o);
            // เลขที่ถัดไป: เพิ่มตัวเลขชุดแรก (1/2569 -> 2/2569, 0001 -> 0002)
            $o['no'] = preg_replace_callback('/\d+/', fn($m) => str_pad((string) ((int) $m[0] + 1), strlen($m[0]), '0', STR_PAD_LEFT), $o['no'], 1);
        }
        ppd_print('ปพ.7 ใบรับรองผลการเรียน', $pages, false, ppd_pp1_css().'.p7 .a{font-size:15pt}.p7 .ul{height:5.6mm;line-height:6.2mm;padding:0 1mm;overflow:hidden;white-space:nowrap}');
    }
    $in = fn($n, $v, $w, $ph = '') => '<input type="text" name="'.$n.'" value="'.h($v).'" placeholder="'.h($ph).'" class="general radius" style="width:'.$w.'px;height:24px"/>';
    return ppd_pick('pp7', 'ใบรับรองผลการเรียน (ปพ.7)', 'พิมพ์ตามแบบใบรับรองผลการเรียนของโรงเรียน (เลือกตราหัวเอกสารเป็นโลโก้โรงเรียนหรือตราครุฑได้) — บรรทัดที่ 1 เว้นว่างได้ ระบบใส่สถานภาพให้อัตโนมัติ (กำลังศึกษาอยู่ในระดับชั้น… / สำเร็จการศึกษา… / ออกจากโรงเรียน…) '
        .'— ชื่อบิดา มารดา สัญชาติ ศาสนา ดึงจาก "บันทึกข้อมูล ปพ.6"',
        ppd_opt_row('ตราหัวเอกสาร', '<label style="margin-right:18px;cursor:pointer"><input type="radio" name="mark" value="logo" checked/> โลโก้โรงเรียน</label><label style="cursor:pointer"><input type="radio" name="mark" value="garuda"/> ตราครุฑ</label>')
        .ppd_opt_row('เลขที่', $in('no', '', 120, '1/'.term()[0]).' <span class="gray_12">พิมพ์ทั้งห้อง เลขที่จะเพิ่มทีละ 1 (เช่น 1/'.cur_term()[0].', 2/'.cur_term()[0].' …) เว้นว่างได้</span>')
        .ppd_opt_row('บรรทัดที่ 1', $in('l1', '', 520, 'เว้นว่าง = สถานภาพอัตโนมัติ เช่น กำลังศึกษาอยู่ในระดับชั้นมัธยมศึกษาปีที่ 4'))
        .ppd_opt_row('บรรทัดที่ 2', $in('l2', 'มีความประพฤติดี เรียบร้อย', 520))
        .ppd_opt_row('บรรทัดที่ 3', $in('l3', '', 520, 'เช่น เป็นนักดนตรีของโรงเรียน / ออกให้เพื่อใช้ศึกษาต่อ'))
        .ppd_opt_row('ออกให้ ณ วันที่', ppd_date_in('idate', date('Y-m-d')))
        .ppd_opt_row('อายุใบรับรอง', '<input type="number" name="valid" value="120" min="0" max="999" class="general radius" style="width:70px;height:24px"/> วัน นับแต่วันที่ออกให้ <span class="gray_12">(0 = ไม่พิมพ์หมายเหตุ)</span>'), true);
}

function ppd_pp7(array $s, array $o): string
{
    $sid = (int) $s['id'];
    $sc = ppd_school();
    $band = ppd_band($s);
    $p = ppd_person($s);
    $st = student_status()[$sid] ?? [];
    $status = (string) (($st['status'] ?? '') ?: 'ศึกษาอยู่');
    [$pre, $fn, $sn] = pp6_name_parts((string) $s['name']);
    if (in_array($status, GRAD_STATUS, true)) {
        $auto = 'สำเร็จการศึกษา'.($band === 's' ? 'ระดับมัธยมศึกษาตอนปลาย' : 'ภาคบังคับ').(($ps = ppd_status($s))['grad'] !== '' ? ' เมื่อวันที่ '.ppd_thdate($ps['grad']) : '');
    } elseif ($status === 'ศึกษาอยู่') {
        $auto = 'กำลังศึกษาอยู่ในระดับชั้น'.cat('class', $s['class']);
    } else {
        $ps = ppd_status($s);
        $auto = 'ออกจากโรงเรียน'.($ps['left'] !== '' ? 'เมื่อวันที่ '.ppd_thdate($ps['left']) : '').' เนื่องจาก'.($ps['reason'] !== '' ? $ps['reason'] : $status);
    }
    $bd = !empty($s['birthday']) && (int) $s['birthday'] > 1900 ? ppd_dparts((string) $s['birthday']) : ['', '', ''];
    $id = ppd_dparts($o['date']);
    // ป้ายข้อความ (กึ่งกลางบรรทัดที่ y) / ช่องข้อมูลเส้นใต้จาก x1 ถึง x2
    $L = fn($x, $y, $t, $cls = '') => '<span class="a'.($cls ? ' '.$cls : '').'" style="left:'.$x.'mm;top:'.($y - 3.4).'mm">'.$t.'</span>';
    $V = fn($x1, $x2, $y, $v, $al = 'center') => '<span class="a ul" style="left:'.$x1.'mm;top:'.($y - 3.4).'mm;width:'.round($x2 - $x1, 1).'mm;text-align:'.$al.'">'.($v !== '' ? h($v) : '&nbsp;').'</span>';
    $H = fn($x1, $x2, $y) => '<div class="hl" style="left:'.$x1.'mm;top:'.$y.'mm;width:'.round($x2 - $x1, 1).'mm"></div>';
    $C = fn($x1, $x2, $y, $t) => '<span class="a" style="left:'.$x1.'mm;width:'.round($x2 - $x1, 1).'mm;text-align:center;top:'.($y - 3.4).'mm">'.$t.'</span>';
    $reg = registrar_name();
    $dir = rpt_signer('ผู้อำนวยการ');
    return '<div class="p7">'
        .'<div style="position:absolute;left:0;width:210mm;top:12.5mm;text-align:center"><img src="'.h(!empty($o['garuda']) && function_exists('sb_garuda') ? sb_garuda() : rpt_logo()).'" style="height:33mm" alt=""/></div>'
        .$C(0, 210, 51.3, '<b style="font-size:16.5pt">ใบรับรองผลการเรียน</b>')
        .$L(158.8, 59, 'เลขที่').$V(168.6, 196.3, 59, $o['no'])
        // โรงเรียน
        .$L(28.4, 83.6, 'โรงเรียน').$V(44.3, 97.4, 83.6, preg_replace('/^โรงเรียน/u', '', $sc['name'])).$L(100.7, 83.6, 'สำนักงานเขตพื้นที่การศึกษา').$V(145, 196.3, 83.6, $sc['area'])
        .$L(17.3, 91.7, 'ตำบล').$V(28.4, 73.4, 91.7, $sc['tambon']).$L(79.2, 91.7, 'อำเภอ').$V(93.5, 144.3, 91.7, $sc['amphoe']).$L(145.5, 91.7, 'จังหวัด').$V(161, 196.3, 91.7, $sc['province'])
        // นักเรียน
        .$L(28.4, 108.1, 'ขอรับรองว่าชื่อ').$V(53.8, 108.5, 108.1, $pre.$fn).$L(110.4, 108.1, 'ชื่อสกุล').$V(125.4, 196.3, 108.1, $sn)
        .$L(17.3, 116.6, 'เลขประจำตัวนักเรียน').$V(53.8, 81.5, 116.6, (string) $s['student_id']).$L(82.4, 116.6, 'เลขประจำตัวประชาชน').$V(121.2, 196.3, 116.6, pp6_idcard((string) $s['id_card']))
        .$L(17.3, 124.7, 'เกิดวันที่').$V(31.2, 39.7, 124.7, $bd[0]).$L(40.9, 124.7, 'เดือน').$V(52.4, 73.4, 124.7, $bd[1]).$L(73.9, 124.7, 'พ.ศ.').$V(83.6, 101.6, 124.7, $bd[2])
        .$L(102.5, 124.7, 'เพศ').$V(109.5, 121.2, 124.7, ['m' => 'ชาย', 'f' => 'หญิง'][$s['sex'] ?? ''] ?? '').$L(125.8, 124.7, 'สัญชาติ').$V(139.7, 164.6, 124.7, (string) $p['nation'])
        .$L(165.8, 124.7, 'ศาสนา').$V(176.6, 196.3, 124.7, (string) $p['religion'])
        .$L(17.3, 133, 'ชื่อ - ชื่อสกุลบิดา').$V(48.5, 101.6, 133, (string) ($p['father'] ?? '')).$L(105, 133, 'ชื่อ - ชื่อสกุลมารดา').$V(139.7, 196.3, 133, (string) ($p['mother'] ?? ''))
        // ข้อความรับรอง 3 บรรทัด
        .$V(28.4, 188.6, 141.3, $o['l1'] !== '' ? $o['l1'] : $auto, 'left').$V(28.4, 188.6, 149.4, $o['l2'], 'left').$V(28.4, 188.6, 157.6, $o['l3'], 'left')
        // วันที่ออก
        .$L(28.4, 174.3, 'ออกให้ ณ วันที่').$V(53.8, 65.8, 174.3, $id[0]).$L(70.4, 174.3, 'เดือน').$V(82, 117.3, 174.3, $id[1]).$L(121.9, 174.3, 'พ.ศ.').$V(133.5, 164.6, 174.3, $id[2])
        // รูปถ่าย
        .'<div style="position:absolute;left:54.3mm;top:192.8mm;width:20.8mm;height:37.4mm;border:1px dashed #000;overflow:hidden;text-align:center">'
        .(strpos(avatar_url($sid), 'nopic') === false ? '<img src="'.h(avatar_url($sid)).'" style="width:100%;height:100%;object-fit:cover" alt=""/>' : '<span class="bd s12" style="display:inline-block;margin-top:9mm">3x4 ซม.</span>').'</div>'
        // ผู้อำนวยการ
        .$H(101.6, 164.6, 202.8).$C(101.6, 164.6, 206.9, '( '.h($dir !== '' ? $dir : str_repeat(' ', 30)).' )').$H(101.6, 164.6, 210.6).$C(101.6, 164.6, 214.9, 'ผู้อำนวยการโรงเรียน').$H(101.6, 164.6, 218.9)
        // นายทะเบียน
        .$H(36.3, 93.5, 243.6).$C(36.3, 93.5, 247.8, '( '.h($reg !== '' ? $reg : str_repeat(' ', 30)).' )').$H(36.3, 93.5, 251.7).$C(36.3, 93.5, 255.9, 'นายทะเบียน').$H(36.3, 93.5, 260.2)
        .($o['valid'] ? $L(28.4, 272.5, 'หมายเหตุ', 'bd').$L(48.5, 272.5, 'ใบรับรองนี้มีอายุ '.$o['valid'].' วัน นับแต่วันที่ออกให้') : '')
        .'</div>';
}

/* ================================================================ นำเข้าคะแนน O-NET
 * md onet  r1=นักเรียน  value={"year":ปีการศึกษาที่สอบ, "th":..,"ma":..,"sc":..,"so":..,"he":..,"ar":..,"ca":..,"en":..}
 * ใช้ใน ปพ.1 (ผลการทดสอบระดับชาติ / สัดส่วนร้อยละ 80 : 20)
 */

const ONET_SUBJ = ['th' => 'ภาษาไทย', 'ma' => 'คณิตศาสตร์', 'sc' => 'วิทยาศาสตร์', 'so' => 'สังคมศึกษาฯ', 'he' => 'สุขศึกษาฯ', 'ar' => 'ศิลปะ', 'ca' => 'การงานอาชีพฯ', 'en' => 'ภาษาอังกฤษ'];
/** คำในหัวคอลัมน์ไฟล์ -> วิชา */
const ONET_HEAD = ['th' => '/ไทย|thai/iu', 'ma' => '/คณิต|math/iu', 'sc' => '/วิทย|sci/iu', 'so' => '/สังคม|soc/iu', 'he' => '/สุขศึกษา|พลศึกษา|health/iu', 'ar' => '/ศิลป|art/iu', 'ca' => '/การงาน|อาชีพ|career/iu', 'en' => '/อังกฤษ|eng/iu'];

function onet_get(int $sid): array
{
    return json_decode((string) md_get('onet', $sid), true) ?: [];
}

/** คะแนน 0-100 (ทศนิยม 2 ตำแหน่ง) / '' = ว่าง / null = ไม่ถูกต้อง */
function onet_val(string $v): ?string
{
    $v = trim(str_replace([',', ' '], ['.', ''], $v));
    if ($v === '' || $v === '-') {
        return '';
    }
    return is_numeric($v) && (float) $v >= 0 && (float) $v <= 100 ? rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.') : null;
}

function onet_save(int $sid, array $d): void
{
    $d = array_filter($d, fn($v) => $v !== '' && $v !== null);
    md_set('onet', $sid, '', '', array_intersect_key($d, ONET_SUBJ) ? json_encode($d, JSON_UNESCAPED_UNICODE) : null);
}

/** ส่วนร้อยละ 20 ของ O-NET (เฉลี่ยร้อยละของวิชาที่มีคะแนน แปลงเป็นระดับ 4) หรือ null */
function onet_part(array $o): ?float
{
    $v = array_map('floatval', array_filter(array_intersect_key($o, ONET_SUBJ), fn($x) => $x !== '' && $x !== null));
    return $v ? array_sum($v) / count($v) * 4 / 100 : null;
}

function adm_onet(bool $post)
{
    $rooms = room_options();
    $room = (int) ($_GET['room'] ?? 0);
    $room = isset($rooms[$room]) ? $room : 0;
    $act = (string) ($_GET['act'] ?? '');
    $cy = cur_term()[0];

    // ---------------------------------------------------------------- นำเข้าจากไฟล์ / วางจาก Excel (ทั้งโรงเรียน จับคู่ด้วยเลขประจำตัวนักเรียนหรือเลขประจำตัวประชาชน)
    if ($post && $act === 'import') {
        $text = (string) ($_POST['paste'] ?? '');
        if (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
            $text = (string) file_get_contents($_FILES['file']['tmp_name']);
        }
        if (str_starts_with($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3);
        }
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = (string) @iconv('TIS-620', 'UTF-8//IGNORE', $text);
        }
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $tab = substr_count($text, "\t") > substr_count($text, ',') / 4;
        $year = (int) ($_POST['year'] ?? $cy) ?: $cy;
        $byCode = [];
        $byCard = [];
        foreach (q('SELECT `id`, `student_id`, `id_card` FROM {student}') as $s) {
            $byCode[trim((string) $s['student_id'])] = (int) $s['id'];
            if (($c = preg_replace('/\D/', '', (string) $s['id_card'])) !== '') {
                $byCard[$c] = (int) $s['id'];
            }
        }
        $map = null;
        $n = $miss = $bad = 0;
        foreach (explode("\n", $text) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $r = array_map('trim', $tab ? explode("\t", $line) : str_getcsv($line));
            // หัวคอลัมน์: หาตำแหน่งวิชาตามชื่อ
            if ($map === null && preg_match('/ไทย|คณิต|วิทย|อังกฤษ|thai|math/iu', implode(' ', $r))) {
                $map = [];
                foreach ($r as $i => $hcell) {
                    foreach (ONET_HEAD as $k => $re) {
                        if (!isset($map[$k]) && preg_match($re, $hcell)) {
                            $map[$k] = $i;
                            continue 2;
                        }
                    }
                }
                continue;
            }
            // นักเรียน: ช่องแรกที่ตรงเลขประจำตัวนักเรียน หรือเลขประจำตัวประชาชน 13 หลัก
            $sid = 0;
            $idCol = -1;
            foreach ($r as $i => $x) {
                $d = preg_replace('/\D/', '', $x);
                if (strlen($d) === 13 && isset($byCard[$d])) {
                    [$sid, $idCol] = [$byCard[$d], $i];
                    break;
                }
                if (isset($byCode[$x])) {
                    [$sid, $idCol] = [$byCode[$x], $i];
                    break;
                }
            }
            if (!$sid) {
                $miss++;
                continue;
            }
            // ไม่มีหัวคอลัมน์: ถัดจากเลขประจำตัว เรียงตาม ไทย คณิต วิทย์ สังคม สุขศึกษา ศิลปะ การงาน อังกฤษ
            $m = $map ?? array_combine(array_keys(ONET_SUBJ), range($idCol + 1, $idCol + count(ONET_SUBJ)));
            $d = onet_get($sid);
            $ok = false;
            foreach ($m as $k => $i) {
                $v = onet_val((string) ($r[$i] ?? ''));
                if ($v === null) {
                    $bad++;
                } elseif ($v !== '') {
                    $d[$k] = $v;
                    $ok = true;
                }
            }
            if ($ok) {
                $d['year'] = $year;
                onet_save($sid, $d);
                $n++;
            }
        }
        redirect(a_url('onet', ($room ? '&room='.$room : '').'&imp='.$n.'&miss='.$miss.'&bad='.$bad));
    }

    // ---------------------------------------------------------------- บันทึกรายห้อง
    $studs = $room ? tt_room_students($room) : [];
    if ($post && $act === 'save' && $room) {
        $ids = array_map(fn($s) => (int) $s['id'], $studs);
        $year = (int) ($_POST['year'] ?? $cy) ?: $cy;
        $bad = 0;
        foreach ((array) ($_POST['v'] ?? []) as $sid => $row) {
            $sid = (int) $sid;
            if (!in_array($sid, $ids, true)) {
                continue;
            }
            $d = ['year' => $year];
            foreach (array_keys(ONET_SUBJ) as $k) {
                $v = onet_val((string) ($row[$k] ?? ''));
                $bad += $v === null ? 1 : 0;
                $d[$k] = $v ?? (onet_get($sid)[$k] ?? '');
            }
            onet_save($sid, $d);
        }
        redirect(a_url('onet', '&room='.$room.'&msg=saved'.($bad ? '&bad='.$bad : '')));
    }

    // ---------------------------------------------------------------- ไฟล์ตัวอย่าง (พร้อมรายชื่อและคะแนนเดิมของห้อง)
    if (($_GET['dl'] ?? '') === 'csv') {
        $line = fn($a) => implode(',', array_map(fn($v) => '"'.str_replace('"', '""', (string) $v).'"', $a))."\r\n";
        $out = "\xEF\xBB\xBF".$line(array_merge(['เลขประจำตัวนักเรียน', 'ชื่อ-ชื่อสกุล'], array_values(ONET_SUBJ)));
        foreach ($studs as $s) {
            $o = onet_get((int) $s['id']);
            $out .= $line(array_merge([$s['code'], $s['name']], array_map(fn($k) => $o[$k] ?? '', array_keys(ONET_SUBJ))));
        }
        mis_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="onet'.($room ? '_'.preg_replace('/\W+/', '_', (string) room_short($room)) : '').'.csv"');
        echo $out;
        exit;
    }

    $msg = '';
    if (isset($_GET['imp'])) {
        $msg = msg_box('นำเข้าคะแนน O-NET '.(int) $_GET['imp'].' คน'.((int) ($_GET['miss'] ?? 0) ? ' · ไม่พบนักเรียน '.(int) $_GET['miss'].' แถว' : '').((int) ($_GET['bad'] ?? 0) ? ' · คะแนนไม่ถูกต้อง (ไม่ใช่ 0-100) '.(int) $_GET['bad'].' ช่อง' : ''), (int) $_GET['imp'] > 0);
    } elseif ((int) ($_GET['bad'] ?? 0)) {
        $msg = msg_box('มีคะแนนไม่ถูกต้อง (ไม่ใช่ 0-100) '.(int) $_GET['bad'].' ช่อง — ช่องนั้นคงค่าเดิม', false);
    }
    $f = pick_form('onet', ['room' => ['ห้องเรียน', ['' => '- เลือกห้องเรียน -'] + $rooms, $room ?: '']]);
    $note = '<p style="width:983px;margin:0 auto 8px;text-align:left" class="gray_12">คะแนน O-NET (ร้อยละ 0-100) ใช้แสดงใน ปพ.1 หัวข้อ "ผลการทดสอบระดับชาติ" และคำนวณ "สัดส่วนผลการเรียนและผลการทดสอบระดับชาติ" '
        .'(ร้อยละ 20 ของผลการทดสอบ = 0.20 × คะแนนเฉลี่ยของวิชาที่มีคะแนน × 4 ÷ 100) — กรอกรายห้อง หรือนำเข้าจากไฟล์ CSV / คัดลอกตารางจาก Excel มาวาง (ทั้งโรงเรียนในครั้งเดียว) ช่องว่าง = ไม่มีคะแนนวิชานั้น</p>';
    $yearIn = fn($y) => 'ปีการศึกษาที่สอบ <input type="number" name="year" value="'.(int) $y.'" min="2500" max="2700" class="general radius" style="width:80px;height:24px"/>';
    $imp = '<div style="width:983px;margin:14px auto 0;text-align:left;background:#fff;border:1px solid #c6d5e1;padding:10px 12px;font-size:13px">'
        .'<b><i class="fa fa-upload"></i> นำเข้าคะแนน O-NET จากไฟล์ / วางจาก Excel</b>'
        .'<form method="post" enctype="multipart/form-data" action="'.h(a_url('onet', ($room ? '&room='.$room : '').'&act=import')).'" style="margin-top:6px">'
        .'<div class="gray_12" style="margin-bottom:6px">มีคอลัมน์เลขประจำตัวนักเรียน (หรือเลขประจำตัวประชาชน 13 หลัก) และคอลัมน์คะแนนที่มีหัวคอลัมน์เป็นชื่อวิชา (ภาษาไทย คณิตศาสตร์ วิทยาศาสตร์ สังคมศึกษา สุขศึกษา ศิลปะ การงานอาชีพ ภาษาอังกฤษ) '
        .'— ถ้าไม่มีหัวคอลัมน์ ให้เรียงคะแนนถัดจากเลขประจำตัวตามลำดับนี้ · ใช้ไฟล์รายงานผลจาก สทศ. ที่บันทึกเป็น CSV ได้ ถ้ามีเลขประจำตัวประชาชนและหัวคอลัมน์ชื่อวิชา</div>'
        .'<textarea name="paste" class="general radius" style="width:100%;height:90px;font-family:monospace;font-size:12px" placeholder="เลขประจำตัวนักเรียน&#9;ภาษาไทย&#9;คณิตศาสตร์&#9;วิทยาศาสตร์&#9;ภาษาอังกฤษ"></textarea>'
        .'<div style="margin-top:6px">หรือไฟล์ CSV <input type="file" name="file" accept=".csv,.txt"/> &nbsp; '.$yearIn($cy)
        .' &nbsp; <input type="submit" value="นำเข้าและบันทึก" class="general radius" style="height:26px;padding:0 14px;cursor:pointer"/></div></form></div>';
    if (!$room) {
        return $msg.$f.$note.$imp;
    }
    $rows = '';
    $years = [];
    foreach ($studs as $i => $s) {
        $o = onet_get((int) $s['id']);
        if (!empty($o['year'])) {
            $years[] = (int) $o['year'];
        }
        $cells = [[(int) $s['number'], ' align="center"'], h((string) $s['code']), name_nbsp((string) $s['name'])];
        foreach (array_keys(ONET_SUBJ) as $k) {
            $cells[] = ['<input type="text" name="v['.(int) $s['id'].']['.$k.']" value="'.h((string) ($o[$k] ?? '')).'" class="general radius" style="width:52px;height:20px;text-align:center" inputmode="decimal"/>', ' align="center"'];
        }
        $p = onet_part($o);
        $cells[] = [$p === null ? '-' : number_format($p * 0.2, 2), ' align="center"'];
        $rows .= zrow($cells, $i);
    }
    $y = $years ? max($years) : $cy;
    $save = '<a href="javascript:void(0);" onclick="document.forms.onet.submit();" id="pinkgreenbtns" style="margin-left:4px"><img src="../icon_tools/vec_add_white.png" border="0" height="16"/> บันทึก</a>';
    $table = '<form name="onet" method="post" action="'.h(a_url('onet', '&room='.$room.'&act=save')).'">'
        .'<div style="width:983px;margin:0 auto 6px;text-align:left;font-size:13px">'.$yearIn($y).'</div>'
        .list_table('คะแนน O-NET ห้อง '.h($rooms[$room]), array_merge([['เลขที่', ' style="width:40px"'], 'รหัส', 'ชื่อ-ชื่อสกุล'], array_map(fn($l) => [$l, ' style="text-align:center;font-size:12px"'], array_values(ONET_SUBJ)), [['20%', ' style="text-align:center"']]), $rows, '',
            btn('ดาวน์โหลดไฟล์ CSV (รายชื่อ+คะแนนเดิม)', h(a_url('onet', '&room='.$room.'&dl=csv')), 'add').$save).'</form>';
    return $msg.$f.$note.$table.$imp;
}

/* ================================================================ บันทึกข้อมูลนักเรียนสำหรับ ปพ. (แยกจากทะเบียนนักเรียน)
 * md ppinfo  r1=นักเรียน  value={birthday, sex, id_card, race, nation, religion, father, mother, guardian, entry_date, prev_school, prev_province, prev_class}
 * เก็บเฉพาะค่าที่ต่างจากทะเบียนนักเรียน / บันทึกข้อมูล ปพ.6 — ช่องว่าง = ใช้ข้อมูลจากทะเบียน
 * ไม่แก้ไขข้อมูลในทะเบียนนักเรียน
 */

const PPI_FIELDS = ['title' => 'คำนำหน้า', 'fname' => 'ชื่อ', 'lname' => 'ชื่อสกุล', 'sex' => 'เพศ', 'birthday' => 'วันเกิด', 'id_card' => 'เลขประจำตัวประชาชน', 'race' => 'เชื้อชาติ', 'nation' => 'สัญชาติ', 'religion' => 'ศาสนา',
    'father' => 'ชื่อ-ชื่อสกุลบิดา', 'mother' => 'ชื่อ-ชื่อสกุลมารดา', 'guardian' => 'ชื่อ-ชื่อสกุลผู้ปกครอง', 'entry_date' => 'วันเข้าเรียน', 'prev_school' => 'โรงเรียนเดิม', 'prev_province' => 'จังหวัด (โรงเรียนเดิม)', 'prev_class' => 'ชั้นเรียนสุดท้าย',
    'grad_date' => 'วันอนุมัติการจบ', 'left_date' => 'วันออกจากโรงเรียน', 'left_reason' => 'สาเหตุที่ออกจากโรงเรียน', 'note' => 'หมายเหตุ (ปพ.1)'];
/** ช่องที่ไม่ใช่ข้อมูลบุคคลใน ปพ.6 */
const PPI_OWN = ['title', 'fname', 'lname', 'sex', 'birthday', 'id_card', 'grad_date', 'left_date', 'left_reason', 'note'];

function ppi_get(int $sid): array
{
    return json_decode((string) md_get('ppinfo', $sid), true) ?: [];
}

/** ข้อมูลทะเบียนของนักเรียนใน ปพ. (เพศ วันเกิด เลขประจำตัวประชาชน) แทนด้วยค่าที่บันทึกสำหรับ ปพ. */
function ppd_apply(array $s): array
{
    $i = ppi_get((int) $s['id']);
    foreach (['sex', 'birthday', 'id_card'] as $k) {
        if (($i[$k] ?? '') !== '') {
            $s[$k] = $i[$k];
        }
    }
    if (($i['title'] ?? '') !== '' || ($i['fname'] ?? '') !== '' || ($i['lname'] ?? '') !== '') {
        [$t, $f, $l] = pp6_name_parts((string) $s['name']);
        $s['name'] = trim(($i['title'] ?? $t).($i['fname'] ?? $f).' '.($i['lname'] ?? $l));
    }
    return $s;
}

/** สถานภาพใน ปพ.: [status, graduated, grad (วันอนุมัติการจบ), left (วันออก), reason (สาเหตุที่ออก)] — $own=false = ค่าจากทะเบียน */
function ppd_status(array $s, bool $own = true): array
{
    $st = student_status()[(int) $s['id']] ?? [];
    $status = (string) (($st['status'] ?? '') ?: 'ศึกษาอยู่');
    $grad = in_array($status, GRAD_STATUS, true);
    $date = substr((string) ($st['date'] ?? ''), 0, 10);
    $band = ppd_band($s);
    $o = ['status' => $status, 'graduated' => $grad, 'grad' => $grad ? $date : '', 'left' => $status !== 'ศึกษาอยู่' ? $date : '',
        'reason' => $grad ? ($band === 's' ? 'จบการศึกษาขั้นพื้นฐาน' : 'จบการศึกษาภาคบังคับ') : ($status !== 'ศึกษาอยู่' ? $status : '')];
    if ($own) {
        $i = ppi_get((int) $s['id']);
        foreach (['grad' => 'grad_date', 'left' => 'left_date', 'reason' => 'left_reason'] as $k => $f) {
            if (($i[$f] ?? '') !== '') {
                $o[$k] = $i[$f];
            }
        }
    }
    return $o;
}

/** ข้อมูลบุคคลใน ปพ. = บันทึกข้อมูล ปพ.6 + ค่าที่บันทึกสำหรับ ปพ. */
function ppd_person(array $s): array
{
    $p = pp6_person($s);
    foreach (ppi_get((int) $s['id']) as $k => $v) {
        if ($v !== '' && !in_array($k, PPI_OWN, true)) {
            $p[$k] = $v;
        }
    }
    return $p;
}

/** ค่าจากทะเบียน (ก่อนแทนด้วยข้อมูล ปพ.) ของแต่ละช่อง */
function ppi_base(array $s): array
{
    $p = pp6_person($s);
    [$t, $f, $l] = pp6_name_parts((string) $s['name']);
    $ps = ppd_status($s, false);
    $b = ['title' => $t, 'fname' => $f, 'lname' => $l, 'grad_date' => $ps['grad'], 'left_date' => $ps['left'], 'left_reason' => $ps['reason'], 'note' => '', 'sex' => (string) ($s['sex'] ?? ''), 'birthday' => !empty($s['birthday']) && (int) $s['birthday'] > 1900 ? substr((string) $s['birthday'], 0, 10) : '', 'id_card' => preg_replace('/\D/', '', (string) $s['id_card'])];
    foreach (array_keys(PPI_FIELDS) as $k) {
        $b[$k] ??= (string) ($p[$k] ?? '');
    }
    return $b;
}

function adm_pp_info(bool $post)
{
    $rooms = room_options();
    $room = (int) ($_GET['room'] ?? 0);
    $room = isset($rooms[$room]) ? $room : 0;
    $f = pick_form('pp_info', ['room' => ['ห้องเรียน', ['' => '- เลือกห้องเรียน -'] + $rooms, $room ?: '']]);
    $note = '<p style="width:983px;margin:0 auto 8px;text-align:left" class="gray_12">ข้อมูลที่ใช้พิมพ์ ปพ.1 ปพ.2 ปพ.3 ปพ.4 ปพ.7 แยกจากทะเบียนนักเรียน (ไม่แก้ไขข้อมูลในทะเบียน) — ช่องที่แสดงค่าไว้แล้วมาจากทะเบียนนักเรียน / บันทึกข้อมูล ปพ.6 '
        .'แก้หรือกรอกเพิ่มได้ ระบบเก็บเฉพาะค่าที่ต่างจากทะเบียน · ลบค่าที่กรอกเอง (ให้กลับไปใช้ข้อมูลทะเบียน) ได้โดยติ๊ก "ใช้ข้อมูลทะเบียน"</p>';
    if (!$room) {
        return $f.$note;
    }
    // นักเรียนในห้อง (กำลังศึกษา + ผู้สำเร็จการศึกษา)
    $stAll = student_status();
    $studs = array_values(array_filter(q('SELECT S.*, U.`name`, U.`sex`, U.`birthday`, U.`phone`, U.`active` FROM {student} S JOIN {user} U ON U.`id`=S.`id` WHERE S.`room`=? ORDER BY S.`number`, S.`student_id`', [$room]),
        fn($x) => (int) $x['active'] === 1 || in_array($stAll[(int) $x['id']]['status'] ?? '', GRAD_STATUS, true)));
    if ($post) {
        $ids = array_column($studs, null, 'id');
        foreach ((array) ($_POST['v'] ?? []) as $sid => $row) {
            if (!isset($ids[$sid])) {
                continue;
            }
            $sid = (int) $sid;
            if (!empty($_POST['reset'][$sid])) {
                md_set('ppinfo', $sid, '', '', null);
                continue;
            }
            $base = ppi_base($ids[$sid]);
            $d = [];
            foreach (array_keys(PPI_FIELDS) as $k) {
                $v = mb_substr(trim((string) ($row[$k] ?? '')), 0, 150);
                if ($k === 'id_card') {
                    $v = preg_replace('/\D/', '', $v);
                } elseif ($k === 'sex') {
                    $v = in_array($v, ['m', 'f'], true) ? $v : '';
                } elseif (in_array($k, ['birthday', 'grad_date', 'left_date'], true)) {
                    $v = preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
                }
                if ($v !== '' && $v !== (string) ($base[$k] ?? '')) {
                    $d[$k] = $v;
                }
            }
            md_set('ppinfo', $sid, '', '', $d ? json_encode($d, JSON_UNESCAPED_UNICODE) : null);
        }
        admin_done('pp_info', '&room='.$room);
    }
    $in = fn($n, $v, $w, $own, $type = 'text', $ph = '') => '<input type="'.$type.'" name="'.$n.'" value="'.h($v).'" placeholder="'.h($ph).'" class="general radius" style="width:'.$w.'px;height:22px'.($own ? ';background:#FFF8E1;border-color:#F0C36D' : '').'"/>';
    $w = ['fname' => 110, 'lname' => 120, 'left_reason' => 160, 'note' => 200, 'id_card' => 118, 'race' => 60, 'nation' => 60, 'religion' => 60, 'father' => 170, 'mother' => 170, 'guardian' => 170, 'entry_date' => 130, 'prev_school' => 150, 'prev_province' => 90, 'prev_class' => 130];
    $ph = ['entry_date' => '16 พฤษภาคม 2568', 'prev_class' => 'ประถมศึกษาปีที่ 6'];
    $rows = '';
    foreach ($studs as $i => $s) {
        $sid = (int) $s['id'];
        $own = ppi_get($sid);
        $val = array_merge(ppi_base($s), $own);
        $cells = '<td style="text-align:center">'.(int) $s['number'].'</td><td>'.h((string) $s['student_id']).'</td><td style="white-space:nowrap">'.name_nbsp((string) $s['name']).(in_array($stAll[$sid]['status'] ?? '', GRAD_STATUS, true) ? '<br><span style="color:#2980B9;font-size:11px">'.h($stAll[$sid]['status']).'</span>' : '').'</td>';
        foreach (array_keys(PPI_FIELDS) as $k) {
            $n = 'v['.$sid.']['.$k.']';
            $o = isset($own[$k]);
            if ($k === 'sex') {
                $cells .= '<td>'.sel($n, ['' => '-', 'm' => 'ชาย', 'f' => 'หญิง'], $val[$k], 'style="height:24px'.($o ? ';background:#FFF8E1' : '').'"').'</td>';
            } elseif (in_array($k, ['birthday', 'grad_date', 'left_date'], true)) {
                $cells .= '<td>'.$in($n, $val[$k], 130, $o, 'date').'</td>';
            } elseif ($k === 'title') {
                $cells .= '<td>'.$in($n, $val[$k], 70, $o, 'text', 'นาย/นางสาว').'</td>';
            } else {
                $cells .= '<td>'.$in($n, $val[$k], $w[$k] ?? 120, $o, 'text', $ph[$k] ?? '').'</td>';
            }
        }
        $cells .= '<td style="text-align:center">'.($own ? '<label title="ลบค่าที่กรอกเอง กลับไปใช้ข้อมูลทะเบียน"><input type="checkbox" name="reset['.$sid.']" value="1"/></label>' : '').'</td>';
        $rows .= '<tr class="'.($i % 2 ? 'oddrow' : 'evenrow').'">'.$cells.'</tr>';
    }
    $th = '<th>เลขที่</th><th>รหัส</th><th>ชื่อ-ชื่อสกุล</th>'.implode('', array_map(fn($l) => '<th style="white-space:nowrap">'.$l.'</th>', PPI_FIELDS)).'<th style="white-space:nowrap">ใช้ข้อมูล<br>ทะเบียน</th>';
    $save = '<a href="javascript:void(0);" onclick="document.forms.ppinfo.submit();" id="pinkgreenbtns" style="margin-left:4px"><img src="../icon_tools/vec_add_white.png" border="0" height="16"/> บันทึก</a>';
    return $f.$note.'<form name="ppinfo" method="post" action="'.h(a_url('pp_info', '&room='.$room)).'">'
        .'<div style="width:983px;margin:0 auto;text-align:left"><div style="font-size:16px;font-weight:bold;margin-bottom:6px">ข้อมูลนักเรียนสำหรับ ปพ. ห้อง '.h($rooms[$room]).' <span style="float:right">'.$save.'</span></div>'
        .'<div style="overflow-x:auto;border:1px solid #c6d5e1;background:#fff"><table class="tinytable" style="border-collapse:collapse;font-size:12px;min-width:100%"><thead><tr>'.$th.'</tr></thead><tbody>'
        .($rows ?: '<tr><td colspan="'.(count(PPI_FIELDS) + 4).'" style="text-align:center;color:#999">ไม่พบนักเรียน</td></tr>').'</tbody></table></div>'
        .'<div class="gray_12" style="margin-top:6px">ช่องสีเหลือง = ค่าที่กรอกสำหรับ ปพ. (ต่างจากทะเบียน) · เลื่อนตารางไปทางขวาเพื่อกรอกช่องที่เหลือ</div>'
        .'<div style="text-align:right;margin-top:6px">'.$save.'</div></div></form>';
}
