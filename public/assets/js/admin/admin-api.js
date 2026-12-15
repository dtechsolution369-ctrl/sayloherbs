/* ============================================================
 * Saylo Herbs India — Admin API & Utilities (admin-api.js)
 * Server-side session + CSRF token kept strictly in memory
 * ============================================================ */

var ADMIN_API_URL = 'saylo_api.php';
var _adminCsrfToken = '';
var _adminWA = '919822966574';

function setAdminCsrfToken(token) {
  _adminCsrfToken = typeof token === 'string' ? token : '';
}

function getAdminCsrfToken() {
  return _adminCsrfToken;
}

function getWA() {
  return _adminWA || '919822966574';
}

function adminEscapeHtml(value) {
  if (value === null || value === undefined) return '';
  return String(value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function adminSafeAssetUrl(url) {
  if (!url || typeof url !== 'string') return '';
  var t = url.trim();
  if (/^\/images\/[a-zA-Z0-9._\-\/]+$/.test(t) && t.indexOf('..') === -1) return t;
  if (/^https?:\/\//i.test(t)) return t;
  return '';
}

function adminExtractYtId(input) {
  if (!input || typeof input !== 'string') return '';
  var t = input.trim();
  if (/^[A-Za-z0-9_-]{11}$/.test(t)) return t;
  var m = t.match(/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/);
  return m ? m[1] : '';
}

function adminApi(action, body, method, queryParams) {
  var isFormData = (typeof FormData !== 'undefined' && body instanceof FormData);
  var httpMethod = method || (body !== undefined && body !== null ? 'POST' : 'GET');
  var opts = {
    method: httpMethod,
    credentials: 'same-origin',
    headers: {}
  };

  if (httpMethod === 'POST') {
    if (_adminCsrfToken) {
      opts.headers['X-CSRF-Token'] = _adminCsrfToken;
    }
    if (isFormData) {
      opts.body = body;
    } else {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(body || {});
    }
  }

  var url = ADMIN_API_URL + '?action=' + encodeURIComponent(action);
  if (queryParams && typeof queryParams === 'object') {
    Object.keys(queryParams).forEach(function (k) {
      if (queryParams[k] !== undefined && queryParams[k] !== null && queryParams[k] !== '') {
        url += '&' + encodeURIComponent(k) + '=' + encodeURIComponent(String(queryParams[k]));
      }
    });
  }

  return fetch(url, opts)
    .then(function (r) {
      return r.json().then(function (data) {
        if (r.status === 401 && action !== 'admin_login' && action !== 'admin_check') {
          if (typeof handleSessionExpired === 'function') handleSessionExpired();
        }
        return { status: r.status, ok: r.ok && !!(data && data.ok), data: data ? data.data : null, error: data ? data.error : 'Request failed' };
      });
    });
}

// Legacy callback helper mapped onto authenticated adminApi
function api(action, body, cb) {
  adminApi(action, body)
    .then(function (res) {
      if (cb) cb(null, { ok: res.ok, data: res.data, error: res.error });
    })
    .catch(function (err) {
      if (cb) cb(err, null);
    });
}

function S(k) {
  try { return JSON.parse(localStorage.getItem(k) || 'null'); } catch (e) { return null; }
}
function W(k, v) {
  try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {}
}

function toast(msg) {
  var t = document.getElementById('toast');
  if (!t) return;
  t.textContent = msg;
  t.classList.add('show');
  setTimeout(function () { t.classList.remove('show'); }, 2800);
}

function openModal(id) {
  var el = document.getElementById(id);
  if (el) el.classList.add('open');
}
function closeModal(id) {
  var el = document.getElementById(id);
  if (el) el.classList.remove('open');
}
