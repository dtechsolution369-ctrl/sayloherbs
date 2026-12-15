/* ============================================================
 * Saylo Herbs India — Shopping Cart (cart.js)
 * Stores ONLY [{ product_id, qty }] in localStorage (no PII,
 * no trusted prices). Final prices and availability are always
 * validated & recalculated authoritatively on the server.
 * ============================================================ */

var CART_STORAGE_KEY = 'saylo_cart_v1';
var CART_MAX_QTY = 999;

function makeIdempotencyKey(prefix) {
  var rand = '';
  if (typeof crypto !== 'undefined' && crypto.getRandomValues) {
    var arr = new Uint8Array(8);
    crypto.getRandomValues(arr);
    rand = Array.from(arr).map(function (b) { return b.toString(16).padStart(2, '0'); }).join('');
  } else {
    rand = Math.random().toString(16).slice(2) + Date.now().toString(16);
  }
  return (prefix || 'req') + '_' + rand;
}

function readCartStorage() {
  try {
    var raw = localStorage.getItem(CART_STORAGE_KEY);
    if (!raw) return [];
    var parsed = JSON.parse(raw);
    if (!Array.isArray(parsed)) return [];
    var out = [];
    var seen = {};
    parsed.forEach(function (entry) {
      if (!entry || typeof entry.product_id !== 'string') return;
      var pid = entry.product_id.trim();
      var qty = parseInt(entry.qty, 10) || 0;
      if (!pid || !/^[a-zA-Z0-9_-]{1,50}$/.test(pid) || qty < 1) return;
      qty = Math.min(CART_MAX_QTY, qty);
      if (seen[pid]) {
        seen[pid].qty = Math.min(CART_MAX_QTY, seen[pid].qty + qty);
      } else {
        var row = { product_id: pid, qty: qty };
        seen[pid] = row;
        out.push(row);
      }
    });
    return out;
  } catch (e) {
    return [];
  }
}

function writeCartStorage(items) {
  try {
    if (!items || !items.length) localStorage.removeItem(CART_STORAGE_KEY);
    else localStorage.setItem(CART_STORAGE_KEY, JSON.stringify(items));
  } catch (e) {}
}

function getCartDetails() {
  var raw = readCartStorage();
  var catalog = (typeof PRODS !== 'undefined' && Array.isArray(PRODS)) ? PRODS : [];
  var byId = {};
  catalog.forEach(function (p) {
    if (p && p.id) byId[String(p.id)] = p;
  });

  var subtotal = 0;
  var totalQty = 0;
  var hasUnavailable = false;
  var lines = raw.map(function (entry) {
    var prod = byId[entry.product_id] || null;
    if (!prod) {
      hasUnavailable = true;
      return {
        product_id: entry.product_id,
        qty: entry.qty,
        available: false,
        name: 'Unavailable product (' + entry.product_id + ')',
        unit_price: 0,
        line_total: 0,
        mainImg: ''
      };
    }
    var unitPrice = typeof prod.priceNum === 'number'
      ? prod.priceNum
      : (parseFloat(String(prod.price || '0').replace(/[^0-9.\-]/g, '')) || 0);
    var lineTotal = Math.round(unitPrice * entry.qty * 100) / 100;
    subtotal = Math.round((subtotal + lineTotal) * 100) / 100;
    totalQty += entry.qty;
    return {
      product_id: entry.product_id,
      qty: entry.qty,
      available: true,
      name: prod.name || 'Product',
      unit_price: unitPrice,
      line_total: lineTotal,
      mainImg: prod.mainImg || ''
    };
  });

  return {
    lines: lines,
    totalQty: totalQty,
    subtotal: subtotal,
    hasUnavailable: hasUnavailable
  };
}

function addToCart(productId, qty) {
  var pid = String(productId || '').trim();
  if (!pid || !/^[a-zA-Z0-9_-]{1,50}$/.test(pid)) return false;
  var addQty = Math.max(1, Math.min(CART_MAX_QTY, parseInt(qty, 10) || 1));

  var prod = (typeof PRODS !== 'undefined' && Array.isArray(PRODS))
    ? PRODS.find(function (p) { return String(p.id) === pid; })
    : null;
  if (!prod) {
    if (typeof showSyncToast === 'function') showSyncToast('⚠️ This product is currently unavailable.');
    return false;
  }

  var items = readCartStorage();
  var found = items.find(function (it) { return it.product_id === pid; });
  if (found) {
    found.qty = Math.min(CART_MAX_QTY, found.qty + addQty);
  } else {
    items.push({ product_id: pid, qty: addQty });
  }
  writeCartStorage(items);
  refreshCartUI();
  if (typeof showSyncToast === 'function') {
    showSyncToast('🛒 Added to cart: ' + prod.name);
  }
  return true;
}

function addToCartByIndex(idx) {
  if (typeof PRODS === 'undefined' || !PRODS[idx]) return;
  addToCart(PRODS[idx].id, 1);
}

function addCurrentPanelProductToCart() {
  if (typeof PRODS === 'undefined' || typeof curProd === 'undefined' || !PRODS[curProd]) return;
  if (addToCart(PRODS[curProd].id, 1)) {
    if (typeof closePanel === 'function') closePanel();
    openCart();
  }
}

function updateCartQty(productId, delta) {
  var items = readCartStorage();
  var next = [];
  items.forEach(function (it) {
    if (it.product_id !== productId) {
      next.push(it);
      return;
    }
    var nq = it.qty + delta;
    if (nq >= 1) {
      it.qty = Math.min(CART_MAX_QTY, nq);
      next.push(it);
    }
  });
  writeCartStorage(next);
  refreshCartUI();
}

function removeFromCart(productId) {
  var items = readCartStorage().filter(function (it) { return it.product_id !== productId; });
  writeCartStorage(items);
  refreshCartUI();
}

function clearCart() {
  writeCartStorage([]);
  refreshCartUI();
}

function refreshCartUI() {
  var info = getCartDetails();
  var badge = document.getElementById('cartCount');
  if (badge) {
    badge.textContent = info.totalQty > 0 ? String(info.totalQty) : '';
    badge.style.display = info.totalQty > 0 ? 'inline-flex' : 'none';
  }
  var mobBadge = document.getElementById('mobCartCount');
  if (mobBadge) {
    mobBadge.textContent = info.totalQty > 0 ? String(info.totalQty) : '0';
  }

  var listEl = document.getElementById('cartItems');
  var sumEl = document.getElementById('cartSubtotal');
  var chkBtn = document.getElementById('cartCheckoutBtn');
  var clrBtn = document.getElementById('cartClearBtn');
  var warnEl = document.getElementById('cartWarn');

  if (sumEl) {
    sumEl.textContent = 'Rs.' + info.subtotal.toFixed(2).replace(/\.00$/, '');
  }
  if (clrBtn) clrBtn.style.display = info.lines.length ? '' : 'none';
  if (chkBtn) {
    chkBtn.disabled = !info.lines.length || info.hasUnavailable;
  }
  if (warnEl) {
    warnEl.style.display = info.hasUnavailable ? 'block' : 'none';
  }

  if (!listEl) return;
  if (!info.lines.length) {
    listEl.innerHTML = '<div class="cart-empty"><div class="cart-empty-ico">🛒</div><p>Your cart is empty.</p><button type="button" class="cart-browse-btn" onclick="closeCart();var p=document.getElementById(\'prods\');if(p)p.scrollIntoView({behavior:\'smooth\'});">Browse Products</button></div>';
    return;
  }

  listEl.innerHTML = info.lines.map(function (line) {
    var safeId = escapeHtml(line.product_id);
    var safeImg = safeAssetUrl(line.mainImg);
    var imgHtml = safeImg
      ? ((typeof ImageOpt !== 'undefined' && ImageOpt.pictureHtml)
        ? ImageOpt.pictureHtml(safeImg, { alt: line.name, width: 52, height: 52, decoding: 'async' })
        : '<img src="' + escapeHtml(safeImg) + '" alt="' + escapeHtml(line.name) + '" width="52" height="52" decoding="async">')
      : '<div class="cart-item-ph">🌿</div>';

    var priceInfo = line.available
      ? ('Rs.' + line.unit_price.toFixed(2).replace(/\.00$/, '') + ' × ' + line.qty + ' = <strong>Rs.' + line.line_total.toFixed(2).replace(/\.00$/, '') + '</strong>')
      : '<span class="cart-unavail">No longer available — please remove</span>';

    return '<div class="cart-item' + (line.available ? '' : ' is-unavail') + '">'
      + '<div class="cart-item-img">' + imgHtml + '</div>'
      + '<div class="cart-item-info">'
      + '<div class="cart-item-name">' + escapeHtml(line.name) + '</div>'
      + '<div class="cart-item-price">' + priceInfo + '</div>'
      + '<div class="cart-item-ctrl">'
      + (line.available
        ? ('<button type="button" class="cart-qbtn" aria-label="Decrease quantity" onclick="updateCartQty(\'' + safeId + '\', -1)">−</button>'
          + '<span class="cart-qval">' + line.qty + '</span>'
          + '<button type="button" class="cart-qbtn" aria-label="Increase quantity" onclick="updateCartQty(\'' + safeId + '\', 1)">+</button>')
        : '')
      + '<button type="button" class="cart-rm-btn" onclick="removeFromCart(\'' + safeId + '\')">Remove</button>'
      + '</div></div></div>';
  }).join('');
}

function openCart() {
  refreshCartUI();
  var dim = document.getElementById('cartDim');
  var drw = document.getElementById('cartDrawer');
  if (dim) dim.classList.add('on');
  if (drw) drw.classList.add('on');
  document.body.style.overflow = 'hidden';
}

function closeCart() {
  var dim = document.getElementById('cartDim');
  var drw = document.getElementById('cartDrawer');
  if (dim) dim.classList.remove('on');
  if (drw) drw.classList.remove('on');
  document.body.style.overflow = '';
}

function checkoutFromCart() {
  var info = getCartDetails();
  if (!info.lines.length || info.hasUnavailable) return;
  closeCart();
  if (typeof openOrder === 'function') openOrder({ mode: 'cart' });
}
