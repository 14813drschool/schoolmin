<?php
/**
 * mis/app/boot.php
 * ระบบสารสนเทศหน้าตาแบบ DRW-MIS (ระบบเดิมของโรงเรียน) ที่ใช้ข้อมูลและบัญชีผู้ใช้ของ SMS
 * โหลด Kotchasan/SMS, ตรวจผู้ใช้จากคุกกี้ auth_token ของ SMS, ภาคเรียนที่เลือก, และแม่แบบหน้า
 */
define('MIS', 1);
define('MIS_START', microtime(true));
define('MIS_APP', __DIR__.'/');

include dirname(__DIR__, 2).'/load.php';
Kotchasan::createWebApplication('Gcms\Config');

require MIS_APP.'helpers.php';
require MIS_APP.'data.php';
require MIS_APP.'data2.php';
require MIS_APP.'admin.php';
require MIS_APP.'affairs.php';
require MIS_APP.'modules.php';
require MIS_APP.'finance.php';
require MIS_APP.'import.php';
require MIS_APP.'registry.php';
require MIS_APP.'reports.php';
require MIS_APP.'design.php';
require MIS_APP.'pp6.php';
require MIS_APP.'ppdocs.php';
require MIS_APP.'stusys.php';
require MIS_APP.'gradeedit.php';
require MIS_APP.'graderoom.php';
require MIS_APP.'attpct.php';
require MIS_APP.'taskscope.php';
require MIS_APP.'xlsx.php';
require MIS_APP.'ppinfo.php';
require MIS_APP.'studentform.php';
require MIS_APP.'ctwitness.php';
require MIS_APP.'educal.php';
require MIS_APP.'attend.php';
require MIS_APP.'saraban.php';
require MIS_APP.'payment.php';
require MIS_APP.'pdfdoc.php';
require MIS_APP.'timetable.php';
require MIS_APP.'backup.php';
require MIS_APP.'restorekey.php';
require MIS_APP.'gradelog.php';
require MIS_APP.'datacheck.php';
require MIS_APP.'notify.php';
require MIS_APP.'execdash.php';
require MIS_APP.'pages.php';

mis_csrf_guard();
