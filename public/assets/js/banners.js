/* ============================================================
 * Saylo Herbs India — Hero Banner Slider (banners.js)
 * Extracted from public/index.html (Phase 4 modularization)
 * ============================================================ */

var hC = 0;
var hT = null;
var _customBannerTimer = null;

function goH(n) {
  hC = n;
  var track = document.getElementById('hTrack');
  if (track) track.style.transform = 'translateX(-' + n * 100 + '%)';
  document.querySelectorAll('.h-dot').forEach(function (d, i) {
    d.classList.toggle('on', i === n);
  });
}

function formatHeroTitle(raw) {
  if (!raw) return '';
  var escaped = escapeHtml(raw);
  // Support existing delimiter syntax safely: "Line 1|Highlighted Line 2" and "[em]"
  if (escaped.indexOf('|') !== -1) {
    var parts = escaped.split('|');
    return parts[0] + '<br><em>' + parts.slice(1).join(' ') + '</em>';
  }
  return escaped.replace(/\[/g, '<em>').replace(/\]/g, '</em>');
}

function initHeroControls() {
  var heroEl = document.querySelector('.hero');
  if (!heroEl) return;
  hT = setInterval(function () {
    var count = document.querySelectorAll('.h-track .h-slide').length || 3;
    goH((hC + 1) % count);
  }, 4800);
  heroEl.addEventListener('mouseenter', function () {
    if (hT) clearInterval(hT);
  });
  heroEl.addEventListener('mouseleave', function () {
    if (hT) clearInterval(hT);
    hT = setInterval(function () {
      var count = document.querySelectorAll('.h-track .h-slide').length || 3;
      goH((hC + 1) % count);
    }, 4800);
  });
}

function applyHeroBanners(hb) {
  if (!hb) return;

  var imgs = [];
  ['h1img', 'h2img', 'h3img'].forEach(function (key) {
    var safe = safeAssetUrl(hb[key]);
    if (safe) imgs.push(safe);
  });

  if (imgs.length > 0) {
    var customBanner = document.getElementById('customBanner');
    var customTrack = document.getElementById('customTrack');
    var customDots = document.getElementById('customDots');

    if (customTrack) customTrack.innerHTML = '';
    if (customDots) customDots.innerHTML = '';

    imgs.forEach(function (url, i) {
      if (customTrack) {
        var s = document.createElement('div');
        s.style.cssText = 'min-width:100%;line-height:0;flex-shrink:0;';
        var imgOpts = {
          alt: 'Banner ' + (i + 1),
          decoding: 'async',
          loading: i === 0 ? 'eager' : 'lazy',
          fetchPriority: i === 0 ? 'high' : '',
          style: 'width:100%;height:auto;display:block;'
        };
        var mediaEl = (typeof ImageOpt !== 'undefined' && ImageOpt.createPictureElement)
          ? ImageOpt.createPictureElement(url, imgOpts)
          : null;
        if (mediaEl) {
          s.appendChild(mediaEl);
        } else {
          var img = document.createElement('img');
          img.src = url;
          img.alt = imgOpts.alt;
          img.decoding = 'async';
          img.loading = imgOpts.loading;
          if (imgOpts.fetchPriority) img.fetchPriority = imgOpts.fetchPriority;
          img.style.cssText = imgOpts.style;
          s.appendChild(img);
        }
        customTrack.appendChild(s);
      }
      if (customDots && imgs.length > 1) {
        var d = document.createElement('div');
        d.style.cssText = 'width:' + (i === 0 ? '20px' : '8px') + ';height:8px;border-radius:4px;cursor:pointer;transition:all 0.3s;background:' + (i === 0 ? '#f97316' : 'rgba(255,255,255,0.6)') + ';';
        d.setAttribute('data-n', i);
        customDots.appendChild(d);
      }
    });

    if (customBanner) customBanner.style.display = 'block';
    var heroEl = document.getElementById('heroSection') || document.querySelector('.hero');
    if (heroEl) heroEl.style.display = 'none';
    if (hT) clearInterval(hT);
    if (_customBannerTimer) clearInterval(_customBannerTimer);

    if (imgs.length > 1 && customBanner) {
      var cIdx = 0;
      var goTo = function (n) {
        cIdx = (n + imgs.length) % imgs.length;
        if (customTrack) customTrack.style.transform = 'translateX(-' + cIdx * 100 + '%)';
        if (customDots) customDots.querySelectorAll('div').forEach(function (d, i) {
          d.style.width = i === cIdx ? '20px' : '8px';
          d.style.background = i === cIdx ? '#f97316' : 'rgba(255,255,255,0.6)';
        });
      };
      _customBannerTimer = setInterval(function () { goTo(cIdx + 1); }, 4000);

      var touchStartX = 0;
      if (!customBanner.dataset.swipeBound) {
        customBanner.dataset.swipeBound = '1';
        customBanner.addEventListener('touchstart', function (e) {
          touchStartX = e.touches[0].clientX;
          if (_customBannerTimer) clearInterval(_customBannerTimer);
        }, { passive: true });
        customBanner.addEventListener('touchend', function (e) {
          var diff = touchStartX - e.changedTouches[0].clientX;
          if (Math.abs(diff) > 50) {
            if (diff > 0) goTo(cIdx + 1);
            else goTo(cIdx - 1);
          }
          if (_customBannerTimer) clearInterval(_customBannerTimer);
          _customBannerTimer = setInterval(function () { goTo(cIdx + 1); }, 4000);
        }, { passive: true });
      }

      if (customDots) customDots.querySelectorAll('div').forEach(function (d) {
        d.addEventListener('click', function () {
          goTo(parseInt(d.getAttribute('data-n'), 10) || 0);
        });
      });
    }
    return;
  }

  // Text-slide fallback when no banner images are configured
  var active = [];
  [1, 2, 3].forEach(function (n) {
    var p = hb['h' + n + 'pill'] || '';
    var t = hb['h' + n + 'title'] || '';
    var d = hb['h' + n + 'desc'] || '';
    var img = safeAssetUrl(hb['h' + n + 'img']);
    if (p || t || d) active.push({ pill: p, title: t, desc: d, img: img, n: n });
  });

  if (active.length === 0) return;

  [1, 2, 3].forEach(function (n) {
    var slide = document.getElementById('h-slide-' + n);
    var dot = document.querySelectorAll('.h-dot')[n - 1];
    var found = active.find(function (item) { return item.n === n; }) || null;
    if (!found) {
      if (slide && slide.parentNode) slide.parentNode.removeChild(slide);
      if (dot && dot.parentNode) dot.parentNode.removeChild(dot);
      return;
    }
    if (slide) { slide.style.display = ''; slide.style.minWidth = ''; }
    if (dot) dot.style.display = '';
    var pill = document.getElementById('h' + n + '-pill');
    var title = document.getElementById('h' + n + '-title');
    var desc = document.getElementById('h' + n + '-desc');
    var bgImg = document.getElementById('h' + n + '-bg-img');
    if (pill && found.pill) pill.textContent = found.pill;
    if (title && found.title) title.innerHTML = formatHeroTitle(found.title);
    if (desc && found.desc) desc.textContent = found.desc;
    if (bgImg && found.img) {
      bgImg.style.position = 'absolute';
      bgImg.style.inset = '0';
      bgImg.style.backgroundImage = 'url("' + found.img.replace(/"/g, '') + '")';
      bgImg.style.backgroundRepeat = 'no-repeat';
      bgImg.style.backgroundPosition = 'center top';
      bgImg.style.backgroundSize = 'cover';
      bgImg.style.backgroundColor = 'transparent';
      bgImg.style.opacity = '1';
      if (slide) {
        slide.classList.add('has-img');
        slide.style.background = '';
        var hSection = document.querySelector('.hero');
        if (hSection && window.innerWidth < 600) hSection.classList.add('img-active');
        slide.querySelectorAll('.h-content, .h-visual, .h-in .h-content').forEach(function (el) {
          el.style.cssText = 'display:none !important; visibility:hidden !important;';
        });
      }
    } else if (slide) {
      slide.querySelectorAll('.h-content, .h-visual').forEach(function (el) {
        el.style.cssText = '';
      });
    }
  });

  hC = 0;
  var hTrackEl = document.getElementById('hTrack');
  if (hTrackEl) hTrackEl.style.transform = 'translateX(0)';
  if (hT) clearInterval(hT);
  var remaining = document.querySelectorAll('.h-track .h-slide').length;
  if (remaining > 1) {
    hT = setInterval(function () {
      goH((hC + 1) % remaining);
    }, 4800);
  }
  var heroContainer = document.querySelector('.hero');
  if (heroContainer) {
    heroContainer.style.minHeight = '0';
    heroContainer.style.height = 'auto';
  }
}
