# Points of attention

## Resolved

- ~~Instead of using string parameter for `SocialAuthController` router, create an enum for it.~~ **Done** — `SocialProvider` enum created, used in controller, service, model cast, and factory. Laravel implicit enum binding handles route validation.

- ~~Noticed table `id`s are bound in API resources and might cause security issues.~~ **Done** — UUID column added to all 15 model tables. `HasUuid` trait auto-generates UUID on creation, `getRouteKeyName()` returns `uuid` for route model binding. All API resources return `uuid` as `id`. Form requests validate with `exists:table,uuid`. Services resolve UUIDs to internal IDs before DB operations.

- ~~Why return related model ids in API resources?~~ **Done** — API resources now return nested objects instead of raw `_id` fields. `PropertyResource` returns nested `owner`, `propertyType`, `location`, `amenities`, `media`. `LocationResource` returns nested `parent`. `SearchPreferenceResource` uses `PropertyTypeResource` and `LocationResource` wrappers. Detail endpoints load full nested objects; collection endpoints use `whenLoaded()` for conditional nesting.

## Open

- I just noticed we do not handle translations yet. We shall be dealing with users from different regions and languages, so it is important to implement a translation system for our application. Suggest some options for handling translations in an optimal way. Something that could be used on property names, or any other information collected from users and stored in the database.

  **Decision (2026-04-04):** Deferred to post-MVP. UI labels will use Laravel's built-in localization (`__()` helpers, `lang/` files) from day one. User-generated content translation (property descriptions, reviews) will use Spatie Translatable (JSON column per field) when multilingual demand emerges — see strategy.md for full recommendation.
