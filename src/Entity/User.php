<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Role;
use App\Repository\UserRepository;
use DateTime;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use SensitiveParameter;
use Stringable;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Mapping\ClassMetadata;

#[ORM\Entity(repositoryClass: UserRepository::class)]
class User extends BaseUser implements UserInterface, PasswordAuthenticatedUserInterface, Stringable
{
    /**
     * @var Collection<int, StockLocalisationResponsable>
     */
    #[ORM\OneToMany(targetEntity: StockLocalisationResponsable::class, mappedBy: 'responsable')]
    private Collection $stockLocalisationResponsables;

    public const ROLE_ADMIN = 'ROLE_ADMIN';
    public const ROLE_CARTOGRAPHE = 'ROLE_CARTOGRAPHE';
    public const ROLE_MODERATOR = 'ROLE_MODERATOR';
    public const ROLE_ORGA = 'ROLE_ORGA';
    public const ROLE_REDACTEUR = 'ROLE_REDACTEUR';
    public const ROLE_REGLE = 'ROLE_REGLE';
    public const ROLE_SCENARISTE = 'ROLE_SCENARISTE';
    public const ROLE_STOCK = 'ROLE_STOCK';
    public const ROLE_STOCK_ADMIN = 'ROLE_STOCK_ADMIN';
    public const ROLE_STOCK_LOCALISATION = 'ROLE_STOCK_LOCALISATION';
    public const ROLE_USER = 'ROLE_USER';
    public const ROLE_WARGAME = 'ROLE_WARGAME';

    public function __construct(string $email = '')
    {
        // @deprecated
        $this->salt = bin2hex(random_bytes(16));

        $this->email = $email;
        $this->setCreationDate(new DateTime('NOW'));
        $this->stockLocalisationResponsables = new ArrayCollection();
        parent::__construct();
    }

    /** @return array<string, string> */
    public static function getAvailableRoles(): array
    {
        return Role::toArray();
    }

    /** @return array<string, string> */
    public static function getAvailableRolesLabels(): array
    {
        return [
            self::ROLE_ADMIN => 'Droit de modification sur tout',
            self::ROLE_CARTOGRAPHE => 'Tracé des territoires sur la carte (geojson), lecture des territoires et des fiefs',
            self::ROLE_MODERATOR => 'Modération du forum',
            self::ROLE_ORGA => 'Organisateur',
            self::ROLE_REDACTEUR => 'Droit de modification des annonces',
            self::ROLE_REGLE => 'Droit de modification sur les règles',
            self::ROLE_SCENARISTE => 'Droit de modification sur le scénario, les groupes et le background',
            self::ROLE_STOCK => 'Droit de modification sur le stock',
            self::ROLE_STOCK_ADMIN => 'Gestion du stock : tous les droits',
            self::ROLE_STOCK_LOCALISATION => 'Gestion du stock : responsable de certaines localisations',
            self::ROLE_USER => 'Utilisateur de larpManager',
            self::ROLE_WARGAME => 'Jeu de domaine de larpManager',
        ];
    }

    public static function loadValidatorMetadata(ClassMetadata $metadata): void
    {
        $metadata->addConstraint(new UniqueEntity(fields: ['email']));

        // ...
    }

    public function addCoeur(): static
    {
        $coeur = $this->getCoeur();
        ++$coeur;
        $this->setCoeur($coeur);

        return $this;
    }

    /**
     * Test whether the User has the given role.
     */
    public function hasRole(Role|string|null $role): bool
    {
        if (empty($role)) {
            return false;
        }

        if ($role instanceof Role) {
            $role = $role->value;
        }

        return \in_array(strtoupper($role), $this->getRoles(), true);
    }

    public function equals(self $User): void
    {
    }

    public function generateToken(): string
    {
        return bin2hex(random_bytes(18));
    }

    /**
     * Retourne l'age du joueur.
     */
    public function getAgeJoueur(): int
    {
        $etat_civil = $this->getEtatCivil();
        if (!$etat_civil) {
            return 33;
        }

        $naissance = $etat_civil->getDateNaissance();
        // sans participation, l'âge est évalué à la date du jour
        $gn_date = $this->getLastParticipant()?->getGn()->getDateDebut() ?? new DateTime();

        if (!$naissance) {
            return 0;
        }

        $interval = date_diff($gn_date, $naissance);

        return (int) $interval->format('%y');
    }

    /**
     * Retourne le dernier participant de l'utilisateur.
     */
    public function getLastParticipant(): ?Participant
    {
        if (!$this->getParticipants()->isEmpty()) {
            return $this->getParticipants()->last() ?: null;
        }

        return null;
    }

    /**
     * Indique si l'utilisateur a au moins une participation dans un groupe.
     */
    public function hasParticipationAvecGroupe(): bool
    {
        foreach ($this->getParticipants() as $participant) {
            if (null !== $participant->getGroupeGn()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Indique si l'utilisateur a au moins une participation, avec ou sans groupe.
     */
    public function hasParticipation(): bool
    {
        return !$this->getParticipants()->isEmpty();
    }

    public function accorderAutorisationInterJeu(User $auteur): static
    {
        $this->autorisationInterJeuAt = new DateTimeImmutable();
        $this->autorisationInterJeuPar = $auteur;

        return $this;
    }

    /** Retire ou consomme l'autorisation inter-jeu. */
    public function retirerAutorisationInterJeu(): static
    {
        $this->autorisationInterJeuAt = null;
        $this->autorisationInterJeuPar = null;

        return $this;
    }

    public function hasAutorisationInterJeu(): bool
    {
        return null !== $this->autorisationInterJeuAt;
    }

    public function getAutorisationInterJeuAt(): ?DateTimeImmutable
    {
        return $this->autorisationInterJeuAt;
    }

    public function getAutorisationInterJeuPar(): ?User
    {
        return $this->autorisationInterJeuPar;
    }

    /**
     * Indique si l'état civil de l'utilisateur est complet.
     */
    public function isEtatCivilComplet(): bool
    {
        $etatCivil = $this->getEtatCivil();
        if (!$etatCivil) {
            return false;
        }

        $nom = $etatCivil->getNom();
        $prenom = $etatCivil->getPrenom();

        if ($nom === null || $nom === '' || $prenom === null || $prenom === '') {
            return false;
        }

        return true;
    }

    /**
     * Fourni tous les billets d'un utilisateur.
     *
     * @return Collection<int, Billet>
     */
    public function getBillets(): Collection
    {
        $billets = new ArrayCollection();
        foreach ($this->getParticipants() as $participant) {
            if (!$participant->getBillet()) {
                continue;
            }

            $billets->add($participant->getBillet());
        }

        return $billets;
    }

    /**
     * Returns the name, if set, or else "Anonymous {id}".
     *
     * @return string
     */
    public function getDisplayName()
    {
        return $this->username ?: 'Anonymous ' . $this->id;
    }

    /** Adresse à privilégier pour joindre la personne : l'e-mail de contact s'il est valide, sinon celui du compte. */
    public function getAdresseDeContact(): ?string
    {
        foreach ([$this->getEmailContact(), $this->email] as $adresse) {
            $adresse = trim((string) $adresse);
            if (false !== filter_var($adresse, \FILTER_VALIDATE_EMAIL)) {
                return $adresse;
            }
        }

        return null;
    }

    /**
     * Retourne le nom complet de l'utilisateur (nom prénom).
     */
    public function getFullName(): string
    {
        return $this->getEtatCivil()?->getFullName() ?? '';
    }

    /**
     * Fourni la liste de tous les événements futur auquel l'utilisateur participe.
     *
     * @return Collection<int, Participant>
     */
    public function getFuturEvents(): Collection
    {
        $futurEvents = new ArrayCollection();
        $now = new DateTime('NOW');

        foreach ($this->getParticipants() as $participant) {
            if ($participant->getGn()->getDateDebut() <= $now) {
                continue;
            }

            $futurEvents->add($participant);
        }

        return $futurEvents;
    }

    /**
     * Fourni la liste des tous les GN auquel l'utillisateur participe.
     *
     * @return Collection<int, Gn>
     */
    public function getGns(): Collection
    {
        $gns = new ArrayCollection();
        foreach ($this->getParticipants() as $participant) {
            $gns->add($participant->getGn());
        }

        return $gns;
    }

    /**
     * Fourni la liste des groupes dont l'utilisateur est le scénariste.
     *
     * @return Collection<int, Groupe>
     */
    public function getGroupeScenariste(): Collection
    {
        return $this->getGroupeRelatedByScenaristeIds();
    }

    /**
     * Username + email.
     */
    public function getIdentity(): string
    {
        return $this->getUsername() . ' ' . $this->getEmail();
    }

    public function getLastPersonnage(): ?Personnage
    {
        $last = null;
        foreach ($this->getParticipants() as $participant) {
            if (!(null != $participant->getPersonnage() && (null == $last || $participant->getId() > $last->getId()))) {
                continue;
            }

            $last = $participant;
        }

        return $last?->getPersonnage();
    }

    public function getPersonnage(bool $onlyActive = false): ?Personnage
    {
        if ($onlyActive) {
            return parent::getPersonnage();
        }

        return (
            parent::getPersonnage() // actif
            ?? ($this->getPersonnages()->last() ?: null)
            ?? ($this->getParticipants()->last() ?: null)?->getPersonnage()
            ?: null
        );
    }

    public function setPassword(#[SensitiveParameter] string $password): static
    {
        // we use a different password column until we switch the new larp
        $this->pwd = $password;

        return $this;
    }

    /**
     * Alias vers Username.
     */
    public function getName(): string
    {
        return $this->getUsername();
    }

    /**
     * Fourni les informations de participation à un jeu.
     */
    public function getParticipant(Gn $gn): ?Participant
    {
        foreach ($this->getParticipants() as $participant) {
            if ($participant->getGn() == $gn) {
                return $participant;
            }
        }

        return null;
    }

    /**
     * @return mixed[]
     */
    public function getPersonnagesVivants(): array
    {
        $personnages_vivants = [];
        foreach ($this->personnages as $personnage) {
            if (!$personnage->getVivant()) {
                continue;
            }

            $personnages_vivants[] = $personnage;
        }

        return $personnages_vivants;
    }

    /** @return array<int, Personnage> */
    public function getPersonnagesAvailableToParticipation(): array
    {
        $available = [];

        // Personnages rattachés directement au joueur (user_id).
        foreach ($this->personnages as $personnage) {
            if (!$personnage->getVivant()) {
                continue;
            }

            $available[$personnage->getId()] = $personnage;
        }

        // Personnages joués via une participation : couvre l'historique et les
        // personnages dont le user_id n'a pas été renseigné à la création.
        foreach ($this->getParticipants() as $participant) {
            $personnage = $participant->getPersonnage();
            if (null === $personnage || !$personnage->getVivant()) {
                continue;
            }

            $available[$personnage->getId()] = $personnage;
        }

        return array_values($available);
    }

    /**
     * Recherche si l'utilisateur à un événement futur de prévu.
     */
    public function hasFuturEvent(): bool
    {
        $now = new DateTime('NOW');
        foreach ($this->getParticipants() as $participant) {
            if ($participant->getGn()->getDateDebut() > $now) {
                return true;
            }
        }

        return false;
    }

    /**
     * Test whether Username has ever been set (even if it's currently empty).
     */
    public function hasRealUsername(): bool
    {
        return null !== $this->username;
    }

    /**
     * Checks whether the User's account has expired.
     *
     * Internally, if this method returns false, the authentication system
     * will throw an AccountExpiredException and prevent login.
     *
     * @return bool true if the User's account is non expired, false otherwise
     *
     * @see AccountExpiredException
     */
    public function isAccountNonExpired(): bool
    {
        return true;
    }

    /**
     * Checks whether the User is locked.
     *
     * Internally, if this method returns false, the authentication system
     * will throw a LockedException and prevent login.
     *
     * @return bool true if the User is not locked, false otherwise
     *
     * @see LockedException
     */
    public function isAccountNonLocked(): bool
    {
        return true;
    }

    /**
     * Checks whether the User's credentials (password) has expired.
     *
     * Internally, if this method returns false, the authentication system
     * will throw a CredentialsExpiredException and prevent login.
     *
     * @return bool true if the User's credentials are non expired, false otherwise
     *
     * @see CredentialsExpiredException
     */
    public function isCredentialsNonExpired(): bool
    {
        return true;
    }

    /**
     * Checks whether the User is enabled.
     *
     * Internally, if this method returns false, the authentication system
     * will throw a DisabledException and prevent login.
     *
     * Users are enabled by default.
     *
     * @return bool true if the User is enabled, false otherwise
     *
     * @see DisabledException
     */
    public function isEnabled(): bool
    {
        return $this->getIsEnabled();
    }

    /**
     * Indique si l'utilisateur est membre d'un groupe.
     */
    public function isMemberOf(Groupe $groupe): bool
    {
        return $this->getGroupes()->contains($groupe);
    }

    /**
     * @param int $ttl password reset request TTL, in seconds
     */
    public function isPasswordResetRequestExpired(int $ttl): bool
    {
        $timeRequested = $this->getTimePasswordResetRequested();
        if (0 === $timeRequested) {
            return true;
        }

        return ($timeRequested + $ttl) < time();
    }

    /**
     * Remove the given role from the User.
     */
    /**
     * The Symfony Security component stores a serialized User object in the session.
     * We only need it to store the User ID, because the User provider's refreshUser() method is called on each request
     * and reloads the User by its ID.
     *
     * @see \Serializable::serialize()
     */
    public function serialize(): string
    {
        return serialize([
            $this->id,
        ]);
    }

    public function setEnabled(bool $isEnabled): static
    {
        return $this->setIsEnabled($isEnabled);
    }

    /**
     * Indique si l'utilisateur participe à un GN.
     */
    public function takePart(Gn $gn): bool
    {
        foreach ($this->getParticipants() as $participant) {
            if ($participant->getGn() == $gn) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validate the User object.
     *
     * @return array<string, string> an array of error messages, or an empty array if there were no errors
     */
    public function validate(): array
    {
        $errors = [];

        if ('' === $this->getEmail() || '0' === $this->getEmail()) {
            $errors['email'] = 'Email address is required.';
        } elseif (!strpos($this->getEmail(), '@')) {
            // Basic email format sanity check. Real validation comes from sending them an email with a link they have to click.
            $errors['email'] = 'Email address appears to be invalid.';
        } elseif (\strlen($this->getEmail()) > 100) {
            $errors['email'] = "Email address can't be longer than 100 characters.";
        }

        if ('' === $this->getPassword() || '0' === $this->getPassword()) {
            $errors['password'] = 'Password is required.';
        } elseif (\strlen($this->getPassword()) > 255) {
            $errors['password'] = "Password can't be longer than 255 characters.";
        }

        if (\strlen($this->getUsername()) > 100) {
            $errors['name'] = "Name can't be longer than 100 characters.";
        }

        // Username can't contain "@",
        // because that's how we distinguish between email and Username when signing in.
        // (It's possible to sign in by providing either one.)
        if ($this->getRealUsername() && str_contains($this->getRealUsername(), '@')) {
            $errors['username'] = 'Username cannot contain the "@" symbol.';
        }

        return $errors;
    }

    /**
     * @see PasswordAuthenticatedUserInterface
     */
    public function getPassword(): string
    {
        // New larp password storage; we keep "password" field's name for the older one
        // until we fully switch the larp
        return $this->getPwd() ?? '';
    }

    /**
     * Get the actual Username value that was set,
     * or null if no Username has been set.
     * Compare to getUsername, which returns the email if Username is not set.
     *
     * @return string|null
     *
     * @see getUsername
     */
    public function getRealUsername()
    {
        return $this->username;
    }

    public function validatePasswordStrength(#[SensitiveParameter] string $password): ?string
    {
        if (empty($password)) {
            return "Pas de mot de passe, pas d'accès";
        }

        if (\strlen($password) < 5) {
            return 'Mot de passe de moins de 5 caractères ? Même un Cimérien fait mieux !';
        }

        return null;
    }

    /**
     * @return Collection<int, StockLocalisationResponsable>
     */
    public function getStockLocalisationResponsables(): Collection
    {
        return $this->stockLocalisationResponsables;
    }

    public function addStockLocalisationResponsable(StockLocalisationResponsable $association): static
    {
        if (!$this->stockLocalisationResponsables->contains($association)) {
            $this->stockLocalisationResponsables->add($association);
            $association->setResponsable($this);
        }

        return $this;
    }
}
