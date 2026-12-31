/**
 * viewport.js — ให้หน้าเว็บบน iPad / แท็บเล็ตจัดหน้าแบบเดียวกับคอมพิวเตอร์ (กว้าง 1200 แล้วย่อให้พอดีจอ ทั้งแนวตั้งและแนวนอน)
 * มือถือ: data-phone = ความกว้างที่ใช้ (ไม่ระบุ = คงแบบเดิมของหน้านั้น) — คอมพิวเตอร์ไม่มีผล (เบราว์เซอร์ไม่ใช้ค่า viewport)
 */
(function () {
  if (!(navigator.maxTouchPoints > 0) || !window.matchMedia('(pointer: coarse)').matches) return;
  var me = document.currentScript, tablet = Math.min(screen.width, screen.height) >= 600;
  var w = tablet ? '1200' : me && me.getAttribute('data-phone');
  if (!w) return;
  var m = document.querySelector('meta[name="viewport"]');
  if (!m) { m = document.createElement('meta'); m.name = 'viewport'; document.head.appendChild(m); }
  // iPad/iPhone: ไม่ให้ซูมเข้าเองทุกครั้งที่แตะช่องกรอก (ยังถ่างนิ้วซูมได้)
  var ios = /iPad|iPhone/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  // จอที่กว้างกว่าหน้าเว็บ (เช่น iPad 13 นิ้วแนวนอน 1376): ต้องยอมให้ขยายจนเต็มจอ ไม่อย่างนั้นเหลือขอบว่างด้านขวา/ล่าง
  // iOS: screen.width เป็นค่าแนวตั้งเสมอ จึงดูแนวจอประกอบ และคำนวณใหม่เมื่อหมุนจอ
  var land = window.matchMedia('(orientation: landscape)');
  function set() {
    var W = land.matches ? Math.max(screen.width, screen.height) : Math.min(screen.width, screen.height);
    m.content = 'width=' + w + (ios ? ', maximum-scale=' + Math.max(1, Math.ceil(W / w * 1000) / 1000) : '');
  }
  set();
  if (ios) { if (land.addEventListener) land.addEventListener('change', set); else if (land.addListener) land.addListener(set); }
})();
