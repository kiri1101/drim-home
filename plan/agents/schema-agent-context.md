# Schema Agent Context

## Role
Responsible for all database-related work: migrations, models, enums, seeders, factories, and model relationships.

## Conventions (from strategy.md)
- **String columns over enums** — never use `enum()` in migrations, always `string()`. PHP Enums handle validation.
- **SoftDeletes broadly** — all tables except append-only (audit logs, transactions, platform_settings, pure pivots).
- **`restrictOnDelete()`** — default FK strategy. `nullOnDelete()` for audit FKs. `cascadeOnDelete()` only on pure pivots.
- **FK on every `_id` column** — no exceptions. Use `foreignId()->constrained()->restrictOnDelete()`.
- **Composite indexes** — on frequently queried column combinations.
- **PSR-12** coding style. PHPDoc blocks. Type hints on all parameters and return types.
- **Run `vendor/bin/pint --dirty --format agent`** after modifying PHP files.

## Tasks Completed

### Phase 1: Auth + Roles + Social Login (2026-04-04)

**1. Enum-to-string migration**
- `media.type` was the only column using PostgreSQL `enum()` — migrated to `varchar(255)` via `ALTER TABLE ... TYPE varchar(255) USING type::text`
- `profiles.active_name`, `profiles.status`, `locations.type`, `market_activities.type`, `market_activities.status` already used `string()` in their original migrations — no changes needed

**2. Schema gap fixes (ALTER migrations)**
- `locations` — added `name` string NOT NULL with index
- `media` — added `mime_type` string NULLABLE, `size` unsignedInteger NULLABLE, `alt_text` string NULLABLE
- `profiles` — added `agency_name` string NULLABLE, `zone_coverage` jsonb NULLABLE, `years_experience` smallInteger NULLABLE, `bio` text NULLABLE, `avatar_url` string NULLABLE

**3. Roles tables created**
- `roles` table: id, name (unique), label, description (nullable), timestamps, softDeletes
- `role_user` pivot: id, user_id FK (restrictOnDelete), role_id FK (restrictOnDelete), timestamps, softDeletes, unique [user_id, role_id]

**4. Users table altered for social auth**
- Added `phone_verified_at` timestamp NULLABLE
- Added `social_provider` string NULLABLE
- Added `social_provider_id` string NULLABLE
- Made `password` NULLABLE via raw SQL
- Added unique index on [social_provider, social_provider_id]

**5. Wallets table created**
- id, user_id FK (restrictOnDelete, unique), balance decimal(14,2) DEFAULT 0, currency string(10) DEFAULT 'XAF', is_frozen boolean DEFAULT false, timestamps, softDeletes

**6. Models created/updated**
- **Role** (new): fillable [name, label, description], SoftDeletes, HasFactory, `users()` belongsToMany User
- **Wallet** (new): fillable [user_id, balance, currency, is_frozen], SoftDeletes, HasFactory, casts [balance→decimal:2, is_frozen→boolean], `user()` belongsTo User
- **User** (updated): added fillable [phone_verified_at, social_provider, social_provider_id], added casts [phone_verified_at→datetime], added `roles()` belongsToMany Role, `wallet()` hasOne Wallet, `hasRole(string)` helper, `assignRole(string)` helper
- **Profile** (updated): added fillable [agency_name, zone_coverage, years_experience, bio, avatar_url], added cast [zone_coverage→array]
- **Location** (updated): added `name` to fillable
- **Media** (updated): added fillable [mime_type, size, alt_text]
- **MarketActivity** (updated): added PHPDoc block, strict types, date cast for available_from
- All models now have `declare(strict_types=1)` and PHPDoc `@property` blocks

**7. Enums verified**
- All 6 existing enums in `app/Enums/` already had `label(): string` methods — no changes needed

**8. Seeders**
- **RoleSeeder** — seeds renter, agent, admin with labels and descriptions via `updateOrCreate`
- **DatabaseSeeder** — updated to call RoleSeeder first

**9. Factories**
- **RoleFactory** — default state + `renter()`, `agent()`, `admin()` states
- **WalletFactory** — default state + `withBalance()`, `frozen()` states
- **UserFactory** (updated): added `phoneVerified()`, `social()`, `withRole()`, `withWallet()` states

**Migration files created:**
- `2026_04_04_015827_alter_media_type_enum_to_string.php`
- `2026_04_04_015846_add_missing_columns_to_locations.php`
- `2026_04_04_015847_add_missing_columns_to_media.php`
- `2026_04_04_015847_add_missing_columns_to_profiles.php`
- `2026_04_04_015848_add_social_auth_columns_to_users.php`
- `2026_04_04_015849_create_roles_table.php`
- `2026_04_04_015849_create_role_user_table.php`
- `2026_04_04_015850_create_wallets_table.php`

**Note:** Migrations could not be verified against a live database (PostgreSQL not running on this machine). All files pass PHP syntax validation. User should run `php artisan migrate` when the database is available.
