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

/** นักเรียนที่จะพิมพ์ตามที่เลือก: by=student (รายคน) / room (ทั้งห้อง) / grad (ผู้สำเร็จการศึกษา) */
function ppd_students(): array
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

/* ================================================================ ปพ.1 ระเบียนแสดงผลการเรียน */

function adm_pp1(bool $post)
{
    if (isset($_GET['print'])) {
        $issue = ppd_date('idate', date('Y-m-d'));
        $pages = [];
        foreach (ppd_students() as $s) {
            array_push($pages, ...ppd_pp1($s, $issue));
        }
        ppd_print('ปพ.1 ระเบียนแสดงผลการเรียน', $pages, false, '.cl{font-size:12.5pt;line-height:1.02}.cl td,.cl th{padding:0 2px;height:4.6mm}.cl .h td{font-weight:bold;background:#f1f1f1;text-align:center}'
            .'.inf td{padding:0 2px;font-size:14pt;line-height:1.25;white-space:nowrap}.sm td,.sm th{font-size:14pt;line-height:1.15;padding:1px 4px}');
    }
    return ppd_pick('pp1', 'ระเบียนแสดงผลการเรียน (ปพ.1)', 'พิมพ์ตามแบบ ปพ.1 หลักสูตรแกนกลางการศึกษาขั้นพื้นฐาน (ปพ.1:ป ประถมศึกษา / ปพ.1:บ มัธยมศึกษาตอนต้น / ปพ.1:พ มัธยมศึกษาตอนปลาย ตามช่วงชั้นของนักเรียน) '
        .'ใบละ 2 หน้า: หน้า 1 ข้อมูลนักเรียนและผลการเรียนรายวิชาทุกภาคเรียน / หน้า 2 สรุปผลการเรียนรายกลุ่มสาระ กิจกรรมพัฒนาผู้เรียน การอ่าน คิดวิเคราะห์และเขียน คุณลักษณะอันพึงประสงค์ (พิมพ์หน้า-หลังได้) '
        .'ข้อมูลบิดา มารดา สัญชาติ ศาสนา ดึงจาก "บันทึกข้อมูล ปพ.6" ของครูประจำชั้น', ppd_opt_row('วันที่ออกเอกสาร', ppd_date_in('idate', date('Y-m-d'))), true);
}

/** ปพ.1 ของนักเรียน 1 คน = 2 หน้า */
function ppd_pp1(array $s, string $issue): array
{
    $sid = (int) $s['id'];
    $band = ppd_band($s);
    $sc = ppd_school();
    $p = pp6_person($s);
    $info = stinfo($sid);
    $st = student_status()[$sid] ?? [];
    $status = (string) ($st['status'] ?? 'ศึกษาอยู่');
    [$pre, $fn, $sn] = pp6_name_parts((string) $s['name']);
    $grades = ppd_band_grades($s);
    $years = pp6_years($s);

    // ผลการเรียนรายวิชา: เรียงตามปี/ภาค แบ่ง 3 คอลัมน์แบบแบบพิมพ์
    $lines = [];
    $byTerm = [];
    foreach ($grades as $g) {
        if ((int) $g['ctype'] !== 9) {
            $byTerm[$g['year'].'/'.$g['term']][] = $g;
        }
    }
    uksort($byTerm, fn($a, $b) => array_map('intval', explode('/', $a)) <=> array_map('intval', explode('/', $b)));
    foreach ($byTerm as $yt => $gs) {
        [$y, $t] = explode('/', $yt);
        usort($gs, fn($a, $b) => [(int) $a['ctype'], sara_rank((string) $a['course_code']), (string) $a['course_code']] <=> [(int) $b['ctype'], sara_rank((string) $b['course_code']), (string) $b['course_code']]);
        $lines[] = ['h', 'ปีการศึกษา '.$y.' ภาคเรียนที่ '.$t.' ('.ppd_cls($gs[0]).')'];
        foreach ($gs as $g) {
            $lines[] = ['c', (string) $g['course_code'], (string) $g['course_name'], rp_num($g['credit'], 1), (string) $g['grade']];
        }
    }
    // แบบพิมพ์: 1 คอลัมน์ต่อ 1 ปีการศึกษา (ไม่เกิน 3 ปี) ถ้าเกินหรือยาวเกินหน้า แบ่งต่อเนื่องเป็น 3 คอลัมน์เท่า ๆ กัน
    $byYear = [];
    foreach ($lines as $i => $l) {
        if ($l[0] === 'h') {
            $cy = preg_replace('/^ปีการศึกษา (\d+).*/u', '$1', $l[1]);
        }
        $byYear[$cy ?? ''][] = $l;
    }
    $cols = array_values($byYear);
    if (count($cols) > 3 || ($cols && max(array_map('count', $cols)) > 36)) {
        $cols = array_chunk($lines, max(26, (int) ceil(count($lines) / 3)));
    }
    $per = max(26, $cols ? max(array_map('count', $cols)) : 0);
    $cols += [[], [], []];
    $lastH = '';
    $colHtml = '';
    for ($i = 0; $i < 3; $i++) {
        $c = $cols[$i] ?? [];
        if ($c && $c[0][0] === 'c' && $lastH !== '') {
            array_unshift($c, ['h', $lastH.' (ต่อ)']);
        }
        foreach ($c as $l) {
            if ($l[0] === 'h') {
                $lastH = preg_replace('/ \(ต่อ\)$/u', '', $l[1]);
            }
        }
        $tr = '';
        foreach ($c as $l) {
            $tr .= $l[0] === 'h' ? '<tr class="h"><td colspan="4">'.h($l[1]).'</td></tr>'
                : '<tr><td style="white-space:nowrap">'.h($l[1]).'</td><td style="overflow:hidden;white-space:nowrap;text-overflow:ellipsis">'.h($l[2]).'</td><td class="c">'.h($l[3]).'</td><td class="c">'.h($l[4]).'</td></tr>';
        }
        $tr .= str_repeat('<tr><td>&nbsp;</td><td></td><td></td><td></td></tr>', max(0, $per + 1 - count($c)));
        $colHtml .= '<td style="width:33.33%;vertical-align:top;padding:0;border:none"><table class="bt cl" style="width:100%;table-layout:fixed"><colgroup><col style="width:15mm"><col><col style="width:9mm"><col style="width:9mm"></colgroup>'
            .'<tr><th>รหัสวิชา</th><th>รายวิชา</th><th>หน่วย<br>กิต</th><th>ผลการ<br>เรียน</th></tr>'.$tr.'</table></td>';
    }

    $bd = !empty($s['birthday']) && (int) $s['birthday'] > 1900 ? (string) $s['birthday'] : '';
    $bdp = $bd !== '' ? explode(' ', th_date($bd, ' ')) : ['', '', ''];
    $entry = (string) ($info['entry_year'] ?? '');
    $lastCls = $grades ? ppd_cls(end($grades)) : class_short($s['class']);
    $levelName = LEVEL_NAME[$band] ?? '';
    $head = '<div class="no">ชุดที่ '.ppd_dl('', '14mm').' เลขที่ '.ppd_dl('', '18mm').'</div><div class="code">ปพ.1 : '.PPD_CODE[$band].'</div>'
        .ppd_garuda(20).'<div class="c b" style="font-size:20pt;line-height:1.15;margin-top:1mm">ระเบียนแสดงผลการเรียนหลักสูตรแกนกลางการศึกษาขั้นพื้นฐาน</div><div class="c b" style="font-size:18pt;line-height:1.15">ระดับ'.h($levelName).'</div>';
    $info1 = '<table style="width:100%;margin-top:2mm"><tr><td style="vertical-align:top;width:48%"><table class="inf">'
        .'<tr><td>โรงเรียน '.ppd_dl(h($sc['name']), '62mm').'</td></tr>'
        .'<tr><td>สังกัด '.ppd_dl(h($sc['aff']), '66mm').'</td></tr>'
        .'<tr><td>ตำบล/แขวง '.ppd_dl(h($sc['tambon']), '22mm').' อำเภอ/เขต '.ppd_dl(h($sc['amphoe']), '22mm').'</td></tr>'
        .'<tr><td>จังหวัด '.ppd_dl(h($sc['province']), '24mm').' สำนักงานเขตพื้นที่การศึกษา '.ppd_dl(h($sc['area']), '14mm').'</td></tr>'
        .'<tr><td>วันเข้าเรียน '.ppd_dl($entry !== '' ? 'ปีการศึกษา '.h($entry) : '', '58mm').'</td></tr>'
        .'<tr><td>โรงเรียนเดิม '.ppd_dl(h((string) ($p['prev_school'] ?? '')), '57mm').'</td></tr>'
        .'<tr><td>จังหวัด '.ppd_dl(h((string) ($p['prev_province'] ?? '')), '24mm').' ชั้นเรียนสุดท้าย '.ppd_dl(h((string) ($p['prev_class'] ?? '')), '18mm').'</td></tr>'
        .'</table></td><td style="vertical-align:top"><table class="inf">'
        .'<tr><td>ชื่อ '.ppd_dl(h($pre.$fn), '36mm').' ชื่อสกุล '.ppd_dl(h($sn), '30mm').'</td></tr>'
        .'<tr><td>เลขประจำตัวนักเรียน '.ppd_dl(h((string) $s['student_id']), '22mm').' เพศ '.ppd_dl(['m' => 'ชาย', 'f' => 'หญิง'][$s['sex'] ?? ''] ?? '', '12mm').'</td></tr>'
        .'<tr><td>เลขประจำตัวประชาชน '.ppd_dl(h(pp6_idcard((string) $s['id_card'])), '42mm').'</td></tr>'
        .'<tr><td>เกิดวันที่ '.ppd_dl(h($bdp[0]), '8mm').' เดือน '.ppd_dl(h($bdp[1] ?? ''), '20mm').' พ.ศ. '.ppd_dl(h($bdp[2] ?? ''), '14mm').'</td></tr>'
        .'<tr><td>สัญชาติ '.ppd_dl(h((string) $p['nation']), '18mm').' ศาสนา '.ppd_dl(h((string) $p['religion']), '18mm').'</td></tr>'
        .'<tr><td>ชื่อ-ชื่อสกุลบิดา '.ppd_dl(h((string) ($p['father'] ?? '')), '46mm').'</td></tr>'
        .'<tr><td>ชื่อ-ชื่อสกุลมารดา '.ppd_dl(h((string) ($p['mother'] ?? '')), '44mm').'</td></tr>'
        .'</table></td><td style="vertical-align:top;width:31mm"><div class="photo">'.ppd_photo($sid).'</div></td></tr></table>';
    $page1 = $head.$info1.'<div class="c b" style="font-size:15pt;margin:1.5mm 0 1mm">ผลการเรียนรายวิชา</div><table style="width:100%;border-collapse:separate;border-spacing:1.5mm 0;margin:0 -1.5mm"><tr>'.$colHtml.'</tr></table>'
        .'<div style="position:absolute;bottom:7mm;left:14mm;right:14mm;font-size:12pt;display:flex;justify-content:space-between"><span>'.h($sc['name']).' · '.h((string) $s['student_id']).' '.h((string) $s['name']).'</span><span>หน้า 1/2</span></div>';

    // หน้า 2: สรุปผล
    [$crB, $crA, $got, $gpax, $sara] = ppd_summary($grades);
    $sr = '';
    $i = 0;
    foreach ($sara as $k => [$b, $a, $gpa]) {
        if ($k === '' && !$b && !$a) {
            continue;
        }
        $sr .= '<tr><td class="c">'.(++$i).'</td><td>'.h(PPD_SARA[$k] ?? 'อื่น ๆ').'</td><td class="c">'.($b ? rp_num($b, 1) : '-').'</td><td class="c">'.($a ? rp_num($a, 1) : '-').'</td><td class="c">'.($gpa === null ? '-' : number_format($gpa, 2)).'</td></tr>';
    }
    $acts = ppd_acts($grades);
    $ar = '';
    foreach ($acts as [$n, $hrs, $res]) {
        $ar .= '<tr><td>'.h($n).'</td><td class="c">'.($hrs ? rp_num($hrs, 0) : '-').'</td><td class="c">'.h($res ?: '-').'</td></tr>';
    }
    if ($ar === '') {
        $ar = '<tr><td>&nbsp;</td><td></td><td></td></tr>';
    }
    $skill = ppd_eval_all(ppd_eval('skill', $sid, $years));
    $char = ppd_eval_all(ppd_eval('char', $sid, $years));
    $graduated = in_array($status, GRAD_STATUS, true);
    $actPass = $acts && !in_array('ไม่ผ่าน', array_column($acts, 2), true) && !in_array('', array_column($acts, 2), true);
    $lv = ['ดีเยี่ยม' => 'ดีเยี่ยม', 'ดี' => 'ดี', 'ผ่าน' => 'ผ่าน', 'ไม่ผ่าน' => 'ไม่ผ่าน'];
    $dot = fn($v) => $v !== '' ? h($v) : '-';
    $page2 = '<div class="code">ปพ.1 : '.PPD_CODE[$band].'</div><div class="c b" style="font-size:18pt;margin-top:4mm">สรุปผลการประเมิน</div>'
        .'<div style="font-size:14pt;margin:1mm 0 2mm" class="c">'.h($s['name']).' เลขประจำตัวนักเรียน '.h((string) $s['student_id']).' '.h($sc['name']).'</div>'
        .'<table style="width:100%"><tr><td style="width:56%;vertical-align:top;padding-right:3mm">'
        .'<table class="bt sm" style="width:100%"><tr><th rowspan="2" style="width:9mm">ที่</th><th rowspan="2">กลุ่มสาระการเรียนรู้</th><th colspan="2">หน่วยกิต</th><th rowspan="2" style="width:20mm">ผลการเรียน<br>เฉลี่ย</th></tr><tr><th style="width:17mm">พื้นฐาน</th><th style="width:17mm">เพิ่มเติม</th></tr>'
        .$sr.'<tr><td colspan="2" class="r b">รวม</td><td class="c b">'.rp_num($crB, 1).'</td><td class="c b">'.rp_num($crA, 1).'</td><td class="c b">'.($gpax === null ? '-' : number_format($gpax, 2)).'</td></tr></table>'
        .'<div class="b" style="margin-top:3mm;font-size:15pt">ผลการประเมินกิจกรรมพัฒนาผู้เรียน</div><table class="bt sm" style="width:100%"><tr><th>กิจกรรม</th><th style="width:18mm">เวลา (ชม.)</th><th style="width:20mm">ผลการประเมิน</th></tr>'.$ar.'</table>'
        .'</td><td style="vertical-align:top">'
        .'<table class="bt sm" style="width:100%"><tr><th colspan="2">ผลการตัดสิน</th></tr>'
        .'<tr><td>หน่วยกิตที่เรียน</td><td class="c" style="width:26mm">'.rp_num($crB + $crA, 1).'</td></tr>'
        .'<tr><td>หน่วยกิตที่ได้</td><td class="c">'.rp_num($got, 1).'</td></tr>'
        .'<tr><td>ผลการเรียนเฉลี่ยตลอดหลักสูตร</td><td class="c b">'.($gpax === null ? '-' : number_format($gpax, 2)).'</td></tr>'
        .'<tr><td>ผลการประเมินการอ่าน คิดวิเคราะห์และเขียน</td><td class="c">'.$dot($lv[$skill] ?? '').'</td></tr>'
        .'<tr><td>ผลการประเมินคุณลักษณะอันพึงประสงค์</td><td class="c">'.$dot($lv[$char] ?? '').'</td></tr>'
        .'<tr><td>ผลการประเมินกิจกรรมพัฒนาผู้เรียน</td><td class="c">'.($acts ? ($actPass ? 'ผ่าน' : (in_array('ไม่ผ่าน', array_column($acts, 2), true) ? 'ไม่ผ่าน' : '-')) : '-').'</td></tr>'
        .'</table>'
        .'<table class="bt sm" style="width:100%;margin-top:3mm"><tr><th colspan="2">การจบหลักสูตร / การออกจากโรงเรียน</th></tr>'
        .'<tr><td style="width:44%">ผลการตัดสิน</td><td>'.($graduated ? 'จบหลักสูตร'.h($levelName) : ($status === 'ศึกษาอยู่' || $status === '' ? 'กำลังศึกษาอยู่ชั้น '.h($lastCls) : '-')).'</td></tr>'
        .'<tr><td>วันอนุมัติการจบ</td><td>'.($graduated ? h(ppd_thdate((string) ($st['date'] ?? ''))) : '-').'</td></tr>'
        .'<tr><td>สาเหตุการออก</td><td>'.($graduated ? 'จบการศึกษา' : ($status !== '' && $status !== 'ศึกษาอยู่' ? h($status).($st['date'] ?? '' ? ' ('.h(ppd_thdate((string) $st['date'])).')' : '') : '-')).'</td></tr>'
        .'<tr><td>วุฒิการศึกษา</td><td>'.($graduated ? ($band === 's' ? 'มัธยมศึกษาตอนปลาย' : ($band === 'j' ? 'การศึกษาภาคบังคับ' : 'ประถมศึกษา')) : '-').'</td></tr>'
        .'</table></td></tr></table>'
        .'<div class="b" style="margin-top:4mm;font-size:15pt">หมายเหตุ</div><div style="font-size:13pt;line-height:1.25">1. ผลการเรียน ๔ = ดีเยี่ยม ๓.๕ = ดีมาก ๓ = ดี ๒.๕ = ค่อนข้างดี ๒ = ปานกลาง ๑.๕ = พอใช้ ๑ = ผ่านเกณฑ์ขั้นต่ำ ๐ = ต่ำกว่าเกณฑ์ ร = รอการตัดสิน มส = ไม่มีสิทธิ์เข้ารับการวัดผลปลายภาค<br>'
        .'2. ผลการประเมินการอ่าน คิดวิเคราะห์และเขียน และคุณลักษณะอันพึงประสงค์ มี 4 ระดับ คือ ดีเยี่ยม ดี ผ่าน และไม่ผ่าน / ผลการประเมินกิจกรรมพัฒนาผู้เรียน มี 2 ระดับ คือ ผ่าน และไม่ผ่าน</div>'
        .'<div style="margin-top:4mm;font-size:15pt">ออกให้ ณ วันที่ '.ppd_dl(h(ppd_thdate($issue)), '50mm').'</div>'
        .ppd_signs_reg_dir()
        .'<div style="position:absolute;bottom:7mm;left:14mm;right:14mm;font-size:12pt;display:flex;justify-content:space-between"><span>'.h($sc['name']).' · '.h((string) $s['student_id']).' '.h((string) $s['name']).'</span><span>หน้า 2/2</span></div>';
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
    $gdate = ppd_date('gdate', (string) ($st['date'] ?? ''));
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
    $adate = ppd_date('adate', $first ? (string) ($sts[(int) $first['id']]['date'] ?? '') : '');
    $year = (int) ($_GET['gy'] ?? 0) ?: ($adate !== '' ? ppd_acyear($adate) : cur_term()[0]);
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

/* ================================================================ ปพ.7 ใบรับรองผลการศึกษา */

function adm_pp7(bool $post)
{
    if (isset($_GET['print'])) {
        $pages = [];
        foreach (ppd_students() as $s) {
            $pages[] = ppd_pp7($s);
        }
        ppd_print('ปพ.7 ใบรับรองผลการศึกษา', $pages, false, '.pg{padding:14mm 18mm}.p7{font-size:17pt;line-height:1.75;margin-top:5mm}.p7 div{white-space:nowrap}.p7 .dl{line-height:1.1}');
    }
    return ppd_pick('pp7', 'ใบรับรองผลการศึกษา (ปพ.7)', 'พิมพ์ตามแบบ ปพ.7 รับรองสถานภาพนักเรียน (กำลังศึกษา / สำเร็จการศึกษา / ออกจากโรงเรียน) และผลการเรียนเฉลี่ยสะสม',
        ppd_opt_row('ออกให้เพื่อ', '<input type="text" name="purpose" value="" placeholder="เช่น ใช้ศึกษาต่อ / ขอทุนการศึกษา" class="general radius" style="width:360px;height:24px"/>')
        .ppd_opt_row('ให้ไว้ ณ วันที่', ppd_date_in('idate', date('Y-m-d')))
        .ppd_opt_row('อายุใบรับรอง', '<input type="number" name="valid" value="120" min="0" max="999" class="general radius" style="width:70px;height:24px"/> วัน นับแต่วันที่ออก <span class="gray_12">(0 = ไม่ระบุ)</span>'), true);
}

function ppd_pp7(array $s): string
{
    $sid = (int) $s['id'];
    $sc = ppd_school();
    $band = ppd_band($s);
    $p = pp6_person($s);
    $st = student_status()[$sid] ?? [];
    $status = (string) (($st['status'] ?? '') ?: 'ศึกษาอยู่');
    $grades = ppd_band_grades($s);
    [$crB, $crA, $got, $gpax] = ppd_summary($grades);
    $issue = ppd_date('idate', date('Y-m-d'));
    $purpose = mb_substr(trim((string) ($_GET['purpose'] ?? '')), 0, 120);
    $valid = max(0, min(999, (int) ($_GET['valid'] ?? 120)));
    $info = stinfo($sid);
    [$cy, $ct] = cur_term();
    if (in_array($status, GRAD_STATUS, true)) {
        $stat = 'ได้สำเร็จ'.($band === 's' ? 'การศึกษาระดับมัธยมศึกษาตอนปลาย' : 'การศึกษาภาคบังคับ').' ตามหลักสูตรแกนกลางการศึกษาขั้นพื้นฐาน เมื่อวันที่ '.ppd_dl(h(ppd_thdate((string) ($st['date'] ?? ''))), '45mm');
    } elseif ($status === 'ศึกษาอยู่') {
        $stat = 'ปัจจุบันกำลังศึกษาอยู่ชั้น '.ppd_dl(h(class_room_full((int) $s['class'], (int) $s['room'])), '40mm').' ภาคเรียนที่ '.ppd_dl((string) $ct, '10mm').' ปีการศึกษา '.ppd_dl((string) $cy, '15mm');
    } else {
        $stat = 'ได้ออกจากโรงเรียนเมื่อวันที่ '.ppd_dl(h(ppd_thdate((string) ($st['date'] ?? ''))), '45mm').' เนื่องจาก '.ppd_dl(h($status), '30mm');
    }
    $bd = !empty($s['birthday']) && (int) $s['birthday'] > 1900 ? explode(' ', th_date((string) $s['birthday'], ' ')) : ['', '', ''];
    return '<div class="no">เลขที่ '.ppd_dl('', '28mm').'</div><div class="code">ปพ.7</div>'
        .'<div style="margin-top:4mm">'.ppd_garuda(26).'</div><div class="c b" style="font-size:28pt;margin-top:2mm">ใบรับรองผลการศึกษา</div>'
        .'<div class="c" style="font-size:17pt;line-height:1.3">'.h($sc['name']).($sc['aff'] !== '' ? ' สังกัด'.h($sc['aff']) : '').'<br>ตำบล'.h($sc['tambon']).' อำเภอ'.h($sc['amphoe']).' จังหวัด'.h($sc['province']).'</div>'
        .'<div style="display:flex;gap:6mm;margin-top:5mm"><div class="p7" style="flex:1;margin-top:0">'
        .'<div style="padding-left:20mm">ขอรับรองว่า '.ppd_dl(h((string) $s['name']), '75mm').'</div>'
        .'<div>เลขประจำตัวนักเรียน '.ppd_dl(h((string) $s['student_id']), '25mm').' เลขประจำตัวประชาชน '.ppd_dl(h(pp6_idcard((string) $s['id_card'])), '45mm').'</div>'
        .'<div>เกิดวันที่ '.ppd_dl(h($bd[0]), '10mm').' เดือน '.ppd_dl(h($bd[1] ?? ''), '28mm').' พ.ศ. '.ppd_dl(h($bd[2] ?? ''), '16mm').' สัญชาติ '.ppd_dl(h((string) $p['nation']), '14mm').' ศาสนา '.ppd_dl(h((string) $p['religion']), '14mm').'</div>'
        .'<div>ชื่อ-ชื่อสกุลบิดา '.ppd_dl(h((string) ($p['father'] ?? '')), '90mm').'</div>'
        .'<div>ชื่อ-ชื่อสกุลมารดา '.ppd_dl(h((string) ($p['mother'] ?? '')), '88mm').'</div>'
        .'<div>เข้าเรียนเมื่อปีการศึกษา '.ppd_dl(h((string) ($info['entry_year'] ?? '')), '20mm').'</div></div>'
        .'<div class="photo">'.ppd_photo($sid).'</div></div>'
        .'<div class="p7" style="margin-top:2mm;padding-left:20mm">'.$stat.'</div>'
        .'<div class="p7" style="margin-top:0">มีผลการเรียนเฉลี่ยสะสม '.ppd_dl($gpax === null ? '-' : number_format($gpax, 2), '18mm').' จำนวนหน่วยกิตที่เรียน '.ppd_dl(rp_num($crB + $crA, 1), '15mm').' หน่วยกิต ได้ '.ppd_dl(rp_num($got, 1), '15mm').' หน่วยกิต</div>'
        .'<div class="p7" style="margin-top:2mm;padding-left:20mm">ใบรับรองฉบับนี้ออกให้เพื่อ '.ppd_dl(h($purpose), '95mm').'</div>'
        .'<div class="p7 c" style="margin-top:4mm">ให้ไว้ ณ วันที่ '.ppd_dl(h(ppd_thdate($issue)), '55mm').'</div>'
        .'<div class="sgs" style="margin-top:12mm;font-size:17pt">'.ppd_sign('นายทะเบียน', registrar_name(), person_sign_center(registrar_name(), 44, '-6px', 160))
        .ppd_sign('ผู้อำนวยการ'.$sc['name'], rpt_signer('ผู้อำนวยการ'), director_sign_center(48, '-6px', 170)).'</div>'
        .($valid ? '<div style="position:absolute;bottom:14mm;left:18mm;font-size:14pt">หมายเหตุ ใบรับรองฉบับนี้มีอายุ '.$valid.' วัน นับแต่วันที่ออก</div>' : '');
}
