# Vanthara Storefront UI/UX Redesign (v2)

## Overview

The customer-facing Next.js storefront (`storefront/`) has been redesigned into an original, shopping-focused fashion boutique experience while preserving 100% of existing routes, API contracts, security, checkout operating modes (`disabled`, `sandbox`, `live`), distance-based delivery pricing, verified purchase reviews, analytics/GA4 consent controls, and SEO metadata.

## Design System & Typography

- **Primary Font**: Locally hosted **Poppins** (`400`, `500`, `600`, `700`) via `next/font/local` (`storefront/src/fonts/poppins-latin-*-normal.woff2` + SIL OFL 1.1 `LICENSE.txt`), bound to `--font-fashion-sans` on `<html>` (`storefront/src/app/layout.tsx`) and applied via `--font-body` across navigation, body copy, product names, prices, filters, account pages, and forms.
- **Editorial Accent Font**: Locally hosted **Cormorant** (`--font-fashion-serif`) retained selectively for restrained editorial headings (`h1`, `h2`).
- **Design Tokens (`storefront/src/app/vanthara-v2.css`)**:
  - Signature Plum: `#800B45` (`--plum`), hover `#630835`, soft tint `#F3E5EB`
  - Forest Green: `#193E27` (`--forest`), hover `#122E1C`, soft tint `#EBF1ED`
  - Warm Ivory: `#F8F5F0` (`--ivory` / `--cream`)
  - Pure White: `#FFFFFF` (`--paper`)
  - Charcoal Ink: `#222222` (`--ink`), muted `#5C5551` (`--muted`)
  - Soft Sand: `#D8C3A8` (`--sand` / `--stone`), border `#EAE3DA` (`--line`)

## Feature Preservation & Placement Inventory

| Feature | Previous Location | Redesigned Location |
|---|---|---|
| Announcement bar & brand logo | `FashionHeader` | Refined forest green announcement bar + sticky header |
| Main navigation & mega menu | `FashionHeader` | `New Arrivals`, compact `Collections` panel (DB categories + subcategories), `Clothing`, DB categories, `The Label`, `Contact` |
| Search overlay & shortcuts | `FashionHeader` + `SearchBox` | Search modal (`Escape`, click-outside, keyboard navigation), Account, `WishlistLink` (live count), `BagLink` (live count) |
| Mobile navigation & drawer | `FashionHeader` + `MobileNavigation` | Left slide-out drawer with DB categories + bottom mobile nav bar |
| Homepage sections | `app/page.tsx` + `FashionHeroCarousel` | Balanced hero carousel, 4-pillar service strip, Shop by Category, New Arrivals, Editorial Split, Popular rail, Vanthara Edit, Offers, Admin Banners, Brand Story, Brands |
| Product cards | `ProductCard` (`catalog.tsx`) | 3:4 studio frame, secondary hover image, bounded unclipped discount % and Out of Stock badges, 36–38px wishlist/share controls, colour dots, `RatingBadge`, dedicated bottom-aligned CTA (`QuickView` for in-stock / `View product` link for out-of-stock) |
| Catalogue filters & sorting | `CatalogView` + `CatalogFilters` | Sticky desktop left filter sidebar + mobile filter drawer (`Modal`), 2-column mobile `Filters` / `Sort by` bar with separate mobile product count line, active dismissible filter chips, 12/page pagination |
| Product details | `ProductExperience` + `ProductGallery` + `ProductReviews` | Sticky 3:4 gallery, colour swatches, size selector, size chart modal, specs & care disclosures, verified purchase reviews + JSON-LD |
| Customer & info routes | `/about`, `/contact`, `/wholesale-enquiry`, `/returns`, `/[page]`, `/login`, `/register`, `/account`, `/wishlist`, `/cart`, `/checkout`, `/orders`, `/orders/[id]` | Route-aware navigation highlighting across header, mega menu, mobile drawer, bottom nav, and `#800B45` active customer account pills (`aria-current="page"`), semantic order status badges, unified `vanthara-v2.css` cards/forms |
| Footer & consent | `Footer` (`layout.tsx`) | Dark charcoal footer with contact, map link, unavailable social indicators, 3 navigation columns, disabled newsletter, `AnalyticsPreferencesButton` |

## Verification Results

- **TypeScript (`npm run typecheck`)**: Passed (`exit 0`).
- **Unit Tests (`npm test`)**: **63 / 63 passed** (`exit 0`, including `tests/navigation.test.ts`).
- **Production Build (`npm run build`)**: **34 / 34 routes** compiled cleanly (`exit 0`).
- **Playwright Chromium E2E (`verify_storefront_v2.cjs`, `verify_active_nav.cjs`, `verify_mobile_ui.cjs` against isolated SQLite + PHP server)**:
  - Verified computed `Poppins` font family (`poppins:400/500/600/700` + `editorial:400 600` loaded).
  - Verified zero console errors, zero page errors, zero HTTP `>= 500` responses.
  - Verified zero horizontal overflow (`scrollWidth <= innerWidth`) and zero bounding-box card/badge/CTA clipping across `320px`, `360px`, `375px`, `390px`, `393px`, `414px`, `430px`, `440px`, `768px`, `1024px`, `1280px`, `1440px`, and `1920px`.
  - Verified route-aware active navigation across header, mega menu, mobile drawer, `.account-tabs` (`#800B45` active pill + nested `/orders/[id]`), reload persistence, and semantic order status badge tones on `/orders`.
  - Captured desktop (`1440px`), mobile drawer (`393px`), and before/after responsive product screenshots (`360px`, `393px`, `440px`) in session artifacts (`storefront_v2/`, `nav_polish/`, `mobile_responsive/`).
