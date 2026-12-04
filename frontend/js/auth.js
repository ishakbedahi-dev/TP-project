/**
 * Authentication & One-Time Admin Setup Page Controller
 */

document.addEventListener('DOMContentLoaded', async () => {
  const loginForm = document.getElementById('loginForm');
  const setupForm = document.getElementById('setupAdminForm');

  if (loginForm) {
    const setupNotice = document.getElementById('setupNotice');
    try {
      const session = await DSS.fetchSession();
      if (session.authenticated && session.user) {
        window.location.href = DSS.urlFrontend(
          session.user.role === 'admin' ? 'admin/dashboard.html' : 'student/dashboard.html'
        );
        return;
      }
      if (!session.admin_initialized && setupNotice) {
        setupNotice.classList.remove('d-none');
      }
    } catch (err) {
      DSS.showAlert('authAlert', err.message || 'Unable to verify server connection.', 'danger');
    }

    loginForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      DSS.showAlert('authAlert', '');

      const email = document.getElementById('email').value.trim();
      const password = document.getElementById('password').value;
      const submitBtn = document.getElementById('loginSubmitBtn');

      if (!email || !password) {
        DSS.showAlert('authAlert', 'Please enter both your email and password.', 'warning');
        return;
      }

      submitBtn.disabled = true;
      submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Signing in...';

      try {
        const res = await DSS.apiFetch('auth/login.php', {
          method: 'POST',
          body: { email, password },
          skipAuthRedirect: true,
        });
        window.location.href = DSS.urlFrontend(res.redirect);
      } catch (err) {
        DSS.showAlert('authAlert', err.message || 'Login failed.', 'danger');
        submitBtn.disabled = false;
        submitBtn.innerHTML = '<i class="bi bi-box-arrow-in-right me-2"></i>Sign In';
      }
    });
  }

  if (setupForm) {
    const lockedBox = document.getElementById('setupLockedBox');
    try {
      const status = await DSS.apiFetch('auth/setup_admin.php', {
        method: 'GET',
        skipAuthRedirect: true,
      });
      if (status.admin_exists) {
        setupForm.classList.add('d-none');
        if (lockedBox) lockedBox.classList.remove('d-none');
        return;
      }
    } catch (err) {
      DSS.showAlert('setupAlert', err.message || 'Unable to connect to setup endpoint.', 'danger');
    }

    setupForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      DSS.showAlert('setupAlert', '');

      const email = document.getElementById('adminEmail').value.trim();
      const password = document.getElementById('adminPassword').value;
      const confirmPassword = document.getElementById('adminConfirmPassword').value;
      const submitBtn = document.getElementById('setupSubmitBtn');

      if (password.length < 8) {
        DSS.showAlert('setupAlert', 'Password must be at least 8 characters long.', 'warning');
        return;
      }
      if (password !== confirmPassword) {
        DSS.showAlert('setupAlert', 'Passwords do not match.', 'warning');
        return;
      }

      submitBtn.disabled = true;
      submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Initializing...';

      try {
        const res = await DSS.apiFetch('auth/setup_admin.php', {
          method: 'POST',
          body: { email, password, confirm_password: confirmPassword },
          skipAuthRedirect: true,
        });
        DSS.showAlert('setupAlert', res.message, 'success');
        setupForm.reset();
        setTimeout(() => {
          window.location.href = DSS.urlFrontend('login.html');
        }, 1600);
      } catch (err) {
        DSS.showAlert('setupAlert', err.message || 'Failed to initialize admin.', 'danger');
        submitBtn.disabled = false;
        submitBtn.innerHTML = '<i class="bi bi-shield-check me-2"></i>Create Initial Admin Account';
      }
    });
  }
});
