<?php
/**
 * mis/app/datacheck.php
 * ตรวจความถูกต้องของข้อมูลผลการเรียนก่อนอนุมัติ (วิชาการ > รายงานผลการเรียน)
 * รวมรายการผิดปกติทั้งโรงเรียนในหน้าเดียว: คะแนนเกินคะแนนเต็ม, ยังบันทึกไม่ครบ, คะแนนครบแต่ไม่มีผล,
 * ผลการเรียนไม่ตรงกับคะแนนรวม, กิจกรรมที่ยังไม่กำหนดชั่วโมงเต็ม / ยังไม่บันทึกชั่วโมง
 * อ่านอย่างเดียว ไม่แก้ข้อมูล — มีลิงก์ไปหน้าที่แก้ได้
 */
defined('MIS') or exit;

/** กิจกรรมพัฒนาผู้เรียนของภาคเรียนที่ยังไม่กำหนดชั่วโมงเต็ม (ชั่วโมง = 0 → ผลเป็น ผ ทุกคนที่มีชั่วโมง) */
function act_zero_hours(int $y, int $t): array
{
    return q('SELECT C.`id`, C.`course_code`, C.`course_name`, C.`class`, COUNT(G.`id`) n FROM {course} C LEFT JOIN {grade} G ON G.`course_id`=C.`id`'
        .' WHERE C.`type`=9 AND C.`year`=? AND C.`term`=? AND (C.`period` IS NULL OR C.`period`<=0) GROUP BY C.`id` ORDER BY C.`course_code`, C.`class`', [$y, $t]);
}

/** กล่องเตือนกิจกรรมที่ยังไม่กำหนดชั่วโมงเต็ม ('' = ไม่มี) */
function act_zero_warn(int $y, int $t): string
{
    $z = act_zero_hours($y, $t);
    if (!$z) {
        return '';
    }
    $list = implode(', ', array_map(fn($c) => h($c['course_code'].' '.$c['course_name'].' ('.class_short($c['class']).')'), array_slice($z, 0, 15))).(count($z) > 15 ? ' และอีก '.(count($z) - 15).' รายการ' : '');
    return '<div style="width:983px;margin:0 auto 10px;text-align:left;font-size:13px;background:#FDEDEC;border:1px solid #E6B0AA;border-radius:4px;padding:8px 12px;line-height:1.6">'
        .'<b style="color:#C0392B"><i class="fa fa-exclamation-triangle"></i> กิจกรรมพัฒนาผู้เรียน '.count($z).' รายการ ในภาคเรียนที่ '.$t.'/'.$y.' ยังไม่ได้กำหนดชั่วโมงเต็ม</b> — ระบบจะให้ผล "ผ" ทุกคนที่มีชั่วโมงบันทึกไว้ ไม่ว่าจะเข้าร่วมกี่ชั่วโมง'
        .' กรุณากำหนดช่อง "ชั่วโมง" ที่ หลักสูตร > กิจกรรมพัฒนาผู้เรียน<br><span class="gray_12">'.$list.'</span></div>';
}

function adm_data_check(bool $post)
{
    $terms = ge_terms();
    $ytk = (string) ($_GET['yt'] ?? yt());
    if (!isset($terms[$ytk])) {
        $ytk = yt();
    }
    [$y, $t] = array_map('intval', explode('/', $ytk));
    $f = pick_form('data_check', ['yt' => ['ภาคเรียน', $terms, $ytk]]);
    [$rwU, $rwM, $rwF] = score_ratio();

    // ข้อมูลทั้งภาคเรียนครั้งเดียว (ไม่อ่านทีละวิชา)
    $courses = [];
    foreach (q('SELECT C.*, U.`name` teacher FROM {course} C LEFT JOIN {user} U ON U.`id`=C.`teacher_id` WHERE C.`year`=? AND C.`term`=?', [$y, $t]) as $c) {
        $courses[(int) $c['id']] = $c;
    }
    $design = [];
    foreach (q('SELECT `kind`, `r1`, `r2`, `value` FROM {mis_data} WHERE `kind` IN (\'dunit\',\'dtask\',\'dexam\') AND `r1` LIKE ?', [$y.'/'.$t.'|%']) as $r) {
        $design[(string) $r['r1']][(string) $r['kind']][(string) $r['r2']] = json_decode((string) $r['value'], true) ?: [];
    }
    $maxOf = function (array $c) use ($design, $rwM, $rwF) {
        $d = $design[dkey($c)] ?? [];
        $mid = (float) ($d['dexam']['mid']['mark'] ?? $rwM);
        $fin = (float) ($d['dexam']['final']['mark'] ?? $rwF);
        $tasks = [];
        foreach ($d['dtask'] ?? [] as $k => $v) {
            if (isset($d['dunit'][(string) (int) $k])) {
                $tasks[$k] = (float) ($v['mark'] ?? 0);
            }
        }
        $unit = !empty($d['dunit']) ? array_sum(array_map(fn($u) => (float) ($u['mark'] ?? 0), $d['dunit'])) : max(0, 100 - $mid - $fin);
        return ['unit' => $unit, 'mid' => $mid, 'fin' => $fin, 'tasks' => $tasks];
    };
    $gs = $courses ? q('SELECT G.`id`, G.`student_id`, G.`course_id`, G.`room`, G.`midterm`, G.`final`, G.`grade`, U.`name`, S.`student_id` code FROM {grade} G JOIN {user} U ON U.`id`=G.`student_id`'
        .' LEFT JOIN {student} S ON S.`id`=G.`student_id` WHERE G.`course_id` IN ('.implode(',', array_keys($courses)).') ORDER BY G.`course_id`, G.`room`, G.`number`') : [];
    $gids = array_map(fn($g) => (int) $g['id'], $gs);
    $md = ['tscore' => [], 'rec_split' => [], 'act_hr' => []];
    foreach (array_chunk($gids, 1000) as $ch) {
        foreach (q('SELECT `kind`, `r1`, `value` FROM {mis_data} WHERE `kind` IN (\'tscore\',\'rec_split\',\'act_hr\') AND `r1` IN ('.implode(',', array_map(fn($x) => "'".$x."'", $ch)).')') as $r) {
            $md[$r['kind']][(int) $r['r1']] = (string) $r['value'];
        }
    }
    $fixed = [];
    foreach (md_rows('remedial', null, $y.'/'.$t) as $r) {
        $fixed[(int) preg_replace('/\D/', '', (string) $r['r1'])] = true;
    }

    $over = $incomplete = $nograde = $mismatch = $actNoHr = [];
    $num = fn($v) => $v === null || $v === '' ? null : (float) $v;
    foreach ($gs as $g) {
        $gid = (int) $g['id'];
        $c = $courses[(int) $g['course_id']] ?? null;
        if (!$c) {
            continue;
        }
        $key = (int) $c['id'].'|'.(int) $g['room'];
        $gr = (string) ($g['grade'] ?? '');
        if ((int) $c['type'] === 9) {
            if ($gr === '' && !isset($md['act_hr'][$gid])) {
                $actNoHr[$key] = ($actNoHr[$key] ?? 0) + 1;
            }
            continue;
        }
        $mx = $maxOf($c);
        $why = [];
        [$u, $m] = array_pad(explode('|', (string) ($md['rec_split'][$gid] ?? '')), 2, '');
        $fin = $num($g['final']);
        if ($fin !== null && $fin > $mx['fin']) {
            $why[] = 'ปลายภาค '.(float) $fin.'/'.(float) $mx['fin'];
        }
        if (isset($md['rec_split'][$gid])) {
            if ($u !== '' && (float) $u > $mx['unit'] + 0.001) {
                $why[] = 'คะแนนเก็บ '.(float) $u.'/'.(float) $mx['unit'];
            }
            if ($m !== '' && (float) $m > $mx['mid'] + 0.001) {
                $why[] = 'กลางภาค '.(float) $m.'/'.(float) $mx['mid'];
            }
        } elseif ($num($g['midterm']) !== null && (float) $g['midterm'] > $mx['unit'] + $mx['mid']) {
            $why[] = 'ระหว่างภาค '.(float) $g['midterm'].'/'.(float) ($mx['unit'] + $mx['mid']);
        }
        foreach (json_decode((string) ($md['tscore'][$gid] ?? ''), true) ?: [] as $k => $v) {
            if (isset($mx['tasks'][$k]) && $mx['tasks'][$k] > 0 && (float) $v > $mx['tasks'][$k]) {
                $why[] = 'ภาระงาน '.$k.' '.(float) $v.'/'.(float) $mx['tasks'][$k];
            }
        }
        if ($why) {
            $over[] = [$g, $c, implode(', ', $why)];
        }
        $total = (int) $g['midterm'] + (int) $g['final'];
        // ยังไม่มีคะแนน (ลงทะเบียนแล้วแต่ยังไม่บันทึก) / ไม่มีปลายภาค / แยกคะแนนแล้วแต่ไม่มีกลางภาค = ยังบันทึกไม่ครบ (แบบหน้าครู)
        $blank = $gr === '' && (int) $g['midterm'] === 0 && (int) $g['final'] === 0;
        if ($blank || $g['final'] === null || (isset($md['rec_split'][$gid]) && $m === '')) {
            if (!in_array($gr, ['มส', 'ร'], true)) {
                $incomplete[$key] = ($incomplete[$key] ?? 0) + 1;
            }
        } elseif ($gr === '') {
            $nograde[] = [$g, $c, 'คะแนนรวม '.$total];
        } elseif (preg_match('/^[0-4](\.5)?$/', $gr) && !isset($fixed[$gid])) {
            $expect = $total < PASS_SCORE ? '0' : grade_of($total);
            if ((string) (float) $expect !== (string) (float) $gr) {
                $mismatch[] = [$g, $c, 'คะแนนรวม '.$total.' ควรได้ '.$expect.' แต่บันทึกเป็น '.$gr];
            }
        }
    }

    // ---------------------------------------------------------------- แสดงผล
    $rec = fn($c, $room) => '?module=task&option=study_record&func='.((int) $c['type'] === 9 ? 'ActRecord' : 'Record').'&SubjectNum='.(int) $c['id'].'&RoomNum='.(int) $room;
    $edit = fn($g) => a_url('grade_edit', '&student='.(int) $g['student_id'].'&yt='.rawurlencode($ytk));
    $cname = fn($c, $room) => h($c['course_code'].' '.$c['course_name']).' <span class="gray_12">('.h($room ? class_room_short($c['class'], $room) : class_short($c['class'])).')</span>';
    $stu = fn($g) => h(trim(($g['code'] ?? '').' '.$g['name']));
    $sum = [];
    $sec = function (string $title, string $desc, array $heads, string $rows, int $n) use (&$sum) {
        $color = $n ? '#C0392B' : '#1E8449';
        $id = 'dc'.count($sum);
        $sum[] = '<a href="#'.$id.'" style="display:inline-block;margin:2px 10px 2px 0;color:'.$color.'">'.($n ? '✗' : '✓').' '.h($title).' <b>'.number_format($n).'</b></a>';
        return '<div id="'.$id.'" style="width:983px;margin:14px auto 4px;text-align:left;font-size:15px"><b style="color:'.$color.'">'.($n ? '<i class="fa fa-exclamation-circle"></i> ' : '<i class="fa fa-check-circle"></i> ').h($title).' — '.number_format($n).' รายการ</b>'
            .'<div class="gray_12">'.$desc.'</div></div>'.($n ? list_table('', $heads, $rows) : '');
    };
    $cap = 300;
    $out = act_zero_warn($y, $t);

    $rows = '';
    foreach (array_slice($over, 0, $cap) as $i => [$g, $c, $why]) {
        $rows .= zrow([$cname($c, (int) $g['room']), $stu($g), '<span style="color:#C0392B">'.h($why).'</span>', '<a href="'.h($rec($c, (int) $g['room'])).'">หน้าครู</a> | <a href="'.h($edit($g)).'">รายบุคคล</a>'], $i);
    }
    $out .= $sec('คะแนนเกินคะแนนเต็ม', 'หน้าบันทึกคะแนนจะไม่ยอมให้กดบันทึกจนกว่าจะแก้ช่องเหล่านี้ (มักเกิดจากนำเข้าไฟล์ หรือแก้คะแนนเต็มหลังบันทึกคะแนนแล้ว)'.(count($over) > $cap ? ' — แสดง '.$cap.' รายการแรก' : ''),
        ['รายวิชา', 'นักเรียน', 'คะแนน / คะแนนเต็ม', 'แก้ไข'], $rows, count($over));

    $rows = '';
    foreach (array_slice($nograde, 0, $cap) as $i => [$g, $c, $why]) {
        $rows .= zrow([$cname($c, (int) $g['room']), $stu($g), h($why), '<a href="'.h($rec($c, (int) $g['room'])).'">หน้าครู</a> | <a href="'.h($edit($g)).'">รายบุคคล</a>'], $i);
    }
    $out .= $sec('มีคะแนนครบแต่ยังไม่มีผลการเรียน', 'กดบันทึกที่หน้าบันทึกผลการเรียนอีกครั้ง ระบบจะคิดผลให้'.(count($nograde) > $cap ? ' — แสดง '.$cap.' รายการแรก' : ''), ['รายวิชา', 'นักเรียน', 'คะแนน', 'แก้ไข'], $rows, count($nograde));

    $rows = '';
    foreach (array_slice($mismatch, 0, $cap) as $i => [$g, $c, $why]) {
        $rows .= zrow([$cname($c, (int) $g['room']), $stu($g), h($why), '<a href="'.h($rec($c, (int) $g['room'])).'">หน้าครู</a> | <a href="'.h($edit($g)).'">รายบุคคล</a> | <a href="'.h(a_url('grade_log', '&student='.(int) $g['student_id'].'&code='.rawurlencode((string) $c['course_code']))).'">ประวัติ</a>'], $i);
    }
    $out .= $sec('ผลการเรียนไม่ตรงกับคะแนนรวม', 'อาจแก้ผลการเรียนด้วยมือ หรือเปลี่ยนเกณฑ์ระดับผลการเรียนหลังบันทึก (ไม่รวมผู้ที่มีผลสอบแก้ไข) — ตรวจว่าตั้งใจหรือไม่'.(count($mismatch) > $cap ? ' — แสดง '.$cap.' รายการแรก' : ''),
        ['รายวิชา', 'นักเรียน', 'รายละเอียด', 'แก้ไข'], $rows, count($mismatch));

    $rows = '';
    $i = 0;
    foreach ($incomplete as $key => $n) {
        [$cid, $room] = array_map('intval', explode('|', $key));
        $c = $courses[$cid];
        $rows .= zrow([$cname($c, $room), h((string) ($c['teacher'] ?? '-')), [number_format($n).' คน', ' align="center"'], '<a href="'.h($rec($c, $room)).'">เปิดหน้าบันทึก</a>'], $i++);
    }
    $out .= $sec('ยังบันทึกคะแนนไม่ครบ (ไม่มีคะแนนระหว่างภาคหรือปลายภาค)', 'แยกตามรายวิชาและห้อง — ไม่นับผู้ที่ได้ ร / มส', ['รายวิชา', 'ครูผู้สอน', 'จำนวนนักเรียน', ''], $rows, count($incomplete));

    $rows = '';
    $i = 0;
    foreach ($actNoHr as $key => $n) {
        [$cid, $room] = array_map('intval', explode('|', $key));
        $c = $courses[$cid];
        $rows .= zrow([$cname($c, $room), h((string) ($c['teacher'] ?? '-')), [number_format($n).' คน', ' align="center"'], '<a href="'.h($rec($c, $room)).'">เปิดหน้าบันทึก</a>'], $i++);
    }
    $out .= $sec('กิจกรรมพัฒนาผู้เรียนที่ยังไม่บันทึกชั่วโมง', 'แยกตามกิจกรรมและห้อง', ['กิจกรรม', 'ครูผู้รับผิดชอบ', 'จำนวนนักเรียน', ''], $rows, count($actNoHr));

    $note = '<p style="width:983px;margin:0 auto 8px;text-align:left" class="gray_12">ตรวจข้อมูลผลการเรียนทั้งโรงเรียนของภาคเรียนที่เลือก ('.number_format(count($courses)).' รายวิชา, '.number_format(count($gs)).' รายการ) ก่อนอนุมัติผลการเรียน — หน้านี้อ่านอย่างเดียว ไม่แก้ข้อมูล</p>';
    $box = '<div style="width:983px;margin:0 auto 10px;text-align:left;font-size:14px;background:#fff;border:1px solid #ddd;border-radius:4px;padding:8px 12px"><b>สรุป:</b> '.implode('', $sum).'</div>';
    return $f.$note.$box.$out;
}
