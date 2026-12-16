/* ============================================================
 * Saylo Herbs India — UI Components & Interactions (ui.js)
 * Extracted from public/index.html (Phase 4 modularization)
 * ============================================================ */

var YT_VIDEOS = [];
var tC = 0;
var pickedStar = 0;
var _dbReviews = [];
var _dbReviewSummary = null;
var _orderMode = 'single';
var _orderIdemKey = '';
var _reviewSubmitting = false;
var _orderSubmitting = false;
var _bfSubmitting = {};
var _contactSubmitting = false;
var _nlSubmitting = false;
var DEFAULT_LOGO_URL = '/images/img_1779878019_4503.png';

function normalizeLogoCompareKey(url) {
  if (!url || typeof url !== 'string') return '';
  var u = url.trim();
  if (u.indexOf('./images/') === 0) return u.slice(1);
  if (u.indexOf('images/') === 0) return '/' + u;
  return u;
}

function applySiteLogo(rawUrl) {
  var safeConfigured = safeAssetUrl(rawUrl);
  var activeLogo = safeConfigured || DEFAULT_LOGO_URL;
  var activeKey = normalizeLogoCompareKey(activeLogo);

  document.querySelectorAll('img[data-saylo-logo="1"]').forEach(function (img) {
    var currentRaw = img.getAttribute('data-orig-src') || img.getAttribute('src') || '';
    if (normalizeLogoCompareKey(currentRaw) === activeKey) {
      img.style.display = 'block';
      return;
    }
    var alt = img.getAttribute('alt') || 'Saylo Herbs India';
    var cls = img.className || '';
    var style = img.getAttribute('style') || 'width:100%;height:100%;object-fit:contain;border-radius:50%;display:block;';
    var newHtml = (typeof ImageOpt !== 'undefined' && ImageOpt.pictureHtml)
      ? ImageOpt.pictureHtml(activeLogo, { alt: alt, cls: cls, decoding: 'async', style: style })
      : '<img src="' + escapeHtml(activeLogo) + '" alt="' + escapeHtml(alt) + '" class="' + escapeHtml(cls) + '" decoding="async" style="' + escapeHtml(style) + '">';
    var decorated = newHtml.replace('<img ', '<img data-saylo-logo="1" ');
    var target = (img.parentElement && img.parentElement.tagName === 'PICTURE') ? img.parentElement : img;
    if (target.parentNode) {
      var tmp = document.createElement('div');
      tmp.innerHTML = decorated;
      if (tmp.firstChild) target.parentNode.replaceChild(tmp.firstChild, target);
    }
  });
}

// Runtime fallback if a configured logo URL fails to load (404/network error)
if (typeof document !== 'undefined' && document.addEventListener) {
  document.addEventListener('error', function (e) {
    var img = e.target;
    if (!img || img.tagName !== 'IMG' || img.getAttribute('data-saylo-logo') !== '1') return;
    if (img.getAttribute('data-logo-fallback-applied') === '1') return;
    // Allow image-opt.js one chance to fall back from WebP <source> to original custom logo first
    if (img.dataset && img.dataset.optRetried === '1' && img.getAttribute('data-logo-retried-orig') !== '1') {
      img.setAttribute('data-logo-retried-orig', '1');
      return;
    }
    var currentSrc = img.getAttribute('data-orig-src') || img.getAttribute('src') || '';
    if (normalizeLogoCompareKey(currentSrc) === normalizeLogoCompareKey(DEFAULT_LOGO_URL)) return;
    img.setAttribute('data-logo-fallback-applied', '1');
    if (img.parentElement && img.parentElement.tagName === 'PICTURE') {
      img.parentElement.querySelectorAll('source').forEach(function (s) { s.remove(); });
    }
    img.setAttribute('data-orig-src', DEFAULT_LOGO_URL);
    img.src = DEFAULT_LOGO_URL;
  }, true);
}

// ===== LOADER =====
function initLoader() {
  function hideLoader() {
    var l = document.getElementById('loader');
    if (!l) return;
    l.style.display = 'none';
    l.style.pointerEvents = 'none';
  }
  setTimeout(hideLoader, 1000);
  setTimeout(hideLoader, 2000);
  setTimeout(hideLoader, 3500);
  document.addEventListener('click', hideLoader, { once: true });
  document.addEventListener('touchend', hideLoader, { once: true });
  var ld = document.getElementById('loader');
  if (ld) ld.addEventListener('animationend', hideLoader);
}

// ===== SITE SETTINGS (Social, WA, Logo) =====
function applySiteSettings(d) {
  if (!d || !d.ok || !d.data) return;

  if (d.data.social) {
    var s = d.data.social;
    var ytHref = safeExternalUrl(s.yt);
    var igHref = safeExternalUrl(s.ig);
    var fbHref = safeExternalUrl(s.fb);
    if (ytHref && document.getElementById('ftYt')) document.getElementById('ftYt').href = ytHref;
    if (igHref && document.getElementById('ftIg')) document.getElementById('ftIg').href = igHref;
    if (fbHref && document.getElementById('ftFb')) document.getElementById('ftFb').href = fbHref;
  }

  if (d.data.wa) {
    var wa = String(d.data.wa).replace(/\D/g, '');
    if (wa.length >= 10) {
      window.WA = wa;
      var waDisplay = '+' + wa.slice(0, 2) + ' ' + wa.slice(2, 7) + ' ' + wa.slice(7);
      document.querySelectorAll('a[href*="wa.me"]').forEach(function (el) {
        el.href = el.href.replace(/wa\.me\/\d+/, 'wa.me/' + wa);
      });
      document.querySelectorAll('a[href*="tel:"]').forEach(function (el) {
        el.href = 'tel:+' + wa;
      });
      document.querySelectorAll('[onclick*="wa.me"]').forEach(function (el) {
        el.setAttribute('onclick', el.getAttribute('onclick').replace(/wa\.me\/\d+/g, 'wa.me/' + wa));
      });
      document.querySelectorAll('.tb-phone, .ft-ct').forEach(function (el) {
        if (el.textContent.match(/\d{5}\s*\d{5}/)) {
          el.innerHTML = el.innerHTML.replace(/\d{2}\s*\d{5}\s*\d{5}/, waDisplay.replace('+', ''));
        }
      });
    }
  }

  applySiteLogo(d.data.logo);
}

// ===== YOUTUBE VIDEOS =====
function renderYtVideos() {
  var el = document.getElementById('ytVideos');
  if (!el || !YT_VIDEOS.length) return;
  el.innerHTML = YT_VIDEOS.map(function (v) {
    var id = getYtId(v.id || v.url || '');
    if (!id) return '';
    var title = v.name || v.title || 'Saylo Herbs India';
    var desc = v.desc || v.description || '';
    var thumb = safeAssetUrl(v.thumb) || ('https://img.youtube.com/vi/' + id + '/hqdefault.jpg');
    return '<div class="yt-card" onclick="playYT(\'' + id + '\')">'
      + '<img class="yt-thumb" src="' + escapeHtml(thumb) + '" alt="' + escapeHtml(title) + '" width="240" height="135" loading="lazy" decoding="async">'
      + '<div class="yt-play"><svg viewBox="0 0 24 24"><polygon points="5,3 19,12 5,21"/></svg></div>'
      + '<div class="yt-info"><div class="yt-name">' + escapeHtml(title) + '</div>'
      + (desc ? '<div class="yt-desc">' + escapeHtml(desc) + '</div>' : '')
      + '</div></div>';
  }).filter(Boolean).join('');
}

function loadYtVideos(d) {
  if (d && d.ok && d.data && Array.isArray(d.data.yt_videos)) {
    YT_VIDEOS = d.data.yt_videos;
    renderYtVideos();
    return;
  }
  fetchPublicData()
    .then(function (resp) {
      if (resp && resp.ok && resp.data && Array.isArray(resp.data.yt_videos)) {
        YT_VIDEOS = resp.data.yt_videos;
        renderYtVideos();
      }
    })
    .catch(function () {});
}

function playYT(id) {
  if (!isValidYtId(id)) return;
  var frame = document.getElementById('ytFrame');
  var modal = document.getElementById('ytModal');
  if (frame) frame.src = 'https://www.youtube.com/embed/' + id + '?autoplay=1';
  if (modal) modal.classList.add('open');
}

function closeYT() {
  var modal = document.getElementById('ytModal');
  var frame = document.getElementById('ytFrame');
  if (modal) modal.classList.remove('open');
  if (frame) frame.src = '';
}

// ===== TESTIMONIALS SLIDER =====
function tVis() { return window.innerWidth >= 768 ? 4 : 2; }

function buildTDots() {
  var d = document.getElementById('tDots');
  if (!d) return;
  var tot = document.querySelectorAll('.tc').length;
  var n = Math.ceil(tot / tVis());
  d.innerHTML = Array.from({ length: n }, function (_, i) {
    return '<div class="tdot' + (i === 0 ? ' on' : '') + '" onclick="goT(' + i + ')"></div>';
  }).join('');
}

function goT(n) {
  tC = n;
  var firstCard = document.querySelector('.tc');
  var w = (firstCard ? firstCard.offsetWidth : 150) + 12;
  var track = document.getElementById('tTrack');
  if (track) track.style.transform = 'translateX(-' + (n * tVis() * w) + 'px)';
  document.querySelectorAll('.tdot').forEach(function (d, i) {
    d.classList.toggle('on', i === n);
  });
}

function renderTestimonials(list) {
  var track = document.getElementById('tTrack');
  if (!track) return;
  var STARS = '<svg viewBox="0 0 20 20"><path d="M10 2l2 5h5l-4 3 1.5 5L10 13l-4.5 2L7 10 3 7h5z"/></svg>';
  var AV_SVG = '<svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4" fill="currentColor" opacity=".7"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7" fill="currentColor" opacity=".7"/></svg>';
  var PLAY_BTN = '<div class="tc-play"><div class="play-btn"><svg viewBox="0 0 20 20"><polygon points="6,4 16,10 6,16"/></svg></div></div>';

  track.innerHTML = list.map(function (t) {
    var name = t.name || t.customer_name || '';
    var loc = t.city || t.location || t.loc || '';
    var txt = t.text || t.review_text || '';
    var rating = Math.max(1, Math.min(5, parseInt(t.stars || t.rating || 5, 10) || 5));
    var ytId = getYtId(t.video_url || t.youtube_id || t.video_link || '');

    var thumbInner = ytId
      ? '<img src="https://img.youtube.com/vi/' + ytId + '/hqdefault.jpg" alt="' + escapeHtml(name) + '" width="178" height="120" loading="lazy" decoding="async" style="width:100%;height:100%;object-fit:cover;display:block;border-radius:0;">' + PLAY_BTN
      : '<div class="tc-av">' + AV_SVG + '</div>' + PLAY_BTN;

    var starsHtml = '';
    for (var s = 0; s < rating; s++) starsHtml += STARS;
    var onclickAttr = ytId ? ' onclick="playYT(\'' + ytId + '\')"' : '';

    return '<div class="tc"' + onclickAttr + '>'
      + '<div class="tc-thumb">' + thumbInner + '</div>'
      + '<div class="tc-body">'
      + '<div class="tc-name">' + escapeHtml(name) + '</div>'
      + (loc ? '<div class="tc-loc">' + escapeHtml(loc) + '</div>' : '')
      + '<div class="tc-stars">' + starsHtml + '</div>'
      + (txt ? '<div class="tc-txt">' + escapeHtml(txt) + '</div>' : '')
      + '</div></div>';
  }).join('');

  buildTDots();
}

function loadTestimonials(d) {
  var list = (d && d.ok && d.data && d.data.testimonials) || (d && d.testimonials) || null;
  if (list && list.length > 0) {
    renderTestimonials(list);
    return;
  }
  if (d) return;
  fetchPublicData()
    .then(function (resp) {
      var rows = (resp && resp.ok && resp.data && resp.data.testimonials) || null;
      if (rows && rows.length > 0) renderTestimonials(rows);
    })
    .catch(function () {});
}

// ===== ANNOUNCEMENT BAR, ABOUT US & WHATSAPP CHAT (DB-backed via public_data) =====
function applyAnnouncement(ann) {
  var bar = document.getElementById('offerStripCustom');
  if (!bar) return;
  if (ann && ann.enabled && ann.text) {
    bar.textContent = String(ann.text);
    if (ann.color && /^#[0-9a-fA-F]{3,8}$/.test(ann.color)) {
      bar.style.background = ann.color;
    }
    bar.style.display = 'block';
  } else {
    bar.style.display = 'none';
  }
}

function applyAboutUs(ab) {
  if (!ab || typeof ab !== 'object') return;
  var set = function (id, val) {
    var el = document.getElementById(id);
    if (el && typeof val === 'string' && val.trim() !== '') el.textContent = val.trim();
  };
  set('abStory1', ab.story1);
  set('abStory2', ab.story2);
  set('abYear', ab.year);
  set('abProds', ab.prods);
  set('abCusts', ab.custs);
  set('abDealers', ab.dealers);
  set('abB1', ab.b1);
  set('abB2', ab.b2);
  set('abB3', ab.b3);
  set('abB4', ab.b4);
}

function applyWAChat(wc) {
  if (!wc || typeof wc !== 'object') return;
  if (wc.name && document.getElementById('wc-hname-el')) document.getElementById('wc-hname-el').textContent = wc.name;
  if (wc.status && document.getElementById('wc-status-el')) document.getElementById('wc-status-el').textContent = wc.status;
  if (wc.msg && document.getElementById('wc-msg-el')) {
    document.getElementById('wc-msg-el').innerHTML = escapeHtml(wc.msg).replace(/\n/g, '<br>');
  }
  ['q1', 'q2', 'q3', 'q4'].forEach(function (k) {
    var el = document.getElementById('wc-' + k + '-el');
    if (el && wc[k]) el.textContent = wc[k];
  });
}

// ===== PRODUCT GUIDE (Rule-based keyword matcher mapped to active DB products) =====
function findByCat(cat) {
  return PRODS.findIndex(function (p) { return p.cat && p.cat.toLowerCase().includes(cat.toLowerCase()); });
}
function findByName(name) {
  return PRODS.findIndex(function (p) { return p.name && p.name.toLowerCase().includes(name.toLowerCase()); });
}

var aiDb = [
  { keys: ['digestion', 'acidity', 'pet dard', 'pet', 'stomach', 'gas', 'bloating', 'constipation', 'kabz', 'pachak', 'pachack'],
    recs: [{ ico: '🍶', desc: 'Digestive wellness formula', findName: 'Pachack' }] },
  { keys: ['cough', 'khansi', 'khasi', 'throat', 'sardi'],
    recs: [{ ico: '🌿', desc: 'Traditional herbal cough syrup', findName: 'Cough Syrup' }] },
  { keys: ['cold', 'flu', 'inhaler', 'inheler', 'nasal', 'blocked nose', 'breathing', 'headache', 'sir dard'],
    recs: [{ ico: '🌬️', desc: 'Herbal inhaler for nasal comfort', findName: 'Inheler' }] },
  { keys: ['hair', 'baal', 'baal girna', 'hair fall', 'hair loss', 'scalp', 'dandruff'],
    recs: [{ ico: '💆', desc: 'Ayurvedic hair care oil', findName: 'Hair Oil', cat: 'Hair Care' }] },
  { keys: ['teeth', 'tooth', 'toothache', 'gum', 'oral', 'mouth', 'daant', 'muh'],
    recs: [{ ico: '🦷', desc: 'Herbal tooth powder for daily oral care', findName: 'Tooth Powder' }] },
  { keys: ['khaj', 'itching', 'khujli', 'rash', 'ointment', 'skin problem'],
    recs: [{ ico: '🧴', desc: 'Herbal topical ointment', findName: 'Khaj' }] },
  { keys: ['knee', 'joint', 'ghutna', 'jodo', 'arthritis', 'artholex'],
    recs: [{ ico: '🧴', desc: 'Ayurvedic joint & muscle gel', findName: 'Artholex' }, { ico: '🌿', desc: 'Herbal liniment oil', findName: 'Liniment' }] },
  { keys: ['roll on', 'roll-on', 'back pain', 'muscle', 'body ache', 'pain', 'dard'],
    recs: [{ ico: '🧴', desc: 'Easy roll-on pain balm', findName: 'Active Pain' }, { ico: '🌿', desc: 'Classic herbal balm', findName: 'Peno Balm' }, { ico: '🌿', desc: 'Niko herbal balm', findName: 'Niko Pain Balm' }] }
];

function aiQuery(chip, query) {
  document.querySelectorAll('.ai-chip').forEach(function (c) { c.classList.remove('on'); });
  if (chip) chip.classList.add('on');
  document.getElementById('aiIn').value = query;
  aiAsk();
}

function aiAsk() {
  var rawInput = document.getElementById('aiIn').value.trim();
  var q = rawInput.toLowerCase();
  if (!q) return;
  var found = null;
  for (var i = 0; i < aiDb.length; i++) {
    if (aiDb[i].keys.some(function (k) { return q.includes(k); })) { found = aiDb[i]; break; }
  }
  var res = document.getElementById('aiResult');
  var recs = document.getElementById('aiRecs');
  res.classList.add('on');
  var disclaimer = '<div class="ai-disclaimer">Rule-based product guide (not an external AI model or medical advice). Consult a qualified practitioner for health conditions.</div>';
  if (found) {
    document.getElementById('aiResTitle').textContent = 'Catalog matches for: ' + rawInput;
    var seenIdx = {};
    var recHtml = found.recs.map(function (r) {
      var idx = -1;
      if (r.findName) idx = findByName(r.findName);
      if (idx < 0 && r.cat) idx = findByCat(r.cat);
      if (idx < 0 || seenIdx[idx] || !PRODS[idx]) return '';
      seenIdx[idx] = true;
      var prod = PRODS[idx];
      return '<div class="ai-rec"><span class="ai-rec-ico">' + escapeHtml(r.ico)
        + '</span><div><div class="ai-rec-name">' + escapeHtml(prod.name)
        + '</div><div class="ai-rec-desc">' + escapeHtml(r.desc) + ' &bull; ' + escapeHtml(prod.price)
        + '</div></div><button class="ai-rec-btn" onclick="openPanel(' + idx + ');">View Product</button></div>';
    }).filter(Boolean).join('');
    if (!recHtml) {
      recHtml = '<div class="ai-rec"><span class="ai-rec-ico">🌿</span><div><div class="ai-rec-name">No matching active product found</div><div class="ai-rec-desc">Browse our active catalog or message us on WhatsApp for assistance.</div></div><button class="ai-rec-btn" onclick="openWA()">Ask on WhatsApp</button></div>';
    }
    recs.innerHTML = recHtml + disclaimer;
  } else {
    document.getElementById('aiResTitle').textContent = 'General Product Guidance';
    recs.innerHTML = '<div class="ai-rec"><span class="ai-rec-ico">🌿</span><div><div class="ai-rec-name">Ask Our Team</div><div class="ai-rec-desc">No exact keyword match in our active catalog. Share your question on WhatsApp or use the Contact form.</div></div><button class="ai-rec-btn" onclick="openWA()">WhatsApp Help</button></div>' + disclaimer;
  }
}

// ===== MOBILE NAV =====
function openMob() {
  document.getElementById('mobNav').classList.add('on');
  document.getElementById('mobDim').classList.add('on');
  document.body.style.overflow = 'hidden';
}
function closeMob() {
  document.getElementById('mobNav').classList.remove('on');
  document.getElementById('mobDim').classList.remove('on');
  document.body.style.overflow = '';
}

// ===== ORDER & CHECKOUT MODAL (DB-backed, server-recalculated total) =====
function setFormMessage(id, msg, kind) {
  var el = document.getElementById(id);
  if (!el) return;
  if (!msg) {
    el.style.display = 'none';
    el.textContent = '';
    el.innerHTML = '';
    return;
  }
  el.className = 'form-status ' + (kind === 'ok' ? 'is-ok' : (kind === 'warn' ? 'is-warn' : 'is-err'));
  el.textContent = msg;
  el.style.display = 'block';
}

function openOrder(opts) {
  opts = opts || {};
  _orderMode = opts.mode === 'cart' ? 'cart' : 'single';
  _orderIdemKey = (typeof makeIdempotencyKey === 'function') ? makeIdempotencyKey('ord') : ('ord_' + Date.now());
  setFormMessage('oMsg', '', '');
  var waFallback = document.getElementById('oWaFallback');
  if (waFallback) { waFallback.style.display = 'none'; waFallback.innerHTML = ''; }

  var cartSum = document.getElementById('oCartSummary');
  var singleWrap = document.getElementById('oSingleSelect');
  var prodSel = document.getElementById('oProd');

  if (_orderMode === 'cart' && typeof getCartDetails === 'function') {
    var info = getCartDetails();
    if (!info.lines.length || info.hasUnavailable) {
      _orderMode = 'single';
    } else {
      if (singleWrap) singleWrap.style.display = 'none';
      if (cartSum) {
        cartSum.style.display = 'block';
        cartSum.innerHTML = '<div class="o-cs-ttl">Cart Items (' + info.totalQty + ')</div>'
          + info.lines.map(function (l) {
            return '<div class="o-cs-row"><span>' + escapeHtml(l.name) + ' &times; ' + l.qty + '</span><strong>Rs.' + l.line_total.toFixed(2).replace(/\.00$/, '') + '</strong></div>';
          }).join('')
          + '<div class="o-cs-total"><span>Estimated Subtotal (verified on server)</span><strong>Rs.' + info.subtotal.toFixed(2).replace(/\.00$/, '') + '</strong></div>';
      }
    }
  }

  if (_orderMode !== 'cart') {
    if (cartSum) cartSum.style.display = 'none';
    if (singleWrap) singleWrap.style.display = 'block';
    if (opts.productId && prodSel) {
      prodSel.value = String(opts.productId);
    } else if (opts.fromPanel && typeof PRODS !== 'undefined' && typeof curProd !== 'undefined' && PRODS[curProd] && prodSel) {
      prodSel.value = String(PRODS[curProd].id || '');
    }
  }

  document.getElementById('oDim').classList.add('on');
  document.getElementById('oSheet').classList.add('on');
  document.body.style.overflow = 'hidden';
}

function closeOrder() {
  document.getElementById('oDim').classList.remove('on');
  document.getElementById('oSheet').classList.remove('on');
  document.body.style.overflow = '';
}

function sendOrder() {
  if (_orderSubmitting) return;
  var n = document.getElementById('oName').value.trim();
  var p = document.getElementById('oPhone').value.trim();
  var emailEl = document.getElementById('oEmail');
  var email = emailEl ? emailEl.value.trim() : '';
  var c = document.getElementById('oCity').value.trim();
  var stateEl = document.getElementById('oState');
  var st = stateEl ? stateEl.value.trim() : '';
  var pinEl = document.getElementById('oPin');
  var pin = pinEl ? pinEl.value.trim() : '';
  var a = document.getElementById('oAddr').value.trim();
  var nt = document.getElementById('oNote').value.trim();

  var phoneDigits = p.replace(/\D/g, '');
  if (!n || n.length < 2) { setFormMessage('oMsg', 'Please enter your full name.', 'err'); return; }
  if (phoneDigits.length < 10) { setFormMessage('oMsg', 'Please enter a valid 10-digit mobile number.', 'err'); return; }
  if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { setFormMessage('oMsg', 'Please enter a valid email address.', 'err'); return; }
  if (pin && !/^\d{6}$/.test(pin)) { setFormMessage('oMsg', 'Pincode must be 6 digits.', 'err'); return; }
  if (!c) { setFormMessage('oMsg', 'Please enter your city.', 'err'); return; }
  if (!a || a.length < 5) { setFormMessage('oMsg', 'Please enter your complete delivery address.', 'err'); return; }

  var payload = {
    name: n,
    phone: phoneDigits,
    email: email,
    city: c,
    state: st,
    pincode: pin,
    address: a,
    note: nt,
    idempotency_key: _orderIdemKey
  };

  if (_orderMode === 'cart' && typeof getCartDetails === 'function') {
    var info = getCartDetails();
    if (!info.lines.length || info.hasUnavailable) {
      setFormMessage('oMsg', 'Please remove unavailable items from your cart before checkout.', 'err');
      return;
    }
    payload.items = info.lines.map(function (l) {
      return { product_id: l.product_id, qty: l.qty };
    });
  } else {
    var prId = document.getElementById('oProd').value;
    var q = document.getElementById('oQty').value;
    if (!prId) { setFormMessage('oMsg', 'Please select a product.', 'err'); return; }
    payload.items = [{ product_id: prId, qty: parseInt(String(q).replace(/\D+/g, ''), 10) || 1 }];
  }

  var btn = document.getElementById('oSubmitBtn');
  _orderSubmitting = true;
  if (btn) { btn.disabled = true; btn.dataset.origHtml = btn.innerHTML; btn.textContent = 'Saving order...'; }
  setFormMessage('oMsg', '', '');

  fetch(API_URL + '?action=save_order', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload)
  })
    .then(function (r) {
      return r.json().then(function (json) { return { status: r.status, json: json }; });
    })
    .then(function (resp) {
      if (!resp.json || !resp.json.ok || !resp.json.data) {
        setFormMessage('oMsg', (resp.json && resp.json.error) || 'Could not save order. Please try again.', 'err');
        return;
      }
      var d = resp.json.data;
      if (_orderMode === 'cart' && typeof clearCart === 'function') {
        clearCart();
      }
      _orderIdemKey = '';
      var totalStr = 'Rs.' + Number(d.total || 0).toFixed(2).replace(/\.00$/, '');
      setFormMessage('oMsg', 'Order saved (Ref: ' + d.order_ref + ', Total: ' + totalStr + '). Status: Pending confirmation (no payment received).', 'ok');

      ['oName', 'oPhone', 'oEmail', 'oCity', 'oState', 'oPin', 'oAddr', 'oNote'].forEach(function (id) {
        var el = document.getElementById(id);
        if (el) el.value = '';
      });
      var prodSel = document.getElementById('oProd');
      if (prodSel) prodSel.value = '';

      if (d.wa_url) {
        var waFb = document.getElementById('oWaFallback');
        if (waFb) {
          waFb.style.display = 'block';
          waFb.innerHTML = '<a class="o-wa-link" href="' + escapeHtml(d.wa_url) + '" target="_blank" rel="noopener">Open Order ' + escapeHtml(d.order_ref) + ' in WhatsApp</a><div class="o-wa-note">Opening WhatsApp does not confirm delivery or payment.</div>';
        }
        try { window.open(d.wa_url, '_blank', 'noopener'); } catch (e) {}
      }
    })
    .catch(function () {
      setFormMessage('oMsg', 'Network error — your order was NOT saved and your cart is preserved. Please try again.', 'err');
    })
    .finally(function () {
      _orderSubmitting = false;
      if (btn) {
        btn.disabled = false;
        if (btn.dataset.origHtml) btn.innerHTML = btn.dataset.origHtml;
      }
    });
}

// ===== BUSINESS & CONTACT ENQUIRY FORMS (DB-backed via saylo_enquiries) =====
function toggleBF(id) {
  document.getElementById(id).classList.toggle('open');
}

function sendBF(id, type) {
  if (_bfSubmitting[id]) return;
  var n = (document.getElementById(id + 'n') || {}).value ? document.getElementById(id + 'n').value.trim() : '';
  var biz = (document.getElementById(id + 'b') || {}).value ? document.getElementById(id + 'b').value.trim() : '';
  var p = (document.getElementById(id + 'p') || {}).value ? document.getElementById(id + 'p').value.trim() : '';
  var e = (document.getElementById(id + 'e') || {}).value ? document.getElementById(id + 'e').value.trim() : '';
  var c = (document.getElementById(id + 'c') || {}).value ? document.getElementById(id + 'c').value.trim() : '';
  var m = (document.getElementById(id + 'm') || {}).value ? document.getElementById(id + 'm').value.trim() : '';
  var msgId = id + 'Status';

  if (!n || p.replace(/\D/g, '').length < 10 || !c) {
    setFormMessage(msgId, 'Please enter your name, a valid 10-digit mobile number, and city.', 'err');
    return;
  }
  if (e && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(e)) {
    setFormMessage(msgId, 'Please enter a valid email address.', 'err');
    return;
  }

  _bfSubmitting[id] = true;
  var btn = document.getElementById(id + 'Btn');
  if (btn) btn.disabled = true;
  setFormMessage(msgId, '', '');

  fetch(API_URL + '?action=save_enquiry', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      name: n,
      business_name: biz,
      phone: p.replace(/\D/g, ''),
      email: e,
      city: c,
      type: type,
      msg: m,
      idempotency_key: (typeof makeIdempotencyKey === 'function') ? makeIdempotencyKey('enq') : ''
    })
  })
    .then(function (r) {
      return r.json().then(function (json) { return { status: r.status, json: json }; });
    })
    .then(function (resp) {
      if (!resp.json || !resp.json.ok || !resp.json.data) {
        setFormMessage(msgId, (resp.json && resp.json.error) || 'Failed to save enquiry. Please try again.', 'err');
        return;
      }
      var d = resp.json.data;
      setFormMessage(msgId, 'Enquiry saved (Ref: ' + d.enquiry_ref + '). No WhatsApp message or email was sent automatically.', 'ok');
      [id + 'n', id + 'b', id + 'p', id + 'e', id + 'c', id + 'm'].forEach(function (x) {
        var el = document.getElementById(x);
        if (el) el.value = '';
      });
      var waEl = document.getElementById(id + 'WaLink');
      if (waEl && d.wa_url) {
        waEl.innerHTML = '<a class="o-wa-link" href="' + escapeHtml(d.wa_url) + '" target="_blank" rel="noopener">Continue on WhatsApp (Ref: ' + escapeHtml(d.enquiry_ref) + ')</a>';
        waEl.style.display = 'block';
      }
    })
    .catch(function () {
      setFormMessage(msgId, 'Network error — your enquiry was NOT saved. Your entries have been kept.', 'err');
    })
    .finally(function () {
      _bfSubmitting[id] = false;
      if (btn) btn.disabled = false;
    });
}

function sendContact() {
  if (_contactSubmitting) return;
  var n = (document.getElementById('ctName') || {}).value ? document.getElementById('ctName').value.trim() : '';
  var p = (document.getElementById('ctPhone') || {}).value ? document.getElementById('ctPhone').value.trim() : '';
  var e = (document.getElementById('ctEmail') || {}).value ? document.getElementById('ctEmail').value.trim() : '';
  var s = (document.getElementById('ctSubject') || {}).value ? document.getElementById('ctSubject').value.trim() : '';
  var m = (document.getElementById('ctMsg') || {}).value ? document.getElementById('ctMsg').value.trim() : '';

  var phoneDigits = p.replace(/\D/g, '');
  if (!n || n.length < 2) { setFormMessage('ctStatus', 'Please enter your name.', 'err'); return; }
  if (!phoneDigits && !e) { setFormMessage('ctStatus', 'Please enter a 10-digit phone number or email address.', 'err'); return; }
  if (phoneDigits && phoneDigits.length < 10) { setFormMessage('ctStatus', 'Please enter a valid 10-digit phone number.', 'err'); return; }
  if (e && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(e)) { setFormMessage('ctStatus', 'Please enter a valid email address.', 'err'); return; }
  if (!m || m.length < 5) { setFormMessage('ctStatus', 'Please enter your message.', 'err'); return; }

  _contactSubmitting = true;
  var btn = document.getElementById('ctBtn');
  if (btn) btn.disabled = true;
  setFormMessage('ctStatus', '', '');

  fetch(API_URL + '?action=save_enquiry', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      name: n,
      phone: phoneDigits,
      email: e,
      subject: s,
      type: 'Contact',
      msg: m,
      idempotency_key: (typeof makeIdempotencyKey === 'function') ? makeIdempotencyKey('cnt') : ''
    })
  })
    .then(function (r) {
      return r.json().then(function (json) { return { status: r.status, json: json }; });
    })
    .then(function (resp) {
      if (!resp.json || !resp.json.ok || !resp.json.data) {
        setFormMessage('ctStatus', (resp.json && resp.json.error) || 'Failed to save message. Please try again.', 'err');
        return;
      }
      var d = resp.json.data;
      setFormMessage('ctStatus', 'Message saved (Ref: ' + d.enquiry_ref + '). No email was sent automatically.', 'ok');
      ['ctName', 'ctPhone', 'ctEmail', 'ctSubject', 'ctMsg'].forEach(function (id) {
        var el = document.getElementById(id);
        if (el) el.value = '';
      });
    })
    .catch(function () {
      setFormMessage('ctStatus', 'Network error — your message was NOT saved. Please try again.', 'err');
    })
    .finally(function () {
      _contactSubmitting = false;
      if (btn) btn.disabled = false;
    });
}

// ===== REVIEWS (DB-backed, moderation-gated, NO localStorage fallback) =====
function pickStar(n) {
  pickedStar = n;
  document.querySelectorAll('.sp-s').forEach(function (s, i) {
    s.classList.toggle('lit', i < n);
    s.style.opacity = i < n ? '1' : '0.35';
    s.style.transform = i < n ? 'scale(1.15)' : 'scale(1)';
  });
}

function submitRev() {
  if (_reviewSubmitting) return;
  var name = document.getElementById('rvName').value.trim();
  var city = document.getElementById('rvCity').value.trim();
  var prodId = document.getElementById('rvProd').value;
  var txt = document.getElementById('rvTxt').value.trim();
  if (!name || name.length < 2) { setFormMessage('rvMsg', 'Please enter your name (at least 2 characters).', 'err'); return; }
  if (!pickedStar) { setFormMessage('rvMsg', 'Please select a star rating (1–5).', 'err'); return; }
  if (!txt || txt.length < 15) { setFormMessage('rvMsg', 'Please write at least 15 characters in your review.', 'err'); return; }

  _reviewSubmitting = true;
  var btn = document.getElementById('rvSubmitBtn');
  if (btn) btn.disabled = true;
  setFormMessage('rvMsg', '', '');

  fetch(API_URL + '?action=save_review_public', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      name: name,
      city: city,
      product_id: prodId,
      rating: pickedStar,
      review: txt
    })
  })
    .then(function (r) {
      return r.json().then(function (json) { return { status: r.status, json: json }; });
    })
    .then(function (resp) {
      if (!resp.json || !resp.json.ok) {
        setFormMessage('rvMsg', (resp.json && resp.json.error) || 'Could not submit review. Please try again.', 'err');
        return;
      }
      ['rvName', 'rvCity', 'rvTxt'].forEach(function (id) { document.getElementById(id).value = ''; });
      document.getElementById('rvProd').value = '';
      pickedStar = 0;
      document.querySelectorAll('.sp-s').forEach(function (s) {
        s.classList.remove('lit');
        s.style.opacity = '0.35';
        s.style.transform = 'scale(1)';
      });
      setFormMessage('rvMsg', (resp.json.data && resp.json.data.message) || 'Thank you! Your review has been submitted and is awaiting approval.', 'ok');
    })
    .catch(function () {
      setFormMessage('rvMsg', 'Network error — your review was NOT saved. Your entries have been kept.', 'err');
    })
    .finally(function () {
      _reviewSubmitting = false;
      if (btn) btn.disabled = false;
    });
}

function renderRevs() {
  var listEl = document.getElementById('rvList');
  if (!listEl) return;
  var all = _dbReviews.slice();
  var count = (_dbReviewSummary && typeof _dbReviewSummary.count === 'number') ? _dbReviewSummary.count : all.length;

  var avgEl = document.getElementById('avgRat');
  var cntEl = document.getElementById('rvTotalCount');
  var sumStarsEl = document.querySelector('.rs-stars');
  var setSummaryStars = function (filledCount) {
    if (!sumStarsEl) return;
    var svgs = sumStarsEl.querySelectorAll('svg');
    svgs.forEach(function (svg, idx) {
      svg.style.fill = idx < filledCount ? '#F9A825' : '#D1D5DB';
    });
  };
  if (!count || !all.length) {
    if (avgEl) avgEl.textContent = '—';
    if (cntEl) cntEl.textContent = '0 Reviews';
    setSummaryStars(0);
    document.querySelectorAll('.rs-bf').forEach(function (b) { b.style.width = '0%'; });
    document.querySelectorAll('.rs-bp').forEach(function (b) { b.textContent = '0%'; });
    listEl.innerHTML = '<div style="text-align:center;padding:30px;color:var(--muted);font-size:.8rem;">No approved reviews yet.<br>Be the first to share your experience!</div>';
    return;
  }

  var avgNum = (_dbReviewSummary && _dbReviewSummary.average)
    ? Number(_dbReviewSummary.average)
    : (all.reduce(function (s, r) { return s + (parseInt(r.stars, 10) || 5); }, 0) / all.length);
  var avg = avgNum.toFixed(1);
  if (avgEl) avgEl.textContent = avg;
  if (cntEl) cntEl.textContent = count + (count === 1 ? ' Review' : ' Reviews');
  setSummaryStars(Math.max(1, Math.min(5, Math.round(avgNum))));

  var counts = (_dbReviewSummary && _dbReviewSummary.distribution)
    ? _dbReviewSummary.distribution
    : { 5: 0, 4: 0, 3: 0, 2: 0, 1: 0 };
  if (!_dbReviewSummary || !_dbReviewSummary.distribution) {
    all.forEach(function (r) {
      var st = Math.max(1, Math.min(5, parseInt(r.stars, 10) || 5));
      counts[st] = (counts[st] || 0) + 1;
    });
  }
  document.querySelectorAll('.rs-bf').forEach(function (b, i) {
    var s = 5 - i;
    b.style.width = Math.round(((counts[s] || 0) / count) * 100) + '%';
  });
  document.querySelectorAll('.rs-bp').forEach(function (b, i) {
    var s = 5 - i;
    b.textContent = Math.round(((counts[s] || 0) / count) * 100) + '%';
  });

  listEl.innerHTML = all.map(function (r) {
    var safeName = String(r.name || '');
    var init = safeName.split(' ').filter(Boolean).map(function (w) { return w[0]; }).join('').slice(0, 2).toUpperCase();
    var starCount = Math.max(1, Math.min(5, parseInt(r.stars, 10) || 5));
    var stars = Array(starCount).fill('<svg class="sf" viewBox="0 0 20 20"><path d="M10 2l2 5h5l-4 3 1.5 5L10 13l-4.5 2L7 10 3 7h5z"/></svg>').join('');
    return '<div class="rvc"><div class="rvc-top"><div class="rvc-author"><div class="rvc-av">' + escapeHtml(init)
      + '</div><div><div class="rvc-name">' + escapeHtml(safeName)
      + '</div>' + (r.city ? '<div class="rvc-loc">' + escapeHtml(r.city) + '</div>' : '') + '</div></div>'
      + '<div style="display:flex;flex-direction:column;align-items:flex-end;gap:4px;"><div class="rvc-stars">' + stars + '</div>'
      + (r.product_name ? '<span class="rvc-tag">' + escapeHtml(r.product_name) + '</span>' : '')
      + '</div></div><div class="rvc-txt">"' + escapeHtml(r.text || '') + '"</div><div class="rvc-time">' + escapeHtml(r.time || '') + '</div></div>';
  }).join('');
}

function loadReviews(d) {
  var applyList = function (resp) {
    var list = (resp && resp.ok && resp.data && Array.isArray(resp.data.reviews)) ? resp.data.reviews : [];
    _dbReviewSummary = (resp && resp.ok && resp.data && resp.data.review_summary) ? resp.data.review_summary : null;
    _dbReviews = list.map(function (r) {
      return {
        id: r.id,
        product_id: r.product_id || null,
        product_name: r.product_name || '',
        name: r.customer_name || r.name || '',
        city: r.city || '',
        stars: parseInt(r.stars || r.rating || 5, 10) || 5,
        text: r.text || r.review_text || r.review || '',
        time: r.created_at ? String(r.created_at).split(' ')[0] : ''
      };
    });
    renderRevs();
    if (typeof renderGrid === 'function' && typeof PRODS !== 'undefined' && PRODS.length) {
      renderGrid(PRODS);
    }
  };
  if (d) { applyList(d); return; }
  fetchPublicData()
    .then(applyList)
    .catch(function () { renderRevs(); });
}

// ===== WHATSAPP CHAT POPUP =====
function openWA() { toggleChat(); }
function toggleChat() {
  var p = document.getElementById('wcPopup');
  if (p) p.classList.toggle('open');
}
function closeChat() {
  var p = document.getElementById('wcPopup');
  if (p) p.classList.remove('open');
}
function wcMsg(msg) {
  closeChat();
  window.open('https://wa.me/' + window.WA + '?text=' + encodeURIComponent(msg), '_blank');
}
function wcSend() {
  var inp = document.getElementById('wcInput');
  var msg = inp.value.trim();
  if (!msg) return;
  inp.value = '';
  wcMsg(msg);
}

// ===== ADMIN SYNC & SETTINGS =====
function showSyncToast(msg) {
  if (!msg) return;
  var t = document.getElementById('syncToast');
  if (!t) {
    t = document.createElement('div');
    t.id = 'syncToast';
    t.style.cssText = 'position:fixed;top:70px;left:50%;transform:translateX(-50%) translateY(-20px);background:#1B4332;color:white;padding:10px 20px;border-radius:50px;font-size:.8rem;font-weight:700;z-index:9999;opacity:0;transition:all .4s;pointer-events:none;white-space:nowrap;box-shadow:0 4px 20px rgba(15,45,30,.4);';
    document.body.appendChild(t);
  }
  t.textContent = msg;
  t.style.opacity = '1';
  t.style.transform = 'translateX(-50%) translateY(0)';
  setTimeout(function () {
    t.style.opacity = '0';
    t.style.transform = 'translateX(-50%) translateY(-20px)';
  }, 3000);
}

function manualSync() {
  fetchPublicData(true)
    .then(function (d) {
      if (typeof renderProductsFromData === 'function') renderProductsFromData(d);
      applySiteSettings(d);
      if (d && d.ok && d.data) {
        if (d.data.hero_banners) applyHeroBanners(d.data.hero_banners);
        applyAnnouncement(d.data.announcement);
        applyAboutUs(d.data.about);
        applyWAChat(d.data.wa_chat);
      }
      loadYtVideos(d);
      loadTestimonials(d);
      loadReviews(d);
      if (typeof refreshCartUI === 'function') refreshCartUI();
      showSyncToast('✅ Synced from server database');
    })
    .catch(function () {
      showSyncToast('⚠️ Sync failed. Please retry.');
    });
}

function checkAdminData() {
  var btn = document.getElementById('syncBtn');
  if (!btn) return;
  btn.style.display = 'none';
}

function loadAnnouncement() {
  // Announcement bar is hydrated from public_data.announcement (DB-backed)
}

function loadAdminSettings() {
  // About Us and WhatsApp Chat are hydrated from public_data (DB-backed)
}

// ===== NEWSLETTER (DB-backed with explicit opt-in consent, fail-closed 503 if unavailable) =====
function subNL() {
  if (_nlSubmitting) return;
  var emailEl = document.getElementById('nlEmail');
  var consentEl = document.getElementById('nlConsent');
  var e = emailEl ? emailEl.value.trim() : '';
  var consent = consentEl ? !!consentEl.checked : false;
  if (!e || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(e)) {
    setFormMessage('nlMsg', 'Please enter a valid email address.', 'err');
    return;
  }
  if (!consent) {
    setFormMessage('nlMsg', 'Please tick the consent box to subscribe to updates.', 'err');
    return;
  }
  _nlSubmitting = true;
  var btn = document.getElementById('nlBtn');
  if (btn) btn.disabled = true;
  setFormMessage('nlMsg', '', '');

  fetch(API_URL + '?action=subscribe_newsletter', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ email: e, consent: true, source: 'website_footer' })
  })
    .then(function (r) {
      return r.json().then(function (json) { return { status: r.status, json: json }; });
    })
    .then(function (resp) {
      if (!resp.json || !resp.json.ok) {
        setFormMessage('nlMsg', (resp.json && resp.json.error) || 'Could not save subscription.', resp.status === 503 ? 'warn' : 'err');
        return;
      }
      var d = resp.json.data || {};
      setFormMessage('nlMsg', d.message || 'Subscribed successfully!', 'ok');
      if (emailEl && !d.already_subscribed) emailEl.value = '';
      if (consentEl && !d.already_subscribed) consentEl.checked = false;
    })
    .catch(function () {
      setFormMessage('nlMsg', 'Network error — your email was NOT saved. Please try again.', 'err');
    })
    .finally(function () {
      _nlSubmitting = false;
      if (btn) btn.disabled = false;
    });
}

// ===== SCROLL REVEAL & BACK TO TOP =====
function initScrollEffects() {
  window.addEventListener('scroll', function () {
    var btn = document.getElementById('bttBtn');
    if (btn) btn.classList.toggle('show', window.scrollY > 400);
  }, { passive: true });

  if ('IntersectionObserver' in window) {
    var ro = new IntersectionObserver(function (es) {
      es.forEach(function (e) { if (e.isIntersecting) e.target.classList.add('in'); });
    }, { threshold: 0.06 });
    document.querySelectorAll('.rv').forEach(function (el, i) {
      el.style.transitionDelay = (i % 4) * 0.09 + 's';
      ro.observe(el);
    });
  } else {
    document.querySelectorAll('.rv').forEach(function (el) { el.classList.add('in'); });
  }
}
