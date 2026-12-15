/* ============================================================
 * Saylo Herbs India — Storefront API & Security Helpers (api.js)
 * Extracted from public/index.html (Phase 4 modularization)
 * ============================================================ */

var WA = '919822966574';
var API_URL = 'saylo_api.php';
var USE_API = true;

var _publicDataPromise = null;

/**
 * Escape untrusted text before inserting into HTML strings.
 */
function escapeHtml(value) {
  if (value === null || value === undefined) return '';
  return String(value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

/**
 * Allow only relative /images/ paths or http(s) URLs for images.
 */
function safeAssetUrl(url) {
  if (!url || typeof url !== 'string') return '';
  var trimmed = url.trim();
  if (/^(\.\/|\/)images\/[a-zA-Z0-9._\-\/]+$/.test(trimmed) && trimmed.indexOf('..') === -1) {
    return trimmed;
  }
  if (/^https?:\/\//i.test(trimmed)) {
    return trimmed;
  }
  return '';
}

/**
 * Allow only http(s) URLs for external links (social profiles, etc.).
 */
function safeExternalUrl(url) {
  if (!url || typeof url !== 'string') return '';
  var trimmed = url.trim();
  if (/^https?:\/\//i.test(trimmed)) return trimmed;
  return '';
}

/**
 * Validate a YouTube video ID (strict 11-char ID).
 */
function isValidYtId(id) {
  return typeof id === 'string' && /^[A-Za-z0-9_-]{11}$/.test(id);
}

/**
 * Extract a validated 11-char YouTube ID from a URL or bare ID.
 */
function getYtId(url) {
  if (!url || typeof url !== 'string') return '';
  var trimmed = url.trim();
  if (isValidYtId(trimmed)) return trimmed;
  var m = trimmed.match(/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/);
  return m ? m[1] : '';
}

/**
 * Fetch public_data once and cache the in-flight/resolved promise.
 * Pass forceRefresh=true (e.g. manualSync) to bypass the cache.
 */
function fetchPublicData(forceRefresh) {
  if (forceRefresh || !_publicDataPromise) {
    _publicDataPromise = fetch(API_URL + '?action=public_data')
      .then(function (r) {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
      })
      .catch(function (err) {
        _publicDataPromise = null;
        throw err;
      });
  }
  return _publicDataPromise;
}

/**
 * Generic API helper preserved for compatibility.
 */
function apiCall(params, cb) {
  var url = API_URL + '?action=' + encodeURIComponent(params.action || '');
  var opts = { method: params.method || 'GET' };
  if (params.body) {
    opts.method = 'POST';
    opts.headers = { 'Content-Type': 'application/json' };
    opts.body = JSON.stringify(params.body);
  }
  fetch(url, opts)
    .then(function (r) { return r.json(); })
    .then(function (d) { cb(null, d); })
    .catch(function (e) { cb(e, null); });
}
