/* eWarung - interaksi ringan tanpa framework */
(function () {
  'use strict';

  const rupiah = (n) => 'Rp' + Math.round(n).toLocaleString('id-ID');
  window.ewarung = { rupiah };

  // Toast: hilang otomatis
  window.ewarung.toast = function (msg, type) {
    const box = document.getElementById('toasts');
    if (!box) return;
    const t = document.createElement('div');
    t.className = 'toast' + (type ? ' toast-' + type : '');
    t.textContent = msg;
    box.appendChild(t);
    hide(t);
  };
  function hide(el) {
    setTimeout(() => { el.style.opacity = '0'; setTimeout(() => el.remove(), 350); }, 2800);
  }
  document.querySelectorAll('.toast').forEach(hide);

  // Carousel banner
  document.querySelectorAll('[data-carousel]').forEach((root) => {
    const track = root.querySelector('.slides');
    const dots = Array.from(root.querySelectorAll('.dots button'));
    const n = track.children.length;
    let i = 0, timer;
    const go = (k) => {
      i = (k + n) % n;
      track.style.transform = 'translateX(' + (-i * 100) + '%)';
      dots.forEach((d, j) => d.classList.toggle('active', j === i));
    };
    const start = () => { clearInterval(timer); timer = setInterval(() => go(i + 1), 4500); };
    dots.forEach((d, j) => d.addEventListener('click', () => { go(j); start(); }));
    let x0 = null;
    root.addEventListener('touchstart', (e) => { x0 = e.touches[0].clientX; }, { passive: true });
    root.addEventListener('touchend', (e) => {
      if (x0 === null) return;
      const dx = e.changedTouches[0].clientX - x0;
      if (Math.abs(dx) > 40) { go(i + (dx < 0 ? 1 : -1)); start(); }
      x0 = null;
    });
    go(0); start();
  });

  // Countdown (flash sale / batas bayar). data-countdown="unix detik", data-format="hms|ms"
  document.querySelectorAll('[data-countdown]').forEach((el) => {
    const end = parseInt(el.dataset.countdown, 10) * 1000;
    const pad = (v) => String(v).padStart(2, '0');
    const tick = () => {
      let s = Math.max(0, Math.floor((end - Date.now()) / 1000));
      const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), sec = s % 60;
      if (el.dataset.format === 'boxes') {
        el.innerHTML = '<span>' + pad(h) + '</span><span>' + pad(m) + '</span><span>' + pad(sec) + '</span>';
      } else {
        el.textContent = (h > 0 ? pad(h) + ':' : '') + pad(m) + ':' + pad(sec);
      }
      if (s <= 0) { clearInterval(iv); el.dispatchEvent(new CustomEvent('countdown:end', { bubbles: true })); }
    };
    const iv = setInterval(tick, 1000);
    tick();
  });

  // Stepper jumlah
  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-step]');
    if (!btn) return;
    const wrap = btn.closest('.qty');
    const input = wrap.querySelector('input');
    const max = parseInt(input.max || '9999', 10);
    const min = parseInt(input.min || '1', 10);
    let v = parseInt(input.value || '1', 10) + parseInt(btn.dataset.step, 10);
    v = Math.min(max, Math.max(min, v));
    if (String(v) !== input.value) {
      input.value = v;
      input.dispatchEvent(new Event('change', { bubbles: true }));
    }
  });

  // Keranjang: pilih item & total
  const cartForm = document.getElementById('cart-form');
  if (cartForm) {
    const all = cartForm.querySelectorAll('[data-check-all]');
    const items = () => Array.from(cartForm.querySelectorAll('input[name="items[]"]:not(:disabled)'));
    const recalc = () => {
      let total = 0, count = 0;
      items().forEach((c) => {
        const row = c.closest('[data-row]');
        const qty = parseInt(row.querySelector('[data-qty]').value, 10) || 0;
        const price = parseInt(row.dataset.price, 10);
        row.querySelector('[data-row-sub]').textContent = rupiah(price * qty);
        if (c.checked) { total += price * qty; count += qty; }
      });
      cartForm.querySelector('[data-total]').textContent = rupiah(total);
      cartForm.querySelector('[data-count]').textContent = count;
      cartForm.querySelector('[data-checkout]').disabled = count === 0;
      const allChecked = items().length > 0 && items().every((c) => c.checked);
      all.forEach((a) => { a.checked = allChecked; });
    };
    all.forEach((a) => a.addEventListener('change', () => { items().forEach((c) => { c.checked = a.checked; }); recalc(); }));
    cartForm.addEventListener('change', (e) => {
      if (e.target.matches('[data-qty]')) {
        const row = e.target.closest('[data-row]');
        const fd = new FormData();
        fd.append('_csrf', document.querySelector('meta[name="csrf-token"]').content);
        fd.append('action', 'update');
        fd.append('cart_id', row.dataset.row);
        fd.append('qty', e.target.value);
        fetch(cartForm.dataset.updateUrl, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' } })
          .then((r) => r.json())
          .then((d) => {
            if (d.qty !== undefined && String(d.qty) !== e.target.value) { e.target.value = d.qty; recalc(); }
            const badge = document.querySelector('[data-cart-count]');
            if (badge && d.count !== undefined) badge.textContent = d.count;
            if (d.message) window.ewarung.toast(d.message, 'error');
          }).catch(() => window.ewarung.toast('Gagal memperbarui keranjang', 'error'));
      }
      recalc();
    });
    recalc();
  }

  // Checkout: perbarui total saat opsi kirim berubah
  const ck = document.getElementById('checkout-form');
  if (ck) {
    const sub = parseInt(ck.dataset.subtotal, 10);
    const upd = () => {
      const s = ck.querySelector('input[name="shipping"]:checked');
      const cost = s ? parseInt(s.dataset.cost, 10) : 0;
      ck.querySelectorAll('[data-ship-cost]').forEach((el) => { el.textContent = cost === 0 ? 'Gratis' : rupiah(cost); });
      ck.querySelectorAll('[data-grand]').forEach((el) => { el.textContent = rupiah(sub + cost); });
    };
    ck.addEventListener('change', upd);
    ck.addEventListener('submit', () => {
      const b = ck.querySelector('button[type="submit"]');
      b.disabled = true; b.textContent = 'Memproses...';
    });
    upd();
  }

  // Konfirmasi aksi berbahaya
  document.addEventListener('submit', (e) => {
    const msg = e.target.dataset.confirm;
    if (msg && !window.confirm(msg)) e.preventDefault();
  });
})();
