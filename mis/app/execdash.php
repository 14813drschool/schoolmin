<?php
/**
 * mis/app/execdash.php
 * ภาพรวมสำหรับผู้บริหาร (หน้าเดียว): การชำระเงิน เวลาเรียนไม่ถึง 80% ผลการเรียนรายห้อง และความคืบหน้าการบันทึกผลการเรียนของครู
 * ข้อมูลของภาคเรียนที่เลือกดูอยู่ (เปลี่ยนได้ที่ปีการศึกษาบนหัวเว็บ)
 */
defined('MIS') or exit;

function exec_bar(float $pct, string $color = ''): string
{
    $pct = max(0, min(100, $pct));
    $color = $color !== '' ? $color : ($pct >= 90 ? '#1E8449' : ($pct >= 60 ? '#D68910' : '#C0392B'));
    return '<div style="display:flex;align-items:center;gap:6px"><div style="flex:1;background:#EAEDED;border-radius:3px;height:9px;min-width:60px"><div style="width:'.round($pct, 1).'%;background:'.$color.';height:9px;border-radius:3px"></div></div><span style="width:44px;text-align:right">'.number_format($pct, 0).'%</span></div>';
}

function exec_card(string $title, string $big, string $sub, string $color, string $link = ''): string
{
    $o = '<div class="ex-card" style="border-top:4px solid '.$color.'"><div class="ex-t">'.h($title).'</div><div class="ex-b" style="color:'.$color.'">'.$big.'</div><div class="ex-s">'.$sub.'</div></div>';
    return $link !== '' ? '<a href="'.h($link).'" class="ex-a">'.$o.'</a>' : $o;
}

function adm_exec(bool $post)
{
    [$y, $t] = term();
    $today = date('Y-m-d');
    // ---------------------------------------------------------------- นักเรียน / ครู
    $nStu = (int) (q1('SELECT COUNT(*) n FROM {student} S JOIN {user} U ON U.`id`=S.`id` WHERE U.`active`=1')['n'] ?? 0);
    $nPer = count(personnel_options());

    // ---------------------------------------------------------------- การชำระเงินค่าบำรุงการศึกษา (ภาคเรียนนี้)
    $paid = payments();
    $nPaid = 0;
    $amtPaid = 0.0;
    $amtDue = 0.0;
    $nOwe = 0;
    foreach (students_q() as $s) {
        if (isset($paid[(int) $s['id']])) {
            $nPaid++;
            $amtPaid += (float) $paid[(int) $s['id']]['amount'];
        } elseif (($d = fee_due((int) $s['class'])) > 0) {
            $nOwe++;
            $amtDue += $d;
        }
    }
    $slipPending = 0;
    foreach (md_rows('slip') as $r) {
        $slipPending += (json_decode((string) $r['value'], true)['status'] ?? '') === 'pending' ? 1 : 0;
    }
    $billN = $billSum = $billOver = 0;
    foreach (bill_all() as $b) {
        if (($b['status'] ?? '') === 'unpaid') {
            $billN++;
            $billSum += (float) $b['amount'];
            $billOver += ($b['due'] ?? '') !== '' && $b['due'] < $today ? 1 : 0;
        }
    }

    // ---------------------------------------------------------------- เวลาเรียนไม่ถึง 80%
    att_ensure();
    $present = "'".implode("','", \Attendance\Sheet\Model::PRESENT)."'";
    $u80 = q('SELECT A.`student_id`, S.`class`, S.`room`, COUNT(*) total, SUM(A.`status` IN ('.$present.')) present FROM {attendance} A JOIN {course} C ON C.`id`=A.`course_id` JOIN {student} S ON S.`id`=A.`student_id`'
        .' WHERE C.`year`=? AND C.`term`=? GROUP BY A.`course_id`, A.`student_id`, S.`class`, S.`room` HAVING present*100 < total*80', [$y, $t]);
    $u80Stu = [];
    $u80Room = [];
    foreach ($u80 as $r) {
        $u80Stu[(int) $r['student_id']] = true;
        $u80Room[(int) $r['class'].'|'.(int) $r['room']][(int) $r['student_id']] = true;
    }
    uasort($u80Room, fn($a, $b) => count($b) <=> count($a));

    // ---------------------------------------------------------------- ผลการเรียนรายห้อง + ความคืบหน้าการบันทึก
    $gs = q('SELECT G.`student_id`, G.`grade`, G.`course_id`, C.`credit`, C.`type` ctype, C.`course_code`, C.`course_name`, C.`teacher_id`, C.`class` cclass, S.`class`, S.`room`'
        .' FROM {grade} G JOIN {course} C ON C.`id`=G.`course_id` JOIN {student} S ON S.`id`=G.`student_id` JOIN {user} U ON U.`id`=G.`student_id` WHERE C.`year`=? AND C.`term`=? AND U.`active`=1', [$y, $t]);
    $room = [];
    $course = [];
    foreach ($gs as $g) {
        $k = (int) $g['class'].'|'.(int) $g['room'];
        $room[$k] ??= ['stu' => [], 'n' => 0, 'rec' => 0, 'zero' => 0, 'r' => 0, 'ms' => 0];
        $grade = trim((string) ($g['grade'] ?? ''));
        $cid = (int) $g['course_id'];
        $course[$cid] ??= ['code' => $g['course_code'], 'name' => $g['course_name'], 'tid' => (int) $g['teacher_id'], 'class' => (int) $g['cclass'], 'type' => (int) $g['ctype'], 'n' => 0, 'rec' => 0];
        $course[$cid]['n']++;
        $course[$cid]['rec'] += $grade !== '' ? 1 : 0;
        if ((int) $g['ctype'] === 9) {
            continue;
        }
        $x = &$room[$k];
        $x['n']++;
        $x['rec'] += $grade !== '' ? 1 : 0;
        $x['zero'] += $grade === '0' ? 1 : 0;
        $x['r'] += $grade === 'ร' ? 1 : 0;
        $x['ms'] += $grade === 'มส' ? 1 : 0;
        $x['stu'][(int) $g['student_id']][] = $g;
        unset($x);
    }
    ksort($room, SORT_NATURAL);
    $roomRows = '';
    $i = 0;
    $allGpa = [];
    foreach ($room as $k => $x) {
        [$cl, $rm] = array_map('intval', explode('|', $k));
        $gp = array_filter(array_map(fn($list) => gpa_of($list), $x['stu']), fn($v) => $v !== null);
        $avg = $gp ? array_sum($gp) / count($gp) : null;
        array_push($allGpa, ...array_values($gp));
        $roomRows .= zrow([h(class_room_short($cl, $rm)), [(string) count($x['stu']), ' align="center"'], [$avg === null ? '-' : '<b>'.number_format($avg, 2).'</b>', ' align="center"'],
            [$x['zero'] ? '<span style="color:#C0392B">'.$x['zero'].'</span>' : '0', ' align="center"'], [$x['r'] ? '<span style="color:#C0392B">'.$x['r'].'</span>' : '0', ' align="center"'],
            [$x['ms'] ? '<span style="color:#C0392B">'.$x['ms'].'</span>' : '0', ' align="center"'], exec_bar($x['n'] ? $x['rec'] * 100 / $x['n'] : 0)], $i++);
    }
    // ครูที่ยังบันทึกผลไม่ครบ
    $approved = [];
    foreach ($course ? md_rows('approved', array_keys($course)) : [] as $r) {
        $approved[(int) $r['r1']] = true;
    }
    $teacher = [];
    $cDone = $cAll = 0;
    foreach ($course as $cid => $c) {
        $cAll++;
        $done = $c['n'] > 0 && $c['rec'] >= $c['n'];
        $cDone += $done ? 1 : 0;
        $tk = $c['tid'];
        $teacher[$tk] ??= ['courses' => 0, 'n' => 0, 'rec' => 0, 'todo' => []];
        $teacher[$tk]['courses']++;
        $teacher[$tk]['n'] += $c['n'];
        $teacher[$tk]['rec'] += $c['rec'];
        if (!$done) {
            $teacher[$tk]['todo'][] = $c['code'].' '.class_short($c['class']).' ('.$c['rec'].'/'.$c['n'].')';
        }
    }
    $names = [];
    if ($teacher) {
        foreach (q('SELECT `id`, `name` FROM {user} WHERE `id` IN ('.implode(',', array_map('intval', array_keys($teacher))).')') as $u) {
            $names[(int) $u['id']] = (string) $u['name'];
        }
    }
    $todoT = array_filter($teacher, fn($x) => $x['todo']);
    uasort($todoT, fn($a, $b) => ($a['n'] ? $a['rec'] / $a['n'] : 0) <=> ($b['n'] ? $b['rec'] / $b['n'] : 0));
    $tRows = '';
    $i = 0;
    foreach ($todoT as $tid => $x) {
        $tRows .= zrow([[(string) ($i + 1), ' align="center"'], h($names[$tid] ?? ($tid ? 'ครูรหัส '.$tid : 'ยังไม่กำหนดครูผู้สอน')), exec_bar($x['n'] ? $x['rec'] * 100 / $x['n'] : 0),
            '<span style="font-size:12px">'.h(implode(', ', array_slice($x['todo'], 0, 6))).(count($x['todo']) > 6 ? ' และอีก '.(count($x['todo']) - 6).' วิชา' : '').'</span>'], $i++);
    }

    // ---------------------------------------------------------------- แสดงผล
    $css = '<style>.exd{width:983px;margin:0 auto;text-align:left;font-size:14px}.ex-cards{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin:6px 0 14px}'
        .'.ex-card{background:#fff;border:1px solid #d5dde3;border-radius:6px;padding:10px 12px;height:100%;box-sizing:border-box}.ex-a{text-decoration:none;color:inherit}.ex-a:hover .ex-card{box-shadow:0 2px 8px rgba(0,0,0,.12)}'
        .'.ex-t{font-size:13px;color:#555}.ex-b{font-size:26px;font-weight:bold;line-height:1.3}.ex-s{font-size:12px;color:#666}</style>';
    $pctPaid = ($nPaid + $nOwe) ? $nPaid * 100 / ($nPaid + $nOwe) : 0;
    $gAvg = $allGpa ? array_sum($allGpa) / count($allGpa) : null;
    $cards = '<div class="ex-cards">'
        .exec_card('นักเรียน / บุคลากร', number_format($nStu).' <span style="font-size:15px;color:#555">/ '.number_format($nPer).'</span>', 'นักเรียนที่กำลังศึกษา / บุคลากร', '#2471A3', a_url('student'))
        .exec_card('ชำระค่าบำรุงการศึกษาแล้ว', number_format($pctPaid, 0).'%', number_format($nPaid).' คน · '.money($amtPaid).' บาท', '#1E8449', a_url('pay_class'))
        .exec_card('ค้างชำระค่าบำรุงการศึกษา', number_format($nOwe).' คน', money($amtDue).' บาท'.($slipPending ? ' · สลิปรอตรวจ '.$slipPending.' รายการ' : ''), $nOwe ? '#C0392B' : '#1E8449', a_url('pay_due'))
        .exec_card('ยอดผู้สมัคร / ตามสัญญาค้างชำระ', number_format($billN).' รายการ', money($billSum).' บาท'.($billOver ? ' · เลยกำหนด '.$billOver : ''), $billOver ? '#C0392B' : '#D68910', a_url('bill'))
        .exec_card('เวลาเรียนไม่ถึง 80%', number_format(count($u80Stu)).' คน', count($u80).' รายวิชา-คน · ภาคเรียนนี้', count($u80Stu) ? '#C0392B' : '#1E8449', a_url('under80'))
        .exec_card('ผลการเรียนเฉลี่ย (GPA)', $gAvg === null ? '-' : number_format($gAvg, 2), 'เฉลี่ยของนักเรียนทุกคน ภาคเรียนนี้', '#7D3C98')
        .exec_card('รายวิชาบันทึกผลครบ', number_format($cDone).' / '.number_format($cAll), 'รายวิชา/กิจกรรมที่บันทึกผลครบทุกคน · อนุมัติแล้ว '.count($approved), $cAll && $cDone >= $cAll ? '#1E8449' : '#D68910')
        .exec_card('ครูที่ยังบันทึกผลไม่ครบ', number_format(count($todoT)).' คน', 'ดูรายชื่อด้านล่าง', count($todoT) ? '#D68910' : '#1E8449')
        .'</div>';
    $u80List = '';
    foreach (array_slice($u80Room, 0, 10, true) as $k => $ids) {
        [$cl, $rm] = array_map('intval', explode('|', $k));
        $u80List .= '<span style="display:inline-block;margin:2px 10px 2px 0">'.h(class_room_short($cl, $rm)).' <b style="color:#C0392B">'.count($ids).'</b> คน</span>';
    }
    return $css.'<div class="exd"><div class="gray_12">ข้อมูลภาคเรียนที่ '.(int) $t.' ปีการศึกษา '.(int) $y.' (เปลี่ยนภาคเรียนที่เลือกดูได้ที่ปีการศึกษาบนหัวเว็บ) · ข้อมูล ณ '.h(date('d/m/').(date('Y') + 543).' '.date('H:i')).' น. · กดที่การ์ดเพื่อดูรายละเอียด</div>'
        .$cards
        .($u80List !== '' ? '<div style="background:#FDEDEC;border:1px solid #F5B7B1;border-radius:6px;padding:8px 12px;margin-bottom:12px"><b>ห้องที่มีนักเรียนเวลาเรียนไม่ถึง 80% มากที่สุด:</b> '.$u80List.'</div>' : '')
        .'</div>'
        .list_table('ผลการเรียนรายห้อง ภาคเรียนที่ '.(int) $t.'/'.(int) $y, ['ห้อง', ['นักเรียน', ' style="text-align:center"'], ['GPA เฉลี่ย', ' style="text-align:center"'], ['ติด 0', ' style="text-align:center"'], ['ติด ร', ' style="text-align:center"'], ['มส', ' style="text-align:center"'], ['บันทึกผลแล้ว', ' style="width:180px"']],
            $roomRows ?: '<tr><td colspan="7" style="text-align:center;color:#999">ยังไม่มีข้อมูลผลการเรียนภาคเรียนนี้</td></tr>')
        .'<div style="height:12px"></div>'
        .list_table('ครูที่ยังบันทึกผลการเรียนไม่ครบ (เรียงจากบันทึกน้อยสุด)', [['ที่', ' style="width:36px;text-align:center"'], 'ครูผู้สอน', ['บันทึกแล้ว', ' style="width:180px"'], 'รายวิชาที่ยังไม่ครบ (บันทึก/ทั้งหมด)'],
            $tRows ?: '<tr><td colspan="4" style="text-align:center;color:#1E8449">ครูทุกคนบันทึกผลการเรียนครบแล้ว</td></tr>');
}
