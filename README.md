# DSI Custom Product Badges

Adds configurable badges to WooCommerce products with:

- **Badge presets** (label, colors, position, case, hide-sale behavior, categories/tags).
- **Per-product overrides** for all of the above.
- **Per-category and per-tag defaults** (fallback).
- **Case controls** so the text can be shown exactly as typed, UPPERCASE, lowercase, or Title Case.
- **Optional hiding of the WooCommerce `Sale` badge** per-preset and per-product.

This build (v1.3.0) removes the custom color swatch row and relies entirely on the native WordPress color picker (which already exposes your theme colors and recent colors under the field).

## Key Features

### Presets

Each preset includes:

- Label (e.g., “New Product”, “Clearance”, “Instructor Pick”)
- Background color
- Text color
- Badge position (top-left, top-right, bottom-left, bottom-right)
- Badge text case mode:
  - As entered
  - UPPERCASE
  - lowercase
  - Title Case
- Hide Sale badge behavior:
  - Use global default
  - Yes – hide Woo `Sale` badge when this preset is active
  - No – always show Woo `Sale` badge
- Category / Tag mappings:
  - Attach the preset to one or more **product categories** and/or **product tags**
  - Products in those categories/tags automatically display that preset (unless they have their own product-level badge)

Presets are managed under:

> **WooCommerce → Product Badges → Badge Presets**

The presets table uses fixed column widths so label, category, and tag fields remain readable. Category/tag pickers use an AJAX-powered Select2/SelectWoo dropdown.

### Per-Product Overrides

On the product edit screen, you’ll see a **Badge** tab in the WooCommerce **Product data** panel:

- Enable Custom Badge
- Badge Preset (select from your presets)
- Custom Badge Text (optional override)
- Badge Background Color (WordPress color picker – with theme colors)
- Badge Text Color (WordPress color picker)
- Badge Position (override preset/global)
- Badge Text Case (button group to choose case)
- Hide Sale Badge:
  - Use preset/global default
  - Yes – hide Woo `Sale` badge
  - No – always show Woo `Sale` badge

### Term Defaults (Category / Tag Meta)

Each **Product Category** and **Product Tag** can define:

- Badge text
- Badge background color
- Badge text color
- Badge position
- Badge text case

Resolution order:

1. Product-level badge (if enabled).
2. Preset attached via categories/tags.
3. Term meta (category first, then tag).
4. If none found → no badge.

### Global Settings

Under **WooCommerce → Product Badges → Global Settings**:

- Default Badge Position
- Default Badge Text Case
- Global default for **Hide Sale Badge When Custom Badge Is Shown**

Presets and products can override this.

### Frontend Rendering

Badges are rendered on:

- Shop/archive loops (`woocommerce_before_shop_loop_item_title`).
- Single product pages (`woocommerce_before_single_product_summary`).

The plugin ensures product containers use `position: relative` so badge positioning is reliable.

Hide/show of the WooCommerce `Sale` badge is controlled via the `woocommerce_sale_flash` filter, using:

- Product-level override
- Preset-level setting
- Global default

## Installation

1. Upload the ZIP in **Plugins → Add New → Upload Plugin**.
2. Activate **DSI Custom Product Badges**.
3. Make sure WooCommerce is installed and active.

Or manually:

1. Extract the ZIP.
2. Upload the `dsi-custom-product-badges` folder to `/wp-content/plugins/`.
3. Activate from **Plugins → Installed Plugins**.

## Usage

1. Define presets under **WooCommerce → Product Badges → Badge Presets**.
2. Set global defaults under the **Global Settings** tab.
3. Use the **Badge** tab on individual products when you need overrides or one-off badges.

The color picker at each color field uses the WordPress core UI, including theme palette and recently used colors, so you get consistent colors without additional swatch UI.
