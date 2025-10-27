<?php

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
        Schema::rename('staff_details', 'staff');
        Schema::rename('vehicle_details', 'vehicles');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::rename('staff', 'staff_details');
        Schema::rename('vehicles', 'vehicle_details');
    }
};
