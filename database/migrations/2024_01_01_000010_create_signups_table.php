<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signups', function (Blueprint $table) {
            $table->id();
            $table->string('company_name', 255);
            $table->string('contact_name', 255);
            $table->string('email', 255);
            $table->string('phone', 50)->nullable();
            $table->text('address')->nullable();
            $table->text('message')->nullable();
            $table->enum('status', ['pending', 'approved_trial', 'approved_active', 'rejected'])->default('pending');
            $table->unsignedBigInteger('selected_plan_id')->nullable();
            $table->enum('payment_type', ['trial', 'paid'])->default('trial');
            $table->enum('payment_status', ['pending', 'completed', 'failed'])->default('pending');
            $table->string('payment_intent_id', 255)->nullable();
            $table->decimal('payment_amount', 10, 2)->nullable();
            $table->dateTime('email_sent_at')->nullable();
            $table->boolean('is_seen')->default(false);
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->dateTime('created_at')->useCurrent();

            $table->foreign('selected_plan_id')->references('id')->on('pricing_tiers')->nullOnDelete();
            $table->foreign('reviewed_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signups');
    }
};
