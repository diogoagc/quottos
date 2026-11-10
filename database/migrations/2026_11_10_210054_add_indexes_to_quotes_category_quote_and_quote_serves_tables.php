<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * SQLite doesn't index foreign keys on its own, so these columns were read by scanning the whole table:
     *
     * - `quotes.created_by`: the `ownedBy` scope, so a user's own quotes in every list, and the content quota counted
     *   before every create.
     * - `quotes.author_id`: the `author` filter, and the check that an author has no quotes before deleting it.
     * - `category_quote.quote_id`: the `published` scope, behind every list, show and random quote, and syncing a
     *   quote's categories. The primary key starts with `category_id`, so it only helps lookups by category.
     * - `quote_serves.quote_id`: deleting a quote sets the `quote_id` of its serves to null, a table that grows with
     *   every random quote.
     *
     * The `user_id` and `actor_id` columns of the logs are left out: users are only soft deleted, and nothing reads
     * the logs by user yet.
     */
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->index('created_by');
            $table->index('author_id');
        });

        Schema::table('category_quote', function (Blueprint $table) {
            $table->index('quote_id');
        });

        Schema::table('quote_serves', function (Blueprint $table) {
            $table->index('quote_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quote_serves', function (Blueprint $table) {
            $table->dropIndex(['quote_id']);
        });

        Schema::table('category_quote', function (Blueprint $table) {
            $table->dropIndex(['quote_id']);
        });

        Schema::table('quotes', function (Blueprint $table) {
            $table->dropIndex(['author_id']);
            $table->dropIndex(['created_by']);
        });
    }
};
