#!/usr/bin/env node
/**
 * Phase 8 Task 01 — Targeted Regression Tests for Product Interaction & Side Panel UX Fixes:
 *   Bug 1: Single-click opens product side panel (no double-click / no .flipped rotation)
 *   Bug 2: Single top image swaps cleanly per tab (Overview/Benefits/Ingredients/HowToUse/Reviews);
 *          zero duplicate banners inside tab panes; all 7 text-only slots preserved; fallback to mainImg;
 *          state resets when opening another product; WebP + kill-switch compatible.
 *   Bug 3: Closing side panel restores cards (no .flipped stuck), body scroll, focus, category filter;
 *          Escape key closes panel.
 */

const fs = require('fs');
const path = require('path');
const vm = require('vm');

const root = path.resolve(__dirname, '..');
let pass = 0;
let fail = 0;

function ok(label, cond, detail) {
  if (cond) {
    pass++;
    console.log('[PASS] ' + label);
  } else {
    fail++;
    console.log('[FAIL] ' + label + (detail ? ' — ' + detail : ''));
  }
}

function makeClassList(initial = []) {
  const set = new Set(initial);
  return {
    add: (c) => set.add(c),
    remove: (c) => set.delete(c),
    contains: (c) => set.has(c),
    toggle: (c, force) => {
      if (force === undefined) {
        if (set.has(c)) { set.delete(c); return false; }
        set.add(c); return true;
      }
      if (force) set.add(c); else set.delete(c);
      return !!force;
    },
    _set: set,
  };
}

function makeEl(id, extra = {}) {
  const attrs = Object.assign({}, extra.attrs || {});
  return {
    id,
    innerHTML: '',
    textContent: '',
    style: {},
    dataset: {},
    scrollTop: 0,
    classList: makeClassList(extra.classes || []),
    focused: 0,
    focusOpts: null,
    focus(opts) { this.focused++; this.focusOpts = opts || null; },
    getAttribute: (k) => attrs[k] || '',
    setAttribute: (k, v) => { attrs[k] = String(v); },
    removeAttribute: (k) => { delete attrs[k]; },
  };
}

// Build minimal DOM representing public/index.html side panel + grid
const els = {
  prodsGrid: makeEl('prodsGrid'),
  'sp-cat': makeEl('sp-cat'),
  'sp-name': makeEl('sp-name'),
  'sp-price': makeEl('sp-price'),
  'sp-mrp': makeEl('sp-mrp'),
  'sp-off': makeEl('sp-off'),
  'sp-img': makeEl('sp-img'),
  'spc-overview': makeEl('spc-overview', { classes: ['sp-content', 'on'] }),
  'spc-benefits': makeEl('spc-benefits', { classes: ['sp-content'] }),
  'spc-ingr': makeEl('spc-ingr', { classes: ['sp-content'] }),
  'spc-howto': makeEl('spc-howto', { classes: ['sp-content'] }),
  'spc-reviews': makeEl('spc-reviews', { classes: ['sp-content'] }),
  sidePanel: makeEl('sidePanel'),
  panelDim: makeEl('panelDim'),
};

const tabEls = [
  makeEl('tab-overview', { classes: ['sp-tab', 'on'], attrs: { 'data-tab': 'overview' } }),
  makeEl('tab-benefits', { classes: ['sp-tab'], attrs: { 'data-tab': 'benefits' } }),
  makeEl('tab-ingr', { classes: ['sp-tab'], attrs: { 'data-tab': 'ingr' } }),
  makeEl('tab-howto', { classes: ['sp-tab'], attrs: { 'data-tab': 'howto' } }),
  makeEl('tab-reviews', { classes: ['sp-tab'], attrs: { 'data-tab': 'reviews' } }),
];
const paneEls = [els['spc-overview'], els['spc-benefits'], els['spc-ingr'], els['spc-howto'], els['spc-reviews']];
const cardEls = Array.from({ length: 14 }, (_, i) => makeEl('pfw' + i, { classes: ['pc-wrap'] }));
const docListeners = {};

const sandbox = {
  console,
  Date,
  window: { WA: '919822966574', open: () => {} },
  document: {
    readyState: 'complete',
    body: { style: { overflow: '' } },
    addEventListener: (ev, fn) => { docListeners[ev] = fn; },
    getElementById: (id) => els[id] || (id.startsWith('pfw') ? cardEls[parseInt(id.slice(3), 10)] : null),
    querySelector: (sel) => {
      if (sel === '.sp-tab[data-tab="overview"]') return tabEls[0];
      if (sel === '.sp-tab') return tabEls[0];
      return null;
    },
    querySelectorAll: (sel) => {
      if (sel === '.sp-tab') return tabEls;
      if (sel === '.sp-content') return paneEls;
      if (sel === '.pc-wrap.flipped') return cardEls.filter((c) => c.classList.contains('flipped'));
      if (sel === '.pc-wrap') return cardEls;
      return [];
    },
  },
};

vm.createContext(sandbox);
vm.runInContext(fs.readFileSync(path.join(root, 'public/assets/js/api.js'), 'utf8'), sandbox);
vm.runInContext(fs.readFileSync(path.join(root, 'public/assets/js/image-opt.js'), 'utf8'), sandbox);
vm.runInContext(fs.readFileSync(path.join(root, 'public/assets/js/products.js'), 'utf8'), sandbox);

// Load real 14 migrated products + real manifest (read-only)
const rawProducts = JSON.parse(fs.readFileSync(path.join(root, 'storage/data/products_data.json'), 'utf8'));
const manifest = JSON.parse(fs.readFileSync(path.join(root, 'storage/data/image_optimization_manifest.json'), 'utf8'));
const imgMap = {};
for (const it of manifest.items) {
  imgMap[it.original_url] = { webp: it.optimized_url, w: it.opt_width, h: it.opt_height };
}
sandbox.ImageOpt.setMap(imgMap);

const built = sandbox.buildProdsFromAdmin(rawProducts);
sandbox.renderGrid(built);

// --- BUG 1 TESTS ---
console.log('=== BUG 1: Single-click product opening ===');
ok('renderGrid outputs 14 cards with single-click openPanel and keyboard attrs',
  (els.prodsGrid.innerHTML.match(/onclick="openPanel\(\d+, this\)"/g) || []).length === 14
  && !els.prodsGrid.innerHTML.includes('flipCard(')
  && (els.prodsGrid.innerHTML.match(/role="button" tabindex="0"/g) || []).length === 14
);
ok('Independent share and cart buttons keep event.stopPropagation()',
  (els.prodsGrid.innerHTML.match(/class="pc-share" onclick="event\.stopPropagation\(\);shareCardProduct/g) || []).length === 14
  && (els.prodsGrid.innerHTML.match(/class="pc-add" onclick="event\.stopPropagation\(\);addToCartByIndex/g) || []).length === 14
);

const hairIdx = built.findIndex((p) => p.name === 'Saylo Hair Oil');
const toothIdx = built.findIndex((p) => p.name === 'Herbal Tooth Powder');
const inhalerIdx = built.findIndex((p) => p.name === 'Saylo Inheler');
const khajIdx = built.findIndex((p) => p.name === 'Saylo Khaj Ointement');
ok('Located Hair Oil, Tooth Powder, Inhaler, and Khaj Ointement',
  hairIdx >= 0 && toothIdx >= 0 && inhalerIdx >= 0 && khajIdx >= 0
);

// Single click opens immediately, even via legacy flipCard alias
sandbox.flipCard(inhalerIdx);
ok('Legacy flipCard() opens panel on first call without adding .flipped',
  els.sidePanel.classList.contains('on')
  && els['sp-name'].textContent === 'Saylo Inheler'
  && !cardEls[inhalerIdx].classList.contains('flipped')
);
sandbox.closePanel();

// --- BUG 2 TESTS (across ALL 14 products!) ---
console.log('\n=== BUG 2: Top banner placement, text-only preservation & state reset ===');
let dupBannerCount = 0;
let wrongTopImgCount = 0;
let missingFallbackCount = 0;
let textOnlyPreservedCount = 0;

for (let i = 0; i < built.length; i++) {
  const p = built[i];
  els.sidePanel.scrollTop = 250;
  sandbox.openPanel(i, cardEls[i]);

  // Initial tab must reset to overview showing mainImg (NOT banner)
  const mainWebp = imgMap[p.mainImg] ? imgMap[p.mainImg].webp : p.mainImg;
  if (!tabEls[0].classList.contains('on') || !els['sp-img'].innerHTML.includes(mainWebp) || els.sidePanel.scrollTop !== 0) {
    wrongTopImgCount++;
  }

  // Check zero duplicate <img> or <picture> inside ALL 5 panes
  for (const pane of paneEls) {
    if (/<img\b|<picture\b/i.test(pane.innerHTML)) dupBannerCount++;
  }

  // Switch through benefits (3), ingr (1), howto (0), reviews (-1), overview (-1)
  const checks = [
    ['benefits', tabEls[1], 3],
    ['ingr', tabEls[2], 1],
    ['howto', tabEls[3], 0],
    ['reviews', tabEls[4], -1],
    ['overview', tabEls[0], -1],
  ];
  for (const [tid, tEl, slotIdx] of checks) {
    sandbox.spTab(tEl, tid);
    const slot = slotIdx >= 0 && Array.isArray(p.banners) ? p.banners[slotIdx] : null;
    const expectedOrig = (slot && slot.img) ? slot.img : p.mainImg;
    const expectedWebp = imgMap[expectedOrig] ? imgMap[expectedOrig].webp : expectedOrig;
    if (!els['sp-img'].innerHTML.includes(expectedWebp)) {
      if (slot && slot.img) wrongTopImgCount++;
      else missingFallbackCount++;
    }
    if (slot && slot.img && !els['sp-img'].classList.contains('is-banner')) wrongTopImgCount++;
    if ((!slot || !slot.img) && els['sp-img'].classList.contains('is-banner')) missingFallbackCount++;
  }

  // Count preserved non-redundant text-only slots & verify redundant headings are suppressed
  if (Array.isArray(p.banners)) {
    p.banners.forEach((slot, sIdx) => {
      if (slot && !slot.img && slot.txt && slot.txt.trim()) {
        const targetPane = sIdx === 2 ? els['spc-overview'] : sIdx === 3 ? els['spc-benefits'] : sIdx === 1 ? els['spc-ingr'] : els['spc-howto'];
        if (targetPane.innerHTML.includes(slot.txt.trim())) textOnlyPreservedCount++;
      }
    });
  }
}

ok('All 14 products swap #sp-img accurately on every tab & reset to overview/scrollTop=0', wrongTopImgCount === 0, 'bad=' + wrongTopImgCount);
ok('Zero duplicate <img> or <picture> tags inside ANY tab pane across all 14 products', dupBannerCount === 0, 'dups=' + dupBannerCount);
ok('Tabs without banner image fall back cleanly to original product image (never empty)', missingFallbackCount === 0, 'bad=' + missingFallbackCount);
ok('Meaningful text-only slot preserved (Khaj Ointement) while 6 redundant "How It Works" labels hidden', textOnlyPreservedCount === 1, 'preserved=' + textOnlyPreservedCount);

// Verify all 12 redundant standalone headings hidden, meaningful notes kept
sandbox.openPanel(hairIdx, cardEls[hairIdx]);
ok('Hair Oil hides redundant "Benefits" note & "How It Works" note while keeping real instructions',
  !els['spc-benefits'].innerHTML.includes('sp-banner-note')
  && !els['spc-overview'].innerHTML.includes('How It Works')
  && els['spc-howto'].innerHTML.includes('Take a suitable amount of hair oil')
);
sandbox.openPanel(toothIdx, cardEls[toothIdx]);
ok('Tooth Powder hides redundant "How To Use" note while keeping dental problems note',
  !els['spc-howto'].innerHTML.includes('sp-banner-note')
  && els['spc-benefits'].innerHTML.includes('Common Dental Problems')
);
ok('isRedundantBannerHeading never strips meaningful text containing a heading word',
  sandbox.isRedundantBannerHeading('Benefits: relieves knee pain', 'benefits') === false
  && sandbox.isRedundantBannerHeading('Benefits', 'benefits') === true
  && sandbox.isRedundantBannerHeading('Key Ingredients', 'ingr') === true
  && sandbox.isRedundantBannerHeading('How To Use', 'howto') === true
);

// --- TASK 02: DISCOUNT BADGE & LOADER LEAF CSS CHECKS ---
console.log('\n=== TASK 02: Discount badge & loader leaf safeguards ===');
ok('Discount badge hidden when price == MRP, price > MRP, or invalid',
  sandbox.getValidDiscountBadge({ price: 'Rs.399.00', mrp: 'Rs.399.00', off: '' }) === ''
  && sandbox.getValidDiscountBadge({ price: 'Rs.450.00', mrp: 'Rs.399.00', off: '15% OFF' }) === ''
  && sandbox.getValidDiscountBadge({ price: 'Rs.0.00', mrp: 'Rs.399.00', off: '10% OFF' }) === ''
);
ok('Discount badge preserves genuine discounts (explicit or computed, ignoring 0%)',
  sandbox.getValidDiscountBadge({ price: 'Rs.299.00', mrp: 'Rs.399.00', off: '20% OFF' }) === '20% OFF'
  && sandbox.getValidDiscountBadge({ price: 'Rs.299.00', mrp: 'Rs.399.00', off: '' }) === '25% OFF'
  && sandbox.getValidDiscountBadge({ price: 'Rs.299.00', mrp: 'Rs.399.00', off: '0%' }) === '25% OFF'
);
sandbox.openPanel(hairIdx, cardEls[hairIdx]);
ok('#sp-off hidden when Saylo Hair Oil price == MRP', els['sp-off'].textContent === '' && els['sp-off'].style.display === 'none');
ok('All 14 cards hide .pc-off when price == MRP', !els.prodsGrid.innerHTML.includes('class="pc-off"'));

const mainCss = fs.readFileSync(path.join(root, 'public/assets/css/main.css'), 'utf8');
const loaderCss = mainCss.slice(mainCss.indexOf('/* ===== LOADER ===== */'), mainCss.indexOf('/* ===== OFFER STRIP ===== */'));
ok('Loader CSS keeps leaves behind logo (z-index 1 vs 2), pointer-events:none, and off center lane',
  loaderCss.includes('z-index: 1;') && loaderCss.includes('z-index: 2;')
  && loaderCss.includes('pointer-events: none;') && !loaderCss.includes('left: 50%;')
);

// Khaj Ointement explicit check
sandbox.openPanel(khajIdx, cardEls[khajIdx]);
sandbox.spTab(tabEls[3], 'howto');
ok('Khaj Ointement How To Use shows mainImg fallback + 181-char instruction text',
  els['sp-img'].innerHTML.includes(imgMap[built[khajIdx].mainImg].webp)
  && !els['sp-img'].classList.contains('is-banner')
  && els['spc-howto'].innerHTML.includes('Take a small amount of ointment')
);

// WebP kill-switch check on side panel
sandbox.ImageOpt.setMap({});
sandbox.openPanel(hairIdx, cardEls[hairIdx]);
sandbox.spTab(tabEls[1], 'benefits');
ok('With empty image_map (IMAGE_OPT_ENABLED=false), side panel falls back to plain original PNG',
  !els['sp-img'].innerHTML.includes('<picture')
  && !els['sp-img'].innerHTML.includes('.webp')
  && els['sp-img'].innerHTML.includes(built[hairIdx].banners[3].img)
);
sandbox.ImageOpt.setMap(imgMap);

// --- BUG 3 TESTS ---
console.log('\n=== BUG 3: Close restores card, focus, scroll, and Escape key ===');
cardEls[toothIdx].classList.add('flipped'); // simulate stale class
sandbox.openPanel(toothIdx, cardEls[toothIdx]);
ok('Opening panel clears any stale .flipped class immediately', !cardEls[toothIdx].classList.contains('flipped'));
const prevFocusCount = cardEls[toothIdx].focused;
sandbox.closePanel();
ok('Closing panel removes .on, restores body overflow, keeps 0 .flipped cards, restores focus without scroll',
  !els.sidePanel.classList.contains('on')
  && !els.panelDim.classList.contains('on')
  && sandbox.document.body.style.overflow === ''
  && cardEls.every((c) => !c.classList.contains('flipped'))
  && cardEls[toothIdx].focused === prevFocusCount + 1
  && cardEls[toothIdx].focusOpts && cardEls[toothIdx].focusOpts.preventScroll === true
);

// Repeated open/close cycles (5x)
let cyclesOk = true;
for (let k = 0; k < 5; k++) {
  sandbox.openPanel(hairIdx, cardEls[hairIdx]);
  if (!els.sidePanel.classList.contains('on')) cyclesOk = false;
  sandbox.closePanel();
  if (els.sidePanel.classList.contains('on') || cardEls[hairIdx].classList.contains('flipped')) cyclesOk = false;
}
ok('5 repeated open/close cycles on Saylo Hair Oil succeed cleanly', cyclesOk);

// Escape key closes panel
sandbox.openPanel(hairIdx, cardEls[hairIdx]);
docListeners.keydown({ key: 'Escape' });
ok('Escape key closes side panel and restores body overflow',
  !els.sidePanel.classList.contains('on') && sandbox.document.body.style.overflow === ''
);

// Category filter remains untouched after open/close
cardEls[0].style.display = 'none'; // simulate active filter hiding card 0
sandbox.openPanel(hairIdx, cardEls[hairIdx]);
sandbox.closePanel();
ok('Category filter display state preserved after open/close', cardEls[0].style.display === 'none');

console.log(`\nProduct UX regression tests: ${pass} passed, ${fail} failed`);
process.exit(fail === 0 ? 0 : 1);
