<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable()->comment('NULL = system role');
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->tinyInteger('level')->default(3)->comment('1=superadmin 2=admin 3=user');
            $table->boolean('is_system')->default(false);
            $table->dateTime('created_at')->useCurrent();

            $table->foreign('company_id')->references('id')->on('companies')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
