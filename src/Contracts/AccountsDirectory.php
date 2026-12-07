<?php

namespace Splicewire\Beam\Notifications\Contracts;

/**
 * The port through which a recipient kind asks "who holds this role / who is in this team", without
 * beam-notifications learning the host's account models or storage layout.
 *
 * The directory has two implementations selected by the host's teams-estate declaration (beam-facade
 * 160): beam-accounts serves hosts with its memberships tables; beam-tenancy serves hosts that declare
 * that estate absent and keep seats in the central `tenant_users` pivot. The port is a stable seam for
 * both layouts, not a temporary bridge to a flagship refactor. In particular, a foreign-pivot host
 * must not query beam-accounts' `Membership` model: those tables are absent there, and that query
 * throws rather than returning an empty result.
 *
 * The vocabulary is deliberately thin: a directory answers WHO, in notifiable terms, and nothing else.
 * No team model, role enum, or membership lifecycle crosses this boundary.
 *
 * ## Scope is the host's isolation boundary (100 D4, amended by 160)
 *
 * Where seats are stored in the connection, as beam memberships are, the scope remains that connection.
 * Where seats are stored centrally and keyed by tenant (`tenant_users`), the scope is the initialized
 * tenant; with no tenant initialized, the directory answers nobody. No acting user or ambient current-team
 * setting narrows or widens the result. An `in_team:` scope modifier remains a separate, unbuilt growth
 * path.
 *
 * The applicable package registers the directory and recipient kinds under the same estate predicate:
 * beam-accounts when its tables are present, beam-tenancy when they are declared absent. Neither package
 * needs beam-notifications to be installed for its provider to declare inert class-string config values.
 */
interface AccountsDirectory
{
    /**
     * Every notifiable member holding `$role` inside the host's isolation boundary.
     *
     * `$role` names the MEMBERSHIP vocabulary (`owner`, `admin`, `member` on day one), not an arbitrary
     * permission role — see beam-facade 156 for why: `syncRoles()` is replace-all, so a hand-assigned
     * extra permission role is silently wiped by the next membership write, and a `to_roles:` reading
     * those would work until someone edited a membership and then quietly stop.
     *
     * @return list<object> Notifiable models. Empty is a legitimate answer; the CALLER decides it is a
     *                      fault (100 D3), because only the caller knows a notification was pending.
     */
    public function membersOfRole(string $role): array;

    /**
     * Every notifiable member of the team named by `$team` — its slug, as authored in a schema.
     *
     * A slug rather than a key because the selector is written by hand into a JSON Schema that travels
     * between hosts; an auto-increment id in a schema document is unportable by construction. The slug
     * is globally unique (100 D5).
     *
     * @return list<object> Notifiable models. In a central tenant-seat store, only the initialized
     *                      tenant is searched; a different tenant's slug or no initialized tenant
     *                      returns an empty list. An implementation need not distinguish those cases.
     */
    public function membersOfTeam(string $team): array;
}
