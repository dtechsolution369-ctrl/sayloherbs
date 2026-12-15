/* ============================================================
 * Saylo Herbs India — Reversible WebP Image Delivery (image-opt.js)
 * Serves verified WebP <picture> sources with automatic fallback
 * to the original PNG/JPEG URL on unmapped or failed images.
 * ============================================================ */

var _imageOptMap = {};

function normalizeImageKey(url) {
  if (!url || typeof url !== 'string') return '';
  var u = url.trim();
  if (u.indexOf('..') !== -1) return '';
  if (u.indexOf('./images/') === 0) u = u.slice(1);
  else if (u.indexOf('images/') === 0) u = '/' + u;
  return /^\/images\/[a-zA-Z0-9._\-\/]+$/.test(u) ? u : '';
}

function safeOptimizedUrl(url) {
  if (!url || typeof url !== 'string') return '';
  var u = url.trim();
  if (u.indexOf('..') !== -1) return '';
  return /^\/assets\/images\/optimized\/[a-zA-Z0-9._\-\/]+\.webp$/.test(u) ? u : '';
}

var ImageOpt = {
  setMap: function (map) {
    _imageOptMap = {};
    if (!map || typeof map !== 'object') return;
    Object.keys(map).forEach(function (k) {
      var norm = normalizeImageKey(k);
      var entry = map[k];
      if (!norm || !entry || typeof entry !== 'object') return;
      var webp = safeOptimizedUrl(entry.webp);
      if (!webp) return;
      var clean = { webp: webp, w: parseInt(entry.w, 10) || 0, h: parseInt(entry.h, 10) || 0 };
      if (typeof entry.srcset === 'string' && entry.srcset.trim()) {
        var validParts = entry.srcset.split(',').map(function (part) {
          var tokens = part.trim().split(/\s+/);
          var url = safeOptimizedUrl(tokens[0] || '');
          var desc = tokens[1] || '';
          return (url && /^\d+w$/.test(desc)) ? (url + ' ' + desc) : '';
        }).filter(Boolean);
        if (validParts.length > 0) {
          clean.srcset = validParts.join(', ');
          if (typeof entry.sizes === 'string' && /^[a-zA-Z0-9\s(),:\-%]+$/.test(entry.sizes)) {
            clean.sizes = entry.sizes;
          }
        }
      }
      _imageOptMap[norm] = clean;
    });
  },

  lookup: function (origUrl) {
    var key = normalizeImageKey(origUrl);
    return key && _imageOptMap[key] ? _imageOptMap[key] : null;
  },

  fallbackFromBrokenPicture: function (img) {
    if (!img || img.dataset.optRetried === '1') return;
    var pic = img.parentElement;
    if (!pic || pic.tagName !== 'PICTURE') return;
    var sources = pic.querySelectorAll('source');
    if (!sources.length) return;
    img.dataset.optRetried = '1';
    sources.forEach(function (s) { s.parentNode.removeChild(s); });
    var orig = img.getAttribute('data-orig-src') || img.getAttribute('src') || '';
    var safe = safeAssetUrl(orig);
    if (safe) {
      img.removeAttribute('srcset');
      img.src = safe;
    }
  },

  pictureHtml: function (origUrl, opts) {
    opts = opts || {};
    var safeOrig = safeAssetUrl(origUrl);
    if (!safeOrig) return '';
    var attrs = 'src="' + escapeHtml(safeOrig) + '" alt="' + escapeHtml(opts.alt || '') + '"';
    if (opts.cls) attrs += ' class="' + escapeHtml(opts.cls) + '"';
    if (opts.loading) attrs += ' loading="' + escapeHtml(opts.loading) + '"';
    if (opts.decoding) attrs += ' decoding="' + escapeHtml(opts.decoding) + '"';
    if (opts.fetchPriority) attrs += ' fetchpriority="' + escapeHtml(opts.fetchPriority) + '"';
    if (opts.width) attrs += ' width="' + (parseInt(opts.width, 10) || 0) + '"';
    if (opts.height) attrs += ' height="' + (parseInt(opts.height, 10) || 0) + '"';
    if (opts.style) attrs += ' style="' + escapeHtml(opts.style) + '"';

    var entry = ImageOpt.lookup(safeOrig);
    if (!entry) {
      return '<img ' + attrs + '>';
    }
    var srcAttr = entry.srcset
      ? 'srcset="' + escapeHtml(entry.srcset) + '"' + (entry.sizes ? ' sizes="' + escapeHtml(entry.sizes) + '"' : '')
      : 'srcset="' + escapeHtml(entry.webp) + '"';
    return '<picture class="opt-pic">'
      + '<source type="image/webp" ' + srcAttr + '>'
      + '<img ' + attrs + ' data-orig-src="' + escapeHtml(safeOrig) + '">'
      + '</picture>';
  },

  createPictureElement: function (origUrl, opts) {
    opts = opts || {};
    var safeOrig = safeAssetUrl(origUrl);
    if (!safeOrig) return null;
    var img = document.createElement('img');
    img.src = safeOrig;
    img.alt = opts.alt || '';
    if (opts.cls) img.className = opts.cls;
    if (opts.loading) img.loading = opts.loading;
    if (opts.decoding) img.decoding = opts.decoding;
    if (opts.fetchPriority) img.fetchPriority = opts.fetchPriority;
    if (opts.width) img.width = parseInt(opts.width, 10) || 0;
    if (opts.height) img.height = parseInt(opts.height, 10) || 0;
    if (opts.style) img.style.cssText = opts.style;

    var entry = ImageOpt.lookup(safeOrig);
    if (!entry) {
      return img;
    }
    img.setAttribute('data-orig-src', safeOrig);
    var pic = document.createElement('picture');
    pic.className = 'opt-pic';
    var source = document.createElement('source');
    source.type = 'image/webp';
    source.srcset = entry.srcset || entry.webp;
    if (entry.srcset && entry.sizes) source.sizes = entry.sizes;
    pic.appendChild(source);
    pic.appendChild(img);
    return pic;
  },

  checkExistingPictures: function () {
    document.querySelectorAll('picture.opt-pic > img').forEach(function (img) {
      if (img.complete && img.naturalWidth === 0) {
        ImageOpt.fallbackFromBrokenPicture(img);
      }
    });
  }
};

// Capture-phase fallback handles failed WebP <source> loads (including HTTP 404).
document.addEventListener('error', function (ev) {
  var target = ev && ev.target;
  if (target && target.tagName === 'IMG' && target.parentElement && target.parentElement.tagName === 'PICTURE') {
    ImageOpt.fallbackFromBrokenPicture(target);
  }
}, true);

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', ImageOpt.checkExistingPictures);
} else {
  ImageOpt.checkExistingPictures();
}
