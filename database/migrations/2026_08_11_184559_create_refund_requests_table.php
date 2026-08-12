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
        Schema::create('refund_requests', function (Blueprint $table) {

            $table->id();

            // Order
            $table->foreignId('order_id')
                ->constrained('orders')
                ->onDelete('cascade');

            // Customer
            $table->foreignId('customer_id')
                ->constrained('users')
                ->onDelete('cascade');

            // Original order amount
            $table->decimal('original_amount', 10, 2);

            // Refund fine
            $table->decimal('fine_percent', 5, 2)
                ->default(0);

            $table->decimal('fine_amount', 10, 2)
                ->default(0);

            // Final amount customer will receive
            $table->decimal('refund_amount', 10, 2);

            // Customer's reason
            $table->string('reason');

            // Additional explanation
            $table->text('description')->nullable();

            // Refund status
            $table->enum('status', [
                'pending',
                'approved',
                'rejected',
                'completed',
            ])->default('pending');

            // Admin's note
            $table->text('admin_note')->nullable();

            // When admin reviewed it
            $table->timestamp('reviewed_at')->nullable();

            $table->timestamps();

            // One refund request per order
            $table->unique('order_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('refund_requests');
    }
};