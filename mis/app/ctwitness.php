<?php
/**
 * mis/app/ctwitness.php
 * ครู/บุคลากรลงนามเป็นพยานในหนังสือสัญญา (งานรับผิดชอบหลัก > ลงนามพยานสัญญา)
 * ?module=task&option=ct_witness            รายการสัญญาที่ได้รับเลือกเป็นพยาน
 * ?module=task&option=ct_witness&func=Read  อ่านสัญญาและลงนาม (POST func=Sign)
 * ?module=task&option=ct_witness&func=View  ดูสัญญา (อ่านอย่างเดียว)
 */
defined('MIS') or exit;

/** สัญญาที่ผู้ใช้ปัจจุบันเป็นพยาน + ลำดับพยาน หรือ null */
function ctw_doc(string $id): ?array
{
    $who = 'p:'.(int) (me()['id'] ?? 0);
    $all = ct_wit_docs($who);
    return isset($all[$id]) ? $all[$id] : null;
}

function rows_task_ct_witness()
{
    $who = 'p:'.(int) me()['id'];
    $rows = '';
    $i = 0;
    foreach (ct_wit_docs($who) as $id => $x) {
        $d = $x['doc'];
        foreach ($x['slots'] as $n => $signed) {
            $r = json_decode((string) md_get('ct_wsig', $id, (string) $n), true) ?: [];
            $rows .= zrow([[++$i, ' align="center"'], h('สัญญา'.preg_replace('/^สัญญา/u', '', (string) ($d['title'] ?? ''))), [h((string) ($d['no'] ?? '-')), ' align="center"'],
                [($d['date'] ?? '') !== '' ? th_date((string) $d['date'], ' ') : '-', ' align="center"'], [h('พยานคนที่ '.$n), ' align="center"'],
                [$signed ? '<span style="color:#1E8449">✓ ลงนามแล้ว</span><br><span class="gray_12">'.h(substr((string) ($r['at'] ?? ''), 0, 16)).'</span>' : ($r ? '<span style="color:#C0392B">สัญญาถูกแก้ไขหลังลงนาม — รอลงนามใหม่</span>' : '<span style="color:#B9770E">รอลงนาม</span>'), ' align="center"'],
                [$signed ? btn('ดูสัญญา', '?module=task&option=ct_witness&func=View&id='.rawurlencode($id), 'search')
                    : btn('อ่านและลงนาม', '?module=task&option=ct_witness&func=Read&id='.rawurlencode($id).'&n='.$n, 'edit'), ' align="center"']], $i - 1);
        }
    }
    $msg = ($_GET['msg'] ?? '') === 'signed' ? msg_box('ลงนามเป็นพยานเรียบร้อยแล้ว ลายเซ็นของท่านแสดงในช่องพยานของสัญญา') : '';
    return sub_page('task_ct_witness', $msg.list_table('สัญญาที่ท่านได้รับเลือกเป็นพยาน', ['#', 'สัญญา', 'เลขที่', 'วันที่', 'ลำดับ', 'สถานะ', ''], $rows ?: '<tr><td colspan="7" style="text-align:center;color:#999">ยังไม่มีสัญญาที่ท่านเป็นพยาน</td></tr>'));
}

/** ดูสัญญา (embed=1 สำหรับกรอบอ่านในหน้าลงนาม) */
function act_task_ct_witness_View(): void
{
    $id = (string) ($_GET['id'] ?? '');
    $x = ctw_doc($id);
    if (!$x) {
        exit('ไม่พบสัญญา');
    }
    sb_print_out($id, $x['doc'], isset($_GET['embed'])
        ? '<style>.bar{display:none!important}body{background:#fff!important;padding:0!important}.sheet{box-shadow:none!important;margin:0 auto!important}</style>'
        : '<button onclick="window.print()">🖨 พิมพ์ / บันทึกเป็น PDF</button><a href="?module=task&option=ct_witness">กลับ</a>');
}

function rows_task_ct_witness_Read()
{
    $id = (string) ($_GET['id'] ?? '');
    $n = (int) ($_GET['n'] ?? 0);
    $x = ctw_doc($id);
    if (!$x || !isset($x['slots'][$n])) {
        return sub_page('task_ct_witness', msg_box('ไม่พบสัญญา หรือท่านไม่ได้เป็นพยานของสัญญานี้', false));
    }
    if ($x['slots'][$n]) {
        redirect('?module=task&option=ct_witness');
    }
    $d = $x['doc'];
    $err = ['agree' => 'กรุณาอ่านสัญญาให้จบ แล้วติ๊กยืนยันก่อนลงนาม', 'sig' => 'ลายเซ็นไม่ถูกต้องหรือยังไม่ได้วาด กรุณาลงนามใหม่'][(string) ($_GET['err'] ?? '')] ?? '';
    $saved = person_sign_url((int) me()['id']);
    $sigBox = $saved !== ''
        ? '<label class="sopt"><input type="radio" name="use" value="saved" checked> ลงนามด้วยลายเซ็นที่บันทึกไว้ในระบบ <img src="'.h($saved).'" alt="ลายเซ็น" class="sigprev"></label>'
            .'<label class="sopt"><input type="radio" name="use" value="draw"> วาดลายเซ็นใหม่ (ใช้เฉพาะครั้งนี้)</label><div id="drawbox" style="display:none">'.sig_pad('sig').'</div>'
        : '<input type="hidden" name="use" value="draw"><div class="gray_12" style="margin-bottom:6px">วาดลายเซ็นในกรอบด้านล่าง</div>'.sig_pad('sig');
    $css = '<style>.ctw{width:983px;margin:0 auto;text-align:left;font-size:15px}.ctw iframe{width:100%;height:65vh;border:1px solid #ccc;border-radius:4px;background:#fff}'
        .'.agree{display:block;padding:10px 12px;border:1px solid #ced4da;border-radius:4px;background:#f8f9fa;margin-top:12px;cursor:pointer}.agree input{width:18px;height:18px;vertical-align:-3px;margin-right:6px}'
        .'.sigw{max-width:560px}.sigc{width:100%;height:190px;border:2px dashed #9aa5b1;border-radius:6px;background:#fff;touch-action:none;display:block}.sigbar{display:flex;justify-content:space-between;align-items:center;margin-top:4px}'
        .'.sigbar .btn{border:1px solid #bbb;background:#f4f4f4;border-radius:4px;padding:3px 10px;cursor:pointer}.mut{color:#777}.sopt{display:block;margin:6px 0;cursor:pointer}'
        .'.sigprev{height:56px;vertical-align:middle;margin-left:10px;border:1px solid #ddd;border-radius:4px;background:#fff;padding:2px 6px}.ctw .go{background:#1E8449;color:#fff;border:0;border-radius:4px;padding:8px 18px;font-size:16px;cursor:pointer}</style>';
    $body = '<div class="ctw"><p><b>สัญญา'.h(preg_replace('/^สัญญา/u', '', (string) ($d['title'] ?? ''))).'</b> — ท่านลงนามเป็น <b>พยานคนที่ '.$n.'</b></p>'
        .($err !== '' ? msg_box(h($err), false) : '')
        .'<iframe id="ctv" src="?module=task&option=ct_witness&func=View&embed=1&id='.rawurlencode($id).'"></iframe><div class="gray_12" id="ctvt"><i class="fa fa-arrow-down"></i> กรุณาเลื่อนอ่านสัญญาจนจบก่อน จึงจะยืนยันและลงนามได้</div>'
        .'<form method="post" id="signf" action="?module=task&option=ct_witness&func=Sign&id='.rawurlencode($id).'&n='.$n.'">'
        .'<label class="agree"><input type="checkbox" name="agree" value="1" id="agree" disabled> ข้าพเจ้าได้อ่านสัญญานี้แล้ว และลงลายมือชื่อเป็นพยานในการทำสัญญาฉบับนี้</label>'
        .'<div id="signarea" style="display:none;margin-top:10px">'.$sigBox.'<p style="margin-top:12px"><button class="go" type="submit">ลงนามเป็นพยาน</button></p></div></form></div>'
        .'<script>(function(){var f=document.getElementById("ctv"),ag=document.getElementById("agree"),t=document.getElementById("ctvt");function ok(){ag.disabled=false;t.textContent="✓ อ่านจนจบแล้ว";t.style.color="#1E8449";}'
        .'f.addEventListener("load",function(){try{var w=f.contentWindow,d=w.document.documentElement;function chk(){if(w.innerHeight+w.scrollY>=d.scrollHeight-40)ok();}w.addEventListener("scroll",chk);chk();}catch(e){ok();}});'
        .'ag.addEventListener("change",function(){document.getElementById("signarea").style.display=ag.checked?"":"none";if(ag.checked)window.dispatchEvent(new Event("resize"));});'
        .'document.querySelectorAll("input[name=use]").forEach(function(r){r.addEventListener("change",function(){var b=document.getElementById("drawbox");if(b){b.style.display=r.value==="draw"&&r.checked?"":"none";window.dispatchEvent(new Event("resize"));}});});'
        .'document.getElementById("signf").addEventListener("submit",function(e){var u=document.querySelector("input[name=use]:checked")||document.querySelector("input[name=use]");if(u&&u.value==="draw"){var c=document.getElementById("sigpad");if(!c||!c.exportPng()){e.preventDefault();alert("กรุณาวาดลายเซ็นก่อนกดลงนาม");}}});})();</script>';
    return sub_page('task_ct_witness', $css.$body, 'อ่านสัญญาและลงนามเป็นพยาน');
}

function act_task_ct_witness_Sign(): void
{
    $id = (string) ($_GET['id'] ?? '');
    $n = (int) ($_GET['n'] ?? 0);
    $x = ctw_doc($id);
    $back = '?module=task&option=ct_witness&func=Read&id='.rawurlencode($id).'&n='.$n;
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !$x || !isset($x['slots'][$n]) || $x['slots'][$n]) {
        redirect('?module=task&option=ct_witness');
    }
    if (empty($_POST['agree'])) {
        redirect($back.'&err=agree');
    }
    $file = '';
    $err = '';
    $saved = person_sign_url((int) me()['id']);
    if (($_POST['use'] ?? '') === 'saved' && $saved !== '' && is_file($src = ROOT_PATH.'datas/sign/'.basename((string) parse_url($saved, PHP_URL_PATH)))) {
        [$file, $err] = sig_write((string) file_get_contents($src), pathinfo($src, PATHINFO_EXTENSION) ?: 'png', 'ctsig');
    } else {
        [$file, $err] = sig_store_dataurl((string) ($_POST['sig'] ?? ''), 'ctsig');
    }
    if ($err !== '') {
        redirect($back.'&err=sig');
    }
    ct_wit_put($id, $x['doc'], $n, $file);
    redirect('?module=task&option=ct_witness&msg=signed');
}
