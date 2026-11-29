<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * A Personal Care reminder push (D-075): a vitamin dose, a routine, or the daily
 * low-stock / expiring alert. It stays on screen until handled and vibrates.
 * Doses and routines carry Done / Snooze buttons (Android shows them; iPhone
 * doesn't), whose signed URLs the service worker calls. Tapping opens Today.
 */
class CareReminder extends Notification
{
    public function __construct(
        public string $title,
        public string $body,
        public string $tag,
        public ?string $doneUrl = null,
        public ?string $snoozeUrl = null,
    ) {}

    /**
     * @return list<class-string>
     */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        $message = (new WebPushMessage)
            ->title($this->title)
            ->body($this->body)
            ->icon('/icons/icon-192.png')
            ->badge('/icons/icon-192.png')
            ->tag($this->tag)
            ->renotify()
            ->requireInteraction()
            ->vibrate([300, 150, 300])
            ->data(array_filter([
                'url' => '/today',
                'done_url' => $this->doneUrl,
                'snooze_url' => $this->snoozeUrl,
            ]))
            ->options(['TTL' => 3600, 'urgency' => 'high']);

        if ($this->doneUrl !== null && $this->snoozeUrl !== null) {
            $message->action(__('Done'), 'done')->action(__('Snooze 10 min'), 'snooze');
        }

        return $message;
    }
}
