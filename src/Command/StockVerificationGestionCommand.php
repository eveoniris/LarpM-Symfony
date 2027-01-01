<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\StockEmprunt;
use App\Entity\StockLocalisation;
use App\Entity\StockMouvement;
use App\Entity\StockObjet;
use App\Entity\StockPanier;
use App\Entity\StockRangement;
use App\Entity\StockTag;
use App\Entity\User;
use App\Service\StockDossierService;
use App\Service\StockLocalisationService;
use App\Service\StockObjetService;
use App\Service\StockPanierService;
use App\Service\StockRangementService;
use App\Service\StockPersonneService;
use App\Service\StockRechercheService;
use App\Service\StockResponsableService;
use App\Service\StockRetourService;
use App\Service\StockTagService;
use App\Service\StockTransfertService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:stock:verifier-gestion', description: 'Teste les services de gestion du stock (étiquettes, localisations, objets, transferts, dossiers). Rien n’est conservé.')]
final class StockVerificationGestionCommand extends Command
{
    use StockTestGestionTrait;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StockTagService $tags,
        private readonly StockLocalisationService $localisations,
        private readonly StockRangementService $rangements,
        private readonly StockResponsableService $responsables,
        private readonly StockObjetService $objets,
        private readonly StockTransfertService $transferts,
        private readonly StockDossierService $dossiers,
        private readonly StockRetourService $retours,
        private readonly StockPanierService $panier,
        private readonly StockRechercheService $recherche,
        private readonly StockPersonneService $personnes,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('mode', InputArgument::OPTIONAL, 'tout | objets | localisations | transferts | dossiers | panier', 'tout');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $mode = (string) $input->getArgument('mode');

        $utilisateur = $this->em->getRepository(User::class)->findOneBy([]);
        if (!$utilisateur instanceof User) {
            $io->error('Aucun utilisateur en base : impossible de tester (un responsable est nécessaire).');

            return 1;
        }

        $this->demarrer($this->em);
        try {
            $jeu = $this->preparer($io);
            if (in_array($mode, ['tout', 'objets'], true)) {
                $this->testerObjets($io, $jeu);
            }
            if (in_array($mode, ['tout', 'localisations'], true)) {
                $this->testerLocalisations($io, $jeu, $utilisateur);
            }
            if (in_array($mode, ['tout', 'transferts'], true)) {
                $this->testerTransferts($io, $jeu, $utilisateur);
            }
            if (in_array($mode, ['tout', 'dossiers'], true)) {
                $this->testerDossiers($io, $jeu, $utilisateur);
            }
            if (in_array($mode, ['tout', 'panier'], true)) {
                $this->testerPanier($io, $jeu, $utilisateur);
            }
        } catch (\Throwable $e) {
            $this->verifier($io, false, 'Le test s’est arrêté de façon inattendue', $e::class . ' : ' . $e->getMessage());
        }

        return $this->terminer($this->em, $io);
    }

    /**
     * @return array<string, mixed>
     */
    private function preparer(SymfonyStyle $io): array
    {
        $io->section('Préparation (données temporaires)');
        $s = strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));

        $loc1 = $this->localisations->creer('Test A ' . $s, 'za' . $s, 'test');
        $loc2 = $this->localisations->creer('Test B ' . $s, 'zb' . $s, 'test');
        $rg1 = $this->rangements->creer($loc1, 'r1');
        $rg2 = $this->rangements->creer($loc2, 'r2');
        $tagA = $this->tags->creer('ZZ Tag A ' . $s);
        $tagB = $this->tags->creer('ZZ Tag B ' . $s, null, false);

        $this->verifier($io, null !== $loc1->getId() && null !== $rg2->getId() && null !== $tagA->getId(), 'Jeu de test créé (2 localisations, 2 rangements, 2 étiquettes)');

        return compact('s', 'loc1', 'loc2', 'rg1', 'rg2', 'tagA', 'tagB');
    }

    /**
     * @param array<string, mixed> $j
     *
     * @return array<string, mixed>
     */
    private function donneesObjet(array $j, string $numero, int $nombre = 10): array
    {
        return [
            'numero' => $numero,
            'nom' => 'Objet test',
            'nature' => 'HRP',
            'description' => null,
            'localisation' => $j['loc1'],
            'rangement' => $j['rg1'],
            'etat' => 'Bon état',
            'proprietaire' => 'Test',
            'nombre' => $nombre,
            'unite' => 'U',
            'empruntable' => true,
        ];
    }

    /**
     * @param array<string, mixed> $j
     */
    private function testerObjets(SymfonyStyle $io, array &$j): void
    {
        $io->section('Objets et étiquettes');
        $s = $j['s'];

        $this->refuser($io, fn () => $this->tags->creer(strtolower('zz tag a ' . $s)), 'déjà', 'Étiquette en double refusée (casse ignorée)');
        $this->refuser($io, fn () => $this->localisations->creer('Autre', strtolower('za' . $s)), 'déjà', 'Code de localisation en double refusé');
        $this->verifier($io, 'ZA' . $s === $j['loc1']->getCode(), 'Code de localisation enregistré en majuscules');
        $this->refuser($io, fn () => $this->rangements->creer($j['loc1'], 'R1'), 'déjà', 'Code de rangement en double refusé dans la même localisation');
        $this->reussir($io, fn () => $this->rangements->creer($j['loc2'], 'r1'), 'Même code de rangement accepté dans une autre localisation');

        $numero = 'LOG-ZA' . $s . '-R1001';
        $objet = $this->reussir($io, fn () => $this->objets->creer($this->donneesObjet($j, $numero), [$j['tagA']->getId()]), 'Objet créé avec une étiquette existante');
        if ($objet instanceof StockObjet) {
            $j['objet'] = $objet;
            $this->verifier($io, 1 === (int) $this->scalaire($this->em, 'SELECT COUNT(*) FROM stock_objet WHERE numero = ?', [$numero]), 'Objet bien enregistré en base');
            $this->verifier($io, 1 === $objet->getTags()->count(), 'L’étiquette est rattachée à l’objet');
            $this->verifier($io, 'En stock' === $objet->getStatut(), 'Statut initial « En stock »');
        }

        $this->refuser($io, fn () => $this->objets->creer($this->donneesObjet($j, $numero)), 'déjà utilisé', 'Numéro d’objet en double refusé');
        $this->refuser($io, fn () => $this->objets->creer($this->donneesObjet($j, 'LOG-X-T2'), [$j['tagB']->getId()]), 'tag', 'Étiquette inactive refusée');
        $this->refuser($io, fn () => $this->objets->creer($this->donneesObjet($j, 'LOG-X-T3'), [987654321]), 'tag', 'Étiquette inexistante refusée (pas de création à la volée)');
        $this->refuser($io, fn () => $this->objets->creer($this->donneesObjet($j, 'LOG-X-T4', -1)), 'quantité', 'Quantité négative refusée');
        $this->verifier(
            $io,
            0 === (int) $this->scalaire($this->em, "SELECT COUNT(*) FROM stock_objet WHERE numero IN ('LOG-X-T2','LOG-X-T3','LOG-X-T4')"),
            'Aucun objet n’a été créé par les tentatives refusées',
        );

        $vide = $this->tags->creer('ZZ Vide ' . $s);
        $idVide = $vide->getId();
        $this->reussir($io, fn () => $this->tags->supprimer($vide), 'Étiquette inutilisée supprimée');
        $this->verifier($io, 0 === (int) $this->scalaire($this->em, 'SELECT COUNT(*) FROM stock_tag WHERE id = ?', [$idVide]), 'L’étiquette n’existe plus en base');
        $this->refuser($io, fn () => $this->tags->supprimer($j['tagA']), 'utilisent', 'Suppression d’une étiquette utilisée refusée');

        if (isset($j['objet'])) {
            $this->reussir($io, fn () => $this->objets->modifier($j['objet'], ['nom' => 'Nom modifié', 'nombre' => 12]), 'Modification du nom et de la quantité');
            $this->verifier($io, 12 === (int) $this->scalaire($this->em, 'SELECT nombre FROM stock_objet WHERE id = ?', [$j['objet']->getId()]), 'Nouvelle quantité bien enregistrée en base');
            $this->reussir($io, fn () => $this->objets->modifier($j['objet'], ['nombre' => 0]), 'Quantité mise à zéro');
            $this->verifier(
                $io,
                'Hors stock' === (string) $this->scalaire($this->em, 'SELECT statut FROM stock_objet WHERE id = ?', [$j['objet']->getId()]),
                'Une quantité nulle place l’objet « Hors stock » (base)',
            );
        }
    }

    /**
     * @param array<string, mixed> $j
     */
    private function testerLocalisations(SymfonyStyle $io, array &$j, User $utilisateur): void
    {
        $io->section('Localisations, rangements et responsables');

        $a = $this->reussir($io, fn () => $this->responsables->affecter($j['loc1'], $utilisateur), 'Responsable affecté à la localisation');
        if (null !== $a) {
            $id = $a->getId();
            $this->refuser($io, fn () => $this->responsables->affecter($j['loc1'], $utilisateur), '', 'Responsable déjà actif : ajout refusé');
            $this->reussir($io, fn () => $this->responsables->definirActif($a, false), 'Responsable désactivé');
            $b = $this->reussir($io, fn () => $this->responsables->affecter($j['loc1'], $utilisateur), 'Responsable réaffecté (réactivation)');
            $this->verifier($io, null !== $b && $b->getId() === $id, 'La même ligne a été réactivée (pas de doublon)');
            $this->verifier(
                $io,
                1 === (int) $this->scalaire($this->em, 'SELECT COUNT(*) FROM stock_localisation_responsable WHERE localisation_id = ?', [$j['loc1']->getId()]),
                'Une seule association en base',
            );
        }

        $vide = $this->localisations->creer('Vide', 'zv' . $j['s']);
        $idVide = $vide->getId();
        $this->responsables->affecter($vide, $utilisateur);
        $this->reussir($io, fn () => $this->localisations->supprimer($vide), 'Localisation vide supprimée (avec son responsable)');
        $this->verifier(
            $io,
            0 === (int) $this->scalaire($this->em, 'SELECT COUNT(*) FROM stock_localisation WHERE id = ?', [$idVide])
            && 0 === (int) $this->scalaire($this->em, 'SELECT COUNT(*) FROM stock_localisation_responsable WHERE localisation_id = ?', [$idVide]),
            'Localisation et associations supprimées en base',
        );
        $this->refuser($io, fn () => $this->localisations->supprimer($j['loc1']), 'rangement', 'Suppression d’une localisation avec rangements refusée');

        $rgMobile = $this->rangements->creer($j['loc1'], 'mob');
        $num = 'LOG-ZA' . $j['s'] . '-MOB01';
        $objet = $this->objets->creer(['rangement' => $rgMobile] + $this->donneesObjet($j, $num, 4));
        $avant = (int) $this->scalaire($this->em, 'SELECT COUNT(*) FROM stock_mouvement');
        $deplaces = $this->reussir($io, fn () => $this->rangements->modifier($rgMobile, 'mob', null, null, null, true, $j['loc2'], $utilisateur), 'Rangement déplacé vers une autre localisation');
        $this->verifier($io, 1 === $deplaces, 'Un objet a suivi le rangement', 'objets déplacés : ' . var_export($deplaces, true));
        $this->verifier(
            $io,
            (int) $this->scalaire($this->em, 'SELECT localisation_id FROM stock_objet WHERE id = ?', [$objet->getId()]) === $j['loc2']->getId(),
            'L’objet est bien dans la nouvelle localisation (base)',
        );
        $this->verifier($io, ($avant + 1) === (int) $this->scalaire($this->em, 'SELECT COUNT(*) FROM stock_mouvement'), 'Un mouvement a été enregistré');
    }

    /**
     * @param array<string, mixed> $j
     */
    private function testerTransferts(SymfonyStyle $io, array &$j, User $utilisateur): void
    {
        $io->section('Transferts');
        $s = $j['s'];
        $source = $this->objets->creer($this->donneesObjet($j, 'LOG-ZA' . $s . '-T0001', 10), [$j['tagA']->getId()]);
        $id = $source->getId();

        $this->refuser(
            $io,
            fn () => $this->transferts->transferer($source, 11, $j['loc2'], $j['rg2'], $utilisateur, 'LOG-ZB' . $s . '-T0002'),
            '',
            'Transfert au-delà de la quantité disponible refusé',
        );
        $this->refuser(
            $io,
            fn () => $this->transferts->transferer($source, 4, $j['loc2'], $j['rg2'], $utilisateur, 'LOG-ZA' . $s . '-T0001'),
            'déjà',
            'Transfert partiel avec un numéro déjà utilisé refusé',
        );
        $this->refuser($io, fn () => $this->transferts->transferer($source, 4, $j['loc2'], $j['rg2'], $utilisateur, null), '', 'Transfert partiel sans nouveau numéro refusé');
        $inactive = $this->localisations->creer('Inactive', 'zi' . $s, null, false);
        $this->refuser($io, fn () => $this->transferts->transferer($source, 4, $inactive, null, $utilisateur, 'LOG-ZI' . $s . '-T0003'), '', 'Destination inactive refusée');

        $mvt = $this->reussir($io, fn () => $this->transferts->transferer($source, 4, $j['loc2'], $j['rg2'], $utilisateur, 'LOG-ZB' . $s . '-T0002', 'test partiel'), 'Transfert partiel réussi');
        if ($mvt instanceof StockMouvement) {
            $nouvelle = $mvt->getObjetDestination() ?? throw new \LogicException('Fiche de destination absente.');
            $this->verifier($io, 6 === (int) $this->scalaire($this->em, 'SELECT nombre FROM stock_objet WHERE id = ?', [$id]), 'Fiche d’origine : 10 - 4 = 6 (base)');
            $this->verifier($io, 4 === (int) $this->scalaire($this->em, 'SELECT nombre FROM stock_objet WHERE id = ?', [$nouvelle->getId()]), 'Nouvelle fiche : 4 unités (base)');
            $this->verifier($io, 1 === $nouvelle->getTags()->count(), 'Les étiquettes sont copiées sur la nouvelle fiche');
            $this->verifier($io, $nouvelle->getId() !== $id, 'La nouvelle fiche est distincte de la fiche d’origine');
        }

        $total = $this->reussir($io, fn () => $this->transferts->transferer($source, 6, $j['loc2'], $j['rg2'], $utilisateur), 'Transfert total réussi');
        $this->verifier(
            $io,
            null !== $total && (int) $this->scalaire($this->em, 'SELECT localisation_id FROM stock_objet WHERE id = ?', [$id]) === $j['loc2']->getId(),
            'La fiche a changé de localisation (base)',
        );
    }

    /**
     * @param array<string, mixed> $j
     */
    private function testerDossiers(SymfonyStyle $io, array &$j, User $utilisateur): void
    {
        $io->section('Dossiers d’emprunt');
        $s = $j['s'];
        $o1 = $this->objets->creer($this->donneesObjet($j, 'LOG-ZA' . $s . '-D0001', 10));
        $o2 = $this->objets->creer($this->donneesObjet($j, 'LOG-ZA' . $s . '-D0002', 3));

        $lignes = $this->reussir(
            $io,
            fn () => $this->dossiers->lignesDepuisNumeros([['numero' => $o1->getNumero(), 'quantite' => '4'], ['numero' => '', 'quantite' => ''], ['numero' => $o2->getNumero(), 'quantite' => 1]]),
            'Saisies converties en lignes (ligne vide ignorée)',
        );
        $this->verifier($io, is_array($lignes) && 2 === count($lignes), 'Deux lignes retenues');
        $this->refuser($io, fn () => $this->dossiers->lignesDepuisNumeros([['numero' => 'INCONNU-999', 'quantite' => 1]]), 'Aucun objet', 'Numéro d’objet inconnu refusé');
        $this->refuser($io, fn () => $this->dossiers->lignesDepuisNumeros([['numero' => $o1->getNumero(), 'quantite' => '1.5']]), 'entier', 'Quantité décimale refusée');

        $emprunt = (new StockEmprunt())->setDateEmprunt(new \DateTimeImmutable('today'));
        $emprunt
            ->setNumeroDossier('ZZ-' . $s)
            ->setNomEmprunteur('Testeur')
            ->setTelephone('0600000000')
            ->setRaisonEmprunt('Test')
            ->setLieuUtilisation('Ici')
            ->setMontantCaution('50.00');
        $dossier = $this->reussir($io, fn () => $this->dossiers->creerDossier($emprunt, $utilisateur, $lignes ?? []), 'Dossier créé');
        if (!$dossier instanceof StockEmprunt) {
            return;
        }

        $this->verifier(
            $io,
            4 === (int) $this->scalaire($this->em, 'SELECT quantite_empruntee FROM stock_emprunt_objet WHERE emprunt_id = ? AND objet_id = ?', [$dossier->getId(), $o1->getId()]),
            'Quantité empruntée enregistrée (base)',
        );
        $this->verifier($io, 10 === (int) $this->scalaire($this->em, 'SELECT nombre FROM stock_objet WHERE id = ?', [$o1->getId()]), 'L’emprunt ne diminue pas le stock physique');

        $this->refuser($io, fn () => $this->objets->modifier($o1, ['nombre' => 3]), '', 'Quantité inférieure à la quantité empruntée refusée');
        $this->refuser($io, fn () => $this->objets->modifier($o1, ['statut' => 'Hors stock']), '', '« Hors stock » refusé tant que l’objet est emprunté');
        $o1 = $this->em->find(StockObjet::class, $o1->getId()) ?? throw new \LogicException('Objet de test introuvable.');

        $this->reussir($io, fn () => $this->dossiers->ajouterLignes($dossier, [['objet' => $o1, 'quantite' => 2]]), 'Ajout d’une quantité à un objet déjà dans le dossier');
        $this->verifier(
            $io,
            6 === (int) $this->scalaire($this->em, 'SELECT quantite_empruntee FROM stock_emprunt_objet WHERE emprunt_id = ? AND objet_id = ?', [$dossier->getId(), $o1->getId()]),
            'Les quantités sont fusionnées sur une seule ligne (4 + 2 = 6)',
        );
        $this->refuser($io, fn () => $this->dossiers->ajouterLignes($dossier, [['objet' => $o1, 'quantite' => 5]]), '', 'Ajout au-delà de la quantité disponible refusé');

        $cautions = [
            ['20.00', 'Partielle'],
            ['50.00', 'Non'],
            ['0.00',  'Oui'],
        ];
        foreach ($cautions as [$retenu, $attendu]) {
            $this->reussir($io, fn () => $this->dossiers->modifier($dossier, ['montantRetenu' => $retenu]), 'Caution retenue = ' . $retenu);
            $this->verifier($io, $attendu === $dossier->getCautionRendue(), 'Caution rendue : « ' . $attendu . ' »', 'obtenu : ' . var_export($dossier->getCautionRendue(), true));
        }

        $this->reussir($io, fn () => $this->dossiers->modifier($dossier, ['statutDossier' => 'Litige']), 'Passage du dossier en « Litige »');
        $this->reussir($io, fn () => $this->dossiers->modifier($dossier, ['statutDossier' => 'En cours']), 'Retour du dossier en « En cours »');

        $dossier = $this->em->find(StockEmprunt::class, $dossier->getId()) ?? throw new \LogicException('Dossier de test introuvable.');
        $saisies = [];
        foreach ($dossier->getStockEmpruntObjets() as $ligne) {
            $saisies[] = ['empruntObjet' => $ligne, 'quantite' => $ligne->getQuantiteRestante(), 'etatReception' => 'Bon état'];
        }
        $this->reussir($io, fn () => $this->retours->enregistrerRetour($dossier, $utilisateur, $saisies), 'Retour complet enregistré');
        $this->verifier($io, 'Clôturé' === (string) $this->scalaire($this->em, 'SELECT statut_dossier FROM stock_emprunt WHERE id = ?', [$dossier->getId()]), 'Le dossier est clôturé (base)');
        $this->refuser($io, fn () => $this->dossiers->ajouterLignes($dossier, [['objet' => $o2, 'quantite' => 1]]), '', 'Ajout sur un dossier clôturé refusé');
    }

    /**
     * @param array<string, mixed> $j
     */
    private function testerPanier(SymfonyStyle $io, array &$j, User $utilisateur): void
    {
        $io->section('Panier d’emprunt et demandes');
        $s = $j['s'];
        $o1 = $this->objets->creer($this->donneesObjet($j, 'LOG-ZA' . $s . '-P0001', 10));
        $o2 = $this->objets->creer($this->donneesObjet($j, 'LOG-ZA' . $s . '-P0002', 3));
        $o3 = $this->objets->creer(array_merge($this->donneesObjet($j, 'LOG-ZA' . $s . '-P0003', 5), ['empruntable' => false]));
        $ligneSql = 'SELECT l.quantite FROM stock_panier_objet l JOIN stock_panier p ON p.id = l.panier_id WHERE p.utilisateur_id = ? AND p.statut = ? AND l.objet_id = ?';

        // --- composition du panier
        $this->reussir($io, fn () => $this->panier->ajouter($utilisateur, $o1, 2), 'Ajout de 2 unités au panier');
        $this->verifier($io, 2 === (int) $this->scalaire($this->em, $ligneSql, [$utilisateur->getId(), StockPanier::STATUT_EN_COURS, $o1->getId()]), 'Quantité 2 enregistrée dans le panier (base)');
        $this->reussir($io, fn () => $this->panier->ajouter($utilisateur, $o1, 3), 'Nouvel ajout du même objet');
        $this->verifier(
            $io,
            5 === (int) $this->scalaire($this->em, $ligneSql, [$utilisateur->getId(), StockPanier::STATUT_EN_COURS, $o1->getId()]),
            'Les quantités du même objet sont additionnées (base)',
        );
        $this->refuser($io, fn () => $this->panier->ajouter($utilisateur, $o1, 20), 'insuffisante', 'Ajout au-delà de la quantité disponible refusé');
        $this->refuser($io, fn () => $this->panier->ajouter($utilisateur, $o3, 1), 'empruntable', 'Objet non empruntable refusé');
        $this->refuser($io, fn () => $this->panier->ajouter($utilisateur, $o2, 0), 'supérieur', 'Quantité nulle refusée');

        $panier = $this->panier->panierEnCours($utilisateur);
        $ligne1 = null;
        foreach ($panier->getLignes() as $l) {
            if ($l->getObjet()?->getId() === $o1->getId()) {
                $ligne1 = $l;
            }
        }
        if (null === $ligne1) {
            $this->verifier($io, false, 'Ligne du panier retrouvée');

            return;
        }
        $this->reussir($io, fn () => $this->panier->modifierQuantite($utilisateur, $ligne1, 4), 'Quantité du panier modifiée');
        $this->verifier($io, 4 === (int) $this->scalaire($this->em, $ligneSql, [$utilisateur->getId(), StockPanier::STATUT_EN_COURS, $o1->getId()]), 'Nouvelle quantité enregistrée (base)');
        $this->reussir($io, fn () => $this->panier->ajouter($utilisateur, $o2, 1), 'Ajout d’un second objet');

        // --- validation du panier : contrôles
        $base = [
            'nomEmprunteur' => 'Testeur Panier',
            'telephone' => '0600000000',
            'email' => 'test@example.org',
            'dateRetourPrevue' => new \DateTimeImmutable('+7 days'),
            'memesRaisonEtLieu' => true,
            'raisonEmprunt' => 'Usage en jeu',
            'lieuUtilisation' => 'LH7 - grande tente',
        ];
        $this->refuser($io, fn () => $this->panier->demander($utilisateur, array_merge($base, ['telephone' => ''])), 'téléphone', 'Téléphone obligatoire');
        $this->refuser(
            $io,
            fn () => $this->panier->demander($utilisateur, array_merge($base, ['dateRetourPrevue' => new \DateTimeImmutable('-2 days')])),
            'passé',
            'Date de retour dans le passé refusée',
        );
        $this->refuser($io, fn () => $this->panier->demander($utilisateur, array_merge($base, ['raisonEmprunt' => ''])), 'raison', 'Raison obligatoire quand elle est commune');
        $this->refuser($io, fn () => $this->panier->demander($utilisateur, array_merge($base, ['lieuUtilisation' => ' '])), 'lieu', 'Lieu obligatoire quand il est commun');
        $this->refuser(
            $io,
            fn () => $this->panier->demander($utilisateur, array_merge($base, ['memesRaisonEtLieu' => false, 'lignes' => []])),
            'obligatoire pour l’objet',
            'Raison et lieu obligatoires pour chaque objet quand ils diffèrent',
        );

        // --- demande 1 : mêmes raison et lieu pour tous les objets
        $demande1 = $this->reussir(
            $io,
            fn () => $this->panier->demander($utilisateur, array_merge($base, ['royaume' => 'Test R', 'groupe' => 'Test G'])),
            'Demande envoyée (mêmes raison et lieu, avec une instance)',
        );
        if (!$demande1 instanceof StockPanier) {
            return;
        }
        $num1 = (string) $demande1->getNumeroDemande();
        $this->verifier(
            $io,
            '[Royaume : Test R | Groupe : Test G] Usage en jeu' === (string) $this->scalaire($this->em, 'SELECT raison_emprunt FROM stock_panier WHERE id = ?', [$demande1->getId()]),
            'Royaume et groupe choisis ajoutés devant la raison (base)',
        );
        $this->reussir($io, fn () => $this->panier->instancesDuRoyaume(), 'Liste des instances du Royaume lue sans erreur');
        $this->verifier($io, StockPanier::STATUT_DEMANDE === $this->panier->statutAffiche($demande1), 'Statut affiché « Demandé » avant traitement');
        $this->verifier($io, 1 === preg_match('/^EMP-' . date('Y-m') . '-\d{3}$/', $num1), 'Numéro au format EMP-AAAA-MM-NNN', $num1);
        $this->verifier($io, StockPanier::STATUT_DEMANDE === (string) $this->scalaire($this->em, 'SELECT statut FROM stock_panier WHERE id = ?', [$demande1->getId()]), 'Statut « Demandé » (base)');
        $this->verifier(
            $io,
            1 === (int) $this->scalaire($this->em, 'SELECT memes_raison_et_lieu FROM stock_panier WHERE id = ?', [$demande1->getId()]),
            'Case « mêmes raison et lieu » enregistrée (base)',
        );
        $this->verifier($io, 10 === (int) $this->scalaire($this->em, 'SELECT nombre FROM stock_objet WHERE id = ?', [$o1->getId()]), 'Une demande ne touche pas au stock physique');
        $this->verifier($io, 0 === (int) $this->scalaire($this->em, 'SELECT COUNT(*) FROM stock_emprunt WHERE numero_dossier = ?', [$num1]), 'Aucun dossier tant que la logistique n’a pas accepté');

        // --- demande 2 : raison et lieu différents par objet
        $this->reussir($io, fn () => $this->panier->ajouter($utilisateur, $o1, 2), 'Nouveau panier : ajout d’un objet');
        $this->reussir($io, fn () => $this->panier->ajouter($utilisateur, $o2, 1), 'Nouveau panier : ajout d’un second objet');
        $panier2 = $this->panier->panierEnCours($utilisateur);
        $saisiesLignes = [];
        foreach ($panier2->getLignes() as $l) {
            $saisiesLignes[(int) $l->getId()] = ['raison' => 'Raison ' . $l->getObjet()?->getNumero(), 'lieu' => 'Lieu ' . $l->getObjet()?->getNumero()];
        }
        $demande2 = $this->reussir(
            $io,
            fn () => $this->panier->demander($utilisateur, array_merge($base, ['memesRaisonEtLieu' => false, 'raisonEmprunt' => '', 'lieuUtilisation' => '', 'lignes' => $saisiesLignes])),
            'Demande envoyée (raison et lieu par objet)',
        );
        if (!$demande2 instanceof StockPanier) {
            return;
        }
        $num2 = (string) $demande2->getNumeroDemande();
        $this->verifier($io, $num2 > $num1, 'Le numéro suivant est incrémenté', $num1 . ' puis ' . $num2);
        $this->verifier($io, 0 === (int) $this->scalaire($this->em, 'SELECT memes_raison_et_lieu FROM stock_panier WHERE id = ?', [$demande2->getId()]), 'Case décochée enregistrée (base)');
        $this->verifier(
            $io,
            2 === (int) $this->scalaire($this->em, 'SELECT COUNT(*) FROM stock_panier_objet WHERE panier_id = ? AND raison_emprunt IS NOT NULL AND lieu_utilisation IS NOT NULL', [$demande2->getId()]),
            'Raison et lieu enregistrés pour chaque objet (base)',
        );

        // --- la logistique accepte la demande 1
        $this->refuser($io, fn () => $this->panier->refuser($demande1, $utilisateur, ''), 'motif', 'Refus sans motif refusé');
        $emprunt1 = $this->reussir($io, fn () => $this->panier->accepter($demande1, $utilisateur, '0'), 'Demande acceptée : dossier créé');
        if ($emprunt1 instanceof StockEmprunt) {
            $id = $emprunt1->getId();
            $this->verifier($io, $num1 === (string) $this->scalaire($this->em, 'SELECT numero_dossier FROM stock_emprunt WHERE id = ?', [$id]), 'Le dossier porte le numéro de la demande (base)');
            $this->verifier($io, 'En cours' === (string) $this->scalaire($this->em, 'SELECT statut_dossier FROM stock_emprunt WHERE id = ?', [$id]), 'Dossier « En cours » (base)');
            $this->verifier(
                $io,
                1 === (int) $this->scalaire($this->em, 'SELECT memes_raison_et_lieu FROM stock_emprunt WHERE id = ?', [$id]),
                'Case « mêmes raison et lieu » reprise dans le dossier (base)',
            );
            $this->verifier(
                $io,
                'LH7 - grande tente' === (string) $this->scalaire($this->em, 'SELECT lieu_utilisation FROM stock_emprunt WHERE id = ?', [$id]),
                'Lieu d’utilisation repris dans le dossier (base)',
            );
            $this->verifier(
                $io,
                4 === (int) $this->scalaire($this->em, 'SELECT quantite_empruntee FROM stock_emprunt_objet WHERE emprunt_id = ? AND objet_id = ?', [$id, $o1->getId()]),
                'Quantité empruntée du dossier (base)',
            );
            $this->verifier(
                $io,
                (int) $utilisateur->getId() === (int) $this->scalaire($this->em, 'SELECT responsable_pret_sortie_id FROM stock_emprunt WHERE id = ?', [$id]),
                'La personne qui accepte est responsable de la sortie (base)',
            );
            $this->verifier(
                $io,
                StockPanier::STATUT_ACCEPTE === (string) $this->scalaire($this->em, 'SELECT statut FROM stock_panier WHERE id = ?', [$demande1->getId()])
                && $id === (int) $this->scalaire($this->em, 'SELECT emprunt_id FROM stock_panier WHERE id = ?', [$demande1->getId()]),
                'Demande « Accepté » et liée au dossier (base)',
            );
            $this->verifier($io, 10 === (int) $this->scalaire($this->em, 'SELECT nombre FROM stock_objet WHERE id = ?', [$o1->getId()]), 'Le stock physique n’est pas diminué');
            $this->reussir($io, fn () => $this->dossiers->changerResponsableSortie($emprunt1, 'Prénom Inconnu-Test'), 'Responsable de sortie saisi librement (nom non inscrit)');
            $this->verifier($io, 'Prénom Inconnu-Test' === (string) $this->scalaire($this->em, 'SELECT responsable_sortie_nom FROM stock_emprunt WHERE id = ?', [$id]), 'Nom libre enregistré (base)');
            $libelleInscrit = (string) $utilisateur->getUsername();
            $this->reussir($io, fn () => $this->dossiers->changerResponsableSortie($emprunt1, mb_strtoupper($libelleInscrit)), 'Responsable de sortie saisi avec le nom d’une personne inscrite');
            $this->verifier(
                $io,
                (int) $utilisateur->getId() === (int) $this->scalaire($this->em, 'SELECT responsable_pret_sortie_id FROM stock_emprunt WHERE id = ?', [$id])
                && null === $this->scalaire($this->em, 'SELECT responsable_sortie_nom FROM stock_emprunt WHERE id = ?', [$id]),
                'Personne inscrite reconnue : compte retenu, nom libre effacé (base)',
            );
            $this->refuser($io, fn () => $this->dossiers->changerResponsableSortie($emprunt1, '   '), 'prénom', 'Responsable de sortie vide refusé');
            $this->verifier($io, [] !== $this->personnes->rechercher($libelleInscrit), 'Les personnes inscrites sont proposées à la saisie');
            $this->verifier($io, StockPanier::STATUT_ACCEPTE === $this->panier->statutAffiche($demande1), 'Statut affiché « Accepté » tant que les objets ne sont pas rendus');
        }
        $this->refuser($io, fn () => $this->panier->accepter($demande1, $utilisateur, '0'), 'Demandé', 'Une demande déjà acceptée ne peut plus être acceptée');

        // --- demande 2 acceptée : raison et lieu par objet reportés sur les lignes du dossier
        $emprunt2 = $this->reussir($io, fn () => $this->panier->accepter($demande2, $utilisateur, '0'), 'Seconde demande acceptée');
        if ($emprunt2 instanceof StockEmprunt) {
            $id2 = $emprunt2->getId();
            $this->verifier(
                $io,
                0 === (int) $this->scalaire($this->em, 'SELECT memes_raison_et_lieu FROM stock_emprunt WHERE id = ?', [$id2]),
                'Dossier : raison et lieu différents selon les objets (base)',
            );
            $this->verifier(
                $io,
                'Lieu ' . $o1->getNumero() === (string) $this->scalaire($this->em, 'SELECT lieu_utilisation FROM stock_emprunt_objet WHERE emprunt_id = ? AND objet_id = ?', [$id2, $o1->getId()]),
                'Lieu propre à chaque objet reporté sur le dossier (base)',
            );
            $this->verifier(
                $io,
                'Raison ' . $o2->getNumero() === (string) $this->scalaire($this->em, 'SELECT raison_emprunt FROM stock_emprunt_objet WHERE emprunt_id = ? AND objet_id = ?', [$id2, $o2->getId()]),
                'Raison propre à chaque objet reportée sur le dossier (base)',
            );
        }

        // --- refus et annulation
        $this->reussir($io, fn () => $this->panier->ajouter($utilisateur, $o2, 1), 'Troisième panier : ajout');
        $demande3 = $this->reussir($io, fn () => $this->panier->demander($utilisateur, $base), 'Troisième demande envoyée');
        if ($demande3 instanceof StockPanier) {
            // Un dossier plus récent que la demande ne doit pas passer devant elle.
            if ($emprunt1 instanceof StockEmprunt) {
                $emprunt1->setDateEmprunt(new \DateTimeImmutable('+1 day'));
                $this->em->flush();
            }
            $statuts = array_column($this->recherche->rechercherDossiers(null, (string) $demande3->getNomEmprunteur(), 1)['lignes'], 'statut');
            $autres = array_filter($statuts, static fn (mixed $statut): bool => StockPanier::STATUT_DEMANDE !== $statut);
            $this->verifier(
                $io,
                StockPanier::STATUT_DEMANDE === ($statuts[0] ?? null) && [] !== $autres && (int) array_key_first($autres) === (count($statuts) - count($autres)),
                'Les demandes « Demandé » sont en tête des dossiers d’emprunt',
                implode(', ', array_map(strval(...), $statuts)),
            );
            $this->reussir($io, fn () => $this->panier->refuser($demande3, $utilisateur, 'Objet réservé pour un autre événement'), 'Demande refusée avec motif');
            $this->verifier(
                $io,
                StockPanier::STATUT_REFUSE === (string) $this->scalaire($this->em, 'SELECT statut FROM stock_panier WHERE id = ?', [$demande3->getId()])
                && 0 === (int) $this->scalaire($this->em, 'SELECT COUNT(*) FROM stock_emprunt WHERE numero_dossier = ?', [(string) $demande3->getNumeroDemande()]),
                'Demande « Refusé », aucun dossier créé (base)',
            );
            $this->refuser($io, fn () => $this->panier->accepter($demande3, $utilisateur, '0'), 'Demandé', 'Une demande refusée ne peut pas être acceptée');
        }
        $this->reussir($io, fn () => $this->panier->ajouter($utilisateur, $o2, 1), 'Quatrième panier : ajout');
        $demande4 = $this->reussir($io, fn () => $this->panier->demander($utilisateur, $base), 'Quatrième demande envoyée');
        if ($demande4 instanceof StockPanier) {
            $this->reussir($io, fn () => $this->panier->annuler($utilisateur, $demande4), 'Demande annulée par l’emprunteur');
            $this->verifier($io, StockPanier::STATUT_ANNULE === (string) $this->scalaire($this->em, 'SELECT statut FROM stock_panier WHERE id = ?', [$demande4->getId()]), 'Demande « Annulé » (base)');
        }
        $this->refuser($io, fn () => $this->panier->demander($utilisateur, $base), 'vide', 'Panier vide refusé');

        // --- suppression (administrateur du stock)
        if ($demande3 instanceof StockPanier) {
            $id3 = $demande3->getId();
            $this->reussir($io, fn () => $this->panier->supprimer($demande3), 'Suppression d’une demande refusée');
            $this->verifier($io, 0 === (int) $this->scalaire($this->em, 'SELECT COUNT(*) FROM stock_panier WHERE id = ?', [$id3]), 'La demande n’existe plus (base)');
        }
        if ($emprunt1 instanceof StockEmprunt) {
            $id1 = $emprunt1->getId();
            $idDemande1 = $demande1->getId();
            $this->refuser($io, fn () => $this->panier->supprimer($demande1), 'dossier', 'Demande acceptée : suppression refusée sans son dossier');
            $ligne = $emprunt1->getStockEmpruntObjets()->first();
            if (false !== $ligne) {
                $retours = [['empruntObjet' => $ligne, 'quantite' => 1, 'etatReception' => 'Bon état'], ['empruntObjet' => $ligne, 'quantite' => 1, 'etatReception' => 'Perdu']];
                $this->reussir($io, fn () => $this->retours->enregistrerRetour($emprunt1, $utilisateur, $retours), 'Retour partiel avant suppression (1 rendu, 1 perdu)');
            }
            $avant = (int) $this->scalaire($this->em, 'SELECT nombre FROM stock_objet WHERE id = ?', [$o1->getId()]);
            $this->reussir($io, fn () => $this->dossiers->supprimer($emprunt1), 'Suppression d’un dossier en cours avec un retour');
            $this->verifier(
                $io,
                0
                === (int) $this->scalaire(
                    $this->em,
                    'SELECT (SELECT COUNT(*) FROM stock_emprunt WHERE id = ?) + (SELECT COUNT(*) FROM stock_emprunt_objet WHERE emprunt_id = ?) + (SELECT COUNT(*) FROM stock_retour WHERE emprunt_id = ?) + (SELECT COUNT(*) FROM stock_panier WHERE id = ?)',
                    [$id1, $id1, $id1, $idDemande1],
                ),
                'Dossier, lignes, retours et demande supprimés (base)',
            );
            $this->verifier($io, $avant === (int) $this->scalaire($this->em, 'SELECT nombre FROM stock_objet WHERE id = ?', [$o1->getId()]), 'La suppression ne modifie pas le stock physique (base)');
            $this->reussir($io, fn () => $this->objets->modifier($o1, ['commentaire' => 'après suppression']), 'L’objet reste modifiable après la suppression du dossier');
        }
    }
}
