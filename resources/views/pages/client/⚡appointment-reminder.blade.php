<?php

use App\Models\Appointment;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::guest')] #[Title('Appointment Reminder')] class extends Component
{
    #[Locked]
    public int $appointmentId;

    public function mount(Appointment $appointment): void
    {
        $this->appointmentId = $appointment->id;
    }

    #[Computed]
    public function appointment(): Appointment
    {
        return Appointment::query()
            ->with(['client', 'inquiry.services', 'assignedStaff'])
            ->findOrFail($this->appointmentId);
    }

    #[Computed]
    public function timeUntilAppointment(): string
    {
        $scheduledAt = $this->appointment->scheduledAt();

        if ($scheduledAt->isPast()) {
            return __('Scheduled time has passed');
        }

        return $scheduledAt->diffForHumans(now(), [
            'parts' => 2,
            'short' => false,
        ]);
    }

    public function statusPillClasses(string $status): string
    {
        return match ($status) {
            'pending' => 'bg-[#FFE000] text-zinc-950',
            'ongoing' => 'bg-sky-300/90 text-sky-950',
            'quoted' => 'bg-purple-200 text-purple-950',
            'completed' => 'bg-green-300/90 text-green-950',
            'cancelled' => 'bg-red-400 text-white',
            default => 'bg-zinc-200 text-zinc-800',
        };
    }
}; ?>

<div>
    {{-- Branded Hero Strip --}}
    <section class="relative overflow-hidden bg-zinc-950 text-white">
        <img
            src="{{ asset('images/hero-construction.jpg') }}"
            alt=""
            class="pointer-events-none absolute inset-0 h-full w-full object-cover object-center opacity-45"
        />
        <div class="pointer-events-none absolute inset-0 bg-gradient-to-r from-black/92 via-black/78 to-black/45"></div>
        <div class="pointer-events-none absolute left-0 top-0 h-20 w-20 -translate-x-10 -translate-y-10 rotate-45 bg-[#FFE000]"></div>

        <div class="relative mx-auto flex max-w-4xl flex-col justify-between gap-4 px-4 py-10 sm:flex-row sm:items-end sm:px-6 lg:px-8">
            <div>
                <p class="text-xs font-bold uppercase tracking-widest text-[#FFE000]">
                    {{ __('24-Hour Appointment Reminder') }}
                </p>
                <h1 class="mt-1.5 text-2xl font-extrabold tracking-tight text-white sm:text-3xl">
                    {{ __('Upcoming Visit — Appointment #:id', ['id' => $this->appointment->id]) }}
                </h1>
                <p class="mt-1 text-sm text-zinc-300">
                    {{ __('Please review your scheduled visit details below so our team can serve you smoothly.') }}
                </p>
            </div>

            <span class="inline-flex self-start rounded-full px-3.5 py-1 text-xs font-bold sm:self-auto {{ $this->statusPillClasses($this->appointment->status) }}">
                {{ ucfirst($this->appointment->status) }}
            </span>
        </div>
    </section>

    <section class="mx-auto max-w-4xl space-y-6 px-4 py-10 sm:px-6 lg:px-8">
        {{-- Upcoming Reminder Highlight --}}
        @if (in_array($this->appointment->status, App\Models\Appointment::ACTIVE_STATUSES, true))
            <div class="flex items-start gap-3.5 rounded-2xl border border-[#FFE000] bg-[#FFE000]/15 p-5 text-sm dark:border-[#FFE000]/50 dark:bg-[#FFE000]/10">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#FFE000] text-zinc-950">
                    <flux:icon.bell-alert class="size-5" />
                </div>
                <div>
                    <p class="font-bold text-zinc-950 dark:text-white">
                        {{ __('Your appointment is scheduled :time.', ['time' => $this->timeUntilAppointment]) }}
                    </p>
                    <p class="mt-1 text-xs leading-relaxed text-zinc-700 dark:text-zinc-300">
                        {{ __('Online editing, rescheduling, and cancellation close 24 hours before your scheduled appointment. Please contact our team directly for urgent changes.') }}
                    </p>
                </div>
            </div>
        @else
            <div class="flex items-start gap-3 rounded-2xl border border-zinc-200 bg-white p-5 text-sm text-zinc-700 shadow-xs dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300">
                <flux:icon.information-circle class="mt-0.5 size-5 shrink-0 text-zinc-500" />
                <p>
                    {{ __('This appointment is currently marked as :status.', ['status' => $this->appointment->status]) }}
                </p>
            </div>
        @endif

        {{-- Schedule & Client Info Card --}}
        <div class="rounded-2xl border border-zinc-200/90 bg-white p-6 shadow-xs sm:p-8 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex flex-col justify-between gap-3 border-b border-zinc-100 pb-5 sm:flex-row sm:items-center dark:border-zinc-800">
                <div>
                    <h2 class="text-lg font-bold text-zinc-950 dark:text-white">{{ __('Appointment Summary') }}</h2>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                        {{ __('Confirmed details for your JG-Nora Builders visit') }}
                    </p>
                </div>

                @if ($this->appointment->inquiry)
                    <a
                        href="{{ $this->appointment->inquiry->manageUrl($this->appointment) }}"
                        class="inline-flex items-center gap-1.5 self-start rounded-xl border border-zinc-300 px-3.5 py-2 text-xs font-semibold text-zinc-900 transition hover:border-zinc-950 sm:self-auto dark:border-zinc-700 dark:text-white dark:hover:border-[#FFE000]"
                    >
                        <span>{{ __('View Full Inquiry Page') }}</span>
                        <flux:icon.arrow-right class="size-3.5" />
                    </a>
                @endif
            </div>

            <dl class="mt-6 grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                <div class="rounded-xl bg-zinc-50 p-4 dark:bg-zinc-800/60">
                    <dt class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Date') }}</dt>
                    <dd class="mt-1 font-bold text-zinc-950 dark:text-white">
                        {{ $this->appointment->scheduled_date->format('l, F j, Y') }}
                    </dd>
                </div>

                <div class="rounded-xl bg-zinc-50 p-4 dark:bg-zinc-800/60">
                    <dt class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Time Window') }}</dt>
                    <dd class="mt-1 font-bold text-zinc-950 dark:text-white">
                        {{ $this->appointment->formattedTimeRange() }}
                    </dd>
                </div>

                <div class="rounded-xl bg-zinc-50 p-4 dark:bg-zinc-800/60">
                    <dt class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Client') }}</dt>
                    <dd class="mt-1 font-semibold text-zinc-950 dark:text-white">
                        {{ $this->appointment->client?->name ?? '—' }}
                    </dd>
                    <dd class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                        {{ collect([$this->appointment->client?->phone, $this->appointment->client?->email])->filter()->join(' • ') }}
                    </dd>
                </div>

                <div class="rounded-xl bg-zinc-50 p-4 dark:bg-zinc-800/60">
                    <dt class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Assigned Technician') }}</dt>
                    <dd class="mt-1 font-semibold text-zinc-950 dark:text-white">
                        {{ $this->appointment->clientVisibleStaffName() ?? __('To be confirmed upon dispatch') }}
                    </dd>
                </div>

                <div class="rounded-xl bg-zinc-50 p-4 sm:col-span-2 dark:bg-zinc-800/60">
                    <dt class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Site / Client Address') }}</dt>
                    <dd class="mt-1 text-zinc-800 dark:text-zinc-200">
                        {{ $this->appointment->client?->address ?? '—' }}
                    </dd>
                </div>
            </dl>

            @if ($this->appointment->inquiry)
                <div class="mt-6 border-t border-zinc-100 pt-6 dark:border-zinc-800">
                    <p class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                        {{ __('Services Requested') }}
                    </p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @forelse ($this->appointment->inquiry->services as $service)
                            <span
                                wire:key="reminder-service-{{ $service->id }}"
                                class="rounded-full bg-[#FFE000]/30 px-3 py-1 text-xs font-semibold text-zinc-900 dark:bg-[#FFE000]/20 dark:text-[#FFE000]"
                            >
                                {{ $service->service_name }}
                            </span>
                        @empty
                            <span class="text-xs text-zinc-500">—</span>
                        @endforelse
                    </div>

                    <p class="mt-5 text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">
                        {{ __('Job Description') }}
                    </p>
                    <p class="mt-2 rounded-xl border border-zinc-200 bg-zinc-50 p-4 text-sm leading-relaxed text-zinc-700 dark:border-zinc-800 dark:bg-zinc-800/60 dark:text-zinc-200">
                        {{ $this->appointment->inquiry->job_description }}
                    </p>
                </div>
            @endif
        </div>

        {{-- Urgent Contact Card --}}
        <div class="rounded-2xl border border-zinc-200/90 bg-white p-6 shadow-xs dark:border-zinc-800 dark:bg-zinc-900">
            <h3 class="text-sm font-bold text-zinc-950 dark:text-white">{{ __('Need Immediate Assistance?') }}</h3>
            <p class="mt-1 text-xs leading-relaxed text-zinc-600 dark:text-zinc-400">
                {{ __('For urgent last-minute updates within 24 hours of your visit, please contact our Morong office directly:') }}
            </p>
            <div class="mt-4 flex flex-wrap gap-4 text-xs font-medium text-zinc-800 dark:text-zinc-200">
                <span class="inline-flex items-center gap-1.5">
                    <flux:icon.phone class="size-4 text-[#D4A800]" />
                    <span>+63 912 345 6789</span>
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <flux:icon.envelope class="size-4 text-[#D4A800]" />
                    <span>jdnorabuilder@gmail.com</span>
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <flux:icon.map-pin class="size-4 text-[#D4A800]" />
                    <span>65 National Road, Morong, 1860 Rizal, Calabarzon</span>
                </span>
            </div>
        </div>
    </section>
</div>
