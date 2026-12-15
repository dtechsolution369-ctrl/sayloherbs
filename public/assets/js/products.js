/* ============================================================
 * Saylo Herbs India — Product Catalog, Cards & Quick View (products.js)
 * Extracted from public/index.html (Phase 4 modularization)
 * ============================================================ */

var PRODS = [
  { cat: 'Hair Care', name: 'Hair Growth Oil', price: 'Rs.399', mrp: 'Rs.499', off: '',
    desc: 'Bhringraj + Amla formula for thick healthy hair', mainImg: '', icon: '🌿', rating: '4.9',
    benefits: ['Reduces hair fall by 70% in 4-6 weeks', 'Promotes new hair growth', 'Strengthens hair roots and shaft', 'Nourishes dry scalp and removes dandruff', 'Makes hair thick, long and lustrous'],
    ingr: ['Bhringraj', 'Amla', 'Coconut Oil', 'Neem', 'Sesame Oil', 'Brahmi', 'Methi', 'Hibiscus'],
    howto: ['Warm a small amount of oil in your palms', 'Apply directly to scalp and hair roots', 'Massage gently in circular motion for 10-15 minutes', 'Leave overnight or minimum 2 hours', 'Wash with mild herbal shampoo'],
    reviews: [{ n: 'Ramesh P.', stars: 5, t: 'Bahut hi accha product! 2 mahine mein baal girna band ho gaya.' }, { n: 'Sunita G.', stars: 5, t: 'Maine ye daily use kiya, ab baal bilkul thick hain!' }] },
  { cat: 'Joint Care', name: 'Pain Relief Roll-On', price: 'Rs.199', mrp: 'Rs.249', off: '',
    desc: 'Instant relief in 2 minutes — Hot & Cool action', mainImg: '', icon: '🌿', rating: '4.8',
    benefits: ['Instant relief from joint and muscle pain', 'Hot & cooling dual action formula', 'Works in just 2-3 minutes', 'No greasy residue, easy roll-on application', 'Safe for daily use, no side effects'],
    ingr: ['Mahanarayan Oil', 'Eucalyptus', 'Camphor', 'Peppermint', 'Wintergreen', 'Clove Oil', 'Ajwain'],
    howto: ['Clean the painful area', 'Roll the ball directly on the affected area', 'Apply 2-3 times in circular motion', 'Repeat 3-4 times daily for best results', 'Keep away from eyes and open wounds'],
    reviews: [{ n: 'Anita V.', stars: 5, t: 'Knee pain instant relief. Gajab product hai!' }, { n: 'Mohan L.', stars: 5, t: 'Arthritis pain 3 hafte mein bahut kam ho gaya!' }] },
  { cat: 'Joint Care', name: 'Joint Pain Balm', price: 'Rs.299', mrp: 'Rs.399', off: '25% OFF',
    desc: 'Deep relief from Arthritis & Knee Pain', mainImg: '', icon: '🌿', rating: '4.7',
    benefits: ['Deep relief from arthritis and knee pain', 'Reduces inflammation and stiffness', 'Improves joint mobility and flexibility', 'Warm penetrating action', 'Long lasting relief up to 6-8 hours'],
    ingr: ['Nirgundi', 'Mahanarayan Oil', 'Shallaki', 'Guggul', 'Camphor', 'Til Oil', 'Eucalyptus'],
    howto: ['Take a small amount of balm on fingertips', 'Apply gently on the affected joint', 'Massage for 5-10 minutes with gentle pressure', 'Repeat 2-3 times daily', 'Best results when used consistently for 2-4 weeks'],
    reviews: [{ n: 'Geeta S.', stars: 5, t: 'Joint pain kaafi theek hua. Natural aur safe!' }, { n: 'Suresh K.', stars: 4, t: 'Ek mahine mein kaafi improvement. Very good!' }] },
  { cat: 'Digestion', name: 'Pachan Shakti Syrup', price: 'Rs.199', mrp: 'Rs.249', off: '',
    desc: 'Acidity Gas Bloating — Natural Ayurvedic Cure', mainImg: '', icon: '🌿', rating: '4.6',
    benefits: ['Improves digestion and gut health', 'Relieves acidity, bloating and gas', 'Strengthens digestive enzymes', 'Boosts appetite and nutrient absorption', 'Treats constipation naturally'],
    ingr: ['Triphala', 'Haritaki', 'Ajwain', 'Saunf', 'Hing', 'Jeera', 'Pudina', 'Amla'],
    howto: ['Take 2 teaspoons of syrup', 'Mix in half glass of lukewarm water', 'Consume 30 minutes before meals', 'Take twice daily — morning and evening', 'Continue for minimum 4 weeks for best results'],
    reviews: [{ n: 'Priya J.', stars: 5, t: 'Acidity aur bloating bahut theek hua 3 hafte mein!' }, { n: 'Ram D.', stars: 5, t: 'Best digestive syrup. Pure natural taste!' }] },
  { cat: 'Oral Care', name: 'Herbal Tooth Powder', price: 'Rs.149', mrp: 'Rs.199', off: '25% OFF',
    desc: 'Neem & Clove — Natural Teeth Whitening', mainImg: '', icon: '🌿', rating: '4.5',
    benefits: ['Prevents cavities and tooth decay', 'Natural whitening without chemicals', 'Strengthens gums and reduces sensitivity', 'Kills harmful mouth bacteria', 'Fresh breath all day long'],
    ingr: ['Neem', 'Clove', 'Black Salt', 'Camphor', 'Charcoal', 'Pudina', 'Baheda', 'Babool'],
    howto: ['Take a small pinch of powder on wet brush', 'Brush gently for 2-3 minutes', 'Pay special attention to gum line', 'Rinse thoroughly with water', 'Use twice daily - morning and night'],
    reviews: [{ n: 'Kavita M.', stars: 5, t: 'Teeth whitening visible in 2 weeks. Amazing!' }, { n: 'Ravi S.', stars: 5, t: 'Gum pain completely gone in one month!' }] },
  { cat: 'Immunity', name: 'Ashwagandha Churna', price: 'Rs.249', mrp: 'Rs.299', off: '17% OFF',
    desc: 'Strength Energy Immunity Booster', mainImg: '', icon: '🌿', rating: '4.7',
    benefits: ['Energy boost karta hai', 'Immunity strong banata hai', 'Stress kam karta hai', 'Deep sleep improve karta hai', 'Natural Ayurvedic formula'],
    ingr: ['Ashwagandha', 'Shatavari', 'Safed Musli', 'Brahmi', 'Amla'],
    howto: ['1 tsp churna lo', 'Warm milk mein mix karo', 'Raat ko sone se pehle lo', 'Roz use karo 30 din tak'],
    reviews: [{ n: 'Vivek Sharma', stars: 5, t: 'Energy bahut baad gayi ek mahine mein!' }, { n: 'Sneha Patil', stars: 5, t: 'Immunity strong hui. Cold nahi aata ab.' }] },
  { cat: 'Hair Care', name: 'Kesh Vridhi Hair Pack', price: 'Rs.299', mrp: 'Rs.399', off: '25% OFF',
    desc: 'Bhringraj Amla Deep Conditioning Pack', mainImg: '', icon: '🌿', rating: '4.6',
    benefits: ['Hair roots strong banata hai', 'Dandruff khatam karta hai', 'Hair silky smooth banata hai', 'Natural shine aata hai', 'Chemical free formula'],
    ingr: ['Bhringraj', 'Amla', 'Shikakai', 'Reetha', 'Methi', 'Neem'],
    howto: ['Pack ko thoda paani se mix karo', 'Baalon mein laga lo', '30 minute baad dholo', 'Week mein 2 baar use karo'],
    reviews: [{ n: 'Ananya Singh', stars: 5, t: 'Bahut accha hair pack! Baal chamakdar ho gaye.' }, { n: 'Ravi Kulkarni', stars: 4, t: 'Dandruff bilkul khatam hua.' }] },
  { cat: 'Skin Care', name: 'Aloe Vera Gel', price: 'Rs.179', mrp: 'Rs.229', off: '22% OFF',
    desc: 'Pure Aloe Vera — Glowing Healthy Skin', mainImg: '', icon: '🌿', rating: '4.7',
    benefits: ['Intense skin hydration and moisturization', 'Reduces acne, pimples and dark spots', 'Soothes sunburn and skin irritation', 'Natural glow and brightening effect', 'Safe for all skin types including sensitive'],
    ingr: ['Pure Aloe Vera Extract', 'Vitamin E', 'Cucumber', 'Rose Water', 'Neem', 'Turmeric', 'Glycerine'],
    howto: ['Cleanse your face with mild face wash', 'Take a small amount of gel on palm', 'Apply evenly on face and neck', 'Massage gently in upward circular motions', 'Leave on for best results — no need to rinse'],
    reviews: [{ n: 'Meena R.', stars: 5, t: 'Skin glow bahut improve hua. Love this gel!' }, { n: 'Pooja A.', stars: 5, t: 'Best aloe vera gel available. Pure and natural!' }] }
];

var BOTTLE_HTML = {
  'Hair Care':  '<div class="b-hairoil" style="transform:scale(1.4)"><div class="bcap"></div><div class="bneck"></div><div class="bbody"><div class="blabel">HAIR OIL</div></div></div>',
  'Joint Care': '<div class="b-rollon" style="transform:scale(1.6);margin-top:10px"><div class="rball"></div><div class="rring"></div><div class="rbody"><div class="rlabel">ROLL-ON</div></div></div>',
  'Digestion':  '<div class="b-syrup" style="transform:scale(1.3)"><div class="scap"></div><div class="sbody"><div class="slabel">PACHAN<span>SHAKTI</span></div></div></div>',
  'Immunity':   '<div class="b-balm" style="transform:scale(1.4)"><div class="bjar-lid"></div><div class="bjar-body"><div class="bjar-label">HERBAL BALM</div></div></div>',
  'Oral Care':  '<div class="b-tooth" style="transform:scale(1.1)"><div class="tlid"></div><div class="tbody"><div class="tlabel">HERBAL<span>TOOTH POWDER</span></div></div></div>',
  'Skin Care':  '<div class="b-aloe" style="transform:scale(1.05)"><div class="apump"></div><div class="aphead"></div><div class="abody"><div class="alabel">ALOE VERA GEL</div></div></div>'
};

var CAT_KEY = {
  'Hair Care': 'hair',
  'Joint Care': 'joint',
  'Pain Relief': 'joint',
  'Digestion': 'digestion',
  'Oral Care': 'teeth',
  'Teeth Care': 'teeth',
  'Immunity': 'immunity',
  'Skin Care': 'skin'
};

var STAR_F = '<svg class="sf" viewBox="0 0 20 20"><path d="M10 2l2 5h5l-4 3 1.5 5L10 13l-4.5 2L7 10 3 7h5z"/></svg>';
var STAR_E = '<svg class="se" viewBox="0 0 20 20"><path d="M10 2l2 5h5l-4 3 1.5 5L10 13l-4.5 2L7 10 3 7h5z"/></svg>';

var DEFAULT_PRODS_BACKUP = null;
var curProd = 0;
var spTabOn = 'benefits';
var _lf = -1;
var _lastClick = -1;
var _lastTime = 0;

function makeStars(n) {
  var s = '';
  for (var i = 1; i <= 5; i++) s += (i <= n ? STAR_F : STAR_E);
  return s;
}

function fillProductDropdowns() {
  var prods = PRODS && PRODS.length ? PRODS : DEFAULT_PRODS_BACKUP;
  if (!prods || !prods.length) return;
  var rvSel = document.getElementById('rvProd');
  if (rvSel) {
    rvSel.innerHTML = '<option value="">Select Product (optional)</option>'
      + prods.map(function (p) {
        var name = escapeHtml(p.name);
        return '<option value="' + name + '">' + name + '</option>';
      }).join('');
  }
  var oSel = document.getElementById('oProd');
  if (oSel) {
    oSel.innerHTML = '<option value="">-- Select a Product --</option>'
      + prods.map(function (p) {
        var name = escapeHtml(p.name);
        var price = escapeHtml(p.price);
        return '<option value="' + name + '">' + name + ' — ' + price + '</option>';
      }).join('');
  }
}

function buildProdsFromAdmin(adminProds) {
  return adminProds
    .filter(function (p) { return p.status !== 'inactive'; })
    .map(function (p, i) {
      var parsedBanners = [];
      if (typeof p.banners === 'string') {
        try { parsedBanners = JSON.parse(p.banners || '[]'); } catch (e) { parsedBanners = []; }
      } else if (Array.isArray(p.banners)) {
        parsedBanners = p.banners;
      }
      var ingsRaw = p.ings || p.ingredients || '';
      var howRaw = p.how || p.how_to_use || '';
      var benRaw = p.benefits || '';
      return {
        idx: i,
        cat: p.cat || 'Hair Care',
        name: p.name || 'Product',
        price: 'Rs.' + (p.price || 0),
        mrp: p.mrp ? 'Rs.' + p.mrp : '',
        off: p.off || '',
        desc: p.desc || p.description || '',
        mainImg: safeAssetUrl(p.mainImg || p.main_img || ''),
        icon: p.icon || '🌿',
        benefits: Array.isArray(benRaw) ? benRaw : (benRaw ? String(benRaw).split('\n').filter(Boolean) : []),
        ingr: Array.isArray(ingsRaw) ? ingsRaw : (ingsRaw ? String(ingsRaw).split(',').map(function (s) { return s.trim(); }).filter(Boolean) : []),
        howto: Array.isArray(howRaw) ? howRaw : (howRaw ? String(howRaw).split('\n').filter(Boolean) : []),
        reviews: [],
        rating: p.rating || '4.8',
        banners: parsedBanners
      };
    });
}

function renderGrid(displayProds) {
  var grid = document.getElementById('prodsGrid');
  if (!grid) return;
  if (displayProds && displayProds.length > 0) PRODS = displayProds;
  if (!displayProds || !displayProds.length) return;
  grid.innerHTML = displayProds.map(function (p, i) {
    var catKey = CAT_KEY[p.cat] || 'hair';
    var imgSrc = safeAssetUrl(p.mainImg);
    var imgHtml = imgSrc
      ? ''
      : (BOTTLE_HTML[p.cat] || '<div style="font-size:3rem;text-align:center;padding-top:20px;">' + escapeHtml(p.icon || '🌿') + '</div>');
    var offBadge = p.off ? '<div class="pc-off">' + escapeHtml(p.off) + '</div>' : '';
    var mrpHtml = p.mrp ? '<div class="pc-mrp">' + escapeHtml(p.mrp) + '</div>' : '';
    return '<div class="pc-wrap" data-cat="' + escapeHtml(catKey) + '" id="pfw' + i + '" onclick="flipCard(' + i + ',event)">'
      + '<div class="pc-inner">'
      + '<div class="pc-front pc">'
      + '<div class="pc-img' + (imgSrc ? ' has-real-img' : '') + '"><div class="pc-img-bg"></div>' + offBadge
      + (imgSrc
        ? '<div class="pc-real-wrap">' + ((typeof ImageOpt !== 'undefined' && ImageOpt.pictureHtml)
          ? ImageOpt.pictureHtml(imgSrc, { alt: p.name, loading: 'lazy', decoding: 'async', width: 286, height: 210 })
          : '<img src="' + escapeHtml(imgSrc) + '" alt="' + escapeHtml(p.name) + '" loading="lazy" decoding="async" width="286" height="210">') + '</div>'
        : '<div class="pc-bottle">' + imgHtml + '</div>')
      + '</div>'
      + '<div class="pc-body">'
      + '<div class="pc-cat">' + escapeHtml(p.cat) + '</div>'
      + '<div class="pc-name">' + escapeHtml(p.name) + '</div>'
      + (p.desc ? '<div class="pc-desc">' + escapeHtml(p.desc) + '</div>' : '')
      + '<div class="pc-stars">' + makeStars(5) + '<span class="pc-rating">' + escapeHtml(p.rating || '4.8') + '</span></div>'
      + '<div class="pc-bot">'
      + '<div class="pc-prices"><div class="pc-price">' + escapeHtml(p.price) + '</div>' + mrpHtml + '</div>'
      + '<div class="pc-actions">'
      + '<button class="pc-share" onclick="event.stopPropagation();shareCardProduct(' + i + ')" title="Share"><svg viewBox="0 0 24 24" style="width:13px;height:13px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg></button>'
      + '<button class="pc-add" onclick="event.stopPropagation();openOrder()" title="Buy Now"><svg viewBox="0 0 20 20"><path d="M2 2h2l.4 2M4.4 4h13l-1.5 7H6L4.4 4zM8 16a1.5 1.5 0 103 0 1.5 1.5 0 00-3 0zm7 0a1.5 1.5 0 103 0 1.5 1.5 0 00-3 0z"/></svg></button>'
      + '</div>'
      + '</div>'
      + '</div>'
      + '</div>'
      + '</div>'
      + '</div>';
  }).join('');
}

function loadFromLocalStorage() {
  fetch(API_URL + '?action=get_products_file')
    .then(function (r) { return r.json(); })
    .then(function (d) {
      var prods = d && d.ok && d.data && d.data.length > 0 ? d.data : null;
      if (prods) {
        var built = buildProdsFromAdmin(prods);
        built.forEach(function (p, i) { p.idx = i; });
        PRODS = built;
        renderGrid(built);
        fillProductDropdowns();
      } else {
        applyLocalProductsFallback();
      }
    })
    .catch(applyLocalProductsFallback);
}

function applyLocalProductsFallback() {
  try {
    var stored = localStorage.getItem('saylo_products');
    if (stored) {
      var ap = JSON.parse(stored);
      if (ap && ap.length > 0) {
        var built = buildProdsFromAdmin(ap);
        built.forEach(function (p, i) { p.idx = i; });
        PRODS = built;
        renderGrid(built);
        fillProductDropdowns();
        return;
      }
    }
  } catch (e) {}
  renderGrid(PRODS);
  fillProductDropdowns();
}

function renderProductsFromData(d) {
  if (!DEFAULT_PRODS_BACKUP) DEFAULT_PRODS_BACKUP = PRODS.slice();
  var prods = d && d.ok && d.data && d.data.products && d.data.products.length > 0
    ? d.data.products : null;
  if (prods) {
    var built = buildProdsFromAdmin(prods);
    built.forEach(function (p, i) { p.idx = i; });
    PRODS = built;
    renderGrid(built);
    fillProductDropdowns();
    try { localStorage.setItem('saylo_products', JSON.stringify(prods)); } catch (e) {}
  } else {
    loadFromLocalStorage();
    fillProductDropdowns();
  }
}

function renderProductCards(forceRefresh) {
  if (!DEFAULT_PRODS_BACKUP) DEFAULT_PRODS_BACKUP = PRODS.slice();
  var grid = document.getElementById('prodsGrid');
  if (!grid) return;
  fetchPublicData(!!forceRefresh)
    .then(function (d) {
      renderProductsFromData(d);
      if (typeof applySiteSettings === 'function') applySiteSettings(d);
    })
    .catch(function () {
      loadFromLocalStorage();
      fillProductDropdowns();
    });
}

function mergeAdminProds(adminProds) {
  if (!DEFAULT_PRODS_BACKUP) DEFAULT_PRODS_BACKUP = PRODS.slice();
  var lsProds = [];
  try { var s = localStorage.getItem('saylo_products'); if (s) lsProds = JSON.parse(s) || []; } catch (e) {}
  var prodsWithImgs = adminProds.map(function (sp) {
    if (!sp.mainImg && !sp.main_img) {
      var lp = lsProds.find(function (p) { return p.id === sp.id || p.name === sp.name; });
      if (lp && (lp.mainImg || lp.main_img)) sp.mainImg = lp.mainImg || lp.main_img;
    }
    return sp;
  });
  var built = buildProdsFromAdmin(prodsWithImgs);
  var adminNames = built.map(function (p) { return p.name.toLowerCase(); });
  var extras = DEFAULT_PRODS_BACKUP.filter(function (p) {
    return adminNames.indexOf(p.name.toLowerCase()) === -1;
  });
  var merged = built.concat(extras);
  merged.forEach(function (p, i) { p.idx = i; });
  PRODS = merged;
  return merged;
}

function loadProductsFromAPI(cb) {
  fetch(API_URL + '?action=get_products_file')
    .then(function (r) { return r.json(); })
    .then(function (d) {
      if (d && d.ok && d.data && d.data.length > 0) {
        cb(mergeAdminProds(d.data));
      } else {
        fetch(API_URL + '?action=get_products')
          .then(function (r2) { return r2.json(); })
          .then(function (d2) {
            if (d2 && d2.ok && d2.data && d2.data.length > 0) {
              cb(mergeAdminProds(d2.data));
            } else {
              try {
                var s = localStorage.getItem('saylo_products');
                if (s) { var ap = JSON.parse(s); if (ap && ap.length) { cb(mergeAdminProds(ap)); return; } }
              } catch (e) {}
              cb(null);
            }
          }).catch(function () { cb(null); });
      }
    }).catch(function () {
      try {
        var s = localStorage.getItem('saylo_products');
        if (s) { var ap = JSON.parse(s); if (ap && ap.length) { cb(mergeAdminProds(ap)); return; } }
      } catch (e) {}
      cb(null);
    });
}

function openPanelByIdx(i) { openPanel(i); }

function flipCard(i, ev) {
  var now = Date.now();
  var w = document.getElementById('pfw' + i);
  if (!w) { openPanel(i); return; }
  if (_lastClick === i && now - _lastTime < 600) {
    openPanel(i);
    _lastClick = -1;
    return;
  }
  if (_lf >= 0 && _lf !== i) {
    var pw = document.getElementById('pfw' + _lf);
    if (pw) pw.classList.remove('flipped');
  }
  w.classList.toggle('flipped');
  _lf = i;
  _lastClick = i;
  _lastTime = now;
}

function openPanel(i) {
  var p = PRODS[i];
  if (!p) return;
  curProd = i;
  document.getElementById('sp-cat').textContent = p.cat;
  document.getElementById('sp-name').textContent = p.name;
  document.getElementById('sp-price').textContent = p.price;
  document.getElementById('sp-mrp').textContent = p.mrp;
  document.getElementById('sp-off').textContent = p.off;

  var BOTTLE_BY_CAT = {
    'Hair Care':   '<div class="b-hairoil" style="transform:scale(1.4)"><div class="bcap"></div><div class="bneck"></div><div class="bbody"><div class="blabel">SAYLO HAIR OIL</div></div></div>',
    'Joint Care':  '<div class="b-rollon" style="transform:scale(1.4)"><div class="rball"></div><div class="rring"></div><div class="rbody"><div class="rlabel">PAIN ROLL-ON</div></div></div>',
    'Pain Relief': '<div class="b-rollon" style="transform:scale(1.4)"><div class="rball"></div><div class="rring"></div><div class="rbody"><div class="rlabel">PAIN ROLL-ON</div></div></div>',
    'Digestion':   '<div class="b-syrup" style="transform:scale(1.3)"><div class="scap"></div><div class="sneck"></div><div class="sbody"><div class="slabel">PACHAN SYRUP</div></div></div>',
    'Immunity':    '<div class="b-syrup" style="transform:scale(1.3)"><div class="scap"></div><div class="sneck"></div><div class="sbody"><div class="slabel">SYRUP</div></div></div>',
    'Oral Care':   '<div class="b-tooth" style="transform:scale(1.3)"><div class="tlid"></div><div class="tbody"><div class="tlabel">HERBAL<span>TOOTH POWDER</span></div></div></div>',
    'Skin Care':   '<div class="b-aloe" style="transform:scale(1.3)"><div class="apump"></div><div class="aphead"></div><div class="abody"><div class="alabel">ALOE VERA GEL</div></div></div>',
    'default':     '<div class="b-syrup" style="transform:scale(1.3)"><div class="scap"></div><div class="sneck"></div><div class="sbody"><div class="slabel">PRODUCT</div></div></div>'
  };

  var spRealImg = safeAssetUrl(p.mainImg);
  var spImgEl = document.getElementById('sp-img');
  spImgEl.style.background = spRealImg ? '#fff' : '';
  spImgEl.innerHTML = spRealImg
    ? '<div style="position:absolute;inset:0;background:#fff;display:flex;align-items:center;justify-content:center;">'
      + ((typeof ImageOpt !== 'undefined' && ImageOpt.pictureHtml)
        ? ImageOpt.pictureHtml(spRealImg, { alt: p.name, decoding: 'async', style: 'width:100%;height:100%;object-fit:contain;display:block;padding:12px;box-sizing:border-box;' })
        : '<img src="' + escapeHtml(spRealImg) + '" alt="' + escapeHtml(p.name) + '" decoding="async" style="width:100%;height:100%;object-fit:contain;display:block;padding:12px;box-sizing:border-box;">')
      + '</div>'
    : (BOTTLE_BY_CAT[p.cat] || BOTTLE_BY_CAT['default']);

  var prodBanners = Array.isArray(p.banners) ? p.banners : [];
  var getBannerImg = function (n) {
    var b = prodBanners[n];
    var bImg = b ? safeAssetUrl(b.img) : '';
    if (!bImg) return '';
    var bMedia = (typeof ImageOpt !== 'undefined' && ImageOpt.pictureHtml)
      ? ImageOpt.pictureHtml(bImg, { alt: '', loading: 'lazy', decoding: 'async', style: 'width:100%;border-radius:10px;margin-bottom:12px;object-fit:contain;max-height:220px;' })
      : '<img src="' + escapeHtml(bImg) + '" alt="" loading="lazy" decoding="async" style="width:100%;border-radius:10px;margin-bottom:12px;object-fit:contain;max-height:220px;">';
    return bMedia
      + (b.txt ? '<p style="font-size:13px;color:#555;margin-bottom:12px;padding:0 4px;">' + escapeHtml(b.txt) + '</p>' : '');
  };

  document.getElementById('spc-benefits').innerHTML = getBannerImg(3)
    + '<ul class="sp-benefit-list">'
    + (p.benefits || []).map(function (b) {
      return '<li><svg viewBox="0 0 20 20"><path d="M10 2C5.6 2 2 5.6 2 10s3.6 8 8 8 8-3.6 8-8-3.6-8-8-8zm-1 11.4L5.3 9.7l1.4-1.4L9 10.6l4.3-4.3 1.4 1.4-4.7 4.7z"/></svg>' + escapeHtml(b) + '</li>';
    }).join('')
    + '</ul>';

  document.getElementById('spc-ingr').innerHTML = getBannerImg(1)
    + '<div class="sp-ingr-chips">'
    + (p.ingr || []).map(function (x) { return '<span class="sp-ingr-chip">' + escapeHtml(x) + '</span>'; }).join('')
    + '</div>';

  document.getElementById('spc-howto').innerHTML = getBannerImg(0)
    + '<ol class="sp-how-steps">'
    + (p.howto || []).map(function (s) { return '<li>' + escapeHtml(s) + '</li>'; }).join('')
    + '</ol>';

  document.getElementById('spc-reviews').innerHTML = (p.reviews || []).map(function (r) {
    var starCount = Math.max(0, Math.min(5, parseInt(r.stars, 10) || 5));
    return '<div class="sp-rv-card"><div class="sp-rv-top"><span class="sp-rv-name">' + escapeHtml(r.n)
      + '</span><div class="sp-rv-stars">' + Array(starCount).fill('<svg viewBox="0 0 20 20"><path d="M10 2l2 5h5l-4 3 1.5 5L10 13l-4.5 2L7 10 3 7h5z"/></svg>').join('')
      + '</div></div><div class="sp-rv-text">"' + escapeHtml(r.t) + '"</div></div>';
  }).join('');

  spTab(document.querySelector('.sp-tab'), 'benefits');
  document.getElementById('panelDim').classList.add('on');
  document.getElementById('sidePanel').classList.add('on');
  document.body.style.overflow = 'hidden';
}

function closePanel() {
  document.getElementById('panelDim').classList.remove('on');
  document.getElementById('sidePanel').classList.remove('on');
  document.body.style.overflow = '';
}

function spTab(el, id) {
  spTabOn = id;
  document.querySelectorAll('.sp-tab').forEach(function (t) { t.classList.remove('on'); });
  document.querySelectorAll('.sp-content').forEach(function (c) { c.classList.remove('on'); });
  if (el) el.classList.add('on');
  var pane = document.getElementById('spc-' + id);
  if (pane) pane.classList.add('on');
}

function filterCat(el, cat) {
  document.querySelectorAll('.cn-item').forEach(function (i) { i.classList.remove('on'); });
  if (el) el.classList.add('on');
  document.querySelectorAll('.pc-wrap').forEach(function (c) {
    c.style.display = (cat === 'all' || c.dataset.cat === cat) ? '' : 'none';
  });
  if (!document.querySelector('.pc-wrap')) {
    document.querySelectorAll('.pc').forEach(function (c) {
      c.style.display = (cat === 'all' || c.dataset.cat === cat) ? '' : 'none';
    });
  }
}

function shareCardProduct(idx) {
  var p = PRODS[idx];
  if (!p) return;
  var waNum = window.WA || '919822966574';
  var displayNum = '+' + waNum.slice(0, 2) + ' ' + waNum.slice(2, 7) + ' ' + waNum.slice(7);
  var msg = '🌿 *Saylo Herbs India*\n\n✨ *' + p.name + '*\n📂 ' + p.cat + '\n💰 ' + p.price + '\n\n' + p.desc + '\n\nOrder karne ke liye:\n📞 ' + displayNum + '\n💬 wa.me/' + waNum + '\n\n#SayloHerbs #Ayurvedic #HealthWithNature';
  window.open('https://wa.me/?text=' + encodeURIComponent(msg), '_blank');
}

function shareProduct() {
  var nameEl = document.getElementById('sp-name');
  var priceEl = document.getElementById('sp-price');
  var name = nameEl ? nameEl.textContent : 'Saylo Herbs Product';
  var price = priceEl ? priceEl.textContent : '';
  var waNum = window.WA || '919822966574';
  var displayNum = '+' + waNum.slice(0, 2) + ' ' + waNum.slice(2, 7) + ' ' + waNum.slice(7);
  var msg = '🌿 *Saylo Herbs India*\n\n✨ ' + name + '\n💰 ' + price + '\n\nAyurvedic, 100% Natural product. Order karne ke liye:\n📞 ' + displayNum + '\n\n#SayloHerbs #Ayurvedic #HealthWithNature';
  window.open('https://wa.me/?text=' + encodeURIComponent(msg), '_blank');
}
