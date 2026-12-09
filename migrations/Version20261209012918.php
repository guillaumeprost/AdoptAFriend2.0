<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261209012918 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Animal identification';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE animal ADD identificationType VARCHAR(10) DEFAULT NULL');
        $this->addSql('ALTER TABLE animal ADD identificationNumber VARCHAR(20) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE animal DROP identificationType');
        $this->addSql('ALTER TABLE animal DROP identificationNumber');
    }
}
