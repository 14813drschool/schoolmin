<?php
/**
 * mis/app/graderoom.php
 * บันทึก / นำเข้าคะแนนรวมทั้งห้อง (แบบตารางสรุปผลการเรียนรายห้อง: นักเรียน × รายวิชา)
 * - กรอกเฉพาะคะแนนรวม 100 คะแนนต่อวิชา ระบบคิดผลการเรียน (เกรด) และเกรดเฉลี่ยให้อัตโนมัติ
 * - เลือกปีการศึกษา/ภาคเรียนย้อนหลังได้ / นำเข้าจากไฟล์ CSV หรือคัดลอกจาก Excel / Google Sheets มาวาง
 * - ใส่ ร / มส / มผ / ผ แทนคะแนนได้
 */
defined('MIS') or exit;

const GR_TEXT = ['ร', 'มส', 'มผ', 'ผ'];

/** ระดับชั้นของห้อง */
function gr_room_class(int $room): int
{
    foreach (rooms_by_class() as $cid => $rooms) {
        if (isset($rooms[$room])) {
            return (int) $cid;
        }
    }
    return 0;
}

/** ค่าในช่องคะแนน → ['t' => คะแนนรวม|null, 'g' => ผลการเรียน] / null = ว่าง / false = ไม่ถูกต้อง */
function gr_value(string $v)
{
    $v = trim(str_replace(["\xc2\xa0", ' '], '', tt_ar($v)));
    if ($v === '' || $v === '-') {
        return null;
    }
    if (in_array($v, GR_TEXT, true)) {
        return ['t' => null, 'g' => $v];
    }
    if (is_numeric($v) && (float) $v >= 0 && (float) $v <= 100) {
        $t = (int) round((float) $v);
        return ['t' => $t, 'g' => $t < PASS_SCORE ? '0' : grade_of($t)];
    }
    return false;
}

/** อ่านไฟล์/ข้อความที่วาง (ตารางแบบรูปสรุปผลรายห้อง) → รายวิชา + คะแนนรายรหัสนักเรียน */
function gr_parse(string $text): array
{
    if (str_starts_with($text, "\xEF\xBB\xBF")) {
        $text = substr($text, 3);
    }
    if (!mb_check_encoding($text, 'UTF-8')) {
        $text = (string) @iconv('TIS-620', 'UTF-8//IGNORE', $text);
    }
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $tab = substr_count($text, "\t") > substr_count($text, ',') / 4;
    $rows = [];
    foreach (explode("\n", $text) as $line) {
        if (trim($line) !== '') {
            $rows[] = array_map(fn($x) => trim(tt_ar((string) $x)), $tab ? explode("\t", $line) : str_getcsv($line));
        }
    }
    // แถวรหัสวิชา = แถวแรกที่มีรหัสวิชา (อักษรไทย + ตัวเลข 5 หลัก) อย่างน้อย 1 ช่อง
    $cr = null;
    foreach ($rows as $i => $r) {
        if (count(array_filter($r, fn($x) => preg_match('/^[ก-ฮA-Za-z]{1,2}\s?\d{5}$/u', $x))) >= 1) {
            $cr = $i;
            break;
        }
    }
    if ($cr === null) {
        return ['cols' => [], 'vals' => [], 'warn' => ['ไม่พบแถวรหัสวิชา (เช่น ท31101) ในข้อมูล']];
    }
    $cols = [];
    $grp = '';
    $groupRow = $rows[$cr - 1] ?? [];
    $maxc = max(array_map('count', $rows));
    for ($j = 0; $j < $maxc; $j++) {
        if (($groupRow[$j] ?? '') !== '') {
            $grp = $groupRow[$j];
        }
        $code = str_replace(' ', '', (string) ($rows[$cr][$j] ?? ''));
        if (!preg_match('/^[ก-ฮA-Za-z]{1,2}\d{5}$/u', $code)) {
            continue;
        }
        $credit = (string) ($rows[$cr + 2][$j] ?? '');
        $cols[$j] = ['code' => $code, 'name' => (string) ($rows[$cr + 1][$j] ?? ''), 'credit' => is_numeric($credit) && (float) $credit <= 9.9 ? (string) (float) $credit : '',
            'type' => str_contains($grp, 'เพิ่มเติม') ? 2 : 1];
    }
    // คอลัมน์รหัสนักเรียน: หัวตาราง "รหัส" หรือคอลัมน์ที่ข้อมูลเป็นตัวเลข 3-7 หลักมากที่สุด
    $sc = null;
    for ($i = 0; $i <= min($cr + 3, count($rows) - 1) && $sc === null; $i++) {
        foreach ($rows[$i] as $j => $x) {
            if (!isset($cols[$j]) && preg_match('/^(รหัส|รหัสนักเรียน|รหัสนร\.?|เลขประจำตัว(นักเรียน)?)$/u', str_replace(' ', '', $x))) {
                $sc = $j;
                break;
            }
        }
    }
    if ($sc === null) {
        $cnt = [];
        foreach (array_slice($rows, $cr + 1) as $r) {
            foreach ($r as $j => $x) {
                if (!isset($cols[$j]) && preg_match('/^\d{3,7}$/', $x) && (int) $x > 100) {
                    $cnt[$j] = ($cnt[$j] ?? 0) + 1;
                }
            }
        }
        arsort($cnt);
        $sc = $cnt ? (int) array_key_first($cnt) : null;
    }
    if ($sc === null) {
        return ['cols' => [], 'vals' => [], 'warn' => ['ไม่พบคอลัมน์รหัสนักเรียน (หัวตาราง "รหัส")']];
    }
    $vals = [];
    $warn = [];
    foreach (array_slice($rows, $cr + 1, null, true) as $i => $r) {
        $code = (string) ($r[$sc] ?? '');
        if (!preg_match('/^\d{3,7}$/', $code)) {
            continue;
        }
        foreach ($cols as $j => $c) {
            $v = (string) ($r[$j] ?? '');
            $p = gr_value($v);
            if ($p === false) {
                $warn[] = 'แถวที่ '.($i + 1).' รหัส '.$code.' วิชา '.$c['code'].': "'.$v.'" ไม่ใช่คะแนน 0-100 หรือ ร/มส/มผ/ผ';
            } elseif ($p !== null) {
                $vals[$code][$c['code']] = $v;
            }
        }
    }
    return ['cols' => array_values($cols), 'vals' => $vals, 'warn' => $warn];
}

function adm_grade_room(bool $post)
{
    $terms = ge_terms();
    $ytk = (string) ($_GET['yt'] ?? yt());
    if (!isset($terms[$ytk])) {
        $ytk = yt();
    }
    [$y, $t] = array_map('intval', explode('/', $ytk));
    $rooms = room_options();
    $room = (int) ($_GET['room'] ?? 0);
    $room = isset($rooms[$room]) ? $room : 0;
    $classes = cats('class');
    $cls = (int) ($_GET['cls'] ?? 0);
    $cls = isset($classes[$cls]) ? $cls : ($room ? gr_room_class($room) : 0);
    $f = pick_form('grade_room', ['yt' => ['ภาคเรียน', $terms, $ytk], 'room' => ['ห้อง', ['' => '- เลือกห้อง -'] + $rooms, $room ?: ''], 'cls' => ['รายวิชาระดับชั้น', ['' => '- ตามห้อง -'] + $classes, $cls ?: '']]);
    $note = '<p style="width:983px;margin:0 auto 8px;text-align:left" class="gray_12">กรอกเฉพาะคะแนนรวม (เต็ม 100) ของแต่ละวิชา ระบบคิดผลการเรียนและเกรดเฉลี่ยให้อัตโนมัติ (ต่ำกว่า '.PASS_SCORE.' = 0) ใส่ ร / มส / มผ / ผ แทนคะแนนได้ — เลือกภาคเรียนย้อนหลังได้ · ช่องว่าง = ไม่เปลี่ยนข้อมูลเดิม · นำเข้าจากไฟล์ CSV หรือคัดลอกตารางจาก Excel/Google Sheets มาวาง แล้วตรวจก่อนกดบันทึก</p>';
    if (!$room) {
        return $f.$note;
    }
    $base = a_url('grade_room', '&yt='.rawurlencode($ytk).'&room='.$room.'&cls='.$cls);
    $studs = tt_room_students($room);
    $sids = array_map(fn($s) => (int) $s['id'], $studs);
    $act = (string) ($_GET['act'] ?? '');

    // ---------------------------------------------------------------- บันทึก
    if ($post && $act === 'save') {
        $ccache = [];
        $n = 0;
        $bad = 0;
        foreach ((array) ($_POST['c'] ?? []) as $ci => $c) {
            $cid = (int) ($c['id'] ?? 0);
            if ($cid && !q1('SELECT 1 x FROM {course} WHERE `id`=? AND `year`=? AND `term`=? AND `type`<>9', [$cid, $y, $t])) {
                $cid = 0;
                continue;
            }
            if (!$cid) {
                $code = mb_substr(str_replace(' ', '', trim((string) ($c['code'] ?? ''))), 0, 20);
                $name = mb_substr(trim((string) ($c['name'] ?? '')), 0, 50);
                if ($code === '') {
                    continue;
                }
                $ex = q1('SELECT `id` FROM {course} WHERE `course_code`=? AND `class`=? AND `year`=? AND `term`=? AND `type`<>9', [$code, $cls, $y, $t]);
                if ($ex) {
                    $cid = (int) $ex['id'];
                } else {
                    $type = (int) ($c['type'] ?? 1) === 2 ? 2 : 1;
                    q('INSERT INTO {course} (`course_name`,`course_code`,`teacher_id`,`class`,`period`,`credit`,`type`,`year`,`term`) VALUES (?,?,0,?,40,?,?,?,?)',
                        [$name !== '' ? $name : $code, $code, $cls, min(9.9, max(0, (float) ($c['credit'] ?? 1))), $type, $y, $t]);
                    $cid = (int) (q1('SELECT MAX(`id`) id FROM {course} WHERE `course_code`=? AND `class`=? AND `year`=? AND `term`=?', [$code, $cls, $y, $t])['id'] ?? 0);
                }
            }
            $ccache[$ci] = $cid;
        }
        $byId = [];
        foreach ($studs as $s) {
            $byId[(int) $s['id']] = $s;
        }
        foreach ((array) ($_POST['v'] ?? []) as $sid => $row) {
            $sid = (int) $sid;
            if (!isset($byId[$sid])) {
                continue;
            }
            foreach ((array) $row as $ci => $raw) {
                $cid = $ccache[$ci] ?? 0;
                if (!$cid) {
                    continue;
                }
                $p = gr_value((string) $raw);
                if ($p === null) {
                    continue;
                }
                if ($p === false) {
                    $bad++;
                    continue;
                }
                $g = q1('SELECT `id`, `midterm`, `final`, `grade` FROM {grade} WHERE `student_id`=? AND `course_id`=?', [$sid, $cid]);
                if ($p['t'] === null) { // ร / มส / มผ / ผ: เปลี่ยนเฉพาะผลการเรียน
                    if ($g) {
                        if ((string) $g['grade'] !== $p['g']) {
                            q('UPDATE {grade} SET `grade`=? WHERE `id`=?', [$p['g'], (int) $g['id']]);
                            $n++;
                        }
                    } else {
                        q('INSERT INTO {grade} (`student_id`,`course_id`,`number`,`room`,`type`,`midterm`,`final`,`grade`) VALUES (?,?,?,?,0,NULL,NULL,?)', [$sid, $cid, (int) $byId[$sid]['number'], $room, $p['g']]);
                        $n++;
                    }
                    continue;
                }
                // คะแนนรวม: ถ้าเท่าเดิมและผลการเรียนตรง ไม่แก้ (คงคะแนนแยกส่วนที่ครูบันทึกไว้)
                if ($g && $g['midterm'] !== null && $g['final'] !== null && (int) $g['midterm'] + (int) $g['final'] === $p['t'] && (string) $g['grade'] === $p['g']) {
                    continue;
                }
                // เก็บคะแนนรวมแบ่งเป็นระหว่างภาค + ปลายภาคตามสัดส่วนคะแนนสอบปลายภาคของรายวิชา (ผลรวม = คะแนนที่กรอก)
                $course = q1('SELECT * FROM {course} WHERE `id`=?', [$cid]);
                $finFull = (float) (d_exam($course, 'final')['mark'] ?? score_ratio()[2]);
                $fin = (int) round($p['t'] * max(0, min(100, $finFull)) / 100);
                $mid = $p['t'] - $fin;
                if ($g) {
                    q('UPDATE {grade} SET `midterm`=?, `final`=?, `grade`=? WHERE `id`=?', [$mid, $fin, $p['g'], (int) $g['id']]);
                    md_set('rec_split', (int) $g['id'], '', '', null);
                } else {
                    q('INSERT INTO {grade} (`student_id`,`course_id`,`number`,`room`,`type`,`midterm`,`final`,`grade`) VALUES (?,?,?,?,0,?,?,?)', [$sid, $cid, (int) $byId[$sid]['number'], $room, $mid, $fin, $p['g']]);
                }
                $n++;
            }
        }
        redirect($base.'&n='.$n.($bad ? '&bad='.$bad : ''));
    }

    // ---------------------------------------------------------------- รายวิชา (คอลัมน์) + คะแนนเดิม
    $cs = q('SELECT DISTINCT C.* FROM {course} C LEFT JOIN {grade} G ON G.`course_id`=C.`id` AND G.`student_id` IN ('.($sids ? implode(',', $sids) : '0').')'
        .' WHERE C.`year`=? AND C.`term`=? AND C.`type`<>9 AND (C.`class`=? OR G.`id` IS NOT NULL)', [$y, $t, $cls]);
    usort($cs, fn($a, $b) => [(int) $a['type'], sara_rank((string) $a['course_code']), (string) $a['course_code']] <=> [(int) $b['type'], sara_rank((string) $b['course_code']), (string) $b['course_code']]);
    $cols = [];
    foreach ($cs as $c) {
        $cols[] = ['id' => (int) $c['id'], 'code' => (string) $c['course_code'], 'name' => (string) $c['course_name'], 'credit' => (string) (float) $c['credit'], 'type' => (int) $c['type'] === 2 ? 2 : 1];
    }
    $cur = [];
    if ($cs && $sids) {
        foreach (q('SELECT `student_id`, `course_id`, `midterm`, `final`, `grade` FROM {grade} WHERE `course_id` IN ('.implode(',', array_map(fn($c) => (int) $c['id'], $cs)).') AND `student_id` IN ('.implode(',', $sids).')') as $g) {
            $gr = (string) $g['grade'];
            $v = in_array($gr, GR_TEXT, true) ? $gr : ($g['midterm'] === null && $g['final'] === null ? '' : ($gr === '' && (int) $g['midterm'] === 0 && (int) $g['final'] === 0 ? '' : (string) ((int) $g['midterm'] + (int) $g['final'])));
            $cur[(int) $g['student_id']][(int) $g['course_id']] = $v;
        }
    }

    // ---------------------------------------------------------------- ดาวน์โหลดไฟล์ตัวอย่าง (dl=blank) / ไฟล์พร้อมข้อมูลเดิม (dl=data) — รูปแบบเดียวกับที่นำเข้าได้
    if (in_array($_GET['dl'] ?? '', ['blank', 'data'], true)) {
        $withData = $_GET['dl'] === 'data';
        $xc = $cols ?: [['id' => 0, 'code' => 'ท00000', 'name' => 'ชื่อวิชา (แก้รหัส/ชื่อ/หน่วยกิตได้)', 'credit' => '1', 'type' => 1]];
        $line = fn($a) => implode(',', array_map(fn($v) => '"'.str_replace('"', '""', (string) $v).'"', $a))."\r\n";
        $pad = ['', '', '', ''];
        $grp = [];
        $last = null;
        foreach ($xc as $c) {
            $grp[] = $c['type'] !== $last ? (COURSE_TYPES[$c['type']] ?? '') : '';
            $last = $c['type'];
        }
        $out = $line(array_merge(['ผลการเรียน ห้อง '.($rooms[$room] ?? '').' ภาคเรียนที่ '.$t.'/'.$y, '', '', ''], $grp))
            .$line(array_merge(['เลขที่', 'รหัส', 'ชื่อ', 'สกุล'], array_column($xc, 'code')))
            .$line(array_merge($pad, array_column($xc, 'name')))
            .$line(array_merge($pad, array_column($xc, 'credit')))
            .$line(array_merge($pad, array_fill(0, count($xc), '100')));
        foreach ($studs as $st) {
            $nm = preg_split('/\s+/u', trim((string) $st['name']), 2);
            $r = [(string) ($st['number'] ?: ''), (string) $st['code'], $nm[0] ?? '', $nm[1] ?? ''];
            foreach ($xc as $c) {
                $r[] = $withData && $c['id'] ? ($cur[(int) $st['id']][$c['id']] ?? '') : '';
            }
            $out .= $line($r);
        }
        $fn = 'scores_'.$y.'-'.$t.'_room'.$room.($withData ? '_data' : '_template').'.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="'.$fn.'"');
        header('Cache-Control: no-store');
        echo "\xEF\xBB\xBF".$out;
        return null;
    }

    // ---------------------------------------------------------------- นำเข้า (เติมลงตาราง ยังไม่บันทึก)
    $imp = [];
    $impMsg = '';
    if ($post && $act === 'import') {
        $text = (string) ($_POST['paste'] ?? '');
        if (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
            $text = (string) file_get_contents($_FILES['file']['tmp_name']);
            if (str_starts_with($text, "PK\x03\x04")) { // Excel .xlsx
                $text = implode("\n", array_map(fn($r) => implode("\t", str_replace(["\t", "\n"], ' ', $r)), xlsx_rows($text) ?? []));
            }
        }
        $r = gr_parse($text);
        $codeIdx = [];
        foreach ($cols as $i => $c) {
            $codeIdx[$c['code']] ??= $i;
        }
        $newc = 0;
        foreach ($r['cols'] as $c) {
            if (!isset($codeIdx[$c['code']])) {
                $cols[] = ['id' => 0] + $c;
                $codeIdx[$c['code']] = count($cols) - 1;
                $newc++;
            }
        }
        $byCode = [];
        foreach ($studs as $s) {
            $byCode[(string) $s['code']] = (int) $s['id'];
        }
        $miss = [];
        $cells = 0;
        foreach ($r['vals'] as $code => $vs) {
            if (!isset($byCode[(string) $code])) {
                $miss[] = $code;
                continue;
            }
            foreach ($vs as $cc => $v) {
                $imp[$byCode[(string) $code]][$codeIdx[$cc]] = $v;
                $cells++;
            }
        }
        $warn = array_merge($r['warn'], $miss ? ['ไม่พบรหัสนักเรียนในห้องนี้: '.implode(', ', $miss)] : []);
        $impMsg = msg_box('อ่านข้อมูลแล้ว: '.count($r['cols']).' รายวิชา'.($newc ? ' (รายวิชาใหม่ในภาคเรียนนี้ '.$newc.' วิชา จะสร้างให้เมื่อบันทึก)' : '').', '.count($r['vals']).' คน, '.$cells.' ช่องคะแนน — ช่องที่นำเข้าแสดงพื้นสีเหลือง ตรวจแล้วกด "บันทึกคะแนน"'
            .($warn ? '<br><span style="color:#c0392b">'.implode('<br>', array_map('h', array_slice($warn, 0, 15))).(count($warn) > 15 ? '<br>… อีก '.(count($warn) - 15).' รายการ' : '').'</span>' : ''), !$warn);
    }
    $msg = isset($_GET['n']) ? msg_box('บันทึกแล้ว '.(int) $_GET['n'].' ช่อง'.(isset($_GET['bad']) ? ' (ข้ามค่าที่ไม่ถูกต้อง '.(int) $_GET['bad'].' ช่อง)' : '')) : '';

    // ---------------------------------------------------------------- ตาราง
    $th1 = '<tr><th rowspan="3" class="gr-s">เลขที่</th><th rowspan="3" class="gr-s">รหัส</th><th rowspan="3" class="gr-n">ชื่อ - สกุล</th>';
    $th2 = '<tr>';
    $th3 = '<tr>';
    $grpRow = '';
    $lastT = null;
    $span = 0;
    $flushGrp = function () use (&$grpRow, &$lastT, &$span) {
        if ($span) {
            $grpRow .= '<th colspan="'.$span.'" class="gr-g">'.h(COURSE_TYPES[$lastT] ?? '').'</th>';
        }
    };
    foreach ($cols as $i => $c) {
        if ($c['type'] !== $lastT) {
            $flushGrp();
            $lastT = $c['type'];
            $span = 0;
        }
        $span++;
        $hid = '<input type="hidden" name="c['.$i.'][id]" value="'.(int) $c['id'].'"/><input type="hidden" name="c['.$i.'][code]" value="'.h($c['code']).'"/><input type="hidden" name="c['.$i.'][name]" value="'.h($c['name']).'"/><input type="hidden" name="c['.$i.'][type]" value="'.(int) $c['type'].'"/>';
        $th2 .= '<th class="gr-c'.($c['id'] ? '' : ' gr-new').'" title="'.h($c['name']).'">'.h($c['code']).'<div class="gr-cn">'.h($c['name']).'</div>'.$hid.'</th>';
        $th3 .= '<th class="gr-c">'.($c['id'] ? '<span class="gr-cr" data-c="'.$i.'">'.h($c['credit']).'</span><input type="hidden" name="c['.$i.'][credit]" value="'.h($c['credit']).'"/>'
            : '<input type="text" class="gr-crin" data-c="'.$i.'" name="c['.$i.'][credit]" value="'.h($c['credit'] !== '' ? $c['credit'] : '1').'" title="หน่วยกิต (รายวิชาใหม่)"/>').'</th>';
    }
    $flushGrp();
    $th1 .= $grpRow.'<th colspan="3" class="gr-g">สรุป</th></tr>';
    $th2 .= '<th rowspan="2" class="gr-c">รวม</th><th rowspan="2" class="gr-c">ร้อยละ</th><th rowspan="2" class="gr-c">เกรดเฉลี่ย</th></tr>';
    $th3 .= '</tr>';
    $body = '';
    foreach ($studs as $s) {
        $sid = (int) $s['id'];
        $body .= '<tr data-s="'.$sid.'"><td class="c">'.h((string) ($s['number'] ?: '-')).'</td><td class="c">'.h($s['code']).'</td><td style="white-space:nowrap">'.h($s['name']).'</td>';
        foreach ($cols as $i => $c) {
            $old = $c['id'] ? ($cur[$sid][$c['id']] ?? '') : '';
            $isImp = isset($imp[$sid][$i]);
            $v = $isImp ? $imp[$sid][$i] : $old;
            $body .= '<td class="c'.($isImp && $v !== $old ? ' gr-imp' : '').'"><input type="text" class="gi" name="v['.$sid.']['.$i.']" value="'.h($v).'" data-c="'.$i.'" maxlength="5" autocomplete="off"/><div class="gg"></div></td>';
        }
        $body .= '<td class="c gr-sum"></td><td class="c gr-pc"></td><td class="c gr-gpa"></td></tr>';
    }
    if (!$studs) {
        $body = '<tr><td colspan="'.(count($cols) + 6).'" class="c">ไม่มีนักเรียนในห้องนี้</td></tr>';
    }
    $scale = json_encode(array_map(fn($x) => [(int) $x[0], (string) $x[1]], grade_scale()));
    $css = '<style>.gr-wrap{width:983px;margin:0 auto;overflow-x:auto;text-align:left}.gr-t{border-collapse:collapse;background:#fff;font-size:12px}.gr-t th,.gr-t td{border:1px solid #bbb;padding:2px 3px}'
        .'.gr-t th{background:#e8f1f8;font-weight:normal}.gr-g{background:#cfe2f0!important;font-weight:bold!important}.gr-c{min-width:50px}.gr-cn{font-size:10px;color:#555;max-width:70px;overflow:hidden;white-space:nowrap;text-overflow:ellipsis}'
        .'.gr-new{background:#FDEBD0!important}.gr-t td.c{text-align:center}.gi{width:40px;height:22px;text-align:center;font-size:13px;border:1px solid #ccc;border-radius:3px}.gi.bad{border-color:#e74c3c;background:#fdecea}'
        .'.gg{font-size:10px;color:#1F618D;height:12px;line-height:12px}.gr-imp{background:#FFF7C2}.gr-crin{width:34px;height:20px;text-align:center}.gr-sum,.gr-pc,.gr-gpa{font-weight:bold;background:#f7f9fb}'
        .'.gr-box{width:983px;margin:0 auto 10px;text-align:left;border:1px solid #ddd;background:#fff;padding:8px 10px;box-sizing:border-box}</style>';
    $addCol = '<details class="gr-box"><summary style="cursor:pointer;color:#1F618D">+ เพิ่มรายวิชา (คอลัมน์) ที่ยังไม่มีในภาคเรียนนี้</summary><div style="padding-top:6px">รหัสวิชา <input type="text" id="grNc" style="width:80px"/> ชื่อวิชา <input type="text" id="grNn" style="width:200px"/> หน่วยกิต <input type="text" id="grNk" value="1" style="width:40px"/> '
        .'<select id="grNt"><option value="1">พื้นฐาน</option><option value="2">เพิ่มเติม</option></select> <button type="button" onclick="grAdd()">เพิ่มคอลัมน์</button> <span class="gray_12">รายวิชาจะถูกสร้างในภาคเรียนนี้ ระดับชั้น '.h($classes[$cls] ?? '-').' เมื่อกดบันทึก</span></div></details>';
    $impBox = '<details class="gr-box" open><summary style="cursor:pointer;color:#1F618D">นำเข้าคะแนนทั้งห้องจากไฟล์ / วางจาก Excel</summary>'
        .'<form method="post" enctype="multipart/form-data" action="'.h($base.'&act=import').'" style="padding-top:6px"><div class="gray_12">รูปแบบเดียวกับตารางสรุปผลการเรียนรายห้อง: แถวรหัสวิชา (เช่น ท31101) แถวถัดไปเป็นชื่อวิชาและหน่วยกิต, แถวบนสุดเป็นกลุ่ม พื้นฐาน/เพิ่มเติม, มีคอลัมน์ "รหัส" (รหัสนักเรียน) — คอลัมน์อื่น เช่น ชื่อ เลขประจำตัวประชาชน รวม ร้อยละ เกรดเฉลี่ย ระบบไม่ใช้</div>'
        .'<div style="margin:6px 0"><a href="'.h($base.'&dl=blank').'"><i class="fa fa-download"></i> ไฟล์ตัวอย่าง (รายชื่อห้องนี้ + รายวิชา ยังไม่มีคะแนน)</a> &nbsp;|&nbsp; <a href="'.h($base.'&dl=data').'" style="color:#1E8449"><i class="fa fa-download"></i> ไฟล์พร้อมคะแนนเดิมในระบบ (แก้แล้วนำเข้าเพื่ออัปเดต)</a></div>'
        .'<div style="margin:6px 0">ไฟล์ Excel / CSV <input type="file" name="file" accept=".xlsx,.csv,.txt,.tsv"/> หรือคัดลอกตารางทั้งหมด (รวมหัวตาราง) มาวางด้านล่าง</div><textarea name="paste" style="width:100%;height:90px;font-size:12px" placeholder="วางข้อมูลจาก Excel / Google Sheets ที่นี่"></textarea>'
        .'<div style="margin-top:6px"><input type="submit" value="อ่านข้อมูลใส่ตาราง (ยังไม่บันทึก)" class="general radius"/></div></form></details>';
    $js = '<script>(function(){var SC='.$scale.',PS='.PASS_SCORE.',TX=["ร","มส","มผ","ผ"];function th(v){return String(v).replace(/[๐-๙]/g,function(d){return "๐๑๒๓๔๕๖๗๘๙".indexOf(d)})}'
        .'function gOf(t){if(t<PS)return "0";for(var i=0;i<SC.length;i++)if(t>=SC[i][0])return SC[i][1];return "0"}'
        .'function cr(i){var e=document.querySelector(".gr-cr[data-c=\'"+i+"\'],.gr-crin[data-c=\'"+i+"\']");if(!e)return 0;var v=parseFloat(e.value!==undefined&&e.tagName==="INPUT"?e.value:e.textContent);return isNaN(v)?0:v}'
        .'function row(tr){var s=0,n=0,cs=0,gs=0;tr.querySelectorAll("input.gi").forEach(function(e){var v=th(e.value.trim()),g="",ok=true;if(v===""){}else if(TX.indexOf(v)>=0){g=v}else if(/^\\d+(\\.\\d+)?$/.test(v)&&+v<=100){var t=Math.round(+v);g=gOf(t);s+=t;n++;var c=cr(e.dataset.c);if(c>0){cs+=c;gs+=c*parseFloat(g)}}else ok=false;'
        .'e.classList.toggle("bad",!ok);e.nextElementSibling.textContent=g});tr.querySelector(".gr-sum").textContent=n?s:"";tr.querySelector(".gr-pc").textContent=n?(s/n).toFixed(2):"";tr.querySelector(".gr-gpa").textContent=cs?(gs/cs).toFixed(2):""}'
        .'function all(){document.querySelectorAll(".gr-t tr[data-s]").forEach(row)}document.addEventListener("input",function(e){if(e.target.classList.contains("gi")){row(e.target.closest("tr"))}else if(e.target.classList.contains("gr-crin"))all()});'
        .'document.addEventListener("keydown",function(e){var t=e.target;if(!t.classList||!t.classList.contains("gi"))return;var td=t.closest("td"),tr=td.parentNode,ix=[].indexOf.call(tr.children,td),nx=null;'
        .'if(e.key==="Enter"||e.key==="ArrowDown"){nx=tr.nextElementSibling}else if(e.key==="ArrowUp"){nx=tr.previousElementSibling}if(nx){var c=nx.children[ix];var q=c&&c.querySelector("input.gi");if(q){e.preventDefault();q.focus();q.select()}}else if(e.key==="Enter")e.preventDefault()});'
        .'window.grAdd=function(){var c=document.getElementById("grNc").value.trim(),n=document.getElementById("grNn").value.trim(),k=document.getElementById("grNk").value.trim()||"1",ty=document.getElementById("grNt").value;if(!/^[ก-ฮA-Za-z]{1,2}\\s?\\d{5}$/.test(c)){alert("รหัสวิชาไม่ถูกต้อง เช่น ท31101");return}'
        .'var t=document.querySelector(".gr-t"),i=t.querySelectorAll("tr")[1].querySelectorAll("th.gr-c").length-1+100*(window.grN=(window.grN||0)+1);var r=t.querySelectorAll("tr");var esc=function(s){return s.replace(/[&<>"]/g,function(m){return{"&":"&amp;","<":"&lt;",">":"&gt;","\\"":"&quot;"}[m]})};'
        .'r[0].querySelector("th.gr-g:last-child").insertAdjacentHTML("beforebegin","<th class=\\"gr-g\\">"+(ty==="2"?"เพิ่มเติม":"พื้นฐาน")+"</th>");'
        .'r[1].querySelector("th[rowspan]:nth-last-child(3)").insertAdjacentHTML("beforebegin","<th class=\\"gr-c gr-new\\">"+esc(c)+"<div class=\\"gr-cn\\">"+esc(n)+"</div><input type=hidden name=\\"c["+i+"][id]\\" value=0><input type=hidden name=\\"c["+i+"][code]\\" value=\\""+esc(c)+"\\"><input type=hidden name=\\"c["+i+"][name]\\" value=\\""+esc(n)+"\\"><input type=hidden name=\\"c["+i+"][type]\\" value=\\""+ty+"\\"></th>");'
        .'r[2].insertAdjacentHTML("beforeend","<th class=\\"gr-c\\"><input type=text class=\\"gr-crin\\" data-c=\\""+i+"\\" name=\\"c["+i+"][credit]\\" value=\\""+esc(k)+"\\"></th>");'
        .'t.querySelectorAll("tr[data-s]").forEach(function(tr){tr.querySelector(".gr-sum").insertAdjacentHTML("beforebegin","<td class=\\"c\\"><input type=text class=\\"gi\\" name=\\"v["+tr.dataset.s+"]["+i+"]\\" data-c=\\""+i+"\\" maxlength=5 autocomplete=off><div class=\\"gg\\"></div></td>")});'
        .'["grNc","grNn"].forEach(function(x){document.getElementById(x).value=""})};all()})();</script>';
    $table = '<form method="post" action="'.h($base.'&act=save').'"><div class="gr-wrap"><table class="gr-t">'.$th1.$th2.$th3.$body.'</table></div>'
        .'<div style="width:983px;margin:10px auto;text-align:center"><input type="submit" value="บันทึกคะแนน" class="general radius" style="height:32px;font-size:15px;padding:0 24px"/> <span class="gray_12">ช่องว่าง = ไม่เปลี่ยนข้อมูลเดิม</span></div></form>';
    $title = '<p style="width:983px;margin:0 auto 6px;text-align:left;font-size:15px"><b>ผลการเรียน ห้อง '.h($rooms[$room]).' ภาคเรียนที่ '.$t.' ปีการศึกษา '.$y.'</b> — '.count($studs).' คน, '.count($cols).' รายวิชา</p>';
    return $css.$f.$note.$msg.$impMsg.$impBox.$addCol.$title.$table.$js;
}
