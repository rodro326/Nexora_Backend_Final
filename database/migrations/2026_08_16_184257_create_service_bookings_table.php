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
        Schema::create('service_bookings', function (Blueprint $table) {

            $table->id();

            /*
            |--------------------------------------------------------------------------
            | Booking Number
            |--------------------------------------------------------------------------
            */

            $table->string('booking_number')
                ->unique();


            /*
            |--------------------------------------------------------------------------
            | Customer
            |--------------------------------------------------------------------------
            */

            $table->foreignId('customer_id')
                ->constrained('users')
                ->cascadeOnDelete();


            /*
            |--------------------------------------------------------------------------
            | Service Information
            |--------------------------------------------------------------------------
            */

            $table->string('service_type');

            $table->text('problem_description')
                ->nullable();


            /*
            |--------------------------------------------------------------------------
            | Fixed Service Fee
            |--------------------------------------------------------------------------
            */

            $table->decimal('service_fee', 10, 2);


            /*
            |--------------------------------------------------------------------------
            | Customer Contact / Service Address
            |--------------------------------------------------------------------------
            */

            $table->string('phone')
                ->nullable();

            $table->text('address')
                ->nullable();


            /*
            |--------------------------------------------------------------------------
            | Payment
            |--------------------------------------------------------------------------
            |
            | card = online card payment
            | cod  = Cash on Delivery
            |
            */

            $table->enum('payment_method', [
                'card',
                'cod',
            ])->default('cod');


            $table->enum('payment_status', [
                'pending',
                'paid',
                'failed',
                'refunded',
            ])->default('pending');


            /*
            |--------------------------------------------------------------------------
            | Booking / Work Status
            |--------------------------------------------------------------------------
            */

            $table->enum('booking_status', [
                'pending',
                'confirmed',
                'assigned',
                'processing',
                'on_the_way',
                'working',
                'completed',
                'cancelled',
            ])->default('pending');


            /*
            |--------------------------------------------------------------------------
            | Assigned Technician
            |--------------------------------------------------------------------------
            */

            $table->foreignId('technician_id')
                ->nullable()
                ->constrained('technicians')
                ->nullOnDelete();


            /*
            |--------------------------------------------------------------------------
            | Notes
            |--------------------------------------------------------------------------
            */

            $table->text('admin_notes')
                ->nullable();

            $table->text('technician_notes')
                ->nullable();


            $table->timestamps();

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_bookings');
    }
};