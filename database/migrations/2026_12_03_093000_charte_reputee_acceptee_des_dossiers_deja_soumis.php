<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Les dépôts soumis AVANT la case « J'accepte la charte » sont réputés
 * l'avoir acceptée à leur soumission : la charte papier faisait partie
 * des pièces. Ils reçoivent ainsi, eux aussi, leur charte signée
 * numériquement une fois validés.
 *
 * Date retenue : celle de la soumission (à défaut, la validation ou la
 * création). Seuls les dépôts déjà soumis au moins une fois sont touchés :
 * un brouillon cochera la case lui-même. Une acceptation déjà enregistrée
 * n'est jamais écrasée.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('student_requests', 'charte_acceptee_at')) {
            return;
        }

        $n = DB::table('student_requests')
            ->where('category', 'depot')
            ->whereNull('charte_acceptee_at')
            ->where(fn ($q) => $q->whereNotNull('submitted_at')->orWhere('status', '!=', 'brouillon'))
            ->update(['charte_acceptee_at' => DB::raw('COALESCE(submitted_at, validated_at, created_at)')]);

        if (app()->runningInConsole() && !app()->runningUnitTests()) {
            echo "  Charte réputée acceptée : {$n} dépôt(s) déjà soumis." . PHP_EOL;
        }
    }

    /** Rien à défaire : on ne distingue plus ces dates des acceptations réelles. */
    public function down(): void
    {
    }
};
