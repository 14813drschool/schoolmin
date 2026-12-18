<?php
/**
 * mis/app/backup.php
 * สำรองข้อมูล: ผู้ดูแลระบบกดดาวน์โหลดฐานข้อมูลทั้งหมดเป็นไฟล์ .sql.gz เอง (ไม่อัตโนมัติ)
 * Vercel จำกัดขนาดคำตอบต่อครั้ง จึงส่งเป็นชิ้นเล็ก ๆ (แต่ละชิ้นเป็น gzip) แล้วเบราว์เซอร์ต่อชิ้นเป็นไฟล์เดียว
 * (ไฟล์ gzip หลายชิ้นต่อกันยังแตกไฟล์ได้ตามปกติ ได้ SQL ครบทุกตาราง)
 */
defined('MIS') or exit;

/** ขนาด SQL ต่อชิ้น (ก่อนบีบอัด) */
const BACKUP_PART_BYTES = 3000000;

/** ชื่อตารางทั้งหมดของระบบ (ตามคำนำหน้า) => จำนวนแถวโดยประมาณ */
function backup_tables(): array
{
    $db = \Kotchasan\DB::create();
    $pfx = substr($db->getTableName('user'), 0, -strlen('user'));
    $o = [];
    foreach (q('SELECT `TABLE_NAME` t, `TABLE_ROWS` n, `DATA_LENGTH` b FROM information_schema.`TABLES` WHERE `TABLE_SCHEMA`=DATABASE() AND `TABLE_TYPE`=\'BASE TABLE\' ORDER BY `TABLE_NAME`') as $r) {
        if ($pfx === '' || strpos((string) $r['t'], $pfx) === 0) {
            $o[(string) $r['t']] = [(int) $r['n'], (int) $r['b']];
        } elseif ($r['t'] === 'vercel_files') {
            // ค่าตั้งค่าของระบบ (settings/config.php ฯลฯ) เก็บในตารางไฟล์ของ Vercel — สำรองเฉพาะโฟลเดอร์ settings
            $x = q1('SELECT COUNT(*) n, COALESCE(SUM(`size`),0) b FROM `vercel_files` WHERE `path` LIKE \'settings/%\' AND `deleted`=0');
            $o['vercel_files'] = [(int) ($x['n'] ?? 0), (int) ($x['b'] ?? 0)];
        }
    }
    return $o;
}

function backup_val($v): string
{
    if ($v === null) {
        return 'NULL';
    }
    if (is_int($v) || is_float($v)) {
        return (string) $v;
    }
    $s = (string) $v;
    if (!mb_check_encoding($s, 'UTF-8')) {
        return $s === '' ? "''" : '0x'.bin2hex($s);
    }
    return "'".strtr($s, ['\\' => '\\\\', "\0" => '\\0', "\n" => '\\n', "\r" => '\\r', "'" => "\\'", "\x1a" => '\\Z'])."'";
}

/** คอลัมน์ที่ใช้เรียงแถว (คีย์หลัก หรือคีย์ไม่ซ้ำ) */
function backup_order(string $t): string
{
    $keys = q('SHOW KEYS FROM `'.$t.'`');
    foreach (['PRIMARY', null] as $want) {
        $cols = [];
        foreach ($keys as $k) {
            if ($want === 'PRIMARY' ? $k['Key_name'] === 'PRIMARY' : (int) $k['Non_unique'] === 0) {
                $cols[$k['Key_name']][(int) $k['Seq_in_index']] = '`'.str_replace('`', '', (string) $k['Column_name']).'`';
            }
        }
        if ($cols) {
            $c = reset($cols);
            ksort($c);
            return ' ORDER BY '.implode(',', $c);
        }
    }
    return '';
}

/** ส่งชิ้นข้อมูล 1 ชิ้น: ตาราง $t เริ่มที่แถว $off (หัวไฟล์ / ท้ายไฟล์ ใช้ $t = '' กับ part=head|end) */
function backup_part(string $part, string $t, int $off): void
{
    $sql = '';
    $next = 'done';
    if ($part === 'head') {
        $sql = "-- สำรองข้อมูลระบบสารสนเทศโรงเรียน (".cfg('school_name', '').")\n-- วันที่ ".date('Y-m-d H:i:s')." โดย ".(me()['name'] ?? '')."\n"
            ."-- นำกลับ: นำเข้าไฟล์นี้ในฐานข้อมูล MySQL / TiDB (เช่น mysql -u USER -p DBNAME < ไฟล์.sql)\n"
            ."SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n";
    } elseif ($part === 'end') {
        $sql = "\nSET FOREIGN_KEY_CHECKS=1;\n-- จบไฟล์สำรองข้อมูล\n";
    } else {
        $files = $t === 'vercel_files';
        if ($off === 0) {
            $create = q1('SHOW CREATE TABLE `'.$t.'`');
            $ddl = (string) ($create['Create Table'] ?? array_values($create ?? [''])[1] ?? '');
            // ตารางไฟล์: ไม่ลบทั้งตาราง (มีรูป/เอกสารที่ไม่ได้สำรองไว้) แทนที่เฉพาะไฟล์ตั้งค่า
            $sql .= "\n-- ตาราง ".$t.($files ? ' (เฉพาะไฟล์ในโฟลเดอร์ settings)' : '')."\n"
                .($files ? preg_replace('/^CREATE TABLE /', 'CREATE TABLE IF NOT EXISTS ', $ddl) : 'DROP TABLE IF EXISTS `'.$t."`;\n".$ddl).";\n";
        }
        $order = backup_order($t);
        $where = $files ? ' WHERE `path` LIKE \'settings/%\' AND `deleted`=0' : '';
        $cols = null;
        $batch = 500;
        while (true) {
            $rows = q('SELECT * FROM `'.$t.'`'.$where.$order.' LIMIT '.$batch.' OFFSET '.$off);
            if (!$rows) {
                break;
            }
            $cols ??= '(`'.implode('`,`', array_map(fn($c) => str_replace('`', '', $c), array_keys($rows[0]))).'`)';
            $vals = [];
            foreach ($rows as $r) {
                $vals[] = '('.implode(',', array_map('backup_val', $r)).')';
            }
            $sql .= ($files ? 'REPLACE' : 'INSERT').' INTO `'.$t.'` '.$cols." VALUES\n".implode(",\n", $vals).";\n";
            $off += count($rows);
            if (count($rows) < $batch) {
                break;
            }
            if (strlen($sql) >= BACKUP_PART_BYTES) {
                $next = (string) $off;
                break;
            }
        }
    }
    mis_headers();
    header('Content-Type: application/octet-stream');
    header('Cache-Control: no-store');
    header('X-Backup-Next: '.$next);
    echo gzencode($sql, 6);
    exit;
}

function adm_backup(bool $post)
{
    if (!in_array('settings', user_modules(), true) && !is_admin()) {
        return denied_box('settings');
    }
    $tables = backup_tables();
    if (isset($_GET['part'])) {
        $part = (string) $_GET['part'];
        $t = (string) ($_GET['t'] ?? '');
        if (in_array($part, ['head', 'end'], true) || ($part === 'data' && isset($tables[$t]))) {
            backup_part($part, $t, max(0, (int) ($_GET['off'] ?? 0)));
        }
        http_response_code(400);
        exit;
    }
    $rows = '';
    $sumN = $sumB = 0;
    $i = 0;
    foreach ($tables as $t => [$n, $b]) {
        $sumN += $n;
        $sumB += $b;
        $rows .= zrow([[(string) ++$i, ' align="center"'], h($t), [number_format($n), ' align="right"'], [number_format($b / 1048576, 2).' MB', ' align="right"'], ['<span class="bk-st" data-t="'.h($t).'"></span>', ' align="center"']], $i);
    }
    $rows .= '<tr style="font-weight:bold;background:#F1F8FD"><td></td><td>รวม '.count($tables).' ตาราง</td><td align="right">'.number_format($sumN).'</td><td align="right">'.number_format($sumB / 1048576, 2).' MB</td><td></td></tr>';
    $btn = '<a href="javascript:void(0);" id="pinkgreenbtns" onclick="bkStart(this)"><img src="../icon_tools/vec_add_white.png" border="0" height="16"/> ดาวน์โหลดข้อมูลทั้งหมด (.sql.gz)</a>';
    $file = 'schoolmin-backup-'.date('Ymd-Hi').'.sql.gz';
    $js = '<script>var BK_T='.json_encode(array_keys($tables)).',BK_URL='.json_encode(a_url('backup')).',BK_FILE='.json_encode($file).',bkBusy=false;'
        .'function bkSt(t,s){var e=document.querySelector(\'.bk-st[data-t="\'+t+\'"]\');if(e)e.innerHTML=s;}'
        .'async function bkGet(q){for(var k=0;k<3;k++){try{var r=await fetch(BK_URL+q,{credentials:"same-origin",cache:"no-store"});if(r.ok)return r;}catch(e){}await new Promise(function(z){setTimeout(z,1500);});}throw new Error("ดาวน์โหลดไม่สำเร็จ");}'
        .'async function bkStart(a){if(bkBusy)return;bkBusy=true;var msg=document.getElementById("bkMsg"),parts=[],size=0;a.style.opacity=.5;'
        .'try{msg.textContent="กำลังเตรียมข้อมูล…";var r=await bkGet("&part=head");parts.push(await r.arrayBuffer());'
        .'for(var i=0;i<BK_T.length;i++){var t=BK_T[i],off="0";bkSt(t,"<span style=\\"color:#2471A3\\">กำลังโหลด…</span>");'
        .'while(off!=="done"){r=await bkGet("&part=data&t="+encodeURIComponent(t)+"&off="+off);var b=await r.arrayBuffer();parts.push(b);size+=b.byteLength;off=r.headers.get("X-Backup-Next")||"done";'
        .'msg.textContent="กำลังโหลดตารางที่ "+(i+1)+"/"+BK_T.length+" ("+(size/1048576).toFixed(1)+" MB)";}'
        .'bkSt(t,"<span style=\\"color:#1E8449\\">✓</span>");}'
        .'r=await bkGet("&part=end");parts.push(await r.arrayBuffer());'
        .'var blob=new Blob(parts,{type:"application/gzip"}),u=URL.createObjectURL(blob),x=document.createElement("a");x.href=u;x.download=BK_FILE;document.body.appendChild(x);x.click();setTimeout(function(){URL.revokeObjectURL(u);x.remove();},4000);'
        .'msg.innerHTML="<b style=\\"color:#1E8449\\">ดาวน์โหลดเสร็จแล้ว</b> ไฟล์ "+BK_FILE+" ("+(blob.size/1048576).toFixed(1)+" MB)";}'
        .'catch(e){msg.innerHTML="<b style=\\"color:#C0392B\\">"+e.message+" กรุณาลองใหม่อีกครั้ง</b>";}bkBusy=false;a.style.opacity=1;}</script>';
    $note = '<div style="width:983px;margin:0 auto 10px;text-align:left;font-size:14px;background:#FFF8E1;border:1px solid #F5D78E;border-radius:4px;padding:10px 14px;line-height:1.6">'
        .'<b>สำรองข้อมูลด้วยตนเอง</b> — กดปุ่มด้านล่าง ระบบจะโหลดข้อมูลทุกตาราง (นักเรียน ครู ผลการเรียน การเงิน เอกสาร ฯลฯ) รวมเป็นไฟล์เดียว <b>.sql.gz</b> ลงเครื่องของคุณ ใช้เวลาตามขนาดข้อมูล ห้ามปิดหน้านี้ระหว่างโหลด<br>'
        .'• ควรสำรองเป็นประจำ เช่น ทุกสัปดาห์ และก่อนแก้ไขข้อมูลจำนวนมาก (นำเข้า CSV เลื่อนชั้น ปิดภาคเรียน)<br>'
        .'• ไฟล์นี้มี<b>ข้อมูลส่วนบุคคล</b> (เลขประจำตัวประชาชน ผลการเรียน ข้อมูลการเงิน) เก็บไว้ในที่ปลอดภัย ไม่ส่งต่อหรือแชร์ลิงก์สาธารณะ<br>'
        .'• รวมค่าตั้งค่าของระบบ (ข้อมูลโรงเรียน ปีการศึกษา ภาคเรียน) · รูปภาพและไฟล์แนบ (รูปนักเรียน ลายเซ็น PDF สลิป) ไม่อยู่ในไฟล์นี้<br>'
        .'• นำข้อมูลกลับ: นำเข้าไฟล์ .sql (หลังแตกไฟล์ .gz) ในฐานข้อมูล MySQL / TiDB — แนะนำให้ติดต่อผู้ดูแลระบบก่อนนำกลับ เพราะจะแทนที่ข้อมูลปัจจุบันทั้งหมด</div>';
    return $js.$note.'<div style="width:983px;margin:0 auto 8px;text-align:left;font-size:14px" id="bkMsg"></div>'
        .list_table('ข้อมูลในระบบ (จำนวนแถวโดยประมาณ)', [['ที่', ' style="width:40px;text-align:center"'], 'ตาราง', ['จำนวนแถว', ' style="text-align:right"'], ['ขนาด', ' style="text-align:right"'], ['สถานะ', ' style="width:90px;text-align:center"']], $rows, '', $btn);
}
