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
  m.content = 'width=' + w + (ios ? ', maximum-scale=1' : '');
})();
