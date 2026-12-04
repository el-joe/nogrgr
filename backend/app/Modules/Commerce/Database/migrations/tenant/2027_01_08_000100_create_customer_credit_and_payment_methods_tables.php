<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Account › Credit balance + Payment methods (tenant DB). Credit = append-only ledger in
| USD minor units (signed amount, running balance). Payment methods = gateway tokens only
| (brand, last4, expiry, provider reference) - never card numbers.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_credit_entries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id')->index();
            $table->string('type', 24);
            $table->bigInteger('amount_minor');
            $table->bigInteger('balance_after_minor');
            $table->string('reference', 64)->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('customer_payment_methods', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id')->index();
            $table->string('gateway_code', 32);
            $table->text('provider_reference');
            $table->string('brand', 24);
            $table->string('last4', 4);
            $table->unsignedTinyInteger('exp_month');
            $table->unsignedSmallInteger('exp_year');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_payment_methods');
        Schema::dropIfExists('customer_credit_entries');
    }
};
