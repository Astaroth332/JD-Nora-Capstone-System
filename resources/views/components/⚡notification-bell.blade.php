<?php

use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\DatabaseNotificationCollection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    #[Computed]
    public function unreadCount(): int
    {
        $user = Auth::user();

        if ($user === null) {
            return 0;
        }

        return $user->unreadNotifications()->count();
    }

    /**
     * @return DatabaseNotificationCollection<int, DatabaseNotification>
     */
    #[Computed]
    public function notifications(): DatabaseNotificationCollection
    {
        $user = Auth::user();

        if ($user === null) {
            return new DatabaseNotificationCollection;
        }

        return $user->notifications()
            ->latest()
            ->limit(10)
            ->get();
    }

    public function markAsRead(string $notificationId): void
    {
        $user = Auth::user();

        if ($user === null) {
            return;
        }

        $notification = $user->notifications()->whereKey($notificationId)->first();

        if ($notification !== null && $notification->read_at === null) {
            $notification->markAsRead();
        }

        unset($this->unreadCount, $this->notifications);
    }

    public function markAllAsRead(): void
    {
        $user = Auth::user();

        if ($user === null) {
            return;
        }

        $user->unreadNotifications()->update(['read_at' => now()]);

        unset($this->unreadCount, $this->notifications);
    }
}; ?>

<flux:dropdown position="bottom" align="end">
    <button
        type="button"
        data-test="notification-bell-button"
        aria-label="{{ __('Notifications') }}"
        class="relative inline-flex size-9 cursor-pointer items-center justify-center rounded-lg text-zinc-600 transition hover:bg-zinc-100 hover:text-zinc-950 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-white"
    >
        <flux:icon.bell class="size-5" />

        @if ($this->unreadCount > 0)
            <span
                data-test="notification-unread-badge"
                class="absolute -right-0.5 -top-0.5 inline-flex min-w-[18px] items-center justify-center rounded-full bg-[#FFE000] px-1 text-[10px] font-bold leading-4 text-zinc-950 shadow-xs"
            >
                {{ $this->unreadCount > 99 ? '99+' : $this->unreadCount }}
            </span>
        @endif
    </button>

    <flux:menu class="w-80 sm:w-96">
        <div class="flex items-center justify-between px-3 py-2">
            <div>
                <p class="text-sm font-bold text-zinc-950 dark:text-white">{{ __('Notifications') }}</p>
                <p class="text-[11px] text-zinc-500 dark:text-zinc-400">
                    {{ trans_choice(':count unread update|:count unread updates', $this->unreadCount, ['count' => $this->unreadCount]) }}
                </p>
            </div>

            @if ($this->unreadCount > 0)
                <button
                    type="button"
                    wire:click="markAllAsRead"
                    data-test="mark-all-notifications-read"
                    class="cursor-pointer rounded-md px-2 py-1 text-xs font-semibold text-zinc-700 transition hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800"
                >
                    {{ __('Mark all read') }}
                </button>
            @endif
        </div>

        <flux:menu.separator />

        <div class="max-h-80 divide-y divide-zinc-100 overflow-y-auto dark:divide-zinc-800">
            @forelse ($this->notifications as $notification)
                @php($data = $notification->data)
                <div
                    wire:key="header-notification-{{ $notification->id }}"
                    @class([
                        'flex items-start justify-between gap-2.5 px-3 py-2.5 text-xs transition',
                        'bg-[#FFE000]/10 dark:bg-[#FFE000]/5' => $notification->read_at === null,
                    ])
                >
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-1.5">
                            @if ($notification->read_at === null)
                                <span class="size-1.5 shrink-0 rounded-full bg-[#FFE000]"></span>
                            @endif
                            <p class="truncate font-bold text-zinc-950 dark:text-white">
                                {{ $data['title'] ?? __('Booking Update') }}
                            </p>
                        </div>
                        <p class="mt-0.5 leading-relaxed text-zinc-600 dark:text-zinc-300">
                            {{ $data['message'] ?? '' }}
                        </p>
                        <p class="mt-1 text-[10px] text-zinc-400 dark:text-zinc-500">
                            {{ $notification->created_at?->diffForHumans() }}
                        </p>
                    </div>

                    @if ($notification->read_at === null)
                        <button
                            type="button"
                            wire:click="markAsRead('{{ $notification->id }}')"
                            data-test="mark-notification-read-{{ $notification->id }}"
                            class="shrink-0 cursor-pointer rounded-md border border-zinc-200 px-2 py-0.5 text-[10px] font-semibold text-zinc-700 hover:border-zinc-400 dark:border-zinc-700 dark:text-zinc-300"
                        >
                            {{ __('Read') }}
                        </button>
                    @endif
                </div>
            @empty
                <div class="px-4 py-8 text-center text-xs text-zinc-500 dark:text-zinc-400">
                    {{ __('No booking notifications yet.') }}
                </div>
            @endforelse
        </div>

        @can('manage-appointments')
            <flux:menu.separator />
            <flux:menu.item :href="route('appointments')" icon="calendar-days" wire:navigate>
                {{ __('Open Appointments') }}
            </flux:menu.item>
        @endcan

        @can('manage-staff-tasks')
            <flux:menu.separator />
            <flux:menu.item :href="route('tasks')" icon="clipboard-document-list" wire:navigate>
                {{ __('Open Task Management') }}
            </flux:menu.item>
        @endcan
    </flux:menu>
</flux:dropdown>
