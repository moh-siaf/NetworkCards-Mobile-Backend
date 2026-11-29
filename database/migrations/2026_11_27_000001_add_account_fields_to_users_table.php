<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 30)->nullable()->unique()->after('email');
            $table->string('account_type', 20)->default('customer')->index()->after('password');
            $table->string('status', 20)->default('active')->index()->after('account_type');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone']);
            $table->dropIndex(['account_type']);
            $table->dropIndex(['status']);
            $table->dropColumn(['phone', 'account_type', 'status']);
        });
    }
};
