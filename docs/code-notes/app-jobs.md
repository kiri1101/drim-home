# Notes: app/jobs

## `app/Jobs/ProcessMediaUpload.php`

**`failed()`**

Marks the photo in `processing_failed_at`, so the agent is told to replace it.
Without the mark, a photo that can't be read says "being prepared" for ever.
It also runs when the uploaded file is missing. A later success clears it.

**`handle()`**

If the photo was deleted while it was being prepared, the files just written
are deleted too. Nobody else would ever remove them.

**`ProcessMediaUpload`**

Runs the derivative ladder off the request.

Encoding three widths in two formats takes seconds per photo, and an agent
uploading ten at once would otherwise sit on a spinner for a minute. The
upload responds as soon as the row exists; the images sharpen up behind it.

A queue worker is already mandatory in any environment serving users (#32,
#76), so this adds a dependency that is already there rather than a new one.

**`public int $tries = 3;`**

Three attempts with backoff for the transient causes — a disk blip, a
worker restarted mid-encode.

**`Log::warning('Media upload could not be processed', [`**

A structurally bad file will fail identically on every retry, so
retrying is pure noise. The row stays unprocessed and keeps its
original upload, which means the listing still shows something and
the reprocess sweep can pick it up if the cause was configuration
(a pixel cap set too low) rather than the file.

**`uniqueId()`**

Uniqueness is not enforced, deliberately — the pipeline is idempotent, so
a duplicate job rewrites identical bytes rather than corrupting anything.
