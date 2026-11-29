<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Existing rows stored the class name; the morph map now stores 'response' / 'issue'.
    public function up(): void
    {
        DB::table('files')->where('fileable_type', 'App\\Models\\TaskResponse')->update(['fileable_type' => 'response']);
        DB::table('files')->where('fileable_type', 'App\\Models\\Issue')->update(['fileable_type' => 'issue']);
    }

    public function down(): void
    {
        DB::table('files')->where('fileable_type', 'response')->update(['fileable_type' => 'App\\Models\\TaskResponse']);
        DB::table('files')->where('fileable_type', 'issue')->update(['fileable_type' => 'App\\Models\\Issue']);
    }
};