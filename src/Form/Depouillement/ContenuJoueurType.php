<?php

declare(strict_types=1);

namespace App\Form\Depouillement;

use App\Entity\Competence;
use App\Entity\Connaissance;
use App\Entity\Ingredient;
use App\Entity\Langue;
use App\Entity\Potion;
use App\Entity\Priere;
use App\Entity\Ressource;
use App\Entity\Sort;
use App\Entity\Technologie;
use App\Enum\ActionFinOpus;
use App\Service\ContenuJoueur;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Range;

/**
 * Contenu constaté dans une enveloppe de joueur, d'après la fiche "Instructions Retour de jeu JOUEUR".
 */
class ContenuJoueurType extends AbstractType
{
    /** Tout le formulaire. */
    public const string PORTION_TOUT = 'tout';

    /** Étape « Contenu » : pièces jointes, ressources trouvées, apprentissages. */
    public const string PORTION_CONTENU = 'contenu';

    /** Étape « Actions de fin d'Opus ». */
    public const string PORTION_ACTIONS = 'actions';

    /** Étape « Déclaration du joueur » : ce que le joueur annonce avoir appris, et la mort de son personnage. */
    public const string PORTION_DECLARATION = 'declaration';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $portion = $options['portion'];

        // La déclaration du joueur ne porte que sur ce qu'il annonce lui-même : jamais sur le contenu physique de l'enveloppe.
        if (self::PORTION_DECLARATION === $portion) {
            $this->ajouterApprentissages($builder);
            $this->ajouterMort($builder);
            $builder->add('submit', SubmitType::class, ['label' => 'Enregistrer ce que j\'ai appris']);

            return;
        }

        if (self::PORTION_ACTIONS !== $portion) {
            $this->ajouterPiecesJointes($builder);
            $this->ajouterApprentissages($builder);
            $this->ajouterMort($builder);
            $builder->add('surplus', CompteursEnveloppeType::class);
        }

        if (self::PORTION_CONTENU !== $portion) {
            $this->ajouterActions($builder);
        }

        $builder->add('submit', SubmitType::class, ['label' => self::PORTION_ACTIONS === $portion ? 'Enregistrer les actions' : 'Enregistrer le contenu']);
    }

    private function ajouterMort(FormBuilderInterface $builder): void
    {
        $builder
            ->add('personnageMort', CheckboxType::class, [
                'label' => 'Le personnage est mort pendant cet opus',
                'required' => false,
                'help' => 'À la validation, le personnage sera marqué mort sur sa fiche (avec une ligne dans sa chronologie) et rien ne sera reporté dans l\'enveloppe du GN suivant.',
            ])
            ->add('circonstancesMort', TextareaType::class, [
                'label' => 'Circonstances de la mort (facultatif)',
                'required' => false,
                'attr' => ['rows' => 2],
            ]);
    }

    /**
     * Le formulaire d'une étape ne modifie que ses propres champs : il reçoit le contenu déjà enregistré.
     */
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ContenuJoueur::class, 'portion' => self::PORTION_TOUT]);
        $resolver->setAllowedValues('portion', [self::PORTION_TOUT, self::PORTION_CONTENU, self::PORTION_ACTIONS, self::PORTION_DECLARATION]);
    }

    private function ajouterPiecesJointes(FormBuilderInterface $builder): void
    {
        $libelles = [
            'fichePersonnage' => 'Fiche de personnage',
            'ficheRetour' => 'Fiche de retour joueur remplie',
            'ficheSort' => 'Fiche de sort',
            'fichePriere' => 'Fiche de prière',
            'carteAlchimiste' => 'Carte alchimiste ou herboriste',
            'copiesRecettesSorts' => 'Copies des recettes et des sorts appris',
        ];

        foreach ($libelles as $nom => $libelle) {
            $builder->add($nom, CheckboxType::class, ['label' => $libelle, 'required' => false]);
        }

        $libelles = [
            'corruptionOuvertes' => 'Enveloppes de corruption ouvertes',
            'corruptionNonOuvertes' => 'Enveloppes de corruption non ouvertes',
            'pincesALinge' => 'Pinces à linge',
        ];

        foreach ($libelles as $nom => $libelle) {
            $builder->add($nom, IntegerType::class, [
                'label' => $libelle,
                'required' => false,
                'empty_data' => '0',
                'constraints' => [new Range(min: 0, max: 999)],
                'attr' => ['inputmode' => 'numeric', 'min' => 0],
            ]);
        }

        $builder->add('documentsNumerotes', TextType::class, [
            'label' => 'Documents de jeu officiels numérotés (numéros)',
            'required' => false,
            'help' => 'Les parchemins avec leur numéro, séparés par des virgules.',
        ]);
    }

    private function ajouterApprentissages(FormBuilderInterface $builder): void
    {
        $builder
            // Plusieurs niveaux d'un même domaine portent le même nom : on affiche domaine et niveau pour les distinguer.
            ->add('sorts', EntityType::class, [
                ...$this->liste(Sort::class, 'Sorts appris pendant le jeu', nonSecret: true),
                'choice_label' => static fn (Sort $sort): string => \sprintf('%s - %s (niveau %d)', $sort->getDomaine()->getLabel(), $sort->getLabel(), $sort->getNiveau()),
            ])
            ->add('prieres', EntityType::class, [
                ...$this->liste(Priere::class, 'Prières apprises pendant le jeu'),
                'choice_label' => static fn (Priere $priere): string => \sprintf('%s - %s (niveau %d)', $priere->getSphere()->getLabel(), $priere->getLabel(), $priere->getNiveau()),
            ])
            ->add('potions', EntityType::class, [
                ...$this->liste(Potion::class, 'Potions (recettes) apprises pendant le jeu', nonSecret: true),
                'choice_label' => static fn (Potion $potion): string => \sprintf('%s - %s (niveau %d)', $potion->getNumero(), $potion->getLabel(), $potion->getNiveau()),
            ])
            // Seuls les éléments non secrets sont proposés (SEC-01) : un élément secret se signale avec la case « éléments secrets » et dans « Je ne trouve pas ».
            ->add('langues', EntityType::class, $this->liste(Langue::class, 'Langues apprises pendant le jeu', nonSecret: true))
            ->add('sourcesLangues', FormType::class, ['label' => false, 'required' => false])
            ->add('connaissances', EntityType::class, $this->liste(Connaissance::class, 'Connaissances apprises pendant le jeu', nonSecret: true))
            ->add('technologies', EntityType::class, $this->liste(Technologie::class, 'Technologies apprises pendant le jeu', nonSecret: true))
            ->add('enseignantTechnologieNumero', IntegerType::class, [
                'label' => 'Numéro de personnage de l\'enseignant des technologies',
                'required' => false,
                'attr' => ['inputmode' => 'numeric', 'min' => 1],
                'help' => 'Facultatif. Si plusieurs enseignants, précisez-le dans « Je ne trouve pas » ou dans votre retour.',
            ])
            ->add('competenceApprise', EntityType::class, [
                'class' => Competence::class,
                'query_builder' => static fn (EntityRepository $repository): QueryBuilder => $repository
                    ->createQueryBuilder('e')
                    ->where('e.secret = false OR e.secret IS NULL')
                    ->orderBy('e.competenceFamily', 'ASC')
                    ->addOrderBy('e.level', 'ASC'),
                'label' => 'Compétence apprise auprès d\'un enseignant',
                'choice_label' => 'label',
                'required' => false,
                'autocomplete' => true,
                'placeholder' => '- Aucune -',
                'help' => 'Un apprentissage au plus entre deux GN. L\'enseignant doit connaître la compétence au moins au niveau expert.',
            ])
            ->add('enseignantNumero', IntegerType::class, [
                'label' => 'Numéro de personnage de l\'enseignant',
                'required' => false,
                'attr' => ['inputmode' => 'numeric', 'min' => 1],
            ])
            ->add('secretsADeclarer', CheckboxType::class, [
                'label' => 'J\'ai appris des éléments secrets (sort, potion, compétence, langue, connaissance ou technologie)',
                'required' => false,
                'help' => 'Les éléments secrets ne sont pas dans les listes. Cochez cette case et décrivez-les dans « Je ne trouve pas » : un orga les ajoutera.',
            ])
            ->add('introuvables', TextareaType::class, [
                'label' => 'Je ne trouve pas',
                'required' => false,
                'help' => 'Sort, prière, potion, ingrédient ou ressource absent des listes : décrivez-le ici, un orga sera sollicité et la remarque est ajoutée aux remarques du dépouillement.',
                'attr' => ['rows' => 2],
            ]);

        $this->ajouterSourcesLangues($builder);
    }

    /**
     * Une ligne par langue déjà enregistrée dans le dossier : le texte précise une source particulière (bonus de jeu de rôle,
     * récompense de quête, maître...), vide veut dire apprentissage ordinaire en jeu. Une langue qu'on vient d'ajouter à la liste
     * reçoit sa ligne après l'enregistrement.
     */
    private function ajouterSourcesLangues(FormBuilderInterface $builder): void
    {
        $contenu = $builder->getData();
        if (!$contenu instanceof ContenuJoueur) {
            return;
        }

        $sources = $builder->get('sourcesLangues');
        foreach ($contenu->langues as $langue) {
            $sources->add((string) $langue->getId(), TextType::class, [
                'label' => 'Source de la langue ' . $langue->getLabel(),
                'required' => false,
                'empty_data' => '',
                'property_path' => '[' . (int) $langue->getId() . ']',
                'help' => 'Vide : apprise en jeu. Sinon précisez (par exemple « récompense de quête »).',
                'constraints' => [new Length(max: 45)],
                'attr' => ['maxlength' => 45],
            ]);
        }
    }

    private function ajouterActions(FormBuilderInterface $builder): void
    {
        // Un seul choix par action, pré-sélectionné d'après les ressources trouvées : aucune, validée ou souhaitée sans assez de ressources.
        $actions = [
            'fruits' => ActionFinOpus::FRUITS_LEGUMES,
            'soie' => ActionFinOpus::SOIE,
            'gemme' => ActionFinOpus::GEMME,
            'sel' => ActionFinOpus::SEL,
            'fourrure' => ActionFinOpus::FOURRURE,
            'ivoire' => ActionFinOpus::IVOIRE,
        ];

        foreach ($actions as $champ => $action) {
            $builder->add($champ . 'Decision', ChoiceType::class, [
                'label' => false,
                'expanded' => true,
                'choices' => [
                    'Aucune action : ne rien faire' => ContenuJoueur::DECISION_AUCUNE,
                    \sprintf('Action validée : consomme %d %s', $action->quantiteRessource(), mb_strtolower($action->ressource())) => ContenuJoueur::DECISION_VALIDEE,
                    'Le joueur a souhaité l\'action mais n\'a pas assez de ressources (sans effet, non bloquant)' => ContenuJoueur::DECISION_INSUFFISANT,
                ],
            ]);
        }

        $builder
            ->add('gemmePieces', IntegerType::class, [
                'label' => 'Pièces d\'or conservées (3 maximum)',
                'required' => false,
                'empty_data' => '0',
                'constraints' => [new Range(min: 0, max: 3, notInRangeMessage: 'Entre 0 et 3 pièces d\'or.')],
                'attr' => ['inputmode' => 'numeric', 'min' => 0, 'max' => 3],
            ])
            // La fiche demande le nom et la couleur de chaque ingrédient.
            ->add('selIngredients', EntityType::class, [
                ...$this->liste(Ingredient::class, 'Ingrédients conservés (6 maximum)', 6),
                'choice_label' => static fn (Ingredient $ingredient): string => $ingredient->getLabel() . ' - ' . $ingredient->getColor(),
            ])
            ->add('fourrureRessources', EntityType::class, $this->liste(Ressource::class, 'Ressources conservées (3 maximum)', 3))
            ->add('ivoirePotions', EntityType::class, [
                ...$this->liste(Potion::class, 'Potions conservées (3 maximum, par numéro)', 3),
                'choice_label' => static fn (Potion $potion): string => $potion->getNumero() . ' - ' . $potion->getLabel(),
            ]);
    }

    /**
     * Liste à choix multiple avec auto-complétion (les choix sont rendus par le serveur, Tom Select filtre à la frappe).
     *
     * @param class-string $classe
     *
     * @return array<string, mixed>
     */
    private function liste(string $classe, string $libelle, ?int $maximum = null, bool $nonSecret = false): array
    {
        return [
            ...(
                $nonSecret
                    ? [
                        'query_builder' => static fn (EntityRepository $repository): QueryBuilder => $repository
                            ->createQueryBuilder('e')
                            ->where('e.secret = false OR e.secret IS NULL')
                            ->orderBy('e.label', 'ASC'),
                    ]
                    : []
            ),
            'class' => $classe,
            'label' => $libelle,
            'choice_label' => 'label',
            'multiple' => true,
            'required' => false,
            'autocomplete' => true,
            'constraints' => null === $maximum ? [] : [new Count(max: $maximum, maxMessage: 'Au plus {{ limit }} éléments.')],
        ];
    }
}
