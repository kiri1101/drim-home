# Phase 4 — Interactive Map (Nuxt 4 Frontend)

## Purpose

This document is the implementation brief for the Nuxt 4 frontend team building the interactive property map. It covers the backend APIs available, new backend endpoints being added for map support, frontend architecture, and feature breakdown.

---

## Backend APIs Available (drim-home Laravel 13 API)

Base URL: `https://drim-home.test/api/v1`

### Auth
| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| POST | `/auth/register` | No | Register (returns user + token) |
| POST | `/auth/login` | No | Login (returns user + token) |
| POST | `/auth/logout` | Yes | Logout (revokes token) |
| GET | `/auth/me` | Yes | Current user with roles, wallet, profile |

Auth: Sanctum token — send `Authorization: Bearer {token}` header.

### Public Reference Data
| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/property-types` | All property types (Room, Studio, Apartment, House, etc.) |
| GET | `/amenities` | Active amenity categories with nested amenities |
| GET | `/locations` | Location tree — root locations (no parent), or filter by `?type=` or `?parent_id=` |
| GET | `/locations/{id}` | Single location with children |

### Listings (Public Browse)
| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/listings` | Search/filter active listings (paginated) |
| GET | `/listings/{id}` | Single listing with full property, location, amenities, media |

**Search filters** (all optional query params on `GET /listings`):
- `type` — `rent` or `sale`
- `location_id` — filter by location ID
- `property_type_id` — filter by property type
- `min_price`, `max_price` — price range
- `min_bedrooms`, `max_bedrooms` — bedroom count range
- `is_furnished` — `1` or `0`
- `amenity_ids[]` — array of amenity IDs (must have ALL)
- `sort_by` — `price`, `created_at`, `available_from`
- `sort_direction` — `asc` or `desc`
- `per_page` — 1–50 (default 15)

**Response shape** (each listing in `data[]`):
```json
{
  "id": 1,
  "type": "rent",
  "type_label": "Rent",
  "price": "75000.00",
  "currency": "XAF",
  "status": "active",
  "status_label": "Active",
  "available_from": "2026-05-01",
  "property": {
    "id": 1,
    "title": "2-bedroom in Makepe",
    "description": "...",
    "bedrooms": 2,
    "bathrooms": 1,
    "toilets": 1,
    "size": "65.50",
    "is_furnished": true,
    "property_type": { "id": 1, "name": "Apartment", "description": "..." },
    "location": {
      "id": 5,
      "parent_id": 2,
      "type": "neighborhood",
      "type_label": "Neighborhood",
      "name": "Makepe",
      "lat": "4.0672000",
      "long": "9.7341000"
    },
    "amenities": [
      { "id": 1, "name": "WiFi" },
      { "id": 3, "name": "Parking" }
    ],
    "media": [
      { "id": 1, "type": "image", "url": "properties/1/photo.jpg", "is_primary": true, "order": 0 }
    ]
  },
  "created_at": "2026-04-04T16:00:00Z"
}
```

### Listings (Authenticated)
| Method | Endpoint | Auth | Role | Description |
|--------|----------|------|------|-------------|
| GET | `/saved-listings` | Yes | Any | User's saved listings (paginated) |
| POST | `/saved-listings/{listing}` | Yes | Any | Save a listing |
| DELETE | `/saved-listings/{listing}` | Yes | Any | Unsave a listing |

### Map-Specific Endpoints (NEW — being added for Phase 4)
| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| GET | `/listings/map` | No | Lightweight listing pins within bounding box |
| GET | `/locations/tree` | No | Full location hierarchy with listing counts |

See **"Backend Additions for Phase 4"** section below for details.

---

## Backend Additions for Phase 4

### 1. `GET /api/v1/listings/map` — Map Pins Endpoint

**Purpose:** Lightweight endpoint optimized for map rendering. Returns minimal data per pin — no full property descriptions, no media arrays, no user details. The frontend fetches full details on pin click via `GET /listings/{id}`.

**Query params** (all optional):
- `bounds` — comma-separated `sw_lat,sw_lng,ne_lat,ne_lng` (viewport bounding box)
- `type` — `rent` or `sale`
- `property_type_id` — filter by property type
- `min_price`, `max_price` — price range
- `min_bedrooms` — minimum bedrooms
- `is_furnished` — `1` or `0`
- `amenity_ids[]` — array of amenity IDs

**Response shape:**
```json
{
  "data": [
    {
      "id": 42,
      "lat": "4.0672000",
      "lng": "9.7341000",
      "price": "75000.00",
      "currency": "XAF",
      "type": "rent",
      "bedrooms": 2,
      "is_furnished": true,
      "property_type": "Apartment",
      "primary_image_url": "properties/1/photo.jpg",
      "title": "2-bedroom in Makepe"
    }
  ],
  "meta": {
    "total": 156,
    "bounds_limited": false
  }
}
```

**Design decisions:**
- No pagination — returns ALL matching pins within bounds (capped at ~500, `bounds_limited: true` if capped)
- Flat structure (no nested `property` object) — one row per pin, ready for rendering
- Coordinates come from `property.location.lat/long`
- `primary_image_url` is the first `is_primary=true` media item (or null)

### 2. `GET /api/v1/locations/tree` — Location Hierarchy with Counts

**Purpose:** Powers the neighborhood/city selector in the sidebar. Returns the full tree with active listing counts per location.

**Response shape:**
```json
{
  "data": [
    {
      "id": 1,
      "name": "Cameroon",
      "type": "country",
      "listing_count": 342,
      "children": [
        {
          "id": 2,
          "name": "Douala",
          "type": "city",
          "lat": "4.0511000",
          "lng": "9.7679000",
          "listing_count": 342,
          "children": [
            {
              "id": 5,
              "name": "Makepe",
              "type": "neighborhood",
              "lat": "4.0672000",
              "lng": "9.7341000",
              "listing_count": 47
            }
          ]
        }
      ]
    }
  ]
}
```

### 3. Bounding Box Search Support

New filter on `ListingService::search()` — `bounds` parameter triggers a spatial query:
```sql
WHERE locations.lat BETWEEN sw_lat AND ne_lat
  AND locations.long BETWEEN sw_lng AND ne_lng
```

This works with the existing decimal(10,7) lat/long columns. No PostGIS needed for MVP — simple bounding box is sufficient for a city-scale map.

---

## Seeded Location Data

The backend seeds Douala neighborhoods with GPS coordinates:

| Neighborhood | Lat | Long |
|-------------|-----|------|
| Akwa | 4.0435 | 9.6966 |
| Bonanjo | 4.0282 | 9.6897 |
| Bonapriso | 4.0208 | 9.6964 |
| Deido | 4.0583 | 9.7053 |
| Makepe | 4.0672 | 9.7341 |
| Kotto | 4.0592 | 9.7530 |
| Logpom | 4.0689 | 9.7500 |
| Ndokotti | 4.0615 | 9.7250 |
| Bepanda | 4.0530 | 9.7364 |
| New Bell | 4.0321 | 9.7160 |
| Bonaberi | 4.0652 | 9.6674 |
| Yassa | 4.0275 | 9.7750 |
| PK14 | 4.0200 | 9.7900 |

Default map center: **Douala** (4.0511, 9.7679), zoom level ~12.

---

## Frontend Architecture (Nuxt 4)

### Tech Stack
- **Map library:** Leaflet via `@vue-leaflet/vue-leaflet` (Vue 3 wrapper)
- **Tile provider:** OpenStreetMap (free, no API key needed)
- **State:** Pinia store for map state + listing cache
- **Geocoding:** Nominatim (OSM) for search-by-address, with debounced input

### Key Packages
```bash
npm install leaflet @vue-leaflet/vue-leaflet
npm install -D @types/leaflet
```

### Page Structure
```
app/pages/map.vue              — Main map page (full viewport)
app/components/map/
  MapContainer.vue             — Leaflet map wrapper, handles viewport events
  MapPin.vue                   — Custom marker component (colored by type/price)
  MapPopup.vue                 — Popup on pin click (mini listing card)
  MapFilters.vue               — Sidebar/overlay filter panel
  MapLocationSelector.vue      — Location tree dropdown (uses /locations/tree)
  MapListingDrawer.vue         — Slide-up drawer with full listing details
  MapCluster.vue               — Marker cluster for dense areas
app/composables/
  useMapListings.ts            — Fetches pins on viewport change, manages cache
  useMapFilters.ts             — Reactive filter state, syncs with URL query
  useGeocoding.ts              — Nominatim search-by-address
app/stores/
  mapStore.ts                  — Pinia: viewport bounds, active filters, pins, selected listing
```

### Data Flow

```
User pans/zooms map
  → MapContainer emits `moveend` with new bounds
  → useMapListings calls GET /listings/map?bounds=sw_lat,sw_lng,ne_lat,ne_lng&[filters]
  → Pins rendered on map
  → User clicks pin
  → MapPopup shows mini card (from pin data)
  → User clicks "View details"
  → MapListingDrawer fetches GET /listings/{id} and shows full details
```

### Viewport-Driven Loading
- On every `moveend` event (debounced ~300ms), fetch pins for the current bounding box
- Cache pins by bounding box hash — avoid re-fetching when panning back
- When filters change, clear cache and re-fetch

### URL State Sync
Map state synced to URL query params for shareability:
```
/map?lat=4.0511&lng=9.7679&zoom=13&type=rent&min_price=30000&max_price=80000
```

Composable `useMapFilters` reads from `useRoute().query` on mount and writes on change.

---

## Feature Breakdown (MVP Scope)

### Must Have (Phase 4 MVP)
1. **Map view** — full-viewport Leaflet map centered on Douala
2. **Listing pins** — colored markers for each active listing (color = rent vs sale)
3. **Pin popup** — mini card: title, price, bedrooms, primary image thumbnail
4. **Filter panel** — type, price range, bedrooms, furnished, property type, location
5. **Viewport loading** — fetch pins when map moves, debounced
6. **Listing detail drawer** — slide-up panel with full listing info on pin click
7. **Location selector** — tree dropdown: Country → City → Neighborhood, with counts
8. **Fly-to location** — selecting a neighborhood zooms/pans the map to its center
9. **Marker clustering** — cluster dense pins at lower zoom levels (Leaflet.markercluster)
10. **Responsive** — map fills viewport on mobile, filter panel as bottom sheet

### Nice to Have (post-MVP, after Phase 8+ data exists)
- **Heatmaps** — rent price heatmap layer (requires enough listings)
- **Neighborhood scores** — overlay average rent, rating badges (requires reviews from Phase 8)
- **Search by address** — Nominatim geocoding, fly-to result
- **Save listing from map** — heart icon on popup, calls saved-listings API
- **My location** — browser geolocation, center map on user

### Deferred (requires Subscriptions — Phase 11)
- **Tiered map access** — Free sees pins only; Explorer sees heatmaps + scores; Premium sees AI insights
- **Commute overlay** — distance from property to user-defined POIs
- **Trend arrows** — rent price trends per neighborhood over time

---

## Pin Styling Guide

### Color Coding
- **Rent listings:** Blue pin (`#3B82F6`)
- **Sale listings:** Green pin (`#10B981`)
- **Selected/active pin:** Orange (`#F59E0B`), scaled up 1.2x
- **Cluster:** Circle with count, gray background

### Pin Content (visible without click)
- Small price badge beneath pin: `75K` (abbreviated)
- Icon inside pin: bed icon for furnished, house icon for sale

### Popup Card (on click)
```
┌──────────────────────────┐
│ [Primary Image]          │
│ 2-bedroom in Makepe      │
│ 75,000 XAF/month         │
│ 🛏 2  🚿 1  📐 65m²      │
│ [View Details →]         │
└──────────────────────────┘
```

---

## Geocoding (Address Search)

Use Nominatim (free, OSM-based):
```
GET https://nominatim.openstreetmap.org/search?q=Makepe+Douala&format=json&limit=5&countrycodes=cm
```

**Rules:**
- Max 1 request per second (Nominatim usage policy)
- Debounce input by 500ms minimum
- Set a custom `User-Agent` header (required by Nominatim)
- Cache results client-side
- Restrict to Cameroon: `&countrycodes=cm`
- Consider self-hosting Nominatim for production (Docker image available) to remove rate limits

**Fallback:** If Nominatim is down or returns no results, suggest selecting from the location tree dropdown.

---

## Performance Considerations

1. **Pin limit** — cap at 500 pins per viewport. Beyond that, force zoom in or show cluster summary. Backend returns `bounds_limited: true` flag.
2. **Lazy load Leaflet** — dynamic import (`defineAsyncComponent`) to avoid SSR issues. Leaflet requires `window`.
3. **Image thumbnails** — use a small thumbnail URL for popup cards, not full-resolution. Backend can serve via Intervention Image (future) or just use the original with CSS sizing for MVP.
4. **Debounce viewport events** — 300ms on `moveend`, 500ms on filter changes.
5. **No SSR for map** — wrap in `<ClientOnly>` (Nuxt). Map is client-rendered only.

---

## CORS & API Configuration

The Nuxt frontend runs on `http://localhost:3000` during development. The Laravel backend at `https://drim-home.test`.

Ensure Laravel CORS config allows the frontend origin:
```php
// config/cors.php
'allowed_origins' => ['http://localhost:3000', 'https://your-production-domain.com'],
```

Sanctum's stateful domains should include the frontend domain if using cookie-based auth (we use token-based, so this is less critical but good practice).

---

## Implementation Order (Suggested)

1. **MapContainer + tiles** — get Leaflet rendering with OSM tiles, centered on Douala
2. **Static pins** — fetch `/listings` and plot pins from `property.location.lat/long`
3. **Pin popup** — click handler shows mini card
4. **Backend: add `/listings/map` endpoint** — switch frontend to lightweight endpoint
5. **Viewport loading** — `moveend` handler with bounding box fetch
6. **Filter panel** — sidebar with all filter controls, synced to API params
7. **Location tree** — backend `/locations/tree` + frontend selector + fly-to
8. **Listing detail drawer** — fetch full listing on "View details"
9. **Marker clustering** — install leaflet.markercluster, configure
10. **URL state sync** — shareable map links
11. **Responsive** — mobile layout: bottom sheet filters, full-screen map
12. **Polish** — loading states, empty states, error handling

---

## Future Upgrades (Post-Launch)

Improvements identified during Phase 4 planning that are intentionally deferred. These should guide post-launch discussions and prioritization.

### Backend Performance & Scaling
| Upgrade | Current (MVP) | Future | Trigger |
|---------|---------------|--------|---------|
| **Location listing counts cache** | Computed on-the-fly via `withCount` on `/locations/tree` | Redis/database cache, refreshed by scheduled command (e.g. every 5 min) or event-driven (on listing publish/archive) | Noticeable latency on `/locations/tree` as listing volume grows (1000+ active listings) |
| **PostGIS spatial queries** | Simple `BETWEEN` on decimal lat/long columns | PostGIS `ST_Within` / `ST_DWithin` for true radius search, polygon boundaries, and spatial indexes | When bounding box queries slow down or we need neighborhood polygon boundaries instead of center-point approximations |
| **Map pins response caching** | No cache — fresh query per viewport request | Cache popular viewport regions (e.g. Douala city-wide, per-neighborhood), invalidate on listing status change | High traffic on map page with repeated identical viewport queries |
| **Image thumbnails** | Full-resolution images served, CSS-sized on frontend | Intervention Image generates thumbnail variants on upload (e.g. 200x150 for map popups, 400x300 for cards) | Image payload size impacts map loading performance, especially on mobile/slow connections |

### Frontend Features (post-MVP)
| Upgrade | Description | Depends On |
|---------|-------------|------------|
| **Neighborhood polygon boundaries** | Draw actual neighborhood outlines on map instead of just center pins | PostGIS + boundary data (OSM admin boundaries or manual digitization) |
| **Saved search → map alert** | When a new listing appears in a user's saved search area, push notification + highlight pin | Phase 10 (Notifications) |
| **Agent zone overlay** | Show agent coverage zones on the map (from `profile.zone_coverage` jsonb) | Agent profiles populated with zone data |
| **Offline map tiles** | Cache OSM tiles for offline browsing (Service Worker) | PWA infrastructure in Nuxt |
| **Self-hosted Nominatim** | Remove Nominatim rate limits (1 req/sec) by self-hosting via Docker | Production deployment, expected search volume exceeds free tier comfort |
| **Map-based property submission** | Agent drops a pin on the map to set property location instead of selecting from dropdown | Agent UX improvement, reverse geocoding |

### Data-Driven Features (require other phases)
| Upgrade | Description | Depends On |
|---------|-------------|------------|
| **Rent price heatmap** | Color-coded overlay showing average rent per area | Enough listings for statistical significance (~50+ per neighborhood) |
| **Neighborhood condition scores** | Water reliability, flooding risk, noise level overlays from resident reviews | Phase 8 (Reviews + Trust) |
| **Rent trend arrows** | Per-neighborhood rent price direction (rising/falling/stable) over time | 6+ months of listing price history |
| **AI neighborhood recommendations** | "Based on your preferences, we recommend these areas" | Phase 11 (Subscriptions) for gating + enough data for meaningful recommendations |
| **Commute time overlay** | Travel time from property to user-defined points (work, school) | Routing API integration (OSRM or Google Directions), Phase 11 for premium gating |

### Infrastructure
| Upgrade | Description | Trigger |
|---------|-------------|---------|
| **CDN for media assets** | Serve property images from CDN instead of Laravel storage | Image load times on map become bottleneck |
| **WebSocket pin updates** | Push new/removed listing pins to open map sessions in real-time via Reverb | Phase 7 (Chat/Reverb) infrastructure in place, high concurrent map users |
| **Rate limiting on map endpoint** | Protect `/listings/map` from abuse (frequent viewport requests) | Public endpoint, potential for scraping or accidental DDoS from buggy clients |
