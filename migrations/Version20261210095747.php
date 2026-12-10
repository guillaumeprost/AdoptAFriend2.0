<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210095747 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Organisation::kind and caredSpecies (#72), species pre-filled from the animals listed';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE organisation ADD kind VARCHAR(30) DEFAULT NULL');
        $this->addSql('ALTER TABLE organisation ADD caredSpecies JSON DEFAULT \'[]\' NOT NULL');
        // Start from what each association already lists.
        $this->addSql(<<<'SQL'
            UPDATE organisation o SET caredSpecies = sub.species
            FROM (SELECT organisation_id, json_agg(DISTINCT species ORDER BY species) AS species FROM animal
                  WHERE organisation_id IS NOT NULL AND status <> 'deleted' GROUP BY organisation_id) sub
            WHERE sub.organisation_id = o.id
            SQL);
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE Organisation DROP kind');
        $this->addSql('ALTER TABLE Organisation DROP caredSpecies');
    }
}
