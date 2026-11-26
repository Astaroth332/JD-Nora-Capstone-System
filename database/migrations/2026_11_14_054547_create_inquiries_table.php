<?php

use App\Models\Client;
use App\Models\Inquiry;
use App\Models\Service;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('inquiries', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Client::class);
            $table->text('job_description');
            $table->date('first_date_choice');
            $table->date('second_date_choice');
            $table->enum('preferred_time', ['morning', 'evening', 'anytime'])
                ->default('anytime');
            $table->enum('status', ['pending', 'ongoing', 'confirmed', 'quoted', 'cancelled', 'completed'])->default('pending');
            $table->timestamps();
        });

        Schema::create('inquiries_services', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Inquiry::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(Service::class)->constrained()->cascadeOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inquiries');
    }
};
