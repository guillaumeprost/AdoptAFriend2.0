<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261209005659 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Roles in an organisation';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" ADD organisationRole VARCHAR(255) DEFAULT NULL');
        // Current members keep every right they had (#32).
        $this->addSql('UPDATE "user" SET organisationRole = \'admin\' WHERE organisation_id IS NOT NULL');
        // Deleting an association no longer deletes its members' accounts.
        $this->addSql('ALTER TABLE "user" DROP CONSTRAINT fk_8d93d6499e6b1585');
        $this->addSql('ALTER TABLE "user" ADD CONSTRAINT FK_8D93D6499E6B1585 FOREIGN KEY (organisation_id) REFERENCES Organisation (id) ON DELETE SET NULL NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" DROP CONSTRAINT FK_8D93D6499E6B1585');
        $this->addSql('ALTER TABLE "user" ADD CONSTRAINT fk_8d93d6499e6b1585 FOREIGN KEY (organisation_id) REFERENCES Organisation (id) NOT DEFERRABLE');
        $this->addSql('ALTER TABLE "user" DROP organisationRole');
    }
}
