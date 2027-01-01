<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = TableName::resolve('notes');

        if (! Schema::hasTable($table) || Schema::hasColumn($table, 'author_name')) {
            return;
        }

        // Filled when the author's account is deleted, so the note still says who wrote it.
        Schema::table($table, function (Blueprint $table): void {
            $table->string('author_name')->nullable();
        });
    }

    public function down(): void
    {
        $table = TableName::resolve('notes');

        if (Schema::hasTable($table) && Schema::hasColumn($table, 'author_name')) {
            Schema::table($table, fn (Blueprint $table) => $table->dropColumn('author_name'));
        }
    }
};
