<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255);
            $table->string('email', 255)->unique();
            $table->string('phone', 50)->nullable();
            $table->text('address')->nullable();
            $table->enum('status', ['pending', 'trial', 'active', 'suspended', 'cancelled'])->default('pending');
            $table->date('trial_start')->nullable();
            $table->date('trial_end')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->unsignedBigInteger('terminated_by')->nullable();
            $table->dateTime('terminated_at')->nullable();
            $table->unsignedBigInteger('pricing_tier_id')->nullable();
            $table->text('notes')->nullable();
            $table->text('suspension_reason')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->nullable()->useCurrentOnUpdate();

            $table->foreign('pricing_tier_id')->references('id')->on('pricing_tiers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
