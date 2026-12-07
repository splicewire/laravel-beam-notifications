<?php

return [

    /*
    |--------------------------------------------------------------------------
    | beam-notifications — the notify capability
    |--------------------------------------------------------------------------
    | "A beam can notify." This package owns the `x-beam-notify` keyword and the
    | submission -> notify wiring. It is deliberately thin: delivery tracking is
    | rushing/laravel-notification-status (consumed via native events, no coupling),
    | roles/teams resolution is beam-accounts (a soft dep), and the central relay is
    | a satellite-registered custom channel — none of that lives here.
    */

    /*
    | Master switch for the BeamSubmission::created -> notify listener. Off means a
    | submission is captured (beam's job) but no notification is dispatched.
    */
    'listen' => true,

    /*
    | The generic driver's default channel list, used when a schema's `x-beam-notify`
    | omits `channels`. via() always intersects this with the app's registered channel
    | drivers, so listing `central` here on a headless beam (no relay provider) is a
    | silent no-op, never a crash.
    */
    'default_channels' => ['mail'],

    /*
    | The recipient KINDS the `x-beam-notify` keyword can select with — the registry that
    | replaced the rebindable RecipientResolver seam (beam-facade 100, built by 159).
    |
    | A key here is a keyword key verbatim; its value is a class-string implementing
    | Contracts\RecipientKind. This package registers `to` (literal + payload-ref addresses,
    | mail-only). splicewire/laravel-beam-accounts APPENDS `to_roles` / `to_teams` when its
    | memberships tables are present; splicewire/laravel-beam-tenancy registers those keys when a
    | host declares the teams estate absent (beam-facade 160). Without the selected registration,
    | a kind is simply an absent entry here; no package probes whether another is installed.
    |
    | A host may add its own kind. It is reached by any keyword key spelled `to` or `to_*`;
    | `in_*` is reserved for the declared scope-modifier growth path, which contributes nobody.
    |
    | The array key is kebab because it is the registry root's last segment, so the root IS the
    | config path (`config('beam.notifications.recipient-kinds')`). The keys INSIDE it stay snake:
    | they are the schema keywords verbatim (`to_roles`), mirrored from x-beam-notify.
    */
    'recipient-kinds' => [
        'to' => Splicewire\Beam\Notifications\Recipients\Kinds\AddressRecipientKind::class,
    ],

    /*
    | The package declares the delivery-ledger resource and replay operation at boot.
    | To expose them over HTTP, the host calls Resources::register() from its chosen
    | route group. These empty defaults inherit that group's prefix and middleware;
    | the host can override them through config or explicit register() options.
    |
    | Reads remain policy-scoped, and replay requires the declared `update` ability.
    | Installing the package declares the surface; mounting it is a separate host act.
    */
    'resources' => [
        'group_prefix' => '',
        'middleware' => [],
    ],

    /*
    | Hook health (api-surface-coherence 38, 12 §GAP option 3). When a webhook subscription
    | auto-disables (`hooks.disabled`) or verifies (`hooks.verified`), a person is told, not only
    | the endpoint that failed. The selectors are x-beam-notify recipient keys, resolved through
    | `recipient-kinds` above; `to_roles` / `to_teams` need beam-accounts (or a host kind).
    | Empty by default: a bare host sends nothing. `listen` above does not gate it. The stored
    | `database` row carries a kind (`hook_health.disabled` / `hook_health.verified`) and a message
    | reference, rendered in each reader's language.
    */
    'hook_health' => [
        'to' => [],
        'to_roles' => [],
        'to_teams' => [],
    ],

    // The package's own API root (ADR-0243, owner-review-20261112 13d): `Routing\NotificationsRoutes::mount()`
    // registers here, inside the host's boundary. The `resources.group_prefix` mount above stays beside it until
    // ticket 16.
    'api_root' => 'beam/notifications',

];
