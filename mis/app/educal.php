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

/** หน้าจัดการ (บริหารงานวิชาการ > ตารางสอน > ปฏิทินการศึกษา) */
function adm_edu_cal(bool $post)
{
    $types = array_map(fn($x) => $x[0], EDU_CAL_TYPES);
    $fields = ['date' => f_date('วันที่เริ่ม'), 'date_end' => ['ถึงวันที่ (ถ้าหลายวัน)', 'date', null, false], 'type' => f_sel('ประเภท', $types), 'name' => f_text('ชื่อกิจกรรม / วันหยุด', true), 'detail' => f_area('รายละเอียด')];
    $func = (string) ($_GET['func'] ?? '');
    if ($func !== '' || isset($_GET['del'])) {
        if ($post && $func === 'Save' && trim((string) ($_POST['name'] ?? '')) === '') {
            redirect(a_url('edu_cal', '&func=Edit&id='.rawurlencode((string) ($_GET['id'] ?? ''))));
        }
        return md_page('edu_cal', 'edu_cal', 'ปฏิทินการศึกษา', $fields, [], $post);
    }
    // รายการ: เลือกปี (พ.ศ.) แสดงตามลำดับวันที่ แยกเดือน
    $y = (int) ($_GET['y'] ?? 0) ?: (int) date('Y') + 543;
    $ys = [];
    foreach (md_rows('edu_cal') as $r) {
        $d = json_decode((string) $r['value'], true) ?: [];
        if (($d['date'] ?? '') !== '') {
            $ys[(int) substr((string) $d['date'], 0, 4) + 543] = true;
        }
    }
    $ys[(int) date('Y') + 543] = true;
    $ys[$y] = true;
    krsort($ys);
    $opt = '';
    foreach (array_keys($ys) as $yy) {
        $opt .= '<option value="'.$yy.'"'.($yy === $y ? ' selected' : '').'>'.$yy.'</option>';
    }
    $ce = $y - 543;
    $rows = '';
    $i = 0;
    $lastM = '';
    foreach (edu_cal_events($ce.'-01-01', $ce.'-12-31') as $e) {
        $m = substr($e['start'], 0, 7);
        if ($m !== $lastM) {
            $rows .= group_row('เดือน'.TH_MONTHS[(int) substr($m, 5, 2)].' '.$y, 6);
            $lastM = $m;
        }
        $act = $e['src'] === 'cal'
            ? edit_link(a_url('edu_cal', '&func=Edit&id='.rawurlencode($e['id']))).' '.del_link(a_url('edu_cal', '&del='.rawurlencode($e['id'])))
            : '<a href="'.h(a_url('workdays')).'" class="gray_12" title="แก้ไขที่ปฏิทินวันปฏิบัติงาน">จากปฏิทินวันปฏิบัติงาน</a>';
        $rows .= zrow([[++$i, ' align="center"'], [edu_cal_range($e['start'], $e['end']), ' style="white-space:nowrap"'], [edu_cal_badge($e['type']), ' align="center"'], h($e['name']),
            nl2br(h(mb_substr($e['detail'], 0, 200))), [$act, ' align="center" style="white-space:nowrap"']], $i - 1);
    }
    $top = '<form method="get" action="index.php" style="width:983px;margin:0 auto 8px;text-align:left"><input type="hidden" name="module" value="admin"/><input type="hidden" name="option" value="edu_cal"/>'
        .'ปี พ.ศ. <select name="y" onchange="this.form.submit()" style="height:26px">'.$opt.'</select> <span class="gray_12">นักเรียนดูได้ที่เมนู วิชาการ &gt; ปฏิทินการศึกษา · วันหยุดจาก "ปฏิทินวันปฏิบัติงาน" แสดงให้อัตโนมัติ</span></form>';
    return saved_msg().$top.list_table('ปฏิทินการศึกษา ปี '.$y, ['#', 'วันที่', 'ประเภท', 'กิจกรรม / วันหยุด', 'รายละเอียด', ['', ' style="width:120px"']],
        $rows ?: '<tr><td colspan="6" style="text-align:center;color:#999">ยังไม่มีรายการในปีนี้</td></tr>', $i.' รายการ', btn('เพิ่มกิจกรรม / วันหยุด', a_url('edu_cal', '&func=Edit'), 'add'));
}
