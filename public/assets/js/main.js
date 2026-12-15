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

  // Fast paint hero banner from localStorage cache only when image_map is also cached
  // (avoids fetching duplicate full-size hero PNGs before WebP image_map resolves)
  try {
    var lsImgMap = JSON.parse(localStorage.getItem('saylo_image_map') || '{}');
    var hasImgMap = !!(lsImgMap && typeof lsImgMap === 'object' && Object.keys(lsImgMap).length > 0);
    if (typeof ImageOpt !== 'undefined' && hasImgMap) {
      ImageOpt.setMap(lsImgMap);
    }
    var lsHero = JSON.parse(localStorage.getItem('saylo_hero_banners') || '{}');
    if (hasImgMap && lsHero && (lsHero.h1img || lsHero.h2img || lsHero.h3img)) {
      applyHeroBanners(lsHero);
    }
  } catch (e) {}

  // Single authoritative public_data request for products, settings, hero, videos, testimonials & reviews
  function hydrateFromPublicData(forceRefresh) {
    fetchPublicData(!!forceRefresh)
      .then(function (d) {
        if (typeof ImageOpt !== 'undefined' && d && d.ok && d.data && d.data.image_map) {
          ImageOpt.setMap(d.data.image_map);
          try { localStorage.setItem('saylo_image_map', JSON.stringify(d.data.image_map)); } catch (e) {}
        }
        renderProductsFromData(d);
        applySiteSettings(d);
        if (d && d.ok && d.data) {
          if (d.data.hero_banners) {
            applyHeroBanners(d.data.hero_banners);
            try { localStorage.setItem('saylo_hero_banners', JSON.stringify(d.data.hero_banners)); } catch (e) {}
          }
          if (typeof applyAnnouncement === 'function') applyAnnouncement(d.data.announcement);
          if (typeof applyAboutUs === 'function') applyAboutUs(d.data.about);
          if (typeof applyWAChat === 'function') applyWAChat(d.data.wa_chat);
        }
        loadYtVideos(d);
        loadTestimonials(d);
        loadReviews(d);
        if (typeof refreshCartUI === 'function') refreshCartUI();
      })
      .catch(function () {
        loadFromLocalStorage();
        fillProductDropdowns();
        renderRevs();
        if (typeof refreshCartUI === 'function') refreshCartUI();
      });
  }

  hydrateFromPublicData(false);

  // Sync only temporary cart across browser tabs (business data always comes from MySQL)
  window.addEventListener('storage', function (e) {
    if (e.key === 'saylo_cart_v1' && typeof refreshCartUI === 'function') {
      refreshCartUI();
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
