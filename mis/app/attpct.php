<?php
/**
 * mis/app/attpct.php
 * กรอกเวลาเรียน (ร้อยละ) ย้อนหลังทั้งห้อง: นักเรียน × รายวิชา — สำหรับภาคเรียนที่ไม่มีการเช็คชื่อในระบบนี้ หรือแก้ร้อยละที่พิมพ์ในใบเกรด
 * เก็บเป็นค่าที่กรอกแยกต่างหาก (mis_data kind=att_pct, r1=รายวิชา, r2=นักเรียน) ไม่สร้าง/ไม่แก้การเช็คชื่อรายคาบ
 * มีค่าที่กรอก = ใช้ค่านั้นแทนร้อยละจากการเช็คชื่อ, ลบค่าที่กรอก = กลับไปใช้การเช็คชื่อ
 */
defined('MIS') or exit;

/** ร้อยละเวลาเรียนที่กรอกไว้ [course => [sid => ร้อยละ]] */
function att_manual(array $courseIds): array
{
    $o = [];
    $ids = array_values(array_unique(array_map('intval', $courseIds)));
    foreach (array_chunk($ids, 500) as $ch) {
        foreach (md_rows('att_pct', $ch) as $r) {
            $o[(int) $r['r1']][(int) $r['r2']] = (float) $r['value'];
        }
    }
    return $o;
}

/** แสดงร้อยละ: 85 / 92.5 */
function att_pct_txt(float $v): string
{
    return (string) round($v, 2);
}

function adm_att_pct(bool $post)
{
    $terms = ge_terms();
    $ytk = (string) ($_GET['yt'] ?? yt());
    if (!isset($terms[$ytk])) {
        $ytk = yt();
    }
    $_GET['yt'] = $ytk; // rpt_room_students ใช้รายชื่อห้องของปีการศึกษาที่เลือก
    [$y, $t] = array_map('intval', explode('/', $ytk));
    $rooms = room_options();
    $room = (int) ($_GET['room'] ?? 0);
    $room = isset($rooms[$room]) ? $room : 0;
    $f = pick_form('att_pct', ['yt' => ['ภาคเรียน', $terms, $ytk], 'room' => ['ห้อง', ['' => '- เลือกห้อง -'] + $rooms, $room ?: '']]);
    $note = '<p style="width:983px;margin:0 auto 8px;text-align:left;line-height:1.7" class="gray_12">กรอกเวลาเรียนเป็นร้อยละ (0-100) ของแต่ละวิชา ใช้พิมพ์ใน ปพ.5, ปพ.6 และรายงานผลการเรียน'
        .' — ตัวเลขสีเทาในช่องคือร้อยละจากการเช็คชื่อของครู ถ้าไม่กรอกทับระบบจะใช้ค่านั้น, ลบตัวเลขที่กรอกแล้วบันทึก = กลับไปใช้การเช็คชื่อ<br>'
        .'การกรอกหน้านี้ไม่แก้การเช็คชื่อรายคาบของครู และเก็บในประวัติการแก้ไขคะแนน — ถ้าต่ำกว่า 80 เมื่อครูบันทึกคะแนนครั้งต่อไป ผลการเรียนจะเป็น มส ตามเกณฑ์เดิม</p>';
    if (!$room) {
        return $f.$note;
    }
    $base = a_url('att_pct', '&yt='.rawurlencode($ytk).'&room='.$room);
    $studs = rpt_room_students($room);
    $sids = array_map(fn($s) => (int) $s['id'], $studs);
    // เฉพาะวิชาที่นักเรียนลงทะเบียน (ไม่รวมกิจกรรมพัฒนาผู้เรียน ซึ่งบันทึกเป็นชั่วโมง)
    $cols = [];
    $gid = [];
    if ($sids) {
        foreach (q('SELECT G.`id` gid, G.`student_id`, C.`id`, C.`course_code`, C.`course_name`, C.`type` FROM {grade} G JOIN {course} C ON C.`id`=G.`course_id`'
            .' WHERE G.`student_id` IN ('.implode(',', $sids).') AND C.`year`=? AND C.`term`=? AND C.`type`<>9', [$y, $t]) as $r) {
            $cols[(int) $r['id']] = $r;
            $gid[(int) $r['student_id']][(int) $r['id']] = (int) $r['gid'];
        }
    }
    uasort($cols, fn($a, $b) => [(int) $a['type'], sara_rank((string) $a['course_code']), (string) $a['course_code']] <=> [(int) $b['type'], sara_rank((string) $b['course_code']), (string) $b['course_code']]);
    $man = att_manual(array_keys($cols));

    if ($post) {
        $set = [];
        $del = [];
        $log = [];
        $bad = 0;
        foreach (json_decode((string) ($_POST['d'] ?? ''), true) ?: [] as $k => $v) {
            if (!preg_match('/^(\d+)_(\d+)$/', (string) $k, $m) || !isset($gid[(int) $m[1]][(int) $m[2]])) {
                continue;
            }
            [$sid, $cid] = [(int) $m[1], (int) $m[2]];
            $v = is_scalar($v) ? trim(tt_ar((string) $v)) : 'x';
            $old = isset($man[$cid][$sid]) ? att_pct_txt($man[$cid][$sid]) : null;
            if ($v === '') {
                if ($old !== null) {
                    $del[] = [$cid, $sid];
                    $log[] = [$gid[$sid][$cid], $sid, $cid, $old, null];
                }
                continue;
            }
            if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $v) || (float) $v > 100) {
                $bad++;
                continue;
            }
            $v = att_pct_txt((float) $v);
            if ($v !== $old) {
                $set[] = [$cid, $sid, $v];
                $log[] = [$gid[$sid][$cid], $sid, $cid, $old, $v];
            }
        }
        // บันทึกเป็นชุด (ทั้งห้องหลายร้อยช่องในไม่กี่คำสั่ง)
        $me = me();
        foreach (array_chunk($set, 200) as $ch) {
            $p = [];
            foreach ($ch as [$cid, $sid, $v]) {
                array_push($p, 'att_pct', (string) $cid, (string) $sid, $v, (int) $me['id']);
            }
            q('INSERT INTO {mis_data} (`kind`,`r1`,`r2`,`r3`,`value`,`updated_by`,`updated_at`) VALUES '.implode(',', array_fill(0, count($ch), "(?,?,?,'',?,?,NOW())"))
                .' ON DUPLICATE KEY UPDATE `value`=VALUES(`value`), `updated_by`=VALUES(`updated_by`), `updated_at`=NOW()', $p);
        }
        foreach (array_chunk($del, 200) as $ch) {
            $p = [];
            foreach ($ch as [$cid, $sid]) {
                array_push($p, (string) $cid, (string) $sid);
            }
            q('DELETE FROM {mis_data} WHERE `kind`=\'att_pct\' AND ('.implode(' OR ', array_fill(0, count($ch), '(`r1`=? AND `r2`=?)')).')', $p);
        }
        if ($log) {
            glog_ensure();
            foreach (array_chunk($log, 200) as $ch) {
                $p = [];
                foreach ($ch as [$g, $sid, $cid, $o, $n]) {
                    array_push($p, (int) $me['id'], (string) ($me['name'] ?? ''), glog_source(), $g, $sid, $cid, 'เวลาเรียน (ร้อยละ) ที่กรอก', $o, $n);
                }
                q('INSERT INTO {grade_log} (`created_at`,`user_id`,`user_name`,`source`,`grade_id`,`student_id`,`course_id`,`field`,`old_value`,`new_value`) VALUES '
                    .implode(',', array_fill(0, count($ch), '(NOW(),?,?,?,?,?,?,?,?,?)')), $p);
            }
        }
        redirect($base.'&n='.count($log).($bad ? '&bad='.$bad : ''));
    }

    $msg = isset($_GET['n']) ? msg_box('บันทึกแล้ว '.(int) $_GET['n'].' ช่อง'.(isset($_GET['bad']) ? ' (ข้ามค่าที่ไม่ใช่ 0-100 จำนวน '.(int) $_GET['bad'].' ช่อง)' : '')) : '';
    if (!$cols) {
        return $f.$note.$msg.msg_box('ห้องนี้ยังไม่มีรายวิชาที่ลงทะเบียนในภาคเรียนที่ '.$t.'/'.$y, false);
    }
    $att = rpt_attendance(array_keys($cols), false);
    $head = '<tr><th>เลขที่</th><th>รหัส</th><th>ชื่อ - สกุล</th>';
    foreach ($cols as $c) {
        $head .= '<th class="ap-c" title="'.h($c['course_name']).'">'.h($c['course_code']).'<div class="ap-n">'.h($c['course_name']).'</div></th>';
    }
    $body = '';
    foreach ($studs as $s) {
        $sid = (int) $s['id'];
        $body .= '<tr><td class="c">'.h((string) ($s['number'] ?: '-')).'</td><td class="c">'.h((string) $s['student_id']).'</td><td style="white-space:nowrap">'.h((string) $s['name']).'</td>';
        foreach ($cols as $cid => $c) {
            if (!isset($gid[$sid][$cid])) {
                $body .= '<td class="c" style="background:#eee" title="ไม่ได้ลงทะเบียนวิชานี้"></td>';
                continue;
            }
            $v = isset($man[$cid][$sid]) ? att_pct_txt($man[$cid][$sid]) : '';
            $a = $att[$cid][$sid] ?? null;
            $body .= '<td class="c"><input type="text" class="ap" data-k="'.$sid.'_'.$cid.'" value="'.h($v).'" placeholder="'.($a === null ? '' : h(number_format($a, 0))).'" maxlength="6" inputmode="decimal" autocomplete="off"/></td>';
        }
        $body .= '</tr>';
    }
    $css = '<style>.ap-w{width:max-content;max-width:calc(100vw - 40px);position:relative;left:50%;transform:translateX(-50%);overflow-x:auto;text-align:left}.ap-t{border-collapse:collapse;background:#fff;font-size:12px}.ap-t th,.ap-t td{border:1px solid #bbb;padding:2px 3px}.ap-t th{background:#e8f1f8;font-weight:normal}'
        .'.ap-t td.c{text-align:center}.ap-c{min-width:44px}.ap-n{font-size:10px;color:#555;max-width:52px;overflow:hidden;white-space:nowrap;text-overflow:ellipsis}.ap{width:40px;height:22px;text-align:center;font-size:13px;border:1px solid #ccc;border-radius:3px}'
        .'.ap::placeholder{color:#aaa}.ap.bad{border-color:#e74c3c;background:#fdecea}.ap.chg{background:#FFF7C2}.ap-b{width:983px;margin:0 auto 8px;text-align:left}.ap-b button{height:28px;padding:0 12px;cursor:pointer;margin-right:6px}</style>';
    $btns = '<div class="ap-b"><button type="button" class="general radius" onclick="apFill(0)">ใส่ 100 ทุกช่องที่ยังไม่มีข้อมูล</button>'
        .'<button type="button" class="general radius" onclick="apFill(1)">ใส่ 100 ทั้งห้อง (ทับร้อยละจากการเช็คชื่อด้วย)</button><span class="gray_12" id="apMsg">กดแล้วตรวจดูก่อน จากนั้นกด "บันทึกเวลาเรียน"</span></div>';
    $js = '<script>(function(){var A=[].slice.call(document.querySelectorAll("input.ap"));function ok(v){return v===""||(/^\\d{1,3}(\\.\\d{1,2})?$/.test(v)&&+v<=100)}'
        .'function p(e){var v=e.value.trim();e.classList.toggle("bad",!ok(v));e.classList.toggle("chg",ok(v)&&v!==e.defaultValue)}'
        .'A.forEach(function(e){e.addEventListener("input",function(){p(e)})});'
        .'window.apFill=function(all){var n=0;A.forEach(function(e){if(all||(e.value.trim()===""&&e.placeholder==="")){if(e.value!=="100")n++;e.value="100";p(e)}});document.getElementById("apMsg").textContent="ใส่ 100 แล้ว "+n+" ช่อง (สีเหลือง) ยังไม่บันทึก กด \\"บันทึกเวลาเรียน\\" ด้านล่าง"};'
        .'window.apSave=function(){var b=A.filter(function(e){return !ok(e.value.trim())});if(b.length){AlertBox.alert("<br>กรุณากรอกร้อยละ 0-100 เท่านั้น","");b[0].focus();return}'
        .'var d={};A.forEach(function(e){var v=e.value.trim();if(v!==e.defaultValue)d[e.getAttribute("data-k")]=v});var f=document.forms.apf;f.d.value=JSON.stringify(d);f.submit()}})();</script>';
    $title = '<p style="width:983px;margin:0 auto 6px;text-align:left;font-size:15px"><b>เวลาเรียน (ร้อยละ) ห้อง '.h($rooms[$room]).' ภาคเรียนที่ '.$t.' ปีการศึกษา '.$y.'</b> — '.count($studs).' คน, '.count($cols).' รายวิชา</p>';
    return $css.$f.$note.$msg.$title.$btns.'<form name="apf" method="post" action="'.h($base).'" onsubmit="apSave();return false"><input type="hidden" name="d" value=""/><div style="width:983px;margin:0 auto"><div class="ap-w"><table class="ap-t">'.$head.'</tr>'.$body.'</table></div></div>'
        .'<div style="width:983px;margin:10px auto;text-align:center"><button type="button" class="general radius" onclick="apSave()" style="height:32px;font-size:15px;padding:0 24px;cursor:pointer">บันทึกเวลาเรียน</button></div></form>'.$js;
}
