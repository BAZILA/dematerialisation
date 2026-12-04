<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Engagement d'un usager à fournir plus tard une pièce obligatoire.
 * La pièce reste due : la dérogation la diffère, elle ne l'annule pas.
 */
class Derogation extends Model
{
    protected $fillable = [
        'student_request_id', 'request_type_id', 'statut',
        'engagee_at', 'levee_at', 'levee_par', 'motif',
        'deposee_at', 'request_file_id',
    ];

    protected $casts = [
        'engagee_at' => 'datetime',
        'levee_at'   => 'datetime',
        'deposee_at' => 'datetime',
    ];

    /** Statuts où la pièce est encore due (pas encore constatée reçue). */
    public const EN_COURS = ['engagee', 'deposee'];

    public static array $statuts = [
        'engagee' => 'Pièce attendue',
        'deposee' => 'Déposée, à vérifier',
        'levee'   => 'Pièce fournie',
        'refusee' => 'Refusée',
    ];

    public function studentRequest()
    {
        return $this->belongsTo(StudentRequest::class);
    }

    public function requestType()
    {
        return $this->belongsTo(RequestType::class);
    }

    /** Le fichier déposé par l'étudiant depuis son espace. */
    public function fichier()
    {
        return $this->belongsTo(RequestFile::class, 'request_file_id');
    }

    public function estDeposee(): bool
    {
        return $this->statut === 'deposee';
    }

    public function leveur()
    {
        return $this->belongsTo(User::class, 'levee_par');
    }

    /** La pièce est-elle encore due (attendue, ou déposée mais pas encore vérifiée) ? */
    public function estEnCours(): bool
    {
        return in_array($this->statut, self::EN_COURS, true);
    }

    public function getStatutLabelAttribute(): string
    {
        return self::$statuts[$this->statut] ?? $this->statut;
    }

    public function getStatutBadgeAttribute(): string
    {
        return match ($this->statut) {
            'levee'   => 'success',
            'deposee' => 'info',
            'refusee' => 'danger',
            default   => 'warning',
        };
    }
}
