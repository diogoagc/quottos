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
        Schema::create('category_quote', function (Blueprint $table) {
            $table->foreignUuid('category_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignUuid('quote_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->primary(['category_id', 'quote_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('category_quote');
    }
};
