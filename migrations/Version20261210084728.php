<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** #134: reminders for dormant adoption requests, and meeting dates. */
final class Version20261210084728 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'AdoptionRequest: lastAnswerAt, remindedAt, meetingAt, meetingRemindedAt (#134)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE adoptionrequest ADD lastAnswerAt TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE adoptionrequest ADD remindedAt TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE adoptionrequest ADD meetingAt TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE adoptionrequest ADD meetingRemindedAt TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        // Last answer from the association, from the history: the request itself, the
        // moves not made by the adopter, and the association's visible messages.
        $this->addSql(<<<'SQL'
            UPDATE adoptionrequest r SET lastAnswerAt = GREATEST(
                (SELECT MAX(s.createdAt) FROM statuschange s WHERE s.adoptionRequest_id = r.id
                    AND (s.fromStatus IS NULL OR s.author_id IS DISTINCT FROM r.user_id)),
                (SELECT MAX(c.createdAt) FROM comment c WHERE c.adoptionRequest_id = r.id
                    AND c.internal = false AND c.author_id <> r.user_id)
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE adoptionrequest DROP lastAnswerAt');
        $this->addSql('ALTER TABLE adoptionrequest DROP remindedAt');
        $this->addSql('ALTER TABLE adoptionrequest DROP meetingAt');
        $this->addSql('ALTER TABLE adoptionrequest DROP meetingRemindedAt');
    }
}
