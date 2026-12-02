<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddPeriodDateTemplates extends Migration
{
    public function up(): void
    {
        Schema::table('periodo', function (Blueprint $table): void {
            $table->smallInteger('mes_inicio')->nullable();
            $table->smallInteger('dia_inicio')->nullable();
            $table->smallInteger('mes_fin')->nullable();
            $table->smallInteger('dia_fin')->nullable();
        });

        $templates = [
            1 => [2, 20, 7, 7],
            2 => [8, 8, 12, 31],
            3 => [1, 12, 2, 19],
            4 => [7, 8, 8, 7],
        ];

        foreach ($templates as $code => [$startMonth, $startDay, $endMonth, $endDay]) {
            DB::table('periodo')->where('codigo', $code)->update([
                'mes_inicio' => $startMonth,
                'dia_inicio' => $startDay,
                'mes_fin' => $endMonth,
                'dia_fin' => $endDay,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('periodo', function (Blueprint $table): void {
            $table->dropColumn(['mes_inicio', 'dia_inicio', 'mes_fin', 'dia_fin']);
        });
    }
}
