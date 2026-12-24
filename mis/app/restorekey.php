<?php
/**
 * mis/app/restorekey.php
 * รหัสยืนยันสำหรับกู้คืนข้อมูล — ออกให้ผู้ดูแลระบบจากหน้าสำรองข้อมูล และตรวจที่ mis/restore.php
 * (ระหว่างกู้คืน ตารางผู้ใช้ถูกแทนที่ จึงตรวจสิทธิ์ด้วยรหัสนี้แทนการเข้าสู่ระบบ)
 */
defined('MIS') or exit;

/** อายุรหัสกู้คืน (วินาที) */
const RESTORE_TTL = 7200;

/** กุญแจลับจากค่าฐานข้อมูลของเครื่องนี้ (ไม่เก็บในฐานข้อมูล จึงไม่เปลี่ยนระหว่างกู้คืน) */
function restore_key(): string
{
    $k = '';
    if (class_exists('VercelSms', false)) {
        $k = (string) json_encode(VercelSms::dbEnv());
    }
    if (strlen($k) < 20 && defined('ROOT_PATH') && is_file(ROOT_PATH.'settings/database.php')) {
        $k = (string) file_get_contents(ROOT_PATH.'settings/database.php');
    }
    return strlen($k) < 20 ? '' : hash('sha256', 'schoolmin-restore|'.$k);
}

function restore_token(int $uid): string
{
    $key = restore_key();
    if ($key === '') {
        return '';
    }
    $exp = time() + RESTORE_TTL;
    return $exp.'.'.$uid.'.'.hash_hmac('sha256', $exp.'|'.$uid, $key);
}

function restore_token_ok(string $tok): bool
{
    $key = restore_key();
    if ($key === '' || !preg_match('/^(\d+)\.(\d+)\.([a-f0-9]{64})$/', $tok, $m) || (int) $m[1] < time() || (int) $m[1] > time() + RESTORE_TTL + 60) {
        return false;
    }
    return hash_equals(hash_hmac('sha256', $m[1].'|'.$m[2], $key), $m[3]);
}
