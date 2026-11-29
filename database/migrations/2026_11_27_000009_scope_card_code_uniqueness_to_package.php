<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('cards', function (Blueprint $table): void {
            $table->dropUnique(['code_hash']);
            $table->unique(['package_id', 'code_hash']);
        });
    }

    public function down(): void
    {
        Schema::table('cards', function (Blueprint $table): void {
            $table->dropUnique(['package_id', 'code_hash']);
            $table->unique('code_hash');
        });
    }
};
