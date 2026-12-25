# Media pipeline — setup, tuning, and why each number is what it is

Reference for `app/Services/Media/`, `config/media.php` and `App\Jobs\ProcessMediaUpload`.
Written for whoever has to change the ladder, swap the engine, or work out why an image did not process.

## What it does

An uploaded photo goes in; a set of files the product can actually serve comes out.

```
upload ──► queued job ──► dimensions read (no decode)
                          │
                          ├─ pixel-count guard
                          ├─ GPS extracted from EXIF   ◄── must happen before any re-encode
                          ├─ derivatives written        m/{uuid}/{width}.{ext}   → public disk (avatar, or photo of a live listing)
                          │                          concealed/m/{uuid}/…     → private disk (photo of a draft)
                          ├─ original re-encoded        originals/{uuid}.jpg     → private disk
                          └─ raw upload deleted         ◄── the moment #114 actually closes
```

**Order is load-bearing.** Re-encoding destroys EXIF, so the GPS read has to come first or the signal is lost along with the risk. The whole design is *extract, then strip* rather than *strip*.

**A listing photo starts hidden (#306).** Photos can only be added while no listing of the property is live, so the upload sets `concealed_at` and the sizes go to the private disk. Publishing moves them to the public disk a few seconds later.

**Avatars use the same path (#135).** `POST /profile/avatar` stores the image, attaches it to the profile as media and queues the same job, so a profile photo is EXIF-stripped and given derivatives exactly like a listing photo. It replaced `profiles.avatar_url`, a free-text URL that every profile viewer's browser fetched — a tracking pixel that logs who looks at which agent, and an image that can change after it was moderated. The avatar is referenced by `profiles.avatar_media_id` (`nullOnDelete`), is **never `is_primary`** (that picks a cover out of many photos, and the partial unique index would reject a second one while the old avatar still exists), and replacing one deletes the previous row and its file.

## Environment setup

### Local (Windows / Laragon) and CI

Nothing to install. `gd` ships with PHP and is already in the CI extension list, and this build has **WebP and AVIF** support plus the `exif` extension. Verify with:

```bash
php -r 'print_r(array_intersect_key(gd_info(), array_flip(["WebP Support","AVIF Support"])));'
php -r 'var_dump(function_exists("exif_read_data"));'
```

**GD is the default deliberately.** Imagick and libvips are both faster and lighter on large files, and **neither is installed locally or in CI** — defaulting to one would produce a pipeline that cannot be tested where it is written. Correctness first, speed as an opt-in.

### Production — switching engine

```
MEDIA_IMAGE_DRIVER=imagick
```

Requires `ext-imagick` on the host (`apt install php8.4-imagick`) and adding `imagick` to the CI extension list if tests should cover it. Worth doing once upload volume makes encode time visible; not before.

A libvips driver (roughly 10× faster, far lower memory) is a third implementation of `ImageProcessor` and nothing else — the interface is three methods and leaks no engine types.

### Production — storage

Files go to three Cloudflare R2 buckets (decided 2026-12-25, #300). The disks are in `config/filesystems.php`; `docs/environment.md` lists the variables.

```
MEDIA_UPLOADS_DISK=r2_private
MEDIA_ORIGINALS_DISK=r2_private
MEDIA_DERIVATIVES_DISK=r2_public
CHAT_DISK=r2_private
VERIFICATION_DISK=r2_identity
```

**Why R2 and not S3:** egress is free. Storage cost is noise on an image feed; egress is the bill. At ~500 GB/month of image traffic that is roughly **$45/month on S3 versus $0**, and the gap grows with traffic — meaning the feed's density carries no cost penalty. R2 does **not** require the Workers Paid plan; it bills independently with a free tier of 10 GB storage, 1M Class A and 10M Class B operations.

Serve derivatives through a **custom domain** so Cloudflare's CDN caches them. Cached hits never reach R2, which is what keeps Class B operations near zero.

## The numbers, and why

| Setting | Value | Reasoning |
|---|---|---|
| `widths` | `400, 800, 1600` | 400 = two-column phone tile at 2×. 800 = desktop feed column at 2×. 1600 = listing-detail hero. A fourth rung costs storage and encode time for a breakpoint nothing requests. |
| `formats` | `webp, jpg` | WebP for everything that can take it, JPEG as the universal fallback. **AVIF is available but off**: it encodes far slower, and the saving over WebP does not pay for that on a queue that has to keep up with bulk uploads. |
| `quality` | `82` | The knee of the curve for photographic content. 90+ roughly doubles file size for a difference few can see on a phone; below ~75 artefacts show on flat surfaces, which is most of a room photo. |
| `max_source_pixels` | `50,000,000` | GD allocates ~4 bytes per pixel, so 50MP ≈ 200MB for one image on a worker that may run several. Checked **before** decoding — a guard that runs after the allocation is not a guard. |

JPEG derivatives are **progressive**: the image resolves in passes rather than top-to-bottom, which is the difference between "loading" and "nearly there" on the slow mobile connections most users are on.

## Addressing derivatives

By convention, never by lookup:

```
m/{media_uuid}/{width}.{format}
```

Two things fall out of that:

- **Adding a rung needs no schema change and no backfill.** `Media::availableWidths()` derives what exists from the source width and the configured ladder.
- **A take-down is a single prefix operation** rather than a walk over stored paths — which is what #113 needs.

`MediaResource` exposes `variants` as a `{width}.{format} => url` map plus intrinsic `width`/`height`. The client builds its own `srcset`, because the right widths depend on where the image is rendered and only the client knows that. The dimensions matter more than they look: without them a masonry feed reflows as every tile arrives, which is the worst thing a photo feed can do on a slow connection.

**`exif_lat` / `exif_long` are never exposed.** They are an admin review signal (#114), not a public field.

## Operating it

**A queue worker is required.** Without one, uploads stay unprocessed: the raw file waits on the private uploads disk with its EXIF intact, and no photo appears. This is the same hard requirement as #32/#76, not a new one.

Find the backlog:

```sql
SELECT COUNT(*) FROM media WHERE processed_at IS NULL AND type = 'image';
```

The `media_unprocessed_index` partial index serves exactly this query, and shrinks toward nothing as the backlog clears.

**Reprocessing is safe.** The pipeline is idempotent — it rewrites byte-identical derivatives and leaves the original where it is. It reads from the archived original when one exists, so a reprocess does not depend on the upload still being there. That is what makes a ladder change a re-run rather than a migration.

⚠️ **EXIF is read exactly once**, on the first pass, from the raw upload. Every later source is a file this pipeline already stripped, so a reprocess that re-read it would find nothing and null out the stored coordinates — erasing the signal it exists to capture, with nothing to report it. The presence of `original_path` is the marker that the read has already happened, and a test pins the behaviour.

**A permanently failing image** (`UnprocessableImageException`) fails its job rather than retrying: a structurally bad file fails identically every time, so retries are noise. The row stays unprocessed and keeps its upload, so the listing still shows something.

## Take-down (#113)

`MediaVisibilityService` keeps served photos in step with what is actually on the market. Derivatives are **moved** to `concealed/m/{uuid}/...` on the private disk, not deleted — restoring a wrongly-suspected agent costs a file move rather than re-encoding their whole catalogue.

**The rule is a reference count, not a status copy.** Photos hang off the *property*, and a property can carry several listings (the same flat listed for rent and for sale). Concealing whenever *a* listing leaves `ACTIVE` would blind a sibling that is live and innocent. So: a file is concealed when **nothing visible still points at it** — property media stays while the property has ≥1 `ACTIVE` listing; listing-attached media follows its own listing.

**Called explicitly, never via an observer.** `ListingTakedownService` uses one raw `UPDATE … RETURNING` for correctness, and Eloquent events do not fire on bulk statements — an observer would silently miss the single most important path. The four call sites are `ListingService::publish/archive`, `AgentPublishingService::revoke`, `ListingQuotaService::sweepOverLimitAgents` and `UserModerationService::archiveListings`.

File moves happen **outside** the surrounding database transaction. Moving objects is not transactional, so doing it inside would leave files moved with the database rolled back — photos missing from a listing that is still live, with nothing recording why.

**The files follow in a queued job (#303).** The row is marked at once, in the listing's own transaction. `SettlePhotoFiles` then moves the files, and `media:settle-files` retries hourly what is still waiting.

A concealed row reports **no** `variants` from the API: returning URLs that 404 is worse than returning none.

## Publish gates

Three checks when a listing is published, judged on signals the pipeline computed earlier. All deterministic — no model, no API, no service.

| Gate | Signal | Default | Error code |
|---|---|---|---|
| Too small | `media.width/height` | long edge ≥ **800px** | `LISTING_PHOTO_TOO_SMALL` |
| Too blurred | `media.sharpness` | ≥ **12.0** | `LISTING_PHOTO_TOO_BLURRED` |
| Near-duplicate | `media.perceptual_hash` | Hamming ≤ **6** of 64 | `LISTING_PHOTO_DUPLICATE` |

**Signals are computed asynchronously; enforcement is synchronous.** Both need a decode, which is the work the queue exists to absorb. Rejecting at upload would also give an agent uploading ten photos a confusing partial failure — publish is already where the platform decides (quota, publishing rights), so it is where one clear answer belongs.

**Every refusal names the offending photo's uuid.** "One of your photos is too small" is not actionable when there are ten.

### The duplicate gate is not optional once the weighted feed ships

Tile size in search is driven by **photo count**, so the rational move for an agent becomes uploading the same room eight times. The design creates the incentive; this closes it. Ship the gate *before* the feed, or you end up enforcing against behaviour agents have already learned.

Compared on **Hamming distance, never equality**: a duplicate that was rescaled or recompressed on the way in is a *near* match, and an equality check would miss precisely the case worth catching.

### dHash, not DCT-based pHash

`ImageSignature::perceptualHash()` compares each pixel with its right neighbour on a 9×8 greyscale thumbnail — 64 comparisons, 64 bits. It describes *gradient direction* rather than absolute values, which makes it naturally immune to rescaling, recompression and brightness shifts, in a few dozen lines with no DCT to get wrong.

### The sharpness threshold is deliberately low

Variance of the Laplacian, computed by hand rather than with `imageconvolution()` — that function clamps to 0–255 and would discard every negative response, destroying the signal being measured.

The score is **unitless and content-dependent**: a photo of a blank wall scores low while being perfectly in focus. So the floor catches "clearly unusable", never "not studio quality". Interiors in Douala are often dim, and a heuristic that rejects dim rooms rejects honest listings — a false positive costs an agent their listing, a false negative costs one soft photo. **Tune against real `media.sharpness` values before raising it.**

### Minimum photo count (#131, decision D5)

**A listing needs at least 3 photos to publish** (`LISTING_TOO_FEW_PHOTOS`, 422). The refusal carries `meta.required` and `meta.current`, so the editor can say "add 2 more". It was deliberately left out of the quality gates above, because it's a product decision, not a quality one. D5 took that decision alongside the tile ladder (3–5 photos standard, 6–9 tall, 10+ with a strip).

- **Counts every image on the listing and its property, processed or not.** The quality gates skip unprocessed uploads for the same reason: refusing because a worker is behind would make queue lag look like a rejected listing. Concealed photos count too, since they come back on publish (#113). Video doesn't count.
- **Checked first, and not switched off by `MEDIA_GATES_ENABLED=false`.** That switch disables the quality heuristics, and the minimum is a product rule.
- **Admin-tunable at runtime:** the platform setting `media.min_photos_to_publish` (config default `MEDIA_MIN_PHOTOS_TO_PUBLISH=3`; `0` turns it off).
- **Live listings are grandfathered.** The check runs at publish only, and live listings are edit-frozen anyway (#102).

The quality gates are switchable: `MEDIA_GATES_ENABLED=false`, and each threshold has its own env var.

## Known gaps

- **GPS is stored per image but not yet clustered.** Median-centroid corroboration and the admin mismatch flag are a later slice; the data is being captured now so it is not lost in the meantime — and it cannot be recovered later, since the pipeline strips EXIF on first pass.
