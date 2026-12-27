# Notes: app/jobs

## `app/Jobs/Middleware/OnePhotoAtATime.php`

Preparing, hiding, showing and deleting all touch the same files. Only one of
these jobs runs per photo; another one goes back to the queue for
`media.jobs.lock_wait_seconds`. So a photo deleted while it is being prepared
is cleaned up after the preparation has written its files.

- The lock lives in the `limiter` store, which never evicts. Laravel's
  `WithoutOverlapping` uses the default cache, which can drop a lock.
- It expires after `media.jobs.lock_seconds`, in case a worker is killed. Keep
  that above the worker's timeout (60 s) and the queue's `retry_after` (90 s).
- `countCrashesAsExceptions`: a photo that kills the worker stops after the same
  number of failures as any other.
- Waiting counts as an attempt, so `tries` is high and `maxExceptions` limits
  the real failures.

## `app/Jobs/SettlePhotoFiles.php`

Moves the files of one photo to where its listing says they belong (#303). It
reads the state when it runs, so running it twice, late or out of order does no
harm. It leaves the queue only after the listing change is committed.

## `app/Jobs/DeletePhotoFiles.php`

Deletes the files of a photo whose row is gone. It carries the paths, because
there is no row left to read them from, nor one the hourly sweep could find.
Its retries therefore go on for about 19 hours. After that it logs an error:
the files, public ones perhaps, are still there.

## `app/Jobs/DiscardAbandonedPhotoCopies.php`

Runs hourly. A killed worker leaves a copy with the GPS position in its temporary
folder. This is a job, because the scheduler may not share that folder.

## `app/Jobs/ProcessMediaUpload.php`

**`failed()`**

Marks the photo in `processing_failed_at`, so the agent is told to replace it.
Without the mark, a photo that can't be read says "being prepared" for ever.
It also runs when the uploaded file is missing. A later success clears it.

**`handle()`**

The row is read again here: the photo may have been hidden or deleted between
loading the job and getting the lock. A deleted photo loses its files.

**`ProcessMediaUpload`**

Runs the derivative ladder off the request.

Encoding three widths in two formats takes seconds per photo, and an agent
uploading ten at once would otherwise sit on a spinner for a minute. The
upload responds as soon as the row exists; the images sharpen up behind it.

A queue worker is already mandatory in any environment serving users (#32,
#76), so this adds a dependency that is already there rather than a new one.

**`$this->maxExceptions`**

Three attempts with backoff for the transient causes — a disk blip, a
worker restarted mid-encode.

**`Log::warning('Media upload could not be processed', [`**

A structurally bad file will fail identically on every retry, so
retrying is pure noise. The row stays unprocessed and keeps its
original upload, which means the listing still shows something and
the reprocess sweep can pick it up if the cause was configuration
(a pixel cap set too low) rather than the file.

**`uniqueId()`**

Uniqueness is not enforced, deliberately (two jobs of one photo never overlap,
see `OnePhotoAtATime`) — the pipeline is idempotent, so
a duplicate job rewrites identical bytes rather than corrupting anything.

## `app/Jobs/GivePromotion.php`, `app/Jobs/WarnOfStoppedPromotion.php`

One batch each, then the job queues itself for the next one. Both can run twice without
harm: a grant is given once, and an email is recorded before it is queued. If they fail,
the hourly task and the daily reminders finish the work.

## `app/Jobs/EraseIdentityPhotos.php`

Sent when a person takes back their agreement about identity documents. It carries the row
number and no path. If every try fails, the daily task finishes the work, because
`photos_due_at` is already set. It uses the same waiting times as the deletion of photo files.
