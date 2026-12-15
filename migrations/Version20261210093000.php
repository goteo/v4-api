<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210093000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Adds user_promoter table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE user_promoter (user_id INT NOT NULL, iban LONGTEXT DEFAULT NULL, contacts JSON DEFAULT NULL COMMENT \'(DC2Type:json)\', terms_version VARCHAR(255) DEFAULT NULL, terms_accepted_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', bank_certificate_key VARCHAR(255) DEFAULT NULL, bank_certificate_uploaded_at DATETIME DEFAULT NULL COMMENT \'(DC2Type:datetime_immutable)\', PRIMARY KEY(user_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE user_promoter ADD CONSTRAINT FK_5C34CDA3A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user_promoter DROP FOREIGN KEY FK_5C34CDA3A76ED395');
        $this->addSql('DROP TABLE user_promoter');
    }
}
