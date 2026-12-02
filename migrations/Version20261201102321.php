<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201102321 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add FULLTEXT index on project title';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE FULLTEXT INDEX IDX_2FB3D0EE2B36786B ON project (title)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IDX_2FB3D0EE2B36786B ON project');
    }
}
