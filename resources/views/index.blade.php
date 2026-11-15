<x-layout>
    <x-page-heading>Inquiry Form</x-page-heading>
    <x-forms.form method="POST" action="/inquire">
        {{-- Personal information --}}
        <x-forms.input label="Full Name" name="name" placeholder="Juan Dela Cruz" />
        <x-forms.input label="Email" name="email" type="email" placeholder="juan@example.com" />
        <x-forms.input label="Phone" name="phone" placeholder="09XX XXX XXXX" />
        <x-forms.input label="Address" name="address" placeholder="Street, City" />

        <x-forms.divider />

        {{-- Services (multiple) --}}
        <div>
            <x-forms.label name="services" label="Services you need" />

            @foreach ($services as $service)
                <div>
                    <x-forms.checkbox :label="$service->service_name" name="services[]" value="{{ $service->id }}"
                        :checked="in_array($service->id, old('services', []))" />
                </div>
            @endforeach

            <x-forms.error name="services" />
        </div>

        <div>
            <x-forms.label name="describe" label="Please describe your inquiry:" />
            <textarea name="describe" id="describe" rows="4"
                class="w-full mt-1 rounded border px-3 py-2">{{ old('describe') }}</textarea>
            <x-forms.error name="describe" />
        </div>

        <x-forms.divider />

        {{-- Preferred date --}}
        <x-forms.input label="Select best date and time for your inquiry" name="first_choice_scheduled_at" type="datetime-local" />
        <x-forms.input label="Select second choice for date and time" name="second_choice_scheduled_at" type="datetime-local" />

        <x-forms.button>Submit Inquiry</x-forms.button>
    </x-forms.form>
</x-layout>