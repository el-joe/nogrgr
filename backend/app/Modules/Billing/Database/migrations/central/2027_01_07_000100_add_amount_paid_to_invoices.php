<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Part payments (request payment deposits): what was collected so far on an invoice, USD minor
 * units. Status partially_paid while 0 < amount_paid < total; already paid invoices are backfilled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->bigInteger('amount_paid_minor')->default(0)->after('total_minor');
        });

        DB::table('invoices')->whereIn('status', ['paid', 'refunded'])->update(['amount_paid_minor' => DB::raw('total_minor')]);
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropColumn('amount_paid_minor');
        });
    }
};
