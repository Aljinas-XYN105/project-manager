<?php

namespace App\Console\Commands;

use App\Mail\DailyReportDigest;
use App\Models\DailyReport;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

class SendDailyReportDigests extends Command
{
    protected $signature   = 'daily-reports:send-digests {--date= : Date to send for (default: today, YYYY-MM-DD)}';
    protected $description = 'Email each manager a digest of their direct reports\' submitted daily reports';

    public function handle(): int
    {
        $date = $this->option('date')
            ? Carbon::parse($this->option('date'))
            : Carbon::today();

        $reports = DailyReport::with(['user.manager', 'reportTasks.task'])
            ->whereDate('report_date', $date)
            ->get();

        if ($reports->isEmpty()) {
            $this->info("No reports submitted for {$date->toDateString()}.");
            return self::SUCCESS;
        }

        // Group reports by their manager. Reports from users with no manager
        // fall back to any active admin.
        $fallbackAdmins = User::role('admin')->where('is_active', true)->get();

        $byManager = [];

        foreach ($reports as $report) {
            $manager = $report->user?->manager;

            if (! $manager) {
                // Send to all admins as fallback
                foreach ($fallbackAdmins as $admin) {
                    $byManager[$admin->id]['manager'] = $admin;
                    $byManager[$admin->id]['reports'][] = $report;
                }
            } else {
                $byManager[$manager->id]['manager'] = $manager;
                $byManager[$manager->id]['reports'][] = $report;
            }
        }

        $sent = 0;
        foreach ($byManager as $group) {
            /** @var User $manager */
            $manager       = $group['manager'];
            $managerReports = collect($group['reports']);

            if (! $manager->email) {
                $this->warn("Skipping {$manager->name}: no email address.");
                continue;
            }

            try {
                Mail::to($manager->email, $manager->name)
                    ->send(new DailyReportDigest($manager, $managerReports, $date));

                $this->info("Sent digest to {$manager->name} ({$manager->email}) — {$managerReports->count()} report(s).");
                $sent++;
            } catch (\Throwable $e) {
                $this->error("Failed to send to {$manager->name}: {$e->getMessage()}");
            }
        }

        $this->info("Done. Sent {$sent} digest email(s) for {$date->toDateString()}.");
        return self::SUCCESS;
    }
}
