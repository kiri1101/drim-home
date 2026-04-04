# Auth Agent Context

## Role
Responsible for authentication, authorization, and user management: controllers, services, form requests, API resources, routes, middleware.

## Conventions (from strategy.md)
- **API versioned** under `/api/v1/`, Sanctum token auth.
- **Thin controllers** — validate (FormRequest), authorize (Policy), delegate to Service, return Resource.
- **Services** hold all business logic.
- **Social auth** via Laravel Socialite (Google, Facebook, Apple).
- **EnsureRole middleware** checks `$user->roles` for route gating.
- **PSR-12** coding style. PHPDoc blocks. Type hints on all parameters and return types.
- **Run `vendor/bin/pint --dirty --format agent`** after modifying PHP files.

## Dependencies
- Schema agent must complete migrations/models first.

## Tasks Completed

### Phase 1 — Auth System (completed 2026-04-03)

1. **Installed `laravel/socialite` v5.26** — OAuth social auth for Google, Facebook, Apple.

2. **Created `app/Enums/UserRole.php`** — String-backed enum with cases: Renter, Agent, Admin + `label()` method.

3. **Created services:**
   - `app/Services/Auth/AuthService.php` — `register()`, `login()`, `logout()` methods. Registration creates user + assigns role (default: renter) + creates wallet + creates profile in a DB transaction.
   - `app/Services/Auth/SocialAuthService.php` — `getRedirectUrl()`, `handleProviderCallback()`. Handles create-or-link logic: existing email links social account, new email creates full user with role/wallet/profile. Supported providers: google, facebook, apple.

4. **Created form requests:**
   - `app/Http/Requests/Auth/RegisterRequest.php` — validates first_name, last_name, email (unique), phone, phone_code, password (min:8, confirmed), role (renter|agent only).
   - `app/Http/Requests/Auth/LoginRequest.php` — validates email, password.

5. **Created API resources:**
   - `app/Http/Resources/V1/UserResource.php` — returns id, names, email, phone, verification timestamps, social_provider, roles (plucked names), wallet (balance/currency), profile, created_at. Uses `whenLoaded()` for relationships.
   - `app/Http/Resources/V1/RoleResource.php` — returns id, name, label, description.

6. **Created controllers:**
   - `app/Http/Controllers/Api/V1/Auth/AuthController.php` — `register()` (201), `login()` (200), `logout()` (204), `me()` (200). All delegate to AuthService, return UserResource + token.
   - `app/Http/Controllers/Api/V1/Auth/SocialAuthController.php` — `redirect()` returns OAuth URL as JSON, `callback()` handles OAuth return. Returns 201 for new users, 200 for existing.

7. **Created middleware:**
   - `app/Http/Middleware/EnsureRole.php` — accepts variadic roles, checks `$user->hasRole()` for any match, returns 403 if none. Registered as alias `role` in `bootstrap/app.php`.

8. **Defined routes in `routes/api.php`:**
   - `POST /api/v1/auth/register` (public)
   - `POST /api/v1/auth/login` (public)
   - `GET /api/v1/auth/social/{provider}/redirect` (public)
   - `GET /api/v1/auth/social/{provider}/callback` (public)
   - `POST /api/v1/auth/logout` (auth:sanctum)
   - `GET /api/v1/auth/me` (auth:sanctum)

9. **Configured Socialite providers** in `config/services.php` — Google, Facebook, Apple with env vars.

10. **Updated `.env.example`** with placeholder keys for all three OAuth providers.

## Files Created/Modified
- `app/Enums/UserRole.php` (new)
- `app/Services/Auth/AuthService.php` (new)
- `app/Services/Auth/SocialAuthService.php` (new)
- `app/Http/Requests/Auth/RegisterRequest.php` (new)
- `app/Http/Requests/Auth/LoginRequest.php` (new)
- `app/Http/Resources/V1/UserResource.php` (new)
- `app/Http/Resources/V1/RoleResource.php` (new)
- `app/Http/Controllers/Api/V1/Auth/AuthController.php` (new)
- `app/Http/Controllers/Api/V1/Auth/SocialAuthController.php` (new)
- `app/Http/Middleware/EnsureRole.php` (new)
- `bootstrap/app.php` (modified — registered `role` middleware alias)
- `routes/api.php` (modified — added v1 auth routes)
- `config/services.php` (modified — added google/facebook/apple configs)
- `.env.example` (modified — added OAuth env vars)

## Known Issues (pre-existing, not auth-related)
- Existing schema agent tests fail with "Target class [hash] does not exist" (hashing driver config issue) and `seed()` method errors (Pest configuration). These are unrelated to auth implementation.
