# Mây Xanh Travel

Domestic flight booking (Vietnamese, VND) – custom booking plugin on Kadence + WooCommerce checkout.

Portfolio demo website – not a real business. All people and companies on the site are fictional.

- **Live static preview (Vercel):** _add the link after the first deploy_
- **Full case study, features and screenshots:** [sites/may-xanh-travel/README.md](sites/may-xanh-travel/README.md)

## What is in this repository

| Path | Content |
| --- | --- |
| `sites/may-xanh-travel/wp-content/themes/` | Child theme written for this site |
| `sites/may-xanh-travel/wp-content/plugins/` | Plugin(s) written for this site (data, blocks/widgets, forms, settings) |
| `sites/may-xanh-travel/seed/` | Idempotent WP-CLI seed that builds the whole site from scratch |
| `sites/may-xanh-travel/handoff/` | Plan, design, build log, QA and review reports of the AI agent team |
| `static/may-xanh-travel/` | Static export of the WordPress site, deployed to Vercel (Root Directory) |
| `scripts/`, `shared/` | Local tooling: install, serve, WP-CLI wrapper, static export |
| `qa/` | Playwright, axe and Lighthouse checks |

## Run it locally

Needs the PHP 8.2 + WP-CLI bundled with LocalWP (no Docker, no MySQL – SQLite).

```bash
bash scripts/setup-site.sh may-xanh-travel
bash scripts/serve.sh may-xanh-travel
```

Then rebuild the static copy with `cd sites/may-xanh-travel && bash ../../scripts/static-export.sh may-xanh-travel`.
