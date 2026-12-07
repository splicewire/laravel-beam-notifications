# Laravel Beam Notifications

**"A beam can notify."** The notify capability of the schemastud `beam` family — a peer of
`splicewire/laravel-beam-accounts` and `-beam-commerce`. It owns the `x-beam-notify` keyword and
the submission → notify wiring, and is deliberately thin: delivery tracking, retry/replay, the
in-app inbox, and the central relay all live in packages it composes, never re-implements.

## What it does

A form schema declares an `x-beam-notify` keyword; when a `BeamSubmission` is created, the
package resolves recipients and sends a notification — with **no PHP** for the common case.

```yaml
x-beam-notify:
  # recipients — declare any combination
  to:        ["ops@site.test", "{{ payload.email }}"]   # on-demand, mail-only
  to_roles:  [admin]                                     # membership-role members (models), full channels
  to_teams:  [acme-support]                              # team members by SLUG (models), full channels

  # channels — name strings; via() intersects them with the app's registered drivers
  channels:  [mail, database, central]

  # message — the generic renderer (logic-less {{ path }} interpolation, NOT Blade)
  subject:   "New {{ schema.title }} submission"
  template:  "{{ payload.name }} wrote: {{ payload.message }}"

  # ...OR a host-class override — when present, subject/template are ignored
  notification: App\Notifications\ContactReceived
```

## Recipient kinds

A key spelled `to` or `to_*` is a **recipient selector**. Each one is resolved by the *kind*
registered for it in `config('beam.notifications.recipient-kinds')` — a map of keyword key →
class-string. Everything else in the keyword (`channels`, `subject`, `template`, `notification`) is
message configuration.

| key | registered by | resolves to | channels |
|---|---|---|---|
| `to:` | this package | literal address(es) or a payload-ref (`{{ payload.email }}`) → on-demand mail | **mail-only** (no persistent Notifiable) |
| `to_roles:` | `splicewire/laravel-beam-accounts` when its memberships tables are present; `splicewire/laravel-beam-tenancy` when the host declares the teams estate absent (beam-facade 160) | membership role name(s) → member **models** | full channels **incl. the `database` inbox** |
| `to_teams:` | `splicewire/laravel-beam-accounts` when its memberships tables are present; `splicewire/laravel-beam-tenancy` when the host declares the teams estate absent (beam-facade 160) | team slug(s) → team-member **models** | full channels **incl. the `database` inbox** |

The channel constraint is structural: the in-app inbox (`database` channel) requires a persistent
`Notifiable`, so it is only reachable through `to_roles`/`to_teams`; `to:` is mail-only by
construction.

`to:` works standalone. `to_roles`/`to_teams` arrive with `splicewire/laravel-beam-accounts` (a
**soft** dependency) when its memberships tables are present, or with `splicewire/laravel-beam-tenancy`
when a host declares the teams estate absent (beam-facade 160). The selected package registers them
under the same config key and binds the `AccountsDirectory` port. Without that registration they are
simply unregistered — and an unregistered selector is a hard error, never a silent no-recipient send.

**A host can add its own kind.** Implement `Contracts\RecipientKind`, register it under
`beam.notifications.recipient-kinds.to_whatever`, and `to_whatever:` is authorable in a schema. No
package involved has to probe whether another is installed: an unregistered kind is an absent
config entry.

### Two terminals, and no third silent one

- A selector with **no registered kind** throws `UnresolvableRecipientKind` — a wiring fault.
- A selector whose kind resolves to **nobody** throws `NoRecipientsForKind` — a content fault. A
  notification with no recipient is a fault, not a no-op.

⚠️ **Behaviour change:** that second rule now covers `to:` as well. An address that interpolates to
nothing (`{{ payload.emial }}` — unknown paths render empty and never throw) used to be dropped, so
a typo mailed nobody and reported nothing. It throws now. See `CHANGELOG.md`.

## The `central` channel (relay) is NOT here

`central` is only a channel-**name** string a schema may list. This package ships no relay code.
A host that wants central delivery registers a custom channel in its own provider:

```php
Notification::extend('central', fn ($app) => new CentralRelayChannel(/* ... */));
```

On a headless beam that never loads that provider, `central` is unregistered, and the generic
notification's `via()` intersection drops it — the relay simply doesn't happen, no crash. In
Splicewire the `central` channel lives in `splicewire/laravel-satellite-*`.

## Delivery tracking — automatic, zero wiring

`rushing/laravel-notification-status` (a **soft** dependency) records every notification's
`pending`/`sent`/`failed`/`given_up` lifecycle by subscribing to Laravel's native notification
events. Because this package sends real Laravel notifications, status is recorded automatically —
there is no tracking code here to couple to.

## Trigger

Submission-only: `BeamSubmission::created`. Generalizing notify to the generation or manual-edit
populators is a future seam, not wired here.

## Templates are logic-less

`subject`/`template` use a `{{ dot.path }}` substitution over a fixed `{payload, schema,
submission}` context — **not Blade**, no code evaluation. The submission payload is untrusted
input, so a Blade directive or `{{ ... }}` stored in it is inert text. Unknown paths render empty.
A host that wants real templating uses the `notification:` override and owns its own view.

## Seams

The extension point is the **recipient-kind registry** above — you contribute a key, you do not
replace a mechanism. There is no rebindable `RecipientResolver` port; it was removed by beam-facade
100 after two years in which the accounts-aware rebinding it existed for was never written in either
package, and half the keyword threw at every host while two docblocks said it was one composer
require away. `DefaultRecipientResolver` is now a concrete dispatcher over registered kinds; a host
that needs different dispatch *policy* binds a subclass against the class.

Schema resolution is deliberately **not** a seam here. `RegistrySchemaResolver` is a concrete class
the listener depends on directly: it reads a snapshot frozen on the record (`schema` /
`meta.schema`), then falls back to beam-core's `SchemaTargetResolver` port by the record's
`schema_ref`. It carried an interface until beam-facade ticket 40, justified by a package that no
longer exists and never rebound by any host. A host needing different policy binds a subclass
against the class.

## Binding your own notification policy

Who may mark a stored notification read is decided by the Gate's `update` ability on
`Illuminate\Notifications\DatabaseNotification`. The package ships `StoredNotificationPolicy`, which admits only the
person a row is addressed to. It binds that policy **only when the Gate has none for the model** once the application
has booted. So your own policy wins whether you bind it with `Gate::policy()` in any provider, or map it with
`Gate::guessPolicyNamesUsing()`.

Your policy's `update` must keep this signature:

```php
public function update(?Authenticatable $actor, ?DatabaseNotification $notification = null): bool
```

It must also answer three calls:

1. **No notification argument.** `POST {notifications}/read-all` asks `update` of the model *class*, because it has
   no row (beam passes a class-string `abilityModel:` to the Gate, and the Gate drops it). Give the row parameter a
   default. Without one, the call throws `ArgumentCountError` and read-all answers 500.
2. **An unsaved instance** (`$notification->exists === false`). Frame's manifest asks whether the actor may press
   the per-row *Mark read* action before it has a row. Beam asks that with a fresh, unsaved `DatabaseNotification`.
   Answer it as the class-level question of clause 1, or the button never draws.
3. **A saved row.** Ownership is decided here. The mount always passes the real row.

Read-all marks only the requesting notifiable's own unread rows. It resolves them itself and refuses an actor it
cannot place, so admitting clauses 1 and 2 for any signed-in actor (as the shipped policy does) widens nothing.

## Registries

This package declares one registry:

- [`beam.notifications.recipient-kinds`](docs/registries/beam.notifications.recipient-kinds.mdx): the
  recipient kinds behind each `to` / `to_*` selector, described above.

It registers into four registries `splicewire/laravel-beam` owns:

- [`beam.install.steps`](https://github.com/splicewire/laravel-beam/blob/main/docs/registries/beam.install.steps.mdx):
  the install step that publishes this package's config and the `rushing/laravel-notification-status` config and
  migrations.
- [`beam.doctor.audits`](https://github.com/splicewire/laravel-beam/blob/main/docs/registries/beam.doctor.audits.mdx):
  the audit of the package's own published migrations.
- [`beam.particle.resources`](https://github.com/splicewire/laravel-beam/blob/main/docs/registries/beam.particle.resources.mdx):
  the read-only `notification-statuses` resource over the delivery ledger, labelled "Notification deliveries".
- [`beam.particle.operations`](https://github.com/splicewire/laravel-beam/blob/main/docs/registries/beam.particle.operations.mdx):
  its `replay` operation.

Both particles are declared at boot; the routes are mounted only when the host calls `Resources::register()`.
The package also exports its own root (ADR-0243): `Routing\NotificationsRoutes::mount()` registers the same routes
under `beam.notifications.api_root` (default `beam/notifications`), with names starting `beam.notifications.`. Call
it inside the same authenticated tenant group; the legacy mount stays beside it until ticket 16 of owner-review-20261112.

## Config

`config/beam/notifications.php`, read as `config('beam.notifications.*')` — `listen` (master
trigger switch), `default_channels`, `recipient-kinds` (above) and `resources` (the delivery-ledger
particle surface).
