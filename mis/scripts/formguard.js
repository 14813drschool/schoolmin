/**
 * formguard.js — เตือนก่อนออกจากหน้าเมื่อกรอกข้อมูลแล้วยังไม่กดบันทึก (ทุกหน้าในระบบสารสนเทศ)
 * ตรวจเฉพาะฟอร์มที่บันทึกข้อมูล (method="post") และเฉพาะช่องที่มองเห็น ค่าต่างจากตอนเปิดหน้า = ยังไม่บันทึก
 * กดบันทึก (ทั้งปุ่ม submit และปุ่มที่สั่ง form.submit()) แล้วไม่เตือน
 * ไม่ตรวจ: ฟอร์มค้นหา/เลือก (method="get"), ช่องที่อ่านอย่างเดียว/ปิดใช้งาน, ช่องในหน้าต่างที่ปิดอยู่, ฟอร์มที่มี data-noguard
 */
(function () {
  var leaving = false;
  var submit = HTMLFormElement.prototype.submit;
  HTMLFormElement.prototype.submit = function () {
    leaving = true;
    setTimeout(function () { leaving = false; }, 3000); // ถูกยกเลิก (เช่น ตรวจคะแนนไม่ผ่าน) ให้เตือนได้อีก
    if (this.hasAttribute('data-pack')) pack(this);
    return submit.apply(this, arguments);
  };
  document.addEventListener('submit', function () {
    leaving = true;
    setTimeout(function () { leaving = false; }, 3000);
  }, true);

  // รายชื่อทั้งโรงเรียน: รวมช่องแบบ ชื่อ[รหัส] เป็น JSON ช่องเดียว (เซิร์ฟเวอร์รับได้ไม่เกิน 1,000 ช่องต่อครั้ง)
  function pack(f) {
    var out = [], off = [], els = f.elements;
    for (var i = 0; i < els.length; i++) {
      var e = els[i];
      if (!e.name || e.disabled || !/^\w+\[\w*\]$/.test(e.name)) continue;
      off.push(e);
      if ((e.type === 'checkbox' || e.type === 'radio') && !e.checked) continue;
      out.push([e.name, e.value]);
    }
    if (out.length < 300) return;
    var h = f.querySelector('input[name="mjp"]') || f.appendChild(document.createElement('input'));
    h.type = 'hidden';
    h.name = 'mjp';
    h.value = JSON.stringify(out);
    off.forEach(function (e) { e.disabled = true; });
    setTimeout(function () { off.forEach(function (e) { e.disabled = false; }); h.remove(); }, 0);
  }

  function changed(el) {
    if (el.disabled || el.readOnly || el.hasAttribute('data-noguard')) return false;
    if (el.offsetParent === null && el.getClientRects().length === 0) return false; // ซ่อนอยู่
    var t = (el.type || '').toLowerCase();
    if (t === 'hidden' || t === 'submit' || t === 'button' || t === 'reset' || t === 'image' || t === 'password') return false;
    if (t === 'checkbox' || t === 'radio') return el.checked !== el.defaultChecked;
    if (t === 'file') return el.files && el.files.length > 0;
    if (el.tagName === 'SELECT') {
      for (var i = 0; i < el.options.length; i++) {
        if (el.options[i].selected !== el.options[i].defaultSelected) {
          // ไม่มีตัวเลือกที่ตั้งไว้ = ตัวแรกถูกเลือกโดยปริยาย
          var anyDefault = false;
          for (var j = 0; j < el.options.length; j++) if (el.options[j].defaultSelected) anyDefault = true;
          return anyDefault || el.selectedIndex !== 0;
        }
      }
      return false;
    }
    return el.value !== el.defaultValue;
  }

  function dirty() {
    var forms = document.forms;
    for (var i = 0; i < forms.length; i++) {
      var f = forms[i];
      if ((f.getAttribute('method') || 'get').toLowerCase() !== 'post' || f.hasAttribute('data-noguard')) continue;
      if (/login|logout/i.test(f.getAttribute('action') || '')) continue;
      var els = f.elements;
      for (var k = 0; k < els.length; k++) {
        if (changed(els[k])) return true;
      }
    }
    return false;
  }

  window.misFormDirty = dirty; // ใช้ตรวจสอบ/ทดสอบ

  window.addEventListener('beforeunload', function (e) {
    if (leaving || !dirty()) return;
    e.preventDefault();
    e.returnValue = 'ข้อมูลที่กรอกยังไม่ได้บันทึก ต้องการออกจากหน้านี้หรือไม่?';
    return e.returnValue;
  });
})();
