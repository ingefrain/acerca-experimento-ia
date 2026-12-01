<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_programs', fn (Blueprint $table) => $table->unsignedInteger('scheme_version')->default(1));
        Schema::table('loyalty_milestones', fn (Blueprint $table) => $table->boolean('is_current')->default(true));
        Schema::table('loyalty_cards', function (Blueprint $table) {
            $table->unsignedInteger('scheme_version')->default(1);
            $table->json('scheme_snapshot')->nullable();
        });
        DB::table('loyalty_cards')->orderBy('id')->chunkById(100, function ($cards) {
            foreach ($cards as $card) {
                $program = DB::table('loyalty_programs')->where('organization_id', $card->organization_id)->where('id', $card->loyalty_program_id)->first();
                $milestones = DB::table('loyalty_milestones')->where('organization_id', $card->organization_id)->where('loyalty_program_id', $program->id)->orderBy('position')->get(['id', 'position', 'description']);
                $earned = DB::table('loyalty_rewards')->where('organization_id', $card->organization_id)->where('loyalty_card_id', $card->id)->orderBy('id')->get()->keyBy('position');
                foreach ($milestones as $milestone) {
                    $milestone->description = $earned->get($milestone->position)?->description_snapshot ?? $milestone->description;
                }
                DB::table('loyalty_cards')->where('id', $card->id)->update(['scheme_snapshot' => json_encode(['name' => $program->name, 'primary_color' => $program->primary_color, 'visits_required' => $card->visits_required, 'milestones' => $milestones], JSON_THROW_ON_ERROR)]);
            }
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE loyalty_programs ADD CONSTRAINT lp_scheme_positive CHECK (scheme_version > 0)');
            DB::statement('ALTER TABLE loyalty_cards ADD CONSTRAINT lc_scheme_positive CHECK (scheme_version > 0 AND scheme_snapshot IS NOT NULL)');
        }
    }

    public function down(): void
    {
        if (DB::table('loyalty_programs')->where('scheme_version', '>', 1)->exists()) {
            throw new RuntimeException('No se pueden retirar los esquemas publicados sin conservar las condiciones de sus ciclos.');
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE loyalty_programs DROP CONSTRAINT lp_scheme_positive');
            DB::statement('ALTER TABLE loyalty_cards DROP CONSTRAINT lc_scheme_positive');
        }
        Schema::table('loyalty_cards', fn (Blueprint $table) => $table->dropColumn(['scheme_version', 'scheme_snapshot']));
        Schema::table('loyalty_milestones', fn (Blueprint $table) => $table->dropColumn('is_current'));
        Schema::table('loyalty_programs', fn (Blueprint $table) => $table->dropColumn('scheme_version'));
    }
};
