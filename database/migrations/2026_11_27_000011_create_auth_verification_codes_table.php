<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('auth_verification_codes', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->index();
            $table->string('purpose', 30);
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at')->index();
            $table->timestamps();
            $table->index(['email', 'purpose']);
        });
    }

    public function down(): void { Schema::dropIfExists('auth_verification_codes'); }
};
