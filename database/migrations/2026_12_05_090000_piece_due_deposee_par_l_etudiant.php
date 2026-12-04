<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pièce différée (dérogation) déposée par l'étudiant depuis son espace.
 *
 * Jusqu'ici, la pièce promise (certificat de nationalité…) arrivait hors
 * plateforme et l'agent levait la mention à la main. L'étudiant la charge
 * désormais lui-même, même après soumission ou validation : la dérogation
 * passe « déposée », l'agent la vérifie puis la déclare reçue ou la refuse.
 *
 * Deux colonnes vides : aucune dérogation existante n'est modifiée. Le
 * fichier supprimé remet simplement le lien à vide.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('derogations', 'deposee_at')) {
            Schema::table('derogations', function (Blueprint $table) {
                $table->timestamp('deposee_at')->nullable()->after('engagee_at');
                $table->foreignId('request_file_id')->nullable()->after('deposee_at')
                    ->constrained('request_files')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('derogations', 'deposee_at')) {
            Schema::table('derogations', function (Blueprint $table) {
                $table->dropConstrainedForeignId('request_file_id');
                $table->dropColumn('deposee_at');
            });
        }
    }
};
