<?php

use App\Models\Company;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('slug', 100)->nullable()->unique()->after('name');
        });

        // Backfill slugs for existing companies
        Company::whereNull('slug')->orWhere('slug', '')->get()->each(function ($company) {
            $base = Str::slug($company->name) ?: 'company';
            $slug = $base;
            $i = 2;
            while (Company::where('slug', $slug)->where('id', '!=', $company->id)->exists()) {
                $slug = $base . '-' . $i++;
            }
            $company->update(['slug' => $slug]);
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });
    }
};
