<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('examen', function (Blueprint $table): void {
            $table->smallInteger('minutos_ampliacion')->nullable();
            $table->timestampTz('ampliado_en')->nullable();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE examen ADD CONSTRAINT chk_examen_ampliacion CHECK (
                (minutos_ampliacion IS NULL AND ampliado_en IS NULL)
                OR (minutos_ampliacion IS NOT NULL AND minutos_ampliacion > 0
                    AND duracion IS NOT NULL AND duracion + minutos_ampliacion <= 1439)
            )
            SQL);
    }

    public function down(): void
    {
        // Se pierde el horario ampliado persistido en el examen y su marca temporal. La bitácora se conserva.
        DB::statement(<<<'SQL'
            ALTER TABLE examen
                DROP CONSTRAINT chk_examen_ampliacion,
                DROP COLUMN minutos_ampliacion,
                DROP COLUMN ampliado_en
            SQL);
    }
};
