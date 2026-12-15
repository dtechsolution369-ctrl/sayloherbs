/* ============================================================
 * Saylo Herbs India — Admin Data Management (admin-data.js)
 * Server-backed Dashboard, Orders, Customers, Products,
 * Reviews, Testimonials, and Enquiries with XSS escaping
 * ============================================================ */

var editingProd = null;
var editingReviewId = null;
var editingTestiId = null;
var _cachedProducts = [];
var _cachedReviews = [];
var _cachedTestis = [];
var _cachedOrders = [];

/* ── DASHBOARD ── */
function renderDashboard() {
  adminApi('dashboard_stats', null, 'GET').then(function (res) {
    if (!res.ok || !res.data) return;
    var d = res.data;
    document.getElementById('ds-orders').textContent = d.orders || 0;
    document.getElementById('ds-customers').textContent = d.customers || 0;
    document.getElementById('ds-products').textContent = d.products || 0;
    document.getElementById('ds-enquiries').textContent = d.enquiries || 0;
    document.getElementById('orderBadge').textContent = d.orders > 0 ? String(d.orders) : '';

    var ro = document.getElementById('ds-recent-orders');
    if (ro) {
      var recent = d.recent || [];
      if (!recent.length) {
        ro.innerHTML = '<div class="empty-state"><div class="es-ico">📭</div><p>No orders yet</p></div>';
      } else {
        ro.innerHTML = '<table class="data-table"><thead><tr><th>Customer</th><th>Product</th><th>Qty</th><th>Time</th></tr></thead><tbody>'
          + recent.map(function (o) {
            return '<tr><td><strong>' + adminEscapeHtml(o.customer_name || o.name) + '</strong></td>'
              + '<td>' + adminEscapeHtml(o.product) + '</td>'
              + '<td>' + adminEscapeHtml(o.quantity) + '</td>'
              + '<td style="font-size:0.7rem;color:var(--muted);">' + adminEscapeHtml(o.created_at) + '</td></tr>';
          }).join('')
          + '</tbody></table>';
      }
    }

    var tp = document.getElementById('ds-top-products');
    if (tp) {
      var top = d.top || [];
      if (!top.length) {
        tp.innerHTML = '<div class="empty-state"><div class="es-ico">🧴</div><p>No order data</p></div>';
      } else {
        tp.innerHTML = top.map(function (item, idx) {
          return '<div style="display:flex;align-items:center;justify-content:space-between;padding:8px 0;border-bottom:1px solid var(--border);">'
            + '<span style="font-size:0.8rem;font-weight:500;">' + (idx + 1) + '. ' + adminEscapeHtml(item.product) + '</span>'
            + '<span class="badge badge-green">' + adminEscapeHtml(item.cnt) + ' orders</span></div>';
        }).join('');
      }
    }
  });
}

/* ── ORDERS ── */
function renderOrders() {
  var searchEl = document.getElementById('orderSearch');
  var q = searchEl ? searchEl.value.trim() : '';

  adminApi('get_orders', null, 'GET', q ? { search: q } : null)
    .then(function (resp) {
      var tb = document.getElementById('ordersTbody');
      if (!tb) return;
      _cachedOrders = (resp && resp.ok && Array.isArray(resp.data)) ? resp.data : [];
      if (!_cachedOrders.length) {
        tb.innerHTML = '<tr><td colspan="8"><div class="empty-state"><div class="es-ico">📦</div><p>No orders found</p></div></td></tr>';
        return;
      }
      tb.innerHTML = _cachedOrders.map(function (o, i) {
        return '<tr><td>' + (i + 1) + '</td>'
          + '<td><strong>' + adminEscapeHtml(o.name || o.customer_name) + '</strong></td>'
          + '<td>' + adminEscapeHtml(o.phone) + '</td>'
          + '<td>' + adminEscapeHtml(o.product) + '</td>'
          + '<td>' + adminEscapeHtml(o.quantity) + '</td>'
          + '<td style="font-size:0.75rem;max-width:180px;">' + adminEscapeHtml(o.address || '-') + '</td>'
          + '<td style="font-size:0.7rem;color:var(--muted);">' + adminEscapeHtml(o.created_at) + '</td>'
          + '<td><button class="btn btn-danger btn-sm" onclick="deleteOrder(' + (parseInt(o.id, 10) || 0) + ')">🗑</button></td></tr>';
      }).join('');
    });
}

function deleteOrder(id) {
  if (!id || !confirm('Delete this order?')) return;
  adminApi('delete_order', { id: id }, 'POST').then(function (res) {
    if (res.ok) { renderOrders(); renderDashboard(); toast('Order deleted'); }
    else toast('⚠️ ' + (res.error || 'Delete failed'));
  });
}

function clearAllOrders() {
  if (!confirm('Delete ALL orders permanently?')) return;
  adminApi('clear_orders', {}, 'POST').then(function (res) {
    if (res.ok) { renderOrders(); renderDashboard(); toast('✅ Orders cleared'); }
    else toast('⚠️ ' + (res.error || 'Failed'));
  });
}

/* ── CUSTOMERS ── */
function renderCustomers() {
  adminApi('get_orders', null, 'GET').then(function (res) {
    var tb = document.getElementById('customersTbody');
    var countEl = document.getElementById('custCount');
    if (!tb) return;
    var orders = (res.ok && Array.isArray(res.data)) ? res.data : [];
    var map = {};
    orders.forEach(function (o) {
      var phone = String(o.phone || '').trim();
      if (!phone) return;
      if (!map[phone]) {
        map[phone] = { name: o.name || o.customer_name || '', phone: phone, address: o.address || '', count: 0, products: [], last: o.created_at || '' };
      }
      map[phone].count++;
      if (o.product && map[phone].products.indexOf(o.product) === -1) map[phone].products.push(o.product);
    });
    var list = Object.keys(map).map(function (k) { return map[k]; });
    if (countEl) countEl.textContent = list.length + ' Customers';
    if (!list.length) {
      tb.innerHTML = '<tr><td colspan="7"><div class="empty-state"><div class="es-ico">👥</div><p>No customers yet</p></div></td></tr>';
      return;
    }
    tb.innerHTML = list.map(function (c, i) {
      return '<tr><td>' + (i + 1) + '</td><td><strong>' + adminEscapeHtml(c.name) + '</strong></td>'
        + '<td>' + adminEscapeHtml(c.phone) + '</td>'
        + '<td>' + adminEscapeHtml(c.address || '-') + '</td>'
        + '<td><span class="badge badge-green">' + c.count + '</span></td>'
        + '<td style="font-size:0.75rem;">' + adminEscapeHtml(c.products.join(', ')) + '</td>'
        + '<td style="font-size:0.7rem;color:var(--muted);">' + adminEscapeHtml(c.last) + '</td></tr>';
    }).join('');
  });
}

/* ── PRODUCTS ── */
function fillReviewProductDropdown(prods) {
  var sel = document.getElementById('rv-product');
  if (!sel) return;
  sel.innerHTML = '<option value="">-- Select Product --</option>'
    + (prods || []).map(function (p) {
      var name = adminEscapeHtml(p.name);
      return '<option value="' + name + '">' + name + '</option>';
    }).join('');
}

function renderProducts() {
  var grid = document.getElementById('productsGrid');
  if (!grid) return;
  grid.innerHTML = '<div style="grid-column:1/-1;text-align:center;padding:24px;color:var(--muted);">Loading products...</div>';

  adminApi('get_products', null, 'GET').then(function (res) {
    if (!res.ok || !Array.isArray(res.data)) {
      grid.innerHTML = '<div class="empty-state"><div class="es-ico">⚠️</div><p>Could not load products.</p></div>';
      return;
    }
    _cachedProducts = res.data;
    fillReviewProductDropdown(_cachedProducts);
    if (!_cachedProducts.length) {
      grid.innerHTML = '<div class="empty-state"><div class="es-ico">🧴</div><p>No products yet. Add your first product!</p></div>';
      return;
    }
    grid.innerHTML = _cachedProducts.map(function (p) {
      var imgUrl = adminSafeAssetUrl(p.main_img || p.mainImg || '');
      var idAttr = adminEscapeHtml(p.id);
      return '<div class="prod-card">'
        + '<div class="prod-card-img">'
        + (imgUrl ? '<img src="' + adminEscapeHtml(imgUrl) + '" alt="' + adminEscapeHtml(p.name) + '">' : adminEscapeHtml(p.icon || '🌿'))
        + '</div>'
        + '<div class="prod-card-body">'
        + '<div class="prod-card-cat">' + adminEscapeHtml(p.cat) + '</div>'
        + '<div class="prod-card-name">' + adminEscapeHtml(p.name) + '</div>'
        + '<div class="prod-card-price">Rs.' + adminEscapeHtml(p.price) + ' <span class="badge ' + (p.status === 'active' ? 'badge-green' : 'badge-orange') + '" style="margin-left:6px;">' + adminEscapeHtml(p.status) + '</span></div>'
        + '<div class="prod-card-actions">'
        + '<button class="btn btn-ghost btn-sm" data-action="edit-product" data-id="' + idAttr + '">✏️ Edit</button>'
        + '<button class="btn btn-danger btn-sm" data-action="delete-product" data-id="' + idAttr + '">🗑 Delete</button>'
        + '</div></div></div>';
    }).join('');
    bindProductGridActions(grid);
  });
}

function bindProductGridActions(grid) {
  if (grid.dataset.actionsBound) return;
  grid.dataset.actionsBound = '1';
  grid.addEventListener('click', function (ev) {
    var btn = ev.target && ev.target.closest ? ev.target.closest('button[data-action]') : null;
    if (!btn) return;
    var pid = btn.getAttribute('data-id') || '';
    if (btn.getAttribute('data-action') === 'edit-product') editProduct(pid);
    if (btn.getAttribute('data-action') === 'delete-product') deleteProduct(pid);
  });
}

function openProductModal(id) {
  editingProd = id || null;
  var p = id ? _cachedProducts.find(function (x) { return String(x.id) === String(id); }) : null;
  document.getElementById('prodModalTitle').textContent = p ? 'Edit Product' : 'Add New Product';
  document.getElementById('pm-name').value = p ? (p.name || '') : '';
  document.getElementById('pm-cat').value = p ? (p.cat || 'Hair Care') : 'Hair Care';
  document.getElementById('pm-price').value = p ? (p.price || '') : '';
  var mrpInp = document.getElementById('pm-mrp');
  if (mrpInp) mrpInp.value = p ? (p.mrp || '') : '';
  document.getElementById('pm-icon').value = p ? (p.icon || '🌿') : '🌿';
  document.getElementById('pm-mainimg').value = p ? (p.main_img || p.mainImg || '') : '';
  document.getElementById('pm-desc').value = p ? (p.description || p.desc || '') : '';
  document.getElementById('pm-about').value = p ? (p.about || '') : '';
  document.getElementById('pm-how').value = p ? (p.how_to_use || p.how || '') : '';
  document.getElementById('pm-ings').value = p ? (p.ingredients || p.ings || '') : '';
  document.getElementById('pm-benefits').value = p ? (p.benefits || '') : '';
  document.getElementById('pm-status').value = p ? (p.status || 'active') : 'active';

  var banners = (p && Array.isArray(p.banners)) ? p.banners : [];
  window._editingProdHadBanners = banners.some(function (b) {
    return b && ((b.img && String(b.img).trim() !== '') || (b.txt && String(b.txt).trim() !== ''));
  });
  [1, 2, 3, 4].forEach(function (i) {
    var bImg = banners[i - 1] ? (banners[i - 1].img || '') : '';
    var bTxt = banners[i - 1] ? (banners[i - 1].txt || '') : '';
    document.getElementById('b' + i + '-img').value = bImg;
    document.getElementById('b' + i + '-txt').value = bTxt;
    var bp = document.getElementById('b' + i + '-preview');
    var bt = document.getElementById('b' + i + '-img-tag');
    if (bImg && adminSafeAssetUrl(bImg)) {
      bt.src = adminSafeAssetUrl(bImg);
      bp.style.display = 'block';
    } else {
      bp.style.display = 'none';
    }
  });

  var mainImg = p ? adminSafeAssetUrl(p.main_img || p.mainImg || '') : '';
  var prev = document.getElementById('pm-img-preview');
  var tag = document.getElementById('pm-img-tag');
  if (mainImg) {
    tag.src = mainImg;
    prev.style.display = 'block';
  } else {
    prev.style.display = 'none';
  }
  openModal('productModal');
}

function editProduct(id) { openProductModal(id); }

function saveProduct() {
  var name = document.getElementById('pm-name').value.trim();
  if (!name) { alert('Product name required'); return; }
  var priceVal = parseFloat(document.getElementById('pm-price').value) || 0;
  var mrpInp = document.getElementById('pm-mrp');
  var existingProd = editingProd ? _cachedProducts.find(function (x) { return String(x.id) === String(editingProd); }) : null;
  var mrpVal = (mrpInp && mrpInp.value !== '') ? (parseFloat(mrpInp.value) || priceVal) : (existingProd ? (parseFloat(existingProd.mrp) || priceVal) : priceVal);
  var submittedBanners = [1, 2, 3, 4].map(function (i) {
    return {
      img: document.getElementById('b' + i + '-img').value.trim(),
      txt: document.getElementById('b' + i + '-txt').value
    };
  });
  var nowHasBanners = submittedBanners.some(function (b) {
    return (b.img && b.img !== '') || (b.txt && b.txt.trim() !== '');
  });
  var allowClearBanners = false;
  if (editingProd && window._editingProdHadBanners && !nowHasBanners) {
    if (!confirm('This will remove all existing banners for this product. Continue?')) return;
    allowClearBanners = true;
  }
  var prod = {
    id: editingProd || ('p' + Date.now()),
    name: name,
    cat: document.getElementById('pm-cat').value,
    price: priceVal,
    mrp: mrpVal,
    icon: document.getElementById('pm-icon').value || '🌿',
    mainImg: document.getElementById('pm-mainimg').value.trim(),
    desc: document.getElementById('pm-desc').value,
    about: document.getElementById('pm-about').value,
    how: document.getElementById('pm-how').value,
    ings: document.getElementById('pm-ings').value,
    benefits: document.getElementById('pm-benefits').value,
    status: document.getElementById('pm-status').value,
    banners: submittedBanners,
    allow_clear_banners: allowClearBanners
  };

  adminApi('save_product', prod, 'POST').then(function (res) {
    if (res.ok) {
      closeModal('productModal');
      renderProducts();
      renderDashboard();
      toast('✅ Product saved to server!');
    } else {
      toast('⚠️ ' + (res.error || 'Failed to save product'));
    }
  });
}

function deleteProduct(id) {
  if (!id || !confirm('Delete this product permanently?')) return;
  adminApi('delete_product', { id: id }, 'POST').then(function (res) {
    if (res.ok) {
      renderProducts();
      renderDashboard();
      toast('🗑 Product deleted');
    } else {
      toast('⚠️ ' + (res.error || 'Delete failed'));
    }
  });
}

/* ── REVIEWS ── */
function renderReviews() {
  var tb = document.getElementById('reviewsTbody');
  if (!tb) return;
  adminApi('get_reviews', null, 'GET').then(function (res) {
    _cachedReviews = (res.ok && Array.isArray(res.data)) ? res.data : [];
    if (!_cachedReviews.length) {
      tb.innerHTML = '<tr><td colspan="6"><div class="empty-state"><div class="es-ico">⭐</div><p>No reviews yet. Add one!</p></div></td></tr>';
      return;
    }
    tb.innerHTML = _cachedReviews.map(function (r) {
      var id = parseInt(r.id, 10) || 0;
      var stars = Math.max(1, Math.min(5, parseInt(r.stars || r.rating || 5, 10)));
      return '<tr><td><strong>' + adminEscapeHtml(r.name || r.customer_name) + '</strong></td>'
        + '<td style="font-size:0.75rem;">' + adminEscapeHtml(r.product_id || '-') + '</td>'
        + '<td style="color:#F9A825;">' + '★'.repeat(stars) + '</td>'
        + '<td style="font-size:0.78rem;max-width:220px;">' + adminEscapeHtml(r.text || r.review) + '</td>'
        + '<td><span class="badge ' + (r.status === 'approved' ? 'badge-green' : 'badge-orange') + '">' + adminEscapeHtml(r.status) + '</span></td>'
        + '<td><button class="btn btn-ghost btn-sm" onclick="editReview(' + id + ')">✏️</button> '
        + '<button class="btn btn-danger btn-sm" onclick="deleteReview(' + id + ')">🗑</button></td></tr>';
    }).join('');
  });
}

function openReviewModal() {
  editingReviewId = null;
  ['name', 'loc', 'text'].forEach(function (f) {
    var el = document.getElementById('rv-' + f);
    if (el) el.value = '';
  });
  document.getElementById('rv-stars').value = '5';
  document.getElementById('rv-status').value = 'approved';
  openModal('reviewModal');
}

function editReview(id) {
  var r = _cachedReviews.find(function (x) { return Number(x.id) === Number(id); });
  if (!r) return;
  editingReviewId = Number(r.id);
  document.getElementById('rv-name').value = r.name || '';
  document.getElementById('rv-loc').value = '';
  document.getElementById('rv-stars').value = String(r.stars || r.rating || 5);
  document.getElementById('rv-text').value = r.text || r.review || '';
  document.getElementById('rv-status').value = r.status || 'approved';
  openModal('reviewModal');
}

function saveReview() {
  var name = document.getElementById('rv-name').value.trim();
  if (!name) { alert('Name required'); return; }
  var payload = {
    id: editingReviewId || 0,
    name: name,
    stars: parseInt(document.getElementById('rv-stars').value, 10) || 5,
    text: document.getElementById('rv-text').value,
    status: document.getElementById('rv-status').value
  };
  adminApi('save_review', payload, 'POST').then(function (res) {
    if (res.ok) {
      closeModal('reviewModal');
      renderReviews();
      toast('✅ Review saved!');
    } else {
      toast('⚠️ ' + (res.error || 'Failed to save review'));
    }
  });
}

function deleteReview(id) {
  if (!id || !confirm('Delete this review?')) return;
  adminApi('delete_review', { id: id }, 'POST').then(function (res) {
    if (res.ok) { renderReviews(); toast('🗑 Review deleted'); }
    else toast('⚠️ ' + (res.error || 'Delete failed'));
  });
}

/* ── TESTIMONIALS ── */
function renderTestimonials() {
  var list = document.getElementById('testiList');
  if (!list) return;
  adminApi('get_testimonials', null, 'GET').then(function (res) {
    _cachedTestis = (res.ok && Array.isArray(res.data)) ? res.data : [];
    if (!_cachedTestis.length) {
      list.innerHTML = '<div class="empty-state"><div class="es-ico">🎬</div><p>No video testimonials yet.</p></div>';
      return;
    }
    list.innerHTML = _cachedTestis.map(function (t) {
      var id = parseInt(t.id, 10) || 0;
      var ytId = adminExtractYtId(t.video_url || '');
      return '<div class="panel-card" style="margin-bottom:0.8rem;">'
        + '<div class="panel-body" style="display:flex;gap:1rem;align-items:center;">'
        + '<div style="width:120px;height:68px;background:var(--g800);border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0;font-size:1.5rem;overflow:hidden;color:white;">'
        + (ytId ? '<img src="https://img.youtube.com/vi/' + ytId + '/mqdefault.jpg" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:8px;">' : '🎬')
        + '</div>'
        + '<div style="flex:1;">'
        + '<div style="font-size:0.85rem;font-weight:600;">' + adminEscapeHtml(t.name) + ' <span style="font-size:0.7rem;color:var(--muted);">' + adminEscapeHtml(t.city || '') + '</span></div>'
        + '<div style="font-size:0.75rem;color:var(--muted);margin:3px 0;">' + adminEscapeHtml(t.text || '') + '</div>'
        + (ytId ? '<div style="font-size:0.7rem;color:#1976D2;">https://youtu.be/' + adminEscapeHtml(ytId) + '</div>' : '')
        + '<span class="badge ' + (t.status === 'active' || t.status === 'approved' ? 'badge-green' : 'badge-orange') + '" style="margin-top:4px;">' + adminEscapeHtml(t.status) + '</span>'
        + '</div>'
        + '<div style="display:flex;gap:6px;flex-shrink:0;">'
        + '<button class="btn btn-ghost btn-sm" onclick="editTesti(' + id + ')">✏️</button>'
        + '<button class="btn btn-danger btn-sm" onclick="deleteTesti(' + id + ')">🗑</button>'
        + '</div></div></div>';
    }).join('');
  });
}

function openTestiModal() {
  editingTestiId = null;
  ['name', 'loc', 'ytid', 'text'].forEach(function (f) {
    var el = document.getElementById('ti-' + f);
    if (el) el.value = '';
  });
  document.getElementById('ti-stars').value = '5';
  document.getElementById('ti-status').value = 'active';
  openModal('testiModal');
}

function editTesti(id) {
  var t = _cachedTestis.find(function (x) { return Number(x.id) === Number(id); });
  if (!t) return;
  editingTestiId = Number(t.id);
  document.getElementById('ti-name').value = t.name || '';
  document.getElementById('ti-loc').value = t.city || '';
  document.getElementById('ti-ytid').value = t.video_url || '';
  document.getElementById('ti-text').value = t.text || '';
  document.getElementById('ti-stars').value = String(t.stars || 5);
  document.getElementById('ti-status').value = t.status || 'active';
  openModal('testiModal');
}

function saveTestimonial() {
  var name = document.getElementById('ti-name').value.trim();
  if (!name) { alert('Name required'); return; }
  var payload = {
    id: editingTestiId || 0,
    name: name,
    loc: document.getElementById('ti-loc').value.trim(),
    ytid: document.getElementById('ti-ytid').value.trim(),
    text: document.getElementById('ti-text').value.trim(),
    stars: parseInt(document.getElementById('ti-stars').value, 10) || 5,
    status: document.getElementById('ti-status').value
  };
  adminApi('save_testimonial', payload, 'POST').then(function (res) {
    if (res.ok) {
      closeModal('testiModal');
      renderTestimonials();
      toast('✅ Testimonial saved!');
    } else {
      toast('⚠️ ' + (res.error || 'Failed to save'));
    }
  });
}

function deleteTesti(id) {
  if (!id || !confirm('Delete this testimonial?')) return;
  adminApi('delete_testimonial', { id: id }, 'POST').then(function (res) {
    if (res.ok) { renderTestimonials(); toast('🗑 Deleted'); }
    else toast('⚠️ ' + (res.error || 'Delete failed'));
  });
}

/* ── ENQUIRIES ── */
function renderEnquiries() {
  var tb = document.getElementById('enquiriesTbody');
  if (!tb) return;
  adminApi('get_enquiries', null, 'GET').then(function (res) {
    var enqs = (res.ok && Array.isArray(res.data)) ? res.data : [];
    if (!enqs.length) {
      tb.innerHTML = '<tr><td colspan="7"><div class="empty-state"><div class="es-ico">📞</div><p>No enquiries yet</p></div></td></tr>';
      return;
    }
    tb.innerHTML = enqs.map(function (e, i) {
      var phoneDigits = String(e.phone || '').replace(/\D/g, '');
      return '<tr><td>' + (i + 1) + '</td>'
        + '<td>' + adminEscapeHtml(e.name) + '</td>'
        + '<td><a href="https://wa.me/' + adminEscapeHtml(phoneDigits) + '" target="_blank" rel="noopener" style="color:var(--g700);">' + adminEscapeHtml(e.phone) + '</a></td>'
        + '<td><span class="badge badge-blue">' + adminEscapeHtml(e.type) + '</span></td>'
        + '<td style="font-size:0.78rem;max-width:200px;">' + adminEscapeHtml(e.message || e.msg || '-') + '</td>'
        + '<td style="font-size:0.72rem;color:var(--muted);">' + adminEscapeHtml(e.created_at || '') + '</td>'
        + '<td><span class="badge badge-orange">' + adminEscapeHtml(e.status || 'new') + '</span></td></tr>';
    }).join('');
  });
}

function clearEnquiries() {
  if (!confirm('Clear ALL enquiries permanently?')) return;
  adminApi('clear_enquiries', {}, 'POST').then(function (res) {
    if (res.ok) { renderEnquiries(); renderDashboard(); toast('✅ Enquiries cleared'); }
    else toast('⚠️ ' + (res.error || 'Failed'));
  });
}
