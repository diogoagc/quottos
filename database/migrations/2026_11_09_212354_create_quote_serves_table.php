<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * One row each time the random quote endpoint serves a quote, so how often each quote is served stays queryable
     * over time.
     *
     * Deleting a quote permanently keeps its serves with a null `quote_id`, so the totals over time don't change.
     * A deleted account is only soft deleted, so the serves of its quotes, and its own, keep their ids.
     */
    public function up(): void
    {
        Schema::create('quote_serves', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('quote_id')
                ->nullable()
                ->constrained('quotes')
                ->nullOnDelete();

            $table->foreignUuid('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('created_at')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quote_serves');
    }
};
