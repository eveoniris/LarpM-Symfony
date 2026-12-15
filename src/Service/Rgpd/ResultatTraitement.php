<?php

declare(strict_types=1);

namespace App\Service\Rgpd;

/**
 * Issue du traitement d'une demande par la commande quotidienne (ou de sa simulation).
 */
final readonly class ResultatTraitement
{
    public const string ATTEND_RETRACTATION = 'attend_retractation';
    public const string ATTEND_EXPORT = 'attend_export';
    public const string ATTEND_RELANCE = 'attend_relance';
    public const string ATTEND_HERITIER = 'attend_heritier';
    public const string SUSPENDUE_PARTICIPATION = 'suspendue_participation';
    public const string SUSPENDUE_HERITIER = 'suspendue_heritier';
    public const string REPLI_HERITIER = 'repli_heritier';
    public const string EXECUTEE = 'executee';
    public const string IGNOREE = 'ignoree';
    public const string ERREUR = 'erreur';

    // @mago-expect lint:excessive-parameter-list
    public function __construct(
        public string $reference,
        public string $type,
        public string $statutAvant,
        public string $action,
        public string $libelle,
        public ?string $erreur = null,
    ) {
    }

    public function avecStatutAvant(string $statutAvant): self
    {
        return new self($this->reference, $this->type, $statutAvant, $this->action, $this->libelle, $this->erreur);
    }
}
