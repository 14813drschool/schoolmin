/**
 * gridnav.js — เลื่อนช่องกรอกในตารางด้วยแป้นพิมพ์ (ทุกหน้าในระบบสารสนเทศ)
 *  Enter / ลูกศรลง   = ช่องเดียวกันแถวถัดไป
 *  ลูกศรขึ้น          = ช่องเดียวกันแถวก่อนหน้า
 *  ลูกศรซ้าย / ขวา    = ช่องก่อนหน้า / ถัดไปในแถวเดียวกัน (เมื่อเคอร์เซอร์อยู่ต้น / ท้ายข้อความ จึงยังแก้ข้อความได้ตามปกติ)
 *  Tab / Shift+Tab    = ช่องถัดไป / ก่อนหน้าในตาราง (ข้ามปุ่มและลิงก์ ใช้ได้เหมือนกันบนคอม iPad และแท็บเล็ต — Safari บน iPad ปกติ Tab ข้ามช่องติ๊ก)
 * iPad / แท็บเล็ต: ใช้ได้ทั้งคีย์บอร์ดต่อพ่วง และปุ่ม Enter บนแป้นพิมพ์จอ (ปุ่มแสดงเป็น "ถัดไป")
 * ใช้กับช่องกรอกข้อความ / ตัวเลข / ช่องติ๊ก ที่อยู่ในตาราง (ช่องเลือกแบบรายการใช้ได้เฉพาะ Enter เพราะลูกศรใช้เลือกค่า)
 * ช่องคะแนนในหน้าผลการเรียนรายห้อง (class gi) มีตัวจัดการของหน้าเองอยู่แล้ว จึงข้าม
 */
(function () {
  var TEXT = /^(text|number|tel|email|search|url|password|)$/;

  function usable(el) {
    if (!el || el.disabled || el.readOnly || el.type === 'hidden') return false;
    if (el.offsetParent === null && el.getClientRects().length === 0) return false; // ซ่อนอยู่
    var tag = el.tagName;
    if (tag === 'SELECT') return true;
    if (tag !== 'INPUT') return false;
    return TEXT.test(el.type || '') || el.type === 'checkbox';
  }

  /** ช่องกรอกแรกที่ใช้ได้ในเซลล์ */
  function fieldIn(td) {
    if (!td) return null;
    var list = td.querySelectorAll('input,select');
    for (var i = 0; i < list.length; i++) if (usable(list[i])) return list[i];
    return null;
  }

  /** ตำแหน่งคอลัมน์จริง (รวม colspan) ของเซลล์ */
  function colOf(td) {
    var c = 0, x = td.parentNode.firstElementChild;
    while (x && x !== td) { c += x.colSpan || 1; x = x.nextElementSibling; }
    return c;
  }

  function cellAt(tr, col) {
    var c = 0, x = tr.firstElementChild;
    while (x) {
      var span = x.colSpan || 1;
      if (col >= c && col < c + span) return x;
      c += span;
      x = x.nextElementSibling;
    }
    return null;
  }

  /** แถวทั้งหมดของตาราง (ไม่นับตารางซ้อนข้างใน) */
  function rowsOf(table) {
    var out = [];
    for (var i = 0; i < table.rows.length; i++) out.push(table.rows[i]);
    return out;
  }

  /** หาช่องในแนวตั้ง (dir = 1 ลง, -1 ขึ้น) ข้ามแถวที่ไม่มีช่องกรอกในคอลัมน์นั้น */
  function vertical(td, dir) {
    var tr = td.parentNode, table = tr.closest('table');
    if (!table) return null;
    var rows = rowsOf(table), i = rows.indexOf(tr), col = colOf(td);
    for (i += dir; i >= 0 && i < rows.length; i += dir) {
      var f = fieldIn(cellAt(rows[i], col));
      if (f) return f;
    }
    return null;
  }

  /** หาช่องในแถวเดียวกัน (dir = 1 ขวา, -1 ซ้าย) */
  function horizontal(el, dir) {
    var tr = el.closest('td,th').parentNode, list = [];
    var all = tr.querySelectorAll('input,select');
    for (var i = 0; i < all.length; i++) {
      if (usable(all[i]) && all[i].closest('tr') === tr) list.push(all[i]);
    }
    var k = list.indexOf(el) + dir;
    return k >= 0 && k < list.length ? list[k] : null;
  }

  /** ช่องถัดไป / ก่อนหน้าในตารางเดียวกัน ตามลำดับในหน้า */
  function sequential(el, dir) {
    var table = el.closest('table'), all = table.querySelectorAll('input,select'), list = [];
    for (var i = 0; i < all.length; i++) {
      if (usable(all[i]) && all[i].closest('table') === table) list.push(all[i]);
    }
    var k = list.indexOf(el) + dir;
    return k >= 0 && k < list.length ? list[k] : null;
  }

  function caretAt(el, end) {
    try {
      if (el.selectionStart === null || el.selectionStart === undefined) return true; // number ฯลฯ อ่านเคอร์เซอร์ไม่ได้
      if (el.selectionStart !== el.selectionEnd) return el.selectionStart === 0 && el.selectionEnd === el.value.length;
      return end ? el.selectionEnd === el.value.length : el.selectionStart === 0;
    } catch (e) { return true; }
  }

  function go(e, f) {
    if (!f) return false;
    e.preventDefault();
    f.focus();
    if (f.select && f.tagName === 'INPUT' && TEXT.test(f.type || '')) { try { f.select(); } catch (x) {} }
    return true;
  }

  document.addEventListener('keydown', function (e) {
    if (e.defaultPrevented || e.altKey || e.ctrlKey || e.metaKey || e.isComposing) return;
    var el = e.target;
    if (!usable(el) || (el.classList && el.classList.contains('gi'))) return;
    var td = el.closest('td,th');
    if (!td || !td.closest('table')) return;
    var k = e.key, isSel = el.tagName === 'SELECT';
    if (k !== 'Enter' && e.keyCode === 13) k = 'Enter'; // แป้นพิมพ์จอบางรุ่น (Android) ไม่ส่งชื่อปุ่ม
    if (k === 'Tab') {
      go(e, sequential(el, e.shiftKey ? -1 : 1)); // ไม่มีช่องต่อในตาราง: ปล่อยให้ Tab ทำงานตามเดิม
    } else if (k === 'Enter') {
      // ไม่มีช่องถัดไปในคอลัมน์: ปล่อยให้ Enter ทำงานตามเดิม (เช่น ส่งฟอร์มค้นหา)
      go(e, vertical(td, e.shiftKey ? -1 : 1));
    } else if (k === 'ArrowDown' && !isSel) {
      go(e, vertical(td, 1));
    } else if (k === 'ArrowUp' && !isSel) {
      go(e, vertical(td, -1));
    } else if ((k === 'ArrowRight' || k === 'ArrowLeft') && !isSel) {
      var right = k === 'ArrowRight';
      if (el.type === 'checkbox' || caretAt(el, right)) go(e, horizontal(el, right ? 1 : -1));
    }
  }, false);

  // แป้นพิมพ์บนจอ (iPad / แท็บเล็ต): ให้ปุ่ม Enter แสดงเป็น "ถัดไป" ในช่องกรอกของตาราง
  document.addEventListener('focusin', function (e) {
    var el = e.target;
    if (el && el.tagName === 'INPUT' && !el.hasAttribute('enterkeyhint') && usable(el) && el.closest('td,th') && el.closest('table')) {
      el.setAttribute('enterkeyhint', 'next');
    }
  }, false);
})();
