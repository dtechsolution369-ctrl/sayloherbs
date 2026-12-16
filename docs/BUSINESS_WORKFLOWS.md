# Business Workflows — Saylo Herbs India

Authoritative reference for how customer-facing actions and admin management synchronize through MySQL (`sayloherbs_local` locally, `sayloherbs_test` for isolated testing).

## Core Synchronization Principle

- **MySQL is the single source of truth** for products, product banners, hero banners, logos, settings, About Us, WhatsApp Chat config, announcements, YouTube videos, testimonials, reviews (with `city`), orders (`order_ref`, `email`, `items_json`, `notes`, `idempotency_key`), enquiries (`enquiry_ref`, `business_name`, `email`, `subject`, `interest`, `idempotency_key`), contact messages, and newsletter subscribers (`saylo_subscribers` — Migration 005 applied & verified locally).
- **`localStorage` is restricted to temporary client convenience only:**
  - `saylo_cart_v1`: shopping cart items stored strictly as `[{ product_id, qty }]` (zero PII, zero trusted prices).
  - Non-sensitive read caches (`saylo_image_map`, `saylo_hero_banners`, `saylo_products` read fallback when offline).
- **No silent browser-only fallbacks:** failed review, order, enquiry, contact, or newsletter API calls always show an honest error and preserve user input instead of faking success.
- **No automatic import/deletion of legacy browser-only data:** previously submitted browser-local `saylo_reviews`, `saylo_orders`, or `saylo_enquiries` keys are left untouched and never silently override database records.

## 1. Customer Review Moderation

1. Storefront form submits `POST saylo_api.php?action=save_review_public` (`name`, optional `city`, optional `product_id`, `rating` `1–5`, `review` `>= 15` chars).
2. Backend enforces hashed-IP rate limiting (`10 / 10 min`), validates active `product_id` (or `NULL` for general reviews), checks Migration 003 `VARCHAR(50)` compatibility, blocks 5-minute duplicates (`409`), and **always forces `status = 'pending'`** (ignores any client-sent `status` or `verified`).
3. Customer sees an awaiting-approval confirmation; pending reviews never appear publicly.
4. Admin Review Manager (`get_reviews`, `save_review`, `delete_review`) supports `All / Pending / Approved / Rejected` filters, search, joined `product_name`, quick `✓ Approve` / `✕ Reject`, edit, and delete with confirmation.
5. `GET public_data` returns **approved reviews only** plus SQL-computed `review_summary` (`count`, `average`, `distribution[5..1]`). General reviews (`product_id IS NULL`) never bleed into unrelated product side panels. No `Verified` purchase badge is shown because no purchase-verification link exists.

## 2. Shopping Cart & Checkout

1. Cart drawer (`public/assets/js/cart.js`) stores only `[{ product_id, qty }]` (`1–999`), merges duplicate `product_id`, validates availability against active `PRODS`, flags deleted/inactive items, and blocks checkout until removed.
2. Checkout (`POST saylo_api.php?action=save_order`) accepts multi-item `items` or single-item legacy `product_id` / `product`.
3. Backend **recalculates every unit price and total strictly from `saylo_products.price`**, rejects inactive/deleted/unknown products (`400`), rejects invalid quantities (`400`), guards duplicates (`idempotency_key` with Migration 005 or 2-minute dedupe fallback), generates a unique order reference (`SH-YYYYMMDD-XXXXXX` with Migration 005, else `SH-<id>`), stores inside a transaction, and returns an encoded `wa_url` using the DB `wa_number`.
4. Cart is cleared **only after confirmed HTTP `201`/`200` DB persistence**. Opening WhatsApp does not prove delivery, payment, or confirmation; orders start as `pending` (`No online payment collected`).

## 3. Order & Customer Management

- **Orders (admin):** `get_orders` (search by ref/name/phone/product/address/email + status filter), `update_order_status` (`pending`, `confirmed`, `processing`, `shipped`, `completed`, `cancelled`), detail modal, delete, and clear all.
- **Customers (admin):** `get_customers` aggregates ALL `saylo_orders` using normalized phone numbers (`+91 98765 43210` / `09876543210` / `9876543210` → `9876543210`). Enquiries are **not** mixed into paying customers. Separates `confirmed_purchase_value` (confirmed/processing/shipped/completed) from `total_order_value` (all non-cancelled). Includes order history modal.

## 4. Business Enquiries & Contact Forms

- Distributorship, Franchise, Wholesale (`sendBF()`), and Contact Us (`sendContact()`) submit to `POST saylo_api.php?action=save_enquiry` (`type` allowlist: `Distributorship`, `Franchise`, `Wholesale`, `Contact`, `General`).
- Rate-limited (`15 / 10 min`), validated, duplicate-guarded, assigned `ENQ-...` / `CNT-...` references, and stored permanently in `saylo_enquiries`.
- No email is dispatched (`MAIL_ENABLED=false`). Confirmation states clearly that no email or WhatsApp message was sent automatically; business forms provide an optional WhatsApp continuation link.
- Admin Enquiries (`get_enquiries`, `update_enquiry_status`, `delete_enquiry`) supports type/status filters, search, inline status transitions (`new`, `contacted`, `resolved`, `closed`), detail modal, and single delete.

## 5. Newsletter Subscriptions

- Storefront form (`subNL()`) validates email and requires explicit opt-in consent (`#nlConsent`).
- Submits `POST saylo_api.php?action=subscribe_newsletter`.
- **Active schema (Migration 005 applied locally):** stores unique lowercase email + explicit consent (`consent=1` validated server-side, never relying on DB default) + 48-hex CSPRNG `unsubscribe_token` (`bin2hex(random_bytes(24))`) in `saylo_subscribers`, handles case-insensitive duplicates honestly (`already_subscribed: true`, plus `1062` concurrent race guard), supports one-time token-based unsubscribe (`POST unsubscribe_newsletter`, `404` on reuse) and resubscribe with rotated token, and exposes admin list/search/filter/toggle/delete. No marketing emails are sent locally.
- **Pre-Migration-005 safety:** returns fail-closed HTTP `503` without faking success if `saylo_subscribers` is absent on another environment (e.g., fresh staging prior to migration).

## 6. Dashboard Statistics

`GET dashboard_stats` computes live SQL aggregates directly from MySQL:
- Total / pending / confirmed / processing / shipped / completed / cancelled orders.
- Normalized unique customer count (orders only).
- Active products count.
- Total / new / business / contact enquiries.
- Total / pending / approved / rejected reviews + average approved rating.
- Newsletter subscribers (live count from `saylo_subscribers`; `—` / `"Table unavailable"` only if table is absent).
- Financial honesty: separates **Total Order Value** (non-cancelled, includes pending WhatsApp orders), **Confirmed Sales Value**, and **Paid Revenue (`null` / N/A — no payment gateway records)**.
- Recent orders, top products, recent reviews, recent enquiries, and 7-day order trends.

## 7. Content Management & Rule-Based Product Guide

- **About Us (`save_about`), WhatsApp Chat (`save_wachat`), Announcement Bar (`save_announcement`), YouTube Videos (`save_yt_videos`), Hero Banners (`save_hero_banners`), Logo (`save_logo`), and Social/General Settings (`save_settings`)** all persist in `saylo_settings` and hydrate the storefront via `GET public_data`.
- **Product Guide (`aiAsk()`):** honestly labeled as a **rule-based keyword matcher** (not an external LLM or medical advice) referencing only active `PRODS` loaded from MySQL with live prices, opening the matching side panel, and providing a safe WhatsApp fallback for unsupported queries.

## 8. Data Ownership & Access Control

| Data Class | Public Read? | Public Write? | Auth / CSRF Required? |
|---|---|---|---|
| Active products, banners, settings, hero, logo, videos, testimonials | Yes (`public_data`) | No | Admin + CSRF |
| Approved reviews + summary | Yes (`public_data`) | Submit `pending` only (`save_review_public`) | Admin + CSRF to moderate/edit/delete |
| Orders, customer PII, order totals | **No** | Create `pending` only (`save_order`, server-priced) | Admin (+ CSRF for mutations) |
| Enquiries & contact messages | **No** | Create `new` only (`save_enquiry`) | Admin (+ CSRF for mutations) |
| Newsletter subscribers | **No** | Opt-in subscribe / token unsubscribe | Admin (+ CSRF for mutations) |
| Admin credentials, backup email, backups | **No** | **No** | Admin + CSRF (`EXCLUDED_SETTING_KEYS` never exported) |
