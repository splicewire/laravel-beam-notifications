<?php

namespace Splicewire\Beam\Notifications\Listeners;

use Splicewire\Beam\Events\BeamEventOccurred;
use Splicewire\Beam\Events\EventType;
use Splicewire\Beam\Events\HookEventRegistrar;
use Splicewire\Beam\Notifications\Notifications\HookHealthNotification;
use Splicewire\Beam\Notifications\Support\NotificationDispatcher;

/**
 * Hook health reaches a person (api-surface-coherence 38; 12 §GAP option 3).
 *
 * `hooks.disabled` and `hooks.verified` are announced by laravel-beam's webhook job through
 * `HookEmitter::emit()`, which dispatches a {@see BeamEventOccurred} in-process before any hook
 * delivery. A hook subscribed to `hooks.disabled` is a different subscription than the one that
 * failed, but it must not be the ONLY channel: an operator whose one endpoint went down would hear
 * about it through that endpoint. So this listener sends a notification to whoever the host names
 * under `beam.notifications.hook_health`, through the same dispatcher and recipient-kind registry
 * as `x-beam-notify`.
 *
 * The event names are read from {@see HookEventRegistrar::types()}, beam's own catalog declaration,
 * rather than restated here, so a renamed event cannot silently stop notifying.
 *
 * Tenancy: `to_roles` / `to_teams` resolve through beam-accounts' directory, which reads memberships
 * in whatever tenant is initialized. The job that announces the event runs tenant-initialized on a
 * tenant hook (the host's queue tenancy bootstrapper), so the recipients are that tenant's. The host
 * pins this with its own cross-tenant test.
 *
 * Like {@see NotifyOnSubmission}, everything is reported and swallowed: a misconfigured recipient
 * must never fail the webhook job that announced the transition.
 */
class NotifyOnHookHealth
{
    /** The selector keys a host may set under `hook_health`, as x-beam-notify recipient keys. */
    public const Selectors = ['to', 'to_roles', 'to_teams'];

    public function __construct(
        protected NotificationDispatcher $dispatcher,
        protected HookEventRegistrar $hookEvents,
    ) {}

    public function handle(BeamEventOccurred $event): void
    {
        try {
            if (! in_array($event->eventName, $this->hookEventNames(), true)) {
                return;
            }

            $notify = $this->selectors();

            if ($notify === []) {
                return;
            }

            // The dispatcher's existing FQCN override: a product notice that stores a kind and a message
            // reference (AGENTS.md's producer rule), not the generic subject/body text.
            $notify['notification'] = HookHealthNotification::class;

            $this->dispatcher->dispatch(
                $notify,
                [
                    'event' => $event->eventName,
                    'payload' => $event->payload,
                    'hook' => [
                        'id' => $event->payload['hookId'] ?? $event->subject?->getKey(),
                        'endpoint' => $event->payload['endpoint'] ?? null,
                    ],
                ],
                (array) config('beam.notifications.default_channels', ['mail']),
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** @return list<string> */
    protected function hookEventNames(): array
    {
        return array_map(fn (EventType $type): string => $type->name, $this->hookEvents->types());
    }

    /**
     * The configured, non-empty selectors, keyed as x-beam-notify recipient keys.
     *
     * @return array<string, list<string>>
     */
    protected function selectors(): array
    {
        $config = (array) config('beam.notifications.hook_health', []);
        $notify = [];

        foreach (self::Selectors as $key) {
            $values = array_values(array_filter(
                (array) ($config[$key] ?? []),
                fn ($value): bool => is_string($value) && $value !== '',
            ));

            if ($values !== []) {
                $notify[$key] = $values;
            }
        }

        return $notify;
    }
}
