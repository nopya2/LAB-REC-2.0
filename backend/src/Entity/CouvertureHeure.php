<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Minutes d'écoute d'un lieu pendant une heure (UTC) : bit m = la minute m a été écoutée par au moins un
 * téléphone (signal de vie ou fenêtre d'empreintes). Une ligne par lieu et par heure ; plusieurs téléphones
 * dans le même lieu ne comptent pas deux fois. Écrite en SQL par App\Couverture\SuiviCouverture.
 */
#[ORM\Entity]
#[ORM\Table(name: 'couverture')]
class CouvertureHeure
{
    #[ORM\Id]
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Lieu $lieu;

    #[ORM\Id]
    #[ORM\Column]
    private \DateTimeImmutable $heure;

    #[ORM\Column(type: 'bigint')]
    private string $minutes = '0';

    public function __construct(Lieu $lieu, \DateTimeImmutable $heure)
    {
        $this->lieu = $lieu;
        $this->heure = $heure;
    }

    public function getLieu(): Lieu
    {
        return $this->lieu;
    }

    public function getHeure(): \DateTimeImmutable
    {
        return $this->heure;
    }

    public function getMinutes(): int
    {
        return (int) $this->minutes;
    }
}
