<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

class DailyReportDigest extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public string $dateLabel;

    public function __construct(
        public readonly User $manager,
        public readonly Collection $reports,
        public readonly Carbon $date,
    ) {
        $this->dateLabel = $date->format('l, F j, Y');
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Daily Report Digest — {$this->dateLabel}",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.daily-report-digest',
            with: [
                'manager'   => $this->manager,
                'reports'   => $this->reports,
                'dateLabel' => $this->dateLabel,
            ],
        );
    }
}
