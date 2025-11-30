<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone_number')->nullable()->after('email');
            $table->foreignId('plan_id')->nullable()->constrained('plans')->nullOnDelete()->after('password');
            $table->integer('files_used_this_month')->default(0);
            $table->integer('functions_used_this_month')->default(0);
            $table->timestamp('usage_reset_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['plan_id']);
            $table->dropColumn(['phone_number', 'plan_id', 'files_used_this_month', 'functions_used_this_month', 'usage_reset_at']);
        });
    }
};
