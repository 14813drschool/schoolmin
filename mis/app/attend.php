<?php
/**
 * mis/app/attend.php
 * บันทึกเวลาเรียนแบบรายห้อง (ตามระบบเดิม): ตารางรายสัปดาห์ 22 สัปดาห์ (แท็บละ 4 สัปดาห์)
 *  - คลิกไอคอนปฏิทินของวัน -> กำหนด "มีการเรียนการสอน (จำนวนคาบ/คาบที่สอน ไม่เกิน 3 คาบ)" หรือ "ไม่มีการเรียนการสอน"
 *  - วันที่มีการสอน: ช่องสถานะของนักเรียนตามจำนวนคาบ คลิกเพื่อเปลี่ยน ม ข ล ป ส ก น ซ
 *  md att_hour  r1=รายวิชา r2=ห้อง r3=วันที่  value={"t":1,"p":[คาบ...]} | {"t":0}
 * กิจกรรมพัฒนาผู้เรียน: ฝ่ายวิชาการลงทะเบียนกิจกรรมให้นักเรียนทั้งห้อง แล้วครูประจำชั้นของห้องบันทึกผล
 *  md act_hr    r1=grade.id  value=ชั่วโมงที่เข้าร่วม   md act_fail r1=grade.id value=1 (ไม่ผ่านการปฏิบัติกิจกรรม)
 */
defined('MIS') or exit;

const ATT_WEEKS = 22;
const ATT_MONTHS = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
const ATT_WD = ['จ', 'อ', 'พ', 'พฤ', 'ศ'];

/* ---------------------------------------------------------------- ข้อมูลวัน/คาบ */

/** วันจันทร์ของสัปดาห์แรกของภาคเรียน (Y-m-d) */
function att_week1(): string
{
    [$from] = term_range();
    $t = strtotime($from);
    $w = (int) date('N', $t);
    return date('Y-m-d', $w >= 6 ? strtotime('+'.(8 - $w).' days', $t) : strtotime('-'.($w - 1).' days', $t));
}

/** วันที่ของสัปดาห์ที่ $w (1..22) วันที่ $d (0=จันทร์..4=ศุกร์) */
function att_dayof(string $w1, int $w, int $d): string
{
    return date('Y-m-d', strtotime($w1.' +'.(($w - 1) * 7 + $d).' days'));
}

/** หน้าแท็บ (1..6) ที่มีวันที่ $day */
function att_page_of(string $w1, string $day): int
{
    $w = intdiv((int) floor((strtotime($day) - strtotime($w1)) / 86400), 7) + 1;
    $w = max(1, min(ATT_WEEKS, $w));
    return intdiv($w - 1, 4) + 1;
}

/** การเรียนการสอนรายวัน [date => ['t'=>1|0,'p'=>[...]]] */
function att_hours(int $course, int $room): array
{
    $o = [];
    foreach (md_rows('att_hour', $course, $room) as $r) {
        $v = json_decode((string) $r['value'], true);
        if (is_array($v)) {
            $o[(string) $r['r3']] = ['t' => (int) ($v['t'] ?? 0), 'p' => array_values(array_map('intval', (array) ($v['p'] ?? [])))];
        }
    }
    ksort($o);
    return $o;
}

/** จำนวนคาบที่สอนแล้ว */
function att_hours_done(array $hours): int
{
    return array_sum(array_map(fn($h) => $h['t'] ? count($h['p']) : 0, $hours));
}

/* ---------------------------------------------------------------- หน้าบันทึกเวลาเรียน */

function rows_task_time_attendance_byroom_Attendance()
{
    $c = att_course();
    if (!$c) {
        redirect('?module=task&option=time_attendance_byroom');
    }
    att_ensure();
    $cid = (int) $c['id'];
    $room = (int) ($_GET['RoomNum'] ?? 0);
    $today = date('Y-m-d');
    $day = att_day();
    $w1 = att_week1();
    $page = isset($_GET['Page']) && (int) $_GET['Page'] >= 1 ? min(6, (int) $_GET['Page']) : att_page_of($w1, $day);
    $base = '?module=task&option=time_attendance_byroom&func=Attendance&TeacherId='.(int) $c['teacher_id'].'&SubjectId='.rawurlencode($c['course_code']).'&SubjectNum='.$cid.'&AttendType=subject&Elective=0';
    $tpl = (string) file_get_contents(MIS_APP.'pages/task_time_attendance_byroom_Attendance.html');
    $hours = att_hours($cid, $room);

    $rooms = course_rooms([$c])[$cid] ?? [];
    $opts = '';
    foreach ($rooms as $r => $n) {
        $opts .= '<option value="'.h($base.'&RoomNum='.$r.'&actday=').'"'.($r === $room ? " selected='selected'" : '').'>'.h($c['course_code'].' - '.class_room_short($c['class'], $r)).'</option>';
    }
    $done = att_hours_done($hours);
    $total = (int) $c['period'];
    $rep = [
        '/(<select name="SelectAttendance"[^>]*>).*?(<\/select>)/s' => '$1'.str_replace('$', '\\$', $opts).'$2',
        '/ระดับชั้นมัธยมศึกษาปีที่ \S+/u' => 'ระดับชั้น'.h(cat('class', $c['class'])).'/'.h(preg_replace('/^\d+\//', '', room_short($room))),
        '/รายวิชา ส21105 ประวัติศาสตร์/u' => 'รายวิชา '.h($c['course_code'].' '.$c['course_name']),
        '/ประเภท รายวิชาพื้นฐาน/u' => 'ประเภท รายวิชา'.(COURSE_TYPES[(int) $c['type']] ?? ''),
        '/จำนวนหน่วยกิต [\d.]+/u' => 'จำนวนหน่วยกิต '.h((float) $c['credit']),
        '/<span style=\'float:left;width:50px\'>0\/20<\/span>/' => "<span style='float:left;width:50px'>$done/$total</span>",
        '/(80 %<\/span><span style=\'float:left;width:50px\'>)16(<\/span>)/' => '${1}'.(int) ceil($total * 0.8).'$2',
        '/วัน\S+, \d+&nbsp;\S+&nbsp;\d{4}/u' => 'วัน'.TH_DAYS[(int) date('w', strtotime($day))].', '.th_date($day),
        '/goUrl:"[^"]*"/' => 'goUrl:"'.$base.'&actday=&RoomNum='.$room.'"',
        '/disabledDays:\[[^\]]*\]/' => 'disabledDays:[0,0,0,0,0,1,1]',
        "/\\?module=task&option=time_attendance_byroom&RoomNum=\\d+&SubjectId=[^']*'/u" => '?module=task&option=time_attendance_byroom\'',
        "/ReportPortrait\\('print_portrait\\.php[^']*'\\);/" => "location.href='?module=task&option=report_attendance';",
        '/var act = "[^"]*";/' => 'var act = "'.str_replace('func=Attendance', 'func=SaveSubjectAttendTime', $base).'&RoomNum='.$room.'&Page='.$page.'";',
        '/document\.forms\.list\.submit\(\);/' => 'var J={},A=document.querySelectorAll("input[name^=\'att[\']");for(var i=0;i<A.length;i++){var m=/^att\[([^\]]+)\]\[(\d+)\]\[(\d+)\]/.exec(A[i].name);if(m){((J[m[1]]=J[m[1]]||{})[m[2]]=J[m[1]][m[2]]||{})[m[3]]=A[i].value;A[i].disabled=true}}'
            .'var H=document.createElement("input");H.type="hidden";H.name="attj";H.value=JSON.stringify(J);document.forms.list.appendChild(H);document.forms.list.submit();',
        "/confirm_single\\('[^']*'/" => "confirm_single('".$base."&RoomNum=".$room."'",
    ];
    $tpl = preg_replace(array_keys($rep), array_values($rep), $tpl);
    $msg = $_GET['msg'] ?? '';
    $box = fn($text, $ok) => "<div id='msg_info'><div class='main_msg' style='width:100%'><table border='0' cellspacing='0' cellpadding='0' class='"
        .($ok ? 'frame_green_msg' : 'frame_red_msg')."' style='width:983px'><tr><td width=20><img src='../images/".($ok ? '1347351892_yes.png' : '001_11.png')."' border=0 align=middle></td><td align='left' style='text-align:left'>&nbsp;&nbsp;<div style='margin-top:-15px'>&nbsp;&nbsp;&nbsp;$text</div></td></tr></table></div></div>";
    $newBox = $msg === 'saved' ? $box('บันทึกเวลาเรียนเรียบร้อยแล้ว', true) : ($msg === 'hour' ? $box('บันทึกการเรียนการสอนประจำวันเรียบร้อยแล้ว', true) : '');
    $tpl = preg_replace("/<div id='msg_info'>.*?<\\/table><\\/div><\\/div>/s", str_replace('$', '\\$', $newBox), $tpl, 1);

    // แท็บสัปดาห์
    $grid = "\n".'<div id="tabs_area" style="display: table-row"><div style="width:959px;text-align:center">';
    for ($p = 1; $p <= 6; $p++) {
        $ws = ($p - 1) * 4 + 1;
        $we = min($ws + 3, ATT_WEEKS);
        $grid .= '<div style="display: table-cell;float:left;margin-top:10px'.($p > 1 ? ';margin-left:3px' : '').'"><a href="'.h($base.'&actday=&RoomNum='.$room.'&week='.$ws.'&shweek='.($p > 1 ? $ws - 1 : '').'&Page='.$p).'" class="button small '.($p === $page ? 'green' : 'gray').'">'
            .'<h1 class="thaisansregular" style="font-size:21px">สัปดาห์ที่ '.$ws.($p === 1 ? '- ' : '-').$we.'</h1></a></div>';
    }
    $grid .= '</div></div><div style="width:984px;text-align:center"><div id="line1" style="display: table-row;width:984px;margin-top:-2px;border-top:2px #00BBBB solid;z-index:2;position:absolute">&nbsp;</div></div>';

    // วันในแท็บ
    $ws = ($page - 1) * 4 + 1;
    $we = min($ws + 3, ATT_WEEKS);
    $days = [];
    for ($w = $ws; $w <= $we; $w++) {
        for ($d = 0; $d < 5; $d++) {
            $days[] = [att_dayof($w1, $w, $d), $w, $w - $ws + 1, $d];
        }
    }
    $marks = [];
    foreach (q('SELECT `date`,`period`,`student_id`,`status` FROM {attendance} WHERE `course_id`=? AND `room`=? AND `date` BETWEEN ? AND ?', [$cid, $room, $days[0][0], end($days)[0]]) as $r) {
        $marks[(string) $r['date']][(int) $r['period']][(int) $r['student_id']] = (string) $r['status'];
    }
    $code = array_flip(ATT_CODES);
    $months = [];
    foreach ($days as [$dt]) {
        $m = (int) substr($dt, 5, 2);
        $k = substr($dt, 0, 7);
        $months[$k] = [$m, ($months[$k][1] ?? 0) + 1];
    }
    $hd = fn($t, $x = '') => '<td rowspan="5" class="head_table" style="min-width:1px;white-space:nowrap'.$x.'">'.$t.'</td>';
    $tb = '<table class="month" style="width:984px;margin-top:3px;"><tr class="tr_thick">'.$hd('เลขที่').$hd('รหัส').'<td rowspan="5" class="head_table" style="min-width:120px;white-space:nowrap;display:none">เลขประจำตัวประชาชน</td>'.$hd('ชื่อ-นามสกุล')
        .'<td class="head_name" style="height:30px">เดือน</td>';
    foreach ($months as [$m, $n]) {
        $tb .= '<td colspan="'.$n.'" class="head_table">'.ATT_MONTHS[$m].' </td>';
    }
    $tb .= '</tr><tr class="tr_thick"><td class="head_name" style="width:40px;height:30px">สัปดาห์</td>';
    for ($w = $ws; $w <= $we; $w++) {
        $tb .= '<td colspan="5" class="th">'.$w.'</td>';
    }
    $tb .= '</tr><tr class="tr_days"><td class="head_name" style="height:30px;width:40px">วัน</td>';
    foreach ($days as [$dt, $w, $wi, $d]) {
        $tb .= '<td class="th'.$wi.'" style="width:27px;height:25px;padding-top:5px">'.ATT_WD[$d].'</td>';
    }
    $tb .= '</tr> <tr> <td class="head_name" style="height:30px;width:40px">วันที่</td>';
    foreach ($days as [$dt, $w, $wi]) {
        $tb .= '<td class="td'.$wi.'" style="width:27px;text-align:center;color: '.($dt === $today ? '#EA9500;font-weight:bold' : '#000').'">'.(int) substr($dt, 8, 2).'</td> ';
    }
    $tb .= '</tr> <tr><td class="head_name" style="height:30px">คาบ</td>';
    foreach ($days as $i => [$dt, $w, $wi]) {
        if ($dt > $today) {
            $tb .= '<td class="td_empty" style="width:27px;text-align:center"></td>';
            continue;
        }
        $hr = $hours[$dt] ?? null;
        $url = 'facebox.php?module=task&option=time_attendance_byroom&func=SubjectAttendHour&Term=&Order='.($i + 1).'&Dates='.$dt.'&RoomNum='.$room.'&Elective=0&SubjectNum='.$cid.'&TeacherId='.(int) $c['teacher_id'];
        [$icon, $color, $tip] = !$hr ? ['fa-calendar-check-o', '', ''] : ($hr['t'] ? ['fa-calendar-check-o', ';color:#090', 'มีการเรียนการสอน '.count($hr['p']).' คาบ (คาบที่ '.implode(', ', $hr['p']).')'] : ['fa-calendar-times-o', ';color:#CC0000', 'ไม่มีการเรียนการสอน']);
        $tb .= '<td class="td'.$wi.'" style="width:27px;text-align:center;text-valign:middle"><a href="javascript:void(0);" onclick="GetLink(\''.h($url).'\');"'.($tip ? ' title="'.h($tip).'"' : '').'><i class="fa '.$icon.'" style="font-size:18px'.$color.'"></i></a>'
            .($hr && $hr['t'] ? '<div style="font-size:11px;line-height:11px;color:#090">'.implode(',', $hr['p']).'</div>' : '').'</td>';
    }
    $tb .= '</tr> ';
    $students = \Attendance\Sheet\Model::students($cid, $room);
    foreach ($students as $s) {
        $sid = (int) $s['id'];
        [$pre, $fn, $sn] = split_name((string) $s['name']);
        $tb .= '<tr class="tr" style="hieght:20px"><td style="width:30px;text-align:center" class="content_list">'.h((string) $s['number']).'<a name="'.h((string) $s['code']).'"></a></td>'
            .'<td style="width:40px;text-align:center" class="content_list">'.h((string) $s['code']).'</td><td style="width:90px;text-align:center;display:none" class="content_list"></td>'
            .'<td style="width:240px" class="content_list"><span style="float:left;min-width:120px">'.h($pre.$fn).'</span><span style="float:left;padding-left:10px">'.h($sn).'</span></td><td class="head_name" style="height:20px">&nbsp;</td>';
        foreach ($days as [$dt, $w, $wi]) {
            $hr = $dt <= $today ? ($hours[$dt] ?? null) : null;
            if (!$hr || !$hr['t']) {
                $tb .= '<td class="td'.$wi.' attendance_regular" style="padding:5px 3px 5px 3px'.($hr ? ';background-color:#EEEEEE' : '').'">&nbsp;</td>';
                continue;
            }
            $cell = '';
            foreach ($hr['p'] as $p) {
                $saved = $marks[$dt][$p] ?? null;
                $v = $saved === null ? 'ม' : ($code[$saved[$sid] ?? ''] ?? '');
                $id = 'a'.str_replace('-', '', $dt).'_'.$p.'_'.$sid;
                $cell .= '<div style="margin:1px 0"><input type="text" readonly="readonly" name="att['.$dt.']['.$p.']['.$sid.']" id="'.$id.'" value="'.h($v).'" class="'.($v !== '' ? ATT_CLASS[$v] : '').'" title="คาบที่ '.$p.'" onclick="ChangeVal(\''.$id.'\', this.value==\'\'?\'ซ\':this.value);"/></div>';
            }
            $tb .= '<td class="td'.$wi.' attendance_regular" style="padding:2px 1px 2px 1px">'.$cell.'</td>';
        }
        $tb .= '</tr>';
    }
    if (!$students) {
        $tb .= '<tr><td colspan="'.(5 + count($days)).'" class="content_list" style="text-align:center;height:30px">ยังไม่มีนักเรียนลงทะเบียนในรายวิชานี้</td></tr>';
    }
    $tb .= '</table>';
    $grid .= '<div id="calendar" style="display: table-row">'.$tb.'</div>'
        .'<div class="formframefooter" style="width:972px"><div style="padding-top:4px"><span style="float:left;font-size:12px;margin:4px 0 0 6px;color:#555">ม=มาเรียน ข=ขาดเรียน ล=ลากิจ ป=ลาป่วย ส=มาสาย ก=กิจกรรม น=หนี ซ=ซ่อมเสริม (คลิกที่ช่องเพื่อเปลี่ยนสถานะ)</span>'
        .'<span style="float:right;width:150px;text-align:right;margin-right:10px"><a href="javascript:onclick=chknull()" id="Savebtns"><img src="../icon_tools/vec_add_white.png" border="0" height="18" style="margin-top:-5px"/> บันทึกเวลาเรียน</a></span></div></div>';
    $tpl = preg_replace('/(<\/DIV>\s*<script language="JavaScript">\s*function chknull)/', str_replace('$', '\\$', $grid).'$1', $tpl, 1);
    return ['__CONTENT__' => $tpl];
}

/**
 * คาบที่กำหนดว่าสอนแล้วแต่ยังไม่มีการเช็คชื่อ: บันทึก "ม" (มาเรียน) ให้ทุกคนในห้อง ตรงกับที่หน้าเช็คชื่อแสดงไว้
 * ไม่แตะคาบที่มีการเช็คชื่อแล้ว — คืนจำนวนแถวที่เพิ่ม
 */
function att_fill(int $cid, int $room, ?string $onlyDate = null): int
{
    $need = [];
    foreach (att_hours($cid, $room) as $dt => $h) {
        if (!empty($h['t']) && ($onlyDate === null || $dt === $onlyDate) && $dt <= date('Y-m-d')) {
            foreach ($h['p'] as $p) {
                $need[$dt.'#'.(int) $p] = [$dt, (int) $p];
            }
        }
    }
    if (!$need) {
        return 0;
    }
    foreach (q('SELECT DISTINCT `date`, `period` FROM {attendance} WHERE `course_id`=? AND `room`=?', [$cid, $room]) as $r) {
        unset($need[$r['date'].'#'.(int) $r['period']]);
    }
    $sids = $need ? array_map(fn($g) => (int) $g['student_id'], q('SELECT DISTINCT `student_id` FROM {grade} WHERE `course_id`=? AND `room`=?', [$cid, $room])) : [];
    $rows = [];
    foreach ($need as [$dt, $p]) {
        foreach ($sids as $sid) {
            $rows[] = [$dt, $p, $sid];
        }
    }
    $by = (int) (me()['id'] ?? 0);
    foreach (array_chunk($rows, 500) as $ch) {
        $v = [];
        foreach ($ch as [$dt, $p, $sid]) {
            array_push($v, $cid, $room, $dt, $p, $sid, $by);
        }
        q('INSERT IGNORE INTO {attendance} (`course_id`,`room`,`date`,`period`,`student_id`,`status`,`teacher_id`,`updated_at`) VALUES '.implode(',', array_fill(0, count($ch), "(?,?,?,?,?,'present',?,NOW())")), $v);
    }
    return count($rows);
}

/** เติมย้อนหลังทุกรายวิชา (ครั้งเดียวหลังอัปเดต) */
function att_fill_all(): int
{
    att_ensure();
    $n = 0;
    foreach (q('SELECT DISTINCT `r1`, `r2` FROM {mis_data} WHERE `kind`=\'att_hour\'') as $r) {
        $n += att_fill((int) $r['r1'], (int) $r['r2']);
    }
    return $n;
}

function act_task_time_attendance_byroom_SaveSubjectAttendTime(): void
{
    $c = att_course();
    if (!$c || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        redirect('?module=task&option=time_attendance_byroom');
    }
    att_ensure();
    $cid = (int) $c['id'];
    $room = (int) ($_GET['RoomNum'] ?? 0);
    $hours = att_hours($cid, $room);
    $rooms = [];
    foreach (\Attendance\Sheet\Model::students($cid, $room) as $s) {
        $rooms[(int) $s['id']] = (int) $s['room'];
    }
    // หน้าเช็คชื่อส่งเป็น JSON ช่องเดียว (PHP รับได้ไม่เกิน 1,000 ช่องต่อครั้ง ห้องใหญ่/หลายคาบเคยบันทึกไม่ครบ)
    $att = isset($_POST['attj']) ? (json_decode((string) $_POST['attj'], true) ?: []) : (array) ($_POST['att'] ?? []);
    foreach ($att as $dt => $byP) {
        $dt = (string) $dt;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dt) || empty($hours[$dt]['t']) || $dt > date('Y-m-d')) {
            continue;
        }
        foreach ((array) $byP as $p => $bySid) {
            if (!in_array((int) $p, $hours[$dt]['p'], true)) {
                continue;
            }
            $marks = [];
            foreach ((array) $bySid as $sid => $v) {
                if (isset($rooms[(int) $sid], ATT_CODES[$v])) {
                    $marks[(int) $sid] = ATT_CODES[$v];
                }
            }
            \Attendance\Sheet\Model::save($cid, $dt, (int) $p, $marks, $rooms, me()['id']);
        }
    }
    redirect('?module=task&option=time_attendance_byroom&func=Attendance&TeacherId='.(int) $c['teacher_id'].'&SubjectId='.rawurlencode($c['course_code']).'&SubjectNum='.$cid
        .'&AttendType=subject&Elective=0&RoomNum='.$room.'&Page='.max(1, min(6, (int) ($_GET['Page'] ?? 1))).'&msg=saved');
}

/** หน้าต่างกำหนดการเรียนการสอนประจำวัน (facebox) */
function fb_task_time_attendance_byroom_SubjectAttendHour(): string
{
    $c = att_course();
    $dt = (string) ($_GET['Dates'] ?? '');
    if (!$c || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dt)) {
        return '<div style="padding:20px">ไม่พบรายวิชา</div>';
    }
    $room = (int) ($_GET['RoomNum'] ?? 0);
    $hr = att_hours((int) $c['id'], $room)[$dt] ?? null;
    $teach = !$hr || $hr['t'];
    $ps = $hr['p'] ?? [];
    $chk = '';
    for ($p = 1; $p <= 8; $p++) {
        $chk .= '<div style="float:left;width:35px"><div style="margin-top:6px"><label><div style="display:table-cell;white-space:nowrap;margin-right:10px"><input name="period[]" type="checkbox" id="study_period'.$p.'" class="gray-regular-checkbox" value="'.$p.'" onClick="CheckPeriod();"'.(in_array($p, $ps, true) ? ' checked="checked"' : '').'/> '
            .'<label for="study_period'.$p.'" style="text-align:center;margin:0px 5px 0px 0px"></label></div><div style="display:table-cell;white-space:nowrap"><span class="01">'.$p.'</span></div></label></div></div>';
    }
    $hid = fn($n, $v) => '<input name="'.$n.'" type="hidden" id="'.$n.'" value="'.h((string) $v).'" />';
    return '<script>function submited(){var f=document.assignform,n=0,pc=0;for(var i=0;i<f.elements.length;i++){var e=f.elements[i];if(e.type=="radio"&&e.checked)n++;if(e.type=="checkbox"&&e.checked)pc++;}'
        .'if(n<=0){AlertBox.alert("<br>โปรดเลือกสถานะการเรียนการสอนประจำวัน","");}else if(document.getElementById("have_teach").checked==true&&pc<=0){AlertBox.alert("<br>โปรดเลือกคาบสอน","");}'
        .'else if(document.getElementById("have_teach").checked==true&&(f.hour_time.value<=0||f.hour_time.value=="")){AlertBox.alert("<br>โปรดระบุจำนวนคาบเรียนต่อวัน","hour_time");}'
        .'else if(f.hour_time.value!=""&&isNaN(f.hour_time.value)==true){AlertBox.alert("<br>โปรดระบุจำนวนคาบเรียนต่อวันเป็นตัวเลขเท่านั้น","hour_time");f.hour_time.value="";}'
        .'else if(document.getElementById("have_teach").checked==true&&f.hour_time.value>3){AlertBox.alert("<br>โปรดระบุจำนวนคาบเรียนต่อวันเป็นจำนวนไม่เกิน 3 คาบ","hour_time");f.hour_time.value="";}else{f.submit();}}'
        .'function ShowHidden(t){document.getElementById("hourarea").style.display=(t==1?"":"none");}'
        .'function CheckPeriod(){var f=document.assignform,pc=0;for(var i=0;i<f.elements.length;i++){if(f.elements[i].type=="checkbox"&&f.elements[i].checked)pc++;}f.hour_time.value=pc;}</script>'
        .'<form id="assignform" name="assignform" method="post" action="?module=task&option=time_attendance_byroom&func=SaveSubjectAttendHour">'
        .'<div style="display:table-caption;width:px;margin-top:-10px"><div style="display:table-row"><div class="titleonly" style="width:385px"><span style="float:left;white-space:nowrap"><span id="Listtitle"></span>'
        .'<h1 style="float:left;font-size:20px;margin:0px;margin-top:3px">การเรียนการสอน วัน'.TH_DAYS[(int) date('w', strtotime($dt))].', '.th_date($dt).'</h1></span></div></div>'
        .'<div style="display:table-row"><div class="pagecont" style="width:385px"><div style="margin:20px 0px;text-align:left;margin-left:15px">'
        .'<span style="float:left;width:180px"><label><input type="radio" id="have_teach" name="Teach" class="miniregular-radio" value="1"'.($teach ? ' checked="checked"' : '').' onclick="ShowHidden(this.value)"/><label for="have_teach" style="margin:0px"></label>&nbsp;&nbsp;มีการเรียนการสอน</label></span>'
        .'<span style="float:left"><label><input type="radio" id="have_noteach" name="Teach" class="miniregular-radio" value="0"'.(!$teach ? ' checked="checked"' : '').' onClick="ShowHidden(this.value)"/><label for="have_noteach" style="margin:0px"></label>&nbsp;&nbsp;ไม่มีการเรียนการสอน</label></span></div>'
        .'<div id="hourarea" style="margin:20px 0px;text-align:center;margin-left:15px'.($teach ? '' : ';display:none').'"><div style="display:table-row"><div class="field_name_red" style="display:table-cell;text-align:left;padding-top:25px;color:#000;white-space:nowrap;padding-right:10px">'
        .'จำนวน&nbsp;&nbsp;&nbsp;<input name="hour_time" type="text" id="hour_time" class="general radius redborder borderleftthick_red" style="width:50px" maxlength="1" value="'.count($ps).'">&nbsp;&nbsp;คาบ</div></div>'
        .'<div style="display:table-row"><div class="field_name_red" style="text-align:left;padding-top:10px;color:#000;white-space:nowrap;padding-right:10px">คาบที่สอน&nbsp;&nbsp;</div></div><div style="display:table-row">'.$chk.'</div></div></div></div>'
        .$hid('teacher_id', (int) $c['teacher_id']).$hid('hour_order', (int) ($_GET['Order'] ?? 0)).$hid('hour_date', $dt).$hid('subject_no', (int) $c['id']).$hid('room_no', $room).$hid('elective_status', 0).$hid('cur_hour_time', count($ps))
        .'<div style="display:table-row"><div class="pagenav" style="width:385px;padding:10px 6px"><div style="float:right;margin-top:5px">'
        .'<span style="float:left;width:70px"><a href="javascript:onclick=submited()" id="Savebtns"><img src="../icon_tools/vec_add_white.png" border="0" height="18" style="margin-top:-5px"/> บันทึก</a></span>'
        .'<span style="margin-left:3px;float:left;width:65px"><a href="javascript:onclick=document.forms.assignform.reset();" id="Clearbtns"><img src="../icon_tools/vec_x_white.png" border="0" height="14" style="margin-top:-5px"/> เคลียร์</a></span></div></div></div></div></form>';
}

/** บันทึกการเรียนการสอนประจำวัน */
function act_task_time_attendance_byroom_SaveSubjectAttendHour(): void
{
    $_GET['SubjectNum'] = (int) ($_POST['subject_no'] ?? 0);
    $c = att_course();
    $dt = (string) ($_POST['hour_date'] ?? '');
    $room = (int) ($_POST['room_no'] ?? 0);
    if (!$c || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dt) || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        redirect('?module=task&option=time_attendance_byroom');
    }
    att_ensure();
    $cid = (int) $c['id'];
    $rooms = course_rooms([$c])[$cid] ?? [];
    if (isset($rooms[$room]) && $dt <= date('Y-m-d') && (int) date('N', strtotime($dt)) <= 5) {
        if ((string) ($_POST['Teach'] ?? '') === '1') {
            $ps = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['period'] ?? [])), fn($p) => $p >= 1 && $p <= 8)));
            sort($ps);
            $ps = array_slice($ps, 0, 3);
            if ($ps) {
                md_set('att_hour', $cid, $room, $dt, json_encode(['t' => 1, 'p' => $ps]));
                q('DELETE FROM {attendance} WHERE `course_id`=? AND `room`=? AND `date`=? AND `period` NOT IN ('.implode(',', $ps).')', [$cid, $room, $dt]);
                att_fill($cid, $room, $dt); // ค่าเริ่มต้น = มาเรียนทุกคน แล้วครูแก้เฉพาะคนที่ขาด/ลา
            }
        } elseif ((string) ($_POST['Teach'] ?? '') === '0') {
            md_set('att_hour', $cid, $room, $dt, json_encode(['t' => 0]));
            q('DELETE FROM {attendance} WHERE `course_id`=? AND `room`=? AND `date`=?', [$cid, $room, $dt]);
        }
    }
    redirect('?module=task&option=time_attendance_byroom&func=Attendance&TeacherId='.(int) $c['teacher_id'].'&SubjectId='.rawurlencode($c['course_code']).'&SubjectNum='.$cid
        .'&AttendType=subject&Elective=0&RoomNum='.$room.'&Page='.att_page_of(att_week1(), $dt).'&msg=hour');
}

/** หน้าต่าง facebox ของระบบ (mis/edumain/facebox.php) */
function run_facebox(): void
{
    if (!me() || is_student()) {
        http_response_code(403);
        exit;
    }
    $fn = 'fb_'.preg_replace('/[^A-Za-z_]/', '', (string) ($_GET['module'] ?? '')).'_'.preg_replace('/[^A-Za-z0-9_]/', '', (string) ($_GET['option'] ?? '')).'_'.preg_replace('/[^A-Za-z0-9_]/', '', (string) ($_GET['func'] ?? ''));
    mis_headers();
    echo function_exists($fn) ? $fn() : '<div style="padding:20px">ไม่พบหน้าที่ต้องการ</div>';
}

/* ================================================================ กิจกรรมพัฒนาผู้เรียน (ลงทะเบียนรายห้อง / ครูประจำชั้นบันทึกผล) */

/** ห้องที่เป็นครูประจำชั้น (0 = ไม่ได้เป็น) */
function my_advisor_room(): int
{
    $p = me()['personnel'] ?? null;
    return $p ? (int) $p['room'] : 0;
}

/** ลำดับกิจกรรมพัฒนาผู้เรียน: แนะแนว, ลูกเสือ-เนตรนารี, ชุมนุม, กิจกรรมเพื่อสังคมและสาธารณประโยชน์ */
function act_rank(string $name): int
{
    foreach ([1 => '/แนะแนว/u', 2 => '/ลูกเสือ|เนตรนารี|ยุวกาชาด|ผู้บำเพ็ญ/u', 3 => '/ชุมนุม/u', 4 => '/สังคม|สาธารณ/u'] as $k => $re) {
        if (preg_match($re, $name)) {
            return $k;
        }
    }
    return 5;
}

/**
 * เรียงเฉพาะแถวกิจกรรมพัฒนาผู้เรียนตามลำดับกิจกรรม (แถวรายวิชาอื่นอยู่ตำแหน่งเดิม)
 * $get: แถว -> ['type'|'ctype', 'course_name', 'course_code']
 */
function act_sort(array $rows, ?callable $get = null): array
{
    $get ??= fn($r) => $r;
    $isAct = fn($r) => (int) (($get($r)['ctype'] ?? null) ?? ($get($r)['type'] ?? 0)) === 9;
    $pos = [];
    $acts = [];
    foreach (array_values($rows) as $i => $r) {
        if ($isAct($r)) {
            $pos[] = $i;
            $acts[] = $r;
        }
    }
    if (count($acts) < 2) {
        return array_values($rows);
    }
    $grp = fn($r) => (string) ($get($r)['year'] ?? '').'|'.(string) ($get($r)['term'] ?? '');
    usort($acts, fn($a, $b) => [$grp($a), act_rank((string) $get($a)['course_name']), (string) $get($a)['course_code']] <=> [$grp($b), act_rank((string) $get($b)['course_name']), (string) $get($b)['course_code']]);
    $out = array_values($rows);
    foreach ($pos as $k => $i) {
        $out[$i] = $acts[$k];
    }
    return $out;
}

/** ครูประจำชั้นของห้องนี้ ที่บันทึกผลกิจกรรมพัฒนาผู้เรียนของห้องได้ */
function act_advisor_of(array $c, int $room): bool
{
    return (int) $c['type'] === 9 && $room > 0 && $room === my_advisor_room();
}

/** ครูประจำชั้นบันทึกคะแนนรายวิชา (ไม่ใช่กิจกรรม) ของนักเรียนห้องที่ประจำชั้นได้ทุกวิชา (เฉพาะนักเรียนห้องนั้น) */
function advisor_subject_of(array $c, int $room): bool
{
    return (int) $c['type'] !== 9 && $room > 0 && $room === my_advisor_room()
        && q1('SELECT `id` FROM {grade} WHERE `course_id`=? AND `room`=? LIMIT 1', [(int) $c['id'], $room]) !== null;
}

/** ห้องที่ต้องจำกัดเมื่อเข้าบันทึกคะแนนในฐานะครูประจำชั้น (0 = ไม่จำกัด: ครูประจำวิชา/ผู้ดูแล) */
function advisor_room_lock(array $c): int
{
    $room = (int) ($_GET['RoomNum'] ?? 0);
    return !is_manager() && (int) $c['teacher_id'] !== (int) me()['id'] && advisor_subject_of($c, $room) ? $room : 0;
}

/** รายวิชา (ไม่ใช่กิจกรรม) ที่นักเรียนห้องที่เป็นครูประจำชั้นลงทะเบียน (ภาคเรียนที่เลือกดู) */
function advisor_subjects(): array
{
    $room = my_advisor_room();
    if (!$room) {
        return [];
    }
    [$y, $t] = term();
    return q('SELECT C.*, U.`name` teacher, COUNT(G.`id`) n, SUM(G.`grade` IS NOT NULL AND G.`grade`<>\'\') d FROM {course} C JOIN {grade} G ON G.`course_id`=C.`id` AND G.`room`=? LEFT JOIN {user} U ON U.`id`=C.`teacher_id`'
        .' WHERE C.`type`<>9 AND C.`year`=? AND C.`term`=? GROUP BY C.`id` ORDER BY C.`type`, C.`course_code`', [$room, $y, $t]);
}

/** กิจกรรมพัฒนาผู้เรียนที่ลงทะเบียนให้ห้องที่เป็นครูประจำชั้น (ภาคเรียนที่เลือกดู) */
function advisor_activities(): array
{
    $room = my_advisor_room();
    if (!$room) {
        return [];
    }
    [$y, $t] = term();
    return q('SELECT C.*, COUNT(G.`id`) n, SUM(G.`grade` IS NOT NULL AND G.`grade`<>\'\') d FROM {course} C JOIN {grade} G ON G.`course_id`=C.`id` AND G.`room`=?'
        .' WHERE C.`type`=9 AND C.`year`=? AND C.`term`=? GROUP BY C.`id` ORDER BY C.`course_code`', [$room, $y, $t]);
}

/** ชั่วโมงที่เข้าร่วมกิจกรรม [grade_id => ชม.] */
function act_hours(array $gids): array
{
    $o = [];
    foreach ($gids ? md_rows('act_hr', $gids) : [] as $r) {
        $o[(int) $r['r1']] = (string) $r['value'];
    }
    return $o;
}

/** ผลการประเมินกิจกรรม: เข้าร่วม 80% ขึ้นไป และผ่านการปฏิบัติกิจกรรม = ผ */
function act_result(?string $hr, int $full, bool $fail): string
{
    if ($hr === null || $hr === '') {
        return '';
    }
    return !$fail && (float) $hr * 100 >= $full * 80 ? 'ผ' : 'มผ';
}

/**
 * เติมผลกิจกรรมที่ว่าง จากชั่วโมงที่บันทึกไว้ (act_hr) — ไม่ทับผลที่มีอยู่แล้ว
 * ใช้กู้ผลกิจกรรมที่ถูกหน้าบันทึกคะแนนล้างไป คืนจำนวนรายการที่เติม
 */
function act_refill(?array $courseIds = null): int
{
    $n = 0;
    $cs = q('SELECT `id`, `period` FROM {course} WHERE `type`=9'.($courseIds !== null ? ($courseIds ? ' AND `id` IN ('.implode(',', array_map('intval', $courseIds)).')' : ' AND 0') : ''));
    foreach ($cs as $c) {
        $gs = q('SELECT `id` FROM {grade} WHERE `course_id`=? AND (`grade` IS NULL OR `grade`=\'\')', [(int) $c['id']]);
        $gids = array_map(fn($g) => (int) $g['id'], $gs);
        if (!$gids) {
            continue;
        }
        $hr = act_hours($gids);
        $fails = [];
        foreach (md_rows('act_fail', $gids) as $r) {
            $fails[(int) $r['r1']] = true;
        }
        foreach ($gids as $gid) {
            $res = isset($hr[$gid]) ? act_result($hr[$gid], (int) $c['period'], isset($fails[$gid])) : '';
            if ($res !== '') {
                q('UPDATE {grade} SET `grade`=? WHERE `id`=?', [$res, $gid]);
                $n++;
            }
        }
    }
    return $n;
}

/* ---------------------------------------------------------------- รายการกิจกรรมพัฒนาผู้เรียน (หลักสูตร) = md dev_act */

const ACT_TYPES = ['ลูกเสือ' => 'กิจกรรมลูกเสือ-เนตรนารี', 'แนะแนว' => 'กิจกรรมแนะแนว', 'ชุมนุม' => 'กิจกรรมชุมนุม', 'สังคม' => 'กิจกรรมเพื่อสังคมและสาธารณประโยชน์', 'นักเรียน' => 'กิจกรรมนักเรียน'];
const ACT_PLANS = ['รายภาค' => 'รายภาค', 'รายปี' => 'รายปี'];
const ACT_REQS = ['บังคับ' => 'บังคับ', 'เลือกเสรี' => 'เลือกเสรี'];
const ACT_TERMS = ['1' => '1', '2' => '2', '1-2' => '1-2'];

/** ระดับชั้นสำหรับเลือก [id => ม.1] */
function act_class_options(): array
{
    $o = [];
    foreach (cats('class') as $id => $n) {
        $o[$id] = class_short($id);
    }
    return $o;
}

/** ระดับชั้นของกิจกรรม (เลือกได้หลายระดับ; ว่าง = ทุกระดับชั้น) */
function act_classes(array $d): array
{
    return array_map('intval', md_list($d['class'] ?? ''));
}

/** ข้อความระดับชั้นของกิจกรรม เช่น ม.1, ม.2 */
function act_class_label(array $d): string
{
    return implode(', ', array_map('class_short', act_classes($d)));
}

/** รายการกิจกรรมพัฒนาผู้เรียนทั้งหมด [id => data] เรียงตามประเภท/ระดับชั้น/ภาคเรียน/รหัส */
function act_catalog(): array
{
    act_migrate();
    $order = array_flip(array_keys(ACT_TYPES));
    $cls = array_flip(array_map('strval', array_keys(cats('class'))));
    $o = [];
    foreach (md_rows('dev_act') as $r) {
        $d = json_decode((string) $r['value'], true) ?: [];
        if (($d['name'] ?? '') !== '') {
            $o[(string) $r['r1']] = $d;
        }
    }
    $c1 = fn($d) => $cls[(string) (act_classes($d)[0] ?? '')] ?? 99;
    uasort($o, fn($a, $b) => [$order[$a['type'] ?? ''] ?? 99, $c1($a), (string) ($a['term'] ?? ''), (string) ($a['code'] ?? '')]
        <=> [$order[$b['type'] ?? ''] ?? 99, $c1($b), (string) ($b['term'] ?? ''), (string) ($b['code'] ?? '')]);
    return $o;
}

/** ข้อมูลมาตรฐาน: รายการกิจกรรมพัฒนาผู้เรียนที่โรงเรียนกำหนด (ม.1–ม.6) */
function act_seed(): array
{
    $cid = array_flip(act_class_options());
    $o = [];
    $add = function ($code, $name, $type, $req, $cls, $term) use (&$o, $cid) {
        if (isset($cid[$cls])) {
            $o[] = ['code' => $code, 'name' => $name, 'type' => $type, 'plan' => 'รายภาค', 'req' => $req, 'class' => (string) $cid[$cls], 'term' => (string) $term, 'hours' => $type === 'สังคม' ? '10' : '20', 'teacher' => ''];
        }
    };
    $S1 = 'กิจกรรมเพื่อสังคมและสาธารณประโยชน์';
    $S2 = 'กิจกรรมเพื่อสังคม และสาธารณะประโยชน์';
    $S3 = 'กิจกรรมเพื่อสังคมและสาธารณะประโยชน์';
    foreach ([
        // ลูกเสือ-เนตรนารี ม.1–ม.3
        ['ก21901', 'ลูกเสือ-เนตรนารี', 'ลูกเสือ', 'บังคับ', 'ม.1', 1], ['ก21906', 'ลูกเสือ-เนตรนารี', 'ลูกเสือ', 'บังคับ', 'ม.1', 2],
        ['ก22901', 'ลูกเสือ-เนตรนารี', 'ลูกเสือ', 'บังคับ', 'ม.2', 1], ['ก22905', 'ลูกเสือ-เนตรนารี', 'ลูกเสือ', 'บังคับ', 'ม.2', 2],
        ['ก23901', 'ลูกเสือ-เนตรนารี', 'ลูกเสือ', 'บังคับ', 'ม.3', 1], ['ก23905', 'ลูกเสือ-เนตรนารี', 'ลูกเสือ', 'บังคับ', 'ม.3', 2],
        // แนะแนว
        ['ก21902', 'แนะแนว 1', 'แนะแนว', 'บังคับ', 'ม.1', 1], ['ก21905', 'แนะแนว 1', 'แนะแนว', 'บังคับ', 'ม.1', 2],
        ['ก22902', 'แนะแนว 2', 'แนะแนว', 'บังคับ', 'ม.2', 1], ['ก22906', 'แนะแนว 2', 'แนะแนว', 'บังคับ', 'ม.2', 2],
        ['ก23902', 'แนะแนว 3', 'แนะแนว', 'บังคับ', 'ม.3', 1], ['ก23906', 'แนะแนว 3', 'แนะแนว', 'บังคับ', 'ม.3', 2],
        ['ก31901', 'แนะแนว 4', 'แนะแนว', 'บังคับ', 'ม.4', 1], ['ก31904', 'แนะแนว', 'แนะแนว', 'บังคับ', 'ม.4', 2],
        ['ก32901', 'แนะแนว', 'แนะแนว', 'บังคับ', 'ม.5', 1], ['ก32904', 'แนะแนว', 'แนะแนว', 'บังคับ', 'ม.5', 2],
        ['ก33901', 'แนะแนว', 'แนะแนว', 'บังคับ', 'ม.6', 1], ['ก33904', 'แนะแนว', 'แนะแนว', 'บังคับ', 'ม.6', 2],
        // ชุมนุม
        ['ก21903', 'ชุมนุม 1', 'ชุมนุม', 'บังคับ', 'ม.1', 1], ['ก21907', 'ชุมนุม 1', 'ชุมนุม', 'บังคับ', 'ม.1', 2],
        ['ก22903', 'ชุมนุม 2', 'ชุมนุม', 'บังคับ', 'ม.2', 1], ['ก22907', 'ชุมนุม 2', 'ชุมนุม', 'บังคับ', 'ม.2', 2],
        ['ก23903', 'ชุมนุม 3', 'ชุมนุม', 'บังคับ', 'ม.3', 1], ['ก23907', 'ชุมนุม 3', 'ชุมนุม', 'บังคับ', 'ม.3', 2],
        ['ก31902', 'ชุมนุม', 'ชุมนุม', 'บังคับ', 'ม.4', 1], ['ก31905', 'ชุมนุม', 'ชุมนุม', 'บังคับ', 'ม.4', 2],
        ['ก32902', 'ชุมนุม', 'ชุมนุม', 'บังคับ', 'ม.5', 1], ['ก32905', 'ชุมนุม', 'ชุมนุม', 'บังคับ', 'ม.5', 2],
        ['ก33902', 'ชุมนุม', 'ชุมนุม', 'บังคับ', 'ม.6', 1], ['ก33905', 'ชุมนุม', 'ชุมนุม', 'เลือกเสรี', 'ม.6', 2],
        // กิจกรรมเพื่อสังคมและสาธารณประโยชน์ (ชื่อตามที่โรงเรียนกำหนด)
        ['ก21904', $S1, 'สังคม', 'บังคับ', 'ม.1', 1], ['ก21908', $S1, 'สังคม', 'บังคับ', 'ม.1', 2],
        ['ก22904', $S1, 'สังคม', 'บังคับ', 'ม.2', 1], ['ก22908', $S1, 'สังคม', 'บังคับ', 'ม.2', 2],
        ['ก23904', $S1, 'สังคม', 'บังคับ', 'ม.3', 1], ['ก23908', $S1, 'สังคม', 'บังคับ', 'ม.3', 2],
        ['ก31903', $S2, 'สังคม', 'บังคับ', 'ม.4', 1], ['ก31906', $S2, 'สังคม', 'บังคับ', 'ม.4', 2],
        ['ก32903', $S2, 'สังคม', 'บังคับ', 'ม.5', 1], ['ก32906', $S3, 'สังคม', 'บังคับ', 'ม.5', 2],
        ['ก33903', $S1, 'สังคม', 'บังคับ', 'ม.6', 1], ['ก33906', $S3, 'สังคม', 'บังคับ', 'ม.6', 2],
    ] as $r) {
        $add(...$r);
    }
    return $o;
}

/**
 * ครั้งเดียว: ลบรายการกิจกรรมพัฒนาผู้เรียนเดิมทั้งหมด แล้วลงรายการตามที่โรงเรียนกำหนด (act_seed)
 * สำรองรายการเดิมไว้ที่ md cfg/dev_act_bak_2611
 */
function act_migrate(): void
{
    static $done = false;
    if ($done || md_get('cfg', 'dev_act_ver') === '2611') {
        $done = true;
        return;
    }
    $done = true;
    $seed = act_seed();
    if (!$seed) {
        return; // ยังไม่มีระดับชั้น ม.1–ม.6 ในระบบ
    }
    $old = array_map(fn($r) => [$r['r1'], $r['r2'], $r['value']], md_rows('dev_act'));
    md_set('cfg', 'dev_act_bak_2611', '', '', json_encode($old, JSON_UNESCAPED_UNICODE));
    q('DELETE FROM {mis_data} WHERE `kind`=?', ['dev_act']);
    $base = (int) round(microtime(true) * 1000);
    foreach ($seed as $i => $d) {
        md_set('dev_act', (string) ($base + $i), '', '', json_encode($d, JSON_UNESCAPED_UNICODE));
    }
    md_set('cfg', 'dev_act_ver', '', '', '2611');
    if (function_exists('auto_enroll_dirty')) {
        auto_enroll_dirty();
    }
}

/** หน้าแอดมิน: รายการกิจกรรมพัฒนาผู้เรียน (ข้อมูลเดียวกับหน้าวิชาการ และใช้ลงทะเบียนรายห้อง) */
function adm_dev_act(bool $post)
{
    act_migrate();
    $r = cat_md('dev_act', 'dev_act', 'กิจกรรมพัฒนาผู้เรียน', [
        'code' => f_text('รหัสกิจกรรม', true), 'name' => f_text('ชื่อกิจกรรม', true), 'type' => f_sel('ประเภท', ACT_TYPES), 'plan' => f_sel('หลักสูตร', ACT_PLANS),
        'req' => f_sel('บังคับ/เลือก', ACT_REQS), 'class' => ['ระดับชั้น (เลือกได้หลายระดับ)', 'checks', 'act_class_options', true], 'term' => f_sel('ภาคเรียน', ACT_TERMS), 'hours' => f_num('ชั่วโมง', false),
        'teacher' => f_sel('ครูผู้รับผิดชอบ', 'personnel_options', false),
    ], ['code' => 'รหัสกิจกรรม', 'name' => 'ชื่อกิจกรรม', 'type' => 'ประเภท', 'plan' => 'หลักสูตร', 'req' => 'บังคับ/เลือก', 'class' => 'ระดับชั้น', 'term' => 'ภาคเรียน', 'hours' => 'ชั่วโมง'], $post, act_seed());
    act_sync_courses(); // ครูผู้รับผิดชอบ/ชั่วโมงที่แก้ไข ไปยังกิจกรรมของภาคเรียนทันที
    [$wy, $wt] = term();
    $warn = act_zero_warn((int) $wy, (int) $wt);
    $link = $warn.'<div style="width:983px;margin:0 auto 8px;text-align:right;font-size:13px"><a href="'.h(a_url('csv_import').'#dev_act').'"><i class="fa fa-file-excel-o"></i> นำเข้า / ดาวน์โหลดรายการกิจกรรมเป็นไฟล์ CSV</a></div>';
    if (is_string($r)) {
        $r = $link.$r;
    }
    if (is_array($r) && isset($r[1]) && is_string($r[1])) {
        $r[1] = $warn.'<div style="width:983px;margin:0 auto 8px;text-align:right;font-size:13px"><a href="'.h(a_url('csv_import').'#dev_act').'"><i class="fa fa-file-excel-o"></i> นำเข้า / ดาวน์โหลดรายการกิจกรรมเป็นไฟล์ CSV</a></div>'.$r[1];
    }
    return $r;
}

/** หน้าวิชาการ (ครู): รายการกิจกรรมพัฒนาผู้เรียน */
function rows_academic_activity()
{
    $o = '';
    $i = 0;
    foreach (act_catalog() as $id => $d) {
        $o .= '<tr onclick="SelecteachRow(event,$(this))"><td>'.++$i.'<a name="'.h($id).'"></a></td><td>'.h($d['code'] ?? '').'</td><td>'.h($d['name']).'</td><td>'.h(ACT_TYPES[$d['type'] ?? ''] ?? ($d['type'] ?? '')).'</td>'
            .'<td>'.h($d['plan'] ?? '').'</td><td>'.h($d['req'] ?? '').'</td><td>'.h(act_class_label($d)).'</td><td>'.h($d['term'] ?? '').'</td></tr>';
    }
    return ['TBODY0' => $o];
}

/** ฝ่ายวิชาการ: ลงทะเบียนกิจกรรมพัฒนาผู้เรียน (จากรายการกิจกรรมพัฒนาผู้เรียน) ให้นักเรียนทั้งห้อง */
/* ---------------------------------------------------------------- ลงทะเบียนอัตโนมัติ (ปีการศึกษาปัจจุบัน) */

/** ให้ระบบลงทะเบียนอัตโนมัติรอบถัดไปทำงานทันที (หลังผู้ดูแลบันทึกข้อมูล/นำเข้าไฟล์) */
function auto_enroll_dirty(): void
{
    md_set('auto_enroll', 'stamp', '', '', null);
}

/** ผู้ดูแลจัดการลงทะเบียนรายวิชานี้เอง: ปิดการลงทะเบียนอัตโนมัติ (ไม่มีนักเรียนเหลือ = ปิดทั้งรายวิชา) */
function auto_enroll_manual(int $cid): void
{
    md_set('enroll_auto', $cid, '', '', null);
    if (!q1('SELECT 1 x FROM {grade} WHERE `course_id`=? LIMIT 1', [$cid])) {
        md_set('enroll_manual', $cid, '', '', '1');
    }
}

/** นักเรียนที่ผู้ดูแลถอนออกจากรายวิชา (ระบบจะไม่ลงทะเบียนให้ซ้ำ) */
function auto_enroll_out(int $cid, int $sid, bool $out = true): void
{
    md_set('enroll_out', $cid, $sid, '', $out ? '1' : null);
}

/**
 * ลงทะเบียนอัตโนมัติเฉพาะปีการศึกษาปัจจุบัน (ภาคเรียน 1 และ 2) — ปีถัดไปที่เตรียมรายวิชาไว้จะลงให้เมื่อกำหนดเป็นปีปัจจุบัน
 * - กิจกรรมพัฒนาผู้เรียน: สร้างรายวิชาตามรายการกิจกรรม (ระดับชั้น/ภาคเรียนที่กำหนด) ให้อัตโนมัติ
 * - รายวิชา/กิจกรรมที่ยังไม่มีนักเรียน: ลงทะเบียนนักเรียนทุกคนในระดับชั้นของรายวิชา
 *   และรายวิชาที่ระบบลงให้แล้ว จะเพิ่มนักเรียนใหม่ของระดับชั้นนั้นให้ด้วย
 * - รายวิชาที่ลงทะเบียนเอง/นำเข้าไว้แล้ว (บางห้อง/บางคน) ไม่แตะต้อง
 */
function auto_enroll(bool $force = false): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if (term()[0] < cur_term()[0]) {
        auto_enroll_past(term()[0], $force);
    }
    if (md_get('auto_enroll', 'v') !== '2') {
        // ครั้งเดียว: ผลการเรียนปีที่ผ่านมาที่บันทึกเป็นห้องปัจจุบัน ปรับให้ตรงประวัติห้องเรียน
        sync_hist_grade_rooms();
        md_set('auto_enroll', 'v', '', '', '2');
    }
    $stamp = (int) md_get('auto_enroll', 'stamp');
    if (!$force && $stamp > time() - 600) {
        return;
    }
    md_set('auto_enroll', 'stamp', '', '', (string) time());
    // เฉพาะปีการศึกษาปัจจุบัน: เปิดดูปีถัดไปล่วงหน้าต้องไม่ลงทะเบียน (นักเรียนยังไม่เลื่อนชั้น จะได้รายวิชาผิดรุ่น)
    $years = [cur_term()[0]];
    act_merge_dups();
    act_recode();
    act_sync_courses();
    // นักเรียนที่เลื่อนชั้นแล้วแต่ยังไม่ได้เปลี่ยนปีการศึกษาปัจจุบัน: ชั้นใหม่เป็นของปีหน้า ไม่ลงทะเบียนในปีนี้
    $up = [];
    foreach (md_rows('promote', null, (string) cur_term()[0]) as $r) {
        $d = json_decode((string) $r['value'], true) ?: [];
        if (($d['type'] ?? '') === 'promote') {
            $up[(int) $r['r1']] = (int) ($d['to'] ?? 0);
        }
    }
    // นักเรียนที่ศึกษาอยู่ แยกตามระดับชั้น
    $byClass = [];
    $byRoom = [];
    foreach (q('SELECT S.`id`, S.`class`, S.`room`, S.`number` FROM {student} S JOIN {user} U ON U.`id`=S.`id` WHERE U.`active`=1 AND S.`class`>0 AND S.`room`>0') as $s) {
        if (isset($up[(int) $s['id']]) && $up[(int) $s['id']] === (int) $s['room']) {
            continue;
        }
        $byClass[(int) $s['class']][] = $s;
        $byRoom[(int) $s['room']][] = $s;
    }
    if (!$byClass) {
        return;
    }
    $manual = array_flip(array_map('intval', array_column(md_rows('enroll_manual'), 'r1')));
    $auto = array_flip(array_map('intval', array_column(md_rows('enroll_auto'), 'r1')));
    $out = [];
    foreach (md_rows('enroll_out') as $r) {
        $out[(int) $r['r1']][(int) $r['r2']] = true;
    }
    $cat = act_catalog();
    foreach ($years as $y) {
        foreach ([1, 2] as $t) {
            // 1) กิจกรรมพัฒนาผู้เรียนจากรายการกิจกรรม
            $acts = q('SELECT `id`, `course_code`, `course_name`, `class` FROM {course} WHERE `type`=9 AND `year`=? AND `term`=?', [$y, $t]);
            foreach ($cat as $d) {
                if (!in_array((string) ($d['term'] ?? ''), ['', '1-2', (string) $t], true) || trim((string) ($d['name'] ?? '')) === '') {
                    continue;
                }
                foreach (act_classes($d) ?: array_keys($byClass) as $cl) {
                    if (empty($byClass[$cl])) {
                        continue;
                    }
                    $code = (string) ($d['code'] ?? '');
                    $hit = null;
                    foreach ($acts as $c) {
                        if ((int) $c['class'] === (int) $cl && $code !== '' && (string) $c['course_code'] === $code) {
                            $hit = $c;
                            break;
                        }
                    }
                    if (!$hit) {
                        foreach ($acts as $c) {
                            if ((int) $c['class'] === (int) $cl && (string) $c['course_code'] === '' && trim((string) $c['course_name']) === trim((string) $d['name'])) {
                                $hit = $c;
                                if ($code !== '') {
                                    q('UPDATE {course} SET `course_code`=? WHERE `id`=?', [mb_substr($code, 0, 20), (int) $c['id']]);
                                }
                                break;
                            }
                        }
                    }
                    if (!$hit) {
                        q('INSERT INTO {course} (`course_name`,`course_code`,`teacher_id`,`class`,`period`,`credit`,`type`,`year`,`term`) VALUES (?,?,?,?,?,0,9,?,?)',
                            [mb_substr((string) $d['name'], 0, 150), mb_substr($code, 0, 20), (int) ($d['teacher'] ?? 0), (int) $cl, max(0, (int) ($d['hours'] ?? 0)), $y, $t]);
                        $acts[] = ['id' => 0, 'course_code' => $code, 'course_name' => (string) $d['name'], 'class' => (int) $cl];
                    }
                }
            }
            // 2) ลงทะเบียนนักเรียนทั้งระดับชั้น
            $courses = q('SELECT `id`, `class` FROM {course} WHERE `year`=? AND `term`=? AND `class`>0', [$y, $t]);
            if (!$courses) {
                continue;
            }
            $ids = array_map(fn($c) => (int) $c['id'], $courses);
            $have = [];
            foreach (q('SELECT `course_id`, `student_id` FROM {grade} WHERE `course_id` IN ('.implode(',', $ids).')') as $g) {
                $have[(int) $g['course_id']][(int) $g['student_id']] = true;
            }
            $vals = [];
            foreach ($courses as $c) {
                $cid = (int) $c['id'];
                if (isset($manual[$cid]) || empty($byClass[(int) $c['class']]) || (!isset($auto[$cid]) && !empty($have[$cid]))) {
                    continue;
                }
                foreach ($byClass[(int) $c['class']] as $s) {
                    if (!isset($have[$cid][(int) $s['id']]) && !isset($out[$cid][(int) $s['id']])) {
                        $vals[] = [(int) $s['id'], $cid, $s['number'], (int) $s['room']];
                    }
                }
                if (!isset($auto[$cid])) {
                    md_set('enroll_auto', $cid, '', '', '1');
                    $auto[$cid] = true;
                }
            }
            foreach (array_chunk($vals, 300) as $chunk) {
                q('INSERT INTO {grade} (`student_id`,`course_id`,`number`,`room`,`type`) VALUES '.implode(',', array_fill(0, count($chunk), '(?,?,?,?,1)')), array_merge(...$chunk));
            }
            // 3) ลงทะเบียนตามห้องเรียน: รายวิชาที่ห้องนั้นลงทะเบียนไว้แล้ว หรืออยู่ในตารางเรียนของห้อง
            //    นักเรียนทุกคนในห้องได้รายวิชานั้นอัตโนมัติ (รวมนักเรียนที่ย้ายเข้า/เพิ่มใหม่) — ยกเว้นคนที่ถอนออก
            auto_enroll_rooms($y, $t, $byRoom, $manual, $out);
        }
    }
}

/** ลงทะเบียนรายวิชาตามห้องเรียนของภาคเรียน (ข้อ 3 ของ auto_enroll) */
function auto_enroll_rooms(int $y, int $t, array $byRoom, array $manual, array $out): void
{
    // รายวิชา + กิจกรรมพัฒนาผู้เรียนทุกประเภท (ชุมนุมเป็นรายวิชาเดียวของระดับชั้น ส่วนการเลือกชุมนุมแยกเก็บที่ระบบลงทะเบียนชุมนุม)
    $courses = q('SELECT `id`, `course_code`, `class` FROM {course} WHERE `year`=? AND `term`=?', [$y, $t]);
    if (!$courses || !$byRoom) {
        return;
    }
    $ids = array_map(fn($c) => (int) $c['id'], $courses);
    $have = [];
    $rooms = [];
    $cls = array_column($courses, 'class', 'id');
    $rcls = [];
    foreach ($byRoom as $room => $ss) {
        $rcls[$room] = (int) ($ss[0]['class'] ?? 0);
    }
    foreach (q('SELECT `course_id`, `student_id`, `room` FROM {grade} WHERE `course_id` IN ('.implode(',', $ids).')') as $g) {
        $cid = (int) $g['course_id'];
        $have[$cid][(int) $g['student_id']] = true;
        // ห้องที่ลงทะเบียนไว้ (เฉพาะห้องของระดับชั้นเดียวกับรายวิชา — นักเรียนต่างชั้นที่ลงรายคนไม่ดึงทั้งห้อง)
        if ((int) $g['room'] > 0 && (!(int) ($cls[$cid] ?? 0) || ($rcls[(int) $g['room']] ?? 0) === (int) $cls[$cid])) {
            $rooms[$cid][(int) $g['room']] = true;
        }
    }
    // ตารางเรียนของห้อง (รายวิชาในระบบ หรือช่องที่พิมพ์รหัสวิชาเอง)
    if (function_exists('tt_all')) {
        $byCode = [];
        foreach ($courses as $c) {
            if ((string) $c['course_code'] !== '') {
                $byCode[(string) $c['course_code']][] = $c;
            }
        }
        foreach (tt_all($y.'/'.$t) as $room => $slots) {
            $rc = function_exists('tt_room_class') ? (int) tt_room_class((int) $room) : 0;
            foreach ($slots as $e) {
                if ((int) ($e['c'] ?? 0) > 0) {
                    $rooms[(int) $e['c']][(int) $room] = true;
                } elseif (!empty($e['x']['k']) && isset($byCode[(string) $e['x']['k']])) {
                    $hit = array_values(array_filter($byCode[(string) $e['x']['k']], fn($c) => (int) $c['class'] === $rc));
                    $hit = $hit ?: (count($byCode[(string) $e['x']['k']]) === 1 ? $byCode[(string) $e['x']['k']] : []);
                    foreach ($hit as $c) {
                        $rooms[(int) $c['id']][(int) $room] = true;
                    }
                }
            }
        }
    }
    $vals = [];
    foreach ($rooms as $cid => $rs) {
        if (isset($manual[$cid]) || !in_array($cid, $ids, true)) {
            continue;
        }
        foreach (array_keys($rs) as $room) {
            foreach ($byRoom[$room] ?? [] as $s) {
                $sid = (int) $s['id'];
                if (!isset($have[$cid][$sid]) && !isset($out[$cid][$sid])) {
                    $vals[] = [$sid, $cid, $s['number'], $room];
                    $have[$cid][$sid] = true;
                }
            }
        }
    }
    foreach (array_chunk($vals, 300) as $chunk) {
        q('INSERT INTO {grade} (`student_id`,`course_id`,`number`,`room`,`type`) VALUES '.implode(',', array_fill(0, count($chunk), '(?,?,?,?,1)')), array_merge(...$chunk));
    }
}

/**
 * ปีการศึกษาที่ผ่านมา: กิจกรรมพัฒนาผู้เรียนที่ยังไม่มีนักเรียนลงทะเบียน
 * ลงทะเบียนนักเรียนที่อยู่ในระดับชั้นนั้นในปีนั้น (ตามประวัติห้องเรียน) ให้ครูประจำชั้นปีนั้นบันทึก/ดูผลได้
 */
function auto_enroll_past(int $y, bool $force = false): void
{
    $stamp = (int) md_get('auto_enroll', 'y'.$y);
    if (!$force && $stamp > time() - 600) {
        return;
    }
    md_set('auto_enroll', 'y'.$y, '', '', (string) time());
    $courses = q('SELECT C.`id`, C.`class` FROM {course} C WHERE C.`type`=9 AND C.`year`=? AND C.`class`>0 AND NOT EXISTS (SELECT 1 FROM {grade} G WHERE G.`course_id`=C.`id`)', [$y]);
    if (!$courses) {
        return;
    }
    $manual = array_flip(array_map('intval', array_column(md_rows('enroll_manual'), 'r1')));
    $byClass = [];
    foreach (year_rooms($y) as $sid => $d) {
        if ((int) $d['room'] && (int) $d['class']) {
            $byClass[(int) $d['class']][] = [$sid, $d['number'] ?? null, (int) $d['room']];
        }
    }
    foreach ($courses as $c) {
        $cid = (int) $c['id'];
        if (isset($manual[$cid]) || empty($byClass[(int) $c['class']])) {
            continue;
        }
        foreach (array_chunk($byClass[(int) $c['class']], 300) as $chunk) {
            $vals = array_map(fn($s) => [$s[0], $cid, $s[1], $s[2]], $chunk);
            q('INSERT INTO {grade} (`student_id`,`course_id`,`number`,`room`,`type`) VALUES '.implode(',', array_fill(0, count($vals), '(?,?,?,?,1)')), array_merge(...$vals));
        }
    }
}

/**
 * รวมกิจกรรมซ้ำ: กิจกรรมเดิมที่ไม่มีรหัส กับกิจกรรมที่มีรหัส ชื่อ/ระดับชั้น/ปี/ภาคเรียนเดียวกัน
 * เก็บรายการเดิม (ผลประเมิน/สถานะอนุมัติเดิม) แล้วใส่รหัสให้ — รหัสต่างกันไม่รวม
 */
function act_merge_dups(): void
{
    foreach (q('SELECT B.`id` keep, C.`id` dup, C.`course_code` code FROM {course} B JOIN {course} C ON C.`type`=9 AND C.`course_code`<>\'\' AND C.`year`=B.`year` AND C.`term`=B.`term` AND C.`class`=B.`class` AND TRIM(C.`course_name`)=TRIM(B.`course_name`) AND C.`id`<>B.`id`'
        .' WHERE B.`type`=9 AND B.`course_code`=\'\' ORDER BY B.`id`, C.`id`') as $r) {
        $keep = q1('SELECT `course_code` FROM {course} WHERE `id`=?', [(int) $r['keep']]);
        if (!$keep || !q1('SELECT 1 x FROM {course} WHERE `id`=?', [(int) $r['dup']])) {
            continue;
        }
        if ((string) $keep['course_code'] !== '' && (string) $keep['course_code'] !== (string) $r['code']) {
            continue; // ได้รหัสอื่นไปแล้ว (รหัสต่างกัน ไม่รวม)
        }
        imp_merge_course((int) $r['dup'], (int) $r['keep']);
        q('UPDATE {course} SET `course_code`=? WHERE `id`=?', [(string) $r['code'], (int) $r['keep']]);
    }
}

/**
 * ปรับกิจกรรมพัฒนาผู้เรียนรหัสเดิม (เช่น dr04, drx02) ให้เป็นรหัส/ชื่อตามรายการกิจกรรมใหม่ — ปีการศึกษาปัจจุบัน/ที่เลือกดู
 * จับคู่ประเภท/ระดับชั้น/ภาคเรียน: รายการเดิม (อาจมีหลายชุดแยกห้อง) เก็บไว้พร้อมผลประเมิน/สถานะอนุมัติ แล้วเปลี่ยนรหัส/ชื่อ
 * รายการที่ระบบสร้างใหม่ซ้ำ: เอานักเรียนที่อยู่ในรายการเดิมออก (ไม่ลงทะเบียนซ้ำ) และลบทิ้งถ้าไม่เหลือนักเรียน
 * ไม่แตะ: ช่องที่รายการเดิมหลายรายการซ้อนกันในห้องเดียวกัน (เช่น ชุมนุมหลายชุมนุม) หรือรายการใหม่ที่มีผล/อนุมัติแล้ว
 * คืนบันทึกผล (แสดงที่หน้าลงทะเบียนกิจกรรม)
 */
function act_recode(bool $force = false): array
{
    if (!$force && md_get('cfg', 'act_recode_ver') === '2611b') {
        return [];
    }
    md_set('cfg', 'act_recode_ver', '', '', '2611b');
    $types = [1 => 'แนะแนว', 2 => 'ลูกเสือ', 3 => 'ชุมนุม', 4 => 'สังคม'];
    $cat = [];
    $codes = [];
    foreach (act_catalog() as $d) {
        $codes[(string) ($d['code'] ?? '')] = true;
        foreach (act_classes($d) as $cl) {
            foreach (($d['term'] ?? '') === '1-2' ? [1, 2] : [(int) ($d['term'] ?? 0)] as $t) {
                $cat[(int) $cl][$t][(string) ($d['type'] ?? '')][] = $d;
            }
        }
    }
    $log = [];
    if (!$cat) {
        return ['ยังไม่มีรายการกิจกรรมพัฒนาผู้เรียน'];
    }
    $years = array_unique([cur_term()[0], term()[0]]);
    foreach ($years as $y) {
        $all = q('SELECT `id`, `course_code`, `course_name`, `class`, `term` FROM {course} WHERE `type`=9 AND `year`=?', [$y]);
        $old = [];
        foreach ($all as $c) {
            if (!isset($codes[(string) $c['course_code']])) {
                $ty = $types[act_rank((string) $c['course_name'])] ?? '';
                $old[(int) $c['class']][(int) $c['term']][$ty][] = $c;
            }
        }
        foreach ($old as $cl => $byT) {
            foreach ($byT as $t => $byType) {
                foreach ($byType as $ty => $list) {
                    $label = class_short($cl).' ภาค '.$t.'/'.$y;
                    $names = implode(', ', array_map(fn($c) => trim($c['course_code'].' '.$c['course_name']), $list));
                    $target = $cat[$cl][$t][$ty] ?? [];
                    if ($ty === '' || count($target) !== 1) {
                        $log[] = '✗ ข้าม '.$label.': '.$names.' — ไม่พบกิจกรรมที่ตรงกันในรายการใหม่';
                        continue;
                    }
                    $d = $target[0];
                    $code = mb_substr((string) $d['code'], 0, 20);
                    // ห้องของแต่ละรายการเดิม: ซ้อนกัน = ไม่แน่ใจ
                    $rooms = [];
                    $stud = [];
                    $overlap = false;
                    foreach ($list as $c) {
                        foreach (q('SELECT `student_id`, `room` FROM {grade} WHERE `course_id`=?', [(int) $c['id']]) as $g) {
                            $stud[(int) $g['student_id']] = true;
                            $r = (int) $g['room'];
                            if (isset($rooms[$r]) && $rooms[$r] !== (int) $c['id']) {
                                $overlap = true;
                            }
                            $rooms[$r] = (int) $c['id'];
                        }
                    }
                    if ($overlap) {
                        $log[] = '✗ ข้าม '.$label.': '.$names.' — มีหลายรายการในห้องเดียวกัน (แก้รหัสเองที่หน้ารายวิชา)';
                        continue;
                    }
                    $oldIds = array_map(fn($c) => (int) $c['id'], $list);
                    foreach ($list as $c) {
                        q('UPDATE {course} SET `course_code`=?, `course_name`=? WHERE `id`=?', [$code, mb_substr((string) $d['name'], 0, 150), (int) $c['id']]);
                    }
                    $msg = '✓ '.$label.': '.$names.' → '.$code.' '.$d['name'];
                    // รายการใหม่ที่ระบบสร้างซ้ำ (รหัสใหม่ ระดับชั้นเดียวกัน)
                    foreach (q('SELECT `id` FROM {course} WHERE `type`=9 AND `year`=? AND `term`=? AND `class`=? AND `course_code`=?', [$y, $t, $cl, $code]) as $n) {
                        $nid = (int) $n['id'];
                        if (in_array($nid, $oldIds, true)) {
                            continue;
                        }
                        if (q1('SELECT 1 x FROM {mis_data} WHERE `kind` IN (\'approved\',\'ask\') AND `r1`=? LIMIT 1', [(string) $nid])) {
                            $msg .= ' (รายการใหม่ #'.$nid.' มีการยืนยัน/อนุมัติแล้ว ไม่ลบ)';
                            continue;
                        }
                        $moved = 0;
                        foreach (q('SELECT `student_id` FROM {grade} WHERE `course_id`=?', [$nid]) as $g) {
                            if (isset($stud[(int) $g['student_id']])) {
                                q('DELETE FROM {grade} WHERE `course_id`=? AND `student_id`=?', [$nid, (int) $g['student_id']]);
                                q('DELETE FROM {attendance} WHERE `course_id`=? AND `student_id`=?', [$nid, (int) $g['student_id']]);
                                auto_enroll_out($nid, (int) $g['student_id']);
                                $moved++;
                            }
                        }
                        if (!q1('SELECT 1 x FROM {grade} WHERE `course_id`=? LIMIT 1', [$nid])) {
                            q('DELETE FROM {attendance} WHERE `course_id`=?', [$nid]);
                            q('DELETE FROM {mis_data} WHERE `kind` IN (\'att_hour\',\'enroll_auto\',\'enroll_out\',\'enroll_manual\') AND `r1`=?', [(string) $nid]);
                            q('DELETE FROM {course} WHERE `id`=?', [$nid]);
                            $msg .= ' · ลบรายการซ้ำที่ระบบสร้าง';
                        } elseif ($moved) {
                            $msg .= ' · เอานักเรียนซ้ำ '.$moved.' คนออกจากรายการที่ระบบสร้าง';
                        }
                    }
                    $log[] = $msg;
                }
            }
        }
    }
    if (!$log) {
        $log[] = 'ไม่พบกิจกรรมรหัสเดิมที่ต้องปรับ — ทุกรายการใช้รหัสตามรายการกิจกรรมใหม่แล้ว';
    }
    $hist = json_decode((string) md_get('cfg', 'act_recode_log'), true);
    $hist = is_array($hist) && isset($hist[0]) ? $hist : [];
    array_unshift($hist, ['at' => date('Y-m-d H:i'), 'log' => array_slice($log, 0, 80)]);
    md_set('cfg', 'act_recode_log', '', '', json_encode(array_slice($hist, 0, 5), JSON_UNESCAPED_UNICODE));
    return $log;
}

/**
 * ส่งค่าจากรายการกิจกรรม (ครูผู้รับผิดชอบ / ชั่วโมง / ชื่อ) ไปยังกิจกรรมของภาคเรียนปัจจุบัน/ที่เลือกดู ที่รหัส+ระดับชั้น+ภาคเรียนตรงกัน
 * ค่าว่างในรายการกิจกรรมไม่ทับค่าเดิม — ชั่วโมงเปลี่ยน: คำนวณผลประเมินใหม่ (เฉพาะที่ยังไม่อนุมัติ)
 */
function act_sync_courses(): void
{
    $map = [];
    foreach (act_catalog() as $d) {
        $code = (string) ($d['code'] ?? '');
        if ($code === '') {
            continue;
        }
        foreach (act_classes($d) as $cl) {
            foreach (($d['term'] ?? '') === '1-2' || ($d['term'] ?? '') === '' ? [1, 2] : [(int) $d['term']] as $t) {
                $map[$code.'|'.$cl.'|'.$t] = $d;
            }
        }
    }
    if (!$map) {
        return;
    }
    foreach (array_unique([cur_term()[0], term()[0]]) as $y) {
        foreach (q('SELECT `id`, `course_code`, `course_name`, `teacher_id`, `period`, `class`, `term` FROM {course} WHERE `type`=9 AND `year`=?', [$y]) as $c) {
            $d = $map[$c['course_code'].'|'.(int) $c['class'].'|'.(int) $c['term']] ?? null;
            if (!$d) {
                continue;
            }
            $tid = (int) ($d['teacher'] ?? 0) ?: (int) $c['teacher_id'];
            $hrs = (int) ($d['hours'] ?? 0) ?: (int) $c['period'];
            $name = trim((string) ($d['name'] ?? '')) !== '' ? mb_substr(trim((string) $d['name']), 0, 150) : (string) $c['course_name'];
            if ($tid === (int) $c['teacher_id'] && $hrs === (int) $c['period'] && $name === (string) $c['course_name']) {
                continue;
            }
            q('UPDATE {course} SET `teacher_id`=?, `period`=?, `course_name`=? WHERE `id`=?', [$tid, $hrs, $name, (int) $c['id']]);
            if ($hrs !== (int) $c['period'] && md_get('approved', (int) $c['id']) === null) {
                $gids = array_map('intval', array_column(q('SELECT `id` FROM {grade} WHERE `course_id`=?', [(int) $c['id']]), 'id'));
                $hr = act_hours($gids);
                $fails = [];
                foreach ($gids ? md_rows('act_fail', $gids) : [] as $r) {
                    $fails[(int) $r['r1']] = true;
                }
                foreach ($gids as $gid) {
                    if (isset($hr[$gid])) {
                        $res = act_result($hr[$gid], $hrs, isset($fails[$gid]));
                        q('UPDATE {grade} SET `grade`=? WHERE `id`=?', [$res !== '' ? $res : null, $gid]);
                    }
                }
            }
        }
    }
}

function adm_act_enroll(bool $post)
{
    if ($post && isset($_POST['act_recode'])) {
        act_recode(true);
        redirect(a_url('act_enroll', '&recoded=1'));
    }
    [$y, $t] = term();
    $byc = rooms_by_class();
    // กิจกรรมของภาคเรียนนี้จากรายการกิจกรรม: ภาคเรียน 1-2 หรือตรงกับภาคเรียนที่เลือกดู
    $cat = array_filter(act_catalog(), fn($d) => in_array((string) ($d['term'] ?? ''), ['', '1-2', (string) $t], true));
    auto_enroll(true); // รวมกิจกรรมซ้ำ + สร้าง/ลงทะเบียนกิจกรรมตามระดับชั้นอัตโนมัติ
    $courses = q('SELECT * FROM {course} WHERE `type`=9 AND `year`=? AND `term`=?', [$y, $t]);
    $find = function (array $d, int $class) use (&$courses) {
        foreach ($courses as $c) {
            if ((string) $c['course_code'] === (string) ($d['code'] ?? '') && (int) $c['class'] === $class) {
                return $c;
            }
        }
        // กิจกรรมเดิมที่ยังไม่มีรหัส (ชื่อเดียวกัน) = กิจกรรมเดียวกัน
        foreach ($courses as $c) {
            if ((string) $c['course_code'] === '' && trim((string) $c['course_name']) === trim((string) ($d['name'] ?? '')) && (int) $c['class'] === $class) {
                return $c;
            }
        }
        return null;
    };
    $items = [];
    $used = [];
    foreach ($cat as $id => $d) {
        $classes = act_classes($d) ?: array_map('intval', array_keys(cats('class')));
        foreach ($classes as $cl) {
            $c = $find($d, $cl);
            if ($c) {
                $used[(int) $c['id']] = true;
            }
            $items[] = ['key' => $id.'_'.$cl, 'd' => $d, 'class' => $cl, 'c' => $c];
        }
    }
    foreach ($courses as $c) {
        if (!isset($used[(int) $c['id']])) {
            $items[] = ['key' => 'c'.(int) $c['id'], 'd' => ['code' => $c['course_code'], 'name' => $c['course_name'], 'hours' => $c['period'], 'teacher' => $c['teacher_id']], 'class' => (int) $c['class'], 'c' => $c];
        }
    }
    if ($post && isset($_POST['save'])) {
        $sel = (array) ($_POST['room'] ?? []);
        foreach ($items as $it) {
            $want = array_values(array_intersect(array_map('intval', (array) ($sel[$it['key']] ?? [])), array_map('intval', array_keys($byc[$it['class']] ?? []))));
            $c = $it['c'];
            if (!$c && !$want) {
                continue;
            }
            if (!$c) {
                $d = $it['d'];
                q('INSERT INTO {course} (`course_name`,`course_code`,`teacher_id`,`class`,`period`,`credit`,`type`,`year`,`term`) VALUES (?,?,?,?,?,0,9,?,?)',
                    [mb_substr((string) $d['name'], 0, 150), mb_substr((string) ($d['code'] ?? ''), 0, 20), (int) ($d['teacher'] ?? 0), $it['class'], max(0, (int) ($d['hours'] ?? 0)), $y, $t]);
                $c = q1('SELECT * FROM {course} WHERE `type`=9 AND `year`=? AND `term`=? AND `course_code`=? AND `class`=? ORDER BY `id` DESC', [$y, $t, (string) ($d['code'] ?? ''), $it['class']]);
            }
            $cid = (int) $c['id'];
            if ((string) $c['course_code'] === '' && (string) ($it['d']['code'] ?? '') !== '') {
                q('UPDATE {course} SET `course_code`=? WHERE `id`=?', [mb_substr((string) $it['d']['code'], 0, 20), $cid]);
            }
            $have = array_map('intval', array_column(q('SELECT DISTINCT `room` FROM {grade} WHERE `course_id`=?', [$cid]), 'room'));
            foreach (array_diff($want, $have) as $room) {
                foreach (q('SELECT S.`id`, S.`number` FROM {student} S JOIN {user} U ON U.`id`=S.`id` WHERE S.`room`=? AND U.`active`=1', [$room]) as $s) {
                    if (!q1('SELECT 1 x FROM {grade} WHERE `course_id`=? AND `student_id`=?', [$cid, (int) $s['id']])) {
                        q('INSERT INTO {grade} (`student_id`,`course_id`,`number`,`room`,`type`) VALUES (?,?,?,?,1)', [(int) $s['id'], $cid, $s['number'], $room]);
                    }
                }
            }
            foreach (array_diff($have, $want) as $room) {
                q('DELETE FROM {grade} WHERE `course_id`=? AND `room`=?', [$cid, $room]);
            }
            if (array_diff($want, $have) || array_diff($have, $want)) {
                // ผู้ดูแลเลือกห้องเอง: ใช้ตามที่เลือก (ไม่ลงทะเบียนอัตโนมัติทับ)
                md_set('enroll_manual', $cid, '', '', null);
                auto_enroll_manual($cid);
            }
        }
        admin_done('act_enroll');
    }
    $rows = '';
    foreach ($items as $i => $it) {
        $cnt = [];
        if ($it['c']) {
            foreach (q('SELECT `room`, COUNT(*) n FROM {grade} WHERE `course_id`=? GROUP BY `room`', [(int) $it['c']['id']]) as $r) {
                $cnt[(int) $r['room']] = (int) $r['n'];
            }
        }
        $cb = '';
        foreach ($byc[$it['class']] ?? [] as $rid => $rn) {
            $on = isset($cnt[$rid]);
            $cb .= '<label style="display:inline-block;margin:2px 12px 2px 0;white-space:nowrap"><input type="checkbox" name="room['.h($it['key']).'][]" value="'.(int) $rid.'"'.($on ? ' checked data-had="1"' : '').' style="width:auto;height:auto;vertical-align:-2px"/> '
                .h(class_room_short($it['class'], $rid)).($on ? ' <span class="gray_12">('.$cnt[$rid].')</span>' : '').'</label>';
        }
        $d = $it['d'];
        $rows .= zrow([$i + 1, h((string) ($d['code'] ?? '')), h((string) $d['name']), h(class_short($it['class'])), [h((string) ($d['hours'] ?? '')), ' align="center"'],
            $cb ?: '<span class="gray_12">ยังไม่มีห้องเรียนในระดับชั้นนี้</span>', [array_sum($cnt), ' align="center"']], $i);
    }
    $save = '<input type="submit" name="save" value="บันทึกการลงทะเบียน" class="general radius" style="height:25px" onclick="var f=this.form,x=false;for(var i=0;i<f.elements.length;i++){var e=f.elements[i];if(e.type==\'checkbox\'&&e.getAttribute(\'data-had\')&&!e.checked)x=true;}return x?misConfirm(this,\'ห้องที่ยกเลิกการเลือก จะลบการลงทะเบียนและผลการประเมินกิจกรรมของนักเรียนห้องนั้น ต้องการดำเนินการต่อหรือไม่?\'):true;"/>';
    $help = '<div style="width:983px;margin:0 auto 8px;text-align:left" class="gray_12">กิจกรรมดึงมาจาก <a href="'.h(a_url('dev_act')).'"><b>รายการกิจกรรมพัฒนาผู้เรียน</b></a> (ข้อมูลเดียวกับหน้าวิชาการ) เฉพาะกิจกรรมของภาคเรียนที่ '.$t.' หรือภาคเรียน 1-2<br>'
        .'<b style="color:#1E8449">ระบบลงทะเบียนให้อัตโนมัติ:</b> นักเรียนทุกห้องในระดับชั้นที่กำหนดในรายการกิจกรรม ทั้งภาคเรียน 1 และ 2 ของปีการศึกษาปัจจุบัน (นักเรียนใหม่ถูกเพิ่มให้เอง) — หน้านี้ใช้เมื่อต้องการปรับห้องเอง เช่น ยกเลิกบางห้อง แล้วกด "บันทึกการลงทะเบียน" (กิจกรรมที่ปรับเองระบบจะไม่ลงทับ)<br>'
        .'ครูประจำชั้นของห้องบันทึกผลได้ที่ งานรับผิดชอบหลัก &gt; บันทึกผลการเรียน</div>';
    $rl = json_decode((string) md_get('cfg', 'act_recode_log'), true);
    $help = '<div style="width:983px;margin:0 auto 8px;text-align:left;background:#fff;border:1px solid #ddd;border-radius:4px;padding:8px 12px;font-size:13px">'
        .'<form method="post" action="'.h(a_url('act_enroll')).'" style="display:inline" onsubmit="return confirm(\'ปรับกิจกรรมรหัสเดิม (เช่น dr04) ให้เป็นรหัส/ชื่อตามรายการกิจกรรมใหม่ และลบรายการที่ระบบสร้างซ้ำ?\')"><input type="hidden" name="act_recode" value="1"/>'
        .'<button type="submit" style="padding:4px 10px;cursor:pointer">🔁 ปรับกิจกรรมรหัสเดิมให้ตรงรายการกิจกรรมใหม่</button></form>'
        .' <span class="gray_12">เก็บผลประเมิน/สถานะอนุมัติของรายการเดิม และลบรายการซ้ำที่ระบบสร้าง</span>'
        .(is_array($rl) && isset($rl[0]) ? '<details'.(isset($_GET['recoded']) ? ' open' : '').' style="margin-top:6px"><summary>ผลการปรับ (ล่าสุด '.h((string) ($rl[0]['at'] ?? '')).')</summary>'
            .implode('', array_map(fn($run) => '<div style="margin-top:4px"><b>'.h((string) ($run['at'] ?? '')).'</b><ul style="margin:2px 0 0 18px;padding:0">'.implode('', array_map(fn($x) => '<li>'.h((string) $x).'</li>', (array) ($run['log'] ?? []))).'</ul></div>', $rl)).'</details>' : '')
        .'</div>'.$help;
    return ['ลงทะเบียนกิจกรรมพัฒนาผู้เรียน (รายห้อง) ภาคเรียนที่ '.$t.'/'.$y, $help.'<form method="post" action="'.h(a_url('act_enroll')).'">'
        .list_table('กิจกรรมพัฒนาผู้เรียน', ['#', 'รหัส', 'กิจกรรมพัฒนาผู้เรียน', 'ระดับชั้น', ['ชั่วโมง', ' style="text-align:center"'], 'ห้องเรียนที่ลงทะเบียน (จำนวนนักเรียน)', ['นักเรียน', ' style="text-align:center"']],
            $rows ?: '<tr><td colspan="7" align="center">ยังไม่มีกิจกรรมของภาคเรียนนี้ใน <a href="'.h(a_url('dev_act')).'">รายการกิจกรรมพัฒนาผู้เรียน</a></td></tr>', '', $items ? $save : '').'</form>'];
}

/** ครูประจำชั้น/ครูผู้รับผิดชอบ: บันทึกผลกิจกรรมพัฒนาผู้เรียนของห้อง */
function rows_task_study_record_ActRecord()
{
    $c = att_course() ?? redirect('?module=task&option=study_record');
    if ((int) $c['type'] !== 9) {
        redirect('?module=task&option=study_record&func=Record&SubjectNum='.(int) $c['id'].'&RoomNum='.(int) ($_GET['RoomNum'] ?? 0));
    }
    $room = (int) ($_GET['RoomNum'] ?? 0);
    $full = (int) $c['period'];
    $rs = q('SELECT G.`id` gid, G.`grade`, G.`room`, G.`number`, S.`student_id` code, U.`name` FROM {grade} G JOIN {student} S ON S.`id`=G.`student_id` JOIN {user} U ON U.`id`=G.`student_id` WHERE G.`course_id`=?'
        .($room ? ' AND G.`room`='.$room : '').' ORDER BY G.`room`, G.`number`, S.`student_id`', [(int) $c['id']]);
    // ผลที่ว่างแต่มีชั่วโมงบันทึกไว้: เติมผลกลับ (กรณีถูกล้างไปก่อนหน้า)
    if (array_filter($rs, fn($r) => (string) ($r['grade'] ?? '') === '') && act_refill([(int) $c['id']])) {
        $rs = q('SELECT G.`id` gid, G.`grade`, G.`room`, G.`number`, S.`student_id` code, U.`name` FROM {grade} G JOIN {student} S ON S.`id`=G.`student_id` JOIN {user} U ON U.`id`=G.`student_id` WHERE G.`course_id`=?'
            .($room ? ' AND G.`room`='.$room : '').' ORDER BY G.`room`, G.`number`, S.`student_id`', [(int) $c['id']]);
    }
    $hrs = act_hours(array_map(fn($r) => (int) $r['gid'], $rs));
    $fails = [];
    foreach ($rs ? md_rows('act_fail', array_map(fn($r) => (int) $r['gid'], $rs)) : [] as $r) {
        $fails[(int) $r['r1']] = true;
    }
    $lock = record_locked($c, $room);
    $dis = $lock ? ' disabled' : '';
    $rows = '';
    foreach ($rs as $i => $r) {
        $gid = (int) $r['gid'];
        $hr = $hrs[$gid] ?? null;
        $res = (string) ($r['grade'] ?? '');
        $rows .= zrow([[h((string) $r['number']), ' align="center"'], h((string) $r['code']), name_nbsp((string) $r['name']), [h(room_short($r['room'])), ' align="center"'],
            ['<input type="text" name="hr['.$gid.']" value="'.h((string) $hr).'" class="general radius ah" data-g="'.$gid.'" style="width:60px;height:19px;text-align:center" maxlength="5" oninput="actRes('.$gid.')"'.$dis.'/>', ' align="center"'],
            ['<input type="checkbox" name="fail['.$gid.']" value="1" id="af'.$gid.'" onclick="actRes('.$gid.')"'.(isset($fails[$gid]) ? ' checked' : '').$dis.' style="width:auto;height:auto"/>', ' align="center"'],
            ['<b id="ar'.$gid.'" style="color:'.($res === 'มผ' ? '#CC0000' : '#008800').'">'.h($res).'</b>', ' align="center"']], $i);
    }
    $js = '<script>var ACT_FULL='.$full.';function actRes(g){var h=document.querySelector(\'input[name="hr[\'+g+\']"]\').value.replace(/^\s+|\s+$/g,""),f=document.getElementById("af"+g).checked,o=document.getElementById("ar"+g),r="";'
        .'if(h!==""&&!isNaN(h)){r=(!f&&parseFloat(h)*100>=ACT_FULL*80)?"ผ":"มผ";}o.innerHTML=r;o.style.color=r=="มผ"?"#CC0000":"#008800";}'
        .'function actFull(){var a=document.querySelectorAll("input.ah");for(var i=0;i<a.length;i++){a[i].value=ACT_FULL;actRes(a[i].getAttribute("data-g"));}}</script>';
    $info = '<div style="width:983px;margin:0 auto 10px;text-align:left;font-size:20px;font-family:TH Sarabun New"><b>'.h($c['course_code'].' '.$c['course_name']).'</b> &nbsp; ระดับชั้น '.h($room ? class_room_short($c['class'], $room) : class_short($c['class']))
        .' &nbsp; เวลาเรียน '.$full.' ชั่วโมง &nbsp; <span class="gray_12" style="font-size:13px">(เข้าร่วมกิจกรรมร้อยละ 80 ขึ้นไป และผ่านการปฏิบัติกิจกรรม = ผ)</span>'
        .($full <= 0 ? '<div style="color:#CC0000;font-size:19px;margin-top:4px">กิจกรรมนี้ยังไม่ได้กำหนดชั่วโมงเต็ม — ระบบจะให้ผล "ผ" ทุกคนที่มีชั่วโมง ไม่ว่าจะเข้าร่วมกี่ชั่วโมง แจ้งฝ่ายวิชาการให้กำหนดชั่วโมงที่ หลักสูตร > กิจกรรมพัฒนาผู้เรียน</div>' : '')
        .($lock ? '<div style="color:#CC0000;font-size:19px;margin-top:4px">ยืนยันผลการประเมินแล้ว ไม่สามารถแก้ไขได้ (ยกเลิกการยืนยันที่หน้าบันทึกผลการเรียนก่อน)</div>' : '').'</div>';
    $btns = btn('กลับ', '?module=task&option=study_record', 'back').($lock ? '' : ' <a href="javascript:void(0);" onclick="actFull();" id="pinkgreenbtns" style="margin-left:4px">เต็มเวลาทุกคน</a>'
        .' <a href="javascript:void(0);" onclick="document.forms.actrec.submit();" id="pinkgreenbtns" style="margin-left:4px"><img src="../icon_tools/vec_add_white.png" border="0" height="16"/> บันทึกผลกิจกรรม</a>');
    $body = saved_msg().$js.$info.'<form name="actrec" method="post" action="?module=task&option=study_record&func=SaveActRecord&SubjectNum='.(int) $c['id'].'&RoomNum='.$room.'">'
        .list_table('บันทึกผลการประเมินกิจกรรมพัฒนาผู้เรียน', [['เลขที่', ' style="width:50px;text-align:center"'], 'รหัสนักเรียน', 'ชื่อ-นามสกุล', ['ห้อง', ' style="text-align:center"'], ['เวลาเข้าร่วม (ชั่วโมง)', ' style="text-align:center"'],
            ['ไม่ผ่านการปฏิบัติกิจกรรม', ' style="text-align:center"'], ['ผลการประเมิน', ' style="text-align:center"']], $rows ?: '<tr><td colspan="7" align="center">ยังไม่มีนักเรียนลงทะเบียนกิจกรรมนี้</td></tr>', '', $btns).'</form>';
    $back = "<div style='float:left;margin:0px 2px'> <a href='?module=task&option=study_record' onMouseOver=\"MM_swapImage('icon_back','','../icon_tools/icon_back.png',1);\" onMouseOut=\"MM_swapImgRestore();\"><img id='icon_back' name='icon_back' src='../icon_tools/hicon_back.png' border='0' title='กลับ' align='top'/></a> </div>";
    return d_with_buttons(sub_page('task_study_record', $body, 'บันทึกผลกิจกรรมพัฒนาผู้เรียน'), $back);
}

function act_task_study_record_SaveActRecord(): void
{
    $c = att_course();
    $room = (int) ($_GET['RoomNum'] ?? 0);
    if ($c && (int) $c['type'] === 9 && !record_locked($c, $room) && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $full = (int) $c['period'];
        $gids = array_map('intval', array_column(q('SELECT `id` FROM {grade} WHERE `course_id`=?'.($room ? ' AND `room`='.$room : ''), [(int) $c['id']]), 'id'));
        foreach ($gids as $gid) {
            $v = trim((string) ($_POST['hr'][$gid] ?? ''));
            $hr = $v !== '' && is_numeric($v) ? (string) max(0, min(999, round((float) $v, 1))) : '';
            $fail = !empty($_POST['fail'][$gid]);
            md_set('act_hr', $gid, '', '', $hr !== '' ? $hr : null);
            md_set('act_fail', $gid, '', '', $fail ? '1' : null);
            $res = act_result($hr, $full, $fail);
            q('UPDATE {grade} SET `grade`=? WHERE `id`=?', [$res !== '' ? $res : null, $gid]);
        }
    }
    redirect('?module=task&option=study_record&func=ActRecord&SubjectNum='.(int) ($_GET['SubjectNum'] ?? 0).'&RoomNum='.$room.'&msg=saved');
}
