<?php

namespace Splicewire\Beam\Notifications\Recipients;

use RuntimeException;
use Splicewire\Beam\Notifications\Contracts\RecipientKind;

/**
 * Thrown when `x-beam-notify` declares a recipient selector no {@see RecipientKind} is registered for —
 * i.e. a MISS on {@see RecipientKindRegistry}.
 *
 * This used to be a hardcoded guard: `DefaultRecipientResolver` carried the literal list
 * `['to_roles', 'to_teams']` and threw on either, because those were the two keys the spec named and
 * nothing could resolve. That made the condition "a key beam-notifications has heard of and cannot
 * handle" — so a host's own selector was silently ignored rather than reported, and the two names had
 * to be kept in step with a package this one must not depend on.
 *
 * It is now the general condition: a key that is a selector by grammar (`to` / `to_*`) and has no entry
 * in the registry. A host with beam's memberships estate gets `to_roles` / `to_teams` from
 * `splicewire/laravel-beam-accounts`; a host that declares that estate absent gets them from
 * `splicewire/laravel-beam-tenancy`. The same kind classes serve both layouts, selected by the estate
 * declaration rather than by replacing a binding.
 *
 * Still a HARD error rather than a silent drop: a beam that asks to notify somebody it cannot identify
 * has a misconfiguration the operator must see, not a notification quietly sent nowhere.
 */
class UnresolvableRecipientKind extends RuntimeException
{
    /**
     * @param  list<string>  $registered  Every kind that IS registered, so the message can name the
     *                                    difference between "not installed" and "misspelled".
     */
    public static function forKey(string $key, array $registered = []): self
    {
        return new self(sprintf(
            'The `%s` recipient key of x-beam-notify has no registered recipient kind. Registered: %s. '
                .'Install splicewire/laravel-beam-accounts when beam memberships tables are present, or '
                .'splicewire/laravel-beam-tenancy when the host declares that estate absent for '
                .'`to_roles` / `to_teams`; register your own '
                .'kind under `beam.notifications.recipient-kinds.%s`, or remove `%s` from the keyword.',
            $key,
            $registered === [] ? '(none)' : implode(', ', $registered),
            $key,
            $key,
        ));
    }
}
