<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * One row per important action: content created, edited, deleted or moderated, an account deleted, an admin
     * promoted or demoted. Rows are never updated.
     *
     * The subject is polymorphic, so it has no foreign key: the log of a permanently deleted record is kept.
     * `properties` holds a little structured context (changed attribute names, statuses), never request bodies.
     */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignUuid('actor_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('event')->index();
            $table->nullableUuidMorphs('subject');
            $table->json('properties')->nullable();

            $table->timestamp('created_at', precision: 6)->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
