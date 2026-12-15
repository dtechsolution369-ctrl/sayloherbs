#!/usr/bin/env node
/**
 * Targeted JS unit tests for Phase 8:
 *   - Shopping Cart (localStorage stores only {product_id, qty}, no PII/prices,
 *     duplicate merging, qty caps, unavailable item detection & checkout guard,
 *     clear & persistence across reloads)
 *   - Rule-based Product Guide (matches real active DB products only, opens side panel,
 *     honest non-medical disclaimer, safe fallback on unknown query)
 */

const fs = require('fs');
const path = require('path');
const vm = require('vm');

const root = path.resolve(__dirname, '..');
let pass = 0;
let fail = 0;
function ok(label, cond, detail) {
  if (cond) { pass++; console.log('[PASS] ' + label); }
  else { fail++; console.log('[FAIL] ' + label + (detail ? ' — ' + detail : '')); }
}

const lsMap = {};
const localStorage = {
  getItem: (k) => Object.prototype.hasOwnProperty.call(lsMap, k) ? lsMap[k] : null,
  setItem: (k, v) => { lsMap[k] = String(v); },
  removeItem: (k) => { delete lsMap[k]; },
};

const els = {};
function getEl(id) {
  if (!els[id]) {
    els[id] = {
      id,
      value: '',
      textContent: '',
      innerHTML: '',
      disabled: false,
      style: {},
      classList: { add() {}, remove() {}, toggle() {}, contains() { return false; } },
    };
  }
  return els[id];
}

const sandbox = {
  console,
  Date,
  setTimeout: () => {},
  localStorage,
  crypto: require('crypto').webcrypto,
  window: { WA: '919822966574', open() {}, addEventListener() {} },
  document: {
    body: { style: {}, appendChild: () => {} },
    createElement: getEl,
    getElementById: getEl,
    querySelectorAll: () => [],
    addEventListener: () => {},
  },
  PRODS: [],
  showSyncToast: () => {},
};
vm.createContext(sandbox);
vm.runInContext(fs.readFileSync(path.join(root, 'public/assets/js/api.js'), 'utf8'), sandbox);
vm.runInContext(fs.readFileSync(path.join(root, 'public/assets/js/image-opt.js'), 'utf8'), sandbox);
vm.runInContext(fs.readFileSync(path.join(root, 'public/assets/js/products.js'), 'utf8'), sandbox);
vm.runInContext(fs.readFileSync(path.join(root, 'public/assets/js/cart.js'), 'utf8'), sandbox);
vm.runInContext(fs.readFileSync(path.join(root, 'public/assets/js/ui.js'), 'utf8'), sandbox);

const realProds = JSON.parse(fs.readFileSync(path.join(root, 'storage/data/products_data.json'), 'utf8'));
sandbox.PRODS = sandbox.buildProdsFromAdmin(realProds);

// 1. Cart stores ONLY product_id + qty (no prices, no PII)
sandbox.addToCart('p002', 2);
sandbox.addToCart('p002', 1); // merges -> 3
sandbox.addToCart('p001', 2);
const stored = JSON.parse(lsMap.saylo_cart_v1 || '[]');
ok('Cart merges duplicate product_id and stores only {product_id, qty}',
  stored.length === 2
  && stored[0].product_id === 'p002' && stored[0].qty === 3
  && Object.keys(stored[0]).sort().join(',') === 'product_id,qty');

const info1 = sandbox.getCartDetails();
// p002=399*3=1197, p001=30*2=60 => 1257
ok('Cart calculates subtotal from live catalog prices (Rs.1257)',
  info1.totalQty === 5 && info1.subtotal === 1257 && !info1.hasUnavailable);

sandbox.updateCartQty('p001', -1);
ok('Cart decrements quantity cleanly', sandbox.getCartDetails().totalQty === 4);

sandbox.updateCartQty('p001', -1); // 0 -> removed
ok('Cart removes item when decremented to 0', sandbox.getCartDetails().lines.length === 1);

// 2. Unavailable/deleted product blocks checkout until removed
lsMap.saylo_cart_v1 = JSON.stringify([{ product_id: 'p002', qty: 1 }, { product_id: 'deleted_999', qty: 2 }]);
sandbox.refreshCartUI();
ok('Cart detects unavailable product and disables checkout button',
  sandbox.getCartDetails().hasUnavailable === true && getEl('cartCheckoutBtn').disabled === true);

sandbox.removeFromCart('deleted_999');
sandbox.refreshCartUI();
ok('Removing unavailable product re-enables checkout button',
  sandbox.getCartDetails().hasUnavailable === false && getEl('cartCheckoutBtn').disabled === false);

// 3. Invalid qty / traversal IDs ignored
sandbox.addToCart('../bad', 1);
sandbox.addToCart('p001', 5000); // clamped to 999
const infoClamp = sandbox.getCartDetails();
ok('Cart rejects traversal ID and clamps qty to 999',
  !infoClamp.lines.some((l) => l.product_id === '../bad')
  && infoClamp.lines.find((l) => l.product_id === 'p001').qty === 999);

sandbox.clearCart();
ok('clearCart empties cart storage and displays empty state',
  !lsMap.saylo_cart_v1 && getEl('cartItems').innerHTML.includes('Your cart is empty'));

// 4. Rule-based Product Guide matches actual active catalog products & disclaimer
getEl('aiIn').value = 'hair fall';
sandbox.aiAsk();
ok('Product Guide matches Saylo Hair Oil from live catalog with disclaimer',
  getEl('aiRecs').innerHTML.includes('Saylo Hair Oil')
  && getEl('aiRecs').innerHTML.includes('Rule-based product guide'));

getEl('aiIn').value = 'cold inhaler nasal';
sandbox.aiAsk();
ok('Product Guide matches Saylo Inheler accurately', getEl('aiRecs').innerHTML.includes('Saylo Inheler'));

getEl('aiIn').value = 'completely unrelated astronomy query';
sandbox.aiAsk();
ok('Product Guide returns safe fallback on unsupported query',
  getEl('aiRecs').innerHTML.includes('No exact keyword match'));

console.log('Cart & Guide tests: ' + pass + ' passed, ' + fail + ' failed');
process.exit(fail === 0 ? 0 : 1);
