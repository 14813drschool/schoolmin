<?php
/**
 * mis/lib/pdf/autoload.php
 * mPDF 8.2.7 (GPL-2.0, https://github.com/mpdf/mpdf) + ไลบรารีที่ต้องใช้ — ตัดฟอนต์ออกเหลือ TH Sarabun New (SIPA)
 * ใช้สร้างไฟล์ PDF แนบอีเมล (ใบเสร็จ / ใบแจ้งหนี้ / สัญญา)
 */
spl_autoload_register(function (string $c): void {
    static $map = [
        'Mpdf\\QrCode\\' => 'qrcode/', 'Mpdf\\PsrHttpMessageShim\\' => 'psrshim/', 'Mpdf\\PsrLogAwareTrait\\' => 'psrlogtrait/', 'Mpdf\\' => 'mpdf/',
        'Psr\\Log\\' => 'psrlog/', 'Psr\\Http\\Message\\' => 'psrhttp/', 'setasign\\Fpdi\\' => 'fpdi/', 'DeepCopy\\' => 'DeepCopy/',
    ];
    foreach ($map as $p => $dir) {
        if (strncmp($c, $p, strlen($p)) === 0) {
            $f = __DIR__.'/'.$dir.str_replace('\\', '/', substr($c, strlen($p))).'.php';
            if (is_file($f)) {
                require $f;
            }
            return;
        }
    }
});
if (is_file(__DIR__.'/DeepCopy/deep_copy.php')) {
    require_once __DIR__.'/DeepCopy/deep_copy.php';
}
