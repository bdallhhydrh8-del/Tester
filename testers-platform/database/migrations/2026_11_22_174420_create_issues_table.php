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
        Schema::create('issues', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $t->foreignId('card_id')->nullable()->constrained('cards')->nullOnDelete();
            $t->foreignId('tester_id')->constrained('users');
            $t->foreignId('project_access_id')->constrained('project_accesses')->cascadeOnDelete();
            $t->string('status', 20)->default('open');   // open | in_progress | fixed | closed
            $t->string('reason', 30);                    // fixed list (FR-X5)
            $t->string('description', 250)->nullable();  // FR-X5: 250 characters
            $t->text('internal_note')->nullable();
            $t->foreignId('merged_into_id')->nullable()->constrained('issues')->nullOnDelete();
            $t->timestamps();

            $t->unique(['project_access_id', 'card_id']); // one issue per failed task per attempt
            $t->index(['project_id', 'status']);
        });
        
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('issues');
    }
};
