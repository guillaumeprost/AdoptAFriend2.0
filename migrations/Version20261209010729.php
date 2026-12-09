<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261209010729 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Cat fields';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE animal ADD lifestyle VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE animal ADD fivFelvTested BOOLEAN DEFAULT NULL');
        // The abstract "animal" discriminator could never be loaded: no such rows should exist.
        $this->addSql('UPDATE animal SET species = \'dog\' WHERE species = \'animal\'');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE animal DROP lifestyle');
        $this->addSql('ALTER TABLE animal DROP fivFelvTested');
    }
}
