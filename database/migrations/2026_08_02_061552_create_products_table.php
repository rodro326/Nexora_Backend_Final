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
    Schema::create('products', function (Blueprint $table) {

        $table->id();

        $table->foreignId('category_id')
              ->constrained('categories')
              ->cascadeOnDelete();

        $table->foreignId('brand_id')
              ->constrained('brands')
              ->cascadeOnDelete();

        $table->string('name');

        $table->string('slug')->unique();

        $table->string('Code')->unique();
        $table->decimal('price', 10, 2);

$table->decimal('discount_price', 10, 2)
      ->nullable();

$table->integer('stock')
      ->default(0);

$table->string('image')
      ->nullable();

$table->text('short_description')
      ->nullable();

$table->longText('description')
      ->nullable();

$table->longText('specification')
      ->nullable();
      $table->decimal('average_rating', 3, 2)
      ->default(0);

$table->integer('total_reviews')
      ->default(0);

$table->boolean('status')
      ->default(true);

$table->boolean('is_featured')
      ->default(false);

$table->foreignId('created_by')
      ->nullable()
      ->constrained('users')
      ->nullOnDelete();

$table->timestamps();

    });
}
    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
