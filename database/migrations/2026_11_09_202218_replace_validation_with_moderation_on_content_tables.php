<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
     * Replace the validated / not validated pair with an explicit moderation status.
     *
     * A validated record becomes approved and keeps its validator and date as its moderator and moderation date.
     * Its validator may have been deleted since, which nulled `validated_by`, so a validation date alone also counts.
     * Every other record becomes pending.
     */
    public function up(): void
    {
        $this->withoutNameIndexes(function (): void {
            foreach ($this->tables as $tableName) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->string('status')->default('pending')->index();

                    $table->foreignUuid('moderated_by')
                        ->nullable()
                        ->constrained('users')
                        ->nullOnDelete();

                    $table->timestamp('moderated_at')->nullable();
                    $table->text('rejection_reason')->nullable();
                });

                DB::table($tableName)
                    ->where(fn (Builder $query): Builder => $query->whereNotNull('validated_by')->orWhereNotNull('validated_at'))
                    ->update([
                        'status' => 'approved',
                        'moderated_by' => DB::raw('validated_by'),
                        'moderated_at' => DB::raw('validated_at'),
                    ]);

                Schema::table($tableName, function (Blueprint $table): void {
                    $table->dropForeign(['validated_by']);
                    $table->dropColumn(['validated_by', 'validated_at']);
                });
            }
        });
    }

    /**
     * Turn approved records back into validated ones. Pending and rejected records become not validated.
     */
    public function down(): void
    {
        $this->withoutNameIndexes(function (): void {
            foreach ($this->tables as $tableName) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->foreignUuid('validated_by')
                        ->nullable()
                        ->constrained('users')
                        ->nullOnDelete();

                    $table->timestamp('validated_at')->nullable();
                });

                DB::table($tableName)
                    ->where('status', 'approved')
                    ->update([
                        'validated_by' => DB::raw('moderated_by'),
                        'validated_at' => DB::raw('moderated_at'),
                    ]);

                Schema::table($tableName, function (Blueprint $table): void {
                    $table->dropForeign(['moderated_by']);
                    $table->dropIndex(['status']);
                    $table->dropColumn(['status', 'moderated_by', 'moderated_at', 'rejection_reason']);
                });
            }
        });
    }

    /**
     * Run the callback without the `(created_by, lower(name))` unique indexes of authors and categories.
     *
     * SQLite rebuilds a table to add or drop a foreign key, and the rebuild only recreates indexes on plain columns:
     * it would turn these expression indexes into a unique index on `created_by` alone. They are dropped first and
     * created again afterwards. Blueprint drops them, since each driver spells `DROP INDEX` differently.
     */
    private function withoutNameIndexes(Closure $callback): void
    {
        Schema::table('authors', function (Blueprint $table): void {
            $table->dropUnique('authors_created_by_name_unique');
        });

        Schema::table('categories', function (Blueprint $table): void {
            $table->dropUnique('categories_created_by_name_unique');
        });

        $callback();

        DB::statement('CREATE UNIQUE INDEX authors_created_by_name_unique ON authors (created_by, (lower(name)))');
        DB::statement('CREATE UNIQUE INDEX categories_created_by_name_unique ON categories (created_by, (lower(name)))');
    }
};
