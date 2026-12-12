<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Doctrine\CodeQuality\Rector\Class_\GetRepositoryServiceLocatorToRepositoryServiceInjectionRector;

// Lancer une règle à la fois, en relisant le diff :
//   vendor/bin/rector process --dry-run --only="<FQCN de la règle>"
return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/src',
    ])
    ->withSymfonyContainerXml(__DIR__ . '/var/cache/dev/App_KernelDevDebugContainer.xml')
    // Versions de PHP, Symfony et Doctrine lues dans composer.json.
    ->withPhpSets()
    ->withComposerBased(doctrine: true, symfony: true)
    ->withAttributesSets()
    ->withPreparedSets(typeDeclarations: true, codeQuality: true, codingStyle: true, doctrineCodeQuality: true, symfonyCodeQuality: true, symfonyConfigs: true)
    // $this->entityManager->getRepository(X::class) vers un repository injecté.
    ->withRules([
        GetRepositoryServiceLocatorToRepositoryServiceInjectionRector::class,
    ])
    ->withSkip([
        // Contrôleurs : injection par argument d'action, traitée à part.
        __DIR__ . '/src/Controller',
        // Listeners Doctrine : y injecter un repository risque une référence circulaire avec l'EntityManager.
        __DIR__ . '/src/EventListener',
        // La règle d'injection ignore les classes non final. Pour les convertir, il faut les passer en final le temps
        // du passage : elle produit alors un code faux dans ces trois cas.
        GetRepositoryServiceLocatorToRepositoryServiceInjectionRector::class => [
            // Classe instanciée à la main par CompetenceService, avec quatre arguments fixes.
            __DIR__ . '/src/Service/Competence/MagieService.php',
            // Méthode statique : $this n'y existe pas.
            __DIR__ . '/src/Manager/GroupeManager.php',
            // Repository affecté dans le constructeur à une propriété du même nom.
            __DIR__ . '/src/Form/ObjetFindType.php',
        ],
    ]);
