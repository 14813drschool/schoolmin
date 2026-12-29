<?php
/**
 * mis/app/taskscope.php
 *
 * งานครู (module=task) สำหรับผู้ดูแลระบบ / ฝ่ายที่ดูข้อมูลทั้งโรงเรียน
 * ทุกหน้าแสดงข้อมูลทั้งโรงเรียนและเลือกระดับชั้นได้ แบบเดียวกับหน้าพิมพ์ ปพ.6 (ไม่ต้องเลือกห้องก่อน)
 * ครูทั่วไปไม่เปลี่ยน: เห็นเฉพาะห้องที่ประจำชั้น / รายวิชาที่ตนเองสอน
 */

/** หน้าที่มีตัวเลือกระดับชั้น => ชนิดข้อมูล (student = นักเรียน, room = ห้องเรียน, course = รายวิชา) */
const TASK_SCOPE = [
    'report_pp6' => 'student', 'info_pp6' => 'student', 'respons_student' => 'student', 'grasha_status' => 'student', 'kolb_status' => 'student',
    'usability_info' => 'student', 'capacity_assign_friend' => 'student', 'absent_school_attention' => 'student', 'absent_adviser_notice' => 'student',
    'period_attendance_report' => 'student', 'attend_consider' => 'student', 'school_attendance_report' => 'student', 'join_activity' => 'student',
    'report_character' => 'room', 'report_skill' => 'room', 'report_record_byroom' => 'room', 'character_record' => 'room', 'skill_record' => 'room',
    'capacity_evaluate_junior' => 'room', 'capacity_evaluate_prathom' => 'room', 'capacity_summary' => 'room',
    'respons_subject' => 'course', 'report_attendance' => 'course', 'time_attendance_byroom' => 'course', 'ask_measurement' => 'course',
    'design_measurement' => 'course', 'study_record' => 'course', 'report_pp5' => 'course', 'report_questionnaire_teacher' => 'course',
    'grasha_report' => 'course', 'kolb_report' => 'course', 'failure_attend' => 'course', 'absent_teacher_notice' => 'course',
];

/** จำระดับชั้นที่เลือกไว้ใช้ต่อทุกหน้า (คุกกี้ mis_task_c) และเลิกใช้คุกกี้เลือกห้องแบบเดิม */
function task_scope_boot(): void
{
    if (isset($_COOKIE['mis_adv_room'])) {
        setcookie('mis_adv_room', '', ['expires' => time() - 3600, 'path' => '/mis/']);
    }
    if (($_GET['module'] ?? '') === 'task' && isset($_GET['c']) && is_school_admin()) {
        $v = $_GET['c'] === 'mine' ? 'mine' : (string) (int) $_GET['c'];
        $_COOKIE['mis_task_c'] = $v;
        setcookie('mis_task_c', $v, ['path' => '/mis/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    }
    // ฟอร์มขนาดใหญ่ส่งมาเป็น JSON ช่องเดียว (เซิร์ฟเวอร์รับได้ไม่เกิน 1,000 ช่องต่อครั้ง)
    if (isset($_POST['mjp']) && (($_GET['module'] ?? '') === 'task' || ($_GET['option'] ?? '') === 'pp_info')) {
        foreach (json_decode((string) $_POST['mjp'], true) ?: [] as $x) {
            if (is_array($x) && preg_match('/^(\w+)\[(\w*)\]$/', (string) ($x[0] ?? ''), $m)) {
                if (!is_array($_POST[$m[1]] ?? null)) {
                    $_POST[$m[1]] = [];
                }
                if ($m[2] === '') {
                    $_POST[$m[1]][] = (string) ($x[1] ?? '');
                } else {
                    $_POST[$m[1]][$m[2]] = (string) ($x[1] ?? '');
                }
            }
        }
        unset($_POST['mjp']);
    }
}

/** มีข้อมูลของตนเองให้เลือกดูหรือไม่ (รายวิชาที่สอน / ห้องที่ประจำชั้น) */
function task_has_mine(string $kind): bool
{
    static $course = null;
    return $kind === 'course' ? ($course ??= (bool) my_courses()) : my_advisor_room() > 0;
}

/** ขอบเขตที่ดู: null = ครูทั่วไป, 'mine' = เฉพาะของตนเอง, 0 = ทั้งโรงเรียน, >0 = ระดับชั้น */
function task_scope(string $kind)
{
    if (!is_school_admin()) {
        return null;
    }
    $v = $_COOKIE['mis_task_c'] ?? null;
    if ($v === null) {
        // ครูที่ได้รับสิทธิ์ฝ่ายงานและมีวิชาสอน: เปิดหน้ารายวิชามาเห็นวิชาของตนเองก่อน (เปลี่ยนเป็นทั้งโรงเรียนได้)
        $v = $kind === 'course' && (int) me()['status'] !== 1 ? 'mine' : 0;
    }
    if ($v === 'mine') {
        return task_has_mine($kind) ? 'mine' : 0;
    }
    return cat('class', (int) $v) !== '' ? (int) $v : 0;
}

/** นักเรียนของหน้านี้: ทั้งโรงเรียน/ระดับชั้น เรียงตามเลขประจำตัว หรือห้องที่ประจำชั้น */
function task_students(): array
{
    $sc = task_scope('student');
    return is_int($sc) ? school_students($sc) : advisor_students();
}

/** รหัสนักเรียนที่บันทึกข้อมูลได้ [id => แถว] (ไม่ขึ้นกับระดับชั้นที่เลือกดู) */
function task_students_by_id(): array
{
    return array_column(is_school_admin() ? school_students() : advisor_students(), null, 'id');
}

function task_rooms(): array
{
    $sc = task_scope('room');
    $rooms = visible_rooms();
    if ($sc === 'mine') {
        $my = my_advisor_room();
        return array_values(array_filter($rooms, fn($r) => $r[1] === $my));
    }
    return $sc ? array_values(array_filter($rooms, fn($r) => $r[0] === $sc)) : $rooms;
}

function task_courses(): array
{
    $sc = task_scope('course');
    if (!is_int($sc)) {
        return my_courses();
    }
    return $sc ? array_values(array_filter(my_courses(true), fn($c) => (int) $c['class'] === $sc)) : my_courses(true);
}

/** แสดงหลายห้องปนกัน (ต้องมีคอลัมน์ห้อง) */
function task_wide(): bool
{
    return is_int(task_scope('student'));
}

/** คอลัมน์ "ห้อง" (เฉพาะเมื่อแสดงหลายห้อง) สำหรับต่อเข้าแถว/หัวตาราง */
function task_room_cell(array $s): array
{
    return task_wide() ? [['<span style="white-space:nowrap">'.h(class_room_short($s['class'], $s['room'])).'</span>', '']] : [];
}

function task_room_th(): array
{
    return task_wide() ? ['ห้อง'] : [];
}

/** ชื่อครูใต้ชื่อวิชา เมื่อแสดงรายวิชาทั้งโรงเรียน */
function task_teacher_note(array $c): string
{
    return is_int(task_scope('course')) ? '<br><span class="gray_12">ครูผู้สอน: '.h((string) ($c['teacher'] ?: '-')).'</span>' : '';
}

/** ข้อความต่อท้ายหัวเรื่อง: ทั้งโรงเรียน / ชื่อระดับชั้น / ห้องของตนเอง */
function task_scope_text(string $kind = 'student'): string
{
    $sc = task_scope($kind);
    return is_int($sc) ? ($sc ? cat('class', $sc) : 'ทั้งโรงเรียน') : 'ห้อง '.advisor_short();
}

function task_picker(string $kind): string
{
    $sc = task_scope($kind);
    $opts = ['0' => 'ทุกระดับชั้น'];
    if (task_has_mine($kind)) {
        $opts['mine'] = $kind === 'course' ? 'เฉพาะวิชาที่ฉันสอน' : 'ห้องที่ฉันประจำชั้น';
    }
    $q = ['module' => 'task', 'option' => (string) $_GET['option']];
    foreach (['day', 'view', 'p'] as $k) {
        if (isset($_GET[$k]) && is_string($_GET[$k])) {
            $q[$k] = $_GET[$k];
        }
    }
    if ($q['option'] === 'school_attendance_report') { // คงวันที่/มุมมองที่กำลังดูอยู่
        $q['day'] = be_date_to_iso((string) ($_POST['attendance_date'] ?? ''), (string) ($_GET['day'] ?? ''));
        $q['view'] = (string) ($_POST['attendance_persent'] ?? $_GET['view'] ?? 'daily');
    }
    return sel('c', $opts + cats('class'), (string) $sc, 'data-noguard title="เลือกระดับชั้น" style="height:25px;width:150px" onchange="location.href=\''.h('?'.http_build_query($q)).'&amp;c=\'+this.value"');
}

/** ใส่ตัวเลือกระดับชั้นและปรับหัวเรื่องให้ตรงกับข้อมูลที่แสดง (เฉพาะผู้ที่ดูทั้งโรงเรียนได้) */
function task_scope_html(string $html, string $option): string
{
    $kind = TASK_SCOPE[$option] ?? '';
    if ($kind === '' || !is_school_admin()) {
        return $html;
    }
    $pick = task_picker($kind);
    if (strpos($html, '<td><select id="columns"') !== false) {
        $html = str_replace('<td><select id="columns"', '<td style="padding-right:5px">'.$pick.'</td> <td><select id="columns"', $html);
    } else {
        $html = preg_replace_callback('/<div class="titlenav"[^>]*>/', fn($m) => $m[0].'<span style="float:right;margin:2px 0 0 10px">'.$pick.'</span>', $html, 1);
    }
    $html = str_replace('<form id="list" name="list" method="post"', '<form id="list" name="list" method="post" data-pack="1"', $html);
    $sc = task_scope($kind);
    if (!is_int($sc)) {
        return $html;
    }
    if (in_array($option, ['info_pp6', 'respons_student', 'grasha_status', 'kolb_status', 'usability_info', 'capacity_assign_friend'], true)) { // คอลัมน์ "ห้อง" ของหน้าที่ใช้แม่แบบเดิม
        $html = preg_replace('/<th><h3>(นามสกุล|ชื่อ-นามสกุล|ชื่อ-นามสกุล ผู้ประเมิน)<\/h3><\/th>/u', '$0<th><h3>ห้อง</h3></th>', $html, 1);
    }
    $t = h($sc ? cat('class', $sc) : 'ทั้งโรงเรียน');
    return strtr($html, [
        'รายชื่อนักเรียนชั้น{{ADVSHORT}}' => 'รายชื่อนักเรียน'.$t,
        'รายชื่อนักเรียนประจำชั้น {{ADVSHORT}}' => 'รายชื่อนักเรียน'.$t,
        'รายชื่อนักเรียนประจำชั้น' => 'รายชื่อนักเรียน'.$t,
        'รายชื่อห้องเรียนในความรับผิดชอบ' => 'รายชื่อห้องเรียน'.$t,
        'รายชื่อชั้นเรียนในความรับผิดชอบ' => 'รายชื่อห้องเรียน'.$t,
        'ห้องเรียนในความรับผิดชอบ' => 'ห้องเรียน'.$t,
        'รายวิชาและห้องเรียนที่สอน' => 'รายวิชาและห้องเรียน'.$t,
        'รายวิชาที่สอน' => 'รายวิชา'.$t,
        'รายละเอียดวิชาที่สอน' => 'รายละเอียดวิชา'.$t,
        'รายชื่อนักเรียนในที่ปรึกษาขาดเรียน' => 'รายชื่อนักเรียนขาดเรียน',
    ]);
}

/** บันทึกหลายแถวพร้อมกัน เฉพาะที่ค่าเปลี่ยน: $new = [r1 => value|null], $old = [r1 => value] */
function md_set_many(string $kind, string $r2, array $new, array $old): void
{
    md_ensure();
    $del = $ins = [];
    foreach ($new as $id => $v) {
        $o = $old[$id] ?? null;
        if ($v === null) {
            if ($o !== null) {
                $del[] = (string) $id;
            }
        } elseif ((string) $o !== (string) $v) {
            $ins[] = [(string) $id, (string) $v];
        }
    }
    foreach (array_chunk($del, 300) as $ids) {
        q('DELETE FROM {mis_data} WHERE `kind`=? AND `r2`=? AND `r3`=\'\' AND `r1` IN ('.implode(',', array_fill(0, count($ids), '?')).')', array_merge([$kind, $r2], $ids));
    }
    $me = (int) (me()['id'] ?? 0);
    foreach (array_chunk($ins, 200) as $rows) {
        $p = [];
        foreach ($rows as [$id, $v]) {
            array_push($p, $kind, $id, $r2, $v, $me);
        }
        q('INSERT INTO {mis_data} (`kind`,`r1`,`r2`,`r3`,`value`,`updated_by`,`updated_at`) VALUES '.implode(',', array_fill(0, count($rows), '(?,?,?,\'\',?,?,NOW())'))
            .' ON DUPLICATE KEY UPDATE `value`=VALUES(`value`), `updated_by`=VALUES(`updated_by`), `updated_at`=NOW()', $p);
    }
}

/** ค่าที่บันทึกไว้ [r1 => value] */
function md_map(string $kind, string $r2): array
{
    return array_column(md_rows($kind, null, $r2), 'value', 'r1');
}
