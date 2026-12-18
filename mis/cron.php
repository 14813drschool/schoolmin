<?php
/**
 * mis/cron.php
 * งานประจำวัน — Vercel Cron เรียกวันละครั้ง (vercel.json: 0 1 * * * = 08:00 น. เวลาไทย)
 * แจ้งเตือนกิจกรรม/วันสอบล่วงหน้า และแจ้งเตือนค้างชำระ (ทำได้ครั้งเดียวต่อวัน และไม่ส่งซ้ำรายการเดิม)
 */
require __DIR__.'/app/boot.php';
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
// รับเฉพาะ Vercel Cron (หรือคำขอที่มีรหัส CRON_SECRET ถ้าตั้งไว้ในโปรเจกต์)
$secret = (string) getenv('CRON_SECRET');
$auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
$ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
if ($secret !== '' ? !hash_equals('Bearer '.$secret, $auth) : stripos($ua, 'vercel-cron') === false) {
    http_response_code(403);
    echo 'Forbidden';
    exit;
}
echo implode("\n", notify_daily())."\n";
