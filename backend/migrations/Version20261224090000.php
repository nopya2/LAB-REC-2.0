<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Liste gérée des villes (référentiel « ville ») : principales villes du Gabon et villes déjà saisies sur les lieux.';
    }

    public function up(Schema $schema): void
    {
        $villes = [
            ['LBV', 'Libreville'], ['AKANDA', 'Akanda'], ['OWENDO', 'Owendo'], ['NTOUM', 'Ntoum'], ['POG', 'Port-Gentil'],
            ['FCV', 'Franceville'], ['MOANDA', 'Moanda'], ['OYEM', 'Oyem'], ['BITAM', 'Bitam'], ['LAMBARENE', 'Lambaréné'],
            ['MOUILA', 'Mouila'], ['TCHIBANGA', 'Tchibanga'], ['KOULAMOUTOU', 'Koulamoutou'], ['MAKOKOU', 'Makokou'],
            ['GAMBA', 'Gamba'], ['LASTOURSVILLE', 'Lastoursville'], ['OKONDJA', 'Okondja'], ['MITZIC', 'Mitzic'],
        ];
        foreach ($villes as $i => [$code, $libelle]) {
            $this->addSql(
                "INSERT INTO referentiel (type, code, libelle, ordre, actif) VALUES ('ville', :code, :libelle, :ordre, true)",
                ['code' => $code, 'libelle' => $libelle, 'ordre' => ($i + 1) * 10],
            );
        }
        // Villes déjà saisies sur des lieux, absentes de la liste : ajoutées telles quelles pour rester valables.
        $this->addSql("UPDATE lieu SET ville = NULLIF(TRIM(ville), '') WHERE ville IS NOT NULL");
        $this->addSql(<<<'SQL'
            INSERT INTO referentiel (type, code, libelle, ordre, actif)
            SELECT 'ville', 'V' || ROW_NUMBER() OVER (ORDER BY v.ville), v.ville, 900, true
            FROM (SELECT DISTINCT ville FROM lieu WHERE ville IS NOT NULL) v
            WHERE NOT EXISTS (SELECT 1 FROM referentiel r WHERE r.type = 'ville' AND r.libelle = v.ville)
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM referentiel WHERE type = 'ville'");
    }
}
