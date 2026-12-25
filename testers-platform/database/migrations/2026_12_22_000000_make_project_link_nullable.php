<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('link', 2048)->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('projects')->whereNull('link')->update(['link' => '']);

        Schema::table('projects', function (Blueprint $table) {
            $table->string('link', 2048)->nullable(false)->change();
        });
    }
};
