# playground
Files, blueprints, WXR and other files for Micemade WP plugins or themes

## Personalized Offer Pages for WooCommerce

[![Test in Playground](https://img.shields.io/badge/Test%20in-Playground-3858e9?style=for-the-badge&logo=wordpress&logoColor=white)](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/Micemade/playground/main/blueprints/blueprint-pofp.json)

A WooCommerce demo store in [WordPress Playground](https://wordpress.org/playground/) with the Ollie theme, 100 products, 20 customers and 50 orders, and Personalized Offer Pages for WooCommerce with ready-made offers.

| File | What it is |
|---|---|
| `blueprints/blueprint-pofp.json` | The blueprint. It installs WooCommerce, the importer, the plugin and Ollie, imports the products, then runs the setup script. |
| `blueprints/pofp-demo-setup.php` | The setup script. It finishes the products, creates the customers and orders (dated relative to today), links the product galleries, builds customer profiles, captures the brand, installs the built-in offer designs and creates six offers, each with its own built-in design: a single offer for the best customer (Minimal brand), group offers for the "Best customers" (Clean brand), "New customers" (Midnight mint), "At risk" (Bento boxing) and "Active customers" (Blush portfolio) segments, and a public offer (Freezer). |
| `WXR-imports/pofp-playground.xml` | 100 products (60 variable clothing items with sizes and colours, 40 gear and accessories products) exported from the development store, with their categories, gallery images and variation images (for the offer pages' image zoom). |
| `WXR-imports/pofp-customers-orders.json` | 20 fictional customers and 50 orders (46 from customers, 4 from guests). These can't go in the WXR: WordPress's export format doesn't carry customer accounts or WooCommerce orders. |
| `media/pofp-playground/` | The products' main, gallery and variation images (315), resized to 800 px. |
| `releases/personalized-offer-pages-for-woocommerce-v1.0.0.zip` | The plugin. |

Every person, email address and street address in the demo is fictional (example.com, example.org, example.net).

### Button for other pages

HTML:

```html
<a href="https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/Micemade/playground/main/blueprints/blueprint-pofp.json" target="_blank" rel="noopener noreferrer">Test in Playground</a>
```

Markdown:

```markdown
[![Test in Playground](https://img.shields.io/badge/Test%20in-Playground-3858e9?style=for-the-badge&logo=wordpress&logoColor=white)](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/Micemade/playground/main/blueprints/blueprint-pofp.json)
```
