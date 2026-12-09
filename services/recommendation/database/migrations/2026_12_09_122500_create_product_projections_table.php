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
    Schema::create('product_projections', function (Blueprint $table) {
        $table->uuid('product_id')->primary();
        $table->uuid('store_id');
        $table->uuid('category_id')->nullable();

        $table->string('name');
        $table->text('image_url')->nullable();

        $table->unsignedBigInteger('deposit');      
        $table->unsignedBigInteger('hourly_price');
        $table->char('currency', 3);

        $table->boolean('is_active')->default(true);
        $table->boolean('available')->default(false);

        $table->text('search_text');
        $table->char('embedding_hash', 64)->nullable();
        $table->string('embedding_model', 64)->nullable();
        $table->vector('embedding', dimensions: 768)->nullable()->index();

        $table->timestamp('source_updated_at');     
        $table->softDeletes();
        $table->timestamps();

        $table->index(['store_id', 'is_active', 'available']);
        $table->index(['store_id', 'category_id']);
    });
}

public function down(): void
{
    Schema::dropIfExists('product_projections');
}
};
