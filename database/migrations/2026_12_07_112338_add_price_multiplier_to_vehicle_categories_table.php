<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicle_categories', function (Blueprint $table) {
            $table->decimal('price_multiplier', 4, 2)->default(1.00)->after('price_per_km');
        });

        // Starting price ladder for the existing production categories; admins tune it afterwards.
        $ladder = [
            'standar car' => 1.00,
            'electric standar' => 1.15,
            'people carrier' => 1.30,
            'van' => 1.60,
            'electric luxury' => 1.90,
            'minibus' => 2.30,
        ];

        foreach ($ladder as $title => $multiplier) {
            DB::table('vehicle_categories')->whereRaw('LOWER(title) = ?', [$title])->update(['price_multiplier' => $multiplier]);
        }
    }

    public function down(): void
    {
        Schema::table('vehicle_categories', function (Blueprint $table) {
            $table->dropColumn('price_multiplier');
        });
    }
};
