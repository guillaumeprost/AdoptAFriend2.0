<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** #69: the association's public showcase (mission, contact, links, area, hours), all optional. */
final class Version20261210003828 extends AbstractMigration
{
    private const COLUMNS = [
        'mission' => 'VARCHAR(160)',
        'publicEmail' => 'VARCHAR(180)',
        'phone' => 'VARCHAR(30)',
        'website' => 'VARCHAR(255)',
        'facebook' => 'VARCHAR(255)',
        'instagram' => 'VARCHAR(255)',
        'interventionArea' => 'VARCHAR(255)',
        'openingHours' => 'TEXT',
    ];

    public function getDescription(): string
    {
        return 'Organisation showcase fields (#69)';
    }

    public function up(Schema $schema): void
    {
        foreach (self::COLUMNS as $column => $type) {
            $this->addSql(sprintf('ALTER TABLE organisation ADD %s %s DEFAULT NULL', $column, $type));
        }
    }

    public function down(Schema $schema): void
    {
        foreach (array_keys(self::COLUMNS) as $column) {
            $this->addSql(sprintf('ALTER TABLE organisation DROP %s', $column));
        }
    }
}
