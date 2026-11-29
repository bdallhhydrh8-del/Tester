<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Remove orphan rows first, otherwise MySQL refuses the constraint.
        DB::table('ai_summaries')
            ->whereNotIn('project_id', DB::table('projects')->select('id'))
            ->delete();

        Schema::table('ai_summaries', function (Blueprint $t) {
            $t->foreign('project_id')->references('id')->on('projects')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ai_summaries', fn(Blueprint $t) => $t->dropForeign(['project_id']));
    }
};
