<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The tables whose records admins moderate.
     *
     * @var list<string>
     */
    private array $tables = ['authors', 'categories', 'quotes'];

    /**
     * Run the migrations.
     *
     * The revision counts the edits of a record's content, starting at 1. An admin moderates a given revision, so
     * a decision about content that has changed since is refused. Existing records start at revision 1.
     */
    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->unsignedInteger('revision')->default(1);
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
                $table->dropColumn('revision');
            });
        }
    }
};
