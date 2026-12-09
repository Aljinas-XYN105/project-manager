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

        // Send all reports to every active admin.
        $admins = User::role('admin')->where('is_active', true)->get();

        if ($admins->isEmpty()) {
            $this->warn('No active admin users found — nobody to send the digest to.');
            return self::SUCCESS;
        }

        $allReports = collect($reports);
        $sent = 0;

        foreach ($admins as $admin) {
            if (! $admin->email) {
                $this->warn("Skipping {$admin->name}: no email address.");
                continue;
            }

            try {
                Mail::to($admin->email, $admin->name)
                    ->send(new DailyReportDigest($admin, $allReports, $date));

                $this->info("Sent digest to {$admin->name} ({$admin->email}) — {$allReports->count()} report(s).");
                $sent++;
            } catch (\Throwable $e) {
                $this->error("Failed to send to {$admin->name}: {$e->getMessage()}");
            }
        }

        $this->info("Done. Sent {$sent} digest email(s) for {$date->toDateString()}.");
        return self::SUCCESS;
    }
}
