<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->string('order_no', 100)->nullable();
            $table->string('driver_name', 255);
            $table->string('broker_name', 255);
            $table->string('load_no', 100);
            $table->string('truck_no', 50);
            $table->string('trailer_no', 50)->nullable();
            $table->decimal('weight', 10, 2)->nullable();
            $table->date('pickup_date')->nullable();
            $table->date('delivery_date')->nullable();
            $table->string('pickup_location', 500)->nullable();
            $table->string('delivery_location', 500)->nullable();
            $table->decimal('detention', 10, 2)->default(0.00);
            $table->decimal('total_pay', 10, 2)->nullable();
            $table->decimal('total_miles', 10, 2)->nullable();
            $table->string('summary', 500)->nullable();
            $table->text('description')->nullable();
            $table->string('status', 50)->default('Open');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->nullable()->useCurrentOnUpdate();

            $table->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('assigned_to')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipments');
    }
};
