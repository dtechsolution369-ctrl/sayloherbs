/* ============================================================
 * Saylo Herbs India — Admin App Entry Point (admin-main.js)
 * ============================================================ */

var _clockInterval = null;

function updateClock() {
  var el = document.getElementById('tbTime');
  if (!el) return;
  var n = new Date();
  el.textContent = n.toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' }) + ' IST';
}

function refreshAllAdminViews() {
  loadSocialFields();
  loadSettingsFields();
  loadAnnouncement();
  renderDashboard();
  renderOrders();
  renderCustomers();
  renderProducts();
  renderReviews();
  renderTestimonials();
  renderEnquiries();
  if (typeof renderSubscribers === 'function') renderSubscribers();
}

function initAdmin() {
  updateClock();
  if (!_clockInterval) _clockInterval = setInterval(updateClock, 1000);
  refreshAllAdminViews();
}

function showPage(id, triggerEl) {
  closeMobSidebar();
  document.querySelectorAll('.page').forEach(function (p) { p.classList.remove('active'); });
  document.querySelectorAll('.sb-item').forEach(function (i) { i.classList.remove('active'); });

  var pg = document.getElementById('pg-' + id);
  if (pg) pg.classList.add('active');

  var titles = {
    dashboard: 'Dashboard', orders: 'Orders', customers: 'Customer Database',
    products: 'Product Manager', reviews: 'Review Manager', testimonials: 'Testimonial Manager',
    logo: 'Logo & Branding', hero: 'Hero Banners', aboutus: 'About Us', wachat: 'WhatsApp Chat',
    announcement: 'Announcement Bar', enquiries: 'Enquiries & Contact', subscribers: 'Newsletter Subscribers', backup: 'Backup & Restore',
    social: 'Social Links', settings: 'Settings'
  };
  document.getElementById('pageTitle').textContent = titles[id] || id;
  document.getElementById('pageSubtitle').textContent = 'Saylo Herbs India Admin Panel';

  var navEl = triggerEl || document.querySelector('.sb-item[data-page="' + id + '"]');
  if (navEl) navEl.classList.add('active');

  if (id === 'dashboard') renderDashboard();
  if (id === 'orders') renderOrders();
  if (id === 'customers') renderCustomers();
  if (id === 'products') renderProducts();
  if (id === 'reviews') renderReviews();
  if (id === 'testimonials') renderTestimonials();
  if (id === 'enquiries') renderEnquiries();
  if (id === 'subscribers' && typeof renderSubscribers === 'function') renderSubscribers();
  if (id === 'aboutus') loadAbout();
  if (id === 'logo') loadLogoPage();
  if (id === 'hero') loadHeroPage();
  if (id === 'backup') loadBackupPage();
  if (id === 'wachat') loadWAChat();
  if (id === 'social') loadSocialFields();
  if (id === 'announcement') loadAnnouncement();
  if (id === 'settings') { loadSettingsFields(); updateLastBackupInfo(); }
}

function toggleSidebar() {
  var s = document.getElementById('sidebar');
  var m = document.getElementById('main');
  var b = document.getElementById('colBtn');
  s.classList.toggle('collapsed');
  m.classList.toggle('expanded');
  b.textContent = s.classList.contains('collapsed') ? '→' : '← Collapse';
}

function openMobSidebar() {
  document.getElementById('sidebar').classList.add('mob-open');
  document.getElementById('mobDim').classList.add('on');
}

function closeMobSidebar() {
  document.getElementById('sidebar').classList.remove('mob-open');
  document.getElementById('mobDim').classList.remove('on');
}

document.addEventListener('DOMContentLoaded', function () {
  var pwInput = document.getElementById('loginPw');
  if (pwInput) {
    pwInput.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') doLogin();
    });
  }
  checkAdminSession();
});

// Prevent browser back-button (bfcache) from showing stale authenticated admin UI after logout
window.addEventListener('pageshow', function (e) {
  if (e.persisted) {
    checkAdminSession();
  }
});
