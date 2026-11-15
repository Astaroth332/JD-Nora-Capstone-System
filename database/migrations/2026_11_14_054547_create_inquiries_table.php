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
            $table->dateTime('first_date_time_choice');
            $table->dateTime('second_date_time_choice');
            $table->enum('status', ['new', 'pending', 'contacted', 'quoted', 'closed'])->default('new');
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
