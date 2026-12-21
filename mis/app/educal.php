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
    if (($_GET['ics'] ?? '') === 'renew') {
        edu_cal_ics_token(true);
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
    $g .= '</tr>';
    // แต่ละสัปดาห์: แถวเลขวัน + แถวแถบกิจกรรม (กิจกรรมหลายวันติดกันเป็นแถบเดียว) + แถวเว้นที่
    $w = (int) date('w', strtotime($first));
    $nWeeks = (int) ceil(($w + $days) / 7);
    $dayCell = function (array $cols, array $colCls, int $c, string $inner = '') use ($m): string {
        if (!$cols[$c]) {
            return '<td class="nd"></td>';
        }
        return '<td class="'.$colCls[$c].'" data-d="'.$m.'-'.sprintf('%02d', $cols[$c]).'" title="กดเพื่อเพิ่มกิจกรรมวันที่ '.$cols[$c].'">'.$inner.'</td>';
    };
    for ($wk = 0; $wk < $nWeeks; $wk++) {
        $cols = [];
        $colCls = [];
        for ($c = 0; $c < 7; $c++) {
            $d = $wk * 7 + $c - $w + 1;
            $cols[$c] = $d >= 1 && $d <= $days ? $d : 0;
            $hol = $cols[$c] && array_filter($byDay[$d] ?? [], fn($e) => $e['type'] === 'holiday');
            $colCls[$c] = 'day'.($c === 0 || $c === 6 ? ' we' : '').($hol ? ' hol' : '');
        }
        $row = '<tr class="wk-d">';
        for ($c = 0; $c < 7; $c++) {
            $ymd = $m.'-'.sprintf('%02d', $cols[$c]);
            $row .= $dayCell($cols, $colCls, $c, '<div class="dn"><span class="num'.($ymd === date('Y-m-d') ? ' tdy' : '').'">'.$cols[$c].'</span><span class="plus">+ เพิ่ม</span></div>');
        }
        $g .= $row.'</tr>';
        // ช่วงของกิจกรรมในสัปดาห์นี้ แล้วจัดลงแถว (lane) ไม่ให้ทับกัน
        $wStart = $wk * 7 - $w + 1;
        $segs = [];
        foreach ($ev as $i => $e) {
            $sd = (int) date('j', strtotime(max($e['start'], $first)));
            $ed = (int) date('j', strtotime(min($e['end'], $last)));
            $c0 = max(0, $sd - $wStart);
            $c1 = min(6, $ed - $wStart);
            if ($c0 <= 6 && $c1 >= 0 && $c0 <= $c1) {
                $segs[] = ['i' => $i, 'c0' => $c0, 'c1' => $c1, 'l' => $e['start'] < $m.'-'.sprintf('%02d', $wStart + $c0), 'r' => $e['end'] > $m.'-'.sprintf('%02d', $wStart + $c1)];
            }
        }
        usort($segs, fn($a, $b) => [$a['c0'], $b['c1'] - $b['c0'], $a['i']] <=> [$b['c0'], $a['c1'] - $a['c0'], $b['i']]);
        $lanes = [];
        foreach ($segs as $sg) {
            $L = 0;
            while (isset($lanes[$L]) && array_filter($lanes[$L], fn($o) => $o['c0'] <= $sg['c1'] && $sg['c0'] <= $o['c1'])) {
                $L++;
            }
            $lanes[$L][] = $sg;
        }
        ksort($lanes);
        foreach ($lanes as $lane) {
            usort($lane, fn($a, $b) => $a['c0'] <=> $b['c0']);
            $row = '<tr class="wk-l">';
            $c = 0;
            foreach ($lane as $sg) {
                for (; $c < $sg['c0']; $c++) {
                    $row .= $dayCell($cols, $colCls, $c);
                }
                $bar = $chip($ev[$sg['i']]);
                $bar = preg_replace('/class="ec-chip"/', 'class="ec-chip'.($sg['l'] ? ' cl' : '').($sg['r'] ? ' cr' : '').'"', $bar, 1);
                $row .= '<td class="bar-td '.str_replace('day', '', $colCls[$sg['c0']]).'"'.($sg['c1'] > $sg['c0'] ? ' colspan="'.($sg['c1'] - $sg['c0'] + 1).'"' : '').'>'.$bar.'</td>';
                $c = $sg['c1'] + 1;
            }
            for (; $c < 7; $c++) {
                $row .= $dayCell($cols, $colCls, $c);
            }
            $g .= $row.'</tr>';
        }
        $row = '<tr class="wk-f l'.min(3, count($lanes)).'">';
        for ($c = 0; $c < 7; $c++) {
            $row .= $dayCell($cols, $colCls, $c);
        }
        $g .= $row.'</tr>';
    }
    $g .= '</table>';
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
        $act .= '<div><a href="'.h(edu_cal_gcal_add($e)).'" target="_blank" rel="noopener" class="gray_12" title="เพิ่มรายการนี้ลง Google Calendar ของตนเอง">+ Google Calendar</a></div>';
        $list .= zrow([[edu_cal_range($e['start'], $e['end']), ' style="white-space:nowrap"'], [edu_cal_badge($e['type']), ' align="center"'], h($e['name']).($e['detail'] !== '' ? '<div class="gray_12">'.nl2br(h($e['detail'])).'</div>' : ''),
            [$act, ' align="center" style="white-space:nowrap"']], $i);
    }
    $css = '<style>.ec{width:983px;margin:0 auto;text-align:left;font-size:14px}.ec-nav{display:flex;align-items:center;justify-content:space-between;margin:4px 0 8px}.ec-nav b{font-size:20px;color:#1F618D}'
        .'.ec-nav a.nb{display:inline-block;border:1px solid #bbb;background:#fff;border-radius:4px;padding:4px 12px;color:#333;text-decoration:none}.ec-add{display:inline-block;background:#1E8449;color:#fff!important;border-radius:4px;padding:6px 16px;font-size:15px;text-decoration:none;cursor:pointer}'
        .'.ec-cal{width:100%;border-collapse:collapse;table-layout:fixed;background:#fff}.ec-cal th{background:#5b9aa0;color:#fff;padding:6px;font-weight:normal;text-align:center}.ec-cal td{border-left:1px solid #dde3e8;border-right:1px solid #dde3e8;vertical-align:top;padding:0 3px}.ec-cal tr.wk-d td{border-top:1px solid #dde3e8;padding-top:3px}'
        .'.ec-cal tr.wk-f td{border-bottom:1px solid #dde3e8;height:66px}.ec-cal tr.wk-f.l1 td{height:46px}.ec-cal tr.wk-f.l2 td{height:26px}.ec-cal tr.wk-f.l3 td{height:6px}.ec-cal td.bar-td{padding:1px 2px}'
        .'.ec-cal td.day{cursor:pointer}.ec-cal td.day.hv{background:#EAF2F8}.ec-cal td.we{background:#fafbfc}.ec-cal td.hol{background:#fdecea}.ec-cal td.nd{background:#f2f4f5}.ec-cal .num.tdy{display:inline-block;background:#2471A3;color:#fff;border-radius:50%;min-width:22px;height:22px;line-height:22px;text-align:center}'
        .'.ec-cal .dn{text-align:right;color:#555}.ec-cal .plus{display:none;float:left;color:#1E8449;font-size:12px}.ec-cal td.day.hv .plus{display:inline}.ec-cal td.hol .dn{color:#C0392B;font-weight:bold}'
        .'.ec-chip{display:block;color:#fff!important;border-radius:3px;font-size:12px;line-height:1.4;padding:1px 5px;margin-top:1px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;text-decoration:none}.ec-chip.cl{border-top-left-radius:0;border-bottom-left-radius:0;margin-left:-3px}.ec-chip.cr{border-top-right-radius:0;border-bottom-right-radius:0;margin-right:-3px}'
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
        .'var hv="";function hov(d){if(d===hv)return;document.querySelectorAll(".ec-cal td.hv").forEach(function(x){x.classList.remove("hv");});hv=d;if(d)document.querySelectorAll(\'.ec-cal td.day[data-d="\'+d+\'"]\').forEach(function(x){x.classList.add("hv");});}'
        .'document.addEventListener("mouseover",function(e){var td=e.target.closest(".ec-cal td.day");hov(td&&!e.target.closest(".ec-chip")?td.dataset.d:"");});'
        .'document.addEventListener("click",function(e){var a=e.target.closest("[data-ev]");if(a){e.preventDefault();e.stopPropagation();if(EV[a.dataset.ev])open(EV[a.dataset.ev]);return;}var td=e.target.closest("td.day");if(td&&!e.target.closest(".ec-chip"))open({date:td.dataset.d});});})();</script>';
    $err = isset($_GET['err']) ? msg_box('กรุณากรอกชื่อกิจกรรมและวันที่ให้ครบ', false) : '';
    return $err.$css.'<div class="ec">'
        .'<div style="display:flex;justify-content:space-between;align-items:center"><span class="gray_12">กดที่วันในปฏิทินเพื่อเพิ่มกิจกรรม/วันหยุด · กดที่รายการสีเพื่อแก้ไขหรือลบ · นักเรียนดูได้ที่เมนู วิชาการ &gt; ปฏิทินการศึกษา</span>'
        .'<a class="ec-add" href="javascript:void(0)" onclick="ecNew(\'\')">+ เพิ่มกิจกรรม / วันหยุด</a></div>'
        .'<div class="ec-nav"><a class="nb" href="'.h(a_url('edu_cal', '&m='.$prev)).'">‹ เดือนก่อน</a><b>'.h($mt).'</b><a class="nb" href="'.h(a_url('edu_cal', '&m='.$next)).'">เดือนถัดไป ›</a></div>'
        .($m !== date('Y-m') ? '<div style="text-align:center;margin:-4px 0 8px"><a href="'.h(a_url('edu_cal')).'">กลับไปเดือนปัจจุบัน</a></div>' : '')
        .$g.'<div class="ec-lg">'.$legend.'<span class="gray_12">สีจาง = วันหยุดจากปฏิทินวันปฏิบัติงาน</span></div></div>'
        .list_table('รายการเดือน'.$mt, ['วันที่', 'ประเภท', 'กิจกรรม / วันหยุด', ['', ' style="width:150px"']], $list ?: '<tr><td colspan="4" style="text-align:center;color:#999">ยังไม่มีรายการในเดือนนี้ — กดที่วันในปฏิทินเพื่อเพิ่ม</td></tr>')
        .edu_cal_sync_box().$dlg.$script;
}

/* ---------------------------------------------------------------- เชื่อมกับ Google Calendar
 * ลิงก์ปฏิทิน (iCal / .ics) สำหรับ "เพิ่มปฏิทิน > จาก URL" ใน Google Calendar, ปฏิทิน iPhone, Outlook
 * md: kind=edu_cal_ics r1=token value=รหัสลับในลิงก์ (สร้างใหม่ได้ ลิงก์เดิมจะใช้ไม่ได้)
 */

function edu_cal_ics_token(bool $renew = false): string
{
    $t = (string) md_get('edu_cal_ics', 'token');
    if ($renew || !preg_match('/^[a-f0-9]{32}$/', $t)) {
        $t = bin2hex(random_bytes(16));
        md_set('edu_cal_ics', 'token', '', '', $t);
    }
    return $t;
}

function edu_cal_base_url(): string
{
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $host = preg_replace('/[^A-Za-z0-9.\-:]/', '', (string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost'));
    return ($https ? 'https' : 'http').'://'.$host;
}

/** ลิงก์ .ics ของปฏิทินการศึกษา */
function edu_cal_ics_url(): string
{
    return edu_cal_base_url().'/mis/calendar.php?t='.edu_cal_ics_token();
}

/** หน้า "เพิ่มปฏิทินจาก URL" ของ Google Calendar
 *  (ลิงก์แบบ cid=webcal:// ใช้ไม่ได้ Google ขึ้น "Unable to add calendar" เพราะดึงผ่าน http แล้วถูกส่งต่อไป https)
 */
function edu_cal_gcal_subscribe(): string
{
    return 'https://calendar.google.com/calendar/u/0/r/settings/addbyurl';
}

/** ปุ่มติดตามใน Google Calendar: คัดลอกลิงก์ปฏิทินให้ แล้วเปิดหน้าเพิ่มจาก URL ของ Google ให้วาง */
function edu_cal_subscribe_btn(string $label, string $attr): string
{
    $id = 'ecSub'.substr(md5($label), 0, 6);
    return '<a href="'.h(edu_cal_gcal_subscribe()).'" target="_blank" rel="noopener" '.$attr.' onclick="var u='.h(json_encode(edu_cal_ics_url())).';'
        .'try{navigator.clipboard.writeText(u);}catch(e){}var t=document.getElementById(\''.$id.'\');if(t)t.style.display=\'block\';">'.$label.'</a>'
        .'<div id="'.$id.'" style="display:none;margin-top:6px;font-size:13px;color:#1E8449;text-align:left;line-height:1.5">คัดลอกลิงก์ปฏิทินแล้ว — ในหน้า Google Calendar ที่เปิดขึ้น ให้วางลิงก์ (Ctrl+V / กดค้างแล้ววาง) ในช่อง "URL of calendar" แล้วกด "Add calendar" '
        .'<br><span style="color:#555">ถ้าวางไม่ได้ ให้คัดลอกลิงก์นี้: <input type="text" readonly value="'.h(edu_cal_ics_url()).'" onclick="this.select()" style="width:100%;max-width:520px;font-size:12px"/></span></div>';
}

/** ลิงก์ "เพิ่มลง Google Calendar" ของกิจกรรมเดียว (ทั้งวัน) */
function edu_cal_gcal_add(array $e): string
{
    $end = date('Ymd', strtotime($e['end'].' +1 day'));
    $type = EDU_CAL_TYPES[$e['type']][0] ?? '';
    return 'https://calendar.google.com/calendar/render?'.http_build_query(['action' => 'TEMPLATE', 'text' => $e['name'],
        'dates' => str_replace('-', '', $e['start']).'/'.$end, 'details' => trim($type.($e['detail'] !== '' ? "\n".$e['detail'] : '')."\n".cfg('school_name', '')), 'ctz' => 'Asia/Bangkok'], '', '&', PHP_QUERY_RFC3986);
}

/** ข้อความตามรูปแบบ iCal (escape + พับบรรทัดไม่เกิน 75 ไบต์ โดยไม่ตัดกลางตัวอักษร) */
function edu_cal_ics_line(string $k, string $v, bool $raw = false): string
{
    if (!$raw) {
        $v = str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\\;', '\\,', '\\n', '\\n', ''], $v);
    }
    $s = $k.':'.$v;
    $out = '';
    $line = '';
    foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
        if (strlen($line.$ch) > ($out === '' ? 75 : 74)) {
            $out .= ($out === '' ? '' : "\r\n ").$line;
            $line = '';
        }
        $line .= $ch;
    }
    return $out.($out === '' ? '' : "\r\n ").$line."\r\n";
}

/** ส่งไฟล์ปฏิทิน .ics (กิจกรรมย้อนหลัง 1 ปี ถึงล่วงหน้า 18 เดือน) */
function edu_cal_ics_out(): void
{
    $name = 'ปฏิทินการศึกษา '.cfg('school_name', '');
    $host = preg_replace('/[^a-z0-9.\-]/', '', strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'schoolmin')));
    $o = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//schoolmin//edu_cal//TH\r\nCALSCALE:GREGORIAN\r\nMETHOD:PUBLISH\r\n"
        .edu_cal_ics_line('X-WR-CALNAME', $name).edu_cal_ics_line('X-WR-CALDESC', 'กิจกรรม วันหยุด และวันสอบ จากระบบสารสนเทศโรงเรียน')
        ."X-WR-TIMEZONE:Asia/Bangkok\r\nREFRESH-INTERVAL;VALUE=DURATION:PT6H\r\nX-PUBLISHED-TTL:PT6H\r\n";
    $stamp = gmdate('Ymd\THis\Z');
    foreach (edu_cal_events(date('Y-m-d', strtotime('-1 year')), date('Y-m-d', strtotime('+18 months'))) as $e) {
        $type = EDU_CAL_TYPES[$e['type']][0] ?? '';
        $o .= "BEGIN:VEVENT\r\n".edu_cal_ics_line('UID', 'edu-'.$e['id'].'-'.$e['start'].'@'.$host, true)."DTSTAMP:".$stamp."\r\n"
            .'DTSTART;VALUE=DATE:'.str_replace('-', '', $e['start'])."\r\n".'DTEND;VALUE=DATE:'.date('Ymd', strtotime($e['end'].' +1 day'))."\r\n"
            .edu_cal_ics_line('SUMMARY', $e['name']).edu_cal_ics_line('CATEGORIES', $type)
            .($e['detail'] !== '' || $type !== '' ? edu_cal_ics_line('DESCRIPTION', trim($type.($e['detail'] !== '' ? "\n".$e['detail'] : ''))) : '')
            ."TRANSP:TRANSPARENT\r\nEND:VEVENT\r\n";
    }
    $o .= "END:VCALENDAR\r\n";
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: inline; filename="edu-calendar.ics"');
    header('Cache-Control: no-cache, max-age=0');
    header('X-Robots-Tag: noindex');
    echo $o;
}

/** กล่อง "เชื่อมกับ Google Calendar" ในหน้าจัดการ */
function edu_cal_sync_box(): string
{
    $url = edu_cal_ics_url();
    return '<div style="width:983px;margin:14px auto 0;text-align:left;background:#fff;border:1px solid #c6d5e1;border-radius:4px;padding:10px 14px;font-size:14px">'
        .'<b style="color:#1F618D"><i class="fa fa-calendar"></i> เชื่อมกับ Google Calendar</b>'
        .'<div class="gray_12" style="margin:4px 0 8px">ใครต้องการเห็นปฏิทินนี้ใน Google Calendar ให้กดปุ่ม "เพิ่มใน Google Calendar" หรือคัดลอกลิงก์ แล้วใน Google Calendar (คอมพิวเตอร์) กด + ข้าง "ปฏิทินอื่นๆ / Other calendars" &gt; "จาก URL / From URL" วางลิงก์ แล้วกด "เพิ่มปฏิทิน" '
        .'(ใช้กับปฏิทิน iPhone / Outlook ได้ด้วย) · เพิ่ม แก้ หรือลบในระบบแล้ว Google จะอัปเดตตามเองภายในประมาณ 8–24 ชั่วโมง (Google เป็นผู้กำหนดรอบ)</div>'
        .'<div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap"><input type="text" id="ecIcs" readonly value="'.h($url).'" onclick="this.select()" class="general radius" style="flex:1;min-width:360px;height:26px;font-size:12px"/>'
        .'<a href="javascript:void(0)" onclick="var i=document.getElementById(\'ecIcs\');i.select();(navigator.clipboard?navigator.clipboard.writeText(i.value):Promise.reject()).then(function(){},function(){document.execCommand(\'copy\');});this.textContent=\'คัดลอกแล้ว\';" class="ec-add" style="background:#5D6D7E;font-size:13px;padding:4px 12px">คัดลอกลิงก์</a>'
        .edu_cal_subscribe_btn('เพิ่มใน Google Calendar', 'class="ec-add" style="background:#1A73E8;font-size:13px;padding:4px 12px"').'</div>'
        .'<div class="gray_12" style="margin-top:6px">ลิงก์นี้ใครมีก็ดูปฏิทินได้โดยไม่ต้องเข้าระบบ (เฉพาะกิจกรรม/วันหยุด ไม่มีข้อมูลนักเรียน) · ถ้าต้องการยกเลิกลิงก์เดิม '
        .'<a href="'.h(a_url('edu_cal', '&ics=renew')).'" onclick="return confirm(\'สร้างลิงก์ใหม่? ลิงก์เดิมจะใช้ไม่ได้ และทุกคนที่ติดตามไว้ต้องเพิ่มลิงก์ใหม่อีกครั้ง\')">สร้างลิงก์ใหม่</a></div></div>';
}
