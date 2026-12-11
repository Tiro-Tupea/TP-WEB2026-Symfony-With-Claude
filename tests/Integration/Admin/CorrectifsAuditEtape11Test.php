<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\Admin\AdminOrderTransitioner;
use App\Service\Admin\AdminUserGuard;
use App\Service\Admin\DeletionPolicy;
use App\Service\Admin\StockAdjuster;
use App\Service\Admin\StockAdjustmentException;
use App\Tests\Support\TrouveEntites;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Non-régression des 5 failles basses de l'audit de sécurité de l'étape 11 (B1, B3, B4, B5 ; B2 est côté fonctionnel).
 */
final class CorrectifsAuditEtape11Test extends KernelTestCase
{
    use Factories;

    use ResetDatabase;
    use TrouveEntites;

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    // ------------------------------------------------------------------ B1

    public function testRetrograderLeDernierAdministrateurEstRefuse(): void
    {
        $admin = UserFactory::new()->admin()->create();
        UserFactory::createOne(); // simple client
        $garde = self::getContainer()->get(AdminUserGuard::class);

        $this->expectException(\DomainException::class);
        $this->em()->wrapInTransaction(static fn () => $garde->assertAdminRemains($admin, false));
    }

    public function testRetrograderUnAdministrateurEstPermisQuandUnAutreRestePresent(): void
    {
        $a = UserFactory::new()->admin()->create();
        UserFactory::new()->admin()->create();
        $garde = self::getContainer()->get(AdminUserGuard::class);

        $this->em()->wrapInTransaction(static fn () => $garde->assertAdminRemains($a, false));
        $this->addToAssertionCount(1);
    }

    public function testRetrogradationMutuelleSequentielleLaisseToujoursUnAdmin(): void
    {
        $a = UserFactory::new()->admin()->create();
        $b = UserFactory::new()->admin()->create();
        $garde = self::getContainer()->get(AdminUserGuard::class);

        // A retire le rôle de B (autorisé), puis B (devenu simple utilisateur en base) ne peut plus rien…
        $b->setRoles([]);
        $this->em()->flush();
        // … et A, désormais seul admin, ne peut pas être rétrogradé par un tiers.
        $this->expectException(\DomainException::class);
        $this->em()->wrapInTransaction(static fn () => $garde->assertAdminRemains($a, false));
    }

    public function testSupprimerLeDernierAdministrateurEstRefuseParLaPolitique(): void
    {
        $admin = UserFactory::new()->admin()->create();
        $autre = UserFactory::createOne();
        $politique = self::getContainer()->get(DeletionPolicy::class);

        $this->assertStringContainsString('au moins un administrateur', (string) $politique->refusalReason($admin, $autre));
    }

    public function testMaintienDuRoleAdminNeDeclenchePasLeControle(): void
    {
        $admin = UserFactory::new()->admin()->create();
        self::getContainer()->get(AdminUserGuard::class)->assertAdminRemains($admin, true);
        $this->addToAssertionCount(1);
    }

    // ------------------------------------------------------------------ B3 / B4

    public function testImageTropGrandeEstRefusee(): void
    {
        $chemin = sys_get_temp_dir().'/audit11-grande.png';
        $im = imagecreatetruecolor(4001, 1);
        imagepng($im, $chemin);
        $fichier = new \Symfony\Component\HttpFoundation\File\UploadedFile($chemin, 'grande.png', 'image/png', null, true);

        $produit = ProductFactory::new()->withoutPersisting()->create();
        $produit->setImageFile($fichier);
        $violations = self::getContainer()->get(ValidatorInterface::class)->validateProperty($produit, 'imageFile');
        @unlink($chemin);

        $this->assertGreaterThan(0, \count($violations));
        $this->assertStringContainsString('trop large', (string) $violations->get(0)->getMessage());
    }

    public function testPrixEtStockAuDessusDuPlafondSontRefuses(): void
    {
        $produit = ProductFactory::new()->withoutPersisting()->create();
        $produit->setPriceInCents(Product::MAX_PRICE_IN_CENTS + 1);
        $produit->setStock(Product::MAX_STOCK + 1);
        $validateur = self::getContainer()->get(ValidatorInterface::class);

        $this->assertCount(1, $validateur->validateProperty($produit, 'priceInCents'));
        $this->assertCount(1, $validateur->validateProperty($produit, 'stock'));

        $produit->setPriceInCents(Product::MAX_PRICE_IN_CENTS);
        $produit->setStock(Product::MAX_STOCK);
        $this->assertCount(0, $validateur->validateProperty($produit, 'priceInCents'));
        $this->assertCount(0, $validateur->validateProperty($produit, 'stock'));
    }

    public function testIncreaseStockAuDessusDuPlafondEstRefuse(): void
    {
        $produit = ProductFactory::new()->withoutPersisting()->create(['stock' => Product::MAX_STOCK - 1]);

        $this->expectException(\DomainException::class);
        $produit->increaseStock(2);
    }

    public function testAjustementDeStockAuDessusDuPlafondEstRefuseSansModification(): void
    {
        $produit = ProductFactory::createOne(['stock' => Product::MAX_STOCK - 5]);

        try {
            self::getContainer()->get(StockAdjuster::class)->adjust($produit->getId(), 10);
            $this->fail('Le dépassement du plafond doit être refusé.');
        } catch (StockAdjustmentException $e) {
            $this->assertStringContainsString('plafond', $e->getMessage());
        }

        self::ensureKernelShutdown();
        self::bootKernel();
        $this->assertSame(Product::MAX_STOCK - 5, $this->trouver(Product::class, $produit->getId())->getStock());
    }

    // ------------------------------------------------------------------ B5

    public function testEchecSmtpNAnnulePasLExpeditionNiNeLeveDException(): void
    {
        $mailerEnPanne = new class implements MailerInterface {
            public int $tentatives = 0;

            public bool $enPanne = false;

            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                if (!$this->enPanne) {
                    return;
                }
                ++$this->tentatives;
                throw new TransportException('SMTP indisponible');
            }
        };
        self::bootKernel();
        self::getContainer()->set(MailerInterface::class, $mailerEnPanne);

        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 10]), 1]])->payee()->create();
        $id = $commande->getId();
        $mailerEnPanne->enPanne = true; // la panne ne survient qu'à l'expédition (la création a déjà payé la commande)

        self::getContainer()->get(AdminOrderTransitioner::class)->apply($id, 'ship');

        $this->assertSame(1, $mailerEnPanne->tentatives, 'L\'envoi de l\'email d\'expédition a été tenté une fois.');
        $this->em()->clear();
        $this->assertSame(OrderStatus::Shipped, $this->trouver(Order::class, $id)->getStatus());
    }

    public function testUnSeulEmailDExpeditionEstEnvoyeApresLeCommit(): void
    {
        $commande = OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 10]), 1]])->payee()->create();
        $avant = \count($this->emailsExpedition());

        self::getContainer()->get(AdminOrderTransitioner::class)->apply($commande->getId(), 'ship');

        $this->assertCount($avant + 1, $this->emailsExpedition());
    }

    public function testLesFixturesExpedieesNEnvoientAucunEmailDExpedition(): void
    {
        OrderFactory::new()->avecLignes([[ProductFactory::createOne(['stock' => 10]), 1]])->expediee()->create();

        $this->assertCount(0, $this->emailsExpedition());
    }

    /** @return list<object> */
    private function emailsExpedition(): array
    {
        return array_values(array_filter(
            $this->getMailerMessages(),
            static fn ($m): bool => $m instanceof \Symfony\Component\Mime\Email && str_contains((string) $m->getSubject(), 'a été expédiée'),
        ));
    }
}
