/* ============================================================
 * Saylo Herbs India — Storefront Entry Point (main.js)
 * Coordinates a single public_data fetch per page load
 * ============================================================ */

(function () {
  initLoader();
  initHeroControls();
  initScrollEffects();
  buildTDots();
  window.addEventListener('resize', buildTDots);

  loadAdminSettings();
  checkAdminData();

  // Fast paint hero banner from localStorage cache while API resolves
  try {
    var lsHero = JSON.parse(localStorage.getItem('saylo_hero_banners') || '{}');
    if (lsHero && (lsHero.h1img || lsHero.h2img || lsHero.h3img)) {
      applyHeroBanners(lsHero);
    }
  } catch (e) {}

  // Single authoritative public_data request for products, settings, hero, videos, testimonials & reviews
  function hydrateFromPublicData(forceRefresh) {
    fetchPublicData(!!forceRefresh)
      .then(function (d) {
        renderProductsFromData(d);
        applySiteSettings(d);
        if (d && d.ok && d.data && d.data.hero_banners) {
          applyHeroBanners(d.data.hero_banners);
          try { localStorage.setItem('saylo_hero_banners', JSON.stringify(d.data.hero_banners)); } catch (e) {}
        }
        loadYtVideos(d);
        loadTestimonials(d);
        loadReviews(d);
      })
      .catch(function () {
        loadFromLocalStorage();
        fillProductDropdowns();
        renderRevs();
      });
  }

  hydrateFromPublicData(false);

  // Listen for cross-tab admin storage changes
  window.addEventListener('storage', function (e) {
    var adminKeys = ['saylo_products', 'saylo_about', 'saylo_wachat', 'saylo_reviews', 'saylo_ann'];
    if (adminKeys.indexOf(e.key) !== -1) {
      if (e.key === 'saylo_products') { hydrateFromPublicData(true); showSyncToast('🌿 Products updated!'); }
      if (e.key === 'saylo_about' || e.key === 'saylo_wachat') { loadAdminSettings(); showSyncToast('✅ Settings updated!'); }
      if (e.key === 'saylo_reviews') { renderRevs(); showSyncToast('⭐ Reviews updated!'); }
    }
  });

  // Refresh quietly only when returning to tab after a gap (prevents duplicate startup calls)
  var lastRefreshAt = Date.now();
  function refreshIfStale() {
    if (Date.now() - lastRefreshAt > 60000) {
      lastRefreshAt = Date.now();
      hydrateFromPublicData(true);
    }
  }
  window.addEventListener('focus', function () { setTimeout(refreshIfStale, 200); });
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible') setTimeout(refreshIfStale, 200);
  });
})();
