<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StudentRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'parcours_id',          // contexte académique du dépôt
        'annee_academique_id',
        'semestre',
        'engagement_accepte',   // « Lu et approuvé » confirmé avant soumission
        'charte_acceptee_at',   // charte de bonne conduite acceptée en ligne
        'category',
        'status',
        'version',
        'submitted_at',
        'validated_at',
        'validated_by',
        'rejection_message',
        'admin_comment',
        'rendez_vous_at',    // date de retrait physique (demandes non-dépôt)
        'rendez_vous_note',  // instructions de retrait
        'verifie_at',        // contrôle enregistré : toutes les pièces correctes
        'verifie_par',       // … par cet agent (sans valider)
    ];

    protected $casts = [
        /* Les cles etrangeres ne sont pas converties d'office, contrairement
           a la cle primaire. Selon le pilote et sa configuration, MySQL peut
           les rendre sous forme de TEXTE : « 12 » !== 12 est alors vrai, et
           le proprietaire legitime d'un dossier se voyait refuser l'acces.
           On les fixe en entiers, pour que toute comparaison tienne. */
        'student_id' => 'integer',
        'parcours_id' => 'integer',
        'annee_academique_id' => 'integer',
        'submitted_at' => 'datetime',
        'validated_at' => 'datetime',
        'rendez_vous_at' => 'datetime',
        'engagement_accepte' => 'boolean',
        'charte_acceptee_at' => 'datetime',
        'verifie_at' => 'datetime',
        'verifie_par' => 'integer',
    ];

    /** Saison d'un semestre : 1/3/5 = Harmattan, 2/4/6 = Mousson. */
    public static function saison(?string $semestre): ?string
    {
        if (!$semestre || !preg_match('/(\d+)/', $semestre, $m)) {
            return null;
        }
        return ((int) $m[1]) % 2 === 1 ? 'Harmattan' : 'Mousson';
    }

    /* ── Relations ──────────────────────────────────────── */

    public function student(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function files(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(RequestFile::class);
    }

    public function validator(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    /** L'agent qui a enregistré le contrôle (« tout est correct »), sans valider. */
    public function verificateur(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'verifie_par');
    }

    /* ── Contrôle enregistré sans décision ─────────────────────
     |  verifie_at = un agent a enregistré un contrôle sur ce dossier
     |  en attente. Le résultat se lit sur les pièces elles-mêmes
     |  (is_valid) : toutes correctes = « Contrôlé », sinon « partiel ».
     ──────────────────────────────────────────────────────── */

    /** Un contrôle a été enregistré, et le dossier attend toujours. */
    public function aUnControle(): bool
    {
        return $this->status === 'soumis' && $this->verifie_at !== null;
    }

    /** @return array{corrects:int, total:int} */
    public function bilanControle(): array
    {
        $fichiers = $this->files;

        return [
            'corrects' => $fichiers->filter(fn ($f) => $f->is_valid === true)->count(),
            'total'    => $fichiers->count(),
        ];
    }

    /** Contrôlé et tout correct : prêt à valider en confiance. */
    public function estControle(): bool
    {
        if (!$this->aUnControle()) {
            return false;
        }
        ['corrects' => $c, 'total' => $t] = $this->bilanControle();

        return $t > 0 && $c === $t;
    }

    /** Contrôlé, mais des pièces restent à revoir. */
    public function estControlePartiel(): bool
    {
        return $this->aUnControle() && !$this->estControle();
    }

    /** Libellés des pièces non cochées « Correct » (pour l'infobulle). */
    public function piecesARevoir(): array
    {
        return $this->files->filter(fn ($f) => $f->is_valid !== true)
            ->map(fn ($f) => $f->requestType?->label ?? 'Pièce')
            ->unique()->values()->all();
    }

    public function parcours(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Parcours::class);
    }

    public function anneeAcademique(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(AnneeAcademique::class);
    }

    public function etudesAnterieures(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(EtudeAnterieure::class);
    }

    /* ── Helpers statut ─────────────────────────────────── */

    public function isDraft(): bool
    {
        return $this->status === 'brouillon';
    }
    public function isSubmitted(): bool
    {
        return $this->status === 'soumis';
    }
    public function isInCorrection(): bool
    {
        return $this->status === 'en_correction';
    }
    public function isValidated(): bool
    {
        return $this->status === 'validé';
    }
    public function isRejected(): bool
    {
        return $this->status === 'rejeté';
    }

    public function canEdit(): bool
    {
        return in_array($this->status, ['brouillon', 'en_correction']);
    }

    /* ── Helpers fichiers ───────────────────────────────── */

    public function fileForType(RequestType $type): ?RequestFile
    {
        return $this->files->firstWhere('request_type_id', $type->id);
    }

    /**
     * Tous les fichiers d'une pièce, du plus ancien au plus récent. Une
     * pièce n'en a qu'un, sauf celles qui en acceptent plusieurs (paiement
     * en tranches : un PDF par versement).
     *
     * @return \Illuminate\Support\Collection<int,RequestFile>
     */
    public function fichiersPour(RequestType $type): \Illuminate\Support\Collection
    {
        return $this->files->where('request_type_id', $type->id)->sortBy('id')->values();
    }

    /* --- Derogations : pieces obligatoires differees --- */

    public function derogations()
    {
        return $this->hasMany(Derogation::class);
    }

    /** Pieces encore dues au titre d'une derogation. */
    public function derogationsEnCours()
    {
        return $this->derogations()->whereIn('statut', Derogation::EN_COURS);
    }

    /** Le dossier avance-t-il avec une piece encore attendue ? */
    public function sousDerogation(): bool
    {
        return $this->relationLoaded('derogations')
            ? $this->derogations->whereIn('statut', Derogation::EN_COURS)->isNotEmpty()
            : $this->derogationsEnCours()->exists();
    }

    /**
     * Pieces obligatoires absentes que l'usager PEUT differer.
     * Les autres restent bloquantes : toutes ne se prêtent pas au report.
     *
     * @return \Illuminate\Support\Collection<int,RequestType>
     */
    public function piecesDerogeables()
    {
        return $this->piecesObligatoiresManquantes()
            ->filter(fn (RequestType $t) => (bool) $t->derogation_possible)
            ->values();
    }

    /**
     * Pièces renvoyées « à corriger » que l'étudiant n'a pas encore
     * remplacées (ou supprimées, pour un versement en trop).
     *
     * Un fichier marqué à corriger reste présent : sans ce contrôle, il
     * comptait comme « fourni » et le dossier repartait tel quel, sans que
     * la pièce ait été touchée. Remplacer le fichier efface la marque (le
     * nouveau fichier n'est pas encore jugé) ; c'est donc la marque qui
     * dit s'il reste quelque chose à faire.
     *
     * @return \Illuminate\Support\Collection<int,RequestType>
     */
    public function piecesACorriger()
    {
        return $this->files()->with('requestType')->get()
            ->filter(fn (RequestFile $f) => $f->is_valid === false && $f->requestType)
            ->map(fn (RequestFile $f) => $f->requestType)
            ->unique('id')
            ->values();
    }

    /** Pieces obligatoires absentes qui bloquent encore la soumission. */
    public function piecesBloquantes()
    {
        $derogees = $this->derogations()->whereIn('statut', Derogation::EN_COURS)
            ->pluck('request_type_id')->all();

        return $this->piecesObligatoiresManquantes()
            ->reject(fn (RequestType $t) => in_array($t->id, $derogees, true))
            ->values();
    }

    /**
     * Niveau d'études dont relève ce dossier.
     *
     * Il vient du parcours choisi : c'est lui qui décide des pièces à
     * fournir, un master ne devant pas fournir ce qu'une licence fournit.
     */
    public function grade(): ?string
    {
        return $this->parcours?->grade;
    }

    /** Les pièces attendues pour CE dossier, à son niveau. */
    public function typesAttendus(): \Illuminate\Database\Eloquent\Collection
    {
        return RequestType::forCategory(
            $this->category,
            $this->student->user->type_etudiant,
            $this->grade(),
            $this->parcours_id
        );
    }

    /**
     * Les pieces a AFFICHER : celles attendues a ce niveau, plus toute
     * piece reellement deposee — meme si sa fiche a change depuis.
     *
     * « Attendues » et « deposees » ne se recouvrent pas toujours. Une
     * piece desactivee, supprimee du niveau ou deplacee apres le depot
     * sortirait de la liste attendue ; si l'ecran ne parcourait que
     * celle-ci, le fichier deja fourni deviendrait invisible pour l'agent
     * qui doit le traiter. Pour un systeme d'archives, ce qui a ete
     * depose ne doit jamais disparaitre de la vue.
     *
     * La soumission, elle, continue de s'appuyer sur typesAttendus() :
     * on n'exige que ce que le niveau reclame aujourd'hui.
     */
    public function typesAAfficher(): \Illuminate\Database\Eloquent\Collection
    {
        $this->loadMissing('files.requestType');

        $deposes = $this->files->pluck('requestType')->filter();

        return $this->typesAttendus()
            ->concat($deposes)
            ->unique('id')
            ->sortBy([['order', 'asc'], ['id', 'asc']])
            ->values();
    }

    /** @return \Illuminate\Support\Collection<int,RequestType> */
    public function piecesObligatoiresManquantes()
    {
        return $this->typesAttendus()
            ->where('is_required', true)
            ->reject(fn (RequestType $t) => (bool) $this->fileForType($t))
            ->values();
    }

    public function allRequiredFilesUploaded(): bool
    {
        foreach ($this->typesAttendus()->where('is_required', true) as $type) {
            if (!$this->fileForType($type))
                return false;
        }

        return true;
    }

    /* ── Accessors ──────────────────────────────────────── */

    public function getStatusBadgeAttribute(): string
    {
        return match ($this->status) {
            'brouillon' => 'secondary',
            'soumis' => 'warning',
            'en_correction' => 'info',
            'validé' => 'success',
            'rejeté' => 'danger',
            default => 'secondary',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'brouillon' => 'Brouillon',
            'soumis' => 'En attente',
            'en_correction' => 'À corriger',
            'validé' => 'Validé',
            'rejeté' => 'Rejeté',
            default => $this->status,
        };
    }

    public function getCategoryLabelAttribute(): string
    {
        return RequestType::categories()[$this->category] ?? $this->category;
    }
}
