<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Code d'enrôlement à usage unique, créé par un administrateur pour donner à un téléphone son propre
 * jeton (révocable), sans compte agent. Le code peut préremplir le nom et le lieu du téléphone.
 */
#[ORM\Entity]
#[ORM\Index(columns: ['expire_le'])]
class Enrolement
{
    /** Sans 0/O, 1/I/L : le code se dicte et se tape sans ambiguïté. */
    public const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Format XXXX-XXXX. */
    #[ORM\Column(length: 9, unique: true)]
    private string $code;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $nom;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Lieu $lieu;

    #[ORM\Column]
    private \DateTimeImmutable $expireLe;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $utiliseLe = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Appareil $appareil = null;

    #[ORM\Column(length: 180)]
    private string $creePar;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(string $code, ?string $nom, ?Lieu $lieu, \DateTimeImmutable $expireLe, string $creePar)
    {
        $this->code = $code;
        $this->nom = $nom !== null && trim($nom) !== '' ? mb_substr(trim($nom), 0, 120) : null;
        $this->lieu = $lieu;
        $this->expireLe = $expireLe;
        $this->creePar = $creePar;
        $this->createdAt = new \DateTimeImmutable();
    }

    public static function genererCode(): string
    {
        $c = '';
        for ($i = 0; $i < 8; ++$i) {
            $c .= self::ALPHABET[random_int(0, \strlen(self::ALPHABET) - 1)];
        }

        return substr($c, 0, 4).'-'.substr($c, 4);
    }

    /** « k7qm 4p2x », « K7QM4P2X »… → « K7QM-4P2X » (null si ce n'est pas un code possible). */
    public static function normaliser(string $saisie): ?string
    {
        $c = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $saisie) ?? '');
        if (\strlen($c) !== 8 || strspn($c, self::ALPHABET) !== 8) {
            return null;
        }

        return substr($c, 0, 4).'-'.substr($c, 4);
    }

    public function estUtilisable(\DateTimeImmutable $maintenant): bool
    {
        return $this->utiliseLe === null && $this->expireLe > $maintenant;
    }

    public function utiliser(Appareil $appareil, \DateTimeImmutable $quand): void
    {
        $this->utiliseLe = $quand;
        $this->appareil = $appareil;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function getLieu(): ?Lieu
    {
        return $this->lieu;
    }

    public function getExpireLe(): \DateTimeImmutable
    {
        return $this->expireLe;
    }

    public function getUtiliseLe(): ?\DateTimeImmutable
    {
        return $this->utiliseLe;
    }

    public function getAppareil(): ?Appareil
    {
        return $this->appareil;
    }

    public function getCreePar(): string
    {
        return $this->creePar;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
