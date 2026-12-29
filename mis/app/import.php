<?php
/**
 * mis/app/import.php
 * นำเข้าข้อมูลจากไฟล์ CSV (ศูนย์รวม) — แต่ละชุดข้อมูลมีไฟล์ตัวอย่างให้ดาวน์โหลด
 * ไฟล์ที่บันทึกจาก Excel (CSV UTF-8 หรือ CSV ธรรมดา/TIS-620) ใช้ได้ทั้งคู่
 * ข้อมูลที่มีอยู่แล้ว (รหัสเดียวกัน) จะถูกปรับปรุง ไม่สร้างซ้ำ
 */
defined('MIS') or exit;

/** ชุดข้อมูล: key => [ชื่อ, โมดูลที่ต้องมีสิทธิ์, [หัวคอลัมน์ => ตัวอย่าง], คำอธิบาย] */
function import_sets(): array
{
    return [
        'rooms' => ['ระดับชั้นและห้องเรียน', 'main', ['ระดับชั้น' => 'ม.1', 'ห้องเรียน' => '1/1'], 'สร้างระดับชั้น/ห้องที่ยังไม่มี (ตั้งชื่อห้องเป็น เลขชั้น/เลขห้อง)'],
        'students' => ['ทะเบียนนักเรียน', 'main', ['รหัสนักเรียน' => '12345', 'คำนำหน้า' => 'เด็กชาย', 'ชื่อ' => 'สมชาย', 'นามสกุล' => 'ใจดี', 'เพศ (ช/ญ)' => 'ช', 'ระดับชั้น' => 'ม.1',
            'ห้อง' => '1/1', 'เลขที่' => '1', 'เลขประจำตัวประชาชน' => '1234567890123', 'วันเกิด (วว/ดด/ปปปป)' => '01/05/2556', 'ชื่อผู้ปกครอง' => 'นายสมศักดิ์ ใจดี', 'โทรศัพท์ผู้ปกครอง' => '0812345678', 'ที่อยู่' => '1 ม.1 ต.ท่าศาลา',
            'ชื่อเล่น' => 'ชาย', 'วิธีการเข้าเรียน' => 'สอบคัดเลือก', 'ปีที่เข้าเรียน' => '2569'],
            'นักเรียนใหม่ใช้รหัสนักเรียนเป็นชื่อผู้ใช้และรหัสผ่านเริ่มต้น / รหัสที่มีอยู่แล้วจะปรับปรุงข้อมูล และถ้าห้องเปลี่ยนจะถูกย้ายไปห้องใหม่ (ใช้ย้ายห้องหลายคนพร้อมกันได้)'],
        'phones' => ['อัพเดตเบอร์โทรผู้ปกครอง', 'main', ['รหัสนักเรียน' => '12345', 'ผู้ปกครอง: เบอร์มือถือ' => '0812345678', 'ผู้ปกครอง: เบอร์บ้าน' => '', 'บิดา: เบอร์มือถือ' => '', 'บิดา: เบอร์บ้าน' => '',
            'มารดา: เบอร์มือถือ' => '', 'มารดา: เบอร์บ้าน' => ''], 'ไม่จำเป็นต้องใส่ครบทุกช่อง ช่องที่เว้นว่างจะไม่เปลี่ยนข้อมูลเดิม'],
        'personnel' => ['ข้อมูลบุคลากร', 'main', ['ชื่อผู้ใช้' => 'teacher01', 'คำนำหน้า' => 'นาง', 'ชื่อ' => 'สมศรี', 'นามสกุล' => 'รักเรียน', 'เพศ (ช/ญ)' => 'ญ', 'ตำแหน่ง' => 'ครู',
            'กลุ่มสาระ/กลุ่มงาน' => 'คณิตศาสตร์', 'โทรศัพท์' => '0891234567', 'รหัสผ่าน' => 'teacher01'], 'ตำแหน่ง/กลุ่มสาระที่ยังไม่มีจะถูกสร้างให้ / รหัสผ่านเว้นว่าง = ใช้ชื่อผู้ใช้ (บัญชีเดิมไม่เปลี่ยนรหัสผ่านถ้าเว้นว่าง)'],
        'advisors' => ['ครูที่ปรึกษาประจำห้อง', 'main', ['ห้อง' => '1/1', 'ชื่อผู้ใช้ครูที่ปรึกษาคนที่ 1' => 'teacher01', 'ชื่อผู้ใช้ครูที่ปรึกษาคนที่ 2' => ''], 'ห้องละไม่เกิน 2 คน (แทนที่ครูที่ปรึกษาเดิมของห้อง)'],
        'stroom' => ['ประวัติห้องเรียนย้อนหลัง', 'main', ['รหัสนักเรียน' => '12345', 'ปีการศึกษา' => '2566', 'ห้อง' => '1/3', 'เลขที่' => '5'],
            'ห้องที่นักเรียนเคยอยู่ในปีการศึกษาที่ผ่านมา (ใช้ใน ปพ.6 และรายชื่อนักเรียนประจำชั้นย้อนหลัง) ไฟล์เดียวใส่ได้หลายปี / ปีการศึกษาปัจจุบันใช้ข้อมูลทะเบียนนักเรียน (ไม่ต้องใส่)'],
        'advhist' => ['ครูที่ปรึกษาย้อนหลัง', 'main', ['ปีการศึกษา' => '2566', 'ห้อง' => 'ม.1/3', 'ครูที่ปรึกษาคนที่ 1 (ชื่อผู้ใช้ หรือ ชื่อ-นามสกุล)' => 'ครูสมศรี รักเรียน', 'ครูที่ปรึกษาคนที่ 2' => ''],
            'ครูที่ปรึกษาของห้องในปีการศึกษาที่ผ่านมา (ไม่เปลี่ยนครูที่ปรึกษาปัจจุบัน) ใส่ชื่อ-นามสกุลได้ ไม่ต้องตรงคำนำหน้า'],
        'sstatus' => ['สถานะนักเรียน (เข้าใหม่/จบ/ย้าย/ลาออก)', 'main', ['รหัสนักเรียน' => '12345', 'สถานภาพ' => 'จบการศึกษาภาคบังคับ', 'วันที่' => '31/03/2570', 'หมายเหตุ' => ''],
            'สถานภาพ: '.implode(', ', STUDENT_STATUS).' (สถานภาพอื่นที่ไม่ใช่ "ศึกษาอยู่" จะพ้นจากทะเบียนปัจจุบัน)'],
        'courses' => ['รายวิชา (ได้ทุกปีการศึกษา)', 'academic', ['ปีการศึกษา' => '2568', 'ภาคเรียน' => '1', 'รหัสวิชา' => 'ค21101', 'ชื่อวิชา' => 'คณิตศาสตร์ 1', 'ระดับชั้น' => 'ม.1', 'หน่วยกิต' => '1.5', 'คาบ/สัปดาห์' => '3',
            'ประเภท (พื้นฐาน/เพิ่มเติม/กิจกรรม)' => 'พื้นฐาน', 'ชื่อผู้ใช้ครูผู้สอน' => 'teacher01'], 'รหัสวิชาเว้นว่างได้ (เช่น กิจกรรมพัฒนาผู้เรียน ใช้ชื่อวิชาแทน) / ใส่ปีการศึกษา/ภาคเรียนของแต่ละแถว ไฟล์เดียวมีหลายปีได้ (เว้นว่าง = ภาคเรียนปัจจุบัน '.yt().') / ปี+ภาค+รหัสวิชา+ชั้นเดิม = ปรับปรุง'],
        'enroll' => ['ลงทะเบียนเรียน (ได้ทุกปีการศึกษา)', 'academic', ['ปีการศึกษา' => '2568', 'ภาคเรียน' => '1', 'รหัสวิชา' => 'ค21101', 'ห้อง หรือ รหัสนักเรียน' => '1/1'],
            'รายวิชาที่ไม่มีรหัสใส่ชื่อวิชาแทนรหัสวิชาได้ / ใส่ห้อง = ลงทะเบียนทั้งห้อง (ตามรายชื่อห้องปัจจุบัน) / ใส่รหัสนักเรียน = รายคน / ปีการศึกษาเว้นว่าง = ภาคเรียนปัจจุบัน'],
        'scores' => ['ผลการเรียน (ได้ทุกปีการศึกษา)', 'academic', ['ปีการศึกษา' => '2568', 'ภาคเรียน' => '1', 'รหัสวิชา' => 'ค21101', 'รหัสนักเรียน' => '12345', 'คะแนนระหว่างภาค' => '60', 'คะแนนปลายภาค' => '25',
            'ผลการเรียน (เว้นว่างให้คำนวณ)' => '', 'ชื่อวิชา' => 'คณิตศาสตร์ 1', 'หน่วยกิต' => '1.5', 'ระดับชั้นของรายวิชา' => 'ม.1', 'ประเภท (พื้นฐาน/เพิ่มเติม/กิจกรรม)' => 'พื้นฐาน'],
            'ไฟล์เดียวใส่ผลการเรียนหลายปี/หลายภาคได้ ถ้ายังไม่มีรายวิชาในภาคนั้นและกรอกชื่อวิชาไว้ ระบบจะสร้างรายวิชาให้ / ผลการเรียนใส่ได้ทั้งตัวเลขและ ร มส มผ ผ'],
        'dev_act' => ['กิจกรรมพัฒนาผู้เรียน (รายการกิจกรรม)', 'academic', ['รหัสกิจกรรม' => 'ก31901', 'ชื่อกิจกรรม' => 'แนะแนว 4', 'ประเภท (ลูกเสือ/แนะแนว/ชุมนุม/สังคม/นักเรียน)' => 'แนะแนว', 'หลักสูตร (รายภาค/รายปี)' => 'รายภาค',
            'บังคับ/เลือกเสรี' => 'บังคับ', 'ระดับชั้น (หลายชั้นคั่นด้วย ,)' => 'ม.4', 'ภาคเรียน (1/2/1-2)' => '1', 'ชั่วโมง' => '20', 'ชื่อผู้ใช้ครูผู้รับผิดชอบ' => ''],
            'รหัสกิจกรรม+ระดับชั้น+ภาคเรียนเดิม = ปรับปรุง ไม่สร้างซ้ำ / ติ๊ก "ลบรายการเดิมทั้งหมดก่อน" เพื่อแทนที่ทั้งรายการ (สำรองของเดิมไว้) / กิจกรรมที่ลงทะเบียนและบันทึกผลแล้วไม่ถูกลบ'],
        'clubs' => ['ชุมนุม', 'academic', ['ชื่อชุมนุม' => 'ชุมนุมดนตรีไทย', 'ชื่อผู้ใช้ครูที่ปรึกษา' => 'teacher01', 'สถานที่' => 'ห้องดนตรี', 'จำนวนรับ' => '30', 'ระดับชั้น (ว่าง=ทุกชั้น)' => ''], 'ภาคเรียน '.yt()],
        'behavior' => ['พฤติกรรมบกพร่อง (ตัดคะแนน)', 'affairs', ['รหัสนักเรียน' => '12345', 'วันที่' => '08/11/2569', 'พฤติกรรม/ความผิด' => 'มาสาย', 'คะแนนที่ตัด' => '5', 'รายละเอียด' => ''],
            'พฤติกรรมที่ยังไม่มีในเกณฑ์จะถูกเพิ่มในเกณฑ์ตัดคะแนนให้'],
        'scholar' => ['นักเรียนได้รับทุนการศึกษา', 'affairs', ['รหัสนักเรียน' => '12345', 'ชื่อทุน' => 'ทุนเรียนดี', 'จำนวนเงิน' => '2000', 'วันที่ได้รับ' => '08/11/2569'], 'ทุนที่ยังไม่มีจะถูกเพิ่มให้ (ปีการศึกษา '.yt().')'],
        'leave' => ['การลาของบุคลากร', 'personnel', ['ชื่อผู้ใช้' => 'teacher01', 'ประเภทการลา' => 'ลาป่วย', 'ตั้งแต่วันที่' => '08/11/2569', 'ถึงวันที่' => '09/11/2569', 'จำนวนวัน' => '2', 'หมายเหตุ' => ''],
            'ประเภท: '.implode(', ', LEAVE_TYPES)],
        'holidays' => ['ปฏิทินวันหยุด', 'personnel', ['วันที่' => '05/12/2569', 'รายละเอียด' => 'วันพ่อแห่งชาติ'], 'บันทึกเป็นวันหยุดราชการ'],
        'fees' => ['รายการค่าบำรุงการศึกษา', 'finance', ['รายการ' => 'ค่าคอมพิวเตอร์', 'ระดับชั้น (ว่าง=ทุกชั้น)' => 'ม.1', 'จำนวนเงิน' => '500', 'ใบเสร็จ (โรงเรียน/สพฐ.)' => 'โรงเรียน'], 'ภาคเรียน '.yt()],
        'payments' => ['การชำระเงินค่าบำรุงการศึกษา', 'finance', ['รหัสนักเรียน' => '12345', 'จำนวนเงิน' => '3500', 'วันที่ชำระ' => '08/11/2569', 'วิธีชำระ (เงินสด/ธนาคาร/โอน)' => 'ธนาคาร', 'เล่มที่' => '', 'เลขที่' => '', 'เลขอ้างอิง' => 'TX0001'],
            'บันทึกเป็นการชำระของภาคเรียน '.yt().' (ข้อมูลเดิมของนักเรียนคนเดิมจะถูกแทนที่)'],
    ];
}

/* ---------------------------------------------------------------- ตัวช่วยค้นหา */

function imp_date(string $v): string
{
    $v = trim($v);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
        $y = (int) substr($v, 0, 4);
        return $y > 2400 ? ($y - 543).substr($v, 4) : $v;
    }
    return preg_match('#^\d{1,2}/\d{1,2}/\d{4}$#', $v) ? be_date_to_iso($v) : '';
}

function imp_class(string $v): int
{
    $v = trim($v);
    if ($v === '') {
        return 0;
    }
    $classes = cats('class');
    foreach ($classes as $id => $n) {
        if ($v === $n || $v === class_short($id) || str_replace(' ', '', $v) === str_replace(' ', '', $n)) {
            return (int) $id;
        }
    }
    return 0;
}

/** ห้องจากชื่อ "1/1" หรือ "ม.1/1" */
function imp_room(string $v): int
{
    $v = trim($v);
    if ($v === '') {
        return 0;
    }
    foreach (cats('room') as $id => $n) {
        if ($v === $n) {
            return (int) $id;
        }
    }
    foreach (room_options() as $id => $n) {
        if ($v === $n) {
            return (int) $id;
        }
    }
    return 0;
}

/** บุคลากรจากชื่อผู้ใช้ หรือชื่อ-นามสกุล (ไม่สนใจคำนำหน้า เช่น ครู นาย นาง นางสาว) */
function imp_person(string $v): int
{
    $v = trim($v);
    if ($v === '') {
        return 0;
    }
    $uid = imp_user($v);
    if ($uid && !q1('SELECT 1 x FROM {student} WHERE `id`=?', [$uid])) {
        return $uid;
    }
    static $map = null;
    $norm = fn($s) => preg_replace('/\s+/u', '', preg_replace('/^(ว่าที่\s*ร(้อย)?\.?\s*ต(รี)?\.?|ครู|นางสาว|นาง|นาย|น\.ส\.|ดร\.|Mr\.|Mrs\.|Ms\.|Miss)\s*/u', '', trim($s)));
    if ($map === null) {
        $map = [];
        foreach (personnel_options() as $id => $n) {
            $map[$norm((string) $n)] ??= (int) $id;
        }
    }
    return $map[$norm($v)] ?? 0;
}

function imp_user(string $username): int
{
    return $username === '' ? 0 : (int) (q1('SELECT `id` FROM {user} WHERE `username`=?', [trim($username)])['id'] ?? 0);
}

function imp_student(string $code): ?array
{
    return trim($code) === '' ? null : q1('SELECT S.*, U.`name` FROM {student} S JOIN {user} U ON U.`id`=S.`id` WHERE S.`student_id`=?', [trim($code)]);
}

/** หา id ในหมวดหมู่ (สร้างใหม่ถ้าไม่มี) */
function imp_cat(string $type, string $name): int
{
    $name = trim($name);
    if ($name === '') {
        return 0;
    }
    $id = array_search($name, cats($type), true);
    if ($id !== false) {
        return (int) $id;
    }
    cat_save($type, null, $name);
    return (int) (q1('SELECT MAX(CAST(`category_id` AS UNSIGNED)) m FROM {category} WHERE `type`=?', [$type])['m'] ?? 0);
}

function imp_md_find(string $kind, string $name, string $scope = ''): ?string
{
    foreach (md_rows($kind, null, $scope) as $r) {
        if (trim((string) (json_decode((string) $r['value'], true)['name'] ?? '')) === trim($name)) {
            return (string) $r['r1'];
        }
    }
    return null;
}

/** หา r1 ของรายการเดิมที่ค่าตรงกับเงื่อนไขทุกช่อง (ไม่พบ = null) */
function imp_md_match(string $kind, string $scope, array $where): ?string
{
    foreach (md_rows($kind, null, $scope) as $r) {
        $d = json_decode((string) $r['value'], true) ?: [];
        foreach ($where as $k => $v) {
            if ((string) ($d[$k] ?? '') !== (string) $v) {
                continue 2;
            }
        }
        return (string) $r['r1'];
    }
    return null;
}

/** หา r1 ในรายการ mis_data ตามชื่อ (สร้างใหม่ถ้าไม่มี) */
function imp_md(string $kind, string $name, array $extra = [], string $scope = ''): string
{
    foreach (md_rows($kind, null, $scope) as $r) {
        if (trim((string) (json_decode((string) $r['value'], true)['name'] ?? '')) === trim($name)) {
            return (string) $r['r1'];
        }
    }
    $id = (string) round(microtime(true) * 1000).random_int(10, 99);
    md_set($kind, $id, $scope, '', json_encode(['name' => trim($name)] + $extra, JSON_UNESCAPED_UNICODE));
    return $id;
}

function imp_sex(string $v): ?string
{
    return in_array(trim($v), ['ช', 'ชาย', 'm', 'M', 'ด.ช.', 'นาย'], true) ? 'm' : (in_array(trim($v), ['ญ', 'หญิง', 'f', 'F'], true) ? 'f' : null);
}

/** ปีการศึกษา/ภาคเรียนจากไฟล์ (เว้นว่าง = ภาคเรียนปัจจุบัน) */
function imp_term(string $y, string $t): array
{
    [$cy, $ct] = term();
    $y = trim($y);
    $t = trim($t);
    if ($y === '' && $t === '') {
        return [(int) $cy, (int) $ct];
    }
    $yy = (int) $y;
    if ($yy > 0 && $yy < 2400) {
        $yy += 543;
    }
    if ($yy < 2450 || $yy > 2700) {
        throw new \RuntimeException('ปีการศึกษาไม่ถูกต้อง: '.$y);
    }
    $tt = $t === '' ? (int) $ct : (int) $t;
    if ($tt < 1 || $tt > 3) {
        throw new \RuntimeException('ภาคเรียนไม่ถูกต้อง: '.$t);
    }
    return [$yy, $tt];
}

/** รวมรายวิชาซ้ำ $dup เข้ารายวิชาเดิม $keep (ย้ายนักเรียน/เวลาเรียนที่ยังไม่มี แล้วลบรายวิชาซ้ำ) */
function imp_merge_course(int $dup, int $keep): void
{
    q('UPDATE {grade} SET `course_id`=? WHERE `course_id`=? AND `student_id` NOT IN (SELECT `student_id` FROM (SELECT `student_id` FROM {grade} WHERE `course_id`=?) x)', [$keep, $dup, $keep]);
    q('DELETE FROM {grade} WHERE `course_id`=?', [$dup]);
    q('UPDATE IGNORE {attendance} SET `course_id`=? WHERE `course_id`=?', [$keep, $dup]);
    q('DELETE FROM {attendance} WHERE `course_id`=?', [$dup]);
    q('UPDATE IGNORE {mis_data} SET `r1`=? WHERE `kind`=\'att_hour\' AND `r1`=?', [(string) $keep, (string) $dup]);
    q('UPDATE IGNORE {mis_data} SET `r1`=? WHERE `kind`=\'att_pct\' AND `r1`=?', [(string) $keep, (string) $dup]);
    q('DELETE FROM {mis_data} WHERE `kind` IN (\'att_pct\',\'att_hour\',\'approved\',\'ask\') AND `r1`=?', [(string) $dup]);
    q('DELETE FROM {course} WHERE `id`=?', [$dup]);
}

function imp_course(string $code, int $class = 0, ?array $yt = null): ?array
{
    [$y, $t] = $yt ?? term();
    $c = trim($code);
    // รายวิชาที่ไม่มีรหัสวิชา (เช่น กิจกรรมพัฒนาผู้เรียน) ค้นจากชื่อวิชาแทน
    return $c === '' ? null : (q1('SELECT * FROM {course} WHERE `course_code`=? AND `year`=? AND `term`=?'.($class ? ' AND `class`='.$class : '').' ORDER BY `id` LIMIT 1', [$c, $y, $t])
        ?? q1('SELECT * FROM {course} WHERE `course_code`=\'\' AND `course_name`=? AND `year`=? AND `term`=?'.($class ? ' AND `class`='.$class : '').' ORDER BY `id` LIMIT 1', [$c, $y, $t]));
}

/* ---------------------------------------------------------------- การนำเข้าแต่ละแถว: คืนค่า 'add' | 'update' หรือ throw ข้อความผิดพลาด */

function imp_row(string $set, array $c): string
{
    $c = array_pad($c, 16, '');
    $need = function (string $v, string $label) {
        if (trim($v) === '') {
            throw new \RuntimeException('ไม่มี'.$label);
        }
    };
    switch ($set) {
        case 'rooms':
            [$cls, $room] = $c;
            $need($room, 'ชื่อห้อง');
            $new = false;
            if ($cls !== '' && !imp_class($cls)) {
                cat_save('class', null, trim($cls));
                $new = true;
            }
            if (!array_search(trim($room), cats('room'), true)) {
                cat_save('room', null, trim($room));
                $new = true;
            }
            return $new ? 'add' : 'update';

        case 'students':
            [$code, $title, $fn, $ln, $sex, $cls, $room, $num, $card, $birth, $parent, $pphone, $addr, $nick, $entry, $eyear] = $c;
            $extra = array_filter(['nickname' => trim($nick), 'entry' => trim($entry) !== '' ? imp_md('entry_type', $entry) : '', 'entry_year' => preg_match('/^\d{4}$/', trim($eyear)) ? trim($eyear) : ''], fn($v) => $v !== '');
            $need($code, 'รหัสนักเรียน');
            $s = imp_student($code);
            $cid = imp_class($cls);
            $rid = imp_room($room);
            if ($room !== '' && !$rid) {
                throw new \RuntimeException('ไม่พบห้อง '.$room.' (นำเข้าระดับชั้นและห้องเรียนก่อน)');
            }
            $card = preg_replace('/\D/', '', $card);
            $u = array_filter(['name' => trim($fn) !== '' ? trim($title.$fn.' '.$ln) : null, 'sex' => imp_sex($sex), 'birthday' => imp_date($birth) ?: null, 'id_card' => strlen($card) === 13 ? $card : null], fn($v) => $v !== null);
            if ($s) {
                save_user((int) $s['id'], $u);
                if ($extra) {
                    stinfo_save((int) $s['id'], $extra);
                }
                if ($rid && $rid !== (int) $s['room']) {
                    keep_room_history($s);
                }
                $set = [];
                $p = [];
                foreach (['class' => $cid ?: null, 'room' => $rid ?: null, 'number' => $num !== '' ? (int) $num : null, 'id_card' => $u['id_card'] ?? null, 'parent' => $parent !== '' ? mb_substr($parent, 0, 100) : null,
                    'parent_phone' => $pphone !== '' ? mb_substr($pphone, 0, 32) : null, 'address' => $addr !== '' ? mb_substr($addr, 0, 100) : null] as $k => $v) {
                    if ($v !== null) {
                        $set[] = "`$k`=?";
                        $p[] = $v;
                    }
                }
                if ($set) {
                    q('UPDATE {student} SET '.implode(',', $set).' WHERE `id`=?', array_merge($p, [(int) $s['id']]));
                }
                return 'update';
            }
            // มีบัญชีผู้ใช้รหัสนี้อยู่แล้ว (แต่ยังไม่มีข้อมูลนักเรียน) = ใช้บัญชีเดิม ไม่สร้างใหม่
            $uid = imp_user($code);
            if ($uid && q1('SELECT 1 x FROM {personnel} WHERE `id`=?', [$uid])) {
                throw new \RuntimeException('ชื่อผู้ใช้ '.$code.' เป็นบัญชีบุคลากร');
            }
            if ($uid) {
                save_user($uid, $u);
            } else {
                $need($fn, 'ชื่อ');
                $uid = save_user(0, $u + ['username' => trim($code), 'status' => 0, 'active' => 1], trim($code));
            }
            q('INSERT INTO {student} (`id`,`student_id`,`class`,`room`,`number`,`id_card`,`department`,`parent`,`parent_phone`,`address`) VALUES (?,?,?,?,?,?,0,?,?,?)',
                [$uid, trim($code), $cid, $rid, $num === '' ? null : (int) $num, $u['id_card'] ?? null, mb_substr($parent, 0, 100), mb_substr($pphone, 0, 32), mb_substr($addr, 0, 100)]);
            stinfo_save($uid, $extra + ['status' => 'ศึกษาอยู่', 'entry_year' => (string) cur_term()[0]]);
            return 'add';

        case 'phones':
            [$code, $gm, $gh, $fm, $fh, $mm, $mh] = $c;
            $s = imp_student($code) ?? throw new \RuntimeException('ไม่พบนักเรียน '.$code);
            if (trim($gm) !== '') {
                q('UPDATE {student} SET `parent_phone`=? WHERE `id`=?', [mb_substr(trim($gm), 0, 32), (int) $s['id']]);
            }
            $d = array_filter(['guardian_home' => trim($gh), 'father_mobile' => trim($fm), 'father_home' => trim($fh), 'mother_mobile' => trim($mm), 'mother_home' => trim($mh)], fn($v) => $v !== '');
            if ($d) {
                stinfo_save((int) $s['id'], $d);
            }
            return 'update';

        case 'personnel':
            [$un, $title, $fn, $ln, $sex, $pos, $dep, $phone, $pw] = $c;
            $need($un, 'ชื่อผู้ใช้');
            $id = imp_user($un);
            if ($id && q1('SELECT 1 x FROM {student} WHERE `id`=?', [$id])) {
                throw new \RuntimeException('ชื่อผู้ใช้ '.$un.' เป็นบัญชีนักเรียน');
            }
            if (!$id) {
                $need($fn, 'ชื่อ');
            }
            $u = array_filter(['username' => trim($un), 'name' => trim($fn) !== '' ? trim($title.$fn.' '.$ln) : null, 'sex' => imp_sex($sex), 'phone' => trim($phone) !== '' ? trim($phone) : null], fn($v) => $v !== null);
            $uid = save_user($id, $id ? $u : $u + ['status' => 0, 'active' => 1, 'permission' => ',can_teacher,'], trim($pw) !== '' ? trim($pw) : ($id ? '' : trim($un)));
            $posId = imp_cat('position', $pos);
            $depId = imp_cat('department', $dep);
            if (q1('SELECT 1 x FROM {personnel} WHERE `id`=?', [$uid])) {
                if ($posId || $depId) {
                    q('UPDATE {personnel} SET `position`=IF(?>0,?,`position`), `department`=IF(?>0,?,`department`) WHERE `id`=?', [$posId, $posId, $depId, $depId, $uid]);
                }
            } else {
                q('INSERT INTO {personnel} (`id`,`position`,`department`,`order`,`class`,`room`) VALUES (?,?,?,0,0,0)', [$uid, $posId, $depId]);
            }
            return $id ? 'update' : 'add';

        case 'advisors':
            [$room, $un, $un2] = $c;
            $rid = imp_room($room) ?: throw new \RuntimeException('ไม่พบห้อง '.$room);
            $ids = [];
            foreach ([$un, $un2] as $u) {
                if (trim($u) === '') {
                    continue;
                }
                $uid = imp_user($u);
                if (!$uid || q1('SELECT 1 x FROM {student} WHERE `id`=?', [$uid])) {
                    throw new \RuntimeException('ไม่พบบุคลากร '.$u);
                }
                $ids[] = $uid;
            }
            set_room_advisors($rid, $ids);
            return 'update';

        case 'stroom':
            [$code, $y, $room, $num] = $c;
            $s = imp_student($code) ?? throw new \RuntimeException('ไม่พบนักเรียน '.$code);
            $y = (int) trim($y);
            if ($y < 2400 || $y >= cur_term()[0]) {
                throw new \RuntimeException('ปีการศึกษาต้องเป็นปีที่ผ่านมา (ก่อน '.cur_term()[0].')');
            }
            $rid = imp_room($room) ?: throw new \RuntimeException('ไม่พบห้อง '.$room);
            $had = md_get('stroom', (int) $s['id'], (string) $y) !== null;
            set_room_history((int) $s['id'], $y, $rid, trim($num) === '' ? null : (int) $num);
            return $had ? 'update' : 'add';

        case 'advhist':
            [$y, $room, $un, $un2] = $c;
            $y = (int) trim($y);
            if ($y < 2400 || $y >= cur_term()[0]) {
                throw new \RuntimeException('ปีการศึกษาต้องเป็นปีที่ผ่านมา (ก่อน '.cur_term()[0].')');
            }
            $rid = imp_room($room) ?: throw new \RuntimeException('ไม่พบห้อง '.$room);
            $ids = [];
            foreach ([$un, $un2] as $u) {
                if (trim($u) === '') {
                    continue;
                }
                $uid = imp_person($u);
                if (!$uid) {
                    throw new \RuntimeException('ไม่พบบุคลากร '.$u);
                }
                $ids[] = $uid;
            }
            md_set('adv_hist', $y, $rid, '', $ids ? json_encode(array_values(array_unique($ids))) : null);
            return 'update';

        case 'sstatus':
            [$code, $st, $date, $note] = $c;
            $s = imp_student($code) ?? throw new \RuntimeException('ไม่พบนักเรียน '.$code);
            set_student_status((int) $s['id'], trim($st), imp_date($date), trim($note));
            return 'update';

        case 'courses':
            [$yr, $tm, $code, $name, $cls, $credit, $period, $type, $un] = $c;
            $need($name, 'ชื่อวิชา');
            [$y, $t] = imp_term($yr, $tm);
            $cid = imp_class($cls);
            $typeId = array_search(trim($type), COURSE_TYPES, true) ?: 1;
            $tid = imp_user($un);
            if ($un !== '' && !$tid) {
                throw new \RuntimeException('ไม่พบครู '.$un);
            }
            $v = [mb_substr(trim($name), 0, 50), (int) $tid, $cid, max(0, (int) $period), min(9.9, max(0, (float) $credit)), (int) $typeId];
            $code = mb_substr(trim($code), 0, 20);
            // รายวิชาเดิมที่ไม่มีรหัสวิชา (เช่น กิจกรรมพัฒนาผู้เรียน) จับคู่ด้วยชื่อวิชา
            $blank = q1('SELECT `id` FROM {course} WHERE `course_code`=\'\' AND `course_name`=? AND `class`=? AND `year`=? AND `term`=? ORDER BY `id` LIMIT 1', [$v[0], $cid, $y, $t]);
            $ex = $code === '' ? $blank : q1('SELECT `id` FROM {course} WHERE `course_code`=? AND `class`=? AND `year`=? AND `term`=? ORDER BY `id` LIMIT 1', [$code, $cid, $y, $t]);
            if ($blank && $ex && (int) $ex['id'] !== (int) $blank['id']) {
                // เคยนำเข้าแล้วเกิดรายวิชาซ้ำ = รวมกลับเข้ารายวิชาเดิม
                imp_merge_course((int) $ex['id'], (int) $blank['id']);
            }
            if ($ex = $blank ?: $ex) {
                // ใส่รหัสวิชาให้รายวิชาเดิมที่ยังไม่มีรหัส (ไม่สร้างรายวิชาใหม่)
                q('UPDATE {course} SET `course_name`=?, `course_code`=IF(?<>\'\',?,`course_code`), `teacher_id`=IF(?>0,?,`teacher_id`), `class`=?, `period`=?, `credit`=?, `type`=? WHERE `id`=?', [$v[0], $code, $code, $v[1], $v[1], $v[2], $v[3], $v[4], $v[5], (int) $ex['id']]);
                return 'update';
            }
            q('INSERT INTO {course} (`course_name`,`course_code`,`teacher_id`,`class`,`period`,`credit`,`type`,`year`,`term`) VALUES (?,?,?,?,?,?,?,?,?)', [$v[0], $code, $v[1], $v[2], $v[3], $v[4], $v[5], $y, $t]);
            return 'add';

        case 'enroll':
            [$yr, $tm, $code, $who] = $c;
            $yt = imp_term($yr, $tm);
            $rid = imp_room($who);
            $one = $rid ? null : imp_student($who);
            if (!$rid && !$one) {
                throw new \RuntimeException('ไม่พบห้องหรือนักเรียน '.$who);
            }
            $course = imp_course($code, $rid ? (int) (q1('SELECT `class` FROM {student} WHERE `room`=? LIMIT 1', [$rid])['class'] ?? 0) : (int) $one['class'], $yt) ?? imp_course($code, 0, $yt)
                ?? throw new \RuntimeException('ไม่พบรายวิชา '.$code.' ในภาคเรียน '.$yt[1].'/'.$yt[0]);
            $list = $rid ? q('SELECT S.`id`, S.`number`, S.`room` FROM {student} S JOIN {user} U ON U.`id`=S.`id` WHERE S.`room`=? AND U.`active`=1', [$rid]) : [$one];
            $n = 0;
            foreach ($list as $s) {
                if (!q1('SELECT 1 x FROM {grade} WHERE `course_id`=? AND `student_id`=?', [(int) $course['id'], (int) $s['id']])) {
                    q('INSERT INTO {grade} (`student_id`,`course_id`,`number`,`room`,`type`) VALUES (?,?,?,?,1)', [(int) $s['id'], (int) $course['id'], $s['number'], (int) $s['room']]);
                    $n++;
                }
            }
            return $n ? 'add' : 'update';

        case 'scores':
            [$yr, $tm, $code, $sc, $mid, $fin, $g, $cname, $credit, $ccls, $ctype] = $c;
            if (trim($code) === '' && trim($cname) === '') {
                throw new \RuntimeException('ไม่มีรหัสวิชาหรือชื่อวิชา');
            }
            $yt = imp_term($yr, $tm);
            $s = imp_student($sc) ?? throw new \RuntimeException('ไม่พบนักเรียน '.$sc);
            $cc = imp_class($ccls);
            $ckey = trim($code) !== '' ? $code : $cname;
            $course = imp_course($ckey, $cc ?: (int) $s['class'], $yt) ?? imp_course($ckey, 0, $yt)
                ?? (trim($cname) !== '' ? imp_course($cname, $cc ?: (int) $s['class'], $yt) : null);
            if (!$course) {
                if (trim($cname) === '') {
                    throw new \RuntimeException('ไม่พบรายวิชา '.$code.' ในภาคเรียน '.$yt[1].'/'.$yt[0].' (กรอกชื่อวิชาเพื่อให้สร้างรายวิชาอัตโนมัติ)');
                }
                q('INSERT INTO {course} (`course_name`,`course_code`,`teacher_id`,`class`,`period`,`credit`,`type`,`year`,`term`) VALUES (?,?,0,?,0,?,?,?,?)',
                    [mb_substr(trim($cname), 0, 50), mb_substr(trim($code), 0, 20), $cc ?: (int) $s['class'], min(9.9, max(0, (float) $credit)), (int) (array_search(trim($ctype), COURSE_TYPES, true) ?: 1), $yt[0], $yt[1]]);
                $course = imp_course($ckey, $cc ?: (int) $s['class'], $yt);
            }
            // ไม่ระบุเกรด: คำนวณเฉพาะเมื่อมีคะแนนทั้งสองช่อง (ยังสอบไม่ครบ = ยังไม่มีเกรด)
            $g = trim($g) !== '' ? trim($g) : ((trim($mid) === '' || trim($fin) === '') ? null : grade_of((int) $mid + (int) $fin));
            $mid = trim($mid) === '' ? null : (int) $mid;
            $fin = trim($fin) === '' ? null : (int) $fin;
            if ($ex = q1('SELECT `id` FROM {grade} WHERE `student_id`=? AND `course_id`=?', [(int) $s['id'], (int) $course['id']])) {
                q('UPDATE {grade} SET `midterm`=?, `final`=?, `grade`=? WHERE `id`=?', [$mid, $fin, $g, (int) $ex['id']]);
                return 'update';
            }
            q('INSERT INTO {grade} (`student_id`,`course_id`,`number`,`room`,`type`,`midterm`,`final`,`grade`) VALUES (?,?,?,?,0,?,?,?)', [(int) $s['id'], (int) $course['id'], (int) $s['number'], (int) $s['room'], $mid, $fin, $g]);
            return 'add';

        case 'dev_act':
            [$code, $name, $type, $plan, $req, $cls, $term, $hours, $un] = $c;
            $need($name, 'ชื่อกิจกรรม');
            $types = [1 => 'แนะแนว', 2 => 'ลูกเสือ', 3 => 'ชุมนุม', 4 => 'สังคม'];
            $ty = isset(ACT_TYPES[trim($type)]) ? trim($type) : ($types[act_rank($type !== '' ? $type : $name)] ?? (str_contains($type.$name, 'นักเรียน') ? 'นักเรียน' : ''));
            if ($ty === '') {
                throw new \RuntimeException('ประเภทไม่ถูกต้อง (ลูกเสือ/แนะแนว/ชุมนุม/สังคม/นักเรียน)');
            }
            $ids = [];
            foreach (preg_split('/[,\/;|]+|\s{2,}/u', trim($cls)) as $x) {
                if (trim($x) === '') {
                    continue;
                }
                $cid = imp_class($x);
                if (!$cid) {
                    throw new \RuntimeException('ไม่พบระดับชั้น "'.trim($x).'"');
                }
                $ids[] = $cid;
            }
            $term = str_replace([' ', 'ทั้งปี'], ['', '1-2'], tt_ar(trim($term)));
            $term = in_array($term, ['1', '2', '1-2'], true) ? $term : ($term === '' ? '1-2' : throw new \RuntimeException('ภาคเรียนต้องเป็น 1, 2 หรือ 1-2'));
            $d = ['code' => mb_substr(trim($code), 0, 20), 'name' => mb_substr(trim($name), 0, 150), 'type' => $ty, 'plan' => trim($plan) === 'รายปี' ? 'รายปี' : 'รายภาค',
                'req' => str_contains($req, 'เลือก') ? 'เลือกเสรี' : 'บังคับ', 'class' => implode(',', $ids), 'term' => $term, 'hours' => (string) max(0, (int) tt_ar($hours)), 'teacher' => (string) (imp_user($un) ?: '')];
            $key = fn(array $x) => ((string) ($x['code'] ?? '') !== '' ? 'c:'.$x['code'] : 'n:'.trim((string) ($x['name'] ?? ''))).'|'.implode(',', act_classes($x)).'|'.($x['term'] ?? '');
            foreach (md_rows('dev_act') as $r) {
                $old = json_decode((string) $r['value'], true) ?: [];
                if ($key($old) === $key($d)) {
                    md_set('dev_act', (string) $r['r1'], '', '', json_encode($d + $old, JSON_UNESCAPED_UNICODE));
                    return 'upd';
                }
            }
            static $seq = 0;
            md_set('dev_act', (string) ((int) round(microtime(true) * 1000) + ++$seq), '', '', json_encode($d, JSON_UNESCAPED_UNICODE));
            return 'add';

        case 'clubs':
            [$name, $un, $place, $seats, $cls] = $c;
            $need($name, 'ชื่อชุมนุม');
            $had = imp_md_find('club', $name, yt()) !== null;
            $id = imp_md('club', $name, [], yt());
            $d = json_decode((string) md_get('club', $id, yt()), true) ?: [];
            $d = ['name' => trim($name), 'teacher' => (string) (imp_user($un) ?: ($d['teacher'] ?? '')), 'place' => trim($place), 'seats' => trim($seats), 'class' => (string) imp_class($cls), 'detail' => $d['detail'] ?? ''];
            md_set('club', $id, yt(), '', json_encode($d, JSON_UNESCAPED_UNICODE));
            return $had ? 'update' : 'add';

        case 'behavior':
            [$code, $date, $rule, $pts, $detail] = $c;
            $s = imp_student($code) ?? throw new \RuntimeException('ไม่พบนักเรียน '.$code);
            $need($rule, 'พฤติกรรม');
            $rid = imp_md('sa_rule', $rule, ['points' => trim($pts), 'level' => '']);
            $d = imp_date($date) ?: date('Y-m-d');
            // นักเรียน + วันที่ + พฤติกรรมเดิม = ปรับปรุงรายการเดิม
            $key = imp_md_match('sa_bad', yt(), ['student' => (string) $s['id'], 'date' => $d, 'rule' => $rid]);
            $old = $key !== null ? (json_decode((string) md_get('sa_bad', $key, yt()), true) ?: []) : [];
            md_set('sa_bad', $key ?? (string) round(microtime(true) * 1000).random_int(10, 99), yt(), '', json_encode(['student' => (string) $s['id'], 'date' => $d, 'rule' => $rid,
                'points' => trim($pts), 'punish' => $old['punish'] ?? '', 'detail' => trim($detail) !== '' ? trim($detail) : ($old['detail'] ?? '')] + $old, JSON_UNESCAPED_UNICODE));
            return $key !== null ? 'update' : 'add';

        case 'scholar':
            [$code, $fund, $amount, $date] = $c;
            $s = imp_student($code) ?? throw new \RuntimeException('ไม่พบนักเรียน '.$code);
            $need($fund, 'ชื่อทุน');
            $fid = imp_md('sa_fund', $fund, ['sponsor' => '', 'amount' => trim($amount), 'count' => '', 'condition' => '']);
            $had = md_get('sa_fund_student', 'i'.(int) $s['id'].'_'.$fid, yt()) !== null;
            md_set('sa_fund_student', 'i'.(int) $s['id'].'_'.$fid, yt(), '', json_encode(['student' => (string) $s['id'], 'fund' => $fid, 'date' => imp_date($date) ?: date('Y-m-d'), 'amount' => trim($amount), 'note' => 'นำเข้าจากไฟล์'], JSON_UNESCAPED_UNICODE));
            return $had ? 'update' : 'add';

        case 'leave':
            [$un, $type, $from, $to, $days, $note] = $c;
            $uid = imp_user($un) ?: throw new \RuntimeException('ไม่พบบุคลากร '.$un);
            $tk = array_search(trim($type), LEAVE_TYPES, true) ?: (isset(LEAVE_TYPES[trim($type)]) ? trim($type) : 'other');
            $f = imp_date($from) ?: throw new \RuntimeException('วันที่ไม่ถูกต้อง: '.$from);
            // บุคลากร + ประเภทการลา + วันเริ่มลาเดิม = ปรับปรุงรายการเดิม
            $key = imp_md_match('leave', yt(), ['person' => (string) $uid, 'type' => $tk, 'from' => $f]);
            $old = $key !== null ? (json_decode((string) md_get('leave', $key, yt()), true) ?: []) : [];
            md_set('leave', $key ?? (string) round(microtime(true) * 1000).random_int(10, 99), yt(), '', json_encode(['person' => (string) $uid, 'type' => $tk, 'from' => $f, 'to' => imp_date($to) ?: $f, 'days' => trim($days) ?: '1',
                'note' => trim($note) !== '' ? trim($note) : ($old['note'] ?? '')] + $old, JSON_UNESCAPED_UNICODE));
            return $key !== null ? 'update' : 'add';

        case 'holidays':
            [$date, $name] = $c;
            $d = imp_date($date) ?: throw new \RuntimeException('วันที่ไม่ถูกต้อง: '.$date);
            // วันที่เดิม (รวมรายการที่เพิ่มจากหน้าปฏิทิน) = ปรับปรุงรายการเดิม
            $key = md_get('workdays', 'd'.$d) !== null ? 'd'.$d : (imp_md_match('workdays', '', ['date' => $d, 'type' => 'หยุด']) ?? 'd'.$d);
            $had = md_get('workdays', $key) !== null;
            md_set('workdays', $key, '', '', json_encode(['date' => $d, 'type' => 'หยุด', 'name' => trim($name)], JSON_UNESCAPED_UNICODE));
            return $had ? 'update' : 'add';

        case 'fees':
            [$name, $cls, $amount, $grp] = $c;
            $need($name, 'รายการ');
            $cid = imp_class($cls);
            if (trim($cls) !== '' && !$cid) {
                throw new \RuntimeException('ไม่พบระดับชั้น '.$cls);
            }
            // รายการ + ระดับชั้นเดิม (รวมรายการที่เพิ่มจากหน้าค่าบำรุง) = ปรับปรุงรายการเดิม
            $key = 'f'.md5(trim($name).'|'.$cid);
            if (md_get('fee_item', $key, yt()) === null) {
                $key = imp_md_match('fee_item', yt(), ['name' => trim($name), 'class' => (string) $cid]) ?? $key;
            }
            $had = md_get('fee_item', $key, yt()) !== null;
            md_set('fee_item', $key, yt(), '', json_encode(['name' => trim($name), 'class' => (string) $cid, 'amount' => (string) (float) str_replace(',', '', $amount),
                'group' => mb_strpos($grp, 'สพฐ') !== false ? 'obec' : 'school'], JSON_UNESCAPED_UNICODE));
            return $had ? 'update' : 'add';

        case 'payments':
            [$code, $amount, $date, $method, $book, $no, $ref] = $c;
            $s = imp_student($code) ?? throw new \RuntimeException('ไม่พบนักเรียน '.$code);
            $had = md_get('pay', (int) $s['id'], yt()) !== null;
            $m = mb_strpos($method, 'ธนาคาร') !== false ? 'bank' : (mb_strpos($method, 'โอน') !== false ? 'transfer' : 'cash');
            pay_record((int) $s['id'], (float) str_replace(',', '', $amount), imp_date($date) ?: date('Y-m-d'), $m, mb_substr(trim($book), 0, 20), mb_substr(trim($no), 0, 20), mb_substr(trim($ref), 0, 40));
            return $had ? 'update' : 'add';
    }
    throw new \RuntimeException('ไม่รู้จักชุดข้อมูล');
}

/* ---------------------------------------------------------------- ส่งออกข้อมูลเดิม (คอลัมน์เดียวกับไฟล์นำเข้า แก้แล้วนำเข้ากลับได้) */

function exp_date(?string $iso): string
{
    $iso = (string) $iso;
    return preg_match('/^\d{4}-\d{2}-\d{2}/', $iso) && substr($iso, 0, 4) !== '0000' ? iso_to_be(substr($iso, 0, 10)) : '';
}

function exp_sex(?string $v): string
{
    return $v === 'm' ? 'ช' : ($v === 'f' ? 'ญ' : '');
}

/** แถวข้อมูลเดิมของชุดข้อมูล (ไม่รวมหัวตาราง) / $year: รายวิชา-ลงทะเบียน-ผลการเรียน 0 = ทุกปีการศึกษา */
function imp_export(string $set, int $year = 0): array
{
    $o = [];
    $yw = $year ? ' C.`year`='.$year : ' 1=1';
    $codes = null;
    $code = function (int $sid) use (&$codes): string {
        if ($codes === null) {
            $codes = array_column(q('SELECT `id`, `student_id` FROM {student}'), 'student_id', 'id');
        }
        return (string) ($codes[$sid] ?? '');
    };
    $uname = function (int $uid): string {
        static $u = null;
        $u ??= array_column(q('SELECT `id`, `username` FROM {user}'), 'username', 'id');
        return (string) ($u[$uid] ?? '');
    };
    $stu = fn() => q('SELECT S.*, U.`name`, U.`sex`, U.`birthday` FROM {student} S JOIN {user} U ON U.`id`=S.`id` WHERE U.`active`=1 ORDER BY S.`class`, S.`room`, S.`number`, S.`student_id`');
    switch ($set) {
        case 'rooms':
            foreach (rooms_by_class() as $cid => $rooms) {
                foreach ($rooms as $rid => $rn) {
                    $o[] = [$cid ? class_short($cid) : '', $rn];
                }
            }
            break;

        case 'students':
            $info = stinfo_all();
            $entry = md_options('entry_type', 'name');
            foreach ($stu() as $s) {
                [$pre, $fn, $ln] = split_name((string) $s['name']);
                $d = $info[(int) $s['id']] ?? [];
                $o[] = [$s['student_id'], $pre, $fn, $ln, exp_sex($s['sex']), $s['class'] ? class_short($s['class']) : '', $s['room'] ? room_short($s['room']) : '', (string) ($s['number'] ?? ''),
                    (string) ($s['id_card'] ?? ''), exp_date($s['birthday'] ?? ''), (string) ($s['parent'] ?? ''), (string) ($s['parent_phone'] ?? ''), (string) ($s['address'] ?? ''),
                    (string) ($d['nickname'] ?? ''), (string) ($entry[$d['entry'] ?? ''] ?? ''), (string) ($d['entry_year'] ?? '')];
            }
            break;

        case 'phones':
            $info = stinfo_all();
            foreach ($stu() as $s) {
                $d = $info[(int) $s['id']] ?? [];
                $o[] = [$s['student_id'], (string) ($s['parent_phone'] ?? ''), (string) ($d['guardian_home'] ?? ''), (string) ($d['father_mobile'] ?? ''), (string) ($d['father_home'] ?? ''), (string) ($d['mother_mobile'] ?? ''), (string) ($d['mother_home'] ?? '')];
            }
            break;

        case 'personnel':
            $ph = array_column(q('SELECT `id`, `phone`, `sex` FROM {user}'), null, 'id');
            foreach (personnel_rows() as $p) {
                [$pre, $fn, $ln] = split_name((string) $p['name']);
                $o[] = [$p['username'], $pre, $fn, $ln, exp_sex($ph[$p['id']]['sex'] ?? null), $p['position'] ? cat('position', $p['position'], '') : '', $p['department'] ? cat('department', $p['department'], '') : '', (string) ($ph[$p['id']]['phone'] ?? ''), ''];
            }
            break;

        case 'advisors':
            $adv = room_advisors();
            foreach (rooms_by_class() as $cid => $rooms) {
                foreach ($rooms as $rid => $rn) {
                    $a = $adv[$rid] ?? [];
                    $o[] = [$rn, isset($a[0]) ? $uname($a[0]) : '', isset($a[1]) ? $uname($a[1]) : ''];
                }
            }
            break;

        case 'stroom':
            $years = array_map('intval', array_column(q('SELECT DISTINCT `r2` y FROM {mis_data} WHERE `kind`=?', ['stroom']), 'y'));
            foreach (q('SELECT DISTINCT `year` FROM {course} WHERE `year`<?', [cur_term()[0]]) as $r) {
                $years[] = (int) $r['year'];
            }
            $years = array_unique(array_filter($years, fn($v) => $v >= 2400 && $v < cur_term()[0]));
            sort($years);
            foreach ($years as $yy) {
                $rows = year_rooms($yy);
                uasort($rows, fn($a, $b) => [$a['room'], (int) $a['number']] <=> [$b['room'], (int) $b['number']]);
                foreach ($rows as $sid => $d) {
                    if ($code($sid) !== '' && $d['room']) {
                        $o[] = [$code($sid), (string) $yy, class_room_short($d['class'], $d['room']), (string) ($d['number'] ?? '')];
                    }
                }
            }
            break;

        case 'advhist':
            $rows = md_rows('adv_hist');
            usort($rows, fn($a, $b) => [(int) $a['r1'], (int) $a['r2']] <=> [(int) $b['r1'], (int) $b['r2']]);
            foreach ($rows as $r) {
                if ((int) $r['r1'] >= cur_term()[0]) {
                    continue;
                }
                $a = array_values(json_decode((string) $r['value'], true) ?: []);
                $o[] = [(string) $r['r1'], class_room_short(room_class((int) $r['r2']), (int) $r['r2']), isset($a[0]) ? $uname((int) $a[0]) : '', isset($a[1]) ? $uname((int) $a[1]) : ''];
            }
            break;

        case 'sstatus':
            $st = student_status();
            foreach (q('SELECT S.`id`, S.`student_id` FROM {student} S ORDER BY S.`class`, S.`room`, S.`number`, S.`student_id`') as $s) {
                $d = $st[(int) $s['id']] ?? ['status' => 'ศึกษาอยู่', 'date' => '', 'note' => ''];
                $o[] = [$s['student_id'], $d['status'] ?: 'ศึกษาอยู่', exp_date($d['date'] ?? ''), (string) ($d['note'] ?? '')];
            }
            break;

        case 'courses':
            foreach (q('SELECT * FROM {course} C WHERE'.$yw.' ORDER BY C.`year`, C.`term`, C.`class`, C.`type`, C.`course_code`') as $c) {
                $o[] = [$c['year'], $c['term'], $c['course_code'], $c['course_name'], $c['class'] ? class_short($c['class']) : '', (string) (float) $c['credit'], (string) (int) $c['period'], COURSE_TYPES[(int) $c['type']] ?? 'พื้นฐาน', $uname((int) $c['teacher_id'])];
            }
            break;

        case 'enroll':
            foreach (q('SELECT C.`year`, C.`term`, IF(C.`course_code`=\'\', C.`course_name`, C.`course_code`) course_code, S.`student_id` FROM {grade} G JOIN {course} C ON C.`id`=G.`course_id` JOIN {student} S ON S.`id`=G.`student_id` WHERE'.$yw.' ORDER BY C.`year`, C.`term`, C.`class`, C.`course_code`, G.`room`, G.`number`, S.`student_id`') as $r) {
                $o[] = [$r['year'], $r['term'], $r['course_code'], $r['student_id']];
            }
            break;

        case 'scores':
            foreach (q('SELECT C.`year`, C.`term`, C.`course_code`, C.`course_name`, C.`credit`, C.`class`, C.`type`, S.`student_id`, G.`midterm`, G.`final`, G.`grade` FROM {grade} G JOIN {course} C ON C.`id`=G.`course_id` JOIN {student} S ON S.`id`=G.`student_id` WHERE'.$yw.' ORDER BY C.`year`, C.`term`, C.`class`, C.`course_code`, G.`room`, G.`number`, S.`student_id`') as $r) {
                $o[] = [$r['year'], $r['term'], $r['course_code'], $r['student_id'], (string) ($r['midterm'] ?? ''), (string) ($r['final'] ?? ''), (string) ($r['grade'] ?? ''), $r['course_name'], (string) (float) $r['credit'], $r['class'] ? class_short($r['class']) : '', COURSE_TYPES[(int) $r['type']] ?? 'พื้นฐาน'];
            }
            break;

        case 'dev_act':
            foreach (act_catalog() as $d) {
                $o[] = [(string) ($d['code'] ?? ''), (string) ($d['name'] ?? ''), (string) ($d['type'] ?? ''), (string) ($d['plan'] ?? ''), (string) ($d['req'] ?? ''),
                    implode(',', array_map('class_short', act_classes($d))), (string) ($d['term'] ?? ''), (string) ($d['hours'] ?? ''), $uname((int) ($d['teacher'] ?? 0))];
            }
            break;

        case 'clubs':
            foreach (md_rows('club', null, yt()) as $r) {
                $d = json_decode((string) $r['value'], true) ?: [];
                $o[] = [(string) ($d['name'] ?? ''), $uname((int) ($d['teacher'] ?? 0)), (string) ($d['place'] ?? ''), (string) ($d['seats'] ?? ''), (int) ($d['class'] ?? 0) ? class_short($d['class']) : ''];
            }
            break;

        case 'behavior':
            $rules = md_options('sa_rule', 'name');
            foreach (md_rows('sa_bad', null, yt()) as $r) {
                $d = json_decode((string) $r['value'], true) ?: [];
                $o[] = [$code((int) ($d['student'] ?? 0)), exp_date($d['date'] ?? ''), (string) ($rules[$d['rule'] ?? ''] ?? ''), (string) ($d['points'] ?? ''), (string) ($d['detail'] ?? '')];
            }
            break;

        case 'scholar':
            $funds = md_options('sa_fund', 'name');
            foreach (md_rows('sa_fund_student', null, yt()) as $r) {
                $d = json_decode((string) $r['value'], true) ?: [];
                $o[] = [$code((int) ($d['student'] ?? 0)), (string) ($funds[$d['fund'] ?? ''] ?? ''), (string) ($d['amount'] ?? ''), exp_date($d['date'] ?? '')];
            }
            break;

        case 'leave':
            foreach (md_rows('leave', null, yt()) as $r) {
                $d = json_decode((string) $r['value'], true) ?: [];
                $o[] = [$uname((int) ($d['person'] ?? 0)), LEAVE_TYPES[$d['type'] ?? ''] ?? (string) ($d['type'] ?? ''), exp_date($d['from'] ?? ''), exp_date($d['to'] ?? ''), (string) ($d['days'] ?? ''), (string) ($d['note'] ?? '')];
            }
            break;

        case 'holidays':
            foreach (md_rows('workdays') as $r) {
                $d = json_decode((string) $r['value'], true) ?: [];
                if (($d['type'] ?? '') === 'หยุด') {
                    $o[] = [exp_date($d['date'] ?? ''), (string) ($d['name'] ?? ''), $d['date'] ?? ''];
                }
            }
            usort($o, fn($a, $b) => strcmp($a[2], $b[2]));
            $o = array_map(fn($a) => [$a[0], $a[1]], $o);
            break;

        case 'fees':
            foreach (md_rows('fee_item', null, yt()) as $r) {
                $d = json_decode((string) $r['value'], true) ?: [];
                $o[] = [(string) ($d['name'] ?? ''), (int) ($d['class'] ?? 0) ? class_short($d['class']) : '', (string) ($d['amount'] ?? ''), ($d['group'] ?? 'school') === 'obec' ? 'สพฐ.' : 'โรงเรียน'];
            }
            break;

        case 'payments':
            foreach (md_rows('pay', null, yt()) as $r) {
                $d = json_decode((string) $r['value'], true) ?: [];
                $m = ['cash' => 'เงินสด', 'bank' => 'ธนาคาร', 'transfer' => 'โอน'][$d['method'] ?? ''] ?? 'เงินสด';
                $o[] = [$code((int) $r['r1']), (string) ($d['amount'] ?? ''), exp_date($d['date'] ?? ''), $m, (string) ($d['book'] ?? ''), (string) ($d['no'] ?? ''), (string) ($d['ref'] ?? '')];
            }
            break;
    }
    return $o;
}

/* ---------------------------------------------------------------- หน้า */

function adm_csv_import(bool $post)
{
    $sets = import_sets();
    $mine = user_modules();
    $sets = array_filter($sets, fn($s) => in_array($s[1], $mine, true));
    $key = (string) ($_GET['set'] ?? $_POST['set'] ?? '');

    // ดาวน์โหลดไฟล์ตัวอย่าง (UTF-8 BOM ให้ Excel อ่านภาษาไทยได้)
    if (isset($_GET['tpl']) && isset($sets[$_GET['tpl']])) {
        $cols = $sets[$_GET['tpl']][2];
        $line = fn($a) => implode(',', array_map(fn($v) => '"'.str_replace('"', '""', (string) $v).'"', $a))."\r\n";
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="import_'.$_GET['tpl'].'.csv"');
        header('Cache-Control: no-store');
        echo "\xEF\xBB\xBF".$line(array_keys($cols)).$line(array_values($cols));
        return null;
    }

    // ดาวน์โหลดข้อมูลเดิมในระบบ (หัวคอลัมน์เดียวกับไฟล์นำเข้า แก้ไขแล้วนำเข้ากลับได้)
    if (isset($_GET['export']) && isset($sets[$_GET['export']])) {
        $k = (string) $_GET['export'];
        $line = fn($a) => implode(',', array_map(fn($v) => '"'.str_replace('"', '""', (string) $v).'"', $a))."\r\n";
        $out = "\xEF\xBB\xBF".$line(array_keys($sets[$k][2]));
        foreach (imp_export($k, (int) ($_GET['y'] ?? 0)) as $r) {
            $out .= $line($r);
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="data_'.$k.((int) ($_GET['y'] ?? 0) ? '_'.(int) $_GET['y'] : '').'_'.date('Ymd').'.csv"');
        header('Cache-Control: no-store');
        echo $out;
        return null;
    }

    $result = '';
    if ($post && isset($sets[$key])) {
        $headers = array_keys($sets[$key][2]);
        [$rows, $ferr] = upload_rows('csv');
        $add = $upd = 0;
        $errs = [];
        if ($key === 'dev_act' && $rows && !empty($_POST['replace'])) {
            act_migrate(); // ให้การแทนที่รายการครั้งเดียวทำไปก่อน จะได้ไม่ทับรายการที่นำเข้า
            $old = array_map(fn($r) => [$r['r1'], $r['r2'], $r['value']], md_rows('dev_act'));
            md_set('cfg', 'dev_act_bak_csv', '', '', json_encode(['at' => date('Y-m-d H:i'), 'rows' => $old], JSON_UNESCAPED_UNICODE));
            q('DELETE FROM {mis_data} WHERE `kind`=?', ['dev_act']);
        }
        // กิจกรรมพัฒนาผู้เรียน: รับไฟล์ที่มีคอลัมน์ลำดับ (#) นำหน้า เช่น คัดลอกจากหน้ารายการกิจกรรม
        $shift = $key === 'dev_act' && $rows && in_array(trim((string) ($rows[0][0] ?? '')), ['#', 'ลำดับ', 'ที่', 'ลำดับที่'], true) ? 1 : 0;
        foreach ($rows as $i => $r) {
            $r = $shift ? array_slice($r, $shift) : $r;
            // ข้ามแถวหัวตาราง
            if ($i === 0 && (trim((string) ($r[0] ?? '')) === $headers[0] || ($key === 'dev_act' && str_starts_with(trim((string) ($r[0] ?? '')), 'รหัส')))) {
                continue;
            }
            if (!array_filter($r, fn($v) => trim((string) $v) !== '')) {
                continue;
            }
            try {
                imp_row($key, array_map(fn($v) => trim((string) $v), $r)) === 'add' ? $add++ : $upd++;
            } catch (\Throwable $e) {
                $errs[] = [$i + 1, implode(', ', array_slice($r, 0, 3)), $e instanceof \RuntimeException ? $e->getMessage() : 'บันทึกไม่ได้'];
            }
        }
        if (!$rows) {
            $result = msg_box(h($ferr), false);
        } else {
            auto_enroll_dirty();
            if ($key === 'dev_act') {
                act_sync_courses();
            }
            if (in_array($key, ['scores', 'enroll', 'stroom'], true)) {
                sync_hist_grade_rooms(); // ปีที่ผ่านมา: ใช้ห้องตามประวัติห้องเรียน
            }
            $result = msg_box('นำเข้า "'.h($sets[$key][0]).'" เรียบร้อย: เพิ่มใหม่ '.$add.' รายการ, ปรับปรุง '.$upd.' รายการ'.($errs ? ', <b style="color:#C0392B">ผิดพลาด '.count($errs).' แถว</b>' : ''), !$errs);
            if ($errs) {
                $er = '';
                foreach (array_slice($errs, 0, 200) as $j => [$line, $data, $msg]) {
                    $er .= zrow([$line, h($data), '<span style="color:#C0392B">'.h($msg).'</span>'], $j);
                }
                $result .= list_table('แถวที่นำเข้าไม่ได้', ['แถวที่', 'ข้อมูล', 'สาเหตุ'], $er).'<div style="height:10px"></div>';
            }
        }
    }

    $mods = admin_modules();
    // ตัวเลือกปีการศึกษาสำหรับดาวน์โหลดรายวิชา/ลงทะเบียน/ผลการเรียน (ค่าเริ่มต้น = ทุกปี)
    $yopt = '<option value="">ทุกปีการศึกษา</option>';
    foreach (q('SELECT DISTINCT `year` FROM {course} ORDER BY `year` DESC') as $r) {
        $yopt .= '<option value="'.(int) $r['year'].'">ปี '.(int) $r['year'].'</option>';
    }
    $rows = '';
    $i = 0;
    foreach ($sets as $k => [$label, $mod, $cols, $note]) {
        $rows .= zrow([++$i, '<a id="'.$k.'"></a><b>'.h($label).'</b><br><span class="gray_12">'.h($mods[$mod][3] ?? $mods[$mod][0]).'</span>', '<span style="font-size:11px">'.h(implode(', ', array_keys($cols))).'</span><br><span class="gray_12" style="font-size:11px">'.h($note).'</span>',
            ['<a href="'.a_url('csv_import', '&tpl='.$k).'"><i class="fa fa-download"></i> ไฟล์ตัวอย่าง</a><br>'.(in_array($k, ['courses', 'enroll', 'scores'], true) ? '<select style="font-size:11px;height:20px;margin:2px 0" onchange="var a=this.parentNode.querySelector(\'a.exp\');a.href=a.href.replace(/&y=\\d*/,\'\')+(this.value?\'&y=\'+this.value:\'\')">'.$yopt.'</select><br>' : '').'<a class="exp" href="'.a_url('csv_import', '&export='.$k).'" style="color:#1E8449"><i class="fa fa-download"></i> ข้อมูลเดิมในระบบ</a>', ' align="center" style="white-space:nowrap"'],
            ['<form method="post" enctype="multipart/form-data" action="'.h(a_url('csv_import', '&set='.$k)).'" style="margin:0;white-space:nowrap"><input type="hidden" name="set" value="'.$k.'"/>'
                .'<input type="file" name="csv" accept=".xlsx,.csv,.txt" required style="width:190px;font-size:11px"/> <input type="submit" value="นำเข้า" class="general radius" style="height:24px"/>'
                .($k === 'dev_act' ? '<br><label style="font-size:11px;color:#C0392B"><input type="checkbox" name="replace" value="1" onclick="return !this.checked||confirm(\'ลบรายการกิจกรรมพัฒนาผู้เรียนเดิมทั้งหมด แล้วใช้รายการจากไฟล์แทน?\')"/> ลบรายการเดิมทั้งหมดก่อน (แทนที่)</label>' : '').'</form>', ' align="center"']], $i);
    }
    $help = '<p style="width:983px;margin:0 auto 8px;text-align:left" class="gray_12">ขั้นตอน: 1) ดาวน์โหลดไฟล์ตัวอย่าง 2) กรอกข้อมูลใน Excel ตามหัวคอลัมน์ (ลบแถวตัวอย่างออก) 3) บันทึกเป็น Excel (.xlsx) หรือ CSV (UTF-8) 4) เลือกไฟล์แล้วกด "นำเข้า"<br>'
        .'แก้ไขข้อมูลเดิม: กด "ข้อมูลเดิมในระบบ" เพื่อดาวน์โหลดข้อมูลที่มีอยู่ (รายวิชา/ลงทะเบียน/ผลการเรียน ได้ทุกปีการศึกษา หรือเลือกเฉพาะปี / ชุมนุม/พฤติกรรม/ทุน/การลา/ค่าบำรุง/การชำระเงิน เป็นของภาคเรียนที่เลือกดู '.yt().' — เปลี่ยนภาคเรียนด้านบนเพื่อดาวน์โหลดภาคอื่น) แก้ไขใน Excel แล้วนำเข้ากลับ — รหัสผ่านบุคลากรเว้นว่างไว้ (ไม่เปลี่ยนรหัสผ่านเดิม)<br>'
        .'วันที่ใช้รูปแบบ วว/ดด/ปปปป (พ.ศ.) / ระดับชั้นใช้ชื่อเต็มหรือชื่อย่อ เช่น ม.1 / ห้องใช้ชื่อห้อง เช่น 1/1 / ข้อมูลที่มีอยู่แล้วจะถูกปรับปรุง ไม่สร้างซ้ำ</p>';
    return ['นำเข้าข้อมูลจากไฟล์ CSV', $result.$help.list_table('ชุดข้อมูลที่นำเข้าได้', ['#', 'ข้อมูล', 'คอลัมน์ในไฟล์', ['ตัวอย่าง', ' style="text-align:center"'], ['นำเข้าไฟล์', ' style="text-align:center"']], $rows, count($sets).' ชุดข้อมูล')];
}
