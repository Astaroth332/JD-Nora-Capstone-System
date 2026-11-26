<x-layout>
    <x-page-heading>Choose New Dates</x-page-heading>

    {{-- Available slots --}}
    <div class="mb-6 rounded border p-4">
        <h3 class="font-semibold mb-2">Currently available times</h3>

        @if (count($availableSlots))
            <ul class="list-disc pl-5">
                @foreach ($availableSlots as $slot)
                    <li>
                        {{ $slot['datetime']->format('l, F j, Y') }}
                        &mdash; {{ ucfirst($slot['period']) }}
                        ({{ $slot['datetime']->format('g:i A') }})
                    </li>
                @endforeach
            </ul>
        @else
            <p>No available slots in the next 30 days. Please contact us directly.</p>
        @endif
    </div>

    {{-- Form --}}
    <x-forms.form action="{{ request()->fullUrl() }}" method="POST">
        <x-forms.input label="First choice date" name="first_date" type="date"
            min="{{ now()->addDay()->format('Y-m-d') }}" />
        <x-forms.input label="Second choice date" name="second_date" type="date"
            min="{{ now()->addDay()->format('Y-m-d') }}" />

        <div class="flex gap-4 mt-2">
            @foreach (['morning' => 'Morning', 'afternoon' => 'Afternoon', 'anytime' => 'Anytime'] as $value => $label)
                <label class="flex items-center gap-1">
                    <input type="radio" name="preferred_time" value="{{ $value }}"
                        {{ old('preferred_time', 'anytime') === $value ? 'checked' : '' }}>
                    {{ $label }}
                </label>
            @endforeach
        </div>

        <x-forms.button>Submit New Dates</x-forms.button>
    </x-forms.form>
</x-layout>