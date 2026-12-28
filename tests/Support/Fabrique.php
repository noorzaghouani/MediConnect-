<?php

namespace App\Tests\Support;

use App\Entity\Administrateur;
use App\Entity\Consultation;
use App\Entity\Disponibilite;
use App\Entity\DocumentMedical;
use App\Entity\DossierMedical;
use App\Entity\LigneOrdonnance;
use App\Entity\Medecin;
use App\Entity\Ordonnance;
use App\Entity\Patient;
use App\Entity\RendezVous;
use App\Entity\Speciality;
use App\Entity\User;
use App\Enum\Genre;
use App\Enum\Langue;
use App\Enum\StatutRendezVous;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class Fabrique
{
    public const string MOT_DE_PASSE = 'Mot-de-passe-1';

    private static int $numero = 0;
    private static ?string $empreinte = null;

    public function __construct(private readonly \Closure $entityManager)
    {
    }

    public function patient(string $nom = 'Patient'): Patient
    {
        return $this->enregistrer($this->decrire(new Patient(), $nom));
    }

    public function administrateur(): Administrateur
    {
        return $this->enregistrer($this->decrire(new Administrateur(), 'Admin'));
    }

    public function medecin(string $nom = 'Medecin', bool $verifie = true, ?Speciality $specialite = null): Medecin
    {
        return $this->enregistrer(
            $this->decrire(new Medecin(), $nom)
                ->setEstVerifie($verifie)
                ->setSpecialite($specialite ?? $this->specialite('Spécialité '.++self::$numero)),
        );
    }

    public function specialite(string $nom): Speciality
    {
        return $this->enregistrer(new Speciality()->setNom($nom));
    }

    public function creneau(Medecin $medecin, string $debut = 'tomorrow 10:00'): Disponibilite
    {
        $debut = new \DateTimeImmutable($debut);

        return $this->enregistrer(new Disponibilite($medecin, $debut, $debut->modify('+20 minutes')));
    }

    public function creneauReserve(Medecin $medecin): Disponibilite
    {
        $creneau = $this->creneau($medecin);
        $this->enregistrer(new RendezVous($this->patient(), $creneau));

        return $creneau;
    }

    public function rendezVous(
        Patient $patient,
        Medecin $medecin,
        string $debut = 'tomorrow 10:00',
        StatutRendezVous $statut = StatutRendezVous::EnAttente,
    ): RendezVous {
        $rendezVous = new RendezVous($patient, $this->creneau($medecin, $debut));
        if (StatutRendezVous::Annule === $statut) {
            $rendezVous->annuler();
        }
        new \ReflectionProperty(RendezVous::class, 'statut')->setValue($rendezVous, $statut);

        return $this->enregistrer($rendezVous);
    }

    public function dossier(Patient $patient): DossierMedical
    {
        return ($this->entityManager)()->getRepository(DossierMedical::class)->findOneBy(['patient' => $patient])
            ?? $this->enregistrer(new DossierMedical($patient));
    }

    public function document(Patient $patient): DocumentMedical
    {
        return $this->enregistrer(new DocumentMedical($this->dossier($patient), 'Analyse de sang', 'analyse.pdf'));
    }

    public function consultation(Patient $patient, Medecin $medecin, string $motif = 'Fièvre', string $date = 'now'): Consultation
    {
        $consultation = new Consultation($this->dossier($patient), $medecin)->setMotif($motif)->setDiagnostic('Grippe');
        new \ReflectionProperty(Consultation::class, 'date')->setValue($consultation, new \DateTimeImmutable($date));

        return $this->enregistrer($consultation);
    }

    public function ordonnance(Patient $patient, Medecin $medecin, string $medicament = 'Paracétamol 500mg'): Ordonnance
    {
        return $this->enregistrer(
            new Ordonnance($medecin)->setPatient($patient)->addLigne(self::ligne($medicament)),
        );
    }

    public static function diplome(): UploadedFile
    {
        $fichier = (string) tempnam(sys_get_temp_dir(), 'mc_');
        file_put_contents($fichier, "%PDF-1.4\n%%EOF\n");

        return new UploadedFile($fichier, 'diplome.pdf', 'application/pdf', test: true);
    }

    public static function ligne(string $medicament): LigneOrdonnance
    {
        return new LigneOrdonnance()
            ->setMedicament($medicament)
            ->setPosologie('1 comprimé')
            ->setFrequence('3 fois par jour')
            ->setDureeJours(7);
    }

    private function decrire(User $compte, string $nom): User
    {
        return $compte
            ->setNom($nom)
            ->setPrenom('Prenom')
            ->setEmail(\sprintf('compte%d@example.test', ++self::$numero))
            ->setPassword(self::$empreinte ??= password_hash(self::MOT_DE_PASSE, \PASSWORD_BCRYPT, ['cost' => 4]))
            ->setTelephone('+21620123456')
            ->setGenre(Genre::Femme)
            ->setDateNaissance(new \DateTimeImmutable('1990-01-01'))
            ->setLangue(Langue::Francais);
    }

    private function enregistrer(object $entite): object
    {
        ($this->entityManager)()->persist($entite);
        ($this->entityManager)()->flush();

        return $entite;
    }
}
