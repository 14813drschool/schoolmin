<?php
/**
 * mis/app/gradeedit.php
 * - GPAX แยกช่วงชั้น (ม.ต้น / ม.ปลาย) ไม่นำผลการเรียนต่างช่วงชั้นมารวมกัน
 * - บันทึกผลการเรียนรายบุคคล (ทุกวิชาในภาคเรียนที่เลือก ย้อนหลังได้) สำหรับผู้ดูแลระบบและฝ่ายวิชาการ
 */
defined('MIS') or exit;

const LEVEL_NAME = ['p' => 'ประถมศึกษา', 'j' => 'มัธยมศึกษาตอนต้น', 's' => 'มัธยมศึกษาตอนปลาย'];
const LEVEL_SHORT = ['p' => 'ป.', 'j' => 'ม.ต้น', 's' => 'ม.ปลาย'];

/** ช่วงชั้นของระดับชั้น: p = ประถม, j = ม.1-3, s = ม.4-6, '' = ไม่ทราบ */
function class_level($class): string
{
    $c = class_short($class);
    if (preg_match('/^ม\.(\d+)/u', $c, $m)) {
        return (int) $m[1] <= 3 ? 'j' : 's';
    }
    return preg_match('/^ป\./u', $c) ? 'p' : '';
}

/** ช่วงชั้นของผลการเรียน 1 รายการ (ตามระดับชั้นของรายวิชา) */
function grade_level(array $g): string
{
    return class_level($g['cclass'] ?? 0);
}

/** GPAX แยกตามช่วงชั้น [ช่วงชั้น => GPAX] เฉพาะช่วงชั้นที่มีผลการเรียน (ผลการเรียนที่ไม่ทราบช่วงชั้นใช้ key '') */
function gpax_levels(array $grades): array
{
    $by = [];
    foreach ($grades as $g) {
        if ((int) ($g['ctype'] ?? 1) === 9) {
            continue;
        }
        $by[grade_level($g)][] = $g;
    }
    $o = [];
    foreach (['p', 'j', 's', ''] as $k) {
        if (isset($by[$k]) && ($v = gpa_of($by[$k])) !== null) {
            $o[$k] = $v;
        }
    }
    return $o;
}

/** GPAX ของช่วงชั้นปัจจุบันของนักเรียน (ไม่ปนกับช่วงชั้นอื่น) */
function gpax_current(array $grades, $class): ?float
{
    $lv = class_level($class);
    if ($lv === '') {
        return gpa_of($grades);
    }
    return gpa_of(array_filter($grades, fn($g) => in_array(grade_level($g), [$lv, ''], true)));
}

/** แถวสรุป GPAX ท้ายตาราง: แยก ม.ต้น / ม.ปลาย เมื่อมีผลการเรียนทั้งสองช่วงชั้น */
function gpax_rows(array $grades, int $colspan, string $cellAttr = 'class="c"'): string
{
    $lv = gpax_levels($grades);
    $real = array_filter($lv, fn($k) => $k !== '', ARRAY_FILTER_USE_KEY);
    if (count($real) <= 1) {
        $v = gpa_of(array_filter($grades, fn($g) => (int) ($g['ctype'] ?? 1) !== 9));
        return '<tr><td colspan="'.$colspan.'" style="text-align:right"><b>ผลการเรียนเฉลี่ยสะสม (GPAX)'.($real ? ' '.LEVEL_SHORT[array_key_first($real)] : '').'</b></td><td '.$cellAttr.'><b>'.($v === null ? '-' : number_format($v, 2)).'</b></td></tr>';
    }
    $o = '';
    foreach ($real as $k => $v) {
        $o .= '<tr><td colspan="'.$colspan.'" style="text-align:right"><b>ผลการเรียนเฉลี่ยสะสม (GPAX) ระดับ'.LEVEL_NAME[$k].'</b></td><td '.$cellAttr.'><b>'.number_format($v, 2).'</b></td></tr>';
    }
    return $o;
}

/* ================================================================ บันทึกผลการเรียนรายบุคคล */

/** ปีการศึกษา/ภาคเรียนที่มีรายวิชาในระบบ + ภาคเรียนปัจจุบัน */
function ge_terms(): array
{
    $o = [];
    foreach (q('SELECT DISTINCT `year`, `term` FROM {course} ORDER BY `year` DESC, `term` DESC') as $r) {
        $o[(int) $r['year'].'/'.(int) $r['term']] = 'ภาคเรียนที่ '.(int) $r['term'].' ปีการศึกษา '.(int) $r['year'];
    }
    [$y, $t] = array_map('intval', explode('/', yt()));
    for ($yy = $y; $yy >= $y - 6; $yy--) {
        foreach ([2, 1] as $tt) {
            $o[$yy.'/'.$tt] ??= 'ภาคเรียนที่ '.$tt.' ปีการศึกษา '.$yy;
        }
    }
    uksort($o, fn($a, $b) => strcmp($b, $a));
    return $o;
}

function adm_grade_edit(bool $post)
{
    $sid = (int) ($_GET['student'] ?? 0);
    $terms = ge_terms();
    $ytk = (string) ($_GET['yt'] ?? yt());
    if (!isset($terms[$ytk])) {
        $ytk = yt();
    }
    [$y, $t] = array_map('intval', explode('/', $ytk));
    $f = pick_form('grade_edit', ['student' => ['นักเรียน', ['' => '- เลือกนักเรียน -'] + student_options(), $sid], 'yt' => ['ภาคเรียน', $terms, $ytk]]);
    $note = '<p style="width:983px;margin:0 auto 8px;text-align:left" class="gray_12">บันทึก/แก้ไขผลการเรียนของนักเรียนรายบุคคลทุกรายวิชาในภาคเรียนที่เลือก (ย้อนหลังได้) — ระบบคิดผลการเรียนให้อัตโนมัติจากคะแนนรวมเหมือนหน้าบันทึกผลการเรียนของครู (รวมต่ำกว่า 50 = 0) เว้นคะแนนว่างทั้งสองช่อง = ยังไม่มีผลการเรียน — กด "รายหน่วย" เพื่อดู/แก้คะแนนรายหน่วยของรายวิชานั้น, กิจกรรมพัฒนาผู้เรียนบันทึกเป็นชั่วโมงเข้าร่วมเหมือนหน้าครู</p>';
    if (!$sid || !($s = student_head($sid))) {
        return $f.$note;
    }
    $act = (string) ($_GET['act'] ?? '');
    if ($post && $act === 'save') {
        foreach ((array) ($_POST['g'] ?? []) as $gid => $d) {
            $gid = (int) $gid;
            $row = q1('SELECT G.`id`, G.`midterm`, G.`final`, G.`grade`, C.`type`, C.`period`, C.`course_code`, C.`year`, C.`term` FROM {grade} G JOIN {course} C ON C.`id`=G.`course_id` WHERE G.`id`=? AND G.`student_id`=? AND C.`year`=? AND C.`term`=?', [$gid, $sid, $y, $t]);
            if (!$row) {
                continue;
            }
            if (!empty($d['del'])) {
                if ($g = q1('SELECT `course_id` FROM {grade} WHERE `id`=?', [$gid])) {
                    auto_enroll_out((int) $g['course_id'], $sid); // ถอนออกแล้ว ระบบจะไม่ลงทะเบียนให้ซ้ำ
                }
                q('DELETE FROM {grade} WHERE `id`=?', [$gid]);
                md_set('tscore', $gid, '', '', null);
                md_set('rec_split', $gid, '', '', null);
                continue;
            }
            // กิจกรรมพัฒนาผู้เรียน: บันทึกชั่วโมงเข้าร่วม + ไม่ผ่านการปฏิบัติ เหมือนหน้าบันทึกผลกิจกรรมของครู
            if ((int) $row['type'] === 9) {
                if (!isset($d['hr'])) {
                    continue;
                }
                $v = trim((string) $d['hr']);
                if ($v !== '' && !is_numeric($v)) {
                    continue;
                }
                $hr = $v === '' ? '' : (string) max(0, min(999, round((float) $v, 1)));
                $fail = !empty($d['fail']);
                if ($hr === (string) (act_hours([$gid])[$gid] ?? '') && $fail === (md_get('act_fail', $gid) !== null)) {
                    continue; // ไม่เปลี่ยน: คงผลเดิม
                }
                md_set('act_hr', $gid, '', '', $hr !== '' ? $hr : null);
                md_set('act_fail', $gid, '', '', $fail ? '1' : null);
                $res = act_result($hr, (int) $row['period'], $fail);
                q('UPDATE {grade} SET `grade`=? WHERE `id`=?', [$res !== '' ? $res : null, $gid]);
                continue;
            }
            // 3 ช่องเหมือนหน้าครู: คะแนนเก็บ (รายหน่วย) + กลางภาค = midterm, ปลายภาค = final, เก็บแยกไว้ใน rec_split (u|m)
            $ru = trim((string) ($d['unit'] ?? ''));
            $rm = trim((string) ($d['mid'] ?? ''));
            $rf = trim((string) ($d['fin'] ?? ''));
            if (($ru !== '' && !is_numeric($ru)) || ($rm !== '' && !is_numeric($rm)) || ($rf !== '' && !is_numeric($rf))) {
                continue;
            }
            // คะแนนรายหน่วย (เปิดดูรายหน่วยแล้วแก้): บันทึกคะแนนรายภาระงานเหมือนหน้าครู คะแนนเก็บ = ผลรวม
            $tsx = false;
            if (!empty($d['tsx']) && ($units = d_units($row))) {
                $sc = [];
                $usum = 0.0;
                foreach ($units as $un => $u) {
                    foreach ($u['tasks'] as $tn => $tk) {
                        $tv = trim((string) ($_POST['ts'][$gid][$un.'.'.$tn] ?? ''));
                        if ($tv !== '' && is_numeric($tv)) {
                            $tv = max(0, min((float) $tk['mark'] ?: 100, (float) $tv));
                            $sc[$un.'.'.$tn] = $tv;
                            $usum += $tv;
                        }
                    }
                }
                md_set('tscore', $gid, '', '', $sc ? json_encode($sc) : null);
                $ru = $sc ? (string) round($usum, 2) : '';
                $tsx = true;
            }
            [$ou, $om] = ge_split($gid, $row);
            $of = ge_blank($row) || $row['final'] === null ? '' : (string) (int) $row['final'];
            $nz = fn($v) => $v === '' ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
            $examsDone = $rm !== '' && $rf !== '';
            if (!$tsx && $nz($ru) === $nz($ou) && $nz($rm) === $nz($om) && $nz($rf) === $nz($of) && ($examsDone || (string) $row['grade'] === '')) {
                continue; // คะแนนไม่เปลี่ยน: คงผลการเรียนเดิม (รวม ร / มส / ผลแก้ตัว)
            }
            if (empty($d['locked']) || $tsx) {
                md_set('rec_split', $gid, '', '', $ru === '' && $rm === '' ? null : $nz($ru).'|'.$nz($rm));
            }
            // ช่องว่าง = ยังไม่มีคะแนน (เก็บเป็นค่าว่างแบบหน้าครู ไม่ใช่ 0)
            $midterm = $ru === '' && $rm === '' ? null : max(0, min(100, (int) round((float) $ru + (float) $rm)));
            $fin = $rf === '' ? null : max(0, min(100, (int) round((float) $rf)));
            $g = ge_auto_grade($ru, $rm, $rf, (int) $row['type']);
            q('UPDATE {grade} SET `midterm`=?, `final`=?, `grade`=? WHERE `id`=?', [$midterm, $fin, $g === '' ? null : $g, $gid]);
        }
        admin_done('grade_edit', '&student='.$sid.'&yt='.rawurlencode($ytk));
    }
    if ($post && $act === 'add') {
        $cid = (int) ($_POST['course'] ?? 0);
        if (!$cid && trim((string) ($_POST['code'] ?? '')) !== '' && trim((string) ($_POST['name'] ?? '')) !== '') {
            // เพิ่มรายวิชาใหม่ในภาคเรียนนั้น (กรณีบันทึกย้อนหลังที่ยังไม่มีรายวิชาในระบบ)
            $type = isset(COURSE_TYPES[(int) ($_POST['type'] ?? 1)]) ? (int) $_POST['type'] : 1;
            $class = (int) ($_POST['class'] ?? $s['class']);
            $code = mb_substr(trim((string) $_POST['code']), 0, 20);
            $ex = q1('SELECT `id` FROM {course} WHERE `course_code`=? AND `class`=? AND `year`=? AND `term`=?', [$code, $class, $y, $t]);
            if ($ex) {
                $cid = (int) $ex['id'];
            } else {
                q('INSERT INTO {course} (`course_name`,`course_code`,`teacher_id`,`class`,`period`,`credit`,`type`,`year`,`term`) VALUES (?,?,0,?,?,?,?,?,?)',
                    [mb_substr(trim((string) $_POST['name']), 0, 50), $code, $class, $type === 9 ? 20 : 40, min(9.9, max(0, (float) ($_POST['credit'] ?? 1))), $type, $y, $t]);
                $cid = (int) (q1('SELECT MAX(`id`) id FROM {course} WHERE `course_code`=? AND `year`=? AND `term`=?', [$code, $y, $t])['id'] ?? 0);
            }
        }
        if ($cid && q1('SELECT 1 x FROM {course} WHERE `id`=? AND `year`=? AND `term`=?', [$cid, $y, $t]) && !q1('SELECT 1 x FROM {grade} WHERE `student_id`=? AND `course_id`=?', [$sid, $cid])) {
            q('INSERT INTO {grade} (`student_id`,`course_id`,`number`,`room`,`type`,`midterm`,`final`,`grade`) VALUES (?,?,?,?,0,0,0,?)', [$sid, $cid, (int) $s['number'], (int) $s['room'], '']);
        }
        admin_done('grade_edit', '&student='.$sid.'&yt='.rawurlencode($ytk));
    }
    $gs = act_sort(q('SELECT G.*, C.`course_code`, C.`course_name`, C.`credit`, C.`type` ctype, C.`class` cclass, C.`year`, C.`term`, C.`period` FROM {grade} G JOIN {course} C ON C.`id`=G.`course_id` WHERE G.`student_id`=? AND C.`year`=? AND C.`term`=? ORDER BY C.`type`, C.`course_code`', [$sid, $y, $t]));
    usort($gs, fn($a, $b) => [(int) $a['ctype'], sara_rank((string) $a['course_code']), (string) $a['course_code']] <=> [(int) $b['ctype'], sara_rank((string) $b['course_code']), (string) $b['course_code']]);
    $base = a_url('grade_edit', '&student='.$sid.'&yt='.rawurlencode($ytk));
    $rows = '';
    $maxs = null;
    // กิจกรรม: ชั่วโมงเข้าร่วม / ไม่ผ่านการปฏิบัติ (ข้อมูลเดียวกับหน้าบันทึกผลกิจกรรมของครู)
    $actGids = array_map(fn($g) => (int) $g['id'], array_filter($gs, fn($g) => (int) $g['ctype'] === 9));
    $actHr = act_hours($actGids);
    $actFail = [];
    foreach ($actGids ? md_rows('act_fail', $actGids) : [] as $r) {
        $actFail[(int) $r['r1']] = true;
    }
    foreach ($gs as $i => $g) {
        $gid = (int) $g['id'];
        if ((int) $g['ctype'] === 9) {
            if (($grp ?? null) !== 9) {
                $grp = 9;
                $rows .= group_row(GROUP_TITLES[9], 11)
                    .'<tr><th class="b">ที่</th><th class="b">รหัสกิจกรรม</th><th class="b">กิจกรรม</th><th class="b">ประเภท</th><th class="b">เวลาเรียน (ชม.)</th><th class="b" colspan="2">เวลาเข้าร่วม (ชั่วโมง)</th>'
                    .'<th class="b">ไม่ผ่านการปฏิบัติ</th><th class="b">ร้อยละ</th><th class="b">ผลการประเมิน</th><th class="b">ลบ</th></tr>';
            }
            $full = (int) $g['period'];
            $hr = (string) ($actHr[$gid] ?? '');
            $res = (string) $g['grade'];
            $rows .= '<tr id="gr'.$gid.'" class="ge-act" data-full="'.$full.'"><td class="c">'.($i + 1).'</td><td class="c">'.h($g['course_code']).'</td><td>'.h($g['course_name']).'</td><td class="c">'.h(COURSE_TYPES[9]).'</td><td class="c">'.($full > 0 ? $full : '<b style="color:#C0392B" title="ยังไม่ได้กำหนดชั่วโมงเต็ม (ผลจะเป็น ผ ทุกคนที่มีชั่วโมง) — กำหนดที่ หลักสูตร > กิจกรรมพัฒนาผู้เรียน">0 ⚠</b>').'</td>'
                .'<td class="c" colspan="2"><input type="text" name="g['.$gid.'][hr]" value="'.h($hr).'" class="rec-in ge-hr" data-max="999" inputmode="decimal" autocomplete="off" style="width:60px" maxlength="5"/></td>'
                .'<td class="c"><input type="checkbox" name="g['.$gid.'][fail]" value="1" class="ge-fail"'.(isset($actFail[$gid]) ? ' checked' : '').' style="width:auto;height:auto"/></td>'
                .'<td class="c sum ge-pc">'.($hr !== '' && $full ? number_format((float) $hr * 100 / $full, 0) : '').'</td>'
                .'<td class="c sum"><b class="ge-ar '.($res === 'มผ' ? 'bad' : 'ok').'">'.h($res).'</b></td>'
                .'<td class="c fix"><label title="ลบกิจกรรมนี้ออกจากผลการเรียนของนักเรียน" style="font:12px Tahoma;cursor:pointer"><input type="checkbox" name="g['.$gid.'][del]" value="1"/> ลบ</label></td></tr>';
            continue;
        }
        $blank = ge_blank($g);
        [$rwU, $rwM, $rwF] = score_ratio();
        $finMax = function_exists('d_exam') ? (float) (d_exam($g, 'final')['mark'] ?? $rwF) : (float) $rwF;
        $midMax = function_exists('d_exam') ? (float) (d_exam($g, 'mid')['mark'] ?? $rwM) : (float) $rwM;
        $unitMax = max(0, 100 - $finMax - $midMax);
        // รายวิชาที่ออกแบบหน่วยและครูบันทึกคะแนนรายหน่วยแล้ว: คะแนนเก็บคิดจากหน้าครู (แก้ไขที่หน้าครู)
        $ts = function_exists('task_scores') ? (task_scores([$gid])[$gid] ?? []) : [];
        $units = function_exists('d_units') ? d_units($g) : [];
        $lockU = $ts && $units;
        [$uOld, $mOld] = ge_split($gid, $g);
        if ($lockU) {
            $uOld = (string) array_sum(array_map('floatval', array_filter($ts, 'is_numeric')));
        }
        $maxs ??= [$unitMax, $midMax, $finMax];
        $num = fn($k, $v, $mx, $ro = false) => '<input type="text" name="g['.$gid.']['.$k.']" value="'.h((string) $v).'" data-max="'.h((string) $mx).'" class="rec-in ge-n" inputmode="decimal" autocomplete="off"'
            .($ro ? ' readonly style="background:#f2f2f2" title="คะแนนเก็บคิดจากคะแนนรายหน่วยที่ครูบันทึก แก้ไขได้ที่หน้าบันทึกผลการเรียนของครู"' : '').'/>';
        $gt = (string) $g['grade'];
        if (!$blank && ($g['final'] === null || ($mOld === '' && md_get('rec_split', $gid) !== null)) && !in_array($gt, ['มส'], true)) {
            $gt = ''; // ยังสอบกลางภาค/ปลายภาคไม่ครบ = ยังไม่แสดงเกรด
        }
        $tot = (int) $g['midterm'] + (int) $g['final'];
        $bad = in_array($gt, ['0', 'ร', 'มส', 'มผ'], true);
        // หัวหมวดแบบหน้าบันทึกผลการเรียนของครู: หมวดวิชาบังคับ / หมวดวิชาเลือก / หมวดกิจกรรมพัฒนาผู้เรียน
        if (($grp ?? null) !== (int) $g['ctype']) {
            $grp = (int) $g['ctype'];
            $rows .= group_row(GROUP_TITLES[$grp] ?? 'หมวดวิชาอื่น ๆ', 11);
        }
        // ดูรายหน่วย: แท็บหน่วยการเรียนรู้แบบหน้าบันทึกผลการเรียนของครู (เปิดได้ทีละรายวิชา)
        $udBtn = '';
        $ud = '';
        if ($units) {
            $udBtn = '<a href="javascript:void(0)" class="ge-udb" data-g="'.$gid.'" onclick="geUd('.$gid.')"><i class="fa fa-th-list"></i> รายหน่วย</a>';
            $utabs = '';
            $upanes = '';
            $allMark = array_sum(array_map(fn($u) => (float) $u['mark'], $units));
            $ui = 0;
            foreach ($units as $un => $u) {
                $th = '';
                $mx = '';
                $cells = '';
                $usum = 0.0;
                foreach ($u['tasks'] as $tn => $tk) {
                    $v = $ts[$un.'.'.$tn] ?? '';
                    $usum += (float) $v;
                    $th .= '<th class="vt"><div>'.h($tn.'.'.$tk['title']).'</div></th>';
                    $mx .= '<td>'.h((string) (float) $tk['mark']).'</td>';
                    $cells .= '<td class="c"><input type="text" name="ts['.$gid.']['.$un.'.'.$tn.']" value="'.h((string) $v).'" data-max="'.h((string) (float) $tk['mark']).'" class="rec-in ge-ts" inputmode="decimal" autocomplete="off"/></td>';
                }
                $n = count($u['tasks']);
                $utabs .= '<a href="javascript:void(0)" class="ge-ut'.($ui ? '' : ' on').'" data-p="'.$ui.'">หน่วยที่ '.$un.'</a>';
                $upanes .= '<div class="ge-up" data-p="'.$ui.'"'.($ui ? ' style="display:none"' : '').'><table class="rec u"><tr><th colspan="'.($n + 2).'" class="big">คะแนนประจำหน่วยการเรียนรู้ที่ '.$un.'</th></tr>'
                    .'<tr><th colspan="'.($n + 1).'">'.h($u['title']).'</th><th>รวม</th></tr><tr>'.$th.'<th class="b" style="width:60px">รวม</th><th class="b" style="width:60px">เต็ม</th></tr>'
                    .'<tr class="max">'.$mx.'<td>'.h((string) (float) $u['mark']).'</td><td>'.h((string) $allMark).'</td></tr>'
                    .'<tr>'.($n ? $cells : '<td class="c" style="color:#888">ยังไม่มีภาระงานในหน่วยนี้</td>').'<td class="c u-sum ge-us">'.h((string) $usum).'</td><td class="c u-sum ge-ua"></td></tr></table></div>';
                $ui++;
            }
            $ud = '<tr id="ud'.$gid.'" class="ge-ud" style="display:none"><td colspan="11" style="background:#FAFFF0;padding:8px"><input type="hidden" name="g['.$gid.'][tsx]" value="" class="ge-tsx"/>'
                .'<div style="margin-bottom:6px;font:bold 13px Tahoma">คะแนนรายหน่วย '.h($g['course_code'].' '.$g['course_name']).' <span class="gray_12" style="font-weight:normal">— แก้แล้วคะแนนเก็บของรายวิชานี้จะคิดจากผลรวมรายหน่วย กด "บันทึกผลการเรียน" ด้านล่างเพื่อบันทึก</span></div>'
                .'<div class="ge-uts">'.$utabs.'</div>'.$upanes.'</td></tr>';
        }
        $rows .= '<tr id="gr'.$gid.'"><td class="c">'.($i + 1).'</td><td class="c">'.h($g['course_code']).'</td><td>'.h($g['course_name']).($udBtn ? ' <span style="float:right">'.$udBtn.'</span>' : '').'</td><td class="c">'.h(COURSE_TYPES[(int) $g['ctype']] ?? '').'</td><td class="c">'.h((string) $g['credit']).'</td>'
            .'<td class="c">'.$num('unit', $uOld, $unitMax, $lockU).($lockU ? '<input type="hidden" name="g['.$gid.'][locked]" value="1"/>' : '').'</td><td class="c">'.$num('mid', $mOld, $midMax).'</td><td class="c">'.$num('fin', $blank ? '' : $g['final'], $finMax).'</td>'
            .'<td class="c sum"><b class="ge-t '.($tot < PASS_SCORE ? 'bad' : 'ok').'">'.($blank ? '' : $tot).'</b></td>'
            .'<td class="c sum"><b class="ge-g '.($bad ? 'bad' : 'ok').'" data-type="'.(int) $g['ctype'].'">'.h($gt).'</b></td>'
            .'<td class="c fix"><label title="ลบรายวิชานี้ออกจากผลการเรียนของนักเรียน" style="font:12px Tahoma;cursor:pointer"><input type="checkbox" name="g['.$gid.'][del]" value="1"/> ลบ</label></td></tr>'.$ud;
    }
    $gpa = gpa_of(array_filter($gs, fn($g) => (int) $g['ctype'] !== 9));
    $lv = gpax_levels(student_grades($sid));
    $gx = implode('', array_map(fn($k, $v) => '<div class="t4"><span style="width:250px">ผลการเรียนเฉลี่ยสะสม (GPAX)'.($k !== '' ? ' '.LEVEL_SHORT[$k] : '').'</span><span style="width:70px">'.number_format($v, 2).'</span></div>', array_keys($lv), $lv));
    // แถบหัว: เลือกนักเรียน / ภาคเรียน (เหมือนแถบเลือกรายวิชาในหน้าบันทึกผลการเรียนของครู)
    $stOpt = '';
    foreach (student_options() as $k => $v) {
        $stOpt .= '<option value="'.h(a_url('grade_edit', '&student='.$k.'&yt='.rawurlencode($ytk))).'"'.((int) $k === $sid ? ' selected' : '').'>'.h($v).'</option>';
    }
    $ytOpt = '';
    foreach ($terms as $k => $v) {
        $ytOpt .= '<option value="'.h(a_url('grade_edit', '&student='.$sid.'&yt='.rawurlencode($k))).'"'.($k === $ytk ? ' selected' : '').'>'.h($v).'</option>';
    }
    [$r1, $r2, $r3] = score_ratio();
    $info = '<div class="dz-info"><div style="display:flex"><img src="'.h(avatar_url($sid)).'" alt=""/><div><div class="t1">นักเรียน : '.h($s['name']).'</div><div class="t2">ระดับชั้น'.h(cat('class', $s['class'])).' ('.h(class_room_short($s['class'], $s['room'])).' เลขที่ '.(int) $s['number'].')</div>'
        .'<div class="t3">รหัสประจำตัวนักเรียน '.h($s['student_id']).'</div><div class="t4"><span style="width:250px">ผลการเรียนเฉลี่ยภาคเรียนนี้ (GPA)</span><span style="width:70px">'.($gpa === null ? '-' : number_format($gpa, 2)).'</span></div>'.$gx.'</div></div>'
        .'<div style="text-align:right"><div class="yt">ภาคเรียนที่ '.$t.' ปีการศึกษา '.$y.'</div><div class="ratio">อัตราส่วนคะแนนรายวิชา '.$r1.' : '.$r2.' : '.$r3.'</div>'
        .'<a class="dz-addunit" href="'.h(a_url('grade_person', '&student='.$sid)).'" style="margin-top:14px"><b><i class="fa fa-list-alt"></i>ดูผลการเรียนทุกภาคเรียน</b></a></div></div>';
    $bar = '<div class="rec-bar"><h2><i class="fa fa-list-ul"></i>บันทึกผลการเรียนรายบุคคล</h2><span><select onchange="location.href=this.value" style="height:24px;max-width:330px">'.$stOpt.'</select> '
        .'<select onchange="location.href=this.value" style="height:24px">'.$ytOpt.'</select></span></div>';
    $table = '<form name="ge" method="post" action="'.h($base.'&act=save').'"><div class="rec-tabs"><span class="rec-tab on">ผลการเรียนทุกรายวิชา</span></div><div class="rec-line"></div>'
        .'<table class="rec"><tr><th rowspan="3" style="width:40px">ที่</th><th rowspan="3" style="width:80px">รหัสวิชา</th><th rowspan="3">รายวิชา</th><th colspan="8" class="big">คะแนนสอบและผลการเรียน ประจำภาคเรียนที่ '.$t.' ปีการศึกษา '.$y.'</th></tr>'
        .'<tr><th rowspan="2" style="width:62px">ประเภท</th><th rowspan="2" style="width:58px">หน่วยกิต</th><th>รายหน่วย</th><th>กลางภาค</th><th>ปลายภาค</th><th colspan="2">คะแนนรวมและสรุปผล</th><th rowspan="2" style="width:56px">ลบ</th></tr>'
        .'<tr><th class="b">คะแนนเก็บ</th><th class="b">คะแนน</th><th class="b">คะแนน</th><th class="b">รวม</th><th class="b">เกรด</th></tr>'
        .'<tr class="max"><td colspan="5" style="background:#FDE5DA"></td><td>'.h((string) ($maxs[0] ?? $r1)).'</td><td>'.h((string) ($maxs[1] ?? $r2)).'</td><td>'.h((string) ($maxs[2] ?? $r3)).'</td><td>100</td><td>4</td><td></td></tr>'
        .($rows ?: '<tr><td colspan="11" class="c" style="padding:14px;color:#888">ยังไม่มีรายวิชาในภาคเรียนนี้ — เพิ่มรายวิชาได้ด้านล่าง</td></tr>').'</table>'
        .($rows ? '<div class="rec-save"><a href="javascript:void(0)" class="sv" onclick="geSubmit()">บันทึกผลการเรียน</a><a href="'.h($base).'" class="cl">ยกเลิก</a></div>' : '').'</form>'
        .'<script>var GE_SCALE='.json_encode(grade_scale()).';'
        .'function geMsg(t,done){if(window.AlertBox&&AlertBox.alert){AlertBox.alert(t,"",{onComplete:done})}else{alert(t);done()}}'
        .'function geBadVal(i){var v=i.value.trim(),mx=parseFloat($(i).attr("data-max"));return v!==""&&(!/^\\d+(\\.\\d+)?$/.test(v)||(mx>0&&parseFloat(v)>mx))}'
        .'function geColor(i){var $i=$(i);$i.removeClass("ok bad err");if(i.value.trim()==="")return;$i.addClass(geBadVal(i)?"err":"ok")}'
        .'function geGrade(tr){var ins=tr.find(".ge-n"),v=ins.map(function(){return this.value.trim()}).get(),n=v.filter(function(x){return x!==""}).length,g=tr.find(".ge-g"),t=tr.find(".ge-t");ins.each(function(){geColor(this)});'
        .'if(!n||v[1]===""||v[2]===""){t.text(n?Math.round(v.reduce(function(a,x){return a+(parseFloat(x)||0)},0)):"");g.text("");return}var s=0;v.forEach(function(x){s+=parseFloat(x)||0});s=Math.round(s);t.text(s).removeClass("ok bad").addClass(s<50?"bad":"ok");var r;'
        .'if(g.attr("data-type")==="9"){r=s>=50?"ผ":"มผ"}else if(n<v.length){r="ร"}else if(s<50){r="0"}else{r="0";for(var k=0;k<GE_SCALE.length;k++){if(s>=GE_SCALE[k][0]){r=GE_SCALE[k][1];break}}}'
        .'g.text(r).removeClass("ok bad").addClass(r==="0"||r==="มผ"||r==="ร"?"bad":"ok")}'
        // รายหน่วย: เปิดได้ทีละรายวิชา / สลับแท็บหน่วย / คะแนนเก็บ = ผลรวมคะแนนรายภาระงาน
        .'function geUd(g){$(".ge-ud").each(function(){if(this.id!=="ud"+g)$(this).hide()});var r=$("#ud"+g).toggle();$(".ge-udb").removeClass("on");if(r.is(":visible")){$(".ge-udb[data-g="+g+"]").addClass("on");geUs(g)}}'
        .'function geUs(g){var ud=$("#ud"+g),all=0,n=0;ud.find(".ge-up").each(function(){var s=0;$(this).find(".ge-ts").each(function(){var v=this.value.trim();if(v!==""&&!isNaN(v)){s+=parseFloat(v);n++}});$(this).find(".ge-us").text(Math.round(s*100)/100);all+=s});'
        .'ud.find(".ge-ua").text(Math.round(all*100)/100);return n?Math.round(all*100)/100:""}'
        .'function geAct(tr){var h=tr.find(".ge-hr").val().trim(),f=tr.find(".ge-fail").is(":checked"),full=parseFloat(tr.attr("data-full"))||0,r="",pc="";'
        .'if(h!==""&&!isNaN(h)){r=(!f&&parseFloat(h)*100>=full*80)?"ผ":"มผ";pc=full?Math.round(parseFloat(h)*100/full):""}tr.find(".ge-pc").text(pc);tr.find(".ge-ar").text(r).removeClass("ok bad").addClass(r==="มผ"?"bad":"ok")}'
        .'$(function(){$(".ge-ut").click(function(){var ud=$(this).closest(".ge-ud"),p=$(this).attr("data-p");ud.find(".ge-ut").removeClass("on");$(this).addClass("on");ud.find(".ge-up").hide().filter("[data-p="+p+"]").show()});'
        .'$(".ge-ts").each(function(){geColor(this)}).bind("input keyup change",function(){var ud=$(this).closest(".ge-ud"),g=ud.attr("id").slice(2),u=$("#gr"+g+" input[name=\'g["+g+"][unit]\']");geColor(this);ud.find(".ge-tsx").val("1");'
        .'u.val(geUs(g)).attr("readonly","readonly").css("background","#f2f2f2");geGrade($("#gr"+g))});'
        .'$(".ge-hr").each(function(){geColor(this)}).bind("input keyup change",function(){geColor(this);geAct($(this).closest("tr"))});$(".ge-fail").click(function(){geAct($(this).closest("tr"))});'
        .'$(".ge-ts,.ge-hr").bind("blur",function(){var i=this,v=i.value.trim(),mx=parseFloat($(i).attr("data-max"));if(v!==""&&!/^\\d+(\\.\\d+)?$/.test(v)){geMsg("โปรดระบุคะแนนเป็นตัวเลขเท่านั้น",function(){i.value="";$(i).trigger("change");i.focus()});return}'
        .'if(v!==""&&mx>0&&parseFloat(v)>mx){geMsg("ไม่อนุญาตให้บันทึกคะแนนมากกว่า "+(Math.round(mx*100)/100)+" คะแนน",function(){i.value="";$(i).trigger("change");i.focus()})}})});'
        .'function geSubmit(){var bad=$(".ge-n,.ge-ts,.ge-hr").filter(function(){return geBadVal(this)});if(bad.length){var i=bad.get(0),v=i.value.trim();geMsg(/^\\d+(\\.\\d+)?$/.test(v)?"ไม่อนุญาตให้บันทึกคะแนนมากกว่า "+(Math.round(parseFloat($(i).attr("data-max"))*100)/100)+" คะแนน":"โปรดระบุคะแนนเป็นตัวเลขเท่านั้น",function(){i.focus()});return}document.forms.ge.submit()}'
        // วางคะแนนจาก Excel / Google Sheets: กระจายลงช่อง (ระหว่างภาค, ปลายภาค) ตามแถวและคอลัมน์ เริ่มจากช่องที่วาง
        .'document.addEventListener("paste",function(e){var i=e.target;if(!i.classList||!i.classList.contains("ge-n"))return;var tx=(e.clipboardData||window.clipboardData).getData("text");if(!/[\\t\\n]/.test(tx.trim()))return;e.preventDefault();'
        .'var rows=tx.replace(/\\r/g,"").replace(/\\n+$/,"").split("\\n").map(function(r){return r.split("\\t")});var trs=$(i).closest("table").find("tr").filter(function(){return $(this).find(".ge-n").length>0}).get();'
        .'var r0=trs.indexOf($(i).closest("tr")[0]),c0=$(i).closest("tr").find(".ge-n").index(i),bad=[],over=[];'
        .'rows.forEach(function(cells,ri){var tr=trs[r0+ri];if(!tr)return;var ins=$(tr).find(".ge-n");cells.forEach(function(v,ci){var x=ins.get(c0+ci);if(!x||x.readOnly)return;v=v.trim();'
        .'if(v!==""&&!/^\\d+(\\.\\d+)?$/.test(v)){bad.push(v);x.value="";return}var mx=parseFloat($(x).attr("data-max"));if(v!==""&&mx>0&&parseFloat(v)>mx){over.push(v);x.value="";return}x.value=v});geGrade($(tr))});'
        .'if(bad.length){geMsg("โปรดระบุคะแนนเป็นตัวเลขเท่านั้น",function(){})}else if(over.length){geMsg("มีคะแนนเกินคะแนนเต็ม "+over.length+" ช่อง ระบบเว้นว่างไว้ให้",function(){})}});'
        .'$(function(){$(".ge-n").each(function(){geColor(this)}).bind("keyup change",function(){geGrade($(this).closest("tr"))}).bind("blur",function(){var i=this,v=i.value.trim(),mx=parseFloat($(i).attr("data-max"));'
        .'if(v!==""&&!/^\\d+(\\.\\d+)?$/.test(v)){geMsg("โปรดระบุคะแนนเป็นตัวเลขเท่านั้น",function(){i.value="";geGrade($(i).closest("tr"));i.focus()});return}'
        .'if(v!==""&&mx>0&&parseFloat(v)>mx){geMsg("ไม่อนุญาตให้บันทึกคะแนนมากกว่า "+(Math.round(mx*100)/100)+" คะแนน",function(){i.value="";geGrade($(i).closest("tr"));i.focus()})}})});</script>';
    // เพิ่มรายวิชา
    $enrolled = array_map(fn($g) => (int) $g['course_id'], $gs);
    $co = ['' => '- เลือกรายวิชาที่มีในภาคเรียนนี้ -'];
    foreach (q('SELECT `id`, `course_code`, `course_name`, `class` FROM {course} WHERE `year`=? AND `term`=? ORDER BY `class`=?, `course_code`', [$y, $t, (int) $s['class']]) as $c) {
        if (!in_array((int) $c['id'], $enrolled, true)) {
            $co[(int) $c['id']] = $c['course_code'].' '.$c['course_name'].' ('.class_short($c['class']).')';
        }
    }
    $add = '<form method="post" action="'.h($base.'&act=add').'" class="dz-info" style="display:block;margin-top:14px;font:13px Tahoma">'
        .'<div class="t3" style="margin-bottom:6px"><i class="fa fa-plus-circle" style="color:#27AE60"></i> เพิ่มรายวิชาให้นักเรียน</div>'.sel('course', $co, '', 'style="width:520px;height:25px"').' <input type="submit" value="เพิ่ม" class="general radius" style="height:25px"/>'
        .'<div class="gray_12" style="margin:10px 0 4px">หรือ ถ้ายังไม่มีรายวิชาในภาคเรียนนี้ (บันทึกย้อนหลัง) กรอกเพื่อสร้างรายวิชาใหม่:</div>'
        .'รหัสวิชา '.inp('code', '', 90).' ชื่อวิชา '.inp('name', '', 200).' หน่วยกิต '.inp('credit', '1.0', 40).' ประเภท '.sel('type', COURSE_TYPES, 1, 'style="height:22px"')
        .' ระดับชั้น '.sel('class', cats('class'), (int) $s['class'], 'style="height:22px"').' <input type="submit" value="สร้างและเพิ่ม" class="general radius" style="height:25px"/></form>';
    $css = '<style>.ge-udb{font:12px Tahoma;color:#1F618D!important;text-decoration:none;border:1px solid #9CCFD6;border-radius:3px;padding:1px 6px;background:#fff;white-space:nowrap}.ge-udb.on{background:#EDFCBE;border-color:#9BC53D}'
        .'.ge-uts{margin-bottom:4px}.ge-ut{display:inline-block;font:13px Tahoma;padding:4px 10px;margin-right:3px;border:1px solid #9CCFD6;border-bottom:none;border-radius:4px 4px 0 0;background:#f3f3f3;color:#333!important;text-decoration:none}.ge-ut.on{background:#EDFCBE;font-weight:bold}'
        .'.ge-up table.rec{width:auto;background:#fff}.ge-up th.big{white-space:nowrap}</style>';
    return d_css().rec_css().$css.'<div class="dz">'.$bar.$info.$table.$add.'<p class="gray_12" style="margin-top:8px">ระบบคิดผลการเรียนให้อัตโนมัติจากคะแนนรวมเหมือนหน้าบันทึกผลการเรียนของครู (ยังสอบกลางภาค/ปลายภาคไม่ครบ = ยังไม่คิดเกรด, สอบครบแต่ขาดคะแนนเก็บ = ร, รวมต่ำกว่า 50 = 0) กิจกรรมพัฒนาผู้เรียน: เข้าร่วมร้อยละ 80 ขึ้นไปและผ่านการปฏิบัติกิจกรรม = ผ — วางคะแนนจาก Excel ได้ 3 คอลัมน์ (คะแนนเก็บ, กลางภาค, ปลายภาค) — รายวิชาที่ไม่ได้แก้คะแนนจะคงผลการเรียนเดิม (เช่น ร, มส, ผลสอบแก้ตัว)</p></div>';
}

/** ลำดับกลุ่มสาระการเรียนรู้ตามอักษรนำรหัสวิชา: ไทย คณิต วิทย์ สังคม สุขศึกษา ศิลปะ การงาน แล้วภาษาต่างประเทศ (อังกฤษไว้ท้าย) */
function sara_rank(string $code): int
{
    $c = mb_substr(trim($code), 0, 1);
    $order = ['ท' => 1, 'ค' => 2, 'ว' => 3, 'ส' => 4, 'พ' => 5, 'ศ' => 6, 'ง' => 7, 'อ' => 9];
    return $order[$c] ?? (preg_match('/^\p{Thai}$/u', $c) ? 8 : 10);
}

/** ผลการเรียนอัตโนมัติจากคะแนน (เหมือนหน้าบันทึกผลการเรียนของครู: ขาดช่องใดช่องหนึ่ง = ร, รวมต่ำกว่า 50 = 0) */
function ge_auto_grade(string $unit, string $mid, string $fin, int $type): string
{
    $filled = array_filter([$unit, $mid, $fin], fn($v) => $v !== '');
    if (!$filled || $mid === '' || $fin === '') {
        return ''; // ยังสอบกลางภาค/ปลายภาคไม่ครบ = ยังไม่คำนวณเกรด
    }
    $total = (int) round((float) $unit + (float) $mid + (float) $fin);
    if ($type === 9) {
        return $total >= PASS_SCORE ? 'ผ' : 'มผ';
    }
    if (count($filled) < 3) {
        return 'ร';
    }
    return $total < PASS_SCORE ? '0' : grade_of($total);
}

/** ยังไม่มีผลการเรียน (ไม่เคยบันทึก) */
function ge_blank(array $g): bool
{
    return (string) $g['grade'] === '' && (int) $g['midterm'] === 0 && (int) $g['final'] === 0;
}

/** คะแนนเก็บ / กลางภาค ที่บันทึกแยกไว้ (เหมือนหน้าครู ถ้าไม่มีข้อมูลแยก ให้คะแนนระหว่างภาคทั้งหมดเป็นคะแนนเก็บ) */
function ge_split(int $gid, array $g): array
{
    [$u, $m] = array_pad(explode('|', (string) md_get('rec_split', $gid)), 2, '');
    if ($u === '' && $m === '') {
        return ge_blank($g) ? ['', ''] : [(string) (int) $g['midterm'], ''];
    }
    return [$u, $m];
}
