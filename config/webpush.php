<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | VAPID
    |--------------------------------------------------------------------------
    |
    | Voluntary Application Server Identification. The keypair identifies this
    | server to every push service (FCM, Mozilla, Apple) — a browser subscribes
    | against the public key, and a push message is only accepted if it carries a
    | JWT signed with the matching private key.
    |
    | Generate a pair with `php artisan webpush:vapid`.
    |
    | ⚠️ The keypair is per environment and effectively permanent. Rotating it
    | invalidates every existing subscription silently: browsers keep their old
    | endpoints, the push service rejects the new signature, and users simply
    | stop receiving notifications with nothing to indicate why. Treat it like a
    | signing secret, not a rotatable credential.
    |
    */

    'vapid' => [
        /*
         * Contact address for the push service operator, `mailto:` or an https
         * URL. Required by RFC 8292 — it is how they reach you before they start
         * rejecting your traffic, so a real inbox matters.
         */
        'subject' => env('VAPID_SUBJECT', 'mailto:support@drymhome.cm'),
        'public_key' => env('VAPID_PUBLIC_KEY', ''),
        'private_key' => env('VAPID_PRIVATE_KEY', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Delivery
    |--------------------------------------------------------------------------
    */

    /*
     * How long a push service should hold an undelivered message, in seconds.
     *
     * Four hours rather than the spec's multi-day maximum: everything pushed here
     * is time-sensitive — a visit outcome, an expiring plan, a new-device login.
     * A notification about a plan that lapsed yesterday is noise, and noise is
     * what teaches people to disable notifications.
     */
    'ttl' => (int) env('WEBPUSH_TTL', 14400),

    /*
     * Ask the push service to wake the device rather than batch the message.
     * Appropriate because nothing is pushed here that is not worth an
     * interruption; the registry decides what qualifies, not this setting.
     */
    'urgency' => env('WEBPUSH_URGENCY', 'normal'),

    /*
     * Fail fast. A push service that is slow is a push service that is having a
     * bad day, and this runs inside a queued job that other notifications are
     * waiting behind.
     */
    'timeout' => (int) env('WEBPUSH_TIMEOUT', 10),

];
