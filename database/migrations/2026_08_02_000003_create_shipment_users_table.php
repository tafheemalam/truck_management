<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shipment_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamps();

            $table->unique(['shipment_id', 'user_id']);
            $table->foreign('shipment_id')->references('id')->on('shipments')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        // Migrate any existing single assigned_to values into the pivot
        DB::statement("INSERT IGNORE INTO shipment_users (shipment_id, user_id, created_at, updated_at)
            SELECT id, assigned_to, NOW(), NOW() FROM shipments WHERE assigned_to IS NOT NULL");
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_users');
    }
};
