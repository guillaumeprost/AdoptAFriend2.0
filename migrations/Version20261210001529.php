<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * #121: a foster's start, planned end and actual end; filled from the history
 * for the fosters already started.
 */
final class Version20261210001529 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Foster dates on adoption requests (#121)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE adoptionrequest ADD fosterStartedAt DATE DEFAULT NULL');
        $this->addSql('ALTER TABLE adoptionrequest ADD fosterPlannedEndAt DATE DEFAULT NULL');
        $this->addSql('ALTER TABLE adoptionrequest ADD fosterEndedAt DATE DEFAULT NULL');

        // Fosters already started: first move to "fostering"; ended ones: last move out of it.
        $this->addSql("UPDATE adoptionrequest r SET fosterStartedAt = (
            SELECT MIN(c.createdat)::date FROM statuschange c WHERE c.adoptionrequest_id = r.id AND c.tostatus = 'fostering'
        ) WHERE r.kind = 'foster'");
        $this->addSql("UPDATE adoptionrequest r SET fosterEndedAt = (
            SELECT MAX(c.createdat)::date FROM statuschange c WHERE c.adoptionrequest_id = r.id AND c.fromstatus = 'fostering'
        ) WHERE r.kind = 'foster' AND r.status IN ('foster_ended', 'adopted')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE adoptionrequest DROP fosterStartedAt');
        $this->addSql('ALTER TABLE adoptionrequest DROP fosterPlannedEndAt');
        $this->addSql('ALTER TABLE adoptionrequest DROP fosterEndedAt');
    }
}
