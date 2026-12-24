<?php
/**
 * mis/app/gradelog.php
 * ประวัติการแก้ไขคะแนนและผลการเรียน — ใครแก้ เมื่อไหร่ จากหน้าไหน ค่าเดิม → ค่าใหม่
 * เก็บอัตโนมัติจากทุกจุดที่เขียนตารางผลการเรียน (q() เรียก glog_before/glog_after) และคะแนนที่เก็บใน mis_data
 * (คะแนนรายภาระงาน, การแยกคะแนนเก็บ/กลางภาค, ชั่วโมงกิจกรรม, ไม่ผ่านกิจกรรม, คะแนนสอบแก้ไข)
 * ตาราง {grade_log} อยู่ในฐานข้อมูลเดียวกัน จึงรวมอยู่ในไฟล์สำรองข้อมูลด้วย
 */
defined('MIS') or exit;

/** ชนิดข้อมูลใน mis_data ที่บันทึกประวัติ => ชื่อที่แสดง */
const GLOG_MD = ['tscore' => 'คะแนนรายหน่วย', 'rec_split' => 'คะแนนเก็บ | กลางภาค', 'act_hr' => 'ชั่วโมงกิจกรรม', 'act_fail' => 'ไม่ผ่านการปฏิบัติกิจกรรม', 'remedial' => 'สอบแก้ไข'];
const GLOG_FIELDS = ['midterm' => 'คะแนนระหว่างภาค', 'final' => 'คะแนนปลายภาค', 'grade' => 'ผลการเรียน'];

function glog_ensure(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $marker = sys_get_temp_dir().'/mis_grade_log_table';
    if (is_file($marker)) {
        return;
    }
    q('CREATE TABLE IF NOT EXISTS {grade_log} (`id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY, `created_at` DATETIME NOT NULL, `user_id` INT NOT NULL DEFAULT 0,'
        .' `user_name` VARCHAR(150) NOT NULL DEFAULT \'\', `source` VARCHAR(120) NOT NULL DEFAULT \'\', `grade_id` INT NOT NULL DEFAULT 0, `student_id` INT NOT NULL DEFAULT 0,'
        .' `course_id` INT NOT NULL DEFAULT 0, `field` VARCHAR(60) NOT NULL DEFAULT \'\', `old_value` VARCHAR(500) NULL, `new_value` VARCHAR(500) NULL,'
        .' KEY `st` (`student_id`), KEY `co` (`course_id`), KEY `at` (`created_at`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    @touch($marker);
}

/** หน้าที่ทำการแก้ไข (ชื่ออ่านง่าย) */
function glog_source(): string
{
    static $src = null;
    if ($src !== null) {
        return $src;
    }
    if (PHP_SAPI === 'cli' || !isset($_SERVER['REQUEST_URI'])) {
        return $src = 'ระบบอัตโนมัติ';
    }
    if (strpos((string) $_SERVER['REQUEST_URI'], 'cron.php') !== false) {
        return $src = 'ระบบอัตโนมัติ (งานประจำวัน)';
    }
    $m = (string) ($_GET['module'] ?? '');
    $o = (string) ($_GET['option'] ?? '');
    $f = (string) ($_GET['func'] ?? '');
    $task = ['SaveRecord' => 'ครู: บันทึกผลการเรียน', 'SaveFix' => 'ครู: บันทึกคะแนนสอบแก้ไข', 'SaveActRecord' => 'ครู: บันทึกผลกิจกรรมพัฒนาผู้เรียน',
        'Record' => 'อัตโนมัติ: เปิดหน้าบันทึกผลการเรียน (ล้างผลที่ยังสอบไม่ครบ)', 'ActRecord' => 'อัตโนมัติ: เปิดหน้าบันทึกผลกิจกรรม (เติมผลจากชั่วโมง)'];
    if ($m === 'admin' && $o !== '') {
        $label = function_exists('admin_option_info') ? (string) (admin_option_info($o, '')[3] ?? '') : '';
        return $src = mb_substr($label !== '' ? $label : $o, 0, 120);
    }
    if ($m !== '' && isset($task[$f])) {
        return $src = $task[$f];
    }
    if ($m === '' && $o === '') {
        return $src = 'อัตโนมัติ (เปิดหน้าหลัก)';
    }
    return $src = mb_substr(trim($m.'/'.$o.'/'.$f, '/'), 0, 120);
}

function glog_write(int $gid, int $sid, int $cid, string $field, $old, $new): void
{
    $old = $old === null ? null : mb_substr((string) $old, 0, 500);
    $new = $new === null ? null : mb_substr((string) $new, 0, 500);
    if ((string) $old === (string) $new) {
        return;
    }
    glog_ensure();
    static $who = null;
    if ($who === null) {
        $u = function_exists('me') ? me() : null;
        $who = [(int) ($u['id'] ?? 0), (string) ($u['name'] ?? ($u ? '' : 'ระบบ'))];
    }
    q('INSERT INTO {grade_log} (`created_at`,`user_id`,`user_name`,`source`,`grade_id`,`student_id`,`course_id`,`field`,`old_value`,`new_value`) VALUES (NOW(),?,?,?,?,?,?,?,?,?)',
        [$who[0], $who[1], glog_source(), $gid, $sid, $cid, $field, $old, $new]);
}

/** นักเรียน/รายวิชาของแถวผลการเรียน (จำไว้ในคำขอเดียวกัน) */
function glog_grade_ref(int $gid): array
{
    static $c = [];
    if (!isset($c[$gid])) {
        $r = q1('SELECT `student_id`, `course_id` FROM {grade} WHERE `id`=?', [$gid]);
        $c[$gid] = [(int) ($r['student_id'] ?? 0), (int) ($r['course_id'] ?? 0)];
    }
    return $c[$gid];
}

/** ก่อนรันคำสั่งที่เขียนตาราง {grade}: เก็บค่าเดิม (คืน null = ไม่เกี่ยว) */
function glog_before(string $sql, array $params): ?array
{
    static $busy = false;
    if ($busy || stripos($sql, '{grade}') === false) {
        return null;
    }
    $busy = true;
    try {
        if (preg_match('/^\s*UPDATE \{grade\} SET (.+?) WHERE (.+)$/si', $sql, $m)) {
            $k = substr_count($m[1], '?');
            $set = [];
            foreach (preg_split('/,(?![^(]*\))/', $m[1]) as $a) {
                if (preg_match('/^\s*`?(\w+)`?\s*=\s*(.+?)\s*$/s', $a, $x)) {
                    $set[$x[1]] = $x[2];
                } else {
                    $set = null;
                    break;
                }
            }
            $touch = $set === null || array_intersect(array_keys($set), array_keys(GLOG_FIELDS));
            if (!$touch) {
                return null;
            }
            // ค่าใหม่จากคำสั่ง (กรณี `col`=? / NULL) — อย่างอื่นอ่านใหม่หลังรัน
            $new = [];
            $pi = 0;
            foreach ($set ?? [] as $col => $expr) {
                if ($expr === '?') {
                    $new[$col] = $params[$pi++] ?? null;
                } elseif (strtoupper($expr) === 'NULL') {
                    $new[$col] = null;
                } else {
                    $new = null;
                    break;
                }
            }
            $rows = q('SELECT `id`, `student_id`, `course_id`, `midterm`, `final`, `grade` FROM {grade} WHERE '.$m[2].' LIMIT 5000', array_slice($params, $k));
            return ['op' => 'u', 'rows' => $rows, 'new' => $new];
        }
        if (preg_match('/^\s*DELETE FROM \{grade\} WHERE (.+)$/si', $sql, $m)) {
            return ['op' => 'd', 'rows' => q('SELECT `id`, `student_id`, `course_id`, `midterm`, `final`, `grade` FROM {grade} WHERE '.$m[1].' LIMIT 5000', $params)];
        }
        if (preg_match('/^\s*INSERT INTO \{grade\} \(([^)]+)\) VALUES \(([^)]*)\)\s*$/si', $sql, $m)) {
            $cols = array_map(fn($c) => trim($c, " `\n"), explode(',', $m[1]));
            $vals = array_map('trim', explode(',', $m[2]));
            if (count($cols) !== count($vals)) {
                return null;
            }
            $row = [];
            $pi = 0;
            foreach ($cols as $i => $c) {
                $v = $vals[$i];
                $row[$c] = $v === '?' ? ($params[$pi++] ?? null) : (strtoupper($v) === 'NULL' ? null : trim($v, "'"));
            }
            // ลงทะเบียนเรียนเฉย ๆ (ยังไม่มีคะแนน/ผล) ไม่ต้องบันทึก
            $has = (string) ($row['grade'] ?? '') !== '' || ((int) ($row['midterm'] ?? 0)) !== 0 || ((int) ($row['final'] ?? 0)) !== 0;
            return $has ? ['op' => 'i', 'row' => $row] : null;
        }
    } catch (\Throwable $e) {
        return null;
    } finally {
        $busy = false;
    }
    return null;
}

/** หลังรันคำสั่ง: บันทึกส่วนที่เปลี่ยน */
function glog_after(array $g): void
{
    try {
        if ($g['op'] === 'i') {
            $r = $g['row'];
            $x = q1('SELECT MAX(`id`) id FROM {grade} WHERE `student_id`=? AND `course_id`=?', [(int) ($r['student_id'] ?? 0), (int) ($r['course_id'] ?? 0)]);
            foreach (GLOG_FIELDS as $f => $label) {
                if (array_key_exists($f, $r) && $r[$f] !== null && (string) $r[$f] !== '') {
                    glog_write((int) ($x['id'] ?? 0), (int) ($r['student_id'] ?? 0), (int) ($r['course_id'] ?? 0), $label, null, $r[$f]);
                }
            }
            return;
        }
        if ($g['op'] === 'd') {
            foreach ($g['rows'] as $r) {
                glog_write((int) $r['id'], (int) $r['student_id'], (int) $r['course_id'], 'ลบรายวิชาออกจากผลการเรียน',
                    'ระหว่างภาค '.($r['midterm'] ?? '-').' / ปลายภาค '.($r['final'] ?? '-').' / ผล '.((string) ($r['grade'] ?? '') !== '' ? $r['grade'] : '-'), null);
            }
            return;
        }
        $after = [];
        if ($g['new'] === null && $g['rows']) {
            foreach (q('SELECT `id`, `midterm`, `final`, `grade` FROM {grade} WHERE `id` IN ('.implode(',', array_map(fn($r) => (int) $r['id'], $g['rows'])).')') as $r) {
                $after[(int) $r['id']] = $r;
            }
        }
        foreach ($g['rows'] as $r) {
            $n = $g['new'] ?? ($after[(int) $r['id']] ?? []);
            foreach (GLOG_FIELDS as $f => $label) {
                if (!array_key_exists($f, $n)) {
                    continue;
                }
                $o = $r[$f];
                $v = $n[$f];
                // เทียบแบบค่า (12 กับ "12" เท่ากัน, NULL กับ "" เท่ากันสำหรับผลการเรียน)
                $os = $o === null ? '' : (string) $o;
                $vs = $v === null ? '' : (string) $v;
                if ($os !== $vs) {
                    glog_write((int) $r['id'], (int) $r['student_id'], (int) $r['course_id'], $label, $o, $v);
                }
            }
        }
    } catch (\Throwable $e) {
        // บันทึกประวัติไม่สำเร็จ ไม่ให้กระทบการบันทึกคะแนน
    }
}

/** md_set ของคะแนน: บันทึกค่าเดิม → ใหม่ */
function glog_md(string $kind, $r1, $r2, ?string $old, ?string $new): void
{
    if (!isset(GLOG_MD[$kind]) || (string) $old === (string) $new) {
        return;
    }
    try {
        $gid = (int) preg_replace('/\D/', '', (string) $r1);
        if (!$gid) {
            return;
        }
        [$sid, $cid] = glog_grade_ref($gid);
        if (!$sid) {
            return; // แถวผลการเรียนถูกลบแล้ว (บันทึกตอนลบไว้แล้ว)
        }
        if ($kind === 'tscore') {
            // แยกรายภาระงาน: หน่วยที่ 1 ภาระงาน 2 = "หน่วย 1.2"
            $a = json_decode((string) $old, true) ?: [];
            $b = json_decode((string) $new, true) ?: [];
            foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $k) {
                $ov = isset($a[$k]) ? (string) $a[$k] : null;
                $nv = isset($b[$k]) ? (string) $b[$k] : null;
                if ($ov !== $nv) {
                    glog_write($gid, $sid, $cid, 'คะแนนรายหน่วย '.$k, $ov, $nv);
                }
            }
            return;
        }
        if ($kind === 'remedial') {
            $f = fn($v) => $v === null ? null : (function ($j) {
                return $j ? 'คะแนน '.($j['score'] ?? '-').' ผล '.($j['new'] ?? '-').(!empty($j['special']) ? ' (กรณีพิเศษ)' : '') : null;
            })(json_decode((string) $v, true));
            glog_write($gid, $sid, $cid, GLOG_MD[$kind], $f($old), $f($new));
            return;
        }
        if ($kind === 'act_fail') {
            glog_write($gid, $sid, $cid, GLOG_MD[$kind], $old !== null ? 'ไม่ผ่าน' : null, $new !== null ? 'ไม่ผ่าน' : null);
            return;
        }
        glog_write($gid, $sid, $cid, GLOG_MD[$kind], $old, $new);
    } catch (\Throwable $e) {
    }
}

/* ---------------------------------------------------------------- หน้าดูประวัติ (วิชาการ > รายงานผลการเรียน) */

function adm_grade_log(bool $post)
{
    glog_ensure();
    $sid = (int) ($_GET['student'] ?? 0);
    $code = trim((string) ($_GET['code'] ?? ''));
    $uid = (int) ($_GET['user'] ?? 0);
    $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['from'] ?? '')) ? (string) $_GET['from'] : '';
    $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['to'] ?? '')) ? (string) $_GET['to'] : '';
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $users = ['' => '- ผู้แก้ไขทุกคน -'];
    foreach (q('SELECT DISTINCT `user_id`, `user_name` FROM {grade_log} ORDER BY `user_name`') as $r) {
        $users[(int) $r['user_id']] = $r['user_name'] !== '' ? $r['user_name'] : 'ระบบ';
    }
    $w = [];
    $p = [];
    if ($sid) {
        $w[] = 'L.`student_id`=?';
        $p[] = $sid;
    }
    if ($code !== '') {
        $w[] = 'C.`course_code` LIKE ?';
        $p[] = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $code).'%';
    }
    if (isset($_GET['user']) && $_GET['user'] !== '') {
        $w[] = 'L.`user_id`=?';
        $p[] = $uid;
    }
    if ($from !== '') {
        $w[] = 'L.`created_at`>=?';
        $p[] = $from.' 00:00:00';
    }
    if ($to !== '') {
        $w[] = 'L.`created_at`<=?';
        $p[] = $to.' 23:59:59';
    }
    $where = $w ? ' WHERE '.implode(' AND ', $w) : '';
    $per = 200;
    $total = (int) (q1('SELECT COUNT(*) n FROM {grade_log} L LEFT JOIN {course} C ON C.`id`=L.`course_id`'.$where, $p)['n'] ?? 0);
    $rs = q('SELECT L.*, C.`course_code`, C.`course_name`, C.`year`, C.`term`, U.`name` sname, S.`student_id` scode FROM {grade_log} L LEFT JOIN {course} C ON C.`id`=L.`course_id`'
        .' LEFT JOIN {user} U ON U.`id`=L.`student_id` LEFT JOIN {student} S ON S.`id`=L.`student_id`'.$where.' ORDER BY L.`id` DESC LIMIT '.$per.' OFFSET '.(($page - 1) * $per), $p);
    $f = '<form method="get" action="index.php" style="width:983px;margin:0 auto 10px;text-align:left;font:13px Tahoma;background:#F7F9FB;border:1px solid #ddd;border-radius:4px;padding:8px 10px;line-height:2.2">'
        .'<input type="hidden" name="module" value="admin"/><input type="hidden" name="option" value="grade_log"/>'
        .'นักเรียน '.sel('student', ['' => '- ทุกคน -'] + student_options(), $sid ?: '', 'style="height:25px;max-width:300px"')
        .' รหัสวิชา <input type="text" name="code" value="'.h($code).'" style="width:80px;height:20px"/>'
        .' ผู้แก้ไข '.sel('user', $users, isset($_GET['user']) && $_GET['user'] !== '' ? $uid : '', 'style="height:25px;max-width:200px"')
        .'<br>ตั้งแต่ <input type="date" name="from" value="'.h($from).'" style="height:22px"/> ถึง <input type="date" name="to" value="'.h($to).'" style="height:22px"/>'
        .' <input type="submit" value="ค้นหา" class="general radius" style="height:25px"/> <a href="'.h(a_url('grade_log')).'">ล้างตัวกรอง</a></form>';
    $rows = '';
    foreach ($rs as $i => $r) {
        $old = $r['old_value'] === null || $r['old_value'] === '' ? '<span style="color:#aaa">(ว่าง)</span>' : h((string) $r['old_value']);
        $new = $r['new_value'] === null || $r['new_value'] === '' ? '<span style="color:#aaa">(ว่าง)</span>' : '<b>'.h((string) $r['new_value']).'</b>';
        $rows .= zrow([[h(date('d/m/', strtotime((string) $r['created_at'])).((int) date('Y', strtotime((string) $r['created_at'])) + 543).' '.date('H:i:s', strtotime((string) $r['created_at']))), ' style="white-space:nowrap"'],
            h($r['user_name'] !== '' ? (string) $r['user_name'] : 'ระบบ'), '<span style="font-size:11px;color:#555">'.h((string) $r['source']).'</span>',
            h(trim(($r['scode'] ?? '').' '.($r['sname'] ?? ''))), h(trim(($r['course_code'] ?? '').' '.($r['course_name'] ?? '')).($r['year'] ? ' ('.(int) $r['term'].'/'.(int) $r['year'].')' : '')),
            h((string) $r['field']), [$old.' → '.$new, ' style="white-space:nowrap"']], $i);
    }
    $pages = (int) ceil($total / $per);
    $nav = '';
    if ($pages > 1) {
        $q = $_GET;
        for ($i = 1; $i <= $pages && $i <= 50; $i++) {
            $q['page'] = $i;
            $nav .= $i === $page ? ' <b>'.$i.'</b>' : ' <a href="index.php?'.h(http_build_query($q)).'">'.$i.'</a>';
        }
        $nav = '<div style="width:983px;margin:6px auto;text-align:right;font:13px Tahoma">หน้า'.$nav.'</div>';
    }
    $note = '<p style="width:983px;margin:0 auto 8px;text-align:left" class="gray_12">ระบบบันทึกทุกครั้งที่คะแนนหรือผลการเรียนเปลี่ยน (ครูบันทึก, แอดมิน/วิชาการแก้ไข, นำเข้าไฟล์, สอบแก้ไข, ชั่วโมงกิจกรรม) — ทั้งหมด '.number_format($total).' รายการ (เริ่มบันทึกตั้งแต่เปิดใช้ฟีเจอร์นี้)</p>';
    return $note.$f.list_table('ประวัติการแก้ไขคะแนน / ผลการเรียน', [['วันเวลา', ' style="width:120px"'], 'ผู้แก้ไข', 'แก้จากหน้า', 'นักเรียน', 'รายวิชา', 'รายการ', 'ค่าเดิม → ค่าใหม่'],
        $rows ?: '<tr><td colspan="7" align="center" style="padding:14px;color:#888">ยังไม่มีประวัติการแก้ไข</td></tr>').$nav;
}
