<?php
/**
 * student/customer.php
 * ผู้สมัคร / ผู้ซื้อบริการ ในหน้าระบบนักเรียน
 *  - ?p=signup  สมัครใช้บริการ (รอแอดมินอนุมัติที่โมดูลรับชำระเงิน > ผู้สมัคร / ผู้ซื้อบริการ)
 *  - เข้าระบบหน้าเดียวกับนักเรียน ด้วยอีเมลหรือเบอร์โทร + รหัสผ่าน
 *  - หลังเข้าระบบเห็นเฉพาะ: ภาพรวม / ยอดที่ต้องชำระ (QR + แนบสลิป) / สัญญา / ใบเสร็จ / ข้อมูลผู้สมัคร (ไม่มีหน้าวิชาการ)
 * ข้อมูลและตัวช่วยหลักอยู่ที่ mis/app/payment.php
 */
defined('MIS') or exit;

const CU_MENU = ['home' => ['fa-home', 'ภาพรวม'], 'bills' => ['fa-money', 'ยอดที่ต้องชำระ'], 'contracts' => ['fa-file-text-o', 'สัญญา'], 'receipts' => ['fa-list-alt', 'ใบเสร็จรับเงิน'], 'profile' => ['fa-user', 'ข้อมูลผู้สมัคร']];

function cu_doc(string $cur, string $title, string $body): void
{
    mis_headers();
    if (isset($_GET['frag'])) {
        // โหลดเนื้อหาในหน้าเดิม (เหมือนหน้านักเรียน)
        header('X-Page-Title: '.rawurlencode($title.' | '.st_school()));
        echo $body;
        return;
    }
    $nav = '';
    foreach (CU_MENU as $k => [$ic, $l]) {
        $nav .= '<li><a href="?p='.$k.'" data-full="1"'.($k === $cur ? ' style="color:#fff"' : '').'><i class="fa '.$ic.'"></i> '.h($l).'</a></li>';
    }
    $nav .= '<li><a href="?p=logout" data-full="1"><i class="fa fa-power-off"></i> Logout</a></li>';
    $css = '<style>.nav{background:#343a40}.nav .brand{color:#fff}.nav li>a{color:rgba(255,255,255,.6)!important}.nav li>a:hover{color:#fff!important}'
        .'.st-badge{display:inline-block;padding:1px 9px;border-radius:10px;font-size:13px;color:#fff}.sum3{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:16px}'
        .'.sum3 div{background:#fff;border-radius:6px;padding:14px;text-align:center}.sum3 b{display:block;font-size:26px}@media(max-width:700px){.sum3{grid-template-columns:1fr}}</style>';
    echo st_doc($title.' | '.st_school(), $css.'<nav class="nav dark"><div class="nin"><a class="brand" href="./">DRW-MIS</a><button type="button" class="tog" aria-label="เมนู"><i class="fa fa-bars"></i></button><ul>'.$nav.'</ul></div></nav>'
        .'<header class="hero"><h1>Payment &amp; Contract</h1><hr></header><main class="wrap"><div class="box">'.$body.'</div></main>');
}

function cu_badge(string $s, array $map): string
{
    $col = ['unpaid' => '#B9770E', 'pending' => '#1F618D', 'paid' => '#1E8449', 'approved' => '#1E8449', 'cancel' => '#7F8C8D', 'rejected' => '#C0392B'][$s] ?? '#555';
    return '<span class="st-badge" style="background:'.$col.'">'.h($map[$s] ?? $s).'</span>';
}

/** สัญญาของผู้สมัคร (หนังสือสัญญาในงานสารบรรณที่เลือกผู้สมัครนี้เป็นคู่สัญญา) */
function cu_contracts(string $cid): array
{
    $o = [];
    foreach (md_rows('sb_doc') as $r) {
        $d = json_decode((string) $r['value'], true) ?: [];
        if (($d['type'] ?? '') === 'contract' && (string) ($d['ct_cust'] ?? '') === $cid) {
            $o[(string) $r['r1']] = $d;
        }
    }
    return $o;
}

/** แผ่นวาดลายเซ็น (เมาส์/นิ้ว/ปากกา) — ส่งเป็น PNG (ตัดขอบว่าง) ในช่อง hidden $field ตอนกดส่งฟอร์ม */
function cu_sig_pad(string $field, string $id = 'sigpad'): string
{
    return sig_pad($field, $id);
}

/** หน้าอ่านและลงนามสัญญา */
function cu_sign_page(array $C, string $docId, array $doc): void
{
    $cid = (string) $C['id'];
    [$st, $rec] = ct_sign_state($docId, $doc);
    $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
    $err = '';
    if ($post) {
        $act = (string) ($_POST['act'] ?? '');
        $note = mb_substr(trim(str_replace("\r", '', (string) ($_POST['note'] ?? ''))), 0, 1000);
        $base = ['at' => date('Y-m-d H:i:s'), 'ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''), 'ua' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 160), 'hash' => ct_hash($doc), 'cust' => $cid];
        $log = (array) ($rec['log'] ?? []);
        if ($st === 'signed') {
            $err = 'สัญญาฉบับนี้ลงนามแล้ว';
        } elseif ($act === 'sign') {
            if (empty($_POST['agree'])) {
                $err = 'กรุณาอ่านสัญญาให้ครบ แล้วติ๊กยินยอมตามเงื่อนไขก่อนลงนาม';
            } else {
                $file = '';
                if (($_POST['use'] ?? '') === 'saved' && ($C['sig'] ?? '') !== '' && ($src = ROOT_PATH.'datas/private/csig/'.$C['sig']) && is_file($src)) {
                    [$file, $err] = sig_write((string) file_get_contents($src), pathinfo((string) $C['sig'], PATHINFO_EXTENSION) ?: 'png', 'ctsig');
                } else {
                    [$file, $err] = sig_store_dataurl((string) ($_POST['sig'] ?? ''), 'ctsig');
                }
                if ($err === '') {
                    $log[] = [$base['at'], 'signed', ''];
                    ct_sign_put($docId, $base + ['status' => 'signed', 'file' => $file, 'note' => '', 'log' => array_slice($log, -30)]);
                    redirect('?p=sign&id='.rawurlencode($docId).'&msg=signed');
                }
            }
        } elseif ($act === 'edit' || $act === 'cancel') {
            if ($note === '') {
                $err = $act === 'edit' ? 'กรุณาระบุส่วนที่ต้องการให้แก้ไข' : 'กรุณาระบุเหตุผลที่ขอยกเลิกสัญญา';
            } else {
                $log[] = [$base['at'], $act, $note];
                ct_sign_put($docId, $base + ['status' => $act, 'file' => '', 'note' => $note, 'log' => array_slice($log, -30)]);
                redirect('?p=sign&id='.rawurlencode($docId).'&msg='.$act);
            }
        }
    }
    [$st, $rec] = ct_sign_state($docId, $doc);
    $msg = ['signed' => ['ok', 'ลงนามสัญญาเรียบร้อยแล้ว ลายเซ็นของท่านแสดงในสัญญาทั้งฝั่งโรงเรียนและฝั่งของท่าน'], 'edit' => ['in', 'ส่งคำขอแก้ไขสัญญาแล้ว โรงเรียนจะแก้ไขและแจ้งให้ลงนามอีกครั้ง'],
        'cancel' => ['in', 'ส่งคำขอยกเลิกสัญญาแล้ว โรงเรียนจะติดต่อกลับ']][(string) ($_GET['msg'] ?? '')] ?? null;
    $flash = ($msg ? '<div class="msg '.$msg[0].'"><i class="fa fa-check-circle"></i> '.h($msg[1]).'</div>' : '').($err !== '' ? '<div class="msg no">'.h($err).'</div>' : '');
    $title = 'สัญญา'.preg_replace('/^สัญญา/u', '', (string) ($doc['title'] ?? ''));
    $viewer = '<iframe id="ctv" src="?p=contract&id='.rawurlencode($docId).'&embed=1" title="'.h($title).'" style="width:100%;height:70vh;border:1px solid #ccc;border-radius:4px;background:#fff"></iframe>'
        .'<div class="mut" id="ctvt" style="font-size:13px;margin-top:4px"><i class="fa fa-arrow-down"></i> กรุณาเลื่อนอ่านสัญญาจนจบก่อน จึงจะยินยอมและลงนามได้</div>';
    $state = '<div class="msg '.($st === 'signed' ? 'ok' : (in_array($st, ['edit', 'cancel'], true) ? 'wa' : 'in')).'"><b>สถานะ:</b> '.h(CT_SIGN_STATE[$st] ?? $st)
        .($st === 'signed' ? ' เมื่อ '.h(th_date(substr((string) $rec['at'], 0, 10), ' ')).' เวลา '.h(substr((string) $rec['at'], 11, 5)).' น.' : '')
        .(in_array($st, ['edit', 'cancel'], true) ? '<br><span style="font-size:14px">ข้อความที่ส่ง: “'.h((string) $rec['note']).'” — ระหว่างรอโรงเรียนดำเนินการ ท่านยังลงนามได้หากเปลี่ยนใจ</span>' : '')
        .($st === 'stale' ? '<br><span style="font-size:14px">โรงเรียนแก้ไขสัญญาหลังจากท่านลงนาม กรุณาอ่านฉบับปัจจุบันและลงนามอีกครั้ง</span>' : '')
        .($st === 'revised' ? '<br><span style="font-size:14px">โรงเรียนแก้ไขสัญญาตามคำขอแล้ว กรุณาอ่านฉบับปัจจุบันและลงนาม</span>' : '').'</div>';
    if ($st === 'signed') {
        cu_doc('contracts', $title, $flash.$state.st_card($title, 'fa-file-text-o', $viewer.'<p style="margin-top:10px"><a class="btn info" href="?p=contract&id='.rawurlencode($docId).'" target="_blank"><i class="fa fa-print"></i> ดู / พิมพ์สัญญา</a> <a class="btn lt" href="?p=contracts" data-full="1">กลับ</a></p>')
            .'<script>document.getElementById("ctvt").style.display="none";</script>');
        return;
    }
    $saved = ($C['sig'] ?? '') !== '' ? sig_data_uri('csig', (string) $C['sig']) : '';
    $sigBox = $saved !== ''
        ? '<label class="sopt"><input type="radio" name="use" value="saved" checked> ลงนามด้วยลายเซ็นที่บันทึกไว้ <img src="'.h($saved).'" alt="ลายเซ็นของท่าน" class="sigprev"></label>'
            .'<label class="sopt"><input type="radio" name="use" value="draw"> วาดลายเซ็นใหม่ (ใช้เฉพาะครั้งนี้)</label><div id="drawbox" style="display:none">'.cu_sig_pad('sig').'</div>'
        : '<input type="hidden" name="use" value="draw"><div class="mut" style="font-size:14px;margin-bottom:6px">ท่านยังไม่มีลายเซ็นในระบบ — วาดลายเซ็นด้านล่าง (ใช้เฉพาะการลงนามครั้งนี้) หรือ <a href="?p=profile" data-full="1">เพิ่มลายเซ็นประจำตัวที่หน้าข้อมูลผู้สมัคร</a> เพื่อใช้ครั้งต่อไป</div>'.cu_sig_pad('sig');
    $form = '<form method="post" action="?p=sign&id='.rawurlencode($docId).'" id="signf"><input type="hidden" name="act" value="sign">'
        .'<label class="agree"><input type="checkbox" name="agree" value="1" id="agree" disabled> ข้าพเจ้าได้อ่านและเข้าใจข้อความในสัญญานี้โดยละเอียดครบถ้วนแล้ว และยินยอมตามเงื่อนไขทุกประการ</label>'
        .'<div id="signarea" style="display:none;margin-top:10px">'.$sigBox.'<p style="margin-top:12px"><button class="btn ok" type="submit"><i class="fa fa-pencil"></i> ลงนามยอมรับสัญญา</button></p></div></form>';
    $other = '<form method="post" action="?p=sign&id='.rawurlencode($docId).'"><div class="g2"><div><label class="l">ไม่ยินยอม / ต้องการให้แก้ไข</label><textarea class="in" name="note" placeholder="ระบุข้อ/ส่วนที่ต้องการให้แก้ไข และข้อความที่ต้องการ"></textarea></div>'
        .'<div><label class="l">&nbsp;</label><button class="btn warn" type="submit" name="act" value="edit"><i class="fa fa-edit"></i> ส่งคำขอแก้ไขสัญญา</button> '
        .'<button class="btn bad" type="submit" name="act" value="cancel" onclick="return confirm(\'ขอยกเลิกสัญญาฉบับนี้? (ใช้ข้อความด้านซ้ายเป็นเหตุผล)\')"><i class="fa fa-times"></i> ขอยกเลิกสัญญา</button></div></div></form>';
    $css = '<style>.agree{display:block;padding:10px 12px;border:1px solid #ced4da;border-radius:4px;background:#f8f9fa;font-size:15px;margin-top:12px;cursor:pointer}.agree input{width:18px;height:18px;vertical-align:-3px;margin-right:6px}'
        .'.sigw{max-width:560px}.sigc{width:100%;height:190px;border:2px dashed #9aa5b1;border-radius:6px;background:#fff;touch-action:none;display:block}.sigbar{display:flex;justify-content:space-between;align-items:center;margin-top:4px}'
        .'.sopt{display:block;margin:6px 0;font-size:15px;cursor:pointer}.sigprev{height:56px;vertical-align:middle;margin-left:10px;border:1px solid #ddd;border-radius:4px;background:#fff;padding:2px 6px}.g2{display:grid;grid-template-columns:1fr auto;gap:12px;align-items:end}@media(max-width:700px){.g2{grid-template-columns:1fr}}</style>';
    $js = '<script>(function(){var f=document.getElementById("ctv"),ag=document.getElementById("agree"),t=document.getElementById("ctvt");function ok(){ag.disabled=false;t.innerHTML="<i class=\"fa fa-check\"></i> อ่านจนจบแล้ว";t.style.color="#1E8449";}'
        .'f.addEventListener("load",function(){try{var w=f.contentWindow,d=w.document.documentElement;function chk(){if(w.innerHeight+w.scrollY>=d.scrollHeight-40)ok();}w.addEventListener("scroll",chk);chk();}catch(e){ok();}});'
        .'ag.addEventListener("change",function(){document.getElementById("signarea").style.display=ag.checked?"":"none";if(ag.checked)window.dispatchEvent(new Event("resize"));});'
        .'document.querySelectorAll("input[name=use]").forEach(function(r){r.addEventListener("change",function(){var b=document.getElementById("drawbox");if(b){b.style.display=r.value==="draw"&&r.checked?"":"none";window.dispatchEvent(new Event("resize"));}});});'
        .'document.getElementById("signf").addEventListener("submit",function(e){var u=document.querySelector("input[name=use]:checked")||document.querySelector("input[name=use]");if(u&&u.value==="draw"){var c=document.getElementById("sigpad");if(!c||!c.exportPng()){e.preventDefault();alert("กรุณาวาดลายเซ็นก่อนกดลงนาม");}}});})();</script>';
    cu_doc('contracts', $title, $css.$flash.$state.st_card('อ่านสัญญา: '.$title, 'fa-file-text-o', $viewer.$form)
        .st_card('ไม่ยินยอม / ขอแก้ไข / ขอยกเลิกสัญญา', 'fa-commenting-o', $other).'<p><a class="btn lt" href="?p=contracts" data-full="1">กลับ</a></p>'.$js);
}

/** หน้าอ่านสัญญาและลงนามเป็นพยาน (บุคคลภายนอกที่ลงทะเบียนเป็นผู้สมัคร) */
function cu_wsign_page(array $C, string $docId, array $doc, int $n, bool $signed): void
{
    $err = '';
    $url = '?p=wsign&id='.rawurlencode($docId).'&n='.$n;
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && !$signed) {
        if (empty($_POST['agree'])) {
            $err = 'กรุณาอ่านสัญญาให้จบ แล้วติ๊กยืนยันก่อนลงนาม';
        } else {
            if (($_POST['use'] ?? '') === 'saved' && ($C['sig'] ?? '') !== '' && is_file($src = ROOT_PATH.'datas/private/csig/'.$C['sig'])) {
                [$file, $err] = sig_write((string) file_get_contents($src), pathinfo((string) $C['sig'], PATHINFO_EXTENSION) ?: 'png', 'ctsig');
            } else {
                [$file, $err] = sig_store_dataurl((string) ($_POST['sig'] ?? ''), 'ctsig');
            }
            if ($err === '') {
                ct_wit_put($docId, $doc, $n, $file);
                redirect($url.'&msg=signed');
            }
        }
    }
    $title = 'สัญญา'.preg_replace('/^สัญญา/u', '', (string) ($doc['title'] ?? ''));
    $flash = (($_GET['msg'] ?? '') === 'signed' ? '<div class="msg ok"><i class="fa fa-check-circle"></i> ลงนามเป็นพยานเรียบร้อยแล้ว ลายเซ็นของท่านแสดงในช่องพยานของสัญญา</div>' : '')
        .($err !== '' ? '<div class="msg no">'.h($err).'</div>' : '');
    $viewer = '<iframe id="ctv" src="?p=contract&id='.rawurlencode($docId).'&embed=1" title="'.h($title).'" style="width:100%;height:70vh;border:1px solid #ccc;border-radius:4px;background:#fff"></iframe>'
        .'<div class="mut" id="ctvt" style="font-size:13px;margin-top:4px"><i class="fa fa-arrow-down"></i> กรุณาเลื่อนอ่านสัญญาจนจบก่อน จึงจะยืนยันและลงนามได้</div>';
    if ($signed) {
        cu_doc('contracts', $title, $flash.'<div class="msg ok"><b>สถานะ:</b> ท่านลงนามเป็นพยานคนที่ '.$n.' แล้ว</div>'.st_card($title, 'fa-file-text-o', $viewer.'<p style="margin-top:10px"><a class="btn info" href="?p=contract&id='.rawurlencode($docId).'" target="_blank"><i class="fa fa-print"></i> ดู / พิมพ์สัญญา</a> <a class="btn lt" href="?p=contracts" data-full="1">กลับ</a></p>')
            .'<script>document.getElementById("ctvt").style.display="none";</script>');
        return;
    }
    $saved = ($C['sig'] ?? '') !== '' ? sig_data_uri('csig', (string) $C['sig']) : '';
    $sigBox = $saved !== ''
        ? '<label class="sopt"><input type="radio" name="use" value="saved" checked> ลงนามด้วยลายเซ็นที่บันทึกไว้ <img src="'.h($saved).'" alt="ลายเซ็นของท่าน" class="sigprev"></label>'
            .'<label class="sopt"><input type="radio" name="use" value="draw"> วาดลายเซ็นใหม่ (ใช้เฉพาะครั้งนี้)</label><div id="drawbox" style="display:none">'.cu_sig_pad('sig').'</div>'
        : '<input type="hidden" name="use" value="draw"><div class="mut" style="font-size:14px;margin-bottom:6px">วาดลายเซ็นด้านล่าง หรือ <a href="?p=profile" data-full="1">เพิ่มลายเซ็นประจำตัวที่หน้าข้อมูลผู้สมัคร</a></div>'.cu_sig_pad('sig');
    $form = '<form method="post" action="'.h($url).'" id="signf"><label class="agree"><input type="checkbox" name="agree" value="1" id="agree" disabled> ข้าพเจ้าได้อ่านสัญญานี้แล้ว และลงลายมือชื่อเป็นพยานในการทำสัญญาฉบับนี้</label>'
        .'<div id="signarea" style="display:none;margin-top:10px">'.$sigBox.'<p style="margin-top:12px"><button class="btn ok" type="submit"><i class="fa fa-pencil"></i> ลงนามเป็นพยาน</button></p></div></form>';
    $css = '<style>.agree{display:block;padding:10px 12px;border:1px solid #ced4da;border-radius:4px;background:#f8f9fa;font-size:15px;margin-top:12px;cursor:pointer}.agree input{width:18px;height:18px;vertical-align:-3px;margin-right:6px}'
        .'.sigw{max-width:560px}.sigc{width:100%;height:190px;border:2px dashed #9aa5b1;border-radius:6px;background:#fff;touch-action:none;display:block}.sigbar{display:flex;justify-content:space-between;align-items:center;margin-top:4px}'
        .'.sopt{display:block;margin:6px 0;font-size:15px;cursor:pointer}.sigprev{height:56px;vertical-align:middle;margin-left:10px;border:1px solid #ddd;border-radius:4px;background:#fff;padding:2px 6px}</style>';
    $js = '<script>(function(){var f=document.getElementById("ctv"),ag=document.getElementById("agree"),t=document.getElementById("ctvt");function ok(){ag.disabled=false;t.innerHTML="<i class=\"fa fa-check\"></i> อ่านจนจบแล้ว";t.style.color="#1E8449";}'
        .'f.addEventListener("load",function(){try{var w=f.contentWindow,d=w.document.documentElement;function chk(){if(w.innerHeight+w.scrollY>=d.scrollHeight-40)ok();}w.addEventListener("scroll",chk);chk();}catch(e){ok();}});'
        .'ag.addEventListener("change",function(){document.getElementById("signarea").style.display=ag.checked?"":"none";if(ag.checked)window.dispatchEvent(new Event("resize"));});'
        .'document.querySelectorAll("input[name=use]").forEach(function(r){r.addEventListener("change",function(){var b=document.getElementById("drawbox");if(b){b.style.display=r.value==="draw"&&r.checked?"":"none";window.dispatchEvent(new Event("resize"));}});});'
        .'document.getElementById("signf").addEventListener("submit",function(e){var u=document.querySelector("input[name=use]:checked")||document.querySelector("input[name=use]");if(u&&u.value==="draw"){var c=document.getElementById("sigpad");if(!c||!c.exportPng()){e.preventDefault();alert("กรุณาวาดลายเซ็นก่อนกดลงนาม");}}});})();</script>';
    cu_doc('contracts', $title, $css.$flash.'<div class="msg in"><b>ท่านได้รับเลือกเป็นพยานคนที่ '.$n.'</b> ของสัญญาฉบับนี้</div>'.st_card('อ่านสัญญา: '.$title, 'fa-file-text-o', $viewer.$form).'<p><a class="btn lt" href="?p=contracts" data-full="1">กลับ</a></p>'.$js);
}

/** สลิปล่าสุดของยอดนี้ */
function cu_last_slip(string $owner, string $ref): ?array
{
    foreach (slip_all($owner) as $s) {
        if ((string) $s['ref'] === $ref) {
            return $s;
        }
    }
    return null;
}

/* ---------------------------------------------------------------- สมัครใช้บริการ */

function cu_signup(): void
{
    $msg = '';
    $done = false;
    $d = [];
    if (!cust_signup_open()) {
        mis_headers();
        echo st_doc('สมัครใช้บริการ | '.st_school(), '<nav class="nav dark"><div class="nin"><a class="brand" href="./">DRW-MIS</a></div></nav><header class="hero"><h1>Register</h1><hr></header>'
            .'<main class="wrap"><div class="box"><div class="card"><h4 class="ttl"><i class="fa fa-user-plus"></i>สมัครใช้บริการ / ลงทะเบียนผู้สมัคร — '.h(st_school()).'</h4>'
            .'<div class="msg no"><i class="fa fa-info-circle"></i> ขณะนี้ปิดรับสมัครผู้ใช้บริการใหม่ชั่วคราว — ผู้ที่มีบัญชีแล้วเข้าสู่ระบบได้ตามปกติ หรือติดต่อโรงเรียน</div><p><a class="btn" href="./">กลับหน้าเข้าสู่ระบบ</a></p></div></div></main>');
        return;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $ipk = substr(hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? '')), 0, 40);
        $hits = array_values(array_filter(json_decode((string) md_get('cust_rl', $ipk), true) ?: [], fn($t) => $t > time() - 3600));
        if (trim((string) ($_POST['website'] ?? '')) !== '') {
            $done = true; // ช่องดักบอท: ไม่บันทึก แต่ตอบเหมือนสำเร็จ
        } elseif (count($hits) >= 5) {
            $msg = 'สมัครหลายครั้งเกินไป กรุณาลองใหม่ภายหลัง';
        } else {
            [$d, $msg] = cust_form_read([], '', false);
            if ($msg === '' && empty($_POST['accept'])) {
                $msg = 'กรุณายอมรับการเก็บข้อมูลเพื่อใช้ติดต่อและออกเอกสาร';
            }
            if ($msg === '') {
                $d['status'] = 'pending';
                $d['created'] = date('Y-m-d H:i:s');
                cust_put(new_id(), $d);
                $hits[] = time();
                md_set('cust_rl', $ipk, '', '', json_encode($hits));
                $done = true;
            }
        }
    }
    $v = fn($k) => h((string) ($d[$k] ?? $_POST[$k] ?? ''));
    $f = fn($k, $label, $type = 'text', $req = true, $extra = '') => '<label class="l">'.$label.($req ? ' *' : '').'</label><input class="in" type="'.$type.'" name="'.$k.'"'.($type !== 'password' ? ' value="'.$v($k).'"' : '').($req ? ' required' : '').' '.$extra.'>';
    $form = $done ? '<div class="msg ok"><i class="fa fa-check-circle"></i> ส่งใบสมัครเรียบร้อยแล้ว — โรงเรียนจะตรวจสอบและอนุมัติบัญชี เมื่ออนุมัติแล้วเข้าสู่ระบบได้ด้วยอีเมลหรือเบอร์โทรศัพท์และรหัสผ่านที่ตั้งไว้</div><p><a class="btn" href="./">ไปหน้าเข้าสู่ระบบ</a></p>'
        : ($msg !== '' ? '<div class="msg no">'.h($msg).'</div>' : '')
        .'<form method="post" action="?p=signup" autocomplete="on"><div class="g2">'
        .'<div>'.$f('name', 'ชื่อ-นามสกุล ผู้ติดต่อ', 'text', true, 'maxlength="120"').'</div><div>'.$f('org', 'หน่วยงาน / บริษัท / ร้าน (ถ้ามี)', 'text', false, 'maxlength="160"').'</div>'
        .'<div>'.$f('email', 'อีเมล (ใช้เข้าระบบ)', 'email', true, 'maxlength="120" autocomplete="email"').'</div><div>'.$f('phone', 'เบอร์โทรศัพท์ (ใช้เข้าระบบได้)', 'tel', true, 'maxlength="12" inputmode="tel"').'</div>'
        .'<div class="s2"><label class="l">ที่อยู่ (สำหรับออกสัญญา/ใบเสร็จ)</label><textarea class="in" name="address" maxlength="400">'.$v('address').'</textarea></div>'
        .'<div>'.$f('taxid', 'เลขประจำตัวผู้เสียภาษี / เลขบัตรประชาชน (ถ้าต้องการให้พิมพ์ในเอกสาร)', 'text', false, 'maxlength="13" inputmode="numeric"').'</div><div></div>'
        .'<div class="s2"><label class="l">บริการที่สนใจ / รายละเอียด</label><textarea class="in" name="interest" maxlength="500">'.$v('interest').'</textarea></div>'
        .'<div>'.$f('password', 'ตั้งรหัสผ่าน (อย่างน้อย 8 ตัวอักษร)', 'password', true, 'minlength="8" autocomplete="new-password"').'</div><div>'.$f('password2', 'ยืนยันรหัสผ่าน', 'password', true, 'minlength="8" autocomplete="new-password"').'</div>'
        .'<div class="s2" style="position:absolute;left:-9999px" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>'
        .'<div class="s2" style="margin-top:8px"><label><input type="checkbox" name="accept" value="1" required> ยินยอมให้โรงเรียนเก็บข้อมูลข้างต้นเพื่อใช้ติดต่อ ออกใบเสนอราคา สัญญา และใบเสร็จ</label></div>'
        .'</div><p style="margin-top:14px"><button class="btn" type="submit"><i class="fa fa-paper-plane"></i> ส่งใบสมัคร</button> <a class="btn lt" href="./">กลับหน้าเข้าสู่ระบบ</a></p></form>';
    mis_headers();
    echo st_doc('สมัครใช้บริการ | '.st_school(), '<nav class="nav dark"><div class="nin"><a class="brand" href="./">DRW-MIS</a></div></nav><header class="hero"><h1>Register</h1><hr></header>'
        .'<main class="wrap"><div class="box"><div class="card"><h4 class="ttl"><i class="fa fa-user-plus"></i>สมัครใช้บริการ / ลงทะเบียนผู้สมัคร — '.h(st_school()).'</h4>'.$form.'</div></div></main>');
}

/* ---------------------------------------------------------------- หน้าหลังเข้าสู่ระบบ */

function cu_portal(array $C, string $p): void
{
    $cid = (string) $C['id'];
    $owner = 'c'.$cid;
    $id = (string) ($_GET['id'] ?? '');
    $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
    $okMsg = ['sent' => 'ส่งสลิปเรียบร้อยแล้ว ฝ่ายการเงินจะตรวจสอบและออกใบเสร็จให้', 'pw' => 'เปลี่ยนรหัสผ่านเรียบร้อยแล้ว', 'sig' => 'บันทึกลายเซ็นเรียบร้อยแล้ว', 'sigdel' => 'ลบลายเซ็นแล้ว', 'void' => 'บันทึกเรียบร้อยแล้ว'][(string) ($_GET['msg'] ?? '')] ?? '';
    $flash = $okMsg !== '' ? '<div class="msg ok"><i class="fa fa-check-circle"></i> '.h($okMsg).'</div>' : '';

    // ไฟล์/เอกสารของตนเองเท่านั้น
    if ($p === 'slipimg') {
        $s = slip_get($id);
        ($s && $s['owner'] === $owner) ? slip_output($s) : exit('ไม่พบไฟล์');
    }
    if ($p === 'rc') {
        $s = slip_get($id);
        if (!$s || $s['owner'] !== $owner) {
            exit('ไม่พบใบเสร็จ');
        }
        rc_output($s, '<button onclick="window.print()">🖨 พิมพ์ / บันทึกเป็น PDF</button><a href="?p=receipts">กลับ</a>');
    }
    if ($p === 'contract') {
        $all = cu_contracts($cid);
        foreach (ct_wit_docs('c:'.$cid) as $k => $x) { // เป็นพยานในสัญญานี้ อ่านได้
            $all[(string) $k] ??= $x['doc'];
        }
        if (!isset($all[$id])) {
            exit('ไม่พบสัญญา');
        }
        sb_print_out($id, $all[$id], isset($_GET['embed'])
            ? '<style>.bar{display:none!important}body{background:#fff!important;padding:0!important}.sheet{box-shadow:none!important;margin:0 auto!important}</style>'
                .'<script>(function(){function z(){var w=window.innerWidth;document.documentElement.style.zoom=w<820?(w/820).toFixed(3):"";}z();window.addEventListener("resize",z);})();</script>'
            : '<button onclick="window.print()">🖨 พิมพ์ / บันทึกเป็น PDF</button><a href="?p=contracts">กลับ</a>');
    }
    if ($p === 'invoice') {
        $d = function_exists('sb_doc') ? sb_doc($id) : [];
        if (($d['type'] ?? '') !== 'invoice' || (string) ($d['inv_cust'] ?? '') !== $cid) {
            exit('ไม่พบใบแจ้งหนี้');
        }
        foreach (md_rows('cust_note', $cid) as $r) { // เปิดดูแล้ว = อ่านแล้ว
            $n = json_decode((string) $r['value'], true) ?: [];
            if (($n['doc'] ?? '') === $id && ($n['read'] ?? '') === '') {
                $n['read'] = date('Y-m-d H:i:s');
                md_set('cust_note', $cid, (string) $r['r2'], '', json_encode($n, JSON_UNESCAPED_UNICODE));
            }
        }
        sb_print_out($id, $d, '<button onclick="window.print()">🖨 พิมพ์ / บันทึกเป็น PDF</button><a href="?p=bills">กลับ</a>');
    }
    if ($p === 'wsign') {
        $x = ct_wit_docs('c:'.$cid)[$id] ?? null;
        $n = (int) ($_GET['n'] ?? 0);
        if (!$x || !isset($x['slots'][$n])) {
            cu_doc('contracts', 'สัญญา', '<div class="msg no">ไม่พบสัญญา หรือท่านไม่ได้เป็นพยานของสัญญานี้</div><p><a class="btn" href="?p=contracts">กลับ</a></p>');
            return;
        }
        cu_wsign_page($C, $id, $x['doc'], $n, $x['slots'][$n]);
        return;
    }
    if ($p === 'sign') {
        $all = cu_contracts($cid);
        if (!isset($all[$id])) {
            cu_doc('contracts', 'สัญญา', '<div class="msg no">ไม่พบสัญญา</div><p><a class="btn" href="?p=contracts">กลับ</a></p>');
            return;
        }
        cu_sign_page($C, $id, $all[$id]);
        return;
    }

    $bills = array_filter(bill_all($cid), fn($b) => ($b['status'] ?? '') !== 'cancel');
    $billRow = function (array $b) use ($owner): string {
        $act = match ($b['status'] ?? '') {
            'unpaid' => '<a class="btn sm ok" href="?p=pay&id='.rawurlencode($b['id']).'" data-full="1"><i class="fa fa-qrcode"></i> ชำระเงิน</a>',
            'pending' => '<span class="mut">รอฝ่ายการเงินตรวจสอบ</span>',
            'paid', 'void' => ($b['slip'] ?? '') !== '' ? '<a class="btn sm info" href="?p=rc&id='.rawurlencode((string) $b['slip']).'" target="_blank"><i class="fa fa-print"></i> ใบเสร็จ</a>' : '-',
            default => '-',
        };
        // ยกเลิกรายการที่ชำระแล้ว: ต้องยืนยันทั้งสองฝ่าย
        $vf = fn(string $a, string $label, string $cls, string $ask) => '<form method="post" action="?p=bills" style="display:inline-block;margin:4px 0 0" onsubmit="'.h($ask).'"><input type="hidden" name="id" value="'.h($b['id']).'"><input type="hidden" name="void_act" value="'.h($a).'"><input type="hidden" name="reason" value="">'
            .'<button class="btn sm '.$cls.'" type="submit">'.h($label).'</button></form>';
        $req = (array) ($b['void'] ?? []);
        $vnote = '';
        if (($b['status'] ?? '') === 'paid') {
            if (!$req) {
                $act .= ' '.$vf('request', 'ขอยกเลิกรายการ', 'lt', "var r=prompt('เหตุผลที่ขอยกเลิกรายการที่ชำระแล้ว (โรงเรียนต้องยืนยันก่อนจึงจะยกเลิก)');if(!r)return false;this.elements.reason.value=r;return true;");
            } elseif (($req['by'] ?? '') === 'cust') {
                $vnote = '<br><span style="font-size:13px;color:#B9770E">ท่านขอยกเลิกรายการนี้แล้ว รอโรงเรียนยืนยัน — “'.h((string) $req['reason']).'”</span>';
                $act .= ' '.$vf('withdraw', 'ถอนคำขอ', 'lt', "return confirm('ถอนคำขอยกเลิก?');");
            } else {
                $vnote = '<br><span style="font-size:13px;color:#C0392B"><b>โรงเรียนขอยกเลิกรายการนี้</b> — “'.h((string) $req['reason']).'”</span>';
                $act .= '<br>'.$vf('confirm', 'ยืนยันยกเลิก', 'bad', "return confirm('ยืนยันยกเลิกรายการที่ชำระแล้วนี้?');").' '
                    .$vf('reject', 'ไม่ยืนยัน', 'lt', "var r=prompt('เหตุผลที่ไม่ยืนยัน (ไม่บังคับ)','');if(r===null)return false;this.elements.reason.value=r;return true;");
            }
        } elseif (($b['status'] ?? '') === 'void') {
            $vnote = '<br><span style="font-size:13px;color:#7B241C">ยกเลิกเมื่อ '.h(th_date(substr((string) ($b['void']['ok_at'] ?? ''), 0, 10), ' ')).' — “'.h((string) ($b['void']['reason'] ?? '')).'”</span>';
        }
        $last = ($b['status'] ?? '') === 'unpaid' ? cu_last_slip($owner, $b['id']) : null;
        $rej = $last && ($last['status'] ?? '') === 'rejected' ? '<br><span class="c-bad" style="font-size:13px">สลิปล่าสุดไม่ผ่าน: '.h((string) ($last['reason'] ?? '')).' — กรุณาชำระ/แนบสลิปใหม่</span>' : '';
        $inv = ($b['invoice'] ?? '') !== '' ? '<br><a href="?p=invoice&id='.rawurlencode((string) $b['invoice']).'" target="_blank" style="font-size:13px"><i class="fa fa-file-text-o"></i> ใบแจ้งหนี้</a>' : '';
        return '<tr><td>'.h((string) $b['title']).$inv.$rej.$vnote.'</td><td class="c">'.(($b['due'] ?? '') !== '' ? th_date((string) $b['due'], ' ') : '-').'</td><td class="r">'.money($b['amount']).'</td><td class="c">'.cu_badge((string) $b['status'], BILL_STATUS).'</td><td class="c">'.$act.'</td></tr>';
    };
    $billTable = fn(array $list) => $list ? '<div class="tbw"><table class="tb st"><tr><th>รายการ</th><th>กำหนดชำระ</th><th>ยอดเงิน (บาท)</th><th>สถานะ</th><th></th></tr>'.implode('', array_map($billRow, $list)).'</table></div>' : '<div class="empty">ไม่มีรายการ</div>';

    switch ($p) {
        case 'bills':
            $verr = '';
            if ($post && isset($_POST['void_act'])) {
                $vid = (string) ($_POST['id'] ?? '');
                $verr = isset($bills[$vid]) ? bill_void_action($vid, 'cust', (string) $_POST['void_act'], (string) ($_POST['reason'] ?? '')) : 'ไม่พบรายการ';
                if ($verr === '') {
                    redirect('?p=bills&msg=void');
                }
            }
            cu_doc('bills', 'ยอดที่ต้องชำระ', $flash.($verr !== '' ? '<div class="msg no">'.h($verr).'</div>' : '').st_card('ยอดที่ต้องชำระ', 'fa-money', $billTable($bills)));
            return;
        case 'pay':
            $b = $bills[$id] ?? null;
            if (!$b) {
                cu_doc('bills', 'ชำระเงิน', '<div class="msg no">ไม่พบรายการที่ต้องชำระ</div>');
                return;
            }
            $err = '';
            if ($post && ($b['status'] ?? '') === 'unpaid') {
                $err = slip_submit($owner, $b['id'], (float) $b['amount'], (string) $b['title']);
                if ($err === '') {
                    $b['status'] = 'pending';
                    bill_put($b['id'], $b);
                    redirect('?p=bills&msg=sent');
                }
            }
            if (($b['status'] ?? '') !== 'unpaid') {
                cu_doc('bills', 'ชำระเงิน', '<div class="msg in">รายการนี้'.h(BILL_STATUS[$b['status']] ?? '').'</div><p><a class="btn" href="?p=bills">กลับ</a></p>');
                return;
            }
            cu_doc('bills', 'ชำระเงิน', st_card('ชำระเงิน: '.(string) $b['title'], 'fa-qrcode', cu_pay_box((float) $b['amount'], '?p=pay&id='.rawurlencode($b['id']), $err)));
            return;
        case 'contracts':
            $rows = '';
            foreach (cu_contracts($cid) as $k => $d) {
                $amt = (float) ($d['ct_amount'] ?? 0);
                [$cst] = ct_sign_state((string) $k, $d);
                $col = ['signed' => '#1E8449', 'edit' => '#B9770E', 'cancel' => '#7B241C'][$cst] ?? '#C0392B';
                $act = $cst === 'signed'
                    ? '<a class="btn sm info" href="?p=contract&id='.rawurlencode((string) $k).'" target="_blank"><i class="fa fa-file-text-o"></i> ดู / พิมพ์</a> <a class="btn sm lt" href="?p=sign&id='.rawurlencode((string) $k).'" data-full="1">รายละเอียด</a>'
                    : '<a class="btn sm ok" href="?p=sign&id='.rawurlencode((string) $k).'" data-full="1"><i class="fa fa-pencil"></i> อ่านและลงนาม</a>';
                $rows .= '<tr><td>สัญญา'.h(preg_replace('/^สัญญา/u', '', (string) ($d['title'] ?? ''))).'</td><td class="c">'.h((string) ($d['no'] ?? '-')).'</td><td class="c">'.(($d['date'] ?? '') !== '' ? th_date((string) $d['date'], ' ') : '-').'</td>'
                    .'<td class="r">'.($amt > 0 ? money($amt).' / '.h(CT_PLANS[$d['ct_plan'] ?? 'once'] ?? '') : '-').'</td><td class="c"><span class="st-badge" style="background:'.$col.'">'.h(CT_SIGN_STATE[$cst] ?? $cst).'</span></td><td class="c" style="white-space:nowrap">'.$act.'</td></tr>';
            }
            $wr = '';
            foreach (ct_wit_docs('c:'.$cid) as $k => $x) {
                foreach ($x['slots'] as $n => $signed) {
                    $d = $x['doc'];
                    $wr .= '<tr><td>สัญญา'.h(preg_replace('/^สัญญา/u', '', (string) ($d['title'] ?? ''))).'</td><td class="c">'.h((string) ($d['no'] ?? '-')).'</td><td class="c">พยานคนที่ '.$n.'</td>'
                        .'<td class="c"><span class="st-badge" style="background:'.($signed ? '#1E8449' : '#C0392B').'">'.($signed ? 'ลงนามแล้ว' : 'รอลงนาม').'</span></td><td class="c" style="white-space:nowrap">'
                        .($signed ? '<a class="btn sm info" href="?p=contract&id='.rawurlencode((string) $k).'" target="_blank"><i class="fa fa-file-text-o"></i> ดู / พิมพ์</a>'
                            : '<a class="btn sm ok" href="?p=wsign&id='.rawurlencode((string) $k).'&n='.$n.'" data-full="1"><i class="fa fa-pencil"></i> อ่านและลงนามเป็นพยาน</a>').'</td></tr>';
                }
            }
            cu_doc('contracts', 'สัญญา', ($rows !== '' || $wr === '' ? st_card('สัญญาของฉัน', 'fa-file-text-o', $rows !== '' ? '<div class="tbw"><table class="tb st"><tr><th>สัญญา</th><th>เลขที่</th><th>วันที่</th><th>ค่าตอบแทน (บาท)</th><th>สถานะ</th><th></th></tr>'.$rows.'</table></div>' : '<div class="empty">ยังไม่มีสัญญา</div>') : '')
                .($wr !== '' ? st_card('สัญญาที่ท่านเป็นพยาน', 'fa-users', '<div class="tbw"><table class="tb st"><tr><th>สัญญา</th><th>เลขที่</th><th>ลำดับ</th><th>สถานะ</th><th></th></tr>'.$wr.'</table></div>') : ''));
            return;
        case 'receipts':
            $rows = '';
            $exists = bill_all($cid);   // รายการที่แอดมินลบแล้ว ไม่แสดงในประวัติ (ใบเสร็จที่อนุมัติแล้วยังแสดงเสมอ)
            foreach (slip_all($owner) as $k => $s) {
                if (!isset($exists[(string) ($s['ref'] ?? '')]) && ($s['status'] ?? '') !== 'approved') {
                    continue;
                }
                $rows .= '<tr><td>'.h(substr((string) $s['at'], 0, 16)).'</td><td>'.h((string) $s['title']).'</td><td class="r">'.money($s['amount']).'</td><td class="c">'.cu_badge((string) $s['status'], SLIP_STATUS)
                    .(($s['status'] ?? '') === 'rejected' ? '<br><span class="c-bad" style="font-size:13px">'.h((string) ($s['reason'] ?? '')).'</span>' : '').'</td>'
                    .'<td class="c"><a href="?p=slipimg&id='.rawurlencode($k).'" target="_blank">สลิป</a>'.(($s['status'] ?? '') === 'approved' ? ' · <a href="?p=rc&id='.rawurlencode($k).'" target="_blank"><b>ใบเสร็จ '.h((string) $s['rc_no']).'</b></a>' : '').'</td></tr>';
            }
            cu_doc('receipts', 'ใบเสร็จรับเงิน', st_card('ประวัติการชำระเงิน / ใบเสร็จ', 'fa-list-alt', $rows !== '' ? '<div class="tbw"><table class="tb st"><tr><th>ส่งสลิปเมื่อ</th><th>รายการ</th><th>ยอดเงิน</th><th>สถานะ</th><th></th></tr>'.$rows.'</table></div>' : '<div class="empty">ยังไม่มีประวัติการชำระเงิน</div>'));
            return;
        case 'profile':
            $err = '';
            $serr = '';
            if ($post && isset($_POST['sigact'])) {
                $sa = (string) $_POST['sigact'];
                if ($sa === 'del') {
                    $C['sig'] = '';
                    cust_put($cid, $C);
                    redirect('?p=profile&msg=sigdel');
                }
                [$file, $serr] = $sa === 'upload' ? sig_store_upload($_FILES['sigfile'] ?? null, 'csig') : sig_store_dataurl((string) ($_POST['sig'] ?? ''), 'csig');
                if ($serr === '') {
                    $C['sig'] = $file;
                    cust_put($cid, $C);
                    redirect('?p=profile&msg=sig');
                }
            } elseif ($post) {
                $cur = (string) ($_POST['cur'] ?? '');
                $n1 = (string) ($_POST['new1'] ?? '');
                if (!password_verify($cur, (string) ($C['pw'] ?? ''))) {
                    $err = 'รหัสผ่านปัจจุบันไม่ถูกต้อง';
                } elseif (strlen($n1) < 8 || $n1 !== (string) ($_POST['new2'] ?? '')) {
                    $err = 'รหัสผ่านใหม่ต้องมีอย่างน้อย 8 ตัวอักษร และยืนยันให้ตรงกัน';
                } else {
                    $C['pw'] = password_hash($n1, PASSWORD_DEFAULT);
                    cust_put($cid, $C);
                    redirect('?p=profile&msg=pw');
                }
            }
            $kv = '<div class="kv"><div><b>ชื่อผู้ติดต่อ :</b> '.h((string) $C['name']).'</div><div><b>หน่วยงาน :</b> '.h((string) ($C['org'] ?: '-')).'</div><div><b>อีเมล :</b> '.h((string) $C['email']).'</div><div><b>โทรศัพท์ :</b> '.h((string) $C['phone']).'</div>'
                .'<div><b>ที่อยู่ :</b> '.nl2br(h((string) ($C['address'] ?: '-'))).'</div><div><b>เลขประจำตัวผู้เสียภาษี/บัตร :</b> '.h((string) ($C['taxid'] ?: '-')).'</div></div><p class="mut" style="font-size:14px">ต้องการแก้ไขข้อมูล กรุณาติดต่อโรงเรียน</p>';
            $pw = ($err !== '' ? '<div class="msg no">'.h($err).'</div>' : '').'<form method="post" action="?p=profile"><div class="g3"><div><label class="l">รหัสผ่านปัจจุบัน</label><input class="in" type="password" name="cur" required autocomplete="current-password"></div>'
                .'<div><label class="l">รหัสผ่านใหม่</label><input class="in" type="password" name="new1" minlength="8" required autocomplete="new-password"></div><div><label class="l">ยืนยันรหัสผ่านใหม่</label><input class="in" type="password" name="new2" minlength="8" required autocomplete="new-password"></div></div>'
                .'<p style="margin-top:10px"><button class="btn" type="submit">เปลี่ยนรหัสผ่าน</button></p></form>';
            $saved = ($C['sig'] ?? '') !== '' ? sig_data_uri('csig', (string) $C['sig']) : '';
            $sg = ($serr !== '' ? '<div class="msg no">'.h($serr).'</div>' : '')
                .($saved !== '' ? '<p>ลายเซ็นปัจจุบัน:</p><p><img src="'.h($saved).'" alt="ลายเซ็นของท่าน" style="max-height:90px;max-width:100%;border:1px solid #ddd;border-radius:4px;background:#fff;padding:4px 10px"></p>'
                    .'<form method="post" action="?p=profile" style="margin-bottom:14px" onsubmit="return confirm(\'ลบลายเซ็นที่บันทึกไว้?\')"><input type="hidden" name="sigact" value="del"><button class="btn sm bad" type="submit"><i class="fa fa-trash"></i> ลบลายเซ็น</button></form>'
                    .'<p class="mut" style="font-size:14px">เปลี่ยนลายเซ็น:</p>'
                    : '<p class="mut" style="font-size:14px">ยังไม่มีลายเซ็น — เพิ่มไว้เพื่อลงนามสัญญาในระบบได้ทันทีโดยไม่ต้องวาดใหม่ทุกครั้ง</p>')
                .'<form method="post" action="?p=profile" onsubmit="var c=document.getElementById(\'sigpad\');if(!c.exportPng()){alert(\'กรุณาวาดลายเซ็นก่อน\');return false;}"><input type="hidden" name="sigact" value="draw">'.cu_sig_pad('sig')
                .'<p style="margin-top:8px"><button class="btn ok" type="submit"><i class="fa fa-save"></i> บันทึกลายเซ็นที่วาด</button></p></form>'
                .'<form method="post" action="?p=profile" enctype="multipart/form-data" style="margin-top:12px"><input type="hidden" name="sigact" value="upload"><label class="l">หรืออัปโหลดรูปลายเซ็น (PNG พื้นใส / JPG ไม่เกิน 2 MB)</label>'
                .'<input class="in" type="file" name="sigfile" accept="image/png,image/jpeg" required style="height:auto;padding:6px"><p style="margin-top:8px"><button class="btn" type="submit"><i class="fa fa-upload"></i> อัปโหลดลายเซ็น</button></p></form>'
                .'<style>.sigw{max-width:560px}.sigc{width:100%;height:190px;border:2px dashed #9aa5b1;border-radius:6px;background:#fff;touch-action:none;display:block}.sigbar{display:flex;justify-content:space-between;align-items:center;margin-top:4px}</style>';
            cu_doc('profile', 'ข้อมูลผู้สมัคร', $flash.st_card('ข้อมูลผู้สมัคร', 'fa-user', $kv).st_card('ลายเซ็นของฉัน (ใช้ลงนามสัญญาในระบบ)', 'fa-pencil', $sg).st_card('เปลี่ยนรหัสผ่าน', 'fa-key', $pw));
            return;
    }
    // ภาพรวม
    $due = $pend = $paid = 0.0;
    foreach ($bills as $b) {
        match ($b['status'] ?? '') {
            'unpaid' => $due += (float) $b['amount'],
            'pending' => $pend += (float) $b['amount'],
            'paid' => $paid += (float) $b['amount'],
            default => null,
        };
    }
    $notes = [];
    foreach (md_rows('cust_note', $cid) as $r) {
        $n = json_decode((string) $r['value'], true) ?: [];
        $n['_id'] = (string) $r['r2'];
        $notes[] = $n;
    }
    usort($notes, fn($a, $b) => strcmp((string) ($b['at'] ?? ''), (string) ($a['at'] ?? '')));
    if ($post && isset($_POST['note_read'])) {
        foreach ($notes as $n) {
            if (($n['read'] ?? '') === '') {
                $n['read'] = date('Y-m-d H:i:s');
                $nid = $n['_id'];
                unset($n['_id']);
                md_set('cust_note', $cid, $nid, '', json_encode($n, JSON_UNESCAPED_UNICODE));
            }
        }
        redirect('?p=home');
    }
    $unread = count(array_filter($notes, fn($n) => ($n['read'] ?? '') === ''));
    $nl = '';
    foreach (array_slice($notes, 0, 8) as $n) {
        $new = ($n['read'] ?? '') === '';
        $nl .= '<div style="padding:10px 12px;border-left:4px solid '.($new ? '#C0392B' : '#ccc').';background:'.($new ? '#fff8f6' : '#fafafa').';margin-bottom:8px;border-radius:3px">'
            .($new ? '<span class="st-badge" style="background:#C0392B;font-size:11px">ใหม่</span> ' : '').'<b>'.h((string) ($n['title'] ?? '')).'</b><br>'.h((string) ($n['msg'] ?? ''))
            .' <span class="mut" style="font-size:12px">· '.h(substr((string) ($n['at'] ?? ''), 0, 16)).'</span>'
            .(($n['doc'] ?? '') !== '' ? '<br><a class="btn sm info" style="margin-top:6px" href="?p=invoice&id='.rawurlencode((string) $n['doc']).'" target="_blank"><i class="fa fa-file-text-o"></i> ดูใบแจ้งหนี้</a>' : '')
            .(($n['bill'] ?? '') !== '' && (($bills[$n['bill']]['status'] ?? '') === 'unpaid') ? ' <a class="btn sm ok" style="margin-top:6px" href="?p=pay&id='.rawurlencode((string) $n['bill']).'" data-full="1"><i class="fa fa-qrcode"></i> ชำระเงิน</a>' : '').'</div>';
    }
    $noteCard = $notes ? st_card('การแจ้งเตือน'.($unread ? ' ('.$unread.' ใหม่)' : ''), 'fa-bell', $nl
        .'<div class="mut" style="font-size:12px">'.h(AUTO_DOC_NOTE).'</div>'
        .($unread ? '<form method="post" action="?p=home" style="margin-top:6px"><input type="hidden" name="note_read" value="1"><button class="btn sm lt" type="submit">ทำเครื่องหมายว่าอ่านแล้ว</button></form>' : '')) : '';
    $open = array_filter($bills, fn($b) => in_array($b['status'] ?? '', ['unpaid', 'pending'], true) || (($b['status'] ?? '') === 'paid' && ($b['void']['by'] ?? '') === 'school'));
    cu_doc('home', 'ภาพรวม', $flash.'<div class="card"><h4 class="ttl"><i class="fa fa-user"></i>สวัสดี '.h(cust_label($C)).'</h4><div class="sum3">'
        .'<div><span class="mut">ยอดค้างชำระ</span><b class="c-bad">'.money($due).'</b>บาท</div><div><span class="mut">รอตรวจสอบสลิป</span><b style="color:#1F618D">'.money($pend).'</b>บาท</div><div><span class="mut">ชำระแล้ว</span><b class="c-ok">'.money($paid).'</b>บาท</div></div>'
        .'<div class="mut" style="font-size:14px">สัญญา '.count(cu_contracts($cid)).' ฉบับ — <a href="?p=contracts">ดูสัญญา</a></div>'
        .(($un = count(array_filter(cu_contracts($cid), fn($d, $k) => ct_sign_state((string) $k, $d)[0] !== 'signed', ARRAY_FILTER_USE_BOTH))) ? '<div class="msg wa" style="margin:10px 0 0"><i class="fa fa-pencil"></i> มีสัญญารอท่านลงนาม '.$un.' ฉบับ — <a href="?p=contracts" data-full="1"><b>อ่านและลงนาม</b></a></div>' : '')
        .(($wn = ct_wit_pending('c:'.$cid)) ? '<div class="msg wa" style="margin:10px 0 0"><i class="fa fa-users"></i> มีสัญญารอท่านลงนามเป็นพยาน '.$wn.' ฉบับ — <a href="?p=contracts" data-full="1"><b>อ่านและลงนาม</b></a></div>' : '').'</div>'
        .$noteCard.st_card('รายการที่ต้องดำเนินการ', 'fa-money', $billTable($open)));
}

/** กล่องชำระเงิน: QR ตามยอด + คำเตือนชื่อผู้รับเงิน + ฟอร์มแนบสลิป (ใช้ทั้งผู้สมัครและนักเรียน) */
function cu_pay_box(float $amount, string $action, string $err): string
{
    return ($err !== '' ? '<div class="msg no">'.h($err).'</div>' : '')
        .'<div class="row r2" style="align-items:start"><div>'.pay_qr_html($amount).'</div><div>'
        .'<div style="font-size:15px;line-height:1.7"><b>ขั้นตอน</b><br>1. สแกน QR ด้วยแอปธนาคาร (ยอดเงิน '.money($amount).' บาท ใส่ให้อัตโนมัติ)<br>2. <b style="color:#d00">ตรวจสอบชื่อผู้รับเงินปลายทางก่อนยืนยัน</b><br>3. บันทึกสลิป แล้วแนบด้านล่าง</div>'
        .pay_warn_html().'</div></div>'
        .'<form method="post" enctype="multipart/form-data" action="'.h($action).'" style="margin-top:6px;border-top:1px solid #dee2e6;padding-top:12px"><div class="g3">'
        .'<div><label class="l">รูปสลิปการโอน (JPG / PNG ไม่เกิน 4 MB) *</label><input class="in" type="file" name="slip" accept="image/jpeg,image/png,image/webp" required style="height:auto;padding:4px"></div>'
        .'<div><label class="l">วันเวลาที่โอน</label><input class="in" type="datetime-local" name="paid_at" value="'.date('Y-m-d\TH:i').'"></div>'
        .'<div><label class="l">หมายเหตุ (ถ้ามี)</label><input class="in" name="note" maxlength="300"></div></div>'
        .'<p style="margin-top:12px"><button class="btn ok" type="submit"><i class="fa fa-upload"></i> ส่งสลิปให้ฝ่ายการเงินตรวจสอบ</button></p></form>';
}

/* ---------------------------------------------------------------- นักเรียน: ชำระค่าบำรุงการศึกษาออนไลน์ */

function st_payonline(array $S, bool $post): string
{
    $sid = (int) $S['id'];
    $owner = 's'.$sid;
    $yt = yt();
    [$y, $t] = explode('/', $yt);
    $id = (string) ($_GET['id'] ?? '');
    if (isset($_GET['img'])) {
        $s = slip_get((string) $_GET['img']);
        ($s && $s['owner'] === $owner) ? slip_output($s) : exit('ไม่พบไฟล์');
    }
    if (isset($_GET['rc'])) {
        $s = slip_get((string) $_GET['rc']);
        if (!$s || $s['owner'] !== $owner) {
            exit('ไม่พบใบเสร็จ');
        }
        rc_output($s, '<button onclick="window.print()">🖨 พิมพ์ / บันทึกเป็น PDF</button><button onclick="window.close()">ปิด</button>');
    }
    $items = fee_items((int) $S['class']);
    $due = round(array_sum(array_map(fn($d) => (float) ($d['amount'] ?? 0), $items)), 2);
    $pay = payments()[$sid] ?? null;
    $mine = slip_all($owner);
    $pending = array_filter($mine, fn($s) => $s['ref'] === $yt && $s['status'] === 'pending');
    $err = '';
    if ($post && !$pay && !$pending && $due > 0) {
        $err = slip_submit($owner, $yt, $due, 'ค่าบำรุงการศึกษา ภาคเรียนที่ '.$t.'/'.$y);
        if ($err === '') {
            st_go('payonline', '&msg=sent');
        }
    }
    $o = ($_GET['msg'] ?? '') === 'sent' ? '<div class="msg ok"><i class="fa fa-check-circle"></i> ส่งสลิปเรียบร้อยแล้ว ฝ่ายการเงินจะตรวจสอบและออกใบเสร็จให้</div>' : '';
    $rows = '';
    foreach ($items as $i => $d) {
        $rows .= '<tr><td class="c">'.($i + 1).'</td><td>'.h($d['name'] ?? '').'</td><td class="r">'.money($d['amount'] ?? 0).'</td></tr>';
    }
    $o .= '<div class="tbw"><table class="tb"><tr><th>ลำดับ</th><th>รายการ ภาคเรียนที่ '.h($t.'/'.$y).'</th><th>จำนวนเงิน (บาท)</th></tr>'.$rows.'<tr><td></td><td class="r"><b>รวม</b></td><td class="r"><b>'.money($due).'</b></td></tr></table></div>';
    if ($pay) {
        $ref = (string) ($pay['ref'] ?? '');
        $o .= '<div class="msg ok" style="margin-top:12px"><i class="fa fa-check-circle"></i> ชำระค่าบำรุงการศึกษาภาคเรียนนี้แล้ว'
            .(str_starts_with($ref, 'slip:') ? ' — <a href="?p=payonline&rc='.rawurlencode(substr($ref, 5)).'" target="_blank"><b>พิมพ์ใบเสร็จรับเงิน เลขที่ '.h((string) ($pay['no'] ?? '')).'</b></a>' : ' (ชำระที่โรงเรียน/ธนาคาร รับใบเสร็จที่ฝ่ายการเงิน)').'</div>';
    } elseif ($pending) {
        $o .= '<div class="msg in" style="margin-top:12px"><i class="fa fa-clock-o"></i> ส่งสลิปแล้ว อยู่ระหว่างฝ่ายการเงินตรวจสอบ</div>';
    } elseif ($due <= 0) {
        $o .= '<div class="empty">ไม่มียอดที่ต้องชำระในภาคเรียนนี้</div>';
    } else {
        $o .= '<div style="margin-top:14px">'.cu_pay_box($due, '?p=payonline', $err).'</div>';
    }
    if ($mine) {
        $h = '';
        foreach ($mine as $k => $s) {
            $h .= '<tr><td>'.h(substr((string) $s['at'], 0, 16)).'</td><td>'.h((string) $s['title']).'</td><td class="r">'.money($s['amount']).'</td><td class="c">'.cu_badge((string) $s['status'], SLIP_STATUS)
                .(($s['status'] ?? '') === 'rejected' ? '<br><span class="c-bad" style="font-size:13px">'.h((string) ($s['reason'] ?? '')).'</span>' : '').'</td>'
                .'<td class="c"><a href="?p=payonline&img='.rawurlencode($k).'" target="_blank">สลิป</a>'.(($s['status'] ?? '') === 'approved' ? ' · <a href="?p=payonline&rc='.rawurlencode($k).'" target="_blank">ใบเสร็จ '.h((string) $s['rc_no']).'</a>' : '').'</td></tr>';
        }
        $o .= '<h4 style="margin:18px 0 8px">ประวัติการส่งสลิป</h4><div class="tbw"><table class="tb st"><tr><th>ส่งเมื่อ</th><th>รายการ</th><th>ยอดเงิน</th><th>สถานะ</th><th></th></tr>'.$h.'</table></div>';
    }
    return $o;
}
