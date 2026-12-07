# Changelog — splicewire/laravel-beam-notifications

## Unreleased

- Updated `UnresolvableRecipientKind` guidance to name `splicewire/laravel-beam-tenancy` when a host declares the teams estate absent (beam-facade 160).

### The ledger is labelled "Notification deliveries"

The `notification-statuses` resource was labelled "Deliveries" (singular "Delivery"), which named neither the row's
unit nor which kind of delivery, and collided with beam core's webhook delivery history (`HookDeliveries…`). It is
now "Notification deliveries" / "Notification delivery" (owner-review-20261102 K-15). The key, the URL and the
permission names are unchanged. The label is display text, but it is also the noun of tower's connected-site
permission labels, so a captured fixture that recorded "Deliveries — View" reads "Notification deliveries — View"
after a re-capture.

### The Notification deliveries list names each row in words: `NotificationStatusData::$label`

The ledger's "Notification" column showed `notificationType`, a class name such as
`Splicewire\Beam\Notifications\Notifications\BeamNotification` (owner re-walk WS-08). Each row now
carries a `label`, and the column reads it. A generic form notification is named by the subject its
`x-beam-notify` declared, rendered as the recipient read it ("New access request"); without a subject,
by the form's title ("New submission: Request access"). Any other notification gets its short name in
words (`ResetPassword` reads "Reset password"). The stored instance is read with
`allowed_classes => false`, so naming a row wakes nothing it stored. `notificationType` stays on the
wire, but it is no longer a list column.

A declared subject is rendered over the context the notification was stored with, so a subject that
interpolates the payload (`New access request from {{ payload.name }}`) puts that lead's name on the
Notification deliveries list, in `label`, for everyone who may read the ledger. The serialized instance still never
travels; the label carries only what the subject spells out. A subject that must stay off the list
should not interpolate the payload.

### ⚠️ Behaviour change — a `to:` address that resolves to nothing now throws

`DefaultRecipientResolver` used to drop an address that came back empty (`$address !== ''`).
Composed with `Interpolator` — whose context is fixed at `{payload, schema, submission}` and which
renders an unknown path **empty and never throws** — that meant a mistyped `{{ payload.emial }}`
mailed nobody, reported nothing, and returned successfully. It now throws `NoRecipientsForKind`,
which the notify listener reports at its one boundary rather than turning into a 500.

**This affects every host with a `to:` key.** Measured across the estate on 2026-08-27 before
landing it: nine live schemas declare `to:`, eight of them a literal address, and the only
interpolated one (`schemastud`'s feedback intake, `{{ payload.email }}`) interpolates a **required**
property — so no host's current traffic reaches the new throw. A schema that interpolates an
**optional** field into `to:` will now fail loudly where it previously mailed nobody quietly; give
it a literal fallback or drop the selector.

Same ruling for the other selectors: a registered kind that resolves to nobody (`to_roles: [admin]`
with no admin) throws rather than sending nothing. beam-facade 100 D3.

### The rebindable `RecipientResolver` port is removed; recipient KINDS are the extension point

`Contracts\RecipientResolver` is deleted. Recipient selectors are now resolved through
`config('beam.notifications.recipient-kinds')` — a popcorn `ConfigRegistry` of keyword key →
`Contracts\RecipientKind` class-string. This package registers `to`;
`splicewire/laravel-beam-accounts` appends `to_roles` / `to_teams`; a host may append its own.

`UnresolvableRecipientKind` is now literally a registry miss rather than a hardcoded guard on the
two key names — so an unregistered host selector is reported instead of silently ignored, and no
package probes whether another is installed.

Nothing in the estate implemented the removed port (measured 2026-08-24 and again 2026-08-26: zero
implementations outside this package, whose only non-default one was a test fixture), so the removal
breaks no known consumer. A host that had rebound it implements a kind instead.

### New: `Contracts\AccountsDirectory`

The port the accounts-shaped kinds resolve through — `membersOfRole()` / `membersOfTeam()`, in
notifiable terms only. Implemented and bound by `splicewire/laravel-beam-accounts`. No `User`,
`Role` or `Team` vocabulary crosses into this package.

### New dependency: `rushing/laravel-popcorn`

For the registry kernel. Previously present transitively via `splicewire/laravel-beam`; now
declared, because this package uses it directly.
