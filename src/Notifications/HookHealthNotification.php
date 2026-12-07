<?php

namespace Splicewire\Beam\Notifications\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Splicewire\Beam\Data\MessageReferenceData;

/**
 * The hook-health notice (api-surface-coherence 38): a webhook subscription disabled itself or verified.
 *
 * It is a product notification, so under this repo's producer rule (AGENTS.md, "What a `database`
 * notification stores") its `database` row stores a producer-owned `kind` and the sentence as a
 * `messageReference` in {@see MessageReferenceData::toProperties()}'s shape, and no English sentence. The
 * `notifications` resource renders the reference in each reader's language; the adapters for its keys are
 * registered by the package provider. Mail renders the same lang lines, in the notifiable's locale.
 *
 * It reaches the recipients through {@see \Splicewire\Beam\Notifications\Support\NotificationDispatcher}'s
 * existing `notification` FQCN override, so recipient resolution, `via()`'s channel intersection and delivery
 * tracking are the generic notification's, unchanged.
 */
class HookHealthNotification extends BeamNotification
{
    /** The lang group of every hook-health line, under this package's namespace. */
    public const LangGroup = 'beam-notifications::messages.hook_health';

    /**
     * The message-reference parameters each body line takes, as {@see \Splicewire\Beam\Localization\Presentation\MessagePresenters}
     * adapter schemas, keyed by the event's short name.
     */
    public const Parameters = [
        'disabled' => ['endpoint' => 'string', 'failures' => 'int'],
        'verified' => ['endpoint' => 'string'],
    ];

    /**
     * @param  array<string, mixed>  $context  The listener's {event, payload, hook} context.
     * @param  list<string>  $channels
     */
    public function __construct(array $context, array $channels)
    {
        parent::__construct($channels, null, null, $context);
    }

    /** The product key of an event's stored sentence (its body line). */
    public static function bodyKey(string $shortName): string
    {
        return self::LangGroup.'.'.$shortName.'.body';
    }

    /** `hook_health.disabled` / `hook_health.verified`: the stored, producer-owned kind. */
    public function kind(): string
    {
        return 'hook_health.'.$this->shortName();
    }

    public function reference(): MessageReferenceData
    {
        $key = self::bodyKey($this->shortName());

        // `default` is the original UNEXPANDED English template, so it is read without parameters.
        return MessageReferenceData::of($key, (string) __($key, [], 'en'), $this->parameters());
    }

    public function toMail(object $notifiable): MailMessage
    {
        $group = self::LangGroup.'.'.$this->shortName();

        return (new MailMessage)
            ->subject((string) __($group.'.subject', $this->parameters()))
            ->line((string) __($group.'.body', $this->parameters()));
    }

    /**
     * The `database` row: a kind and a message reference, and no English sentence.
     *
     * @return array{kind: string, messageReference: array<string, mixed>}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind(),
            'messageReference' => $this->reference()->toProperties(),
        ];
    }

    /** `hooks.disabled` -> `disabled`. The listener only builds this for a hook-health event. */
    protected function shortName(): string
    {
        $event = (string) ($this->context['event'] ?? '');
        $dot = strrpos($event, '.');

        return $dot === false ? $event : substr($event, $dot + 1);
    }

    /** @return array<string, string|int> */
    protected function parameters(): array
    {
        $parameters = ['endpoint' => (string) ($this->context['hook']['endpoint'] ?? '')];

        if ($this->shortName() === 'disabled') {
            $parameters['failures'] = (int) ($this->context['payload']['consecutiveFailures'] ?? 0);
        }

        return $parameters;
    }
}
