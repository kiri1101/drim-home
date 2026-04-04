# Domain-Specific Contexts — Find Your Apartment

## 1. Core Domain
- Users (roles: admin, agent, owner, user)
- Properties (physical assets)
- Listings (market entries: rent/sale)
- Locations (hierarchical structure)

## 2. Property Domain
- Attributes: bedrooms, bathrooms, size, furnished
- Linked to owner and location
- Can have multiple listings over time

## 3. Listing Domain
- Type: rent or sale
- Status lifecycle: draft, active, sold, rented
- Pricing and availability

## 4. Location Domain
- Single table hierarchy (country → city → area → neighborhood)
- parent_id relationship
- optional path optimization
- indexed for fast queries

## 5. Amenities Domain
- Dynamic feature system
- Many-to-many with properties
- Enables filtering and analytics

## 6. Media Domain
- Polymorphic (property/listing)
- Stores images and videos

## 7. Trust Domain
- User verifications (KYC-lite)
- Listing reports (fraud detection)
- Reviews (reputation system)
- Property visits (GPS-based validation)
- Visit media (proof)
- Activity logs (audit trail)

## 8. User Behavior Domain
- Saved listings
- Interaction tracking (future: clicks, views)

## 9. Future Domains
- Transactions (payments, bookings)
- Subscriptions (agents)
- Promotions (featured listings)

## 10. AI/Analytics Domain (Future)
- Recommendation engine
- Fraud detection scoring
- Pricing intelligence

## Notes
- Always design with scalability in mind
- Optimize queries for filtering (amenities, locations)
- Trust signals are critical ranking factors
