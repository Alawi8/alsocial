<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_analytics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_target_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedBigInteger('reach')->default(0);
            $table->unsignedBigInteger('reactions')->default(0);
            $table->unsignedBigInteger('comments')->default(0);
            $table->unsignedBigInteger('shares')->default(0);
            $table->unsignedBigInteger('clicks')->nullable();
            $table->string('source', 30)->default('api');
            $table->timestamp('fetched_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['post_target_id', 'fetched_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_analytics');
    }
};
