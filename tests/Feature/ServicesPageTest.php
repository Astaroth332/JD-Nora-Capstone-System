<?php

use App\Models\Service;

use function Pest\Laravel\get;

test('services page displays active services with their long descriptions and image paths', function () {
    Service::factory()->create([
        'service_name' => 'Solar Installation',
        'short_description' => 'Short solar summary.',
        'long_description' => 'Detailed residential and commercial solar panel installation, commissioning, and maintenance.',
        'is_active' => true,
        'image_path' => 'images/services/solar-installation.jpg',
    ]);

    Service::factory()->create([
        'service_name' => 'Archived Service',
        'short_description' => 'Hidden short summary.',
        'long_description' => 'Should not appear on public page.',
        'is_active' => false,
        'image_path' => 'images/services/archived.jpg',
    ]);

    get(route('services.index'))
        ->assertOk()
        ->assertSee('Solar Installation')
        ->assertSee('Detailed residential and commercial solar panel installation, commissioning, and maintenance.')
        ->assertDontSee('Short solar summary.')
        ->assertSee('images/services/solar-installation.jpg')
        ->assertDontSee('Archived Service');
});

test('homepage displays active services from the database using short_description', function () {
    Service::factory()->create([
        'service_name' => 'Electrical Services',
        'short_description' => 'Wiring, panel boards, lighting, and power outlet installation.',
        'long_description' => 'Full multi-paragraph electrical engineering scope that belongs on the dedicated services page.',
        'is_active' => true,
        'image_path' => 'images/services/electrical-services.jpg',
    ]);

    Service::factory()->create([
        'service_name' => 'Inactive Service',
        'short_description' => 'Should stay hidden on homepage.',
        'is_active' => false,
    ]);

    get(route('home'))
        ->assertOk()
        ->assertSee('Electrical Services')
        ->assertSee('Wiring, panel boards, lighting, and power outlet installation.')
        ->assertSee('images/services/electrical-services.jpg')
        ->assertDontSee('Full multi-paragraph electrical engineering scope that belongs on the dedicated services page.')
        ->assertDontSee('Inactive Service');
});
