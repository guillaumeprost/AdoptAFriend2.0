<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261209010159 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Foster requests';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE adoptionrequest ADD kind VARCHAR(20) DEFAULT \'adoption\' NOT NULL');
        $this->addSql('ALTER TABLE adoptionrequest ADD q_fosterDuration VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE adoptionrequest ADD q_fosterFrom DATE DEFAULT NULL');
        $this->addSql('ALTER TABLE adoptionrequest ADD q_canTravel BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE adoptionrequest ADD q_fosterExperience TEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE adoptionrequest DROP kind');
        $this->addSql('ALTER TABLE adoptionrequest DROP q_fosterDuration');
        $this->addSql('ALTER TABLE adoptionrequest DROP q_fosterFrom');
        $this->addSql('ALTER TABLE adoptionrequest DROP q_canTravel');
        $this->addSql('ALTER TABLE adoptionrequest DROP q_fosterExperience');
    }
}
