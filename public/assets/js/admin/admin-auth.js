/* ============================================================
 * Saylo Herbs India — Admin Authentication (admin-auth.js)
 * Pure server-side session login/logout — zero hardcoded secrets
 * ============================================================ */

var _adminInitialized = false;

function showLoginError(msg) {
  var errEl = document.getElementById('loginErr');
  if (!errEl) return;
  errEl.textContent = msg || 'Login failed. Please try again.';
  errEl.style.display = 'block';
}

function hideLoginError() {
  var errEl = document.getElementById('loginErr');
  if (errEl) errEl.style.display = 'none';
}

function markAuthenticated(csrfToken) {
  setAdminCsrfToken(csrfToken);
  document.body.classList.add('admin-authenticated');
  hideLoginError();
  var pwInput = document.getElementById('loginPw');
  if (pwInput) pwInput.value = '';
  if (!_adminInitialized) {
    _adminInitialized = true;
    if (typeof initAdmin === 'function') initAdmin();
  } else if (typeof refreshAllAdminViews === 'function') {
    refreshAllAdminViews();
  }
}

function handleSessionExpired() {
  setAdminCsrfToken('');
  document.body.classList.remove('admin-authenticated');
  showLoginError('Session expired. Please sign in again.');
}

function checkAdminSession() {
  adminApi('admin_check', null, 'GET')
    .then(function (res) {
      if (res.ok && res.data && res.data.logged_in && res.data.csrf_token) {
        markAuthenticated(res.data.csrf_token);
      } else {
        setAdminCsrfToken('');
        document.body.classList.remove('admin-authenticated');
      }
    })
    .catch(function () {
      document.body.classList.remove('admin-authenticated');
    });
}

function doLogin() {
  var pwEl = document.getElementById('loginPw');
  var btn = document.getElementById('loginSubmitBtn');
  var pw = pwEl ? pwEl.value : '';
  if (!pw) {
    showLoginError('Please enter your admin password.');
    return;
  }

  hideLoginError();
  if (btn) btn.disabled = true;

  adminApi('admin_login', { password: pw }, 'POST')
    .then(function (res) {
      if (btn) btn.disabled = false;
      if (res.ok && res.data && res.data.logged_in && res.data.csrf_token) {
        markAuthenticated(res.data.csrf_token);
      } else {
        showLoginError(res.error || 'Invalid credentials.');
      }
    })
    .catch(function () {
      if (btn) btn.disabled = false;
      showLoginError('Unable to reach authentication server.');
    });
}

function doLogout() {
  adminApi('admin_logout', {}, 'POST')
    .then(function () {
      setAdminCsrfToken('');
      document.body.classList.remove('admin-authenticated');
      hideLoginError();
      toast('Signed out successfully');
    })
    .catch(function () {
      setAdminCsrfToken('');
      document.body.classList.remove('admin-authenticated');
    });
}
