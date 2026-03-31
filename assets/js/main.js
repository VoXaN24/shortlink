/* ShortLink — Main JavaScript */

document.addEventListener('DOMContentLoaded', function () {

  // ─── Copy short URL to clipboard ─────────────────────────────────────────
  document.querySelectorAll('[data-copy]').forEach(function (el) {
    el.addEventListener('click', function () {
      const text = el.getAttribute('data-copy');
      navigator.clipboard.writeText(text).then(function () {
        showToast('Copied to clipboard!', 'success');
        const orig = el.innerHTML;
        el.innerHTML = '<i class="bi bi-check-lg me-1"></i>Copied!';
        setTimeout(function () { el.innerHTML = orig; }, 1500);
      }).catch(function () {
        // Fallback for older browsers
        const input = document.createElement('textarea');
        input.value = text;
        input.style.position = 'fixed';
        input.style.opacity = '0';
        document.body.appendChild(input);
        input.select();
        document.execCommand('copy');
        document.body.removeChild(input);
        showToast('Copied to clipboard!', 'success');
      });
    });
  });

  // ─── Toast notifications ─────────────────────────────────────────────────
  window.showToast = function (message, type) {
    type = type || 'info';
    let container = document.querySelector('.toast-container');
    if (!container) {
      container = document.createElement('div');
      container.className = 'toast-container';
      document.body.appendChild(container);
    }
    const id = 'toast-' + Date.now();
    const icons = { success: 'bi-check-circle-fill', danger: 'bi-x-circle-fill', warning: 'bi-exclamation-triangle-fill', info: 'bi-info-circle-fill' };
    const colors = { success: '#22c55e', danger: '#ef4444', warning: '#f59e0b', info: '#4f46e5' };
    const icon = icons[type] || icons.info;
    const color = colors[type] || colors.info;
    const html = `
      <div id="${id}" class="toast align-items-center show border-0 shadow" role="alert" style="border-left:4px solid ${color}!important">
        <div class="d-flex">
          <div class="toast-body d-flex align-items-center gap-2">
            <i class="bi ${icon}" style="color:${color}"></i>
            ${escapeHtml(message)}
          </div>
          <button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
      </div>`;
    container.insertAdjacentHTML('beforeend', html);
    const toastEl = document.getElementById(id);
    setTimeout(function () { toastEl && toastEl.remove(); }, 4000);
  };

  // ─── Confirm delete dialogs ───────────────────────────────────────────────
  document.querySelectorAll('[data-confirm]').forEach(function (el) {
    el.addEventListener('click', function (e) {
      const msg = el.getAttribute('data-confirm') || 'Are you sure?';
      if (!confirm(msg)) {
        e.preventDefault();
        return false;
      }
    });
  });

  // ─── Character counter for text inputs ───────────────────────────────────
  document.querySelectorAll('[data-maxlength]').forEach(function (el) {
    const max = parseInt(el.getAttribute('data-maxlength'));
    const target = document.querySelector(el.getAttribute('data-counter-target'));
    if (!target) return;
    el.addEventListener('input', function () {
      const left = max - el.value.length;
      target.textContent = left + ' characters left';
      target.style.color = left < 20 ? '#ef4444' : '#64748b';
    });
  });

  // ─── Auto-dismiss alerts ──────────────────────────────────────────────────
  document.querySelectorAll('.alert.auto-dismiss').forEach(function (el) {
    setTimeout(function () {
      const bsAlert = bootstrap.Alert.getOrCreateInstance(el);
      bsAlert.close();
    }, 5000);
  });

  // ─── Landing page: URL shortener form validation ──────────────────────────
  const shortenForm = document.getElementById('shortenForm');
  if (shortenForm) {
    shortenForm.addEventListener('submit', function (e) {
      const urlInput = document.getElementById('urlInput');
      if (!urlInput) return;
      const url = urlInput.value.trim();
      if (!url) {
        e.preventDefault();
        urlInput.classList.add('is-invalid');
        return;
      }
      // Basic URL validation
      try {
        const u = new URL(url.startsWith('http') ? url : 'https://' + url);
        if (!['http:', 'https:'].includes(u.protocol)) {
          e.preventDefault();
          urlInput.classList.add('is-invalid');
        }
      } catch {
        e.preventDefault();
        urlInput.classList.add('is-invalid');
      }
    });
    document.getElementById('urlInput')?.addEventListener('input', function () {
      this.classList.remove('is-invalid');
    });
  }

  // ─── Password strength indicator ─────────────────────────────────────────
  const passInput = document.getElementById('passwordInput');
  const strengthBar = document.getElementById('strengthBar');
  if (passInput && strengthBar) {
    passInput.addEventListener('input', function () {
      const val = this.value;
      const score = passwordStrength(val);
      const levels = [
        { label: '', color: '' },
        { label: 'Very Weak', color: '#ef4444' },
        { label: 'Weak',      color: '#f97316' },
        { label: 'Fair',      color: '#f59e0b' },
        { label: 'Good',      color: '#22c55e' },
        { label: 'Strong',    color: '#16a34a' },
      ];
      const lvl = levels[score];
      strengthBar.style.width = (score * 20) + '%';
      strengthBar.style.background = lvl.color;
      const label = document.getElementById('strengthLabel');
      if (label) { label.textContent = lvl.label; label.style.color = lvl.color; }
    });
  }

  function passwordStrength(pw) {
    if (!pw) return 0;
    let s = 0;
    if (pw.length >= 8)  s++;
    if (pw.length >= 12) s++;
    if (/[A-Z]/.test(pw)) s++;
    if (/[0-9]/.test(pw)) s++;
    if (/[^A-Za-z0-9]/.test(pw)) s++;
    return Math.min(s, 5);
  }

  // ─── Toggle password visibility ───────────────────────────────────────────
  document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const target = document.querySelector(btn.getAttribute('data-pw-toggle'));
      if (!target) return;
      if (target.type === 'password') {
        target.type = 'text';
        btn.querySelector('i').className = 'bi bi-eye-slash';
      } else {
        target.type = 'password';
        btn.querySelector('i').className = 'bi bi-eye';
      }
    });
  });

  // ─── Sidebar toggle for mobile (admin) ────────────────────────────────────
  const sidebarToggle = document.getElementById('sidebarToggle');
  const sidebar = document.getElementById('adminSidebar');
  if (sidebarToggle && sidebar) {
    sidebarToggle.addEventListener('click', function () {
      sidebar.classList.toggle('d-none');
    });
  }

  // ─── Utility ──────────────────────────────────────────────────────────────
  function escapeHtml(str) {
    const d = document.createElement('div');
    d.appendChild(document.createTextNode(str));
    return d.innerHTML;
  }

});
