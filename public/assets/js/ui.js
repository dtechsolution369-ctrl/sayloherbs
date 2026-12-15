/* ============================================================
 * Saylo Herbs India — UI Components & Interactions (ui.js)
 * Extracted from public/index.html (Phase 4 modularization)
 * ============================================================ */

var YT_VIDEOS = [];
var tC = 0;
var pickedStar = 0;
var _dbReviews = [];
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

// ===== AI HEALTH ASSISTANT =====
function findByCat(cat) {
  return PRODS.findIndex(function (p) { return p.cat && p.cat.toLowerCase().includes(cat.toLowerCase()); });
}
function findByName(name) {
  return PRODS.findIndex(function (p) { return p.name && p.name.toLowerCase().includes(name.toLowerCase()); });
}

var aiDb = [
  { keys: ['digestion', 'acidity', 'pet dard', 'pet', 'stomach', 'gas', 'bloating', 'constipation', 'kabz', 'pachak', 'pachack'],
    recs: [{ ico: '🍶', name: 'Pachack Syrup', desc: 'Pet saaf, gas door', btn: 'View Product', findName: 'Pacha' }] },
  { keys: ['cough', 'khansi', 'khasi', 'chest', 'flu', 'cold', 'sardi'],
    recs: [{ ico: '🌿', name: 'Cough Syrup', desc: 'Khansi aur sardi ke liye', btn: 'View Product', findName: 'Cough' }] },
  { keys: ['hair', 'baal', 'baal girna', 'hair fall', 'hair loss', 'hair problem'],
    recs: [{ ico: '💆', name: 'Hair Oil', desc: 'Baal girna rokne ke liye', btn: 'View Product', cat: 'Hair Care' }] },
  { keys: ['teeth', 'toothache', 'cavity', 'gum', 'oral', 'mouth', 'daant', 'muh'],
    recs: [{ ico: '🦷', name: 'Herbal Tooth Powder', desc: 'Neem + Clove formula', btn: 'View Product', cat: 'Oral Care' }] },
  { keys: ['skin problem', 'khaj', 'itching', 'khujli', 'rash', 'ringworm', 'fungal'],
    recs: [{ ico: '🧴', name: 'Khaj Ointment', desc: 'Khujli aur skin problem ke liye', btn: 'View Product', findName: 'Khaj' }] },
  { keys: ['skin glow', 'face wash', 'glow', 'face', 'fairness', 'dull skin', 'skin care'],
    recs: [{ ico: '✨', name: 'Face Wash', desc: 'Skin glow ke liye', btn: 'View Product', cat: 'Skin Care' }] },
  { keys: ['knee', 'joint', 'ghutna', 'jodo', 'arthritis', 'back pain', 'muscle', 'body ache', 'pain', 'dard'],
    recs: [{ ico: '🧴', name: 'Pain Roll-On', desc: 'Dard se 2 min mein aaraam', btn: 'View Product', findName: 'Active' }] }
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
  if (found) {
    document.getElementById('aiResTitle').textContent = 'Recommended for: ' + rawInput;
    var recHtml = found.recs.map(function (r) {
      var idx = -1;
      if (r.findName) idx = findByName(r.findName);
      if (idx < 0 && r.cat) idx = findByCat(r.cat);
      if (idx < 0) return '';
      var prodName = (PRODS[idx] && PRODS[idx].name) ? PRODS[idx].name : r.name;
      return '<div class="ai-rec"><span class="ai-rec-ico">' + escapeHtml(r.ico)
        + '</span><div><div class="ai-rec-name">' + escapeHtml(prodName)
        + '</div><div class="ai-rec-desc">' + escapeHtml(r.desc)
        + '</div></div><button class="ai-rec-btn" onclick="openPanel(' + idx + ');">' + escapeHtml(r.btn) + '</button></div>';
    }).filter(Boolean).join('');
    if (!recHtml) {
      recHtml = '<div class="ai-rec"><span class="ai-rec-ico">🌿</span><div><div class="ai-rec-name">Coming Soon</div><div class="ai-rec-desc">Ye product jald aa raha hai!</div></div></div>';
    }
    recs.innerHTML = recHtml;
  } else {
    document.getElementById('aiResTitle').textContent = 'General Recommendation';
    recs.innerHTML = '<div class="ai-rec"><span class="ai-rec-ico">🌿</span><div><div class="ai-rec-name">Consult Our Expert</div><div class="ai-rec-desc">Apni problem detail mein batao WhatsApp par</div></div><button class="ai-rec-btn" onclick="openWA()">WhatsApp Consult</button></div>';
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

// ===== ORDER MODAL =====
function openOrder() {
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
  var n = document.getElementById('oName').value.trim();
  var p = document.getElementById('oPhone').value.trim();
  var pr = document.getElementById('oProd').value;
  var q = document.getElementById('oQty').value;
  var c = document.getElementById('oCity').value.trim();
  var a = document.getElementById('oAddr').value.trim();
  var nt = document.getElementById('oNote').value.trim();
  if (!n) { alert('Please enter your name'); return; }
  if (!p || p.length < 10) { alert('Please enter valid 10-digit mobile'); return; }
  if (!pr) { alert('Please select a product'); return; }
  if (!c) { alert('Please enter your city'); return; }
  if (!a) { alert('Please enter delivery address'); return; }
  var orders = JSON.parse(localStorage.getItem('saylo_orders') || '[]');
  orders.unshift({ name: n, phone: p, product: pr, qty: q, city: c, address: a, note: nt, time: new Date().toLocaleString('en-IN') });
  localStorage.setItem('saylo_orders', JSON.stringify(orders.slice(0, 100)));
  var msg = 'NEW ORDER - Saylo Herbs India\nName: ' + n + '\nMobile: ' + p + '\nProduct: ' + pr + '\nQty: ' + q + '\nCity: ' + c + '\nAddress: ' + a + (nt ? '\nNote: ' + nt : '') + '\n\nPlease confirm. Thank you!';
  window.open('https://wa.me/' + window.WA + '?text=' + encodeURIComponent(msg), '_blank');
  closeOrder();
  ['oName', 'oPhone', 'oCity', 'oAddr', 'oNote'].forEach(function (id) { document.getElementById(id).value = ''; });
  document.getElementById('oProd').value = '';
}

// ===== BUSINESS FORMS =====
function toggleBF(id) {
  document.getElementById(id).classList.toggle('open');
}
function sendBF(id, type) {
  var n = document.getElementById(id + 'n').value.trim();
  var p = document.getElementById(id + 'p').value.trim();
  var c = document.getElementById(id + 'c').value.trim();
  var m = document.getElementById(id + 'm').value.trim();
  if (!n || !p || !c) { alert('Please fill all required fields'); return; }
  var enqs = JSON.parse(localStorage.getItem('saylo_enquiries') || '[]');
  enqs.unshift({ name: n, phone: p, city: c, type: type, msg: m, time: new Date().toLocaleString('en-IN') });
  localStorage.setItem('saylo_enquiries', JSON.stringify(enqs));
  var msg = type + ' Enquiry - Saylo Herbs India\nName: ' + n + '\nMobile: ' + p + '\nCity: ' + c + (m ? '\n' + m : '');
  window.open('https://wa.me/' + window.WA + '?text=' + encodeURIComponent(msg), '_blank');
  document.getElementById(id).classList.remove('open');
  [id + 'n', id + 'p', id + 'c', id + 'm'].forEach(function (x) {
    var el = document.getElementById(x);
    if (el) el.value = '';
  });
}

// ===== REVIEWS =====
function pickStar(n) {
  pickedStar = n;
  document.querySelectorAll('.sp-s').forEach(function (s, i) {
    s.classList.toggle('lit', i < n);
    s.style.opacity = i < n ? '1' : '0.35';
    s.style.transform = i < n ? 'scale(1.15)' : 'scale(1)';
  });
}

function submitRev() {
  var name = document.getElementById('rvName').value.trim();
  var city = document.getElementById('rvCity').value.trim();
  var prod = document.getElementById('rvProd').value;
  var txt = document.getElementById('rvTxt').value.trim();
  if (!name) { alert('Please enter your name'); return; }
  if (!pickedStar) { alert('Please select a star rating'); return; }
  if (!txt || txt.length < 15) { alert('Please write at least 15 characters in review'); return; }
  var revs = JSON.parse(localStorage.getItem('saylo_reviews') || '[]');
  revs.unshift({ name: name, city: city, product: prod, stars: pickedStar, text: txt, time: 'Just now', verified: true });
  localStorage.setItem('saylo_reviews', JSON.stringify(revs));
  ['rvName', 'rvCity', 'rvTxt'].forEach(function (id) { document.getElementById(id).value = ''; });
  document.getElementById('rvProd').value = '';
  pickedStar = 0;
  document.querySelectorAll('.sp-s').forEach(function (s) {
    s.classList.remove('lit');
    s.style.opacity = '0.35';
    s.style.transform = 'scale(1)';
  });
  renderRevs();
  alert('Thank you! Your review has been submitted.');
}

function renderRevs() {
  var stored = [];
  try { stored = JSON.parse(localStorage.getItem('saylo_reviews') || '[]'); } catch (e) {}
  var all = _dbReviews.concat(stored).slice(0, 20);
  var listEl = document.getElementById('rvList');
  if (!listEl) return;
  if (!all.length) {
    document.getElementById('avgRat').textContent = '—';
    document.getElementById('rvTotalCount').textContent = '0 Reviews';
    document.querySelectorAll('.rs-bf').forEach(function (b) { b.style.width = '0%'; });
    document.querySelectorAll('.rs-bp').forEach(function (b) { b.textContent = '0%'; });
    listEl.innerHTML = '<div style="text-align:center;padding:30px;color:var(--muted);font-size:.8rem;">⭐ Abhi tak koi review nahi hai.<br>Pehle review dene wale banein!</div>';
    return;
  }
  var avg = (all.reduce(function (s, r) { return s + (parseInt(r.stars, 10) || 5); }, 0) / all.length).toFixed(1);
  document.getElementById('avgRat').textContent = avg;
  document.getElementById('rvTotalCount').textContent = all.length + '+ Reviews';
  var counts = { 5: 0, 4: 0, 3: 0, 2: 0, 1: 0 };
  all.forEach(function (r) {
    var st = Math.max(1, Math.min(5, parseInt(r.stars, 10) || 5));
    counts[st] = (counts[st] || 0) + 1;
  });
  document.querySelectorAll('.rs-bf').forEach(function (b, i) {
    var s = 5 - i;
    b.style.width = Math.round((counts[s] / all.length) * 100) + '%';
  });
  document.querySelectorAll('.rs-bp').forEach(function (b, i) {
    var s = 5 - i;
    b.textContent = Math.round((counts[s] / all.length) * 100) + '%';
  });
  listEl.innerHTML = all.map(function (r) {
    var safeName = String(r.name || '');
    var init = safeName.split(' ').filter(Boolean).map(function (w) { return w[0]; }).join('').slice(0, 2).toUpperCase();
    var starCount = Math.max(1, Math.min(5, parseInt(r.stars, 10) || 5));
    var stars = Array(starCount).fill('<svg class="sf" viewBox="0 0 20 20"><path d="M10 2l2 5h5l-4 3 1.5 5L10 13l-4.5 2L7 10 3 7h5z"/></svg>').join('');
    return '<div class="rvc"><div class="rvc-top"><div class="rvc-author"><div class="rvc-av">' + escapeHtml(init)
      + '</div><div><div class="rvc-name">' + escapeHtml(safeName)
      + (r.verified ? ' <span style="font-size:.58rem;color:var(--g4);font-weight:600;">&#x2705;Verified</span>' : '')
      + '</div><div class="rvc-loc">' + escapeHtml(r.city || '') + '</div></div></div>'
      + '<div style="display:flex;flex-direction:column;align-items:flex-end;gap:4px;"><div class="rvc-stars">' + stars + '</div>'
      + (r.product ? '<span class="rvc-tag">' + escapeHtml(r.product) + '</span>' : '')
      + '</div></div><div class="rvc-txt">"' + escapeHtml(r.text || '') + '"</div><div class="rvc-time">' + escapeHtml(r.time || '') + '</div></div>';
  }).join('');
}

function loadReviews(d) {
  var applyList = function (resp) {
    var list = (resp && resp.ok && resp.data && resp.data.reviews) || [];
    _dbReviews = list.map(function (r) {
      return {
        name: r.customer_name || r.name || '',
        city: r.city || r.location || '',
        product: r.product || '',
        stars: parseInt(r.stars || r.rating || 5, 10) || 5,
        text: r.text || r.review_text || r.review || r.comment || '',
        time: r.created_at ? String(r.created_at).split(' ')[0] : '',
        verified: true
      };
    });
    renderRevs();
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
      if (d && d.ok && d.data && d.data.hero_banners) applyHeroBanners(d.data.hero_banners);
      loadYtVideos(d);
      loadTestimonials(d);
      loadReviews(d);
      showSyncToast('✅ Sab kuch sync ho gaya!');
    })
    .catch(function () {
      showSyncToast('⚠️ Sync failed. Please retry.');
    });
}

function checkAdminData() {
  var btn = document.getElementById('syncBtn');
  if (!btn) return;
  var hasAdmin = localStorage.getItem('saylo_products') || localStorage.getItem('saylo_about') || localStorage.getItem('saylo_wachat');
  if (hasAdmin) btn.style.display = 'flex';
}

function loadAnnouncement() {
  var ann = localStorage.getItem('saylo_ann');
  var strip = document.getElementById('offerStrip');
  if (ann && strip) strip.textContent = ann;
}

function loadAdminSettings() {
  localStorage.removeItem('saylo_about');
  var wc = {};
  try { wc = JSON.parse(localStorage.getItem('saylo_wachat') || '{}'); } catch (e) {}
  if (wc.name && document.getElementById('wc-hname-el')) document.getElementById('wc-hname-el').textContent = wc.name;
  if (wc.status && document.getElementById('wc-status-el')) document.getElementById('wc-status-el').textContent = wc.status;
  if (wc.msg && document.getElementById('wc-msg-el')) {
    document.getElementById('wc-msg-el').innerHTML = escapeHtml(wc.msg).replace(/\n/g, '<br>');
  }
  if (wc.q1 && document.getElementById('wc-q1-el')) document.getElementById('wc-q1-el').textContent = wc.q1;
  if (wc.q2 && document.getElementById('wc-q2-el')) document.getElementById('wc-q2-el').textContent = wc.q2;
  if (wc.q3 && document.getElementById('wc-q3-el')) document.getElementById('wc-q3-el').textContent = wc.q3;
  if (wc.q4 && document.getElementById('wc-q4-el')) document.getElementById('wc-q4-el').textContent = wc.q4;
}

// ===== NEWSLETTER =====
function subNL() {
  var e = document.getElementById('nlEmail').value.trim();
  if (!e || !e.includes('@')) { alert('Please enter valid email'); return; }
  alert('Thank you! Subscribed successfully.');
  document.getElementById('nlEmail').value = '';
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
