<?php
/**
 * mis/app/educal.php
 * ปฏิทินการศึกษา: กิจกรรม / วันหยุด / สอบ ที่แอดมินและฝ่ายวิชาการเพิ่ม — นักเรียนดูได้ที่เมนู วิชาการ > ปฏิทินการศึกษา
 * md: kind=edu_cal r1=รหัส value={date, date_end, type, name, detail}
 * รวมวันหยุดจาก "ปฏิทินวันปฏิบัติงาน" (ประเภทวันหยุด) ให้อัตโนมัติ
 */
defined('MIS') or exit;

/** ประเภทกิจกรรม => [ชื่อ, สี] */
const EDU_CAL_TYPES = [
    'holiday' => ['วันหยุด', '#C0392B'],
    'activity' => ['กิจกรรม', '#2471A3'],
    'exam' => ['สอบ', '#AF601A'],
    'academic' => ['งานวิชาการ / กำหนดส่ง', '#7D3C98'],
    'other' => ['อื่น ๆ', '#5D6D7E'],
];

/** รายการในช่วงวันที่ (รวมวันหยุดจากปฏิทินวันปฏิบัติงาน) เรียงตามวันที่ */
function edu_cal_events(string $from, string $to): array
{
    $o = [];
    foreach (md_rows('edu_cal') as $r) {
        $d = json_decode((string) $r['value'], true) ?: [];
        $s = (string) ($d['date'] ?? '');
        $e = (string) ($d['date_end'] ?? '') ?: $s;
        if ($s === '' || $e < $from || $s > $to) {
            continue;
        }
        $o[] = ['id' => (string) $r['r1'], 'start' => $s, 'end' => max($s, $e), 'type' => isset(EDU_CAL_TYPES[$d['type'] ?? '']) ? $d['type'] : 'other',
            'name' => (string) ($d['name'] ?? ''), 'detail' => (string) ($d['detail'] ?? ''), 'src' => 'cal'];
    }
    $calHol = [];
    foreach ($o as $e) {
        if ($e['type'] === 'holiday') {
            for ($t = strtotime($e['start']); $t <= strtotime($e['end']); $t += 86400) {
                $calHol[date('Y-m-d', $t)] = true;
            }
        }
    }
    foreach (md_rows('workdays') as $r) {
        $d = json_decode((string) $r['value'], true) ?: [];
        $s = (string) ($d['date'] ?? '');
        // วันหยุดจากปฏิทินวันปฏิบัติงาน (ข้ามถ้าปฏิทินการศึกษากำหนดวันหยุดวันนั้นไว้แล้ว)
        if (($d['type'] ?? '') !== 'หยุด' || $s === '' || $s < $from || $s > $to || isset($calHol[$s])) {
            continue;
        }
        $o[] = ['id' => 'w'.$r['r1'], 'start' => $s, 'end' => $s, 'type' => 'holiday', 'name' => (string) ($d['name'] ?? 'วันหยุด'), 'detail' => '', 'src' => 'work'];
    }
    usort($o, fn($a, $b) => [$a['start'], $a['end'], $a['name']] <=> [$b['start'], $b['end'], $b['name']]);
    return $o;
}

/** ช่วงวันที่แบบไทย */
function edu_cal_range(string $s, string $e): string
{
    if ($e === '' || $e === $s) {
        return th_date($s, ' ');
    }
    [$ys, $ms] = [substr($s, 0, 4), substr($s, 5, 2)];
    [$ye, $me] = [substr($e, 0, 4), substr($e, 5, 2)];
    if ($ys === $ye && $ms === $me) {
        return (int) substr($s, 8, 2).' - '.th_date($e, ' ');
    }
    return th_date($s, ' ').' - '.th_date($e, ' ');
}

/** ป้ายประเภท */
function edu_cal_badge(string $type): string
{
    [$l, $c] = EDU_CAL_TYPES[$type] ?? EDU_CAL_TYPES['other'];
    return '<span style="display:inline-block;background:'.$c.';color:#fff;border-radius:3px;padding:0 6px;font-size:12px;white-space:nowrap">'.h($l).'</span>';
}

/** หน้าจัดการ (บริหารงานวิชาการ > ตารางสอน > ปฏิทินการศึกษา): ปฏิทินรายเดือน กดวันที่เพื่อเพิ่ม กดรายการเพื่อแก้ไข */
function adm_edu_cal(bool $post)
{
    $types = array_map(fn($x) => $x[0], EDU_CAL_TYPES);
    $func = (string) ($_GET['func'] ?? '');
    $m = (string) ($_GET['m'] ?? '');
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m)) {
        $m = date('Y-m');
    }
    $back = a_url('edu_cal', '&m='.$m);
    // เพิ่ม / แก้ไขจากฟอร์มในหน้าปฏิทิน
    if ($post && $func === 'Quick') {
        $id = preg_replace('/[^0-9]/', '', (string) ($_POST['id'] ?? '')) ?: (string) round(microtime(true) * 1000);
        $ds = (string) ($_POST['date'] ?? '');
        $de = (string) ($_POST['date_end'] ?? '');
        $name = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 200);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $ds) && $name !== '') {
            md_set('edu_cal', $id, '', '', json_encode(['date' => $ds, 'date_end' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $de) && $de > $ds ? $de : '',
                'type' => isset(EDU_CAL_TYPES[$_POST['type'] ?? '']) ? (string) $_POST['type'] : 'other', 'name' => $name,
                'detail' => mb_substr(trim((string) ($_POST['detail'] ?? '')), 0, 1000)], JSON_UNESCAPED_UNICODE));
            redirect(a_url('edu_cal', '&m='.substr($ds, 0, 7).'&msg=saved'));
        }
        redirect($back.'&err=1');
    }
    if (isset($_GET['del'])) {
        md_set('edu_cal', (string) $_GET['del'], '', '', null);
        redirect($back.'&msg=saved');
    }
    $first = $m.'-01';
    $days = (int) date('t', strtotime($first));
    $last = $m.'-'.sprintf('%02d', $days);
    $ev = edu_cal_events($first, $last);
    $byDay = [];
    foreach ($ev as $e) {
        for ($t = strtotime(max($e['start'], $first)); $t <= strtotime(min($e['end'], $last)); $t += 86400) {
            $byDay[(int) date('j', $t)][] = $e;
        }
    }
    $mt = TH_MONTHS[(int) substr($m, 5, 2)].' '.((int) substr($m, 0, 4) + 543);
    $prev = date('Y-m', strtotime($first.' -1 month'));
    $next = date('Y-m', strtotime($first.' +1 month'));
    $js = []; // ข้อมูลรายการสำหรับเปิดแก้ไข
    $chip = function (array $e) use (&$js) {
        $c = EDU_CAL_TYPES[$e['type']][1] ?? '#5D6D7E';
        if ($e['src'] !== 'cal') {
            return '<div class="ec-chip" style="background:'.$c.';opacity:.75" title="'.h($e['name']).' (จากปฏิทินวันปฏิบัติงาน)">'.h($e['name']).'</div>';
        }
        $js[$e['id']] = ['id' => $e['id'], 'date' => $e['start'], 'date_end' => $e['end'] !== $e['start'] ? $e['end'] : '', 'type' => $e['type'], 'name' => $e['name'], 'detail' => $e['detail']];
        return '<a class="ec-chip" href="javascript:void(0)" data-ev="'.h($e['id']).'" style="background:'.$c.'" title="กดเพื่อแก้ไข: '.h($e['name']).'">'.h($e['name']).'</a>';
    };
    $g = '<table class="ec-cal"><tr>';
    foreach (['อาทิตย์', 'จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์'] as $dn) {
        $g .= '<th>'.$dn.'</th>';
    }
    $g .= '</tr><tr>';
    $w = (int) date('w', strtotime($first));
    $g .= str_repeat('<td class="nd"></td>', $w);
    for ($d = 1; $d <= $days; $d++) {
        $ymd = $m.'-'.sprintf('%02d', $d);
        $dow = ($w + $d - 1) % 7;
        $chips = '';
        $hol = false;
        foreach ($byDay[$d] ?? [] as $e) {
            $chips .= $chip($e);
            $hol = $hol || $e['type'] === 'holiday';
        }
        $g .= '<td class="day'.($dow === 0 || $dow === 6 ? ' we' : '').($hol ? ' hol' : '').($ymd === date('Y-m-d') ? ' tdy' : '').'" data-d="'.$ymd.'" title="กดเพื่อเพิ่มกิจกรรมวันที่ '.$d.'">'
            .'<div class="dn">'.$d.'<span class="plus">+ เพิ่ม</span></div>'.$chips.'</td>';
        if ($dow === 6 && $d < $days) {
            $g .= '</tr><tr>';
        }
    }
    $end = ($w + $days) % 7;
    $g .= ($end ? str_repeat('<td class="nd"></td>', 7 - $end) : '').'</tr></table>';
    $topt = '';
    foreach ($types as $k => $l) {
        $topt .= '<option value="'.$k.'">'.h($l).'</option>';
    }
    $legend = '';
    foreach (EDU_CAL_TYPES as [$l, $c]) {
        $legend .= '<span><i style="background:'.$c.'"></i>'.h($l).'</span>';
    }
    $list = '';
    foreach ($ev as $i => $e) {
        $act = $e['src'] === 'cal'
            ? '<a href="javascript:void(0)" data-ev="'.h($e['id']).'">แก้ไข</a> · '.del_link(a_url('edu_cal', '&m='.$m.'&del='.rawurlencode($e['id'])))
            : '<a href="'.h(a_url('workdays')).'" class="gray_12">แก้ที่ปฏิทินวันปฏิบัติงาน</a>';
        $list .= zrow([[edu_cal_range($e['start'], $e['end']), ' style="white-space:nowrap"'], [edu_cal_badge($e['type']), ' align="center"'], h($e['name']).($e['detail'] !== '' ? '<div class="gray_12">'.nl2br(h($e['detail'])).'</div>' : ''),
            [$act, ' align="center" style="white-space:nowrap"']], $i);
    }
    $css = '<style>.ec{width:983px;margin:0 auto;text-align:left;font-size:14px}.ec-nav{display:flex;align-items:center;justify-content:space-between;margin:4px 0 8px}.ec-nav b{font-size:20px;color:#1F618D}'
        .'.ec-nav a.nb{display:inline-block;border:1px solid #bbb;background:#fff;border-radius:4px;padding:4px 12px;color:#333;text-decoration:none}.ec-add{display:inline-block;background:#1E8449;color:#fff!important;border-radius:4px;padding:6px 16px;font-size:15px;text-decoration:none;cursor:pointer}'
        .'.ec-cal{width:100%;border-collapse:collapse;table-layout:fixed;background:#fff}.ec-cal th{background:#5b9aa0;color:#fff;padding:6px;font-weight:normal;text-align:center}.ec-cal td{border:1px solid #dde3e8;vertical-align:top;height:92px;padding:3px}'
        .'.ec-cal td.day{cursor:pointer}.ec-cal td.day:hover{background:#EAF2F8}.ec-cal td.we{background:#fafbfc}.ec-cal td.hol{background:#fdecea}.ec-cal td.nd{background:#f2f4f5}.ec-cal td.tdy{outline:2px solid #2471A3;outline-offset:-2px}'
        .'.ec-cal .dn{text-align:right;color:#555}.ec-cal .plus{display:none;float:left;color:#1E8449;font-size:12px}.ec-cal td.day:hover .plus{display:inline}.ec-cal td.hol .dn{color:#C0392B;font-weight:bold}'
        .'.ec-chip{display:block;color:#fff!important;border-radius:3px;font-size:12px;line-height:1.4;padding:1px 5px;margin-top:2px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;text-decoration:none}'
        .'.ec-lg{margin:6px 0 14px}.ec-lg span{margin-right:14px}.ec-lg i{display:inline-block;width:11px;height:11px;border-radius:2px;margin-right:4px;vertical-align:-1px}'
        .'#ecDlg{position:fixed;inset:0;background:rgba(0,0,0,.35);display:none;z-index:9999;align-items:center;justify-content:center}#ecDlg .bx{background:#fff;border-radius:6px;width:460px;max-width:94vw;padding:16px 20px;box-shadow:0 10px 40px rgba(0,0,0,.3)}'
        .'#ecDlg h3{margin:0 0 10px;color:#1F618D;font-size:18px}#ecDlg label{display:block;margin:8px 0 3px;color:#444}#ecDlg input,#ecDlg select,#ecDlg textarea{width:100%;box-sizing:border-box;height:32px;font-size:15px;border:1px solid #bbb;border-radius:4px;padding:0 6px}'
        .'#ecDlg textarea{height:64px;padding:4px 6px}#ecDlg .row2{display:flex;gap:10px}#ecDlg .row2>div{flex:1}#ecDlg .ft{margin-top:14px;display:flex;gap:8px;align-items:center}#ecDlg .sv{background:#1E8449;color:#fff;border:0;border-radius:4px;padding:7px 20px;font-size:15px;cursor:pointer}'
        .'#ecDlg .cc{background:#eee;border:1px solid #bbb;border-radius:4px;padding:6px 14px;cursor:pointer}#ecDlg .dl{margin-left:auto;color:#C0392B}</style>';
    $dlg = '<div id="ecDlg"><div class="bx"><h3 id="ecT">เพิ่มกิจกรรม / วันหยุด</h3><form method="post" action="'.h(a_url('edu_cal', '&func=Quick&m='.$m)).'"><input type="hidden" name="id" id="ecId">'
        .'<label>ชื่อกิจกรรม / วันหยุด *</label><input type="text" name="name" id="ecN" required maxlength="200" placeholder="เช่น วันพ่อแห่งชาติ, สอบกลางภาค">'
        .'<label>ประเภท</label><select name="type" id="ecTy">'.$topt.'</select>'
        .'<div class="row2"><div><label>วันที่ *</label><input type="date" name="date" id="ecD" required></div><div><label>ถึงวันที่ (ถ้าหลายวัน)</label><input type="date" name="date_end" id="ecE"></div></div>'
        .'<label>รายละเอียด (ถ้ามี)</label><textarea name="detail" id="ecX" maxlength="1000"></textarea>'
        .'<div class="ft"><button type="submit" class="sv">บันทึก</button><button type="button" class="cc" onclick="ecClose()">ยกเลิก</button><a href="javascript:void(0)" class="dl" id="ecDel" style="display:none">ลบรายการนี้</a></div></form></div></div>';
    $script = '<script>(function(){var EV='.json_encode($js, JSON_UNESCAPED_UNICODE).',dlg=document.getElementById("ecDlg"),delBase='.json_encode(a_url('edu_cal', '&m='.$m.'&del=')).';'
        .'function open(o){document.getElementById("ecT").textContent=o.id?"แก้ไขกิจกรรม / วันหยุด":"เพิ่มกิจกรรม / วันหยุด";document.getElementById("ecId").value=o.id||"";document.getElementById("ecN").value=o.name||"";'
        .'document.getElementById("ecTy").value=o.type||"activity";document.getElementById("ecD").value=o.date||"";document.getElementById("ecE").value=o.date_end||"";document.getElementById("ecX").value=o.detail||"";'
        .'var dl=document.getElementById("ecDel");dl.style.display=o.id?"":"none";dl.onclick=function(){if(confirm("ลบ \""+(o.name||"")+"\" ?"))location.href=delBase+encodeURIComponent(o.id);};dlg.style.display="flex";setTimeout(function(){document.getElementById("ecN").focus();},50);}'
        .'window.ecClose=function(){dlg.style.display="none";};window.ecNew=function(d){open({date:d||""});};dlg.addEventListener("click",function(e){if(e.target===dlg)ecClose();});document.addEventListener("keydown",function(e){if(e.key==="Escape")ecClose();});'
        .'document.addEventListener("click",function(e){var a=e.target.closest("[data-ev]");if(a){e.preventDefault();e.stopPropagation();if(EV[a.dataset.ev])open(EV[a.dataset.ev]);return;}var td=e.target.closest("td.day");if(td&&!e.target.closest(".ec-chip"))open({date:td.dataset.d});});})();</script>';
    $err = isset($_GET['err']) ? msg_box('กรุณากรอกชื่อกิจกรรมและวันที่ให้ครบ', false) : '';
    return $err.$css.'<div class="ec">'
        .'<div style="display:flex;justify-content:space-between;align-items:center"><span class="gray_12">กดที่วันในปฏิทินเพื่อเพิ่มกิจกรรม/วันหยุด · กดที่รายการสีเพื่อแก้ไขหรือลบ · นักเรียนดูได้ที่เมนู วิชาการ &gt; ปฏิทินการศึกษา</span>'
        .'<a class="ec-add" href="javascript:void(0)" onclick="ecNew(\'\')">+ เพิ่มกิจกรรม / วันหยุด</a></div>'
        .'<div class="ec-nav"><a class="nb" href="'.h(a_url('edu_cal', '&m='.$prev)).'">‹ เดือนก่อน</a><b>'.h($mt).'</b><a class="nb" href="'.h(a_url('edu_cal', '&m='.$next)).'">เดือนถัดไป ›</a></div>'
        .($m !== date('Y-m') ? '<div style="text-align:center;margin:-4px 0 8px"><a href="'.h(a_url('edu_cal')).'">กลับไปเดือนปัจจุบัน</a></div>' : '')
        .$g.'<div class="ec-lg">'.$legend.'<span class="gray_12">สีจาง = วันหยุดจากปฏิทินวันปฏิบัติงาน</span></div></div>'
        .list_table('รายการเดือน'.$mt, ['วันที่', 'ประเภท', 'กิจกรรม / วันหยุด', ['', ' style="width:150px"']], $list ?: '<tr><td colspan="4" style="text-align:center;color:#999">ยังไม่มีรายการในเดือนนี้ — กดที่วันในปฏิทินเพื่อเพิ่ม</td></tr>')
        .$dlg.$script;
}
