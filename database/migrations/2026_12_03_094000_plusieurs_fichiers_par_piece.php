<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Une pièce peut accepter plusieurs fichiers.
 *
 * Les frais d'inscription se règlent souvent en plusieurs tranches :
 * l'étudiant doit pouvoir joindre un reçu par versement, au lieu d'un seul
 * fichier qui remplaçait le précédent.
 *
 * L'option s'active pièce par pièce dans le paramétrage. Elle est posée
 * d'office sur les pièces de dépôt dont l'intitulé parle de paiement
 * (« Fiche de paiement des frais d'inscription ») ; aucun fichier déjà
 * déposé n'est touché.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('request_types', 'plusieurs_fichiers')) {
            Schema::table('request_types', function (Blueprint $table) {
                $table->boolean('plusieurs_fichiers')->default(false)->after('fills_verso');
            });
        }

        DB::table('request_types')
            ->where('category', 'depot')
            ->whereRaw('LOWER(label) LIKE ?', ['%paiement%'])
            ->update(['plusieurs_fichiers' => true]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('request_types', 'plusieurs_fichiers')) {
            Schema::table('request_types', function (Blueprint $table) {
                $table->dropColumn('plusieurs_fichiers');
            });
        }
    }
};
