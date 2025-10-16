Here’s a complete, drop-in `readme.txt` you can ship with the plugin. It uses the standard WordPress readme format and documents features, setup, shortcodes, security, caching, filters, troubleshooting, and uninstall behavior.

---

=== Birdhouse Fancy Reviews ===
Contributors: birdhouse
Requires at least: 6.4
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 1.2.2
License: GPLv2 or later
License URI: [https://www.gnu.org/licenses/gpl-2.0.html](https://www.gnu.org/licenses/gpl-2.0.html)

CPT-driven Google Reviews with one-screen admin (no Settings page), grid/slider shortcodes, caching, and optional Google Business Profile (OAuth) for full review access.

== Description ==

**Birdhouse Fancy Reviews** lets you display Google reviews in a modern, accessible layout—either as a list (grid) or as a responsive slider—using a single, clean admin screen per “Review Source.” No separate Settings page: everything lives on the custom post type edit screen.

Two fetch modes are supported:

1. **Google Places API v1 (API key)** – fastest path, no OAuth; up to 5 reviews returned by the Places endpoint.
2. **Google Business Profile (OAuth)** – full access to reviews via GBP v4 API using server-side OAuth credentials (Client ID/Secret/Refresh Token). Includes an account/location lookup helper and a Health page.

### Highlights

* **One-screen admin**: create a **Review Source** under **Fancy Reviews** and paste your Place ID (or GBP location path).
* **Shortcodes**: `[bfrv_reviews]` (list/slider) and `[bfrv_review]` (single).
* **Caching built-in** with jitter; avoids stampedes and never caches hard failures.
* **Backoff & retry** on 429/5xx with Retry-After handling.
* **OAuth robustness**: auto-refresh tokens, clear on hard failures, safe “Disconnect.”
* **Google attribution & Schema**: compliant “Source: Google” attribution, optional AggregateRating JSON-LD when enough data is present.
* **Security**: strict nonce/capability checks for AJAX and admin actions.
* **i18n ready**: all UI strings are translatable.
* **Lightweight assets**: frontend CSS/JS only load when needed (slider).

> **Note on policy**: The plugin shows a clear “Source: Google” label and an optional “See all reviews” link. It does not embed Google logos to keep usage within brand guidelines.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` or install via the Plugins screen.
2. Activate the plugin.
3. In the left admin menu, open **Fancy Reviews** → **Add New**.
4. In the **Google Reviews (All Settings Here)** box, choose your **Source Type**:

   * **Google Places (API key)**

     * Paste your **server-side** Google API Key (Places API v1 enabled).
     * Enter your **Place ID** (e.g., `ChIJrXbPp8Mn9ocRjBjKYc7XrEA`).
   * **Google Business Profile (OAuth)**

     * Paste the **GBP Location Name** in the format `accounts/{accountId}/locations/{locationId}`
       (you may also paste `locations/{locationId}`; the plugin can resolve it to the right account).
     * Add **Client ID**, **Client Secret**, and **Refresh Token** with the scope `https://www.googleapis.com/auth/business.manage`.
     * Click **Find my GBP IDs** to discover accounts/locations if you’re unsure of the path.
5. (Optional) Set Language, Cache TTL, Minimum Rating, and Slider options.
6. Click **Publish/Update**.
7. Use the shortcode shown in the admin list (“Shortcode” column) on any page or post.

== Shortcodes ==

### 1) Reviews list or slider

```
[bfrv_reviews source="slug-or-ID"
              limit="5"
              min_rating="0..5"
              lang="en or en-US"
              slider="true|false"
              autoplay="true|false"
              interval="4000"
              show_summary="true|false"
              rating_format="both|numeric|stars"
              summary_position="top|bottom"
              class="custom-class"
              schema="true|false"]
```

**Attributes:**

* `source` *(required)*: the Review Source slug (preferred) or post ID.
* `limit` *(Places only)*: 1–10 (Places returns up to 5; we still allow 10 for future flexibility). Default: `5`.
* `min_rating`: filter reviews below this integer threshold (0–5). Default: `0`.
* `lang`: IETF language code (e.g., `en`, `en-US`) used by Places. (GBP v4 reviews do not support server-side language selection.)
* `slider`: set `true` to turn the list into a responsive slider. Default: `false`.
* `autoplay`: when `slider="true"`, enables auto-advance. Default: `false`.
* `interval`: autoplay interval in ms (min 1500). Default: `4000`.
* `show_summary`: show aggregate summary bar. Default: `true`.
* `rating_format`: `both`, `numeric`, or `stars`. Default: `both`.
* `summary_position`: `top` or `bottom`. Default: `top`.
* `class`: additional CSS class(es) on the wrapper.
* `schema`: output AggregateRating JSON-LD when there is sufficient data. Default: `true`.

**Examples:**

* Simple list:
  `[bfrv_reviews source="my-cafe"]`
* Slider with autoplay:
  `[bfrv_reviews source="my-cafe" slider="true" autoplay="true" interval="3500"]`
* Filter low ratings and use numeric only:
  `[bfrv_reviews source="42" min_rating="4" rating_format="numeric"]`

### 2) Single review card (by index)

```
[bfrv_review source="slug-or-ID"
             index="1"
             lang="en"
             show_summary="false"
             schema="false"
             class="custom-class"]
```

**Attributes:**

* `source` *(required)*: Review Source slug or ID.
* `index` *(required)*: 1-based index into the most recent reviews.
* Optional display attributes (`lang`, `class`, `show_summary`, `schema`) behave as in the list shortcode.

== Admin UI (CPT) ==

* **Source Type**:

  * **Places**: Server API Key (v1), **Place ID**.
  * **GBP (OAuth)**: **Location Name** (`accounts/{a}/locations/{l}` or `locations/{l}`), **Client ID**, **Client Secret**, **Refresh Token**.
    Includes a **Find my GBP IDs** button (AJAX) to list accounts and their locations under your token.
* **Business Name**: optional label used in UI and schema.
* **Language**: affects Places calls. (GBP v4 review list ignores language.)
* **Cache TTL**: seconds; min 300 (default ~12 hours for Places; GBP uses its own default via filter).
* **Minimum Rating**: integer filter 0–5.
* **Slider Autoplay / Interval**: used when shortcode sets `slider="true"`.

**Disconnect Google**: fully purges stored OAuth data (safe reset).
**Access Token Status**: shows whether a token is cached and when it expires (will refresh on save).

== Health Page ==

Under **Fancy Reviews → Health**, you can:

* Verify the **access token** (and see owner email/scope).
* List visible **accounts** and sample **locations** (GBP v1).
* **Probe** a reviews resource (paste `accounts/{a}/locations/{l}` or `locations/{l}`).
  Helpful error messages are shown (permissions, not found, etc.).
* See ready-to-copy **cURL** examples using your server token.

All actions are nonce-protected and capability-checked.

== Frontend Output & Styling ==

* Accessible markup with semantic elements and `aria` labels.
* “Source: Google” attribution always shown near reviews.
  If a source URL is available, a **“See all reviews”** link is also rendered.
* Optional **AggregateRating JSON-LD** output (disabled if data is insufficient).
* Minimal, modern CSS in `assets/css/frontend.css`.
  Add `class="my-class"` in the shortcode to extend styles.

**Slider**: touch friendly, keyboard focusable previous/next buttons; auto-advance is optional.

== Caching & Rate Limits ==

* **Places**: responses cached per (place_id, lang, limit, min_rating); TTL is configurable; slight jitter is added. **Hard errors are never cached.**
* **GBP**: responses cached per (location, lang, page_size, min_rating) with a default TTL (filterable) and jitter; hard failures are not cached.
* **Backoff**: Both fetchers use exponential backoff for `429` and `5xx`, honor `Retry-After` when present, and stop gracefully with a clear message.

== Security ==

* **Capabilities**: only logged-in users who can edit posts can change sources or run lookups.
* **Nonces**: all save and AJAX actions validate nonces.
* **Escaping**: all shortcode atts and rendered content are sanitized/escaped.
* **AJAX**: GBP lookup endpoint returns explicit error messages for common misconfigurations.

== Data Stored ==

* Options:

  * `bfrv_settings` (Places API key)
  * `bfrv_gbp_oauth` (GBP OAuth bundle: client id/secret, refresh token, and ephemeral access token + expiry)
* Post Meta (per **bfrv_source**): provider type, Place ID, GBP location, business name, language, TTL, min rating, slider options.
* Transients: cached fetch results under `bfrv_*` keys.

== Uninstall ==

Removing the plugin (Plugins → Delete) purges:

* `bfrv_settings`, `bfrv_gbp_oauth`
* All **site** transients with the `bfrv_` prefix (multisite-aware, safe enumeration; no broad SQL deletes)
* No posts are deleted; your **bfrv_source** posts remain unless removed by you.

== Frequently Asked Questions ==

**Places vs GBP—what should I use?**
Use **Places** if you just need a quick setup and ~5 latest reviews. Use **GBP (OAuth)** if you need fuller review access and more control. GBP requires server credentials but enables account/location discovery and better robustness.

**Where do I get a Place ID?**
Use Google’s official Place ID finder. Paste the ID into the **Place ID** field on your Review Source.

**How do I get GBP OAuth credentials?**
Create a Google Cloud project, enable Business Profile APIs, configure OAuth for server-to-server use, grant the scope `https://www.googleapis.com/auth/business.manage`, and obtain a **Refresh Token** for your server. Paste **Client ID**, **Client Secret**, and **Refresh Token** into the Review Source. The plugin will manage the **Access Token** automatically.

**Why do I only see a few reviews with Places?**
The Places API v1 response includes up to 5 reviews. For more, switch to GBP mode.

**My token expired and reviews disappeared. What now?**
The plugin auto-refreshes on 401/403. If the refresh token is invalid (revoked), use **Disconnect Google** then re-enter credentials.

**How do I change the styles?**
Add a custom class via the shortcode (`class="my-class"`) and write CSS to target `.bfrv` children. You can also override `assets/css/frontend.css` via your theme if needed.

== Developer Notes ==

**Custom post type**: `bfrv_source`
**Options**: `bfrv_settings`, `bfrv_gbp_oauth`
**Transient prefix**: `bfrv_`

**Filters:**

* `bfrv_render_reviews( $html, $context )`
  Override the entire HTML output. Return a non-empty string to short-circuit the default renderer.
* `bfrv_gbp_access_token` → `string`
  Provide your own OAuth access token (bypass stored token).
* `bfrv_gbp_api_base` → `string`
  Override GBP API base (default `https://mybusiness.googleapis.com`).
* `bfrv_gbp_place_name( $place_name, $resource )` → `string`
  Customize the display name for the location.
* `bfrv_gbp_source_uri( $url, $resource )` → `string`
  Provide a public “See all reviews” URL.
* `bfrv_gbp_cache_ttl( $seconds, $resource )` → `int`
  Adjust GBP cache TTL.

**Security patterns used:** capability checks, nonces on all writes/looks, strict escaping, JSON validation.

**Accessibility:** keyboard and screen-reader friendly; slider controls are buttons with labels; motion reduced respect via `prefers-reduced-motion`.

== Screenshots ==

1. Review Source edit screen (all settings in one box)
2. Reviews list layout with attribution and summary bar
3. Slider layout with “Read more” toggle
4. Health page with token, accounts/locations, and probe tools

== Changelog ==

= 1.2.2 =

* Google attribution added and styled.
* AggregateRating JSON-LD validated and only output when sufficient data is present.
* OAuth resilience: auto-refresh on 401/403, clear volatile fields on hard failures, and robust “Disconnect.”
* Safer caching: do not cache hard errors; jitter added to avoid stampedes.
* Exponential backoff for 429/5xx with `Retry-After` support.
* Admin security hardening: nonces and caps on all write/lookup paths.
* Health page with token info, account/location checks, and probe tool.
* Asset loading tightened; versioning via plugin constant or filemtime.
* Uninstall cleanup made multisite-safe, avoiding broad SQL deletes.
* i18n pass across admin strings.

= 1.2.1 =

* Refactor to multi-file structure without changing UI or shortcode behavior.

= 1.2.0 =

* Initial public release of CPT + shortcodes.

== Upgrade Notice ==

= 1.2.2 =
This update improves OAuth robustness, adds required Google attribution, validates schema, and strengthens security and caching. After upgrading, visit a Review Source and click **Update** once to refresh tokens and verify settings.
