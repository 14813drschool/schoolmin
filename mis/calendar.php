<?php
/**
 * mis/calendar.php
 * ปฏิทินการศึกษาแบบ iCal (.ics) สำหรับติดตามใน Google Calendar / ปฏิทิน iPhone / Outlook
 * ใช้ได้โดยไม่ต้องเข้าระบบ ด้วยรหัสในลิงก์ (?t=) ที่สร้างในหน้า บริหารงานวิชาการ > ปฏิทินการศึกษา
 */
require __DIR__.'/app/boot.php';
$t = (string) ($_GET['t'] ?? '');
$k = (string) md_get('edu_cal_ics', 'token');
if ($k === '' || !preg_match('/^[a-f0-9]{32}$/', $t) || !hash_equals($k, $t)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found';
    exit;
}
edu_cal_ics_out();
