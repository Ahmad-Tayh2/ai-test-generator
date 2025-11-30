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
        Schema::create('usage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('test_generation_job_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action'); // file_upload, test_generation, download
            $table->integer('files_count')->default(0);
            $table->integer('functions_count')->default(0);
            $table->integer('tokens_consumed')->default(0);
            $table->decimal('cost', 10, 4)->default(0);
            $table->json('details')->nullable();
            $table->timestamps();
            
            $table->index(['user_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('usage_logs');
    }
};
