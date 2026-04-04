# Find Your Apartment — Project Context

## 1. Overview
A scalable real estate discovery platform focused initially on Cameroon (Douala), with global scalability in mind.

## 2. Core Goals
- Provide verified, trustworthy property listings
- Prevent fraud and fake listings
- Enable powerful search and filtering
- Build a reputation-driven ecosystem

## 3. Tech Stack
- Backend: Laravel 13 (API-first, Breeze API)
- Frontend: Nuxt 3
- Realtime: Laravel Reverb (WebSockets)
- Database: PostgreSQL / MySQL
- Cache: Redis

## 4. Architecture Approach
Modular architecture:
1. Core & Property System
2. Trust & Verification System
3. Transactions & Monetization (planned)

---

## 5. Module 1 — Core & Property System

### Users
- Roles: admin, agent, owner, user
- Phone + verification flags

### Locations (Hierarchical)
- Single table with parent_id
- Supports country → city → area → neighborhood
- Optimizations:
  - Indexed parent_id
  - Optional path column

### Properties
- Physical asset
- Linked to owner and location
- Attributes: rooms, size, furnished, etc.

### Listings
- Market representation (rent/sale)
- Status lifecycle (draft, active, sold, etc.)
- Separate from property for flexibility

### Amenities
- Feature system (WiFi, parking, etc.)
- Many-to-many with properties
- Enables advanced filtering

### Media
- Polymorphic (property/listing)
- Images and videos

### Property Verification
- Tracks approval status of listings

---

## 6. Module 2 — Trust & Anti-Fraud

### User Verifications
- KYC-lite (ID, phone, etc.)

### Listing Reports
- Users flag suspicious listings

### Reviews
- Reputation system for users/properties

### Property Visits
- Tracks real-world visits (GPS + timestamp)

### Visit Media
- Proof of visit (images/videos)

### Activity Logs
- Audit trail for sensitive actions

### Saved Listings
- User interest tracking

---

## 7. Key Design Decisions

### Properties vs Listings
- One property can have multiple listings over time

### Single Locations Table
- Flexible hierarchy
- Scales to millions of rows
- Optimized with indexing and path

### Amenities System
- Avoids schema bloat
- Enables dynamic filtering

### Enums Strategy
- Use PHP Enums (string-backed preferred)
- Avoid raw integers for maintainability

---

## 8. Future Modules (Planned)

### Module 3 — Transactions
- Bookings
- Payments (Mobile Money, Cards)
- Subscriptions
- Featured listings

---

## 9. Strategic Differentiators

- Anti-fraud system (reports + visits + verification)
- Trust scoring (future)
- Real-world validation (GPS + media)
- Structured search system

---

## 10. Potential Enhancements

- Geo queries (radius search)
- Recommendation engine
- Analytics (pricing vs amenities)
- AI-powered fraud detection

---

## 11. Target Expansion Strategy

Phase 1:
- Douala

Phase 2:
- Cameroon

Phase 3:
- Africa

Phase 4:
- Global

---

## 12. Notes for AI Agents

- Treat listings as temporal market entries
- Always separate property vs listing logic
- Use relationships heavily (Eloquent ORM)
- Prioritize trust signals in ranking algorithms
- Optimize queries for filtering (amenities, location hierarchy)

