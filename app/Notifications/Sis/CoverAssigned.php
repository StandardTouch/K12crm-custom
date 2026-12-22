<?php

namespace App\Notifications\Sis;

use App\Models\Sis\CoverAssignment;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells a teacher they are covering a lesson. */
class CoverAssigned extends Notification
{
    use Queueable;

    public function __construct(private readonly CoverAssignment $cover) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('sis_timetable.cover_subject', ['date' => $this->date()]))
            ->line($this->line());
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'sis.cover_assigned',
            'date' => $this->date(),
            'period' => $this->cover->slot->period?->name,
            'class_group' => $this->cover->slot->classGroup?->name,
            'message' => $this->line(),
            'path' => '/attendance?date='.$this->date(),
        ];
    }

    private function date(): string
    {
        return \Illuminate\Support\Carbon::parse($this->cover->date)->toDateString();
    }

    private function line(): string
    {
        return __('sis_timetable.cover_line', [
            'date' => $this->date(), 'period' => $this->cover->slot->period?->name, 'group' => $this->cover->slot->classGroup?->name,
        ]);
    }
}
