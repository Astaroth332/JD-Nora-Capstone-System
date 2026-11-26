<div class="mx-auto mb-6 max-w-7xl">
    <div class="relative overflow-hidden rounded-2xl bg-[#FFD800] shadow-xs">
        <img
            src="{{ asset('images/hero-construction.jpg') }}"
            alt=""
            class="pointer-events-none absolute inset-y-0 right-0 h-full w-3/5 object-cover object-center opacity-90"
        />
        <div class="pointer-events-none absolute inset-0 bg-gradient-to-r from-[#FFD800] via-[#FFE000]/92 to-[#FFD800]/15"></div>

        <div class="relative flex min-h-[112px] flex-col justify-center px-6 py-5 sm:px-8">
            <h1 class="text-2xl font-bold tracking-tight text-zinc-950 sm:text-3xl">
                {{ __('Settings') }}
            </h1>
            <p class="mt-1 max-w-xl text-sm text-zinc-900/85">
                {{ __('Manage your profile and account settings') }}
            </p>
        </div>
    </div>
</div>
