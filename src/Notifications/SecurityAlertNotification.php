<?php

namespace Datalogix\GuardianNotifications\Notifications;

use Datalogix\Guardian\Contracts\SecurityEventType;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

class SecurityAlertNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, string|int>  $details  The placeholders of the lines, like `provider` or `count`,
     *                                              and where it happened: `time`, `ip` and `device`.
     * @param  string|null  $forgotPasswordUrl  Where to recover the account, when the fortress has the page.
     * @param  array{label: string, url: string}|null  $action  The button of the e-mail, in place of resetting the password.
     */
    public function __construct(
        public readonly SecurityEventType $event,
        public readonly array $details = [],
        public readonly ?string $forgotPasswordUrl = null,
        public readonly ?array $action = null,
    ) {
        $this->locale(app()->getLocale());
        $this->onConnection(config('guardian.queues.mail.connection'));
        $this->onQueue(config('guardian.queues.mail.queue'));
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject($this->subject())
            ->greeting(__('Hello!'));

        foreach ([...$this->lines(), ...$this->contextLines()] as $line) {
            $message->line($line);
        }

        if ($this->event->isCausedByTheApplication()) {
            return $message;
        }

        if (! $this->event->isUndoneByResettingThePassword()) {
            return $message->line(__("If you didn't do this, contact us right away."));
        }

        $message->line(__("If you didn't do this, reset your password right away and contact us."));

        if ($this->action !== null) {
            return $message->action($this->action['label'], $this->action['url']);
        }

        return $this->forgotPasswordUrl !== null
            ? $message->action(__('Reset password'), $this->forgotPasswordUrl)
            : $message;
    }

    protected function subject(): string
    {
        return $this->event->label();
    }

    /**
     * @return array<int, string>
     */
    protected function lines(): array
    {
        return $this->event->lines($this->details);
    }

    /**
     * @return array<int, string>
     */
    protected function contextLines(): array
    {
        $lines = [];

        if (filled($this->details['time'] ?? null)) {
            $time = Carbon::parse($this->details['time'])
                ->setTimezone(config('app.timezone'))
                ->locale((string) ($this->locale ?? app()->getLocale()));
            $lines[] = __('When: :time', ['time' => $time->isoFormat('LLL z')]);
        }

        if (filled($this->details['ip'] ?? null)) {
            $lines[] = __('IP address: :ip', ['ip' => $this->details['ip']]);
        }

        if (filled($this->details['device'] ?? null)) {
            $lines[] = __('Device: :device', ['device' => $this->details['device']]);
        }

        return $lines;
    }
}
