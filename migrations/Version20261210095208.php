<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Service\OrganisationSlugger;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\String\Slugger\AsciiSlugger;

/** #71: readable addresses for the associations' pages. */
final class Version20261210095208 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Organisation::slug and formerSlugs, filled for existing associations (#71)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE organisation ADD slug VARCHAR(80) DEFAULT NULL');
        $this->addSql('ALTER TABLE organisation ADD formerSlugs JSON DEFAULT \'[]\' NOT NULL');
    }

    /** Slugs from the names, unique, oldest association first; then the column becomes required. */
    public function postUp(Schema $schema): void
    {
        $slugger = new AsciiSlugger('fr');
        $taken = array_flip(OrganisationSlugger::RESERVED);
        foreach ($this->connection->fetchAllAssociative('SELECT id, name FROM organisation ORDER BY id') as $row) {
            $base = $slugger->slug((string) $row['name'])->lower()->truncate(70, '', false)->trim('-')->toString();
            if ($base === '' || !preg_match('/[a-z]/', $base)) {
                $base = trim('association-' . $base, '-');
            }
            $slug = $base;
            for ($n = 2; isset($taken[$slug]); ++$n) {
                $slug = $base . '-' . $n;
            }
            $taken[$slug] = true;
            $this->connection->executeStatement('UPDATE organisation SET slug = :slug WHERE id = :id', ['slug' => $slug, 'id' => $row['id']]);
        }
        $this->connection->executeStatement('ALTER TABLE organisation ALTER slug SET NOT NULL');
        $this->connection->executeStatement('CREATE UNIQUE INDEX UNIQ_FED0E94C989D9B62 ON organisation (slug)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS UNIQ_FED0E94C989D9B62');
        $this->addSql('ALTER TABLE organisation DROP slug');
        $this->addSql('ALTER TABLE organisation DROP formerSlugs');
    }
}
