<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** #111: answers to the membership application form. */
final class Version20261210004256 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'MembershipRequest::answers (#111)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE membershiprequest ADD answers JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE membershiprequest DROP answers');
    }
}
