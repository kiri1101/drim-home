<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\PlanEndKind;
use App\Notifications\Concerns\NamesPlanEnd;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Collection;

class PlanEndingNotification extends QueuedNotification
{
    use NamesPlanEnd;

    public function __construct(
        public readonly PlanEndKind $kind,
        public readonly string $name,
        public readonly string $lastDay,
        public readonly string $onlineUntil,
        public readonly bool $hasEnded,
        public readonly int $daysLeft,
        public readonly int $live,
        public readonly int $limit,
        public readonly int $chosen,
        public readonly array $keptTitles,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->greeting(__('notifications.greeting', ['name' => $notifiable->first_name]));
        $ending = $this->planLine($this->hasEnded ? 'ended' : 'ending', $this->kind, $this->name, $this->lastDay);

        if ($this->live <= $this->limit) {
            return $message
                ->subject(__('notifications.plan_end.unchanged_subject'))
                ->line($ending.' '.trans_choice('notifications.plan_end.unchanged', $this->live));
        }

        if ($this->limit === 0) {
            return $message
                ->subject(__('notifications.plan_end.none_kept_subject'))
                ->line($this->schedule($ending));
        }

        $message = $this->daysLeft === 1 ? $this->lastCall($message) : $this->notice($message, $ending);

        return $message->action(__('notifications.plan_end.'.($this->hasChosen() ? 'change' : 'choose')), $this->page('/agent/annonces/garder'));
    }

    private function notice(MailMessage $message, string $ending): MailMessage
    {
        return $message
            ->subject($this->subject('choose_subject'))
            ->line($this->schedule($ending))
            ->line($this->hasChosen()
                ? __('notifications.plan_end.choice_saved', ['titles' => $this->titles()])
                : __('notifications.plan_end.days_left', ['days' => $this->daysLeft]));
    }

    private function lastCall(MailMessage $message): MailMessage
    {
        $tomorrow = trans_choice('notifications.plan_end.tomorrow', $this->live - $this->limit, ['live' => $this->live]);
        $kept = __('notifications.plan_end.'.($this->chosen > 0 ? 'will_keep' : 'will_keep_unchosen'), ['titles' => $this->titles()]);

        return $message->subject($this->subject('last_call_subject'))->line("{$tomorrow} {$kept}");
    }

    private function hasChosen(): bool
    {
        return $this->chosen >= $this->limit;
    }

    private function subject(string $unchosen): string
    {
        return __('notifications.plan_end.'.($this->hasChosen() ? 'chosen_subject' : $unchosen));
    }

    private function schedule(string $ending): string
    {
        $online = trans_choice('notifications.plan_end.online_until', $this->live, ['date' => $this->day($this->onlineUntil)]);
        $allowed = trans_choice('notifications.plan_end.free_allows', $this->limit);

        return "{$ending} {$online}, {$allowed}";
    }

    private function titles(): string
    {
        return (new Collection($this->keptTitles))
            ->map(fn (string $title): string => "« {$title} »")
            ->join(', ', ' et ');
    }
}
