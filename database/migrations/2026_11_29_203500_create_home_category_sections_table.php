<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_category_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->json('product_ids')->nullable();
            $table->unsignedSmallInteger('product_limit')->default(10);
            $table->string('banner_image', 500)->nullable();
            $table->string('banner_link', 500)->nullable();
            $table->string('banner_alt', 255)->nullable();
            $table->boolean('show_banner')->default(true);
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'sort_order'], 'hcs_active_sort_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_category_sections');
    }
};
