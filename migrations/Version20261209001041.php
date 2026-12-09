<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261209001041 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop the unused geo columns';
    }

    public function up(Schema $schema): void
    {
        // Never filled: distances are computed from location.lat / location.lng.
        $this->addSql('ALTER TABLE animal DROP geo');
        $this->addSql('ALTER TABLE organisation DROP geo');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE animal ADD geo GEOGRAPHY(POINT,4326) DEFAULT NULL');
        $this->addSql('ALTER TABLE organisation ADD geo GEOGRAPHY(POINT,4326) DEFAULT NULL');
    }
}
