/* ============================================================
 * Saylo Herbs India — Admin Settings, Media & Backups (admin-settings.js)
 * Authenticated CSRF uploads & server-synced settings (no plaintext secrets)
 * ============================================================ */

window._heroBannerImgs = { 1: null, 2: null, 3: null };
window._pendingLogo = null;
var _serverSettingsCache = null;

function fetchAdminSettings() {
  return adminApi('get_settings', null, 'GET').then(function (res) {
    if (res.ok && res.data) {
      _serverSettingsCache = res.data;
      if (res.data.wa) _adminWA = String(res.data.wa);
      if (typeof syncAdminLogos === 'function') syncAdminLogos(res.data.resolved_logo_url || res.data.logo_url || '');
      return res.data;
    }
    return null;
  });
}

/* ── SECURE IMAGE UPLOAD ── */
function uploadImageToServer(file, previewId, tagId, urlInputId, onSuccess) {
  if (!file) return;
  if (file.size > 5 * 1024 * 1024) {
    toast('⚠️ Image must be 5 MB or smaller');
    return;
  }
  var preview = document.getElementById(previewId);
  var tag = document.getElementById(tagId);
  if (preview) preview.style.display = 'block';
  if (tag) tag.style.opacity = '0.4';

  var formData = new FormData();
  formData.append('image', file);
  toast('⏳ Uploading image...');

  adminApi('upload_image', formData, 'POST')
    .then(function (res) {
      if (tag) tag.style.opacity = '1';
      var imgUrl = (res.ok && res.data && res.data.url) ? res.data.url : '';
      if (imgUrl) {
        if (tag) tag.src = imgUrl;
        if (urlInputId) {
          var inp = document.getElementById(urlInputId);
          if (inp) inp.value = imgUrl;
        }
        if (onSuccess) onSuccess(imgUrl);
        toast('✅ Image uploaded securely');
      } else {
        if (preview) preview.style.display = 'none';
        toast('❌ Upload failed: ' + (res.error || 'Invalid image'));
      }
    })
    .catch(function () {
      if (tag) tag.style.opacity = '1';
      if (preview) preview.style.display = 'none';
      toast('❌ Upload connection error');
    });
}

function handleImgUpload(input) {
  if (!input.files || !input.files[0]) return;
  uploadImageToServer(input.files[0], 'pm-img-preview', 'pm-img-tag', 'pm-mainimg');
  input.value = '';
}
function previewMainImgUrl() {
  var url = document.getElementById('pm-mainimg').value.trim();
  var prev = document.getElementById('pm-img-preview');
  var tag = document.getElementById('pm-img-tag');
  var safe = adminSafeAssetUrl(url);
  if (safe) { tag.src = safe; prev.style.display = 'block'; }
  else { prev.style.display = 'none'; }
}
function previewMainImg() { previewMainImgUrl(); }
function clearProductImg() {
  document.getElementById('pm-mainimg').value = '';
  document.getElementById('pm-img-preview').style.display = 'none';
  document.getElementById('pm-img-tag').src = '';
}
function handleBannerUpload(input, n) {
  if (!input.files || !input.files[0]) return;
  uploadImageToServer(input.files[0], 'b' + n + '-preview', 'b' + n + '-img-tag', 'b' + n + '-img');
  input.value = '';
}
function bannerUrlChange(n) {
  var safe = adminSafeAssetUrl(document.getElementById('b' + n + '-img').value.trim());
  var prev = document.getElementById('b' + n + '-preview');
  var tag = document.getElementById('b' + n + '-img-tag');
  if (safe) { tag.src = safe; prev.style.display = 'block'; }
  else { prev.style.display = 'none'; }
}
function clearBanner(n) {
  document.getElementById('b' + n + '-img').value = '';
  document.getElementById('b' + n + '-preview').style.display = 'none';
  document.getElementById('b' + n + '-img-tag').src = '';
}

/* ── LOGO & BRANDING ── */
var ADMIN_DEFAULT_LOGO_URL = '/images/img_1779878019_4503.png';

function syncAdminLogos(rawUrl) {
  var active = adminSafeAssetUrl(rawUrl || '') || ADMIN_DEFAULT_LOGO_URL;
  document.querySelectorAll('img[data-admin-logo="1"]').forEach(function (el) {
    el.removeAttribute('data-admin-logo-fallback');
    el.src = active;
  });
}

if (typeof document !== 'undefined' && document.addEventListener) {
  document.addEventListener('error', function (e) {
    var img = e.target;
    if (!img || img.tagName !== 'IMG' || img.getAttribute('data-admin-logo') !== '1') return;
    if (img.getAttribute('data-admin-logo-fallback') === '1') return;
    img.setAttribute('data-admin-logo-fallback', '1');
    img.src = ADMIN_DEFAULT_LOGO_URL;
  }, true);
}

function loadLogoPage() {
  fetchAdminSettings().then(function (s) {
    var logoUrl = s ? adminSafeAssetUrl(s.logo_url || '') : '';
    var box = document.getElementById('logo-preview-box');
    var img = document.getElementById('logo-preview-img');
    var inp = document.getElementById('logo-url-inp');
    if (box) box.style.display = 'block';
    if (logoUrl) {
      if (img) img.src = logoUrl;
      if (inp) inp.value = logoUrl;
      window._pendingLogo = logoUrl;
    } else {
      if (img) img.src = ADMIN_DEFAULT_LOGO_URL;
      if (inp) inp.value = '';
      window._pendingLogo = null;
    }
    syncAdminLogos(logoUrl);
  });
}

function handleLogoUpload(input) {
  if (!input.files || !input.files[0]) return;
  uploadImageToServer(input.files[0], 'logo-preview-box', 'logo-preview-img', 'logo-url-inp', function (url) {
    window._pendingLogo = url;
  });
  input.value = '';
}

function previewLogoUrl() {
  var safe = adminSafeAssetUrl(document.getElementById('logo-url-inp').value.trim());
  var box = document.getElementById('logo-preview-box');
  var img = document.getElementById('logo-preview-img');
  if (box) box.style.display = 'block';
  if (safe) { img.src = safe; window._pendingLogo = safe; }
  else { img.src = ADMIN_DEFAULT_LOGO_URL; window._pendingLogo = null; }
}

function saveLogo() {
  var url = (window._pendingLogo || document.getElementById('logo-url-inp').value.trim());
  if (!url) { toast('❌ Upload a logo or enter a valid URL first'); return; }
  adminApi('save_logo', { logo_url: url }, 'POST').then(function (res) {
    if (res.ok) {
      syncAdminLogos(url);
      toast('✅ Logo saved on server');
    } else {
      toast('⚠️ ' + (res.error || 'Logo save failed'));
    }
  });
}

function clearLogo() {
  if (!confirm('Reset to the default Saylo Herbs India logo?')) return;
  adminApi('save_logo', { clear: true }, 'POST').then(function (res) {
    if (res.ok) {
      document.getElementById('logo-preview-box').style.display = 'block';
      document.getElementById('logo-preview-img').src = ADMIN_DEFAULT_LOGO_URL;
      document.getElementById('logo-url-inp').value = '';
      window._pendingLogo = null;
      syncAdminLogos('');
      toast('✅ Default logo restored');
    } else {
      toast('⚠️ ' + (res.error || 'Failed to reset logo'));
    }
  });
}

/* ── HERO BANNERS ── */
function loadHeroPage() {
  fetchAdminSettings().then(function (s) {
    var hb = (s && s.hero_banners) ? s.hero_banners : {};
    [1, 2, 3].forEach(function (n) {
      document.getElementById('h' + n + '-pill-inp').value = hb['h' + n + 'pill'] || '';
      document.getElementById('h' + n + '-title-inp').value = String(hb['h' + n + 'title'] || '').replace(/<[^>]+>/g, '');
      document.getElementById('h' + n + '-desc-inp').value = hb['h' + n + 'desc'] || '';
      var img = adminSafeAssetUrl(hb['h' + n + 'img'] || '');
      var tag = document.getElementById('h' + n + '-img-tag');
      var prev = document.getElementById('h' + n + '-img-preview');
      var inp = document.getElementById('h' + n + '-img-url');
      if (img) {
        if (tag) tag.src = img;
        if (prev) prev.style.display = 'block';
        if (inp) inp.value = img;
        window._heroBannerImgs[n] = img;
      } else {
        if (prev) prev.style.display = 'none';
        if (inp) inp.value = '';
        window._heroBannerImgs[n] = '';
      }
    });
  });
}

function handleHeroImgUpload(input, n) {
  if (!input.files || !input.files[0]) return;
  uploadImageToServer(input.files[0], 'h' + n + '-img-preview', 'h' + n + '-img-tag', 'h' + n + '-img-url', function (url) {
    window._heroBannerImgs[n] = url;
  });
  input.value = '';
}

function previewHeroUrl(n) {
  var safe = adminSafeAssetUrl(document.getElementById('h' + n + '-img-url').value.trim());
  var tag = document.getElementById('h' + n + '-img-tag');
  var prev = document.getElementById('h' + n + '-img-preview');
  if (safe) {
    tag.src = safe;
    prev.style.display = 'block';
    window._heroBannerImgs[n] = safe;
  } else {
    prev.style.display = 'none';
    window._heroBannerImgs[n] = '';
  }
}

function clearHeroBanner(n) {
  window._heroBannerImgs[n] = '';
  document.getElementById('h' + n + '-img-tag').src = '';
  document.getElementById('h' + n + '-img-preview').style.display = 'none';
  document.getElementById('h' + n + '-img-url').value = '';
  toast('Slide ' + n + ' image cleared — click Save All to apply');
}

function saveHeroBanners() {
  var hb = {};
  [1, 2, 3].forEach(function (n) {
    hb['h' + n + 'pill'] = document.getElementById('h' + n + '-pill-inp').value.trim();
    hb['h' + n + 'title'] = document.getElementById('h' + n + '-title-inp').value.trim();
    hb['h' + n + 'desc'] = document.getElementById('h' + n + '-desc-inp').value.trim();
    hb['h' + n + 'img'] = window._heroBannerImgs[n] !== null
      ? window._heroBannerImgs[n]
      : document.getElementById('h' + n + '-img-url').value.trim();
  });

  adminApi('save_hero_banners', { hero_banners: hb, allow_clear: true }, 'POST').then(function (res) {
    if (res.ok) {
      toast('✅ Hero banners saved on server!');
    } else {
      toast('⚠️ ' + (res.error || 'Failed to save hero banners'));
    }
  });
}

/* ── SOCIAL LINKS & GENERAL SETTINGS ── */
function loadSocialFields() {
  fetchAdminSettings().then(function (s) {
    if (!s) return;
    document.getElementById('sl-wa').value = s.wa || '';
    document.getElementById('sl-yt').value = s.yt || '';
    document.getElementById('sl-fb').value = s.fb || '';
    document.getElementById('sl-ig').value = s.ig || '';
    document.getElementById('sl-tw').value = s.tw || '';
    document.getElementById('sl-email').value = s.email || '';
  });
}

function saveSocialLinks() {
  var payload = {
    wa: document.getElementById('sl-wa').value.trim(),
    yt: document.getElementById('sl-yt').value.trim(),
    fb: document.getElementById('sl-fb').value.trim(),
    ig: document.getElementById('sl-ig').value.trim(),
    tw: document.getElementById('sl-tw').value.trim(),
    email: document.getElementById('sl-email').value.trim()
  };
  adminApi('save_settings', payload, 'POST').then(function (res) {
    if (res.ok) {
      if (payload.wa) _adminWA = payload.wa.replace(/\D/g, '');
      toast('✅ Social links saved to server!');
    } else {
      toast('⚠️ ' + (res.error || 'Failed to save links'));
    }
  });
}

function loadSettingsFields() {
  fetchAdminSettings().then(function (s) {
    if (!s) return;
    document.getElementById('set-brand').value = s.brand || 'Saylo Herbs India';
    document.getElementById('set-tag').value = s.tagline || 'Health With Nature';
  });
}

function saveGeneralSettings() {
  var payload = {
    brand: document.getElementById('set-brand').value.trim(),
    tagline: document.getElementById('set-tag').value.trim()
  };
  var pw = document.getElementById('set-pw').value;
  var pw2 = document.getElementById('set-pw2').value;
  if (pw || pw2) {
    if (pw.length < 8) { toast('❌ Password must be at least 8 characters'); return; }
    if (pw !== pw2) { toast('❌ Passwords do not match'); return; }
    payload.new_password = pw;
  }

  adminApi('save_settings', payload, 'POST').then(function (res) {
    if (res.ok) {
      document.getElementById('set-pw').value = '';
      document.getElementById('set-pw2').value = '';
      toast('✅ Settings saved securely!');
    } else {
      toast('⚠️ ' + (res.error || 'Failed to save settings'));
    }
  });
}

/* ── ANNOUNCEMENT ── */
function loadAnnouncement() {
  fetchAdminSettings().then(function (s) {
    var ann = (s && s.announcement && s.announcement.text)
      ? s.announcement
      : { text: '🌿 Welcome to Saylo Herbs India — 100% Natural Ayurvedic Products', color: '#1B4332', enabled: false };
    document.getElementById('annText').value = ann.text || '';
    document.getElementById('annPreview').style.background = ann.color || '#1B4332';
    document.getElementById('annMarquee').textContent = ann.text || '';
    var tog = document.getElementById('annToggle');
    tog.classList.toggle('on', !!ann.enabled);
    document.getElementById('annStatus').textContent = 'Announcement Bar: ' + (ann.enabled ? 'ON' : 'OFF');
    document.querySelectorAll('.color-dot').forEach(function (d) {
      d.classList.toggle('sel', d.dataset.color === (ann.color || '#1B4332'));
    });
  });
}
function updateAnnPreview() {
  document.getElementById('annMarquee').textContent = document.getElementById('annText').value || 'Preview text here...';
}
function pickAnnColor(el) {
  document.querySelectorAll('.color-dot').forEach(function (d) { d.classList.remove('sel'); });
  el.classList.add('sel');
  document.getElementById('annPreview').style.background = el.dataset.color;
}
function toggleAnn() {
  var t = document.getElementById('annToggle');
  t.classList.toggle('on');
  document.getElementById('annStatus').textContent = 'Announcement Bar: ' + (t.classList.contains('on') ? 'ON' : 'OFF');
}
function saveAnnouncement() {
  var selDot = document.querySelector('.color-dot.sel');
  var payload = {
    text: document.getElementById('annText').value.trim(),
    color: selDot ? selDot.dataset.color : '#1B4332',
    enabled: document.getElementById('annToggle').classList.contains('on')
  };
  adminApi('save_announcement', payload, 'POST').then(function (res) {
    if (res.ok) toast('✅ Announcement saved!');
    else toast('⚠️ ' + (res.error || 'Failed to save announcement'));
  });
}

/* ── ABOUT US & WHATSAPP CHAT (Authoritative DB-backed via saylo_settings) ── */
function loadAbout() {
  fetchAdminSettings().then(function (s) {
    var ab = (s && s.about_us && typeof s.about_us === 'object') ? s.about_us : {};
    document.getElementById('ab-story1').value = ab.story1 || 'Saylo Herbs India was founded with one mission — to bring the healing power of pure, authentic Ayurveda to every Indian household. We believe nature has the answer to most health problems.';
    document.getElementById('ab-story2').value = ab.story2 || 'Every product bridges ancient Ayurvedic scripture with modern quality standards, crafted in GMP certified facilities with complete transparency and trust.';
    document.getElementById('ab-year').value = ab.year || '2013';
    document.getElementById('ab-prods').value = ab.prods || '25+';
    document.getElementById('ab-custs').value = ab.custs || '50K+';
    document.getElementById('ab-dealers').value = ab.dealers || '250+';
    document.getElementById('ab-b1').value = ab.b1 || 'GMP Certified Manufacturing';
    document.getElementById('ab-b2').value = ab.b2 || 'FDA Licensed Products';
    document.getElementById('ab-b3').value = ab.b3 || 'Trusted Ayurveda Pure Herbal Formula';
    document.getElementById('ab-b4').value = ab.b4 || '20,000+ Happy Families';
  });
}
function saveAbout() {
  var payload = {
    story1: document.getElementById('ab-story1').value.trim(),
    story2: document.getElementById('ab-story2').value.trim(),
    year: document.getElementById('ab-year').value.trim(),
    prods: document.getElementById('ab-prods').value.trim(),
    custs: document.getElementById('ab-custs').value.trim(),
    dealers: document.getElementById('ab-dealers').value.trim(),
    b1: document.getElementById('ab-b1').value.trim(),
    b2: document.getElementById('ab-b2').value.trim(),
    b3: document.getElementById('ab-b3').value.trim(),
    b4: document.getElementById('ab-b4').value.trim()
  };
  adminApi('save_about', payload, 'POST').then(function (res) {
    if (res.ok) toast('✅ About Us saved to database!');
    else toast('⚠️ ' + (res.error || 'Failed to save About Us'));
  });
}

function loadWAChat() {
  fetchAdminSettings().then(function (s) {
    var wc = (s && s.wa_chat && typeof s.wa_chat === 'object') ? s.wa_chat : {};
    var setVal = function (id, fallback, val) {
      var el = document.getElementById(id);
      if (el) el.value = val || fallback;
    };
    setVal('wac-name', 'Saylo Herbs Support', wc.name);
    setVal('wac-status', 'Online', wc.status);
    setVal('wac-msg', 'Namaste! Aapka swagat hai Saylo Herbs mein.', wc.msg);
    setVal('wac-q1', 'Product info chahiye', wc.q1);
    setVal('wac-q2', 'Order karna hai', wc.q2);
    setVal('wac-q3', 'Kaunsa product lu apni problem ke liye?', wc.q3);
    setVal('wac-q4', 'Delivery info chahiye', wc.q4);
  });
}
function saveWAChat() {
  var getVal = function (id) {
    var el = document.getElementById(id);
    return el ? el.value.trim() : '';
  };
  var payload = {
    name: getVal('wac-name'),
    status: getVal('wac-status'),
    msg: getVal('wac-msg'),
    q1: getVal('wac-q1'),
    q2: getVal('wac-q2'),
    q3: getVal('wac-q3'),
    q4: getVal('wac-q4')
  };
  adminApi('save_wachat', payload, 'POST').then(function (res) {
    if (res.ok) toast('✅ WhatsApp chat settings saved to database!');
    else toast('⚠️ ' + (res.error || 'Failed to save WhatsApp chat settings'));
  });
}

/* ── BACKUP & RESTORE (Server-side validated, transactional) ── */
function loadBackupPage() {
  adminApi('dashboard_stats', null, 'GET').then(function (res) {
    var stats = document.getElementById('backupStats');
    if (!stats || !res.ok || !res.data) return;
    var d = res.data;
    var backupItems = [
      ['📦 Orders', d.orders || 0],
      ['⭐ Reviews', d.reviews || 0],
      ['🧴 Products', d.products || 0],
      ['📞 Enquiries', d.enquiries || 0]
    ];
    if (d.subscribers_enabled) {
      backupItems.push(['📧 Subscribers', d.newsletter_subscribers || 0]);
    }
    stats.innerHTML = backupItems.map(function (item) {
      return '<div style="background:white;border-radius:8px;padding:10px;text-align:center;border:1px solid var(--border)">'
        + '<div style="font-size:1.1rem;">' + item[0] + '</div>'
        + '<div style="font-size:1.4rem;font-weight:700;color:var(--g800);">' + adminEscapeHtml(item[1]) + '</div></div>';
    }).join('');
  });
  updateLastBackupInfo();
}

function downloadBackup() {
  adminApi('backup_create', {}, 'POST').then(function (res) {
    if (!res.ok || !res.data) {
      toast('⚠️ ' + (res.error || 'Backup failed'));
      return;
    }
    var blob = new Blob([JSON.stringify(res.data.data, null, 2)], { type: 'application/json' });
    var url = URL.createObjectURL(blob);
    var a = document.createElement('a');
    a.href = url;
    a.download = res.data.filename || 'saylo_backup.json';
    a.click();
    URL.revokeObjectURL(url);
    updateLastBackupInfo();
    toast('✅ Backup created: ' + (res.data.filename || 'saylo_backup.json'));
  });
}

function backupData() { downloadBackup(); }

function restoreBackup(input) {
  var file = input.files && input.files[0];
  if (!file) return;
  var status = document.getElementById('restoreStatus');
  var reader = new FileReader();
  reader.onload = function (e) {
    try {
      var parsed = JSON.parse(e.target.result);
      if (!parsed || !parsed.tables) throw new Error('Invalid backup format (missing tables object)');
      // Step 1: Validate via dry_run first
      adminApi('backup_restore', { data: parsed, dry_run: true }, 'POST').then(function (check) {
        if (!check.ok) {
          if (status) { status.style.display = 'block'; status.style.background = '#fee2e2'; status.style.color = '#991b1b'; status.textContent = '❌ Validation failed: ' + (check.error || 'invalid file'); }
          return;
        }
        var summary = JSON.stringify(check.data.restored || {});
        if (!confirm('Backup validated! Restore will atomically replace table contents:\n' + summary + '\n\nProceed?')) return;
        adminApi('backup_restore', { data: parsed, dry_run: false }, 'POST').then(function (res) {
          if (res.ok) {
            if (status) { status.style.display = 'block'; status.style.background = '#dcfce7'; status.style.color = '#166534'; status.textContent = '✅ Backup restored successfully!'; }
            refreshAllAdminViews();
            toast('✅ Data restored!');
          } else {
            if (status) { status.style.display = 'block'; status.style.background = '#fee2e2'; status.style.color = '#991b1b'; status.textContent = '❌ ' + (res.error || 'Restore failed (rolled back)'); }
          }
        });
      });
    } catch (err) {
      if (status) { status.style.display = 'block'; status.style.background = '#fee2e2'; status.style.color = '#991b1b'; status.textContent = '❌ Invalid JSON backup file.'; }
    }
  };
  reader.readAsText(file);
  input.value = '';
}
function restoreData(input) { restoreBackup(input); }

function updateLastBackupInfo() {
  var targets = [document.getElementById('lastBackupInfo'), document.getElementById('backupPageLastInfo')].filter(Boolean);
  if (!targets.length) return;
  adminApi('backup_list', null, 'GET').then(function (res) {
    var list = (res.ok && Array.isArray(res.data)) ? res.data : [];
    var text = list.length ? ('🕐 Last server backup: ' + list[0].time + ' (' + list[0].name + ')') : 'No server backups yet';
    targets.forEach(function (el) { el.textContent = text; });
  });
}

function clearOnlyOrders() { clearAllOrders(); }
function clearOnlyReviews() { toast('Use individual delete controls for reviews to prevent accidental loss.'); }
function clearAllData() { toast('Full reset disabled for safety. Use verified SQL backups for bulk operations.'); }
