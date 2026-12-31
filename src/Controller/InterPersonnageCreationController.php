<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\InterJeu;
use App\Entity\Personnage;
use App\Form\Personnage\PersonnageType;
use App\Repository\AgeRepository;
use App\Repository\ClasseRepository;
use App\Repository\TerritoireRepository;
use App\Service\CreationInterJeuService;
use App\Service\CreationPersonnageService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Création par le joueur autorisé de son personnage, depuis un inter-jeu à venir. */
#[IsGranted('ROLE_USER')]
class InterPersonnageCreationController extends AbstractController
{
    #[Route('/inter-jeu/{inter}/mon-personnage', name: 'inter.mon-personnage', requirements: ['inter' => '\d+'])]
    public function addAction(
        #[MapEntity]
        InterJeu $inter,
        Request $request,
        CreationInterJeuService $creationInterJeu,
        CreationPersonnageService $creationPersonnage,
        AgeRepository $ageRepository,
        ClasseRepository $classeRepository,
        TerritoireRepository $territoireRepository,
    ): Response {
        $joueur = $this->getUserOrDeny();

        $refus = $creationInterJeu->refusCreation($joueur, $inter);
        if (null !== $refus) {
            return $this->render('personnage/creation_impossible.twig', [
                'motif' => $refus,
                'groupe' => null,
                'scenariste' => null,
                'retour' => $this->generateUrl('user.personnage.list', ['user' => $joueur->getId()]),
            ]);
        }

        $gn = $creationPersonnage->gnDeReference();
        $personnage = new Personnage();
        $form = $this->createForm(PersonnageType::class, $personnage, [
            'annee_naissance' => $creationPersonnage->aideAnneeNaissance($gn),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $annee = $form->has('anneeNaissance') ? $form->get('anneeNaissance')->getData() : null;
            $erreur = $creationInterJeu->creer($personnage, $joueur, $inter, $annee);
            if (null === $erreur) {
                $this->addFlash('success', 'Votre personnage est créé et inscrit en attente à l\'inter-jeu.');

                return $this->redirectToRoute('personnage.detail', ['personnage' => $personnage->getId()], Response::HTTP_SEE_OTHER);
            }
            $form->addError(new FormError($erreur));
        }

        $classes = [];
        foreach ($classeRepository->findAllCreation() as $classe) {
            $classes[] = $classe;
        }

        return $this->render('personnage/add.twig', [
            'form' => $form,
            'ages' => $ageRepository->findAllOnCreation(),
            'classes' => array_unique($classes),
            'territoires' => $territoireRepository->findRoot(),
            'gn' => $gn,
        ]);
    }
}
