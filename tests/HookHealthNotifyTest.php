<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Splicewire\Beam\Data\MessageReferenceData;
use Splicewire\Beam\Events\BeamEventOccurred;
use Splicewire\Beam\Notifications\Data\StoredNotificationData;
use Splicewire\Beam\Notifications\Notifications\HookHealthNotification;
use Splicewire\Beam\Notifications\Recipients\RecipientKindRegistry;
use Splicewire\Beam\Notifications\Recipients\UnresolvableRecipientKind;
use Splicewire\Beam\Notifications\Tests\Fixtures\TeamMemberRecipientKind;
use Splicewire\Beam\Notifications\Tests\Fixtures\TeamMemberUser;

/**
 * Hook health reaches a person (api-surface-coherence 38; 12 §GAP option 3). laravel-beam announces
 * `hooks.disabled` / `hooks.verified` as a {@see BeamEventOccurred}; `NotifyOnHookHealth` sends the
 * {@see HookHealthNotification} to the recipients the host names under `beam.notifications.hook_health`:
 * mail in the recipient's language, and a `database` row that stores a kind and a message reference.
 *
 * The events are fired here exactly as `HookEmitter::emit()` dispatches them. The tenant boundary
 * (tenant B's owner is not told about tenant A's hook) is the host's test, because tenancy is the
 * host's: see splicewire-app `tests/Feature/HookHealthNotifyTenantScopeTest.php`.
 */
function announceHook(string $eventName, array $payload = []): void
{
    event(new BeamEventOccurred($eventName, null, $payload + [
        'hookId' => 'hook-1',
        'endpoint' => 'https://ops.example.test/hooks',
    ]));
}

it('sends nothing on a bare host: every hook_health selector is empty by default', function () {
    Notification::fake();

    announceHook('hooks.disabled', ['consecutiveFailures' => 5]);
    announceHook('hooks.verified');

    expect(config('beam.notifications.hook_health'))->toBe(['to' => [], 'to_roles' => [], 'to_teams' => []]);
    Notification::assertNothingSent();
});

it('tells the configured address when a hook disables, naming the endpoint and the failure count', function () {
    config()->set('beam.notifications.hook_health.to', ['ops@site.test']);
    Notification::fake();

    announceHook('hooks.disabled', ['consecutiveFailures' => 5]);

    Notification::assertSentOnDemand(HookHealthNotification::class, function (HookHealthNotification $n, array $channels, AnonymousNotifiable $notifiable) {
        $mail = $n->toMail($notifiable);

        return ($notifiable->routes['mail'] ?? null) === 'ops@site.test'
            && $mail->subject === 'Webhook disabled: https://ops.example.test/hooks'
            && str_contains(implode(' ', $mail->introLines), 'after 5 consecutive delivery failures')
            && $n->context['event'] === 'hooks.disabled'
            && $n->context['hook'] === ['id' => 'hook-1', 'endpoint' => 'https://ops.example.test/hooks'];
    });
});

it('tells the configured address when a hook verifies', function () {
    config()->set('beam.notifications.hook_health.to', ['ops@site.test']);
    Notification::fake();

    announceHook('hooks.verified');

    Notification::assertSentOnDemand(HookHealthNotification::class, fn (HookHealthNotification $n, array $c, AnonymousNotifiable $notifiable) => $n->toMail($notifiable)->subject === 'Webhook verified: https://ops.example.test/hooks');
});

it('ignores every other announced event', function () {
    config()->set('beam.notifications.hook_health.to', ['ops@site.test']);
    Notification::fake();

    announceHook('hooks.created');
    event(new BeamEventOccurred('orders.placed', null, ['id' => 1]));

    Notification::assertNothingSent();
});

it('resolves to_roles / to_teams through the recipient-kind registry', function () {
    Schema::create('test_users', function (Blueprint $table) {
        $table->uuid('id')->primary();
        $table->string('email');
        $table->string('role')->nullable();
        $table->string('team')->nullable();
    });

    app(RecipientKindRegistry::class)
        ->register('to_roles', TeamMemberRecipientKind::class)
        ->register('to_teams', TeamMemberRecipientKind::class);

    $owner = TeamMemberUser::create(['email' => 'o@site.test', 'role' => 'owner']);
    $oncall = TeamMemberUser::create(['email' => 'c@site.test', 'team' => 'on-call']);
    $reader = TeamMemberUser::create(['email' => 'r@site.test', 'role' => 'reader']);

    config()->set('beam.notifications.hook_health', ['to' => [], 'to_roles' => ['owner'], 'to_teams' => ['on-call']]);
    Notification::fake();

    announceHook('hooks.disabled', ['consecutiveFailures' => 5]);

    Notification::assertSentTo($owner, HookHealthNotification::class);
    Notification::assertSentTo($oncall, HookHealthNotification::class);
    Notification::assertNotSentTo($reader, HookHealthNotification::class);
});

it('reports a misconfigured selector and never fails the job that announced the transition', function () {
    // to_roles with no kind registered (no beam-accounts) is a registry miss: reported, swallowed.
    config()->set('beam.notifications.hook_health.to_roles', ['owner']);
    Exceptions::fake();
    Notification::fake();

    announceHook('hooks.disabled', ['consecutiveFailures' => 5]);

    Exceptions::assertReported(UnresolvableRecipientKind::class);
    Notification::assertNothingSent();
});

/**
 * The row the `database` channel stores for one announced hook event: the channel stores `toArray()`, since the
 * notification declares no `toDatabase()`.
 *
 * @return array<string, mixed>
 */
function storedHookHealthRow(string $eventName, array $payload = []): array
{
    config()->set('beam.notifications.hook_health.to', ['ops@site.test']);
    Notification::fake();

    announceHook($eventName, $payload);

    $row = null;
    Notification::assertSentOnDemand(HookHealthNotification::class, function (HookHealthNotification $n, array $c, AnonymousNotifiable $notifiable) use (&$row): bool {
        $row = $n->toArray($notifiable);

        return true;
    });

    return $row;
}

it('stores a kind and a message reference on the database row, and no English sentence', function () {
    $row = storedHookHealthRow('hooks.disabled', ['consecutiveFailures' => 5]);

    // Exactly these two keys: no subject, body or message, so nothing English is stored.
    expect($row)->toBe([
        'kind' => 'hook_health.disabled',
        'messageReference' => [
            'version' => 1,
            'key' => 'beam-notifications::messages.hook_health.disabled.body',
            'parameters' => ['endpoint' => 'https://ops.example.test/hooks', 'failures' => 5],
            'default' => 'The webhook to :endpoint was disabled after :failures consecutive delivery failures. Fix the endpoint, then reset the hook to resume delivery.',
            'count' => null,
        ],
    ]);
    expect(MessageReferenceData::fromProperties($row['messageReference']))->not->toBeNull();

    expect(storedHookHealthRow('hooks.verified'))->toBe([
        'kind' => 'hook_health.verified',
        'messageReference' => [
            'version' => 1,
            'key' => 'beam-notifications::messages.hook_health.verified.body',
            'parameters' => ['endpoint' => 'https://ops.example.test/hooks'],
            'default' => 'The webhook to :endpoint answered its verification ping and is now verified.',
            'count' => null,
        ],
    ]);
});

it('reads the stored row back in the reader\'s language through the notifications resource', function () {
    $stored = fn (array $row) => (new DatabaseNotification)->forceFill(['id' => 'n-1', 'data' => $row]);
    $disabled = storedHookHealthRow('hooks.disabled', ['consecutiveFailures' => 5]);

    $read = StoredNotificationData::project($stored($disabled));
    expect($read->kind)->toBe('hook_health.disabled')
        ->and($read->text)->toBe('The webhook to https://ops.example.test/hooks was disabled after 5 consecutive delivery failures. Fix the endpoint, then reset the hook to resume delivery.');

    // A reader in another language gets their catalog's line from the same stored reference.
    app('translator')->addLines(['messages.hook_health.verified.body' => 'Der Webhook an :endpoint ist jetzt verifiziert.'], 'de', 'beam-notifications');
    $verified = storedHookHealthRow('hooks.verified');
    app()->setLocale('de');

    expect(StoredNotificationData::project($stored($verified))->text)->toBe('Der Webhook an https://ops.example.test/hooks ist jetzt verifiziert.');
});

it('still notifies when the persisted-particle listen switch is off', function () {
    // `listen` is read at boot, so the app is rebuilt with it off; hook_health is read when the event fires.
    $this->bootConfig = ['beam.notifications.listen' => false];
    $this->refreshApplication();
    config()->set('beam.notifications.hook_health.to', ['ops@site.test']);
    Notification::fake();

    announceHook('hooks.disabled', ['consecutiveFailures' => 5]);

    expect(config('beam.notifications.listen'))->toBeFalse();
    Notification::assertSentOnDemand(HookHealthNotification::class, fn (HookHealthNotification $n, array $c, AnonymousNotifiable $notifiable) => ($notifiable->routes['mail'] ?? null) === 'ops@site.test');
});
