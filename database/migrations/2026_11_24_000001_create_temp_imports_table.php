<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Temporary storage for CSV import previews.
     * Files are stored in private storage and expire after 30 minutes.
     * This table binds files to users so a user cannot access another's file.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::create('temp_imports', function (Blueprint $table) {
            $table->id();
            $table->string('token')->unique();
            $table->string('filename')->comment('Original filename from client');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('expires_at')->useCurrent()->comment('auto 30 minutes after creation');
            $table->timestamp('imported_at')->nullable()->comment('set when file is committed and deleted');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('temp_imports');
    }
};