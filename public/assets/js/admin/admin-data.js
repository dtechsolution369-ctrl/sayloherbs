/* ============================================================
 * Saylo Herbs India — Admin Data Management (admin-data.js)
 * Authoritative MySQL-backed Dashboard, Orders, Customers,
 * Products, Reviews, Testimonials, Enquiries & Subscribers
 * ============================================================ */

var editingProd = null;
var editingReviewId = null;
var editingTestiId = null;
var _cachedProducts = [];
var _cachedReviews = [];
var _cachedTestis = [];
var _cachedOrders = [];
var _cachedCustomers = [];
var _cachedEnquiries = [];
var _cachedSubscribers = [];
var _reviewStatusFilter = 'all';

function moneyFmt(val) {
  var n = Number(val || 0);
  if (!isFinite(n)) n = 0;
  return 'Rs.' + n.toFixed(2).replace(/\.00$/, '');
}

function statusBadgeClass(st) {
  var s = String(st || '').toLowerCase();
  if (s === 'approved' || s === 'completed' || s === 'confirmed' || s === 'active' || s === 'subscribed' || s === 'resolved') return 'badge-green';
  if (s === 'rejected' || s === 'cancelled' || s === 'unsubscribed') return 'badge-red';
  if (s === 'contacted' || s === 'processing' || s === 'shipped') return 'badge-blue';
  return 'badge-orange';
}

/* ── DASHBOARD ── */
function renderDashboard() {
  adminApi('dashboard_stats', null, 'GET').then(function (res) {
    if (!res.ok || !res.data) return;
    var d = res.data;
    var setText = function (id, val) {
      var el = document.getElementById(id);
      if (el) el.textContent = String(val);
    };

    setText('ds-orders', d.orders || 0);
    setText('ds-orders-t', (d.pending_orders || 0) + ' pending · ' + (d.completed_orders || 0) + ' completed · ' + (d.cancelled_orders || 0) + ' cancelled');
    setText('ds-customers', d.customers || 0);
    setText('ds-products', d.products || 0);
    setText('ds-enquiries', d.enquiries || 0);
    setText('ds-enquiries-t', (d.new_enquiries || 0) + ' new · ' + (d.business_enquiries || 0) + ' biz · ' + (d.contact_enquiries || 0) + ' contact');
    setText('ds-reviews', d.reviews || 0);
    setText('ds-reviews-t', (d.pending_reviews || 0) + ' pending · avg ' + (d.avg_approved_rating ? Number(d.avg_approved_rating).toFixed(1) : '—'));
    setText('ds-subscribers', d.subscribers_enabled ? (d.newsletter_subscribers || 0) : 'Pending');
    setText('ds-subscribers-t', d.subscribers_enabled ? 'Active subscribers' : 'Awaiting Migration 005');
    setText('ds-order-value', moneyFmt(d.total_order_value || 0));
    setText('ds-confirmed-sales', moneyFmt(d.confirmed_sales || 0));
    setText('ds-paid-revenue', 'N/A (no payment records)');

    var ordBadge = document.getElementById('orderBadge');
    if (ordBadge) ordBadge.textContent = (d.pending_orders || 0) > 0 ? String(d.pending_orders) : '';
    var revBadge = document.getElementById('reviewBadge');
    if (revBadge) revBadge.textContent = (d.pending_reviews || 0) > 0 ? String(d.pending_reviews) : '';
    var enqBadge = document.getElementById('enqBadge');
    if (enqBadge) enqBadge.textContent = (d.new_enquiries || 0) > 0 ? String(d.new_enquiries) : '';

    var ro = document.getElementById('ds-recent-orders');
    if (ro) {
      var recent = d.recent || [];
      if (!recent.length) {
        ro.innerHTML = '<div class="empty-state"><div class="es-ico">📭</div><p>No orders yet</p></div>';
      } else {
        ro.innerHTML = '<table class="data-table"><thead><tr><th>Ref</th><th>Customer</th><th>Items</th><th>Total</th><th>Status</th></tr></thead><tbody>'
          + recent.map(function (o) {
            return '<tr><td><code>' + adminEscapeHtml(o.order_ref || ('SH-' + o.id)) + '</code></td>'
              + '<td><strong>' + adminEscapeHtml(o.customer_name || o.name) + '</strong></td>'
              + '<td>' + adminEscapeHtml(o.product) + ' (×' + adminEscapeHtml(o.quantity) + ')</td>'
              + '<td>' + adminEscapeHtml(moneyFmt(o.total)) + '</td>'
              + '<td><span class="badge ' + statusBadgeClass(o.status) + '">' + adminEscapeHtml(o.status || 'pending') + '</span></td></tr>';
          }).join('')
          + '</tbody></table>';
      }
    }

    var tp = document.getElementById('ds-top-products');
    if (tp) {
      var top = d.top || [];
      if (!top.length) {
        tp.innerHTML = '<div class="empty-state"><div class="es-ico">🧴</div><p>No order data yet</p></div>';
      } else {
        tp.innerHTML = top.map(function (item, idx) {
          return '<div style="display:flex;align-items:center;justify-content:space-between;padding:8px 0;border-bottom:1px solid var(--border);gap:8px;">'
            + '<span style="font-size:0.8rem;font-weight:500;">' + (idx + 1) + '. ' + adminEscapeHtml(item.product) + '</span>'
            + '<span class="badge badge-green">' + adminEscapeHtml(item.units || item.cnt) + ' units</span></div>';
        }).join('');
      }
    }

    var rr = document.getElementById('ds-recent-reviews');
    if (rr) {
      var revs = d.recent_reviews || [];
      if (!revs.length) {
        rr.innerHTML = '<div class="empty-state"><div class="es-ico">⭐</div><p>No reviews yet</p></div>';
      } else {
        rr.innerHTML = revs.map(function (r) {
          return '<div style="padding:8px 0;border-bottom:1px solid var(--border);font-size:0.78rem;">'
            + '<div style="display:flex;justify-content:space-between;gap:8px;"><strong>' + adminEscapeHtml(r.name) + ' (' + adminEscapeHtml(r.rating) + '★)</strong>'
            + '<span class="badge ' + statusBadgeClass(r.status) + '">' + adminEscapeHtml(r.status) + '</span></div>'
            + '<div style="color:var(--muted);margin-top:2px;">' + adminEscapeHtml(String(r.review || '').slice(0, 90)) + '</div></div>';
        }).join('');
      }
    }

    var re = document.getElementById('ds-recent-enquiries');
    if (re) {
      var enqs = d.recent_enquiries || [];
      if (!enqs.length) {
        re.innerHTML = '<div class="empty-state"><div class="es-ico">📞</div><p>No enquiries yet</p></div>';
      } else {
        re.innerHTML = enqs.map(function (e) {
          return '<div style="padding:8px 0;border-bottom:1px solid var(--border);font-size:0.78rem;display:flex;justify-content:space-between;gap:8px;">'
            + '<div><strong>' + adminEscapeHtml(e.name) + '</strong> <span class="badge badge-blue">' + adminEscapeHtml(e.type) + '</span></div>'
            + '<span class="badge ' + statusBadgeClass(e.status) + '">' + adminEscapeHtml(e.status) + '</span></div>';
        }).join('');
      }
    }

    var tr = document.getElementById('ds-order-trends');
    if (tr) {
      var trends = d.order_trends || [];
      if (!trends.length) {
        tr.innerHTML = '<div class="empty-state"><p style="font-size:0.78rem;color:var(--muted);">No orders in last 7 days</p></div>';
      } else {
        tr.innerHTML = trends.map(function (t) {
          return '<div style="display:flex;justify-content:space-between;padding:5px 0;border-bottom:1px solid var(--border);font-size:0.78rem;">'
            + '<span>' + adminEscapeHtml(t.day) + '</span>'
            + '<span><strong>' + adminEscapeHtml(t.cnt) + '</strong> orders · ' + adminEscapeHtml(moneyFmt(t.value)) + '</span></div>';
        }).join('');
      }
    }
  });
}

/* ── ORDERS ── */
function renderOrders() {
  var searchEl = document.getElementById('orderSearch');
  var statusEl = document.getElementById('orderStatusFilter');
  var params = {};
  if (searchEl && searchEl.value.trim()) params.search = searchEl.value.trim();
  if (statusEl && statusEl.value && statusEl.value !== 'all') params.status = statusEl.value;

  adminApi('get_orders', null, 'GET', Object.keys(params).length ? params : null)
    .then(function (resp) {
      var tb = document.getElementById('ordersTbody');
      if (!tb) return;
      _cachedOrders = (resp && resp.ok && Array.isArray(resp.data)) ? resp.data : [];
      if (!_cachedOrders.length) {
        tb.innerHTML = '<tr><td colspan="9"><div class="empty-state"><div class="es-ico">📦</div><p>No orders found</p></div></td></tr>';
        return;
      }
      var statuses = ['pending', 'confirmed', 'processing', 'shipped', 'completed', 'cancelled'];
      tb.innerHTML = _cachedOrders.map(function (o) {
        var oid = parseInt(o.id, 10) || 0;
        var st = String(o.status || 'pending').toLowerCase();
        var opts = statuses.map(function (s) {
          return '<option value="' + s + '"' + (s === st ? ' selected' : '') + '>' + s + '</option>';
        }).join('');
        return '<tr>'
          + '<td><code>' + adminEscapeHtml(o.order_ref || ('SH-' + oid)) + '</code></td>'
          + '<td><strong>' + adminEscapeHtml(o.name || o.customer_name) + '</strong></td>'
          + '<td>' + adminEscapeHtml(o.phone) + '</td>'
          + '<td style="max-width:180px;">' + adminEscapeHtml(o.product) + '</td>'
          + '<td>' + adminEscapeHtml(o.quantity) + '</td>'
          + '<td><strong>' + adminEscapeHtml(moneyFmt(o.total)) + '</strong></td>'
          + '<td><select class="form-select" style="padding:3px 6px;font-size:0.72rem;min-width:105px;" onchange="updateOrderStatus(' + oid + ', this.value)">' + opts + '</select></td>'
          + '<td style="font-size:0.7rem;color:var(--muted);">' + adminEscapeHtml(o.created_at) + '</td>'
          + '<td style="white-space:nowrap;">'
          + '<button class="btn btn-ghost btn-sm" onclick="viewOrderDetails(' + oid + ')" title="Details">👁</button> '
          + '<button class="btn btn-danger btn-sm" onclick="deleteOrder(' + oid + ')" title="Delete">🗑</button>'
          + '</td></tr>';
      }).join('');
    });
}

function updateOrderStatus(id, status) {
  if (!id || !status) return;
  adminApi('update_order_status', { id: id, status: status }, 'POST').then(function (res) {
    if (res.ok) {
      toast('✅ Order status updated to ' + status);
      renderDashboard();
      renderCustomers();
    } else {
      toast('⚠️ ' + (res.error || 'Status update failed'));
      renderOrders();
    }
  });
}

function viewOrderDetails(id) {
  var o = _cachedOrders.find(function (x) { return Number(x.id) === Number(id); });
  if (!o) return;
  var body = document.getElementById('detailModalBody');
  var ttl = document.getElementById('detailModalTitle');
  if (!body || !ttl) return;
  ttl.textContent = 'Order ' + (o.order_ref || ('SH-' + o.id));
  var itemsHtml = (Array.isArray(o.items) && o.items.length)
    ? o.items.map(function (l) {
      return '<li>' + adminEscapeHtml(l.name) + ' &times; ' + adminEscapeHtml(l.qty) + ' — ' + adminEscapeHtml(moneyFmt(l.line_total)) + '</li>';
    }).join('')
    : '<li>' + adminEscapeHtml(o.product) + ' &times; ' + adminEscapeHtml(o.quantity) + '</li>';
  body.innerHTML = '<div style="font-size:0.84rem;line-height:1.6;">'
    + '<p><strong>Customer:</strong> ' + adminEscapeHtml(o.name) + '</p>'
    + '<p><strong>Phone:</strong> ' + adminEscapeHtml(o.phone) + (o.email ? ' | <strong>Email:</strong> ' + adminEscapeHtml(o.email) : '') + '</p>'
    + '<p><strong>Address:</strong> ' + adminEscapeHtml(o.address || '-') + '</p>'
    + (o.notes ? '<p><strong>Notes:</strong> ' + adminEscapeHtml(o.notes) + '</p>' : '')
    + '<p><strong>Status:</strong> <span class="badge ' + statusBadgeClass(o.status) + '">' + adminEscapeHtml(o.status) + '</span></p>'
    + '<p><strong>Total:</strong> ' + adminEscapeHtml(moneyFmt(o.total)) + ' <em>(No online payment collected)</em></p>'
    + '<p><strong>Items:</strong></p><ul style="padding-left:18px;margin:4px 0;">' + itemsHtml + '</ul>'
    + '<p style="font-size:0.75rem;color:var(--muted);">Placed: ' + adminEscapeHtml(o.created_at) + '</p></div>';
  openModal('detailModal');
}

function deleteOrder(id) {
  if (!id || !confirm('Delete this order?')) return;
  adminApi('delete_order', { id: id }, 'POST').then(function (res) {
    if (res.ok) { renderOrders(); renderCustomers(); renderDashboard(); toast('Order deleted'); }
    else toast('⚠️ ' + (res.error || 'Delete failed'));
  });
}

function clearAllOrders() {
  if (!confirm('Delete ALL orders permanently?')) return;
  adminApi('clear_orders', {}, 'POST').then(function (res) {
    if (res.ok) { renderOrders(); renderCustomers(); renderDashboard(); toast('✅ Orders cleared'); }
    else toast('⚠️ ' + (res.error || 'Failed'));
  });
}

/* ── CUSTOMERS ── */
function renderCustomers() {
  var searchEl = document.getElementById('custSearch');
  var q = searchEl ? searchEl.value.trim() : '';
  adminApi('get_customers', null, 'GET', q ? { search: q } : null).then(function (res) {
    var tb = document.getElementById('customersTbody');
    var countEl = document.getElementById('custCount');
    if (!tb) return;
    _cachedCustomers = (res.ok && Array.isArray(res.data)) ? res.data : [];
    if (countEl) countEl.textContent = _cachedCustomers.length + (_cachedCustomers.length === 1 ? ' Customer' : ' Customers');
    if (!_cachedCustomers.length) {
      tb.innerHTML = '<tr><td colspan="8"><div class="empty-state"><div class="es-ico">👥</div><p>No customers yet</p></div></td></tr>';
      return;
    }
    tb.innerHTML = _cachedCustomers.map(function (c, i) {
      return '<tr>'
        + '<td>' + (i + 1) + '</td>'
        + '<td><strong>' + adminEscapeHtml(c.name) + '</strong>' + (c.email ? '<div style="font-size:0.7rem;color:var(--muted);">' + adminEscapeHtml(c.email) + '</div>' : '') + '</td>'
        + '<td>' + adminEscapeHtml(c.phone) + '</td>'
        + '<td style="font-size:0.75rem;max-width:170px;">' + adminEscapeHtml(c.address || '-') + '</td>'
        + '<td><span class="badge badge-green">' + adminEscapeHtml(c.order_count) + '</span></td>'
        + '<td><strong>' + adminEscapeHtml(moneyFmt(c.confirmed_purchase_value)) + '</strong><div style="font-size:0.68rem;color:var(--muted);">All: ' + adminEscapeHtml(moneyFmt(c.total_order_value)) + '</div></td>'
        + '<td style="font-size:0.7rem;color:var(--muted);">' + adminEscapeHtml(c.last_order_at) + '</td>'
        + '<td><button class="btn btn-ghost btn-sm" onclick="viewCustomerDetails(' + i + ')">History</button></td></tr>';
    }).join('');
  });
}

function viewCustomerDetails(idx) {
  var c = _cachedCustomers[idx];
  if (!c) return;
  var body = document.getElementById('detailModalBody');
  var ttl = document.getElementById('detailModalTitle');
  if (!body || !ttl) return;
  ttl.textContent = 'Customer: ' + c.name;
  var hist = (c.orders || []).map(function (o) {
    return '<tr><td><code>' + adminEscapeHtml(o.order_ref) + '</code></td><td>' + adminEscapeHtml(o.product) + ' (×' + adminEscapeHtml(o.quantity) + ')</td><td>' + adminEscapeHtml(moneyFmt(o.total)) + '</td><td><span class="badge ' + statusBadgeClass(o.status) + '">' + adminEscapeHtml(o.status) + '</span></td><td>' + adminEscapeHtml(o.created_at) + '</td></tr>';
  }).join('');
  body.innerHTML = '<div style="font-size:0.84rem;line-height:1.55;">'
    + '<p><strong>Phone:</strong> ' + adminEscapeHtml(c.phone) + (c.email ? ' | <strong>Email:</strong> ' + adminEscapeHtml(c.email) : '') + '</p>'
    + '<p><strong>Latest Address:</strong> ' + adminEscapeHtml(c.address || '-') + '</p>'
    + '<p><strong>First Order:</strong> ' + adminEscapeHtml(c.first_order_at) + ' | <strong>Latest Order:</strong> ' + adminEscapeHtml(c.last_order_at) + '</p>'
    + '<p><strong>Confirmed Purchase Value:</strong> ' + adminEscapeHtml(moneyFmt(c.confirmed_purchase_value)) + ' (' + adminEscapeHtml(c.confirmed_count) + ' confirmed orders)</p>'
    + '<div style="overflow-x:auto;margin-top:10px;"><table class="data-table"><thead><tr><th>Ref</th><th>Items</th><th>Total</th><th>Status</th><th>Date</th></tr></thead><tbody>' + hist + '</tbody></table></div></div>';
  openModal('detailModal');
}

/* ── PRODUCTS ── */
function fillReviewProductDropdown(prods) {
  var sel = document.getElementById('rv-product');
  if (!sel) return;
  var prevVal = sel.value;
  sel.innerHTML = '<option value="">-- General Review (no product) --</option>'
    + (prods || []).map(function (p) {
      var pid = adminEscapeHtml(p.id || '');
      var name = adminEscapeHtml(p.name);
      return '<option value="' + pid + '">' + name + '</option>';
    }).join('');
  if (prevVal) sel.value = prevVal;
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
function setReviewFilter(status, btn) {
  _reviewStatusFilter = status || 'all';
  document.querySelectorAll('.rv-filter-btn').forEach(function (el) {
    el.classList.toggle('btn-primary', el === btn);
    el.classList.toggle('btn-ghost', el !== btn);
  });
  renderReviews();
}

function renderReviews() {
  var tb = document.getElementById('reviewsTbody');
  if (!tb) return;
  var searchEl = document.getElementById('reviewSearch');
  var params = {};
  if (_reviewStatusFilter && _reviewStatusFilter !== 'all') params.status = _reviewStatusFilter;
  if (searchEl && searchEl.value.trim()) params.search = searchEl.value.trim();

  adminApi('get_reviews', null, 'GET', Object.keys(params).length ? params : null).then(function (res) {
    _cachedReviews = (res.ok && Array.isArray(res.data)) ? res.data : [];
    var pendingCntEl = document.getElementById('reviewPendingInfo');
    if (pendingCntEl) {
      var pc = _cachedReviews.filter(function (r) { return r.status === 'pending'; }).length;
      pendingCntEl.textContent = _reviewStatusFilter === 'all' ? (pc + ' pending') : (_cachedReviews.length + ' shown');
    }
    if (!_cachedReviews.length) {
      tb.innerHTML = '<tr><td colspan="7"><div class="empty-state"><div class="es-ico">⭐</div><p>No reviews found.</p></div></td></tr>';
      return;
    }
    tb.innerHTML = _cachedReviews.map(function (r) {
      var id = parseInt(r.id, 10) || 0;
      var stars = Math.max(1, Math.min(5, parseInt(r.stars || r.rating || 5, 10)));
      var prodLabel = r.product_name || r.product_id || 'General';
      return '<tr>'
        + '<td><strong>' + adminEscapeHtml(r.name || r.customer_name) + '</strong>' + (r.city ? '<div style="font-size:0.7rem;color:var(--muted);">' + adminEscapeHtml(r.city) + '</div>' : '') + '</td>'
        + '<td style="font-size:0.75rem;">' + adminEscapeHtml(prodLabel) + '</td>'
        + '<td style="color:#F9A825;white-space:nowrap;">' + '★'.repeat(stars) + '</td>'
        + '<td style="font-size:0.78rem;max-width:230px;">' + adminEscapeHtml(r.text || r.review) + '</td>'
        + '<td style="font-size:0.7rem;color:var(--muted);white-space:nowrap;">' + adminEscapeHtml(String(r.created_at || '').split(' ')[0]) + '</td>'
        + '<td><span class="badge ' + statusBadgeClass(r.status) + '">' + adminEscapeHtml(r.status) + '</span></td>'
        + '<td style="white-space:nowrap;">'
        + (r.status !== 'approved' ? '<button class="btn btn-primary btn-sm" title="Approve" onclick="quickModerateReview(' + id + ',\'approved\')">✓</button> ' : '')
        + (r.status !== 'rejected' ? '<button class="btn btn-ghost btn-sm" title="Reject" onclick="quickModerateReview(' + id + ',\'rejected\')">✕</button> ' : '')
        + '<button class="btn btn-ghost btn-sm" title="Edit" onclick="editReview(' + id + ')">✏️</button> '
        + '<button class="btn btn-danger btn-sm" title="Delete" onclick="deleteReview(' + id + ')">🗑</button></td></tr>';
    }).join('');
  });
}

function quickModerateReview(id, newStatus) {
  var r = _cachedReviews.find(function (x) { return Number(x.id) === Number(id); });
  if (!r) return;
  adminApi('save_review', {
    id: id,
    name: r.name || r.customer_name,
    city: r.city || '',
    product_id: r.product_id || null,
    stars: r.stars || r.rating || 5,
    text: r.text || r.review || '',
    status: newStatus
  }, 'POST').then(function (res) {
    if (res.ok) {
      renderReviews();
      renderDashboard();
      toast('✅ Review marked ' + newStatus);
    } else {
      toast('⚠️ ' + (res.error || 'Failed to update review'));
    }
  });
}

function openReviewModal() {
  editingReviewId = null;
  ['name', 'loc', 'text'].forEach(function (f) {
    var el = document.getElementById('rv-' + f);
    if (el) el.value = '';
  });
  var prodSel = document.getElementById('rv-product');
  if (prodSel) prodSel.value = '';
  document.getElementById('rv-stars').value = '5';
  document.getElementById('rv-status').value = 'approved';
  openModal('reviewModal');
}

function editReview(id) {
  var r = _cachedReviews.find(function (x) { return Number(x.id) === Number(id); });
  if (!r) return;
  editingReviewId = Number(r.id);
  document.getElementById('rv-name').value = r.name || '';
  document.getElementById('rv-loc').value = r.city || '';
  var prodSel = document.getElementById('rv-product');
  if (prodSel) prodSel.value = r.product_id ? String(r.product_id) : '';
  document.getElementById('rv-stars').value = String(r.stars || r.rating || 5);
  document.getElementById('rv-text').value = r.text || r.review || '';
  document.getElementById('rv-status').value = r.status || 'approved';
  openModal('reviewModal');
}

function saveReview() {
  var name = document.getElementById('rv-name').value.trim();
  if (!name) { alert('Name required'); return; }
  var prodSel = document.getElementById('rv-product');
  var payload = {
    id: editingReviewId || 0,
    name: name,
    city: (document.getElementById('rv-loc') || {}).value ? document.getElementById('rv-loc').value.trim() : '',
    product_id: prodSel ? (prodSel.value || null) : null,
    stars: parseInt(document.getElementById('rv-stars').value, 10) || 5,
    text: document.getElementById('rv-text').value,
    status: document.getElementById('rv-status').value
  };
  adminApi('save_review', payload, 'POST').then(function (res) {
    if (res.ok) {
      closeModal('reviewModal');
      renderReviews();
      renderDashboard();
      toast('✅ Review saved!');
    } else {
      toast('⚠️ ' + (res.error || 'Failed to save review'));
    }
  });
}

function deleteReview(id) {
  if (!id || !confirm('Delete this review?')) return;
  adminApi('delete_review', { id: id }, 'POST').then(function (res) {
    if (res.ok) { renderReviews(); renderDashboard(); toast('🗑 Review deleted'); }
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

/* ── ENQUIRIES & CONTACT ── */
function renderEnquiries() {
  var tb = document.getElementById('enquiriesTbody');
  if (!tb) return;
  var searchEl = document.getElementById('enqSearch');
  var typeEl = document.getElementById('enqTypeFilter');
  var statusEl = document.getElementById('enqStatusFilter');
  var params = {};
  if (searchEl && searchEl.value.trim()) params.search = searchEl.value.trim();
  if (typeEl && typeEl.value && typeEl.value !== 'all') params.type = typeEl.value;
  if (statusEl && statusEl.value && statusEl.value !== 'all') params.status = statusEl.value;

  adminApi('get_enquiries', null, 'GET', Object.keys(params).length ? params : null).then(function (res) {
    _cachedEnquiries = (res.ok && Array.isArray(res.data)) ? res.data : [];
    if (!_cachedEnquiries.length) {
      tb.innerHTML = '<tr><td colspan="8"><div class="empty-state"><div class="es-ico">📞</div><p>No enquiries found</p></div></td></tr>';
      return;
    }
    var statuses = ['new', 'contacted', 'resolved', 'closed'];
    tb.innerHTML = _cachedEnquiries.map(function (e) {
      var eid = parseInt(e.id, 10) || 0;
      var phoneDigits = String(e.phone || '').replace(/\D/g, '');
      var st = String(e.status || 'new').toLowerCase();
      var opts = statuses.map(function (s) {
        return '<option value="' + s + '"' + (s === st ? ' selected' : '') + '>' + s + '</option>';
      }).join('');
      return '<tr>'
        + '<td><code>' + adminEscapeHtml(e.enquiry_ref || ('ENQ-' + eid)) + '</code></td>'
        + '<td><strong>' + adminEscapeHtml(e.name) + '</strong>' + (e.city ? '<div style="font-size:0.7rem;color:var(--muted);">' + adminEscapeHtml(e.city) + '</div>' : '') + '</td>'
        + '<td>' + (phoneDigits ? '<a href="https://wa.me/' + adminEscapeHtml(phoneDigits) + '" target="_blank" rel="noopener" style="color:var(--g700);">' + adminEscapeHtml(e.phone) + '</a>' : adminEscapeHtml(e.email || '-')) + '</td>'
        + '<td><span class="badge badge-blue">' + adminEscapeHtml(e.type) + '</span></td>'
        + '<td style="font-size:0.78rem;max-width:200px;">' + adminEscapeHtml(e.message || e.msg || '-') + '</td>'
        + '<td style="font-size:0.7rem;color:var(--muted);white-space:nowrap;">' + adminEscapeHtml(e.created_at || '') + '</td>'
        + '<td><select class="form-select" style="padding:3px 6px;font-size:0.72rem;" onchange="updateEnquiryStatus(' + eid + ', this.value)">' + opts + '</select></td>'
        + '<td style="white-space:nowrap;"><button class="btn btn-ghost btn-sm" onclick="viewEnquiryDetails(' + eid + ')">👁</button> <button class="btn btn-danger btn-sm" onclick="deleteEnquiry(' + eid + ')">🗑</button></td></tr>';
    }).join('');
  });
}

function updateEnquiryStatus(id, status) {
  if (!id || !status) return;
  adminApi('update_enquiry_status', { id: id, status: status }, 'POST').then(function (res) {
    if (res.ok) { renderDashboard(); toast('✅ Enquiry status updated'); }
    else { toast('⚠️ ' + (res.error || 'Update failed')); renderEnquiries(); }
  });
}

function viewEnquiryDetails(id) {
  var e = _cachedEnquiries.find(function (x) { return Number(x.id) === Number(id); });
  if (!e) return;
  var body = document.getElementById('detailModalBody');
  var ttl = document.getElementById('detailModalTitle');
  if (!body || !ttl) return;
  ttl.textContent = (e.type || 'Enquiry') + ' — ' + (e.enquiry_ref || ('ENQ-' + e.id));
  body.innerHTML = '<div style="font-size:0.84rem;line-height:1.6;">'
    + '<p><strong>Name:</strong> ' + adminEscapeHtml(e.name) + '</p>'
    + (e.business_name ? '<p><strong>Business:</strong> ' + adminEscapeHtml(e.business_name) + '</p>' : '')
    + '<p><strong>Phone:</strong> ' + adminEscapeHtml(e.phone || '-') + (e.email ? ' | <strong>Email:</strong> ' + adminEscapeHtml(e.email) : '') + '</p>'
    + '<p><strong>City:</strong> ' + adminEscapeHtml(e.city || '-') + '</p>'
    + (e.subject ? '<p><strong>Subject:</strong> ' + adminEscapeHtml(e.subject) + '</p>' : '')
    + '<p><strong>Status:</strong> <span class="badge ' + statusBadgeClass(e.status) + '">' + adminEscapeHtml(e.status) + '</span></p>'
    + '<p><strong>Message:</strong><br>' + adminEscapeHtml(e.message || '-') + '</p>'
    + '<p style="font-size:0.75rem;color:var(--muted);">Submitted: ' + adminEscapeHtml(e.created_at) + '</p></div>';
  openModal('detailModal');
}

function deleteEnquiry(id) {
  if (!id || !confirm('Delete this enquiry?')) return;
  adminApi('delete_enquiry', { id: id }, 'POST').then(function (res) {
    if (res.ok) { renderEnquiries(); renderDashboard(); toast('🗑 Enquiry deleted'); }
    else toast('⚠️ ' + (res.error || 'Delete failed'));
  });
}

function clearEnquiries() {
  if (!confirm('Clear ALL enquiries permanently?')) return;
  adminApi('clear_enquiries', {}, 'POST').then(function (res) {
    if (res.ok) { renderEnquiries(); renderDashboard(); toast('✅ Enquiries cleared'); }
    else toast('⚠️ ' + (res.error || 'Failed'));
  });
}

/* ── NEWSLETTER SUBSCRIBERS ── */
function renderSubscribers() {
  var tb = document.getElementById('subscribersTbody');
  var notice = document.getElementById('subMigrationNotice');
  var cnt = document.getElementById('subCount');
  if (!tb) return;

  var searchEl = document.getElementById('subSearch');
  var statusEl = document.getElementById('subStatusFilter');
  var params = {};
  if (searchEl && searchEl.value.trim()) params.search = searchEl.value.trim();
  if (statusEl && statusEl.value && statusEl.value !== 'all') params.status = statusEl.value;

  adminApi('get_subscribers', null, 'GET', Object.keys(params).length ? params : null).then(function (res) {
    if (!res.ok || !res.data) {
      tb.innerHTML = '<tr><td colspan="5"><div class="empty-state"><p>Could not load subscribers.</p></div></td></tr>';
      return;
    }
    if (!res.data.schema_ready) {
      if (notice) notice.style.display = 'block';
      if (cnt) cnt.textContent = 'Pending Migration 005';
      tb.innerHTML = '<tr><td colspan="5"><div class="empty-state"><div class="es-ico">🗄</div><p>Table <code>saylo_subscribers</code> awaits approval (Migration 005).</p></div></td></tr>';
      return;
    }
    if (notice) notice.style.display = 'none';
    _cachedSubscribers = Array.isArray(res.data.subscribers) ? res.data.subscribers : [];
    if (cnt) cnt.textContent = (res.data.subscribed_count || 0) + ' Subscribed';
    if (!_cachedSubscribers.length) {
      tb.innerHTML = '<tr><td colspan="5"><div class="empty-state"><div class="es-ico">📧</div><p>No subscribers yet</p></div></td></tr>';
      return;
    }
    tb.innerHTML = _cachedSubscribers.map(function (s) {
      var sid = parseInt(s.id, 10) || 0;
      var nextStatus = s.status === 'subscribed' ? 'unsubscribed' : 'subscribed';
      return '<tr>'
        + '<td><strong>' + adminEscapeHtml(s.email) + '</strong></td>'
        + '<td>' + adminEscapeHtml(s.source || 'website') + '</td>'
        + '<td><span class="badge ' + statusBadgeClass(s.status) + '">' + adminEscapeHtml(s.status) + '</span></td>'
        + '<td style="font-size:0.72rem;color:var(--muted);">' + adminEscapeHtml(s.subscribed_at || s.created_at) + '</td>'
        + '<td style="white-space:nowrap;">'
        + '<button class="btn btn-ghost btn-sm" onclick="toggleSubscriberStatus(' + sid + ',\'' + nextStatus + '\')">' + (s.status === 'subscribed' ? 'Unsubscribe' : 'Resubscribe') + '</button> '
        + '<button class="btn btn-danger btn-sm" onclick="deleteSubscriber(' + sid + ')">🗑</button></td></tr>';
    }).join('');
  });
}

function toggleSubscriberStatus(id, status) {
  adminApi('update_subscriber_status', { id: id, status: status }, 'POST').then(function (res) {
    if (res.ok) { renderSubscribers(); renderDashboard(); toast('✅ Subscriber updated'); }
    else toast('⚠️ ' + (res.error || 'Failed'));
  });
}

function deleteSubscriber(id) {
  if (!id || !confirm('Delete this subscriber record?')) return;
  adminApi('delete_subscriber', { id: id }, 'POST').then(function (res) {
    if (res.ok) { renderSubscribers(); renderDashboard(); toast('🗑 Deleted'); }
    else toast('⚠️ ' + (res.error || 'Failed'));
  });
}
