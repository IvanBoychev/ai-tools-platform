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
        Schema::create('tools', function (Blueprint $table) {
            $table->id();
            // Tools survive the removal of their creator.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120)->unique();
            $table->string('url', 2048);
            $table->string('documentation_url', 2048)->nullable();
            $table->string('description', 1000); // plain text, shown on cards
            $table->text('usage'); // markdown
            $table->text('examples')->nullable(); // markdown
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tools');
    }
};
