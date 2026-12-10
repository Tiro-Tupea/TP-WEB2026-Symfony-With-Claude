<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Schéma initial de la boutique.
 */
final class Version20261210125720 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Schéma initial : marques, catégories, produits, utilisateurs, commandes (adresse de livraison, TVA) et lignes de commande.';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE brand (id BINARY(16) NOT NULL, name VARCHAR(100) NOT NULL, slug VARCHAR(120) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX uniq_brand_name (name), UNIQUE INDEX uniq_brand_slug (slug), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE category (id BINARY(16) NOT NULL, name VARCHAR(100) NOT NULL, slug VARCHAR(120) NOT NULL, description LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX uniq_category_name (name), UNIQUE INDEX uniq_category_slug (slug), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE customer_order (id BINARY(16) NOT NULL, reference VARCHAR(20) NOT NULL, customer_email VARCHAR(180) NOT NULL, customer_first_name VARCHAR(100) NOT NULL, customer_last_name VARCHAR(100) NOT NULL, status VARCHAR(20) NOT NULL, subtotal_in_cents INT UNSIGNED DEFAULT 0 NOT NULL, shipping_in_cents INT UNSIGNED DEFAULT 0 NOT NULL, shipping_vat_rate_basis_points SMALLINT UNSIGNED DEFAULT 0 NOT NULL, shipping_tax_in_cents INT UNSIGNED DEFAULT 0 NOT NULL, total_tax_in_cents INT UNSIGNED DEFAULT 0 NOT NULL, total_excl_tax_in_cents INT UNSIGNED DEFAULT 0 NOT NULL, total_in_cents INT UNSIGNED DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, shipping_recipient_name VARCHAR(150) NOT NULL, shipping_line1 VARCHAR(255) NOT NULL, shipping_line2 VARCHAR(255) DEFAULT NULL, shipping_postal_code VARCHAR(10) NOT NULL, shipping_city VARCHAR(100) NOT NULL, shipping_country_code CHAR(2) NOT NULL, shipping_phone VARCHAR(30) DEFAULT NULL, customer_id BINARY(16) DEFAULT NULL, INDEX idx_order_customer_created (customer_id, created_at), INDEX idx_order_customer_email (customer_email), INDEX idx_order_status (status), UNIQUE INDEX uniq_order_reference (reference), INDEX IDX_3B1CE6A39395C3F3 (customer_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE order_item (id BINARY(16) NOT NULL, product_name VARCHAR(150) NOT NULL, product_image VARCHAR(255) DEFAULT NULL, product_brand VARCHAR(100) DEFAULT NULL, unit_price_in_cents INT UNSIGNED NOT NULL, vat_rate_basis_points SMALLINT UNSIGNED NOT NULL, tax_in_cents INT UNSIGNED NOT NULL, quantity INT UNSIGNED NOT NULL, order_id BINARY(16) NOT NULL, product_id BINARY(16) DEFAULT NULL, INDEX idx_order_item_order (order_id), INDEX idx_order_item_product (product_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE product (id BINARY(16) NOT NULL, name VARCHAR(150) NOT NULL, description LONGTEXT DEFAULT NULL, price_in_cents INT UNSIGNED NOT NULL, vat_rate SMALLINT UNSIGNED DEFAULT 2100 NOT NULL, stock INT UNSIGNED DEFAULT 0 NOT NULL, is_active TINYINT DEFAULT 1 NOT NULL, image_filename VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, category_id BINARY(16) NOT NULL, brand_id BINARY(16) DEFAULT NULL, INDEX idx_product_category (category_id), INDEX idx_product_brand (brand_id), INDEX idx_product_active (is_active), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE user (id BINARY(16) NOT NULL, email VARCHAR(180) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, first_name VARCHAR(100) NOT NULL, last_name VARCHAR(100) NOT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX uniq_user_email (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE messenger_messages (id BIGINT AUTO_INCREMENT NOT NULL, body LONGTEXT NOT NULL, headers LONGTEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL, INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 (queue_name, available_at, delivered_at, id), PRIMARY KEY (id))');
        $this->addSql('ALTER TABLE customer_order ADD CONSTRAINT FK_3B1CE6A39395C3F3 FOREIGN KEY (customer_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE order_item ADD CONSTRAINT FK_52EA1F098D9F6D38 FOREIGN KEY (order_id) REFERENCES customer_order (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE order_item ADD CONSTRAINT FK_52EA1F094584665A FOREIGN KEY (product_id) REFERENCES product (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE product ADD CONSTRAINT FK_D34A04AD12469DE2 FOREIGN KEY (category_id) REFERENCES category (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE product ADD CONSTRAINT FK_D34A04AD44F5D008 FOREIGN KEY (brand_id) REFERENCES brand (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE customer_order DROP FOREIGN KEY FK_3B1CE6A39395C3F3');
        $this->addSql('ALTER TABLE order_item DROP FOREIGN KEY FK_52EA1F098D9F6D38');
        $this->addSql('ALTER TABLE order_item DROP FOREIGN KEY FK_52EA1F094584665A');
        $this->addSql('ALTER TABLE product DROP FOREIGN KEY FK_D34A04AD12469DE2');
        $this->addSql('ALTER TABLE product DROP FOREIGN KEY FK_D34A04AD44F5D008');
        $this->addSql('DROP TABLE brand');
        $this->addSql('DROP TABLE category');
        $this->addSql('DROP TABLE customer_order');
        $this->addSql('DROP TABLE order_item');
        $this->addSql('DROP TABLE product');
        $this->addSql('DROP TABLE user');
        $this->addSql('DROP TABLE messenger_messages');
    }
}
