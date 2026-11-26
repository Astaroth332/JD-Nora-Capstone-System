<?php

namespace App\Console\Commands;

use App\Mail\AppointmentReminderMail;
use App\Models\Appointment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendAppointmentReminders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'appointments:send-reminders';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send 24-hour appointment reminder emails with a signed reminder link to clients';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $sentCount = 0;

        $candidates = Appointment::query()
            ->with(['client', 'inquiry.services', 'assignedStaff'])
            ->whereIn('status', Appointment::ACTIVE_STATUSES)
            ->whereNull('reminder_sent_at')
            ->whereDate('scheduled_date', '>=', now()->toDateString())
            ->whereDate('scheduled_date', '<=', now()->addDay()->toDateString())
            ->get();

        foreach ($candidates as $appointment) {
            if (! $appointment->isDueForReminder()) {
                continue;
            }

            $email = $appointment->client?->email;

            if (! $email) {
                continue;
            }

            $reminderUrl = $appointment->reminderUrl();

            try {
                Mail::to($email)->queue(new AppointmentReminderMail($appointment, $reminderUrl));

                $appointment->update(['reminder_sent_at' => now()]);
                $sentCount++;

                if (app()->isLocal()) {
                    Log::info("Client 24h reminder link (Appointment #{$appointment->id}): {$reminderUrl}");
                }
            } catch (\Throwable $e) {
                Log::error("24h appointment reminder failed for Appointment #{$appointment->id}: ".$e->getMessage());
            }
        }

        $this->info("Sent {$sentCount} appointment reminder(s).");

        return self::SUCCESS;
    }
}
