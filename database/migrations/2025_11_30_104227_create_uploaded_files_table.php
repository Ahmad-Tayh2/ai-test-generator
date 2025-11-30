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
        Schema::create('uploaded_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('original_filename');
            $table->string('stored_filename')->unique();
            $table->string('file_path');
            $table->string('language', 50); // php, javascript, typescript, etc.
            $table->unsignedBigInteger('file_size'); // in bytes
            $table->integer('estimated_functions')->default(0);
            $table->string('mime_type')->nullable();
            $table->timestamp('expires_at')->nullable(); // Auto-delete after 30 days
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('uploaded_files');
    }
};
