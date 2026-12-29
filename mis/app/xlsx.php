<?php
/**
 * mis/app/xlsx.php
 * อ่าน/สร้างไฟล์ Excel (.xlsx) อย่างง่าย ไม่ใช้ไลบรารีภายนอก (แผ่นงานแรก ข้อความ/ตัวเลข/วันที่)
 */

/** ไฟล์ในซิป [ชื่อ => เนื้อหา] เฉพาะที่ชื่อตรง $want (จำกัดขนาดหลังคลาย กันไฟล์ซิประเบิด) */
function xlsx_unzip(string $bin, string $want, int $max = 60000000): array
{
    $e = strrpos($bin, "PK\x05\x06");
    if ($e === false || strlen($bin) < $e + 22) {
        return [];
    }
    $h = unpack('vn/Vsize/Voff', substr($bin, $e + 10, 10));
    $o = [];
    $p = $h['off'];
    for ($i = 0; $i < $h['n'] && substr($bin, $p, 4) === "PK\x01\x02"; $i++) {
        $c = unpack('vmethod', substr($bin, $p + 10, 2)) + unpack('Vcsize/Vsize/vnl/vxl/vcl', substr($bin, $p + 20, 14)) + unpack('Vlo', substr($bin, $p + 42, 4));
        $name = substr($bin, $p + 46, $c['nl']);
        $p += 46 + $c['nl'] + $c['xl'] + $c['cl'];
        if (!preg_match($want, $name)) {
            continue;
        }
        $l = @unpack('vnl/vxl', substr($bin, $c['lo'] + 26, 4));
        if (!$l || ($max -= $c['size']) < 0) {
            return [];
        }
        $raw = substr($bin, $c['lo'] + 30 + $l['nl'] + $l['xl'], $c['csize']);
        $d = $c['method'] === 8 ? @gzinflate($raw, $c['size'] + 1) : ($c['method'] === 0 ? $raw : false);
        if ($d === false) {
            return [];
        }
        $o[$name] = $d;
    }
    return $o;
}

function xlsx_xml(?string $s): ?\SimpleXMLElement
{
    if ($s === null || $s === '' || stripos($s, '<!DOCTYPE') !== false) {
        return null;
    }
    $x = @simplexml_load_string($s, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
    return $x === false ? null : $x;
}

/** เลขวันที่ของ Excel -> วว/ดด/ปปปป (พ.ศ.) — พิมพ์ปี พ.ศ. ใน Excel ตรง ๆ (2556) ใช้ปีนั้นเลย */
function xlsx_date(float $n, bool $d1904 = false): string
{
    if ($n < 1 || $n > 400000) {
        return '';
    }
    $d = (new DateTime('1899-12-30'))->modify('+'.((int) $n + ($d1904 ? 1462 : 0)).' days');
    $y = (int) $d->format('Y');
    return $d->format('d/m/').($y > 2400 ? $y : $y + 543);
}

/** แถวของแผ่นงานแรก [[ข้อความ, ...], ...] / null = ไม่ใช่ไฟล์ .xlsx ที่อ่านได้ */
function xlsx_rows(string $bin): ?array
{
    $z = xlsx_unzip($bin, '#^xl/(workbook\.xml|_rels/workbook\.xml\.rels|sharedStrings\.xml|styles\.xml|worksheets/[^/]+\.xml)$#');
    $wb = xlsx_xml($z['xl/workbook.xml'] ?? null);
    if (!$wb) {
        return null;
    }
    // แผ่นงานแรกที่ไม่ได้ซ่อน
    $path = '';
    $rels = [];
    foreach (xlsx_xml($z['xl/_rels/workbook.xml.rels'] ?? null)?->Relationship ?? [] as $r) {
        $rels[(string) $r['Id']] = ltrim(preg_replace('#^/?xl/#', '', (string) $r['Target']), '/');
    }
    foreach ($wb->sheets->sheet ?? [] as $s) {
        if ((string) $s['state'] === '' || (string) $s['state'] === 'visible') {
            $rid = (string) $s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            $path = 'xl/'.($rels[$rid] ?? '');
            break;
        }
    }
    $sheet = xlsx_xml($z[$path] ?? ($z['xl/worksheets/sheet1.xml'] ?? null));
    if (!$sheet) {
        return null;
    }
    $txt = function ($n): string { // ข้อความ (รวมข้อความหลายรูปแบบในช่องเดียว ไม่เอาคำอ่าน)
        $t = (string) $n->t;
        foreach ($n->r ?? [] as $r) {
            $t .= (string) $r->t;
        }
        return $t;
    };
    $ss = [];
    foreach (xlsx_xml($z['xl/sharedStrings.xml'] ?? null)?->si ?? [] as $si) {
        $ss[] = $txt($si);
    }
    // รูปแบบที่เป็นวันที่
    $isDate = [];
    if ($st = xlsx_xml($z['xl/styles.xml'] ?? null)) {
        $fmt = [];
        foreach ($st->numFmts->numFmt ?? [] as $f) {
            $fmt[(int) $f['numFmtId']] = (string) $f['formatCode'];
        }
        foreach ($st->cellXfs->xf ?? [] as $xf) {
            $id = (int) $xf['numFmtId'];
            $code = isset($fmt[$id]) ? preg_replace('/"[^"]*"|\[[^\]]*\]|\\\\./u', '', $fmt[$id]) : '';
            $isDate[] = ($id >= 14 && $id <= 17) || $id === 22 || ($id >= 27 && $id <= 36) || ($id >= 50 && $id <= 58) || ($id >= 71 && $id <= 81) || preg_match('/[yd]/i', $code);
        }
    }
    $d1904 = in_array((string) ($wb->workbookPr['date1904'] ?? ''), ['1', 'true'], true);
    $rows = [];
    foreach ($sheet->sheetData->row ?? [] as $row) {
        $r = [];
        $next = 0;
        foreach ($row->c as $c) {
            $col = $next;
            if (preg_match('/^([A-Z]{1,3})/', (string) $c['r'], $m)) {
                $col = 0;
                foreach (str_split($m[1]) as $ch) {
                    $col = $col * 26 + ord($ch) - 64;
                }
                $col--;
            }
            $next = $col + 1;
            if ($col > 300) {
                continue;
            }
            $v = (string) $c->v;
            switch ((string) $c['t']) {
                case 's':
                    $v = $ss[(int) $v] ?? '';
                    break;
                case 'inlineStr':
                    $v = isset($c->is) ? $txt($c->is) : '';
                    break;
                case 'str':
                case 'b':
                    break;
                case 'e':
                    $v = '';
                    break;
                default:
                    if ($v !== '' && is_numeric($v)) {
                        if (!empty($isDate[(int) $c['s']])) {
                            $v = xlsx_date((float) $v, $d1904);
                        } elseif (stripos($v, 'e') !== false || strlen($v) > 15) {
                            $f = (float) $v; // 1.234567890123E12 -> 1234567890123 / 0.30000000000000004 -> 0.3
                            $v = $f == floor($f) && abs($f) < 1e15 ? number_format($f, 0, '', '') : rtrim(rtrim(sprintf('%.10F', $f), '0'), '.');
                        }
                    }
            }
            $r[$col] = trim(str_replace("\u{00A0}", ' ', $v));
        }
        if (!$r || implode('', $r) === '') {
            continue;
        }
        $line = [];
        for ($i = 0; $i <= max(array_keys($r)); $i++) {
            $line[] = $r[$i] ?? '';
        }
        $rows[] = $line;
        if (count($rows) >= 20000) {
            break;
        }
    }
    return $rows;
}

/** แถวข้อมูลจากไฟล์ที่อัพโหลด (.xlsx หรือ .csv/.txt) [แถว, ข้อความผิดพลาด] */
function upload_rows(string $field): array
{
    $f = $_FILES[$field] ?? null;
    if (!$f || is_array($f['tmp_name'] ?? null) || empty($f['tmp_name']) || !is_uploaded_file($f['tmp_name'])) {
        return [[], 'กรุณาเลือกไฟล์'];
    }
    $raw = (string) file_get_contents($f['tmp_name']);
    if (str_starts_with($raw, "PK\x03\x04")) {
        $rows = xlsx_rows($raw);
        return $rows === null ? [[], 'อ่านไฟล์ Excel นี้ไม่ได้ (ใช้ไฟล์ .xlsx หรือ .csv)'] : [$rows, $rows ? '' : 'ไม่พบข้อมูลในแผ่นงานแรก'];
    }
    if (str_starts_with($raw, "\xD0\xCF\x11\xE0")) {
        return [[], 'ไฟล์ Excel รุ่นเก่า (.xls) หรือไฟล์ที่ตั้งรหัสผ่าน อ่านไม่ได้ — ใน Excel เลือก "บันทึกเป็น" แล้วเลือก Excel Workbook (.xlsx)'];
    }
    $raw = (string) preg_replace('/^\xEF\xBB\xBF/', '', $raw);
    if (!mb_check_encoding($raw, 'UTF-8')) {
        $raw = (string) @iconv('TIS-620', 'UTF-8//IGNORE', $raw);
    }
    $first = (string) strtok($raw, "\r\n");
    $sep = substr_count($first, "\t") > substr_count($first, ',') ? "\t" : (substr_count($first, ';') > substr_count($first, ',') ? ';' : ',');
    $rows = [];
    $fp = fopen('php://temp', 'r+');
    fwrite($fp, str_replace(["\r\n", "\r"], "\n", $raw));
    rewind($fp);
    while (($r = fgetcsv($fp, 0, $sep, '"', '')) !== false) {
        $r = array_map(fn($v) => trim((string) $v), $r);
        if (implode('', $r) !== '') {
            $rows[] = $r;
        }
    }
    return [$rows, $rows ? '' : 'ไม่พบข้อมูลในไฟล์'];
}

/** สร้างไฟล์ .xlsx แล้วส่งให้ดาวน์โหลด ทุกช่องเป็นข้อความ (เลข 13 หลักและเลข 0 นำหน้าไม่เพี้ยน) */
function xlsx_download(string $filename, array $head, array $rows, array $widths = []): void
{
    $x = fn($v) => htmlspecialchars((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $v), ENT_QUOTES | ENT_XML1, 'UTF-8');
    $col = function (int $i): string {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }
        return $s;
    };
    $data = '';
    foreach (array_merge([$head], $rows) as $n => $r) {
        $data .= '<row r="'.($n + 1).'">';
        foreach (array_values($r) as $i => $v) {
            $data .= '<c r="'.$col($i).($n + 1).'" s="'.($n ? 1 : 2).'"'.((string) $v === '' ? '/>' : ' t="inlineStr"><is><t xml:space="preserve">'.$x($v).'</t></is></c>');
        }
        $data .= '</row>';
    }
    $cols = '';
    foreach (array_values($head) as $i => $l) {
        $cols .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.($widths[$i] ?? 16).'" style="1" customWidth="1"/>';
    }
    $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $rn = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $pk = 'http://schemas.openxmlformats.org/package/2006';
    $ct = 'application/vnd.openxmlformats-officedocument.spreadsheetml';
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $files = [
        '[Content_Types].xml' => $xml.'<Types xmlns="'.$pk.'/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="'.$ct.'.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="'.$ct.'.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="'.$ct.'.styles+xml"/></Types>',
        '_rels/.rels' => $xml.'<Relationships xmlns="'.$pk.'/relationships"><Relationship Id="rId1" Type="'.$rn.'/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => $xml.'<workbook xmlns="'.$ns.'" xmlns:r="'.$rn.'"><sheets><sheet name="ข้อมูล" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => $xml.'<Relationships xmlns="'.$pk.'/relationships"><Relationship Id="rId1" Type="'.$rn.'/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="'.$rn.'/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml' => $xml.'<styleSheet xmlns="'.$ns.'"><fonts count="2"><font><sz val="11"/><name val="Tahoma"/></font><font><b/><sz val="11"/><name val="Tahoma"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFDDEEFB"/></patternFill></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="49" fontId="1" fillId="2" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>',
        'xl/worksheets/sheet1.xml' => $xml.'<worksheet xmlns="'.$ns.'"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>'.$cols.'</cols><sheetData>'.$data.'</sheetData></worksheet>',
    ];
    $out = $dir = '';
    foreach ($files as $name => $body) {
        $z = gzdeflate($body, 6);
        $h = pack('vvvvvVVVvv', 20, 0x0800, 8, 0, 0x5A21, crc32($body), strlen($z), strlen($body), strlen($name), 0);
        $dir .= "PK\x01\x02".pack('v', 20).$h.pack('vvvVV', 0, 0, 0, 0, strlen($out)).$name;
        $out .= "PK\x03\x04".$h.$name.$z;
    }
    $out .= $dir."PK\x05\x06".pack('vvvvVVv', 0, 0, count($files), count($files), strlen($dir), strlen($out), 0);
    mis_headers();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="'.$filename.'.xlsx"');
    header('Content-Length: '.strlen($out));
    header('Cache-Control: no-store');
    echo $out;
    exit;
}
