<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Charte de bonne conduite acceptée en ligne.
 *
 * L'étudiant coche « J'ai lu la charte » avant de soumettre son dépôt ;
 * la date de cette acceptation est conservée sur le dossier. Après
 * validation, elle sert à lui remettre sa charte numérique, revêtue d'un
 * cachet « Lu et approuvé » à son nom.
 *
 * Ajout d'une colonne vide : aucun dossier existant n'est modifié.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('student_requests', 'charte_acceptee_at')) {
            Schema::table('student_requests', function (Blueprint $table) {
                $table->timestamp('charte_acceptee_at')->nullable()->after('engagement_accepte');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('student_requests', 'charte_acceptee_at')) {
            Schema::table('student_requests', function (Blueprint $table) {
                $table->dropColumn('charte_acceptee_at');
            });
        }
    }
};
