<?php
/**
 * mis/restore.php
 * กู้คืนข้อมูลจากไฟล์สำรอง (.sql.gz ที่ดาวน์โหลดจากหน้าสำรองข้อมูล)
 * เบราว์เซอร์แตกไฟล์และส่งคำสั่ง SQL มาเป็นชุด ๆ — รับเฉพาะคำสั่งในรูปแบบของไฟล์สำรองของระบบนี้
 * ตรวจสิทธิ์ด้วยรหัสกู้คืนที่ออกให้ผู้ดูแลระบบ (ไม่ใช้การเข้าสู่ระบบ เพราะตารางผู้ใช้ถูกแทนที่ระหว่างกู้คืน)
 * ไม่โหลดส่วนอื่นของระบบสารสนเทศ เพื่อไม่ให้มีงานอัตโนมัติเขียนข้อมูลระหว่างกู้คืน
 */
define('MIS', 1);
include dirname(__DIR__).'/load.php';
Kotchasan::createWebApplication('Gcms\Config');
require __DIR__.'/app/restorekey.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function rs_out(array $a, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($a, JSON_UNESCAPED_UNICODE);
    exit;
}

/** แยกค่าในวงเล็บของ VALUES (...),(...) คืน [[ค่า, ...], ...] (สตริงถอดรหัสแล้ว) หรือ null ถ้ารูปแบบไม่ถูกต้อง */
function rs_tuples(string $s): ?array
{
    $out = [];
    $i = 0;
    $n = strlen($s);
    $ws = function () use (&$i, $s, $n) {
        while ($i < $n && strpos(" \t\r\n", $s[$i]) !== false) {
            $i++;
        }
    };
    while (true) {
        $ws();
        if ($i >= $n || $s[$i] !== '(') {
            return null;
        }
        $i++;
        $row = [];
        while (true) {
            $ws();
            if ($i >= $n) {
                return null;
            }
            if ($s[$i] === "'") {
                $v = '';
                $i++;
                while ($i < $n && $s[$i] !== "'") {
                    if ($s[$i] === '\\' && $i + 1 < $n) {
                        $i++;
                        $v .= ['n' => "\n", 'r' => "\r", '0' => "\0", 'Z' => "\x1a"][$s[$i]] ?? $s[$i];
                    } else {
                        $v .= $s[$i];
                    }
                    $i++;
                }
                if ($i >= $n) {
                    return null;
                }
                $i++;
                $row[] = $v;
            } elseif (preg_match('/\G(NULL|-?\d+(?:\.\d+)?(?:[eE][-+]?\d+)?|0x[0-9a-fA-F]*)/A', $s, $m, 0, $i)) {
                $row[] = $m[1] === 'NULL' ? null : $m[1];
                $i += strlen($m[1]);
            } else {
                return null;
            }
            $ws();
            if ($i < $n && $s[$i] === ',') {
                $i++;
                continue;
            }
            if ($i < $n && $s[$i] === ')') {
                $i++;
                break;
            }
            return null;
        }
        $out[] = $row;
        $ws();
        if ($i >= $n) {
            return $out;
        }
        if ($s[$i] !== ',') {
            return null;
        }
        $i++;
    }
}

/** คำสั่งเดียว: ไม่มี ; นอกเครื่องหมายคำพูด (กันการต่อคำสั่งอื่นท้ายคำสั่ง) */
function rs_single(string $sql): bool
{
    $q = '';
    $n = strlen($sql);
    for ($i = 0; $i < $n; $i++) {
        $c = $sql[$i];
        if ($q !== '') {
            if ($c === '\\' && $q !== '`') {
                $i++;
            } elseif ($c === $q) {
                $q = '';
            }
        } elseif ($c === "'" || $c === '"' || $c === '`') {
            $q = $c;
        } elseif ($c === ';') { // (ไม่ตรวจเครื่องหมายหมายเหตุ เพราะ TiDB ใส่ /*T![...] */ ในคำสั่ง CREATE TABLE)
            return false;
        }
    }
    return $q === '';
}

/** ตรวจคำสั่ง: คืนข้อความผิดพลาด หรือ '' ถ้าใช้ได้ */
function rs_check(string $sql, string $pfx): string
{
    if (!rs_single($sql)) {
        return 'ไฟล์มีคำสั่งที่ไม่อยู่ในรูปแบบไฟล์สำรองของระบบ';
    }
    $t = '`((?:'.preg_quote($pfx, '/').')[a-zA-Z0-9_]+|vercel_files)`';
    if (preg_match('/^SET (NAMES utf8mb4|FOREIGN_KEY_CHECKS=[01])$/', $sql)) {
        return '';
    }
    if (preg_match('/^DROP TABLE IF EXISTS '.$t.'$/', $sql, $m)) {
        return $m[1] === 'vercel_files' ? 'ไม่อนุญาตให้ลบตารางไฟล์' : '';
    }
    if (preg_match('/^CREATE TABLE (IF NOT EXISTS )?'.$t.' \(/', $sql, $m)) {
        return $m[2] === 'vercel_files' && $m[1] === '' ? 'ตารางไฟล์ต้องใช้ CREATE TABLE IF NOT EXISTS' : '';
    }
    if (preg_match('/^INSERT INTO '.$t.' \(/', $sql, $m)) {
        return $m[1] === 'vercel_files' ? 'ตารางไฟล์ต้องใช้ REPLACE' : '';
    }
    if (preg_match('/^REPLACE INTO `vercel_files` \(([^)]*)\) VALUES\s*(.*);?$/s', $sql, $m)) {
        // ตารางไฟล์: รับเฉพาะไฟล์ตั้งค่าในโฟลเดอร์ settings
        $cols = array_map(fn($c) => trim($c, " `"), explode(',', $m[1]));
        $pi = array_search('path', $cols, true);
        $rows = rs_tuples(rtrim($m[2], "; \n"));
        if ($pi === false || $rows === null) {
            return 'รูปแบบข้อมูลตารางไฟล์ไม่ถูกต้อง';
        }
        foreach ($rows as $r) {
            $p = (string) ($r[$pi] ?? '');
            if (!preg_match('#^settings/[A-Za-z0-9_./-]+$#', $p) || strpos($p, '..') !== false) {
                return 'ตารางไฟล์รับเฉพาะไฟล์ในโฟลเดอร์ settings';
            }
        }
        return '';
    }
    return 'คำสั่งไม่อยู่ในรูปแบบไฟล์สำรองของระบบ: '.mb_substr($sql, 0, 60);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !restore_token_ok((string) ($_SERVER['HTTP_X_RESTORE_TOKEN'] ?? ''))) {
    rs_out(['ok' => false, 'error' => 'รหัสกู้คืนไม่ถูกต้องหรือหมดอายุ กรุณาเปิดหน้าสำรองข้อมูลใหม่แล้วเริ่มกู้คืนอีกครั้ง'], 403);
}
$in = json_decode((string) file_get_contents('php://input'), true);
$list = is_array($in['sql'] ?? null) ? $in['sql'] : null;
if ($list === null) {
    rs_out(['ok' => false, 'error' => 'ไม่มีข้อมูล'], 400);
}
$kdb = \Kotchasan\DB::create();
$pfx = substr($kdb->getTableName('user'), 0, -strlen('user'));
foreach ($list as $k => $sql) {
    $sql = rtrim(trim((string) $sql), ';');
    $list[$k] = $sql;
    $err = rs_check($sql, $pfx);
    if ($err !== '') {
        rs_out(['ok' => false, 'error' => $err, 'index' => $k], 400);
    }
}
$db = $kdb->getDatabase();
$done = 0;
try {
    $db->raw('SET NAMES utf8mb4');
    $db->raw('SET FOREIGN_KEY_CHECKS=0');
    foreach ($list as $k => $sql) {
        $db->raw($sql);
        $done++;
    }
    $db->raw('SET FOREIGN_KEY_CHECKS=1');
} catch (\Throwable $e) {
    rs_out(['ok' => false, 'error' => 'คำสั่งที่ '.($done + 1).' ทำไม่สำเร็จ: '.mb_substr($e->getMessage(), 0, 300), 'index' => $done], 500);
}
rs_out(['ok' => true, 'n' => $done]);
