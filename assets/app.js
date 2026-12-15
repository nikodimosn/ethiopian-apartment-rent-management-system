// Esru Rent — small UI helpers (no dependencies)
(function () {
  const toastEl = document.getElementById('toast');
  window.toast = function (msg) {
    if (!toastEl) return;
    toastEl.textContent = msg;
    toastEl.classList.add('show');
    clearTimeout(window.__t);
    window.__t = setTimeout(() => toastEl.classList.remove('show'), 2200);
  };

  // Copy buttons: <button data-copy="1000123456">
  document.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-copy]');
    if (!b) return;
    e.preventDefault();
    const text = b.getAttribute('data-copy');
    try {
      await navigator.clipboard.writeText(text);
    } catch (_) {
      const ta = document.createElement('textarea');
      ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
      document.body.appendChild(ta); ta.select(); document.execCommand('copy'); ta.remove();
    }
    toast('Copied: ' + text);
  });

  // File inputs with preview: <label class="drop"><input type="file" data-preview>...
  document.querySelectorAll('input[type=file][data-preview]').forEach((inp) => {
    inp.addEventListener('change', () => {
      const drop = inp.closest('.drop');
      const f = inp.files && inp.files[0];
      if (!drop || !f) return;
      drop.classList.add('has-file');
      let img = drop.querySelector('img.preview');
      const name = drop.querySelector('.fname');
      if (name) name.textContent = f.name;
      if (f.type.startsWith('image/')) {
        if (!img) { img = document.createElement('img'); img.className = 'preview'; drop.appendChild(img); }
        img.src = URL.createObjectURL(f);
      }
    });
  });

  // Bill selection total on pay page
  const totalEl = document.querySelector('[data-total]');
  if (totalEl) {
    const amountInput = document.querySelector('input[name=amount]');
    const boxes = document.querySelectorAll('input[data-amount]');
    const update = () => {
      let t = 0;
      boxes.forEach((b) => { if (b.checked) t += parseFloat(b.dataset.amount); });
      totalEl.textContent = t.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      if (amountInput && !amountInput.dataset.touched) amountInput.value = t ? t.toFixed(2) : '';
      document.querySelectorAll('[data-copy-total]').forEach((el) => el.setAttribute('data-copy', t.toFixed(2)));
    };
    boxes.forEach((b) => b.addEventListener('change', update));
    if (amountInput) amountInput.addEventListener('input', () => (amountInput.dataset.touched = '1'));
    update();
  }

  // Modals: <button data-open="id"> ... <div class="modal" id="id">
  document.addEventListener('click', (e) => {
    const o = e.target.closest('[data-open]');
    if (o) { e.preventDefault(); document.getElementById(o.dataset.open)?.classList.add('open'); return; }
    if (e.target.classList.contains('modal') || e.target.closest('[data-close]')) {
      e.target.closest('.modal')?.classList.remove('open');
    }
  });

  // Confirm forms: <form data-confirm="Are you sure?">
  document.querySelectorAll('form[data-confirm]').forEach((f) =>
    f.addEventListener('submit', (e) => { if (!confirm(f.dataset.confirm)) e.preventDefault(); })
  );

  // Prevent double submit
  document.querySelectorAll('form').forEach((f) =>
    f.addEventListener('submit', () => {
      setTimeout(() => f.querySelectorAll('button[type=submit]').forEach((b) => (b.disabled = true)), 0);
    })
  );

  // Live search filter: <input data-filter="#listId">
  document.querySelectorAll('input[data-filter]').forEach((inp) => {
    const list = document.querySelector(inp.dataset.filter);
    inp.addEventListener('input', () => {
      const q = inp.value.toLowerCase();
      list.querySelectorAll('[data-search]').forEach((el) => {
        el.style.display = el.dataset.search.toLowerCase().includes(q) ? '' : 'none';
      });
    });
  });

  if ('serviceWorker' in navigator && location.protocol === 'https:') {
    navigator.serviceWorker.register((window.ESRU_BASE || '') + '/sw.js').catch(() => {});
  }
})();
