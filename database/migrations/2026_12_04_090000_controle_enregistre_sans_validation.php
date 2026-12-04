<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * « Enregistrer le contrôle » : l'agent constate que toutes les pièces
 * d'un dossier sont correctes et l'enregistre, sans le valider. La liste
 * d'attente affiche alors un signe « Contrôlé », pour que la validation
 * (par lui ou par un autre) se fasse ensuite en confiance.
 *
 * Deux colonnes vides : aucun dossier existant n'est modifié. La
 * suppression d'un compte agent remet simplement l'auteur à vide.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('student_requests', 'verifie_at')) {
            Schema::table('student_requests', function (Blueprint $table) {
                $table->timestamp('verifie_at')->nullable()->after('validated_by');
                $table->foreignId('verifie_par')->nullable()->after('verifie_at')
                    ->constrained('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('student_requests', 'verifie_at')) {
            Schema::table('student_requests', function (Blueprint $table) {
                $table->dropConstrainedForeignId('verifie_par');
                $table->dropColumn('verifie_at');
            });
        }
    }
};
