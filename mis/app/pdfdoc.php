<?php
/**
 * mis/app/pdfdoc.php
 * สร้างไฟล์ PDF ของเอกสาร (ใบเสร็จรับเงิน / ใบแจ้งหนี้ / หนังสือสัญญา ฯลฯ) สำหรับแนบไปกับอีเมล
 * ใช้ mPDF (mis/app/pdflib) + ฟอนต์ TH Sarabun New — แปลงหน้าพิมพ์เดิม (flex/grid) เป็นตารางที่ mPDF วางได้
 */
defined('MIS') or exit;

/** ค่ามาตรฐานของ mPDF */
function pdf_engine(array $margin, array $cfg = []): \Mpdf\Mpdf
{
    require_once MIS_APP.'pdflib/autoload.php';
    $lib = MIS_APP.'pdflib/';
    $tmp = rtrim(sys_get_temp_dir(), '/').'/mpdf';
    @mkdir($tmp, 0777, true);
    $m = new \Mpdf\Mpdf([
        'mode' => 'utf-8', 'format' => 'A4', 'tempDir' => $tmp,
        'fontDir' => [$lib.'fonts'],
        'fontdata' => ['thsarabun' => ['R' => 'THSarabunNew.ttf', 'B' => 'THSarabunNew-Bold.ttf', 'I' => 'THSarabunNew-Italic.ttf', 'BI' => 'THSarabunNew-BoldItalic.ttf', 'useOTL' => 0xFF]],
        'default_font' => 'thsarabun', 'default_font_size' => 16,
        'margin_top' => $margin[0], 'margin_right' => $margin[1], 'margin_bottom' => $margin[2], 'margin_left' => $margin[3], 'margin_header' => $margin[4] ?? 8,
        'autoScriptToLang' => true, 'autoLangToFont' => false, 'useDictionaryLBR' => true, 'shrink_tables_to_fit' => 0,
    ] + $cfg);
    $m->showImageErrors = false;
    $m->SetCreator(cfg('school_name', 'โรงเรียน'));
    return $m;
}

/** แปลง HTML ของหน้าพิมพ์ เป็น PDF (คืนเนื้อไฟล์ หรือ '' ถ้าสร้างไม่ได้) */
function pdf_render(string $title, string $body, string $css, array $margin, string $header = '', array $cfg = []): string
{
    try {
        $m = pdf_engine($margin, $cfg);
        $m->SetTitle($title);
        if ($header !== '') {
            $m->DefHTMLHeaderByName('pg', $header);
        }
        $m->WriteHTML($css, \Mpdf\HTMLParserMode::HEADER_CSS);
        $m->WriteHTML(pdf_prep($body), \Mpdf\HTMLParserMode::HTML_BODY);
        return (string) $m->Output('', 'S');
    } catch (\Throwable $e) {
        error_log('pdf_render: '.$e->getMessage());
        return '';
    } finally {
        foreach ($GLOBALS['pdf_tmp_files'] ?? [] as $f) {
            @unlink($f);
        }
        $GLOBALS['pdf_tmp_files'] = [];
    }
}

/** ชื่อไฟล์ PDF ที่ปลอดภัย */
function pdf_filename(string $s): string
{
    $s = trim(preg_replace('/[\\\\\/:*?"<>|\s]+/u', '_', $s), '_');
    return ($s !== '' ? mb_substr($s, 0, 80) : 'document').'.pdf';
}

/* ---------------------------------------------------------------- เตรียม HTML */

/** กล่อง flex/grid ของหน้าพิมพ์ => [โหมด, การจัดแนวตั้ง, ลูกที่ขยายเต็ม (class), ช่องว่างด้านหน้า] */
const PDF_FLEX = [
    'rh' => ['row', 'middle', ['o']], 'ri' => ['row', 'top', ['', 0]], 'sg' => ['row', 'top', [], true],
    'qhead' => ['row', 'middle', ['qorg']], 'qinfo' => ['row', 'top', ['qto']], 'ivpay' => ['row', 'middle', ['ivpt']],
    'hdr' => ['row', 'top', ['', 0]], 'row' => ['row', 'top', ['tx']], 'mrow' => ['row', 'bottom', ['mv', 'mh2']], 'mh' => ['row', 'bottom', ['mv']], 'mh2' => ['row', 'bottom', ['mv']],
    'csig' => ['grid', 'top', []], 'apprs' => ['grid', 'top', []],
];

function pdf_prep(string $html): string
{
    $html = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html);
    // QR พร้อมเพย์ (หน้าเว็บวาดด้วย JavaScript) => บาร์โค้ด QR ของ mPDF
    $html = preg_replace_callback('#<div id="[^"]*" class="ppqr" data-p="([^"]*)"[^>]*></div>#', fn($m) => '<div style="text-align:center"><barcode code="'.h(html_entity_decode($m[1])).'" type="QR" error="M" size="1.75" disableborder="1" /></div>', $html);
    $doc = new \DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"><html><body><div id="pdfroot">'.$html.'</div></body></html>', LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    $xp = new \DOMXPath($doc);
    $cls = fn(string $c) => "contains(concat(' ',normalize-space(@class),' '),' $c ')";
    // ลายเซ็นที่วางทับเส้นจุด (position:absolute) => รูปปกติอยู่เหนือเส้น
    foreach (iterator_to_array($xp->query('//img['.$cls('sgn').']')) as $img) {
        /** @var \DOMElement $img */
        $img->setAttribute('src', pdf_img_src($img->getAttribute('src'), true));
        $img->setAttribute('style', 'height:1.3cm;max-width:5.5cm');
        $img->removeAttribute('class');
        $p = $img->parentNode;
        if ($p instanceof \DOMElement && strtolower($p->nodeName) === 'span') {
            $box = $p;
            while ($box && !($box instanceof \DOMElement && strtolower($box->nodeName) === 'div')) {
                $box = $box->parentNode;
            }
            if ($box) {
                $w = $doc->createElement('div');
                $w->setAttribute('class', 'sgw');
                $w->setAttribute('style', 'text-align:center;margin-bottom:-0.35cm');
                $w->appendChild($img);
                $box->insertBefore($w, $box->firstChild);
            }
        } elseif ($p instanceof \DOMElement) {
            $p->setAttribute('style', 'text-align:center;height:1.9cm;padding-top:0.3cm');
        }
    }
    foreach (iterator_to_array($xp->query('//img')) as $img) {
        $img->setAttribute('src', pdf_img_src($img->getAttribute('src'), false));
    }
    // เส้นจุดที่กำหนดความกว้าง (inline-block) => จุดไข่ปลา / ช่องว่างตามความกว้าง
    foreach (iterator_to_array($xp->query('//span')) as $sp) {
        /** @var \DOMElement $sp */
        $c = ' '.$sp->getAttribute('class').' ';
        $st = $sp->getAttribute('style');
        $cm = preg_match('/width:\s*([\d.]+)cm/', $st, $mm) ? (float) $mm[1] : (str_contains($c, ' ln ') ? 4.2 : 0);
        if ((str_contains($c, ' ln ') || (str_contains($c, ' dl ') && str_contains($c, ' in '))) && trim($sp->textContent) === '') {
            $sp->appendChild($doc->createTextNode("\u{00A0}".str_repeat('.', max(8, (int) round($cm / 0.105)))."\u{00A0}"));
            $sp->setAttribute('style', '');
        } elseif ($cm > 0 && trim($sp->textContent) === '' && !$sp->hasChildNodes()) {
            $sp->appendChild($doc->createTextNode(str_repeat("\u{00A0}", (int) round($cm / 0.1))));
        }
    }
    // เลขข้อ (ข้อ ๑) เว้นวรรคก่อนข้อความ
    foreach (iterator_to_array($xp->query('//span['.$cls('cn').']')) as $n) {
        if (!($n->nextSibling instanceof \DOMText) || !preg_match('/^\s/u', $n->nextSibling->textContent)) {
            $n->appendChild($doc->createTextNode("\u{00A0}"));
        }
    }
    // ช่องลงนามของสัญญา: ช่องที่ไม่มีรูปลายเซ็น เว้นที่ให้เส้น "ลงชื่อ" อยู่ระดับเดียวกัน
    foreach (iterator_to_array($xp->query('//div['.$cls('csig').']/div')) as $n) {
        if (!$xp->query('.//div['.$cls('sgw').']', $n)->length) {
            $w = $doc->createElement('div');
            $w->setAttribute('style', 'text-align:center;margin-bottom:-0.35cm');
            $sp = $doc->createElement('img');
            $sp->setAttribute('src', 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDABALDA4MChAODQ4SERATGCgaGBYWGDEjJR0oOjM9PDkzODdASFxOQERXRTc4UG1RV19iZ2hnPk1xeXBkeFxlZ2P/2wBDARESEhgVGC8aGi9jQjhCY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2P/wAARCAABAAEDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwD0CiiigD//2Q==');
            $sp->setAttribute('style', 'height:1.3cm;width:1px');
            $w->appendChild($sp);
            $n->insertBefore($w, $n->firstChild);
        }
    }
    foreach (iterator_to_array($xp->query('//*['.$cls('nokrut').']')) as $n) {
        $n->parentNode->replaceChild($doc->createElement('div'), $n);
    }
    // flex / grid => ตาราง (ทำจากด้านในออกมา)
    $nodes = [];
    foreach (PDF_FLEX as $k => $_) {
        foreach ($xp->query('//div['.$cls($k).']|//span['.$cls($k).']') as $n) {
            $nodes[] = [$n, $k];
        }
    }
    usort($nodes, fn($a, $b) => pdf_depth($b[0]) <=> pdf_depth($a[0]));
    foreach ($nodes as [$n, $k]) {
        pdf_flex_table($doc, $n, $k);
    }
    $root = $doc->getElementById('pdfroot');
    $out = '';
    foreach ($root ? $root->childNodes : [] as $c) {
        $out .= $doc->saveHTML($c);
    }
    return $out;
}

function pdf_depth(\DOMNode $n): int
{
    $d = 0;
    while ($n = $n->parentNode) {
        $d++;
    }
    return $d;
}

/** แปลงกล่อง flex/grid เป็นตาราง */
function pdf_flex_table(\DOMDocument $doc, \DOMElement $n, string $k): void
{
    [$mode, $va, $grow] = PDF_FLEX[$k];
    $spacer = PDF_FLEX[$k][3] ?? false;
    $kids = [];
    foreach (iterator_to_array($n->childNodes) as $c) {
        if ($c instanceof \DOMText && trim($c->textContent) === '') {
            continue;
        }
        $kids[] = $c;
    }
    $t = $doc->createElement('table');
    $t->setAttribute('class', 'fx '.$n->getAttribute('class'));
    $t->setAttribute('style', 'width:100%;border-collapse:collapse;'.$n->getAttribute('style'));
    $rows = $mode === 'grid' ? array_chunk($kids, 2) : [$kids];
    foreach ($rows as $ri => $row) {
        $tr = $doc->createElement('tr');
        if ($spacer) {
            $sp = $doc->createElement('td');
            $sp->setAttribute('style', 'width:53%');
            $tr->appendChild($sp);
        }
        foreach ($row as $i => $c) {
            $td = $doc->createElement('td');
            $cc = $c instanceof \DOMElement ? ' '.$c->getAttribute('class').' ' : '';
            $full = false;
            foreach ($grow as $g) {
                if ($g === 0 ? $i === 0 : ($g !== '' && str_contains($cc, ' '.$g.' '))) {
                    $full = true;
                }
            }
            // mPDF: เซลล์ที่ขยายได้ไม่กำหนดความกว้าง / เซลล์อื่นกว้างเท่าเนื้อหา (1px + nowrap) — ถ้ากำหนด 100% ตารางจะถูกย่อตัวอักษร
            $fixed = ['mh' => '7.5cm', 'ivqr' => '5.2cm'];
            $fw = '';
            foreach ($fixed as $fc => $fv) {
                if (str_contains($cc, ' '.$fc.' ')) {
                    $fw = $fv;
                }
            }
            if ($fw === '' && $c instanceof \DOMElement && preg_match('/(?:^|;)\s*width:\s*([\d.]+cm)/', $c->getAttribute('style'), $wm)) {
                $fw = $wm[1];
            }
            if ($spacer) {
                $fw = '47%';   // กล่องลงชื่อชิดขวา (กว้างราว 8 ซม.)
            }
            $st = 'vertical-align:'.$va.';'.($mode === 'grid' ? 'width:50%;text-align:center;padding-top:'.($ri ? '16pt' : '0').';'
                : ($fw !== '' ? 'width:'.$fw.';' : ($full ? '' : 'width:1px;white-space:nowrap;')).($i < count($row) - 1 ? 'padding-right:.35cm;' : ''));
            if ($c instanceof \DOMElement && preg_match('/ (qtitle|t|n|qno) /', $cc)) {
                $st .= 'text-align:right;';
            }
            if ($c instanceof \DOMElement && preg_match('/text-align:\s*(right|center)/', $c->getAttribute('style'), $ta)) {
                $st .= 'text-align:'.$ta[1].';';
            }
            $td->setAttribute('style', $st);
            $td->appendChild($c);
            $tr->appendChild($td);
        }
        if ($mode === 'grid' && count($row) === 1) {
            $tr->appendChild($doc->createElement('td'));
        }
        $t->appendChild($tr);
    }
    $n->parentNode->replaceChild($t, $n);
}

/** ที่อยู่รูปสำหรับ mPDF: แปลงเป็นไฟล์ JPEG พื้นขาวชั่วคราว (mPDF อ่าน JPEG ได้เองโดยไม่ต้องใช้ gd — Vercel ไม่มี gd)
 * $trim = ตัดขอบว่างรอบลายเซ็น (เหมือนหน้าเว็บ) */
function pdf_img_src(string $src, bool $trim): string
{
    if ($src === '' || str_starts_with($src, 'var:')) {
        return $src;
    }
    if (str_starts_with($src, 'data:image/')) {
        $raw = base64_decode((string) substr($src, (int) strpos($src, ',') + 1), true);
    } elseif (str_starts_with($src, '/') && !str_starts_with($src, '//')) {
        $path = ltrim((string) parse_url($src, PHP_URL_PATH), '/');
        $raw = !str_contains($path, '..') && is_file(ROOT_PATH.$path) ? file_get_contents(ROOT_PATH.$path) : false;
    } elseif (str_starts_with($src, '../') && !str_contains(substr($src, 3), '..') && is_file(ROOT_PATH.'mis/'.parse_url(substr($src, 3), PHP_URL_PATH))) {
        $raw = file_get_contents(ROOT_PATH.'mis/'.parse_url(substr($src, 3), PHP_URL_PATH));
    } else {
        return $src;
    }
    if (!is_string($raw) || $raw === '') {
        return $src;
    }
    $jpg = pdf_flat_jpeg($raw, $trim);
    return pdf_tmp_file($jpg !== '' ? $jpg : $raw, $jpg !== '' ? '.jpg' : '');
}

function pdf_tmp_file(string $bytes, string $ext = ''): string
{
    $f = tempnam(sys_get_temp_dir(), 'pdfimg');
    if ($ext !== '') {
        @unlink($f);
        $f .= $ext;
    }
    file_put_contents($f, $bytes);
    $GLOBALS['pdf_tmp_files'][] = $f;
    return $f;
}

/** รูปใด ๆ => JPEG พื้นขาว (ตัดขอบว่างได้) คืน '' ถ้าแปลงไม่ได้ */
function pdf_flat_jpeg(string $raw, bool $trim): string
{
    if (!function_exists('imagecreatefromstring') || !($im = @imagecreatefromstring($raw))) {
        return '';
    }
    if (function_exists('imagepalettetotruecolor')) {
        @imagepalettetotruecolor($im);
    }
    $w = imagesx($im);
    $h = imagesy($im);
    [$x0, $y0, $x1, $y1] = $trim && $w * $h <= 4000000 ? pdf_bbox($im, $w, $h) : [0, 0, $w - 1, $h - 1];
    if ($x1 < $x0 || $y1 < $y0) {
        [$x0, $y0, $x1, $y1] = [0, 0, $w - 1, $h - 1];
    } elseif ($trim) {
        $mg = (int) round(max($x1 - $x0, $y1 - $y0) * 0.02) + 2;
        [$x0, $y0, $x1, $y1] = [max(0, $x0 - $mg), max(0, $y0 - $mg), min($w - 1, $x1 + $mg), min($h - 1, $y1 + $mg)];
    }
    $cw = $x1 - $x0 + 1;
    $ch = $y1 - $y0 + 1;
    $out = imagecreatetruecolor($cw, $ch);
    imagealphablending($out, false);
    imagefilledrectangle($out, 0, 0, $cw - 1, $ch - 1, imagecolorallocate($out, 255, 255, 255));
    imagealphablending($out, true);
    imagecopy($out, $im, 0, 0, $x0, $y0, $cw, $ch);
    ob_start();
    imagejpeg($out, null, 92);
    return (string) ob_get_clean();
}

/** กรอบของส่วนที่ไม่ใช่พื้นขาว/โปร่งใส [x0, y0, x1, y1] */
function pdf_bbox($im, int $w, int $h): array
{
    $x0 = $w;
    $y0 = $h;
    $x1 = $y1 = -1;
    $ink = fn($r, $g, $b, $a) => $a >= 24 && !($r > 225 && $g > 225 && $b > 225);
    if (is_object($im) && isset($im->p) && class_exists('FFI')) {
        // gd ของ Vercel (polyfill): อ่านพิกเซล RGBA ทั้งภาพครั้งเดียว
        $px = \FFI::string($im->p->px, $w * $h * 4);
        for ($y = 0; $y < $h; $y++) {
            $row = $y * $w * 4;
            for ($x = 0; $x < $w; $x++) {
                $i = $row + $x * 4;
                if ($ink(ord($px[$i]), ord($px[$i + 1]), ord($px[$i + 2]), ord($px[$i + 3]))) {
                    $x0 = min($x0, $x);
                    $x1 = max($x1, $x);
                    $y0 = min($y0, $y);
                    $y1 = max($y1, $y);
                }
            }
        }
    } elseif (function_exists('imagecolorat')) {
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($im, $x, $y);
                if ($ink(($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF, (int) round(255 - (($c >> 24) & 0x7F) * 255 / 127))) {
                    $x0 = min($x0, $x);
                    $x1 = max($x1, $x);
                    $y0 = min($y0, $y);
                    $y1 = max($y1, $y);
                }
            }
        }
    } else {
        return [0, 0, $w - 1, $h - 1];
    }
    return [$x0, $y0, $x1, $y1];
}

/* ---------------------------------------------------------------- เอกสารแต่ละชนิด */

/** PDF ใบเสร็จรับเงินของสลิปที่อนุมัติแล้ว */
function rc_pdf(array $s): string
{
    $css = 'body{font-family:thsarabun;font-size:16pt;line-height:1.25;color:#000}'
        .'table.fx td{border:0;padding:0}'
        .'table.rh td{border-bottom:1.5px solid #000;padding:0 0 6pt 0}table.rh td img{margin-right:.4cm}.o b{font-size:20pt}.t{font-size:24pt;font-weight:bold;text-align:right}'
        .'.ri{margin-top:10pt}.n{text-align:right}'
        .'table.it{width:100%;border-collapse:collapse;margin-top:10pt;font-size:15pt}table.it th,table.it td{border:1px solid #000;padding:2pt 6pt}table.it th{text-align:center}.r{text-align:right}.c{text-align:center}'
        .'.sg{margin-top:22pt}.paid{border:3px solid #1e8449;color:#1e8449;font-weight:bold;font-size:20pt;padding:0 12pt}';
    $html = str_replace('<div class="rh"><img ', '<div class="rh"><img style="height:2cm" ', rc_html($s));
    $html = preg_replace('#<table>#', '<table class="it">', $html, 1);
    $html = str_replace('<div class="sg"><div>', '<div class="sg"><div style="width:8cm;text-align:center">', $html);
    return pdf_render('ใบเสร็จรับเงิน '.$s['rc_no'], $html, $css, [15, 18, 15, 20]);
}

/** PDF หนังสือ/เอกสารในทะเบียนสารบรรณ (สัญญา ใบแจ้งหนี้ ใบเสนอราคา ฯลฯ) */
function sb_pdf(string $id): string
{
    $d = function_exists('sb_doc') ? sb_doc($id) : [];
    if (!$d) {
        return '';
    }
    $thai = (sb_cfg()['thai_digits'] ?? '1') === '1';
    $css = 'body{font-family:thsarabun;font-size:16pt;color:#000}'
        .'@page{margin:2.5cm 2cm 2cm 3cm;header:html_pg}@page :first{margin-top:1.5cm;header:_blank}'
        .'table.fx td{border:0;padding:0}'
        .'.c{text-align:center}.b{font-weight:bold}'
        .'.urg{color:#E00;font-weight:bold;font-size:32pt}.urg-flow{color:#E00;font-weight:bold;font-size:32pt}'
        .'.hdr{margin-top:-.45cm}.dt{padding-left:7.5cm;margin-top:8pt}'
        .'.row .lb{padding-right:.35cm}'
        .'.p{text-indent:2.5cm;margin-top:8pt;text-align:justify}.cn{text-indent:0;padding-right:.3em}.gap{height:8pt}'
        .'.sig{margin-top:12pt;page-break-inside:avoid}.sig .cl{display:none}.sig .si{margin-left:3.6cm;width:11cm;text-align:center}'
        .'.ghost{display:none}.contact{margin-top:14pt}'
        .'.dash{border-top:1px solid #000}'
        .'.mtitle{text-align:center;font-weight:bold;font-size:29pt}.ml{font-size:20pt;padding-right:.25cm}.mv{border-bottom:1px dotted #000;padding-left:.1cm}'
        .'div.dl{border-bottom:1px dotted #000;height:1.05em}'
        .'.asig{text-align:center;margin-top:6pt}'
        .'table.qhead td{border-bottom:1.5px solid #000;padding-bottom:6pt}.qlogo{height:2.2cm}.qname{font-weight:bold;font-size:20pt}.qtitle{font-weight:bold;font-size:26pt;text-align:right}'
        .'.qinfo{margin-top:10pt}'
        .'.ivpay{margin-top:10pt;border:1px solid #000;font-size:15pt}.ivpay td{padding:6pt 8pt}'
        .'table.qt{width:100%;border-collapse:collapse;margin-top:8pt;font-size:15pt}table.qt th,table.qt td{border:1px solid #000;padding:1pt 5pt;vertical-align:top}table.qt th{font-weight:bold;text-align:center;vertical-align:middle}'
        .'.r{text-align:right}.qcond{margin-top:10pt}.qnote{font-size:14pt;margin-top:4pt}'
        .'.csig{margin-top:26pt;page-break-inside:avoid}';
    $header = '<div style="text-align:center;font-family:thsarabun;font-size:16pt">- {PAGENO} -</div>';
    $title = (SB_TYPES[(string) ($d['type'] ?? 'ext')][0] ?? 'หนังสือ').(($d['no'] ?? '') !== '' ? ' '.$d['no'] : '');
    return pdf_render($title, sb_doc_body($id, $d), $css, [25, 20, 20, 30, 10], $header, $thai ? ['defaultPageNumStyle' => 'thai'] : []);
}
