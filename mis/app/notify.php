<?php
/**
 * mis/app/notify.php
 * แจ้งเตือนอัตโนมัติทางอีเมล (Vercel Cron เรียก /mis/cron.php วันละครั้ง เวลาประมาณ 08:00 น.)
 *  1) กิจกรรม / วันสอบ จากปฏิทินการศึกษา ล่วงหน้าตามจำนวนวันที่กำหนด ถึงนักเรียน (และครู ถ้าเลือก)
 *  2) ค้างชำระ: ยอดของผู้สมัคร/ตามสัญญา (bill) และค่าบำรุงการศึกษาของนักเรียน ก่อนครบกำหนด และหลังเลยกำหนด
 * ส่งแบบสำเนาลับ (BCC) ครั้งละหลายคน — ส่งซ้ำไม่ได้ (บันทึกไว้ใน md notify_log)
 *  md: cfg/auto_notify = การตั้งค่า, notify_log r1=คีย์รายการที่ส่งแล้ว value={at, n, err}
 */
defined('MIS') or exit;

const NOTIFY_BCC_BATCH = 80;

function notify_cfg(): array
{
    return (json_decode((string) md_get('cfg', 'auto_notify'), true) ?: []) + [
        'edu_on' => '', 'edu_days' => [1, 3], 'edu_types' => ['exam', 'activity', 'academic'], 'edu_teachers' => '',
        'pay_on' => '', 'pay_before' => 3, 'pay_overdue' => '1', 'fee_due' => '', 'fee_term' => '',
    ];
}

function notify_today(): string
{
    return (new \DateTime('now', new \DateTimeZone('Asia/Bangkok')))->format('Y-m-d');
}

function notify_sent(string $key): ?array
{
    $v = md_get('notify_log', $key);
    return $v === null ? null : (json_decode($v, true) ?: []);
}

function notify_mark(string $key, int $n, string $err, string $what): void
{
    md_set('notify_log', $key, '', '', json_encode(['at' => date('Y-m-d H:i:s'), 'day' => notify_today(), 'n' => $n, 'err' => $err, 'what' => $what], JSON_UNESCAPED_UNICODE));
}

/** ส่งฉบับเดียวกันถึงหลายคน (BCC ครั้งละ NOTIFY_BCC_BATCH) คืน [จำนวนที่ส่งได้, ข้อผิดพลาด] */
function notify_bulk(array $emails, string $subject, string $html): array
{
    $emails = array_values(array_unique(array_filter(array_map(fn($e) => strtolower(trim((string) $e)), $emails), fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))));
    $ok = 0;
    $err = '';
    foreach (array_chunk($emails, NOTIFY_BCC_BATCH) as $chunk) {
        $e = mail_send('', $subject, $html, [], $chunk);
        if ($e === '') {
            $ok += count($chunk);
        } else {
            $err = $e;
        }
    }
    return [$ok, $err];
}

/** กรอบอีเมล */
function notify_mail(string $title, string $body): string
{
    $school = (string) cfg('school_name', 'โรงเรียน');
    return '<div style="font-family:Tahoma,Arial,sans-serif;font-size:15px;color:#222;max-width:600px;margin:0 auto;line-height:1.6">'
        .'<div style="border-bottom:3px solid #1F618D;padding-bottom:8px;margin-bottom:14px"><b style="font-size:18px">'.h($school).'</b><br><span style="color:#555">'.h($title).'</span></div>'
        .$body.'<hr style="border:0;border-top:1px solid #ddd;margin:18px 0"><p style="font-size:12px;color:#888">อีเมลนี้ส่งอัตโนมัติจากระบบสารสนเทศโรงเรียน กรุณาอย่าตอบกลับ</p></div>';
}

/* ---------------------------------------------------------------- 1) กิจกรรม / วันสอบ */

/** อีเมลนักเรียน (กำลังศึกษา) และครู (ถ้าเลือก) */
function notify_edu_recipients(bool $teachers): array
{
    $info = stinfo_all();
    $o = [];
    foreach (q('SELECT S.`id` FROM {student} S JOIN {user} U ON U.`id`=S.`id` WHERE U.`active`=1') as $s) {
        $o[] = (string) ($info[(int) $s['id']]['email'] ?? '');
    }
    if ($teachers) {
        foreach (q('SELECT U.`username` FROM {user} U LEFT JOIN {student} S ON S.`id`=U.`id` WHERE U.`active`=1 AND S.`id` IS NULL') as $u) {
            $o[] = (string) $u['username'];
        }
    }
    return $o;
}

/** รายการที่ถึงกำหนดแจ้งวันนี้ [[event, วันล่วงหน้า, คีย์], ...] */
function notify_edu_due(array $c, string $today): array
{
    $days = array_values(array_filter(array_map('intval', (array) $c['edu_days']), fn($d) => $d >= 0 && $d <= 30));
    if (!$days) {
        return [];
    }
    $out = [];
    foreach (edu_cal_events($today, date('Y-m-d', strtotime($today.' +'.max($days).' days'))) as $e) {
        if (!in_array($e['type'], (array) $c['edu_types'], true)) {
            continue;
        }
        $d = (int) round((strtotime($e['start']) - strtotime($today)) / 86400);
        if (in_array($d, $days, true)) {
            $out[] = [$e, $d, 'edu|'.$e['id'].'|'.$e['start'].'|'.$d];
        }
    }
    return $out;
}

function notify_edu_run(bool $force = false): string
{
    $c = notify_cfg();
    if ($c['edu_on'] === '' && !$force) {
        return 'ปิดการแจ้งเตือนกิจกรรมอยู่';
    }
    $today = notify_today();
    $due = array_values(array_filter(notify_edu_due($c, $today), fn($x) => notify_sent($x[2]) === null));
    if (!$due) {
        return 'วันนี้ไม่มีกิจกรรมที่ต้องแจ้งเตือน (หรือแจ้งไปแล้ว)';
    }
    usort($due, fn($a, $b) => [$a[1], $a[0]['start']] <=> [$b[1], $b[0]['start']]);
    $rows = '';
    foreach ($due as [$e, $d]) {
        $col = EDU_CAL_TYPES[$e['type']][1] ?? '#5D6D7E';
        $rows .= '<tr><td style="border:1px solid #ddd;padding:8px;white-space:nowrap;vertical-align:top"><b>'.($d === 0 ? 'วันนี้' : ($d === 1 ? 'พรุ่งนี้' : 'อีก '.$d.' วัน')).'</b><br><span style="font-size:13px;color:#555">'.edu_cal_range($e['start'], $e['end']).'</span></td>'
            .'<td style="border:1px solid #ddd;padding:8px;vertical-align:top"><span style="background:'.$col.';color:#fff;border-radius:3px;padding:0 6px;font-size:12px">'.h(EDU_CAL_TYPES[$e['type']][0] ?? '').'</span> <b>'.h($e['name']).'</b>'
            .($e['detail'] !== '' ? '<div style="font-size:14px;color:#444;margin-top:4px">'.nl2br(h($e['detail'])).'</div>' : '').'</td></tr>';
    }
    $first = $due[0][0];
    $subject = 'แจ้งเตือน: '.$first['name'].(count($due) > 1 ? ' และอีก '.(count($due) - 1).' รายการ' : '').' — '.cfg('school_name', '');
    $html = notify_mail('แจ้งเตือนกิจกรรมและวันสำคัญที่ใกล้จะถึง', '<p>เรียน นักเรียนและผู้ปกครอง</p><p>กิจกรรม / วันสำคัญที่ใกล้จะถึงตามปฏิทินการศึกษา มีดังนี้</p>'
        .'<table cellspacing="0" style="border-collapse:collapse;width:100%">'.$rows.'</table>'
        .'<p style="margin-top:14px"><a href="'.h(edu_cal_base_url().'/student/?p=calendar').'" style="color:#1A73E8">ดูปฏิทินการศึกษาทั้งหมด</a></p>');
    [$n, $err] = notify_bulk(notify_edu_recipients($c['edu_teachers'] !== ''), $subject, $html);
    if ($n > 0) {
        foreach ($due as [$e, $d, $key]) {
            notify_mark($key, $n, $err, $e['name'].' ('.($d === 1 ? 'พรุ่งนี้' : 'อีก '.$d.' วัน').')');
        }
    }
    return $n > 0 ? 'ส่งแจ้งเตือน '.count($due).' รายการ ถึง '.$n.' คน'.($err !== '' ? ' (บางส่วนไม่สำเร็จ: '.$err.')' : '') : ($err !== '' ? $err : 'ไม่มีอีเมลผู้รับ (นักเรียนยังไม่ได้กรอกอีเมล)');
}

/* ---------------------------------------------------------------- 2) ค้างชำระ */

/** ขั้นการแจ้ง: 'pre' = ก่อนครบกำหนด N วัน, 'over' = เลยกำหนด 1 วัน, '' = ไม่ต้องแจ้งวันนี้ */
function notify_pay_stage(string $due, array $c, string $today): string
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $due)) {
        return '';
    }
    $left = (int) round((strtotime($due) - strtotime($today)) / 86400);
    if ($left === max(0, (int) $c['pay_before'])) {
        return 'pre';
    }
    return $c['pay_overdue'] !== '' && $left === -1 ? 'over' : '';
}

function notify_pay_run(bool $force = false): string
{
    $c = notify_cfg();
    if ($c['pay_on'] === '' && !$force) {
        return 'ปิดการแจ้งเตือนค้างชำระอยู่';
    }
    $today = notify_today();
    $school = (string) cfg('school_name', '');
    $log = [];
    // ก) ผู้สมัคร / ตามสัญญา: รายคน + แจ้งในหน้าผู้สมัคร
    foreach (bill_all() as $id => $b) {
        if (($b['status'] ?? '') !== 'unpaid' || ($st = notify_pay_stage((string) ($b['due'] ?? ''), $c, $today)) === '') {
            continue;
        }
        $key = 'bill|'.$id.'|'.$st;
        if (notify_sent($key) !== null) {
            continue;
        }
        $cu = cust_get((string) $b['cid']) ?? [];
        $due = th_date((string) $b['due'], ' ');
        $title = $st === 'pre' ? 'ใกล้ครบกำหนดชำระ: '.$b['title'] : 'เลยกำหนดชำระแล้ว: '.$b['title'];
        $msg = 'ยอดชำระ '.money($b['amount']).' บาท '.($st === 'pre' ? 'ครบกำหนดชำระ '.$due : 'ครบกำหนดเมื่อ '.$due.' ยังไม่ได้รับการชำระ');
        md_set('cust_note', (string) $b['cid'], new_id(), '', json_encode(['at' => date('Y-m-d H:i:s'), 'title' => $title, 'msg' => $msg, 'bill' => $id, 'doc' => (string) ($b['invoice'] ?? ''), 'read' => ''], JSON_UNESCAPED_UNICODE));
        $e = '';
        if (trim((string) ($cu['email'] ?? '')) !== '') {
            $e = mail_send((string) $cu['email'], $title.' — '.$school, notify_mail($title, '<p>เรียน '.h(cust_label($cu)).'</p><p>'.h($msg).'</p>'
                .'<p style="margin:18px 0"><a href="'.h(cust_portal_url()).'" style="background:#1E8449;color:#fff;padding:10px 18px;border-radius:5px;text-decoration:none;display:inline-block">เข้าสู่ระบบเพื่อชำระเงิน</a></p>'
                .'<p style="font-size:13px;color:#555">หากชำระแล้ว ขออภัยหากอีเมลนี้ส่งถึงท่าน — ฝ่ายการเงินจะตรวจสอบสลิปและออกใบเสร็จให้</p>'));
        }
        notify_mark($key, $e === '' && trim((string) ($cu['email'] ?? '')) !== '' ? 1 : 0, $e, cust_label($cu).': '.$b['title']);
        $log[] = cust_label($cu).($e !== '' ? ' ('.$e.')' : '');
    }
    // ข) ค่าบำรุงการศึกษาภาคเรียนปัจจุบัน: ตามระดับชั้น (ยอดเท่ากันทั้งชั้น) ส่งแบบสำเนาลับ
    $stuMsg = '';
    if ($c['fee_term'] === yt() && ($st = notify_pay_stage((string) $c['fee_due'], $c, $today)) !== '') {
        $key = 'fee|'.yt().'|'.$c['fee_due'].'|'.$st;
        if (notify_sent($key) === null) {
            $paid = payments();
            $pending = [];
            foreach (md_rows('slip') as $r) {
                $sv = json_decode((string) $r['value'], true) ?: [];
                if (($sv['status'] ?? '') === 'pending' && str_starts_with((string) $r['r2'], 's')) {
                    $pending[(int) substr((string) $r['r2'], 1)] = true;
                }
            }
            $info = stinfo_all();
            $byClass = [];
            foreach (students_q() as $s) {
                $sid = (int) $s['id'];
                if (isset($paid[$sid]) || isset($pending[$sid]) || fee_due((int) $s['class']) <= 0) {
                    continue;
                }
                $byClass[(int) $s['class']][] = (string) ($info[$sid]['email'] ?? '');
            }
            $n = 0;
            $err = '';
            $due = th_date((string) $c['fee_due'], ' ');
            foreach ($byClass as $cls => $emails) {
                $amt = money(fee_due($cls));
                $title = ($st === 'pre' ? 'ใกล้ครบกำหนดชำระค่าบำรุงการศึกษา' : 'เลยกำหนดชำระค่าบำรุงการศึกษา').' ภาคเรียนที่ '.str_replace('/', '/', yt());
                $items = '';
                foreach (fee_items($cls) as $it) {
                    $items .= '<tr><td style="border:1px solid #ddd;padding:6px">'.h((string) ($it['name'] ?? '')).'</td><td align="right" style="border:1px solid #ddd;padding:6px">'.money($it['amount'] ?? 0).'</td></tr>';
                }
                [$k, $e] = notify_bulk($emails, $title.' — '.$school, notify_mail($title, '<p>เรียน ผู้ปกครองนักเรียนชั้น'.h(cat('class', $cls)).'</p>'
                    .'<p>'.($st === 'pre' ? 'ค่าบำรุงการศึกษาภาคเรียนนี้ครบกำหนดชำระ<b> '.h($due).'</b>' : 'ค่าบำรุงการศึกษาภาคเรียนนี้ครบกำหนดชำระเมื่อ<b> '.h($due).'</b> ระบบยังไม่พบการชำระของนักเรียน').'</p>'
                    .'<table cellspacing="0" style="border-collapse:collapse;width:100%">'.$items.'<tr><td align="right" style="border:1px solid #ddd;padding:6px"><b>รวม</b></td><td align="right" style="border:1px solid #ddd;padding:6px"><b>'.$amt.'</b></td></tr></table>'
                    .'<p style="margin:18px 0"><a href="'.h(edu_cal_base_url().'/student/').'" style="background:#1E8449;color:#fff;padding:10px 18px;border-radius:5px;text-decoration:none;display:inline-block">ชำระผ่านระบบนักเรียน (QR พร้อมเพย์)</a></p>'
                    .'<p style="font-size:13px;color:#555">หากชำระแล้ว ขออภัยหากอีเมลนี้ส่งถึงท่าน กรุณาเก็บหลักฐานการชำระไว้ หรือติดต่อฝ่ายการเงินของโรงเรียน</p>'));
                $n += $k;
                $err = $e !== '' ? $e : $err;
            }
            notify_mark($key, $n, $err, 'ค่าบำรุงการศึกษา '.yt().($st === 'pre' ? ' (ก่อนครบกำหนด)' : ' (เลยกำหนด)'));
            $stuMsg = 'ค่าบำรุงการศึกษา: ส่งถึง '.$n.' คน'.($err !== '' ? ' (บางส่วนไม่สำเร็จ: '.$err.')' : '');
        }
    }
    $out = array_filter([$log ? 'ยอดผู้สมัคร/ตามสัญญา: แจ้ง '.count($log).' รายการ — '.implode(', ', $log) : '', $stuMsg]);
    return $out ? implode(' · ', $out) : 'วันนี้ไม่มีรายการค้างชำระที่ต้องแจ้งเตือน (หรือแจ้งไปแล้ว)';
}

/** งานประจำวัน (cron): ทำครั้งเดียวต่อวัน */
function notify_daily(): array
{
    $today = notify_today();
    if (md_get('notify_run', $today) !== null) {
        return ['วันนี้ทำงานไปแล้ว'];
    }
    md_set('notify_run', $today, '', '', date('Y-m-d H:i:s'));
    $r = [];
    foreach (['notify_edu_run', 'notify_pay_run'] as $f) {
        try {
            $r[] = $f().'';
        } catch (\Throwable $e) {
            $r[] = $f.': '.$e->getMessage();
        }
    }
    return $r;
}

/** ประวัติการส่ง (ล่าสุด) ของคีย์ที่ขึ้นต้นด้วย $prefix */
function notify_history(array $prefixes, int $limit = 20): string
{
    $rows = [];
    foreach (q('SELECT `r1`, `value` FROM {mis_data} WHERE `kind`=\'notify_log\' ORDER BY `updated_at` DESC LIMIT 300') as $r) {
        foreach ($prefixes as $p) {
            if (str_starts_with((string) $r['r1'], $p)) {
                $rows[] = json_decode((string) $r['value'], true) ?: [];
                break;
            }
        }
        if (count($rows) >= $limit) {
            break;
        }
    }
    $html = '';
    foreach ($rows as $i => $d) {
        $html .= zrow([h(date('d/m/', strtotime((string) ($d['at'] ?? 'now'))).((int) date('Y', strtotime((string) ($d['at'] ?? 'now'))) + 543).' '.date('H:i', strtotime((string) ($d['at'] ?? 'now')))), h((string) ($d['what'] ?? '')),
            [(string) (int) ($d['n'] ?? 0), ' align="center"'], ($d['err'] ?? '') !== '' ? '<span style="color:#C0392B">'.h((string) $d['err']).'</span>' : '<span style="color:#1E8449">สำเร็จ</span>'], $i);
    }
    return list_table('ประวัติการแจ้งเตือนล่าสุด', ['เวลา', 'รายการ', ['ผู้รับ (คน)', ' style="text-align:center"'], 'ผล'], $html ?: '<tr><td colspan="4" style="text-align:center;color:#999">ยังไม่มีการแจ้งเตือน</td></tr>');
}

function notify_mail_hint(): string
{
    return mail_cfg()['host'] === '' ? msg_box('ยังไม่ได้ตั้งค่าอีเมลผู้ส่ง (SMTP) — ตั้งค่าที่ รับชำระเงิน › ตั้งค่าอีเมลส่งเอกสาร / แจ้งเตือน ก่อน ระบบจึงจะส่งอีเมลได้', false) : '';
}

/* ---------------------------------------------------------------- หน้าตั้งค่า */

function notify_save(array $patch): void
{
    md_set('cfg', 'auto_notify', '', '', json_encode(array_merge(notify_cfg(), $patch), JSON_UNESCAPED_UNICODE));
}

/** บริหารงานวิชาการ › แจ้งเตือนกิจกรรม / วันสอบล่วงหน้า */
function adm_notify_edu(bool $post)
{
    $msg = '';
    if ($post) {
        $types = array_values(array_intersect(array_keys(EDU_CAL_TYPES), (array) ($_POST['types'] ?? [])));
        $days = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['days'] ?? [])), fn($d) => $d >= 1 && $d <= 14)));
        sort($days);
        notify_save(['edu_on' => !empty($_POST['on']) ? '1' : '', 'edu_days' => $days, 'edu_types' => $types, 'edu_teachers' => !empty($_POST['teachers']) ? '1' : '']);
        $msg = msg_box('บันทึกการตั้งค่าแล้ว');
        if (!empty($_POST['run_now'])) {
            $msg .= msg_box(h(notify_edu_run(true)));
        }
    }
    $c = notify_cfg();
    $chk = fn($n, $v, $on, $l) => '<label style="margin-right:14px;white-space:nowrap;cursor:pointer"><input type="checkbox" name="'.$n.'" value="'.h((string) $v).'"'.($on ? ' checked' : '').' style="width:auto;height:auto;vertical-align:-2px"/> '.$l.'</label>';
    $dayChk = '';
    foreach ([1 => 'ล่วงหน้า 1 วัน (พรุ่งนี้)', 2 => '2 วัน', 3 => '3 วัน', 7 => '7 วัน'] as $d => $l) {
        $dayChk .= $chk('days[]', $d, in_array($d, array_map('intval', (array) $c['edu_days']), true), $l);
    }
    $typeChk = '';
    foreach (EDU_CAL_TYPES as $k => [$l]) {
        $typeChk .= $chk('types[]', $k, in_array($k, (array) $c['edu_types'], true), h($l));
    }
    $info = stinfo_all();
    $nStu = 0;
    $nMail = 0;
    foreach (q('SELECT S.`id` FROM {student} S JOIN {user} U ON U.`id`=S.`id` WHERE U.`active`=1') as $s) {
        $nStu++;
        $nMail += filter_var($info[(int) $s['id']]['email'] ?? '', FILTER_VALIDATE_EMAIL) ? 1 : 0;
    }
    $today = notify_today();
    $up = '';
    foreach (notify_edu_due(array_merge($c, ['edu_days' => range(1, 14)]), $today) as [$e, $d]) {
        if ($d >= 1 && $d <= 14) {
            $up .= '<li>'.h(edu_cal_range($e['start'], $e['end'])).' — '.h($e['name']).' <span class="gray_12">(อีก '.$d.' วัน)</span></li>';
        }
    }
    $rows = [
        ['เปิดใช้งาน', $chk('on', 1, $c['edu_on'] !== '', 'ส่งอีเมลแจ้งเตือนอัตโนมัติทุกวัน (ประมาณ 08:00 น.)'), false],
        ['แจ้งล่วงหน้า', $dayChk.'<div class="gray_12" style="font-size:11px">เลือกได้หลายช่วง เช่น 3 วัน และ 1 วัน = แจ้ง 2 ครั้งต่อกิจกรรม</div>', false],
        ['ประเภทที่แจ้ง', $typeChk, false],
        ['ผู้รับ', 'นักเรียนที่มีอีเมลในทะเบียน <b>'.$nMail.'</b> จาก '.$nStu.' คน &nbsp; '.$chk('teachers', 1, $c['edu_teachers'] !== '', 'ส่งถึงครู/บุคลากรด้วย')
            .'<div class="gray_12" style="font-size:11px">ส่งแบบสำเนาลับ (BCC) ครั้งละ '.NOTIFY_BCC_BATCH.' คน ผู้รับไม่เห็นอีเมลกันและกัน · Gmail ส่วนตัวส่งได้ประมาณ 500 คน/วัน, Google Workspace ประมาณ 2,000 คน/วัน</div>', false],
        ['ทดสอบ', $chk('run_now', 1, false, 'บันทึกแล้วส่งรายการที่ถึงกำหนดของวันนี้ทันที (ไม่ส่งซ้ำรายการที่ส่งไปแล้ว)'), false],
    ];
    $form = admin_form('แจ้งเตือนกิจกรรม / วันสอบล่วงหน้า (อีเมล)', a_url('notify_edu'), $rows, a_url('edu_cal'));
    $upBox = '<div style="width:983px;box-sizing:border-box;margin:10px auto;text-align:left;background:#fff;border:1px solid #c6d5e1;border-radius:4px;padding:10px 14px;font-size:14px"><b>รายการใน 14 วันข้างหน้า (ตามประเภทที่เลือก)</b>'
        .($up !== '' ? '<ul style="margin:6px 0 0 18px;padding:0">'.$up.'</ul>' : '<div class="gray_12">ไม่มีรายการ</div>').'</div>';
    return notify_mail_hint().$msg.$form.$upBox.notify_history(['edu|']);
}

/** รับชำระเงิน › แจ้งเตือนค้างชำระอัตโนมัติ */
function adm_notify_pay(bool $post)
{
    $msg = '';
    if ($post) {
        $due = be_date_to_iso(trim((string) ($_POST['fee_due'] ?? '')), '');
        notify_save(['pay_on' => !empty($_POST['on']) ? '1' : '', 'pay_before' => max(0, min(30, (int) ($_POST['before'] ?? 3))), 'pay_overdue' => !empty($_POST['overdue']) ? '1' : '',
            'fee_due' => $due, 'fee_term' => $due !== '' ? yt() : '']);
        $msg = msg_box('บันทึกการตั้งค่าแล้ว');
        if (!empty($_POST['run_now'])) {
            $msg .= msg_box(h(notify_pay_run(true)));
        }
    }
    $c = notify_cfg();
    $chk = fn($n, $on, $l) => '<label style="white-space:nowrap;cursor:pointer"><input type="checkbox" name="'.$n.'" value="1"'.($on ? ' checked' : '').' style="width:auto;height:auto;vertical-align:-2px"/> '.$l.'</label>';
    $feeDue = $c['fee_term'] === yt() ? (string) $c['fee_due'] : '';
    $rows = [
        ['เปิดใช้งาน', $chk('on', $c['pay_on'] !== '', 'ส่งอีเมลแจ้งเตือนค้างชำระอัตโนมัติ (ตรวจทุกวัน ประมาณ 08:00 น.)'), false],
        ['แจ้งก่อนครบกำหนด', inp('before', (string) $c['pay_before'], 60).' วัน', false],
        ['แจ้งเมื่อเลยกำหนด', $chk('overdue', $c['pay_overdue'] !== '', 'แจ้งอีกครั้งในวันถัดจากวันครบกำหนด ถ้ายังไม่ชำระ'), false],
        ['ครบกำหนดชำระค่าบำรุงการศึกษา ภาคเรียน '.h(yt()), inp('fee_due', $feeDue !== '' ? iso_to_be($feeDue) : '', 120, 'text', 'placeholder="วว/ดด/ปปปป"')
            .'<div class="gray_12" style="font-size:11px">ใช้แจ้งนักเรียนที่ยังไม่ชำระ (ไม่รวมคนที่ส่งสลิปรอตรวจสอบ) ส่งถึงอีเมลในทะเบียนนักเรียน · เว้นว่าง = ไม่แจ้งค่าบำรุงการศึกษา · ต้องกำหนดใหม่ทุกภาคเรียน</div>', false],
        ['ทดสอบ', $chk('run_now', false, 'บันทึกแล้วตรวจและส่งรายการที่ถึงกำหนดของวันนี้ทันที (ไม่ส่งซ้ำ)'), false],
    ];
    $note = '<div style="width:983px;margin:0 auto 8px;text-align:left" class="gray_12">ยอดผู้สมัคร / ตามสัญญา: แจ้งตาม "กำหนดชำระ" ของแต่ละรายการ ทั้งทางอีเมลและในหน้าผู้สมัคร · ค่าบำรุงการศึกษา: แจ้งตามวันครบกำหนดด้านล่าง</div>';
    return notify_mail_hint().$msg.$note.admin_form('แจ้งเตือนค้างชำระอัตโนมัติ (อีเมล)', a_url('notify_pay'), $rows, a_url('bill')).notify_history(['bill|', 'fee|']);
}
