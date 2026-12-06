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
        Schema::create('tool_comments', function (Blueprint $table) {
            $table->id();
            // Deleting a tool deletes its comments.
            $table->foreignId('tool_id')->constrained()->cascadeOnDelete();
            // Comments outlive their author (like `tools.user_id`): the row stays with a null author.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body'); // plain text, 1-1000 characters (validation)
            // Set only when the body really changed. `updated_at` also moves on a no-op save, so it cannot mean "edited".
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();

            // The list: one tool's comments, newest first (the primary key is part of every InnoDB index for the tie-break).
            $table->index(['tool_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tool_comments');
    }
};
