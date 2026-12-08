<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Animal: forAdoption / forFoster flags (adoptive family vs foster family)';
    }

    public function up(Schema $schema): void
    {
        // Existing animals were all published for adoption.
        $this->addSql('ALTER TABLE animal ADD forAdoption BOOLEAN DEFAULT true NOT NULL');
        $this->addSql('ALTER TABLE animal ADD forFoster BOOLEAN DEFAULT false NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE animal DROP forAdoption');
        $this->addSql('ALTER TABLE animal DROP forFoster');
    }
}
