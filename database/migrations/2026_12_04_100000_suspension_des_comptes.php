<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suspendre un compte sans le supprimer.
 *
 * La désactivation existait (is_active), cachée dans la fenêtre de
 * modification. Elle devient une action visible, et garde sa trace :
 * quand, par qui et pourquoi. Trois colonnes vides : aucun compte
 * existant n'est modifié. Supprimer l'agent auteur remet l'auteur à vide.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'suspendu_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('suspendu_at')->nullable()->after('is_active');
                $table->foreignId('suspendu_par')->nullable()->after('suspendu_at')
                    ->constrained('users')->nullOnDelete();
                $table->string('suspension_motif', 255)->nullable()->after('suspendu_par');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'suspendu_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropConstrainedForeignId('suspendu_par');
                $table->dropColumn(['suspendu_at', 'suspension_motif']);
            });
        }
    }
};
