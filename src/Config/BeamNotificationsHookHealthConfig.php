<?php

namespace Splicewire\Beam\Notifications\Config;

use Schemastud\DataSchemas\Attributes\ArrayItems;
use Schemastud\DataSchemas\Attributes\Description;
use Schemastud\DataSchemas\Attributes\Title;
use Spatie\LaravelData\Data;
use Splicewire\Beam\Config\Attributes\ConfigKey;

/**
 * `beam.notifications /hook_health` (nested in {@see BeamNotificationsSection}): who a person-facing
 * notification reaches when a webhook subscription auto-disables (`hooks.disabled`) or verifies
 * (`hooks.verified`). The selectors are the `x-beam-notify` recipient keys verbatim, resolved through
 * the same recipient-kind registry, so `to_roles` / `to_teams` need beam-accounts (or a host kind).
 * All empty by default: a bare host sends nothing.
 */
class BeamNotificationsHookHealthConfig extends Data
{
    public function __construct(
        #[Title('To'), Description('Literal addresses (or `{{ path }}` refs into the event context) notified when a hook disables or verifies. Empty sends to no address.'), ConfigKey, ArrayItems('string')]
        public array $to,
        #[Title('To roles'), Description('Membership roles notified when a hook disables or verifies, resolved by the registered `to_roles` kind (beam-accounts) in the tenant the hook belongs to. Empty selects no role.'), ConfigKey, ArrayItems('string')]
        public array $to_roles,
        #[Title('To teams'), Description('Teams notified when a hook disables or verifies, resolved by the registered `to_teams` kind (beam-accounts). Empty selects no team.'), ConfigKey, ArrayItems('string')]
        public array $to_teams,
    ) {
    }
}
