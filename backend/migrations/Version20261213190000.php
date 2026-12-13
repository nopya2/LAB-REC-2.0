<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Catégorisation des œuvres : origine (national / étranger), genre et langue (référentiels, listes de départ modifiables).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE oeuvre ADD origine VARCHAR(10) DEFAULT NULL');
        $this->addSql('ALTER TABLE oeuvre ADD genre VARCHAR(20) DEFAULT NULL');
        $this->addSql('ALTER TABLE oeuvre ADD langue VARCHAR(20) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_oeuvre_origine ON oeuvre (origine)');
        $this->addSql('CREATE INDEX idx_oeuvre_genre ON oeuvre (genre)');

        $genres = [
            ['afro_pop', 'Afro-pop'], ['rumba', 'Rumba / Soukous'], ['ndombolo', 'Ndombolo'], ['coupe_decale', 'Coupé-décalé'],
            ['afrobeats', 'Afrobeats'], ['hip_hop', 'Hip-hop / Rap'], ['rnb', 'R&B / Soul'], ['zouk', 'Zouk / Kompa'],
            ['reggae', 'Reggae / Dancehall'], ['gospel', 'Gospel / Religieux'], ['traditionnel', 'Musique traditionnelle'],
            ['variete', 'Variété / Chanson'], ['jazz', 'Jazz'], ['electro', 'Électro'], ['autre', 'Autre'],
        ];
        $langues = [
            ['fr', 'Français'], ['fang', 'Fang'], ['myene', 'Myènè'], ['punu', 'Punu'], ['nzebi', 'Nzébi'], ['teke', 'Téké'],
            ['kota', 'Kota'], ['obamba', 'Obamba'], ['lingala', 'Lingala'], ['en', 'Anglais'], ['es', 'Espagnol'],
            ['pt', 'Portugais'], ['plusieurs', 'Plusieurs langues'], ['instrumental', 'Instrumental'],
        ];
        foreach (['genre_musical' => $genres, 'langue' => $langues] as $type => $valeurs) {
            foreach ($valeurs as $i => [$code, $libelle]) {
                $this->addSql(
                    'INSERT INTO referentiel (type, code, libelle, ordre, actif) VALUES (:type, :code, :libelle, :ordre, true)',
                    ['type' => $type, 'code' => $code, 'libelle' => $libelle, 'ordre' => ($i + 1) * 10],
                );
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM referentiel WHERE type IN ('genre_musical', 'langue')");
        $this->addSql('DROP INDEX idx_oeuvre_origine');
        $this->addSql('DROP INDEX idx_oeuvre_genre');
        $this->addSql('ALTER TABLE oeuvre DROP origine');
        $this->addSql('ALTER TABLE oeuvre DROP genre');
        $this->addSql('ALTER TABLE oeuvre DROP langue');
    }
}
