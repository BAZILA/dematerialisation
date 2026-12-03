<?php

namespace App\Services;

use App\Models\StudentRequest;

/**
 * La charte de bonne conduite de l'étudiant.
 *
 * - vierge : le PDF que l'étudiant lit avant de soumettre son dépôt ;
 * - acceptée : le même document, rempli à son nom et revêtu d'un cachet
 *   rectangulaire « Lu et approuvé », remis après validation du dossier.
 *   Il remplace la signature manuscrite : l'acceptation a eu lieu en ligne,
 *   au moment de la soumission, et sa date est conservée sur le dossier.
 *
 * Le PDF acceptée est produit à la demande, jamais stocké : il ne dépend
 * que du dossier, et reste identique d'un téléchargement à l'autre.
 */
class ChartePdfService
{
    /** Document officiel (converti depuis la version finale du 20/11/2026). */
    public const SOURCE = 'documents/charte-bonne-conduite.pdf';

    /**
     * Emplacements à remplir sur la DERNIÈRE page, en points depuis le coin
     * haut gauche, mesurés sur la version du 20/11/2026 :
     *   « Je soussigné (e) Nom et prénom : ……… »   → le nom
     *   « Fait à Kara, le ……… »                    → la date
     * Si la charte est remplacée par une version mise en page autrement,
     * revoir ces positions (ou les mettre à null : seul le cachet reste).
     */
    private const CHAMP_NOM  = ['x' => 212, 'y' => 716.5];
    private const CHAMP_DATE = ['x' => 112, 'y' => 746.5];

    /** Cachet : à droite de « Fait à Kara » et de la mention, sans couvrir le folio. */
    private const CACHET = ['x' => 330, 'y' => 751, 'w' => 196, 'h' => 72];

    /** Vert « accepté » de la charte graphique (#1E7B34). */
    private const VERT = [30, 123, 52];

    /** Bleu encre, pour les champs remplis comme à la main. */
    private const ENCRE = [20, 62, 140];

    public static function chemin(): string
    {
        return resource_path(self::SOURCE);
    }

    public static function disponible(): bool
    {
        return is_file(self::chemin());
    }

    /** Une charte acceptée ne se remet qu'au titulaire d'un dépôt validé. */
    public static function delivrable(StudentRequest $sr): bool
    {
        return $sr->category === 'depot'
            && $sr->isValidated()
            && $sr->charte_acceptee_at !== null
            && self::disponible();
    }

    /** Référence imprimée sur le cachet, retrouvable depuis le dossier. */
    public static function reference(StudentRequest $sr): string
    {
        return 'CH-' . ($sr->charte_acceptee_at?->format('Y') ?? date('Y'))
            . '-' . str_pad((string) $sr->id, 6, '0', STR_PAD_LEFT);
    }

    public static function nomFichier(StudentRequest $sr): string
    {
        $nom = \Illuminate\Support\Str::slug($sr->student?->full_name ?? 'etudiant');

        return 'Charte-bonne-conduite-' . ($nom ?: 'etudiant') . '.pdf';
    }

    /** Contenu PDF de la charte acceptée par l'étudiant du dossier. */
    public function acceptee(StudentRequest $sr): string
    {
        $sr->loadMissing('student.user', 'parcours');
        $etudiant = $sr->student;
        $nom = trim(mb_strtoupper((string) $etudiant?->nom) . ' ' . (string) $etudiant?->prenom);
        $le = $sr->charte_acceptee_at ?? now();

        $pdf = new \setasign\Fpdi\Tcpdf\Fpdi('P', 'pt');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->setAutoPageBreak(false);
        $pdf->setCellPaddings(0, 0, 0, 0);
        $pdf->SetTitle('Charte de bonne conduite de l\'étudiant : ' . $nom);
        $pdf->SetAuthor('Université de Kara');
        $pdf->SetCreator('Université de Kara, dématérialisation');

        $pages = $pdf->setSourceFile(self::chemin());
        for ($p = 1; $p <= $pages; $p++) {
            $tpl = $pdf->importPage($p);
            $taille = $pdf->getTemplateSize($tpl);
            $pdf->AddPage($taille['width'] > $taille['height'] ? 'L' : 'P', [$taille['width'], $taille['height']]);
            $pdf->useTemplate($tpl, 0, 0, $taille['width'], $taille['height'], true);

            if ($p === $pages) {
                $this->remplir($pdf, $nom, $le);
                $this->cachet($pdf, $sr, $nom, $le);
            }
        }

        return $pdf->Output('', 'S');
    }

    /** Nom et date à leur place, à l'encre bleue, sur les pointillés. */
    private function remplir(\setasign\Fpdi\Tcpdf\Fpdi $pdf, string $nom, \DateTimeInterface $le): void
    {
        $pdf->SetTextColor(...self::ENCRE);
        $pdf->SetFont('helvetica', 'B', 10.5);
        $pdf->SetXY(self::CHAMP_NOM['x'], self::CHAMP_NOM['y']);
        $pdf->Cell(320, 12, $nom, 0, 0, 'L', false, '', 1);

        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->SetXY(self::CHAMP_DATE['x'], self::CHAMP_DATE['y']);
        $pdf->Cell(200, 12, $le->format('d/m/Y'), 0, 0, 'L');
    }

    /** Cachet rectangulaire vert : « Lu et approuvé », nom, identifiants, date, référence. */
    private function cachet(\setasign\Fpdi\Tcpdf\Fpdi $pdf, StudentRequest $sr, string $nom, \DateTimeInterface $le): void
    {
        ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h] = self::CACHET;
        $etudiant = $sr->student;

        // Fond très léger, double filet
        $pdf->setAlpha(0.07);
        $pdf->SetFillColor(...self::VERT);
        $pdf->Rect($x, $y, $w, $h, 'F');
        $pdf->setAlpha(1);
        $pdf->SetDrawColor(...self::VERT);
        $pdf->SetLineWidth(1.4);
        $pdf->Rect($x, $y, $w, $h, 'D');
        $pdf->SetLineWidth(0.4);
        $pdf->Rect($x + 3, $y + 3, $w - 6, $h - 6, 'D');

        $pdf->SetTextColor(...self::VERT);
        $largeur = $w - 12;

        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->SetXY($x + 6, $y + 7);
        $pdf->Cell($largeur, 11, 'LU ET APPROUVÉ', 0, 2, 'C');

        $pdf->SetFont('helvetica', '', 6.5);
        $pdf->Cell($largeur, 8, 'Charte acceptée en ligne  ·  Université de Kara', 0, 2, 'C');

        $pdf->SetFont('helvetica', 'B', 8.5);
        $pdf->Cell($largeur, 11, $nom, 0, 2, 'C', false, '', 1);

        $ids = array_filter([
            $etudiant?->user?->numero_identifiant ? 'N° ' . $etudiant->user->numero_identifiant : null,
            $etudiant?->numero_suivi ? 'Suivi ' . $etudiant->numero_suivi : null,
        ]);
        $pdf->SetFont('helvetica', '', 6.5);
        if ($ids) {
            $pdf->Cell($largeur, 8, implode('  ·  ', $ids), 0, 2, 'C', false, '', 1);
        }
        $pdf->Cell($largeur, 8, 'Le ' . $le->format('d/m/Y à H:i') . '  ·  Réf. ' . self::reference($sr), 0, 2, 'C', false, '', 1);

        $pdf->SetTextColor(0, 0, 0);
    }
}
