<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * One row per moderation status change of a quote, author or category. Rows are never updated.
     *
     * The subject is polymorphic, so it has no foreign key: the history of a permanently deleted record is kept.
     * `created_at` has microseconds, so the transitions of one record replay in order even within a second.
     */
    public function up(): void
    {
        Schema::create('moderation_transitions', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->uuidMorphs('subject');

            $table->foreignUuid('actor_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->text('rejection_reason')->nullable();

            $table->timestamp('created_at', precision: 6);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('moderation_transitions');
    }
};
