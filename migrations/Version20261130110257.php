<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130110257 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add banner image URL to users';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD banner LONGTEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user DROP banner');
    }
}
