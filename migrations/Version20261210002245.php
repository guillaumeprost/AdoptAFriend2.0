<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** #125: whether an association places animals in foster families (on by default). */
final class Version20261210002245 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Organisation::offersFoster (#125)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE organisation ADD offersFoster BOOLEAN DEFAULT true NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE organisation DROP offersFoster');
    }
}
