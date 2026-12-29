<?php
/**
 * mis/app/ppinfo.php
 * บันทึกข้อมูลนักเรียนสำหรับ ปพ. (md ppinfo ดูคำอธิบายใน ppdocs.php)
 * เปิดมาเห็นนักเรียนทั้งโรงเรียน เลือกระดับชั้น/ห้องได้ — แก้รายคน, กรอกเป็นตารางทั้งห้อง, นำเข้าจาก Excel/CSV
 */

/** ช่องที่นับว่า "ขาด" ถ้ายังว่าง (ช่องอื่นมีเฉพาะบางคน) */
const PPI_NEED = ['sex', 'birthday', 'id_card', 'race', 'nation', 'religion', 'father', 'mother', 'entry_date', 'prev_school', 'prev_province', 'prev_class'];
const PPI_DATES = ['birthday', 'grad_date', 'left_date'];
/** ชื่อหัวคอลัมน์อื่นที่รับได้ตอนนำเข้า */
const PPI_ALIAS = ['title' => ['คำนำหน้าชื่อ'], 'fname' => ['ชื่อนักเรียน'], 'lname' => ['นามสกุล', 'สกุล'], 'birthday' => ['วันเดือนปีเกิด', 'วัน/เดือน/ปีเกิด', 'วันเกิด(วว/ดด/ปปปป)'],
    'sex' => ['เพศ(ช/ญ)'], 'id_card' => ['เลขบัตรประชาชน', 'เลขที่บัตรประจำตัวประชาชน', 'เลขบัตรประจำตัวประชาชน', 'เลขประชาชน'], 'father' => ['บิดา', 'ชื่อบิดา', 'ชื่อ/สกุลบิดา', 'ชื่อ-สกุลบิดา', 'ชื่อ-นามสกุลบิดา'],
    'mother' => ['มารดา', 'ชื่อมารดา', 'ชื่อ/สกุลมารดา', 'ชื่อ-สกุลมารดา', 'ชื่อ-นามสกุลมารดา'], 'guardian' => ['ผู้ปกครอง', 'ชื่อผู้ปกครอง', 'ชื่อ/สกุลผู้ปกครอง', 'ชื่อ-สกุลผู้ปกครอง', 'ชื่อ-นามสกุลผู้ปกครอง'],
    'entry_date' => ['วันที่เข้าเรียน'], 'prev_province' => ['จังหวัดโรงเรียนเดิม', 'จังหวัดของโรงเรียนเดิม'], 'prev_class' => ['ชั้นสุดท้าย'], 'note' => ['หมายเหตุ']];
const PPI_CODE = ['เลขประจำตัวนักเรียน', 'รหัสนักเรียน', 'เลขประจำตัว', 'รหัสประจำตัวนักเรียน', 'รหัส'];

/** นักเรียนที่ศึกษาอยู่และผู้สำเร็จการศึกษา [id => แถว] เรียงตามเลขประจำตัว */
function ppi_students(int $class = 0, int $room = 0, int $id = 0): array
{
    $w = ($id ? ' AND S.`id`='.$id : '').($class ? ' AND S.`class`='.$class : '').($room ? ' AND S.`room`='.$room : '');
    $st = student_status();
    $o = [];
    foreach (q('SELECT S.*, U.`name`, U.`sex`, U.`birthday`, U.`phone`, U.`active` FROM {student} S JOIN {user} U ON U.`id`=S.`id` WHERE 1'.$w.' ORDER BY '.($room ? 'S.`number`, ' : '').'LENGTH(S.`student_id`), S.`student_id`') as $s) {
        if ((int) $s['active'] === 1 || in_array($st[(int) $s['id']]['status'] ?? '', GRAD_STATUS, true)) {
            $o[(int) $s['id']] = $s;
        }
    }
    return $o;
}

/** วันที่จากข้อความ (วว/ดด/ปปปป, ปปปป-ดด-วว, 1 พฤษภาคม 2556, เลขวันที่ของ Excel) -> YYYY-MM-DD หรือ '' ถ้าอ่านไม่ได้ */
function ppi_date(string $v): string
{
    $v = trim(strtr($v, array_flip(SB_TH_DIGITS)));
    if (preg_match('/^\d{5,6}$/', $v)) {
        $v = xlsx_date((float) $v);
    }
    if (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $v, $m)) {
        [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
    } elseif (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $v, $m)) {
        [$d, $mo, $y] = [(int) $m[3], (int) $m[2], (int) $m[1]];
    } elseif (preg_match('/^(\d{1,2})\s*([ก-๙.]+)\s*(?:พ\.ศ\.)?\s*(\d{4})$/u', $v, $m)) {
        $short = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
        $mo = (int) (array_search($m[2], TH_MONTHS, true) ?: array_search($m[2], $short, true));
        [$d, $y] = [(int) $m[1], (int) $m[3]];
    } else {
        return '';
    }
    $y = $y > 2400 ? $y - 543 : $y;
    return $y > 1900 && $y < 2200 && checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : '';
}

/** ทำค่าให้เป็นรูปแบบที่เก็บ: [ค่า, ข้อความผิดพลาด] */
function ppi_clean(string $k, string $v): array
{
    $v = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $v)), 0, 150);
    if ($v === '') {
        return ['', ''];
    }
    if ($k === 'id_card') {
        if (preg_match('/^\d(\.\d+)?E\+?\d+$/i', $v)) {
            return ['', 'เลขประจำตัวประชาชนถูก Excel ย่อเป็น '.$v.' (ตั้งช่องเป็น "ข้อความ" แล้วพิมพ์ใหม่)'];
        }
        $d = (string) preg_replace('/\D/', '', $v);
        return strlen($d) === 13 ? [$d, ''] : ['', 'เลขประจำตัวประชาชนต้องมี 13 หลัก ('.$v.')'];
    }
    if ($k === 'sex') {
        $x = ['m' => 'm', 'f' => 'f', 'ช' => 'm', 'ญ' => 'f', 'ชาย' => 'm', 'หญิง' => 'f'][mb_strtolower($v)] ?? '';
        return $x !== '' ? [$x, ''] : ['', 'เพศต้องเป็น ช หรือ ญ ('.$v.')'];
    }
    if (in_array($k, PPI_DATES, true)) {
        $x = ppi_date($v);
        return $x !== '' ? [$x, ''] : ['', PPI_FIELDS[$k].'ไม่ถูกต้อง ('.$v.')'];
    }
    if ($k === 'entry_date' && ($x = ppi_date($v)) !== '') {
        return [th_date($x, ' '), '']; // เก็บเป็นข้อความ เช่น 16 พฤษภาคม 2568
    }
    return [$v, ''];
}

/** ค่าที่ต่างจากทะเบียน (JSON ที่เก็บ) หรือ null = ใช้ข้อมูลทะเบียนทั้งหมด */
function ppi_pack(array $base, array $val): ?string
{
    $d = [];
    foreach (array_keys(PPI_FIELDS) as $k) {
        $v = (string) ($val[$k] ?? '');
        if ($v !== '' && $v !== (string) ($base[$k] ?? '')) {
            $d[$k] = $v;
        }
    }
    return $d ? json_encode($d, JSON_UNESCAPED_UNICODE) : null;
}

/** อ่านข้อมูลทั้งหมดไว้ก่อน (ไม่ต้องถามฐานข้อมูลทีละคน) */
function ppi_warm(): array
{
    md_preload('pp6p');
    md_preload('ppinfo');
    return md_map('ppinfo', '');
}

/** นำเข้าจากไฟล์: จับคู่ด้วยเลขประจำตัวนักเรียน อ่านคอลัมน์ตามชื่อหัวตาราง ช่องว่าง = ไม่เปลี่ยน */
function ppi_import(array $rows): string
{
    $norm = fn($s) => mb_strtolower((string) preg_replace('/[\s\x{00A0}*:]+/u', '', (string) $s));
    $find = [];
    foreach (PPI_FIELDS as $k => $l) {
        foreach (array_merge([$l], PPI_ALIAS[$k] ?? []) as $n) {
            $find[$norm($n)] = $k;
        }
    }
    $codes = array_map($norm, PPI_CODE);
    $map = [];
    $cc = $hr = -1;
    foreach (array_slice($rows, 0, 10) as $i => $r) { // หัวตารางอยู่ใน 10 แถวแรก
        foreach ($r as $c => $v) {
            if (in_array($norm($v), $codes, true)) {
                [$cc, $hr] = [$c, $i];
                break 2;
            }
        }
    }
    if ($hr < 0) {
        return msg_box('ไม่พบคอลัมน์ "เลขประจำตัวนักเรียน" ในไฟล์ — แนะนำให้กด "ดาวน์โหลดไฟล์ Excel" แล้วกรอกในไฟล์นั้น', false);
    }
    foreach ($rows[$hr] as $c => $v) {
        $k = $find[$norm($v)] ?? '';
        if ($k !== '' && $c !== $cc && !in_array($k, $map, true)) {
            $map[$c] = $k;
        }
    }
    if (!$map) {
        return msg_box('ไม่พบคอลัมน์ข้อมูลที่ระบบรู้จัก (เช่น '.h(implode(', ', array_slice(array_values(PPI_FIELDS), 4, 6))).')', false);
    }
    $old = ppi_warm();
    $studs = ppi_students();
    $byCode = [];
    foreach ($studs as $id => $s) {
        $byCode[trim((string) $s['student_id'])] = $id;
    }
    $new = $errs = [];
    $seen = $same = 0;
    foreach (array_slice($rows, $hr + 1, null, true) as $i => $r) {
        $code = trim((string) ($r[$cc] ?? ''));
        if ($code === '') {
            continue;
        }
        $id = $byCode[$code] ?? 0;
        if (!$id) {
            $errs[] = [$i + 1, $code, 'ไม่พบเลขประจำตัวนี้ในทะเบียนนักเรียน'];
            continue;
        }
        $seen++;
        $base = ppi_base($studs[$id]);
        $cur = json_decode((string) ($new[$id] ?? ($old[$id] ?? '')), true) ?: [];
        $val = array_merge($base, $cur);
        foreach ($map as $c => $k) {
            [$v, $e] = ppi_clean($k, (string) ($r[$c] ?? ''));
            if ($e !== '') {
                $errs[] = [$i + 1, $code.' '.$studs[$id]['name'], $e.' — ข้ามเฉพาะช่องนี้'];
            } elseif ($v !== '') {
                $val[$k] = $v;
            }
        }
        $j = ppi_pack($base, $val);
        if ($j === ($old[$id] ?? null) || ($j !== null && isset($old[$id]) && json_decode($j, true) == json_decode((string) $old[$id], true))) {
            unset($new[$id]);
            $same++;
        } else {
            $new[$id] = $j;
        }
    }
    if ($new) {
        md_set_many('ppinfo', '', $new, $old);
        unset($GLOBALS['md_pre']['ppinfo']);
    }
    $o = msg_box('อ่านไฟล์ '.$seen.' คน: ปรับปรุงข้อมูล <b>'.count($new).'</b> คน, ข้อมูลเหมือนเดิม '.$same.' คน'.($errs ? ', <b style="color:#C0392B">มีปัญหา '.count($errs).' รายการ</b>' : '')
        .'<br><span class="gray_12">คอลัมน์ที่อ่าน: '.h(implode(', ', array_map(fn($k) => PPI_FIELDS[$k], $map))).'</span>', $seen > 0);
    if ($errs) {
        $er = '';
        foreach (array_slice($errs, 0, 200) as $j => [$line, $who, $m]) {
            $er .= zrow([$line, h($who), '<span style="color:#C0392B">'.h($m).'</span>'], $j);
        }
        $o .= list_table('รายการที่มีปัญหา', ['แถวที่', 'นักเรียน', 'สาเหตุ'], $er, count($errs) > 200 ? 'แสดง 200 รายการแรก' : '').'<div style="height:10px"></div>';
    }
    return $o;
}

function adm_pp_info(bool $post)
{
    $c = cat('class', (int) ($_GET['c'] ?? 0)) !== '' ? (int) $_GET['c'] : 0;
    $rooms = [];
    foreach (rooms_by_class() as $cid => $rs) {
        if ($cid && (!$c || (int) $cid === $c)) {
            foreach ($rs as $rid => $n) {
                $rooms[$rid] = class_room_short($cid, $rid);
            }
        }
    }
    $room = isset($rooms[(int) ($_GET['room'] ?? 0)]) ? (int) $_GET['room'] : 0;
    $qs = ($c ? '&c='.$c : '').($room ? '&room='.$room : '');
    $msg = '';
    if ($post && isset($_POST['ppi_file'])) {
        [$rows, $err] = upload_rows('file');
        $msg = $err !== '' ? msg_box(h($err), false) : ppi_import($rows);
    }
    $studs = ppi_students($c, $room);
    if ($room && isset($_GET['grid'])) {
        return ppi_grid($post && !isset($_POST['ppi_file']), $studs, $room, $rooms[$room], $qs);
    }
    ppi_warm();
    if (isset($_GET['dl'])) {
        $out = [];
        foreach ($studs as $id => $s) {
            $v = array_merge(ppi_base($s), ppi_get($id));
            foreach (PPI_DATES as $k) {
                $v[$k] = ($v[$k] ?? '') !== '' ? iso_to_be($v[$k]) : '';
            }
            $v['sex'] = exp_sex($v['sex']);
            $out[] = array_merge([$s['student_id'], class_room_short($s['class'], $s['room'])], array_map(fn($k) => (string) ($v[$k] ?? ''), array_keys(PPI_FIELDS)));
        }
        xlsx_download('student_pp_info'.($room ? '_room'.preg_replace('/\W+/', '-', (string) room_short($room)) : ($c ? '_class'.$c : '')).'_'.date('Ymd'), array_merge(['เลขประจำตัวนักเรียน', 'ห้อง'], array_values(PPI_FIELDS)), $out,
            [20, 9, 11, 16, 18, 6, 13, 20, 10, 10, 10, 26, 26, 26, 20, 26, 18, 20, 16, 18, 24, 24]);
    }
    $rowsH = '';
    $miss = 0;
    $i = 0;
    $st = student_status();
    foreach ($studs as $id => $s) {
        $own = ppi_get($id);
        $v = array_merge(ppi_base($s), $own);
        $lack = array_map(fn($k) => PPI_FIELDS[$k], array_filter(PPI_NEED, fn($k) => (string) ($v[$k] ?? '') === ''));
        $miss += $lack ? 1 : 0;
        $cell = fn($k, $t) => $t === '' ? '<span style="color:#C0392B">-</span>' : '<span'.(isset($own[$k]) ? ' style="background:#FFF3CD"' : '').'>'.h($t).'</span>';
        $rowsH .= zrow([$i + 1, h((string) $s['student_id']), '<span style="white-space:nowrap">'.h(trim($v['title'].$v['fname'].' '.$v['lname'])).'</span>'.(($g = $st[$id]['status'] ?? '') !== '' && in_array($g, GRAD_STATUS, true) ? '<br><span style="color:#2980B9;font-size:11px">'.h($g).'</span>' : ''),
            '<span style="white-space:nowrap">'.h(class_room_short($s['class'], $s['room'])).'</span>', $cell('birthday', $v['birthday'] !== '' ? iso_to_be($v['birthday']) : ''), $cell('id_card', $v['id_card'] !== '' ? pp6_idcard($v['id_card']) : ''),
            $cell('father', $v['father']), $cell('mother', $v['mother']), $cell('prev_school', $v['prev_school']),
            [$lack ? '<span style="color:#B9770E;white-space:nowrap" title="'.h(implode(', ', $lack)).'">ขาด '.count($lack).' ช่อง</span>' : '<span style="color:#1E8449">ครบ</span>', ' align="center"'],
            [edit_link(a_url('pp_info', '&func=Edit&id='.$id.$qs)), ' align="center" width="30"']], $i++);
    }
    $pick = pick_form('pp_info', ['c' => ['ระดับชั้น', ['' => 'ทั้งโรงเรียน'] + cats('class'), $c ?: ''], 'room' => ['ห้อง', ['' => 'ทุกห้อง'] + $rooms, $room ?: '']],
        '<input type="text" id="ppiQ" placeholder="ค้นหาเลขประจำตัว / ชื่อ" class="general radius" style="width:170px;height:23px" autocomplete="off" onkeydown="if(event.key===\'Enter\')event.preventDefault()"/>');
    $note = '<p style="width:983px;margin:0 auto 8px;text-align:left" class="gray_12">ข้อมูลที่ใช้พิมพ์ ปพ.1 ปพ.2 ปพ.3 ปพ.4 ปพ.7 เริ่มจากทะเบียนนักเรียน / บันทึกข้อมูล ปพ.6 — แก้หรือเพิ่มที่นี่ไม่กระทบทะเบียนนักเรียน (<span style="background:#FFF3CD">พื้นเหลือง</span> = ค่าที่กรอกสำหรับ ปพ.)</p>';
    $up = '<div style="width:983px;box-sizing:border-box;margin:0 auto 10px;text-align:left;background:#F7FBF6;border:1px solid #cfe5c9;border-radius:5px;padding:10px 14px;font-size:13px"><b style="color:#1E8449"><i class="fa fa-file-excel-o"></i> นำเข้าจากไฟล์ Excel / CSV</b>'
        .'<div style="margin:7px 0">1) <a href="'.h(a_url('pp_info', $qs.'&dl=1')).'" style="color:#1E8449"><i class="fa fa-download"></i> <b>ดาวน์โหลดไฟล์ Excel</b> ('.h($room ? 'ห้อง '.$rooms[$room] : ($c ? cat('class', $c) : 'ทั้งโรงเรียน')).' พร้อมข้อมูลเดิม)</a> &nbsp; 2) กรอกหรือแก้ในไฟล์ &nbsp; 3) เลือกไฟล์แล้วกดนำเข้า</div>'
        .'<form method="post" enctype="multipart/form-data" data-noguard action="'.h(a_url('pp_info', $qs)).'" style="margin:0"><input type="hidden" name="ppi_file" value="1"/><input type="file" name="file" accept=".xlsx,.csv,.txt" required/> <input type="submit" value="นำเข้า" class="general radius" style="height:26px;padding:0 14px;cursor:pointer"/></form>'
        .'<div class="gray_12" style="margin-top:6px">จับคู่ด้วยเลขประจำตัวนักเรียน ใช้ไฟล์ของโรงเรียนเองได้ถ้าหัวคอลัมน์ชื่อตรงกัน (ไม่ต้องมีครบทุกคอลัมน์) · ช่องที่เว้นว่าง = ไม่เปลี่ยนข้อมูลเดิม · วันที่ใช้ วว/ดด/ปปปป (พ.ศ.)</div></div>';
    $js = '<script>(function(){var q=document.getElementById("ppiQ"),T=document.querySelector("#ppiL .tinytable");if(!q||!T)return;q.addEventListener("input",function(){var k=q.value.trim().toLowerCase();[].forEach.call(T.tBodies[0].rows,function(r){if(r.cells.length<5)return;r.style.display=!k||(r.cells[1].textContent+" "+r.cells[2].textContent).toLowerCase().indexOf(k)>=0?"":"none"})})})();</script>';
    $title = 'ข้อมูลนักเรียนสำหรับ ปพ. '.h($room ? 'ห้อง '.$rooms[$room] : ($c ? cat('class', $c) : 'ทั้งโรงเรียน'));
    return $msg.$pick.$note.$up.'<div id="ppiL">'.list_table($title, ['#', 'เลขประจำตัว', 'ชื่อ-ชื่อสกุล', 'ห้อง', 'วันเกิด', 'เลขประจำตัวประชาชน', 'บิดา', 'มารดา', 'โรงเรียนเดิม', ['ข้อมูล', ' style="text-align:center"'], ['', ' style="width:30px"']], $rowsH,
        count($studs).' คน / ข้อมูลยังไม่ครบ '.$miss.' คน', $room ? btn('กรอกเป็นตารางทั้งห้อง', a_url('pp_info', $qs.'&grid=1'), 'add') : '').'</div>'.$js;
}

/** แก้ไขรายคน */
function adm_pp_info_Edit(bool $post)
{
    $id = (int) ($_GET['id'] ?? 0);
    $s = $id ? (ppi_students(0, 0, $id)[$id] ?? null) : null;
    $qs = ((int) ($_GET['c'] ?? 0) ? '&c='.(int) $_GET['c'] : '').((int) ($_GET['room'] ?? 0) ? '&room='.(int) $_GET['room'] : '');
    if (!$s) {
        redirect(a_url('pp_info'));
    }
    $base = ppi_base($s);
    $own = ppi_get($id);
    $val = array_merge($base, $own);
    $err = [];
    if ($post) {
        if (!empty($_POST['reset'])) {
            md_set('ppinfo', $id, '', '', null);
            admin_done('pp_info', $qs);
        }
        foreach (array_keys(PPI_FIELDS) as $k) {
            $raw = is_string($_POST['f'][$k] ?? null) ? $_POST['f'][$k] : '';
            [$val[$k], $e] = ppi_clean($k, $raw);
            if ($e !== '') {
                $err[] = $e;
                $val[$k] = $raw;
            }
        }
        if (!$err) {
            md_set('ppinfo', $id, '', '', ppi_pack($base, $val));
            admin_done('pp_info', $qs);
        }
    }
    $rows = [['นักเรียน', '<b>'.h((string) $s['student_id']).'</b> &nbsp; '.h((string) $s['name']).' &nbsp; '.h(class_room_full((int) $s['class'], (int) $s['room'])), false]];
    foreach (PPI_FIELDS as $k => $l) {
        $n = 'f['.$k.']';
        $v = (string) ($val[$k] ?? '');
        if ($k === 'sex') {
            $in = sel($n, ['' => '-', 'm' => 'ชาย', 'f' => 'หญิง'], $v, 'style="height:26px;width:90px"');
        } elseif (in_array($k, PPI_DATES, true)) {
            $in = inp($n, preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? iso_to_be($v) : $v, 130, 'text', 'placeholder="วว/ดด/ปปปป"');
        } else {
            $in = inp($n, $v, ['title' => 110, 'id_card' => 170, 'race' => 130, 'nation' => 130, 'religion' => 130, 'entry_date' => 200, 'note' => 480][$k] ?? 320, 'text', $k === 'entry_date' ? 'placeholder="16 พฤษภาคม 2568"' : '');
        }
        $rows[] = [$l, $in.(isset($own[$k]) ? ' <span class="gray_12" style="background:#FFF3CD">กรอกสำหรับ ปพ.'.(($base[$k] ?? '') !== '' ? ' (ทะเบียน: '.h($k === 'sex' ? (['m' => 'ชาย', 'f' => 'หญิง'][$base[$k]] ?? '') : (in_array($k, PPI_DATES, true) ? iso_to_be($base[$k]) : $base[$k])).')' : '').'</span>' : ''), false];
    }
    if ($own) {
        $rows[] = ['ใช้ข้อมูลทะเบียน', '<label style="color:#C0392B"><input type="checkbox" name="reset" value="1" style="width:auto;height:auto"/> ลบค่าที่กรอกสำหรับ ปพ. ทั้งหมดของนักเรียนคนนี้ กลับไปใช้ข้อมูลทะเบียน</label>', false];
    }
    return ($err ? msg_box(h(implode(' / ', $err)), false) : '').admin_form('ข้อมูลนักเรียนสำหรับ ปพ.', a_url('pp_info', '&func=Edit&id='.$id.$qs), $rows, a_url('pp_info', $qs));
}

/** กรอกเป็นตารางทั้งห้อง */
function ppi_grid(bool $post, array $studs, int $room, string $rname, string $qs): string
{
    if ($post) {
        $val = [];
        foreach ((array) ($_POST['v'] ?? []) as $n => $v) { // v[รหัส_ช่อง]
            if (preg_match('/^(\d+)_(\w+)$/', (string) $n, $m) && isset($studs[(int) $m[1]], PPI_FIELDS[$m[2]])) {
                $val[(int) $m[1]][$m[2]] = (string) $v;
            }
        }
        $old = ppi_warm();
        $new = [];
        foreach ($val as $sid => $row) {
            if (count($row) < count(PPI_FIELDS)) {
                continue; // ข้อมูลมาไม่ครบแถว ไม่บันทึกทับ
            }
            foreach ($row as $k => $v) {
                $row[$k] = ppi_clean($k, $v)[0];
            }
            $new[$sid] = !empty($_POST['reset'][$sid]) ? null : ppi_pack(ppi_base($studs[$sid]), $row);
        }
        md_set_many('ppinfo', '', $new, $old);
        admin_done('pp_info', $qs.'&grid=1');
    }
    ppi_warm();
    $in = fn($n, $v, $w, $own, $type = 'text', $ph = '') => '<input type="'.$type.'" name="'.$n.'" value="'.h($v).'" placeholder="'.h($ph).'" class="general radius" style="width:'.$w.'px;height:22px'.($own ? ';background:#FFF8E1;border-color:#F0C36D' : '').'"/>';
    $w = ['title' => 70, 'fname' => 110, 'lname' => 120, 'left_reason' => 160, 'note' => 200, 'id_card' => 118, 'race' => 60, 'nation' => 60, 'religion' => 60, 'father' => 170, 'mother' => 170, 'guardian' => 170, 'entry_date' => 130, 'prev_school' => 150, 'prev_province' => 90, 'prev_class' => 130];
    $ph = ['title' => 'นาย/นางสาว', 'entry_date' => '16 พฤษภาคม 2568', 'prev_class' => 'ประถมศึกษาปีที่ 6'];
    $rows = '';
    $i = 0;
    foreach ($studs as $sid => $s) {
        $own = ppi_get($sid);
        $val = array_merge(ppi_base($s), $own);
        $cells = '<td style="text-align:center">'.(int) $s['number'].'</td><td>'.h((string) $s['student_id']).'</td><td style="white-space:nowrap">'.name_nbsp((string) $s['name']).'</td>';
        foreach (array_keys(PPI_FIELDS) as $k) {
            $n = 'v['.$sid.'_'.$k.']';
            $o = isset($own[$k]);
            $cells .= '<td>'.($k === 'sex' ? sel($n, ['' => '-', 'm' => 'ชาย', 'f' => 'หญิง'], $val[$k], 'style="height:24px'.($o ? ';background:#FFF8E1' : '').'"')
                : (in_array($k, PPI_DATES, true) ? $in($n, $val[$k], 130, $o, 'date') : $in($n, $val[$k], $w[$k] ?? 120, $o, 'text', $ph[$k] ?? ''))).'</td>';
        }
        $cells .= '<td style="text-align:center">'.($own ? '<label title="ลบค่าที่กรอกเอง กลับไปใช้ข้อมูลทะเบียน"><input type="checkbox" name="reset['.$sid.']" value="1"/></label>' : '').'</td>';
        $rows .= '<tr class="'.($i++ % 2 ? 'oddrow' : 'evenrow').'">'.$cells.'</tr>';
    }
    $th = '<th>เลขที่</th><th>รหัส</th><th>ชื่อ-ชื่อสกุล</th>'.implode('', array_map(fn($l) => '<th style="white-space:nowrap">'.$l.'</th>', PPI_FIELDS)).'<th style="white-space:nowrap">ใช้ข้อมูล<br>ทะเบียน</th>';
    $save = '<a href="'.h(a_url('pp_info', $qs)).'" style="font-size:13px;margin-right:10px">กลับไปหน้ารายชื่อ</a><a href="javascript:void(0);" onclick="document.forms.ppinfo.submit();" id="pinkgreenbtns" style="margin-left:4px"><img src="../icon_tools/vec_add_white.png" border="0" height="16"/> บันทึก</a>';
    return '<form name="ppinfo" method="post" data-pack="1" action="'.h(a_url('pp_info', $qs.'&grid=1')).'">'
        .'<div style="width:983px;margin:0 auto;text-align:left"><div style="font-size:16px;font-weight:bold;margin-bottom:6px">ข้อมูลนักเรียนสำหรับ ปพ. ห้อง '.h($rname).' <span style="float:right">'.$save.'</span></div>'
        .'<div style="overflow-x:auto;border:1px solid #c6d5e1;background:#fff"><table class="tinytable" style="border-collapse:collapse;font-size:12px;min-width:100%"><thead><tr>'.$th.'</tr></thead><tbody>'
        .($rows ?: '<tr><td colspan="'.(count(PPI_FIELDS) + 4).'" style="text-align:center;color:#999">ไม่พบนักเรียน</td></tr>').'</tbody></table></div>'
        .'<div class="gray_12" style="margin-top:6px">ช่องสีเหลือง = ค่าที่กรอกสำหรับ ปพ. (ต่างจากทะเบียน) · เลื่อนตารางไปทางขวาเพื่อกรอกช่องที่เหลือ</div>'
        .'<div style="text-align:right;margin-top:6px">'.$save.'</div></div></form>';
}
