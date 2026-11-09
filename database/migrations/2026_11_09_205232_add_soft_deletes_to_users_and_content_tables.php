<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The tables whose rows a deleted account keeps, hidden, so it can be restored.
     *
     * @var list<string>
     */
    private array $tables = ['users', 'authors', 'categories', 'quotes'];

    /**
     * Run the migrations.
     *
     * Deleting an account soft deletes the user and their authors, categories and quotes with the same `deleted_at`,
     * so restoring the account brings back exactly that content. Deleting a single quote, author or category is
     * permanent and doesn't use this column.
     */
    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->softDeletes();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach ($this->tables as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropSoftDeletes();
            });
        }
    }
};
