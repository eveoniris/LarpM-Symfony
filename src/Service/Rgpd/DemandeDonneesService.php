<?php

declare(strict_types=1);

namespace App\Service\Rgpd;

use App\Entity\DemandeDonnees;
use App\Entity\ExportDonnees;
use App\Entity\User;
use App\Enum\DemandeDonneesType;
use App\Enum\DonneesBloc;
use App\Enum\PersonnageChoix;
use App\Repository\DemandeDonneesRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Orchestration des demandes de données personnelles : création, confirmation, annulation, export.
 *
 * L'effacement lui-même est exécuté plus tard par la commande de traitement (après le délai de
 * rétractation) ; un export seul est exécuté dès la confirmation.
 */
class DemandeDonneesService
{
    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DemandeDonneesRepository $repository,
        private readonly AnonymisationService $anonymisation,
        private readonly ExportDonneesService $exportDonnees,
        private readonly ExportLienService $exportLien,
        private readonly ManifestationService $manifestation,
        #[Autowire('%kernel.secret%')]
        #[\SensitiveParameter]
        private readonly string $secret,
    ) {
    }

    /** Empreinte de l'email utilisée dans le registre (jamais l'email en clair). */
    public function pseudonymiser(string $email): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($email)), $this->secret);
    }

    /**
     * Ce que la personne verra avant de choisir : blocages éventuels et personnages concernés.
     *
     * @return array{participationsAVenir: int, personnages: list<array{id: int, nom: string, heritier: bool}>, demandeOuverte: ?DemandeDonnees}
     */
    public function apercu(User $user, ?DateTimeImmutable $now = null): array
    {
        $userId = (int) $user->getId();
        $avecHeritier = $this->anonymisation->personnagesAvecHeritier($userId);
        $personnages = [];

        foreach ($this->anonymisation->personnagesDuCompte($userId) as $id) {
            $personnages[] = [
                'id' => $id,
                'nom' => (string) $this->entityManager->getConnection()->fetchOne('SELECT nom FROM personnage WHERE id = :id', ['id' => $id]),
                'heritier' => in_array($id, $avecHeritier, true),
            ];
        }

        return [
            'participationsAVenir' => $this->anonymisation->compterParticipationsAVenir($userId, $now),
            'personnages' => $personnages,
            'demandeOuverte' => $this->repository->findOuvertesPourUser($user)[0] ?? null,
        ];
    }

    /**
     * @param list<DonneesBloc>           $blocs            blocs à effacer (ignorés pour un export ou une désactivation)
     * @param array<int, PersonnageChoix> $choixPersonnages choix par id de personnage (uniquement ceux du compte)
     */
    // @mago-expect lint:excessive-parameter-list
    public function creer(
        User $user,
        DemandeDonneesType $type,
        array $blocs = [],
        array $choixPersonnages = [],
        PersonnageChoix $choixParDefaut = PersonnageChoix::CONSERVER,
        bool $exportAvant = true,
        int $exportJours = ExportDonnees::JOURS_DEFAUT,
        ?DateTimeImmutable $now = null,
    ): DemandeDonnees {
        if (!$type->proposable()) {
            throw new \InvalidArgumentException(sprintf('Le type %s n\'est pas une demande de la personne.', $type->value));
        }

        if ([] !== $this->repository->findOuvertesPourUser($user)) {
            throw new \DomainException('Une demande est déjà en cours pour ce compte.');
        }

        $mesPersonnages = $this->anonymisation->personnagesDuCompte((int) $user->getId());
        $choixValides = [];
        foreach ($choixPersonnages as $id => $choix) {
            if (in_array($id, $mesPersonnages, true)) {
                $choixValides[$id] = $choix->value;
            }
        }

        $blocsRetenus = match ($type) {
            DemandeDonneesType::EFFACEMENT_TOTAL => DonneesBloc::cases(),
            DemandeDonneesType::EFFACEMENT_PARTIEL => array_values(array_filter($blocs, static fn (DonneesBloc $b): bool => DonneesBloc::COMPTE !== $b)),
            default => [],
        };

        $demande = new DemandeDonnees($type, $this->pseudonymiser($user->getEmail()), $user, $now);
        $demande->setPerimetre([
            'blocs' => array_map(static fn (DonneesBloc $b): string => $b->value, $blocsRetenus),
            'personnages' => $choixValides,
            'personnage_par_defaut' => $choixParDefaut->value,
            'export_avant' => $type->efface() && $exportAvant,
            'export_jours' => max(ExportDonnees::JOURS_MIN, min(ExportDonnees::JOURS_MAX, $exportJours)),
        ]);

        $this->entityManager->persist($demande);
        $this->entityManager->flush();

        // Une demande est une manifestation de la personne : elle repousse la purge des comptes inactifs.
        $this->manifestation->enregistrer((int) $user->getId(), $now);

        return $demande;
    }

    /**
     * La personne a cliqué sur le lien du mail.
     *
     * Un export seul est exécuté tout de suite. Pour un effacement avec export préalable, l'export est
     * généré maintenant (la demande reste confirmée, l'effacement attend le téléchargement, l'expiration
     * ou la révocation du lien). Sinon rien n'est généré.
     *
     * @return array{export: ExportDonnees, jeton: string}|null l'export prêt à envoyer par mail
     */
    public function confirmer(DemandeDonnees $demande, ?DateTimeImmutable $now = null): ?array
    {
        $demande->confirmer($now);
        $this->entityManager->flush();

        if (DemandeDonneesType::EXPORT === $demande->getType()) {
            return $this->executerExport($demande, $now);
        }

        if ($demande->getType()->efface() && true === ($demande->getPerimetre()['export_avant'] ?? false)) {
            $genere = $this->genererExport($demande, $now);

            return ['export' => $genere['export'], 'jeton' => $genere['jeton']];
        }

        return null;
    }

    /**
     * Génère le zip de la personne et son lien temporaire, et clôt la demande si c'est un export seul.
     *
     * @return array{export: ExportDonnees, jeton: string}
     */
    public function executerExport(DemandeDonnees $demande, ?DateTimeImmutable $now = null): array
    {
        $genere = $this->genererExport($demande, $now);

        if (DemandeDonneesType::EXPORT === $demande->getType()) {
            $jours = (int) ($demande->getPerimetre()['export_jours'] ?? ExportDonnees::JOURS_DEFAUT);
            $demande->setRapport([
                [
                    'bloc' => 'export',
                    'statut' => 'exporte',
                    'detail' => sprintf('Export généré (%d fichier(s), %d octets)', $genere['resume']['fichiers'], $genere['resume']['taille']),
                    'raison' => 'Lien valable ' . $jours . ' jour(s)',
                ],
            ]);
            $demande->marquerExecutee(false, null, $now);
            $this->entityManager->flush();
        }

        return ['export' => $genere['export'], 'jeton' => $genere['jeton']];
    }

    /**
     * Génère le zip et son lien sans toucher au statut de la demande.
     *
     * @return array{export: ExportDonnees, jeton: string, resume: array{fichiers: int, taille: int}}
     */
    private function genererExport(DemandeDonnees $demande, ?DateTimeImmutable $now): array
    {
        $userId = $demande->getUser()?->getId();
        if (null === $userId) {
            throw new \LogicException('La demande n\'est plus rattachée à un compte, export impossible.');
        }

        $temporaire = sys_get_temp_dir() . '/export-' . bin2hex(random_bytes(8)) . '.zip';
        $resume = $this->exportDonnees->genererZip($userId, $temporaire, $now);
        $jours = (int) ($demande->getPerimetre()['export_jours'] ?? ExportDonnees::JOURS_DEFAUT);
        $resultat = $this->exportLien->creer($demande, $temporaire, $jours, $now);

        return ['export' => $resultat['export'], 'jeton' => $resultat['jeton'], 'resume' => ['fichiers' => $resume['fichiers'], 'taille' => $resume['taille']]];
    }

    public function annuler(DemandeDonnees $demande): void
    {
        $demande->annuler();
        $this->entityManager->flush();
    }
}
