/**
 * Shared Frontend API, Security (CSRF & XSS), Session Guard, and UI Utilities
 */

const DSS = (() => {
  const path = window.location.pathname;
  const frontendMarker = '/frontend/';
  const idx = path.indexOf(frontendMarker);
  const projectRoot = idx !== -1 ? path.substring(0, idx) : '';

  const BACKEND_BASE = `${projectRoot}/backend`;
  const FRONTEND_BASE = `${projectRoot}/frontend`;

  let csrfToken = null;
  let currentUser = null;

  function escapeHtml(value) {
    if (value === null || value === undefined) return '';
    return String(value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function urlFrontend(relPath) {
    return `${FRONTEND_BASE}/${relPath.replace(/^\/+/, '')}`;
  }

  function urlBackend(relPath) {
    return `${BACKEND_BASE}/${relPath.replace(/^\/+/, '')}`;
  }

  async function fetchSession() {
    const res = await fetch(urlBackend('auth/session.php'), {
      method: 'GET',
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
    });
    const data = await res.json();
    if (data.csrf_token) {
      csrfToken = data.csrf_token;
    }
    currentUser = data.user || null;
    return data;
  }

  async function ensureCsrfToken() {
    if (csrfToken) return csrfToken;
    await fetchSession();
    return csrfToken;
  }

  async function apiFetch(endpoint, options = {}) {
    const method = (options.method || 'GET').toUpperCase();
    const headers = Object.assign({ Accept: 'application/json' }, options.headers || {});

    if (method !== 'GET' && method !== 'HEAD') {
      const token = await ensureCsrfToken();
      if (token) {
        headers['X-CSRF-Token'] = token;
      }
      if (options.body && !(options.body instanceof FormData) && !headers['Content-Type']) {
        headers['Content-Type'] = 'application/json';
      }
    }

    const res = await fetch(urlBackend(endpoint), {
      method,
      credentials: 'same-origin',
      headers,
      body: options.body && typeof options.body === 'object' && !(options.body instanceof FormData)
        ? JSON.stringify(options.body)
        : options.body,
    });

    let payload;
    try {
      payload = await res.json();
    } catch {
      throw new Error('Server returned an unexpected response.');
    }

    if (payload.csrf_token) {
      csrfToken = payload.csrf_token;
    }

    if (res.status === 401 && !options.skipAuthRedirect) {
      window.location.href = urlFrontend('login.html');
      throw new Error(payload.message || 'Session expired.');
    }

    if (!res.ok || payload.success === false) {
      const err = new Error(payload.message || `Request failed (${res.status})`);
      err.payload = payload;
      err.status = res.status;
      throw err;
    }

    return payload;
  }

  function showAlert(containerOrId, message, type = 'danger') {
    const el = typeof containerOrId === 'string'
      ? document.getElementById(containerOrId)
      : containerOrId;
    if (!el) return;

    if (!message) {
      el.innerHTML = '';
      return;
    }

    el.innerHTML = `
      <div class="alert alert-${escapeHtml(type)} alert-dismissible fade show" role="alert">
        ${escapeHtml(message)}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    `;
  }

  function showToast(message, type = 'success') {
    let container = document.getElementById('dssToastContainer');
    if (!container) {
      container = document.createElement('div');
      container.id = 'dssToastContainer';
      container.className = 'dss-toast-container';
      document.body.appendChild(container);
    }

    const bgMap = {
      success: 'bg-success text-white',
      danger: 'bg-danger text-white',
      warning: 'bg-warning text-dark',
      info: 'bg-primary text-white',
    };

    const toast = document.createElement('div');
    toast.className = `p-3 rounded-3 shadow-sm d-flex align-items-center justify-content-between gap-2 ${bgMap[type] || bgMap.info}`;
    toast.innerHTML = `
      <span class="small fw-medium">${escapeHtml(message)}</span>
      <button type="button" class="btn-close ${type === 'warning' ? '' : 'btn-close-white'} btn-sm" aria-label="Close"></button>
    `;
    toast.querySelector('button').addEventListener('click', () => toast.remove());
    container.appendChild(toast);

    setTimeout(() => {
      toast.remove();
    }, 4500);
  }

  function confirmAction(title, message, confirmLabel = 'Confirm Delete', btnClass = 'btn-danger') {
    return new Promise((resolve) => {
      let modalEl = document.getElementById('dssConfirmModal');
      if (!modalEl) {
        modalEl = document.createElement('div');
        modalEl.id = 'dssConfirmModal';
        modalEl.className = 'modal fade';
        modalEl.tabIndex = -1;
        modalEl.innerHTML = `
          <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
              <div class="modal-header">
                <h5 class="modal-title" id="dssConfirmTitle"></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
              </div>
              <div class="modal-body" id="dssConfirmBody"></div>
              <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn" id="dssConfirmBtn"></button>
              </div>
            </div>
          </div>
        `;
        document.body.appendChild(modalEl);
      }

      modalEl.querySelector('#dssConfirmTitle').textContent = title;
      modalEl.querySelector('#dssConfirmBody').textContent = message;
      const okBtn = modalEl.querySelector('#dssConfirmBtn');
      okBtn.className = `btn ${btnClass}`;
      okBtn.textContent = confirmLabel;

      const bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
      let resolved = false;

      const onConfirm = () => {
        resolved = true;
        cleanup();
        bsModal.hide();
        resolve(true);
      };

      const onHide = () => {
        if (!resolved) {
          cleanup();
          resolve(false);
        }
      };

      const cleanup = () => {
        okBtn.removeEventListener('click', onConfirm);
        modalEl.removeEventListener('hidden.bs.modal', onHide);
      };

      okBtn.addEventListener('click', onConfirm);
      modalEl.addEventListener('hidden.bs.modal', onHide);
      bsModal.show();
    });
  }

  function initSidebar() {
    const toggleBtn = document.getElementById('sidebarToggleBtn');
    const sidebar = document.getElementById('dssSidebar');
    const backdrop = document.getElementById('dssSidebarBackdrop');
    if (!toggleBtn || !sidebar || !backdrop) return;

    const close = () => {
      sidebar.classList.remove('open');
      backdrop.classList.remove('show');
    };

    toggleBtn.addEventListener('click', () => {
      sidebar.classList.toggle('open');
      backdrop.classList.toggle('show');
    });
    backdrop.addEventListener('click', close);
  }

  async function requireAuth(expectedRole) {
    initSidebar();
    try {
      const session = await fetchSession();
      if (!session.authenticated || !session.user) {
        window.location.href = urlFrontend('login.html');
        return null;
      }

      if (expectedRole && session.user.role !== expectedRole) {
        window.location.href = session.user.role === 'admin'
          ? urlFrontend('admin/dashboard.html')
          : urlFrontend('student/dashboard.html');
        return null;
      }

      const nameEl = document.getElementById('topbarUserName');
      const roleEl = document.getElementById('topbarUserRole');
      if (nameEl) {
        nameEl.textContent = session.user.full_name || session.user.email;
      }
      if (roleEl) {
        roleEl.textContent = session.user.role === 'admin'
          ? 'Administrator'
          : `Student (${session.user.student_code || ''})`;
      }

      const logoutBtn = document.getElementById('logoutBtn');
      if (logoutBtn) {
        logoutBtn.addEventListener('click', async () => {
          try {
            await apiFetch('auth/logout.php', { method: 'POST', body: {} });
          } catch {
            // Even if session already expired, redirect to login
          }
          window.location.href = urlFrontend('login.html');
        });
      }

      return session.user;
    } catch {
      window.location.href = urlFrontend('login.html');
      return null;
    }
  }

  function formatScore(val, decimals = 2) {
    if (val === null || val === undefined || Number.isNaN(Number(val))) return '—';
    return Number(val).toFixed(decimals);
  }

  return {
    escapeHtml,
    urlFrontend,
    urlBackend,
    fetchSession,
    apiFetch,
    showAlert,
    showToast,
    confirmAction,
    requireAuth,
    formatScore,
    getUser: () => currentUser,
  };
})();
