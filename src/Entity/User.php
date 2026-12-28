<?php

namespace App\Entity;

use App\Enum\Genre;
use App\Enum\Langue;
use App\Repository\UserRepository;
use App\Validator\TelephoneTunisien;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'users')]
#[ORM\InheritanceType('JOINED')]
#[ORM\DiscriminatorColumn(name: 'type', type: 'string')]
#[ORM\DiscriminatorMap([
    'patient' => Patient::class,
    'medecin' => Medecin::class,
    'administrateur' => Administrateur::class,
])]
abstract class User implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    use Identifiant;

    public const string GROUPE_INSCRIPTION = 'inscription';

    public const string AGE_MINIMAL = '-18 years';

    private const string MOTIF_NOM = "/^[\p{L}\p{M}\s'’\-]+$/u";

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank(message: "L'email est obligatoire.")]
    #[Assert\Length(max: 180)]
    #[Assert\Email(message: "L'email {{ value }} n'est pas valide.")]
    private ?string $email = null;

    #[ORM\Column]
    private array $roles = [];

    #[ORM\Column]
    private ?string $password = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    #[Assert\Length(
        min: 2,
        max: 100,
        minMessage: 'Le nom doit contenir au moins {{ limit }} caractères.',
        maxMessage: 'Le nom ne peut pas dépasser {{ limit }} caractères.',
    )]
    #[Assert\Regex(self::MOTIF_NOM, message: "Le nom ne peut contenir que des lettres, des espaces, des apostrophes et des traits d'union.")]
    private ?string $nom = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Le prénom est obligatoire.')]
    #[Assert\Length(
        min: 2,
        max: 100,
        minMessage: 'Le prénom doit contenir au moins {{ limit }} caractères.',
        maxMessage: 'Le prénom ne peut pas dépasser {{ limit }} caractères.',
    )]
    #[Assert\Regex(self::MOTIF_NOM, message: "Le prénom ne peut contenir que des lettres, des espaces, des apostrophes et des traits d'union.")]
    private ?string $prenom = null;

    #[ORM\Column(length: 20)]
    #[Assert\NotBlank(message: 'Le téléphone est obligatoire.')]
    #[TelephoneTunisien]
    private ?string $telephone = null;

    #[ORM\Column(length: 10, nullable: true, enumType: Genre::class)]
    #[Assert\NotNull(message: 'Le genre est obligatoire.', groups: [self::GROUPE_INSCRIPTION])]
    private ?Genre $genre = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull(message: 'La date de naissance est obligatoire.')]
    #[Assert\LessThanOrEqual(self::AGE_MINIMAL, message: 'Vous devez avoir au moins 18 ans.', groups: [self::GROUPE_INSCRIPTION])]
    #[Assert\GreaterThan('-120 years', message: "La date de naissance n'est pas plausible.", groups: [self::GROUPE_INSCRIPTION])]
    private ?\DateTimeImmutable $dateNaissance = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $actif = true;

    #[ORM\Column(options: ['default' => true])]
    private bool $adresseConfirmee = true;

    #[ORM\Column(length: 2, enumType: Langue::class, options: ['default' => 'en'])]
    private Langue $langue = Langue::Anglais;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return $this->email ?: throw new \LogicException('Un compte sans adresse email ne peut pas être identifié.');
    }

    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(?string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getPrenom(): ?string
    {
        return $this->prenom;
    }

    public function setPrenom(?string $prenom): static
    {
        $this->prenom = $prenom;

        return $this;
    }

    public function getNomComplet(): string
    {
        return $this->prenom.' '.$this->nom;
    }

    public function getNomListe(): string
    {
        return trim(mb_strtoupper((string) $this->nom).' '.$this->prenom);
    }

    public function getTelephone(): ?string
    {
        return $this->telephone;
    }

    public function setTelephone(?string $telephone): static
    {
        $this->telephone = $telephone;

        return $this;
    }

    public function getGenre(): ?Genre
    {
        return $this->genre;
    }

    public function setGenre(?Genre $genre): static
    {
        $this->genre = $genre;

        return $this;
    }

    public function getDateNaissance(): ?\DateTimeImmutable
    {
        return $this->dateNaissance;
    }

    public function setDateNaissance(?\DateTimeImmutable $dateNaissance): static
    {
        $this->dateNaissance = $dateNaissance;

        return $this;
    }

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): static
    {
        $this->actif = $actif;

        return $this;
    }

    public function isAdresseConfirmee(): bool
    {
        return $this->adresseConfirmee;
    }

    public function setAdresseConfirmee(bool $adresseConfirmee): static
    {
        $this->adresseConfirmee = $adresseConfirmee;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self
            && $user->actif
            && $user->getUserIdentifier() === $this->getUserIdentifier()
            && $user->getRoles() === $this->getRoles()
            && \in_array($this->password, [$user->password, self::empreinteDeSession($user->password)], true);
    }

    public function __serialize(): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'roles' => $this->roles,
            'password' => self::empreinteDeSession($this->password),
            'actif' => $this->actif,
        ];
    }

    public function __unserialize(array $data): void
    {
        $this->id = $data['id'];
        $this->email = $data['email'];
        $this->roles = $data['roles'];
        $this->password = $data['password'];
        $this->actif = $data['actif'];
    }

    private static function empreinteDeSession(?string $password): string
    {
        return hash('crc32c', (string) $password);
    }

    public function getLangue(): Langue
    {
        return $this->langue;
    }

    public function setLangue(Langue $langue): static
    {
        $this->langue = $langue;

        return $this;
    }
}
