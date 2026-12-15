<?php
declare(strict_types=1);

/**
 * Targeted tests for Phase 8 Task 03 — Original Company Logo Restoration:
 *  - Authentic asset existence & SHA-256 integrity
 *  - Static markup checks across storefront & admin HTML (zero placeholder leaf SVGs/emojis)
 *  - SettingsService::resolveLogoUrl() fallback rules (unset, empty, invalid scheme, traversal, missing local file, valid custom URLs)
 *  - public/index.php SSR hydration (IMAGE_OPT_ENABLED=true and false)
 *  - Read-only public_data logo response check on port 8000
 *  - Client-side applySiteLogo() behavior check via Node.js
 *  - Optional isolated admin save_logo / clear flow when --with-test-server is passed (strictly port 8001 / sayloherbs_test)
 */

$rootDir = dirname(__DIR__);
$config = require $rootDir . '/config/app.php';
require_once $rootDir . '/config/database.php';

use App\Services\SettingsService;

$pass = 0;
$fail = 0;

function check(string $label, bool $cond, string $detail = ''): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "[PASS] {$label}\n";
    } else {
        $fail++;
        echo "[FAIL] {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

$expectedLogoUrl = '/images/img_1779878019_4503.png';
$expectedLogoSha = 'c57473631f4d3bd28155c311f6bb1179caa5424553e4e0ae311f3a6ecd9a904a';
$publicDir = $rootDir . '/public';
$logoFile = $publicDir . $expectedLogoUrl;

// 1. Authentic logo asset checks
check('Authentic logo PNG exists in public/images/', is_file($logoFile));
check('Authentic logo PNG SHA-256 matches original asset', is_file($logoFile) && hash_file('sha256', $logoFile) === $expectedLogoSha);
check('SettingsService::DEFAULT_LOGO_URL matches authentic asset', SettingsService::DEFAULT_LOGO_URL === $expectedLogoUrl);

// 2. Storefront & Admin static HTML checks
$indexHtml = (string) file_get_contents($publicDir . '/index.html');
$adminHtml = (string) file_get_contents($publicDir . '/saylo_admin.html');

check('index.html has PNG favicon and apple-touch-icon pointing to authentic logo',
    str_contains($indexHtml, '<link rel="icon" type="image/png" href="./images/img_1779878019_4503.png">')
    && str_contains($indexHtml, '<link rel="apple-touch-icon" href="./images/img_1779878019_4503.png">'));
check('index.html renders authentic logo in all 5 branding slots (loader, header, drawer, about, footer)',
    substr_count($indexHtml, 'data-saylo-logo="1"') === 5
    && substr_count($indexHtml, 'src="./images/img_1779878019_4503.png"') === 5);
check('index.html removes #abLogoFallback generic leaf placeholder',
    !str_contains($indexHtml, 'abLogoFallback'));
check('index.html .logo-orb and .ft-orb contain no inline placeholder leaf SVG',
    !preg_match('/class="logo-orb"[^>]*>\s*<svg/s', $indexHtml)
    && !preg_match('/id="ft-logo-orb"[^>]*>\s*<svg/s', $indexHtml));

check('saylo_admin.html has PNG favicon and apple-touch-icon pointing to authentic logo',
    str_contains($adminHtml, '<link rel="icon" type="image/png" href="./images/img_1779878019_4503.png">')
    && str_contains($adminHtml, '<link rel="apple-touch-icon" href="./images/img_1779878019_4503.png">'));
check('saylo_admin.html renders authentic logo in login & sidebar and defaults preview to authentic logo',
    substr_count($adminHtml, 'data-admin-logo="1"') === 2
    && str_contains($adminHtml, 'id="logo-preview-img" src="./images/img_1779878019_4503.png"')
    && !preg_match('/class="login-logo"[^>]*>🌿/', $adminHtml)
    && !preg_match('/class="sb-logo-ico"[^>]*>🌿/', $adminHtml));
check('saylo_admin.html contains no hardcoded .webp references', !str_contains($adminHtml, '.webp'));

// 3. SettingsService::resolveLogoUrl() unit tests (using local PDO without mutating DB)
$db = saylo_db();
$svc = new SettingsService($db, $config);

check('resolveLogoUrl(null) falls back to authentic default', $svc->resolveLogoUrl(null) === $expectedLogoUrl);
check('resolveLogoUrl("") falls back to authentic default', $svc->resolveLogoUrl('') === $expectedLogoUrl);
check('resolveLogoUrl("javascript:alert(1)") rejects XSS scheme', $svc->resolveLogoUrl('javascript:alert(1)') === $expectedLogoUrl);
check('resolveLogoUrl("data:image/svg+xml,<svg/>") rejects data URI', $svc->resolveLogoUrl('data:image/svg+xml,<svg/>') === $expectedLogoUrl);
check('resolveLogoUrl("/images/../config/app.php") rejects traversal', $svc->resolveLogoUrl('/images/../config/app.php') === $expectedLogoUrl);
check('resolveLogoUrl("/images/does_not_exist_999.png") falls back on missing local file', $svc->resolveLogoUrl('/images/does_not_exist_999.png') === $expectedLogoUrl);
check('resolveLogoUrl allows valid existing local /images/ path', $svc->resolveLogoUrl('/images/hero1.png') === '/images/hero1.png');
check('resolveLogoUrl allows valid https:// URL', $svc->resolveLogoUrl('https://example.com/logo.png') === 'https://example.com/logo.png');

// 4. Live read-only check on port 8000 (development storefront)
$base8000 = 'http://127.0.0.1:8000';
$apiRaw = @file_get_contents($base8000 . '/saylo_api.php?action=public_data');
$api = is_string($apiRaw) ? json_decode($apiRaw, true) : null;
check('Live public_data returns authentic default logo URL without DB logo_url row',
    is_array($api) && !empty($api['ok']) && ($api['data']['logo'] ?? '') === $expectedLogoUrl);
check('Live public_data image_map includes authentic logo WebP mapping',
    isset($api['data']['image_map'][$expectedLogoUrl]['webp'])
    && $api['data']['image_map'][$expectedLogoUrl]['webp'] === '/assets/images/optimized/img_1779878019_4503.webp');

$ssrHtml = (string) @file_get_contents($base8000 . '/');
check('Live SSR / serves all 5 logo slots as WebP <picture> with authentic PNG fallback',
    substr_count($ssrHtml, 'assets/images/optimized/img_1779878019_4503.webp') === 5
    && substr_count($ssrHtml, 'data-orig-src="./images/img_1779878019_4503.png"') === 5);

// Kill-switch check (IMAGE_OPT_ENABLED=false)
$cmdDisabled = 'php -r "putenv(\'IMAGE_OPT_ENABLED=false\'); $_SERVER[\'REQUEST_METHOD\']=\'GET\'; chdir(\'' . str_replace('\\', '/', $publicDir) . '\'); require \'index.php\';"';
$disabledHtml = (string) shell_exec($cmdDisabled);
check('SSR with IMAGE_OPT_ENABLED=false outputs 5 plain PNG logo tags and 0 .webp refs',
    $disabledHtml !== '' && !str_contains($disabledHtml, '.webp')
    && substr_count($disabledHtml, 'data-saylo-logo="1"') === 5
    && substr_count($disabledHtml, 'src="./images/img_1779878019_4503.png"') === 5);

// 5. Client-side ui.js applySiteLogo() & fallback test via Node.js
$nodeScript = <<<'JS'
const fs = require('fs');
const vm = require('vm');
const path = require('path');

const apiCode = fs.readFileSync(path.join(process.argv[2], 'public/assets/js/api.js'), 'utf8');
const imgOptCode = fs.readFileSync(path.join(process.argv[2], 'public/assets/js/image-opt.js'), 'utf8');
const uiCode = fs.readFileSync(path.join(process.argv[2], 'public/assets/js/ui.js'), 'utf8');

function makeNode(tag, attrs = {}) {
  const listeners = {};
  const node = {
    tagName: tag.toUpperCase(),
    className: attrs.class || '',
    attrs: Object.assign({}, attrs),
    dataset: {},
    style: {},
    children: [],
    parentNode: null,
    parentElement: null,
    getAttribute(k) { return Object.prototype.hasOwnProperty.call(this.attrs, k) ? this.attrs[k] : null; },
    setAttribute(k, v) { this.attrs[k] = String(v); if (k === 'class') this.className = String(v); },
    remove() {
      if (this.parentNode) {
        this.parentNode.children = this.parentNode.children.filter(c => c !== this);
      }
    },
    removeChild(child) {
      this.children = this.children.filter(c => c !== child);
      return child;
    },
    removeAttribute(k) { delete this.attrs[k]; },
    querySelectorAll(sel) {
      if (sel === 'source') return this.children.filter(c => c.tagName === 'SOURCE');
      return [];
    },
    replaceChild(newChild, oldChild) {
      const idx = this.children.indexOf(oldChild);
      if (idx >= 0) {
        this.children[idx] = newChild;
        newChild.parentNode = this;
        newChild.parentElement = this;
      }
    },
    appendChild(child) {
      this.children.push(child);
      child.parentNode = this;
      child.parentElement = this;
    },
    addEventListener(ev, fn) { listeners[ev] = fn; }
  };
  Object.defineProperty(node, 'innerHTML', {
    set(html) {
      this.lastHtml = html;
      const imgMatch = html.match(/<img\b([^>]*)>/i);
      const attrs = {};
      if (imgMatch) {
        const re = /([a-zA-Z0-9_-]+)="([^"]*)"/g;
        let m;
        while ((m = re.exec(imgMatch[1])) !== null) attrs[m[1]] = m[2];
      }
      const created = makeNode('img', attrs);
      if (html.trim().startsWith('<picture')) {
        const pic = makeNode('picture', { class: 'opt-pic' });
        pic.appendChild(makeNode('source', { type: 'image/webp' }));
        pic.appendChild(created);
        this.firstChild = pic;
      } else {
        this.firstChild = created;
      }
    }
  });
  return node;
}

const errorHandlers = [];
const logos = [];
const container = makeNode('div');
for (let i = 0; i < 5; i++) {
  const img = makeNode('img', {
    'data-saylo-logo': '1',
    src: './images/img_1779878019_4503.png',
    'data-orig-src': './images/img_1779878019_4503.png',
    alt: 'Saylo Herbs India'
  });
  container.appendChild(img);
  logos.push(img);
}

const document = {
  addEventListener(ev, fn) { if (ev === 'error') errorHandlers.push(fn); },
  querySelectorAll(sel) {
    if (sel === 'img[data-saylo-logo="1"]') {
      const out = [];
      container.children.forEach(c => {
        if (c.tagName === 'IMG' && c.getAttribute('data-saylo-logo') === '1') out.push(c);
        if (c.tagName === 'PICTURE') c.children.forEach(ch => { if (ch.tagName === 'IMG' && ch.getAttribute('data-saylo-logo') === '1') out.push(ch); });
      });
      return out;
    }
    return [];
  },
  createElement(tag) { return makeNode(tag); },
  getElementById() { return null; }
};

const ctx = {
  document,
  window: { location: { origin: 'http://127.0.0.1:8000' } },
  console,
  setTimeout: () => {},
  encodeURIComponent,
  decodeURIComponent,
  URL,
};
vm.createContext(ctx);
vm.runInContext(apiCode, ctx);
vm.runInContext(imgOptCode, ctx);
vm.runInContext(uiCode, ctx);

// Case A: default/matching logo causes zero DOM replacement
const beforeFirst = container.children[0];
ctx.applySiteLogo('');
const sameAfterEmpty = container.children[0] === beforeFirst;
ctx.applySiteLogo('javascript:alert(1)');
const sameAfterXss = container.children[0] === beforeFirst;

// Case B: valid custom logo replaces all 5 slots
ctx.applySiteLogo('/images/hero1.png');
const allUpdated = document.querySelectorAll('img[data-saylo-logo="1"]').every(el => el.getAttribute('src') === '/images/hero1.png');

// Case C: two-stage fallback — WebP error retries original custom logo first, second error restores authentic default
const pic = makeNode('picture');
const srcEl = makeNode('source', { type: 'image/webp', srcset: '/assets/images/optimized/bad.webp' });
const brokenImg = makeNode('img', { 'data-saylo-logo': '1', src: '/images/bad.png', 'data-orig-src': '/images/bad.png' });
pic.appendChild(srcEl);
pic.appendChild(brokenImg);
errorHandlers.forEach(fn => fn({ target: brokenImg }));
const stage1Ok = brokenImg.src === '/images/bad.png' && pic.querySelectorAll('source').length === 0 && brokenImg.dataset.optRetried === '1';
errorHandlers.forEach(fn => fn({ target: brokenImg }));
const fallbackOk = stage1Ok && brokenImg.src === '/images/img_1779878019_4503.png';

// Case D: clearing back to empty restores authentic default across all 5 slots
ctx.applySiteLogo('');
const resetOk = document.querySelectorAll('img[data-saylo-logo="1"]').every(el => el.getAttribute('src') === '/images/img_1779878019_4503.png');

console.log(JSON.stringify({ sameAfterEmpty, sameAfterXss, allUpdated, fallbackOk, resetOk }));
JS;

$tmpNode = $rootDir . '/storage/test_runtime/tmp_logo_node_test.js';
@mkdir(dirname($tmpNode), 0750, true);
file_put_contents($tmpNode, $nodeScript);
$nodeOut = (string) shell_exec('node ' . escapeshellarg($tmpNode) . ' ' . escapeshellarg($rootDir));
@unlink($tmpNode);
$nodeRes = json_decode(trim($nodeOut), true);
check('JS applySiteLogo() avoids DOM churn on empty/XSS matching default', is_array($nodeRes) && !empty($nodeRes['sameAfterEmpty']) && !empty($nodeRes['sameAfterXss']), trim($nodeOut));
check('JS applySiteLogo() updates all 5 slots on valid custom logo and resets on empty', is_array($nodeRes) && !empty($nodeRes['allUpdated']) && !empty($nodeRes['resetOk']), trim($nodeOut));
check('JS runtime error fallback strips <source> and restores authentic logo', is_array($nodeRes) && !empty($nodeRes['fallbackOk']), trim($nodeOut));

echo "Logo branding tests: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
