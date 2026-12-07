<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tool_ratings', function (Blueprint $table) {
            $table->id();
            // Deleting a tool deletes its ratings.
            $table->foreignId('tool_id')->constrained()->cascadeOnDelete();
            // Ratings outlive their author (like `tools.user_id`): the average must not jump when someone leaves.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('rating'); // 1..5, see the CHECK below
            $table->timestamps();

            // One rating per user per tool (several NULL authors are allowed). Also serves the `tool_id` foreign key.
            $table->unique(['tool_id', 'user_id']);
        });

        // Laravel 13 has no Blueprint method for a CHECK, and SQLite cannot add a constraint to an existing table
        // (it must be part of CREATE TABLE). MySQL 8.4 enforces it. On SQLite (local tests) the validation in
        // `RateToolRequest` is the only guard, which is enough: it is the only writer besides the seeder.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE tool_ratings ADD CONSTRAINT tool_ratings_rating_between_1_and_5 CHECK (rating BETWEEN 1 AND 5)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tool_ratings');
    }
};
