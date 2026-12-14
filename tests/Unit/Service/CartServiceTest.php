<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Dto\Cart\CartSummary;
use App\Entity\Product;
use App\Repository\ProductRepository;
use App\Service\CartException;
use App\Service\CartService;
use App\Service\ShippingCostCalculator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Uid\Uuid;

final class CartServiceTest extends TestCase
{
    private Session $session;

    /** @var array<string, Product> catalogue en mémoire, indexé par UUID RFC 4122 */
    private array $catalogue = [];

    private int $appelsRepository = 0;

    private function service(bool $sessionPrecedente = true): CartService
    {
        $this->session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($this->session);
        if ($sessionPrecedente) {
            $request->cookies->set($this->session->getName(), 'abc');
        }
        $pile = new RequestStack();
        $pile->push($request);

        $depot = $this->createStub(ProductRepository::class);
        $depot->method('findActiveByIds')->willReturnCallback(function (array $ids): array {
            ++$this->appelsRepository;
            $trouves = [];
            foreach ($ids as $id) {
                $produit = $this->catalogue[$id->toRfc4122()] ?? null;
                if (null !== $produit && $produit->isActive()) {
                    $trouves[$id->toRfc4122()] = $produit;
                }
            }

            return $trouves;
        });

        $depot->method('findBy')->willReturnCallback(function (array $criteres): array {
            $trouves = [];
            foreach ($criteres['id'] as $id) {
                if (isset($this->catalogue[$id->toRfc4122()])) {
                    $trouves[] = $this->catalogue[$id->toRfc4122()];
                }
            }

            return $trouves;
        });

        return new CartService($pile, $depot, new ShippingCostCalculator(990, 30000, 2100));
    }

    private function produit(int $prix = 1999, int $stock = 50, bool $actif = true, string $nom = 'Clarinette'): Product
    {
        $produit = new Product();
        $produit->setName($nom)->setPriceInCents($prix)->setStock($stock)->setIsActive($actif);
        $this->catalogue[$produit->getId()->toRfc4122()] = $produit;

        return $produit;
    }

    public function testAjoutEtCumulDesQuantites(): void
    {
        $panier = $this->service();
        $produit = $this->produit();

        $this->assertSame(2, $panier->add($produit, 2));
        $this->assertSame(5, $panier->add($produit, 3), 'Les ajouts successifs doivent se cumuler.');
        $this->assertSame([$produit->getId()->toRfc4122() => 5], $panier->getQuantities());
        $this->assertSame(5, $panier->itemCount());
        $this->assertFalse($panier->isEmpty());
    }

    public function testQuantiteNulleOuNegativeEstRefusee(): void
    {
        $panier = $this->service();

        $this->expectException(CartException::class);
        $panier->add($this->produit(), 0);
    }

    public function testPlafondParLigneEstApplique(): void
    {
        $panier = $this->service();
        $produit = $this->produit(stock: 50);

        $this->assertSame(CartService::MAX_QUANTITY_PER_LINE, $panier->add($produit, 25), 'La quantité est plafonnée silencieusement à 10.');
        $this->assertSame(CartService::MAX_QUANTITY_PER_LINE, $panier->add($produit, 1), 'Un ajout au-delà du plafond ne dépasse pas 10.');
    }

    public function testPlafondAuStockEstApplique(): void
    {
        $panier = $this->service();
        $produit = $this->produit(stock: 3);

        $this->assertSame(3, $panier->add($produit, 8), 'La quantité est plafonnée au stock disponible.');
    }

    public function testProduitInactifLeveUneExceptionSansModifierLePanier(): void
    {
        $panier = $this->service();
        $actif = $this->produit();
        $panier->add($actif, 1);
        $inactif = $this->produit(actif: false, nom: 'Hautbois');

        try {
            $panier->add($inactif, 1);
            $this->fail('Un produit inactif ne doit pas pouvoir être ajouté.');
        } catch (CartException $e) {
            $this->assertStringContainsString('Hautbois', $e->getMessage());
        }
        $this->assertSame([$actif->getId()->toRfc4122() => 1], $panier->getQuantities(), 'Le panier ne doit pas être modifié.');
    }

    public function testProduitEnRuptureLeveUneException(): void
    {
        $panier = $this->service();

        $this->expectException(CartException::class);
        $panier->add($this->produit(stock: 0), 1);
    }

    public function testLePanierEstLimiteATrenteLignes(): void
    {
        $panier = $this->service();
        for ($i = 0; $i < CartService::MAX_LINES; ++$i) {
            $panier->add($this->produit(nom: 'Produit '.$i), 1);
        }

        $this->assertCount(30, $panier->getQuantities());
        try {
            $panier->add($this->produit(nom: 'Un de trop'), 1);
            $this->fail('La 31e ligne doit être refusée.');
        } catch (CartException $e) {
            $this->assertStringContainsString('plein', $e->getMessage());
        }
        $this->assertCount(30, $panier->getQuantities());
    }

    public function testAjouterUneLigneExistanteEstPossibleQuandLePanierEstPlein(): void
    {
        $panier = $this->service();
        $premier = $this->produit();
        $panier->add($premier, 1);
        for ($i = 1; $i < CartService::MAX_LINES; ++$i) {
            $panier->add($this->produit(nom: 'P'.$i), 1);
        }

        $this->assertSame(2, $panier->add($premier, 1), 'Cumuler sur une ligne existante ne crée pas de nouvelle ligne.');
    }

    public function testSetQuantityMetAJourEtPlafonne(): void
    {
        $panier = $this->service();
        $produit = $this->produit(stock: 4);
        $panier->add($produit, 1);
        $id = $produit->getId()->toRfc4122();

        $this->assertSame(3, $panier->setQuantity($id, 3));
        $this->assertSame(4, $panier->setQuantity($id, 9), 'Plafonné au stock.');
    }

    public function testSetQuantityAZeroOuNegatifRetireLaLigne(): void
    {
        $panier = $this->service();
        $produit = $this->produit();
        $panier->add($produit, 2);

        $this->assertSame(0, $panier->setQuantity($produit->getId()->toRfc4122(), 0));
        $this->assertTrue($panier->isEmpty());
    }

    public function testSetQuantityAvecIdentifiantInvalideLeveUneException(): void
    {
        $panier = $this->service();

        $this->expectException(CartException::class);
        $panier->setQuantity('pas-un-uuid', 2);
    }

    public function testSetQuantitySurProduitAbsentDuPanierLeveUneException(): void
    {
        $panier = $this->service();
        $produit = $this->produit();

        $this->expectException(CartException::class);
        $panier->setQuantity($produit->getId()->toRfc4122(), 2);
    }

    public function testSetQuantityAccepteUnUuidEnMajusculesEtLeNormalise(): void
    {
        $panier = $this->service();
        $produit = $this->produit();
        $panier->add($produit, 1);

        $panier->setQuantity(strtoupper($produit->getId()->toRfc4122()), 4);

        $this->assertSame([$produit->getId()->toRfc4122() => 4], $panier->getQuantities(), 'La clé doit rester en RFC 4122 minuscule.');
    }

    public function testSetQuantitySurProduitDevenuInactifRetireLaLigneEtLeveUneException(): void
    {
        $panier = $this->service();
        $produit = $this->produit();
        $panier->add($produit, 1);
        $produit->setIsActive(false);

        try {
            $panier->setQuantity($produit->getId()->toRfc4122(), 2);
            $this->fail('Un produit devenu inactif ne peut plus être modifié.');
        } catch (CartException) {
        }
        $this->assertTrue($panier->isEmpty(), 'La ligne obsolète doit être retirée.');
    }

    public function testRemoveRetireLaLigneEtIgnoreUnIdentifiantInvalide(): void
    {
        $panier = $this->service();
        $a = $this->produit();
        $b = $this->produit(nom: 'Flûte');
        $panier->add($a, 1);
        $panier->add($b, 1);

        $panier->remove('n-importe-quoi');
        $this->assertCount(2, $panier->getQuantities(), 'Un identifiant invalide est ignoré.');

        $panier->remove($a->getId()->toRfc4122());
        $this->assertSame([$b->getId()->toRfc4122() => 1], $panier->getQuantities());
    }

    public function testClearVideLePanier(): void
    {
        $panier = $this->service();
        $panier->add($this->produit(), 2);

        $panier->clear();

        $this->assertTrue($panier->isEmpty());
        $this->assertSame(0, $panier->itemCount());
    }

    public function testGetSummaryCalculeLesMontantsEnCentimesEntiers(): void
    {
        $panier = $this->service();
        $a = $this->produit(prix: 1999);
        $b = $this->produit(prix: 4505, nom: 'Flûte');
        $panier->add($a, 3);
        $panier->add($b, 2);

        $resume = $panier->getSummary();

        $this->assertCount(2, $resume->lines);
        $this->assertSame(5, $resume->itemCount);
        $this->assertSame(3 * 1999 + 2 * 4505, $resume->subtotalInCents);
        $this->assertSame(15007, $resume->subtotalInCents);
        $this->assertSame(5997, $resume->lines[0]->lineTotalInCents);
        $this->assertSame(990, $resume->shipping->feeInCents, 'Sous le seuil de 300 EUR : forfait.');
        $this->assertSame(15007 + 990, $resume->totalInCents);
        // @phpstan-ignore method.alreadyNarrowedType (garde-fou de non-régression : les montants restent des entiers)
        $this->assertIsInt($resume->totalInCents);
        $this->assertSame([], $resume->notices);
    }

    public function testGetSummaryAuSeuilOffreLePort(): void
    {
        $panier = $this->service();
        $panier->add($this->produit(prix: 15000), 2);

        $resume = $panier->getSummary();

        $this->assertSame(30000, $resume->subtotalInCents);
        $this->assertTrue($resume->shipping->isFree);
        $this->assertSame(30000, $resume->totalInCents);
    }

    public function testGetSummaryPanierVideNAPasDePort(): void
    {
        $resume = $this->service()->getSummary();

        $this->assertTrue($resume->isEmpty());
        $this->assertSame(0, $resume->totalInCents);
        $this->assertSame(0, $resume->shipping->feeInCents);
        $this->assertSame(0, $this->appelsRepository, 'Un panier vide ne doit déclencher aucune requête.');
    }

    public function testGetSummaryUtiliseUneSeuleRequeteProduits(): void
    {
        $panier = $this->service();
        $panier->add($this->produit(), 1);
        $panier->add($this->produit(nom: 'B'), 1);
        $this->appelsRepository = 0;

        $panier->getSummary();

        $this->assertSame(1, $this->appelsRepository);
    }

    public function testGetSummaryPurgeUnProduitInactifAvecNoticeEtReecritLaSession(): void
    {
        $panier = $this->service();
        $reste = $this->produit(nom: 'Flûte');
        $retire = $this->produit(nom: 'Hautbois');
        $panier->add($reste, 1);
        $panier->add($retire, 2);
        $retire->setIsActive(false);

        $resume = $panier->getSummary();

        $this->assertCount(1, $resume->lines);
        $this->assertCount(1, $resume->notices);
        $this->assertSame('notice.cart.removed_named', $this->notice($resume)->getMessage());
        $this->assertSame('Hautbois', $this->notice($resume)->getParameters()['name'], 'La notice doit nommer le produit inactif.');
        $this->assertSame([$reste->getId()->toRfc4122() => 1], $this->session->get('cart'), 'La session doit être réécrite sans la ligne obsolète.');
    }

    public function testGetSummaryPurgeUnProduitDisparu(): void
    {
        $panier = $this->service();
        $produit = $this->produit();
        $panier->add($produit, 1);
        unset($this->catalogue[$produit->getId()->toRfc4122()]);

        $resume = $panier->getSummary();

        $this->assertTrue($resume->isEmpty());
        $this->assertCount(1, $resume->notices);
        $this->assertSame('notice.cart.removed', $this->notice($resume)->getMessage(), 'Produit disparu : notice anonyme.');
        $this->assertTrue($panier->isEmpty());
        $this->assertSame(0, $resume->totalInCents);
    }

    public function testGetSummaryPurgeUnProduitEnRupture(): void
    {
        $panier = $this->service();
        $produit = $this->produit(stock: 5);
        $panier->add($produit, 2);
        $produit->setStock(0);

        $resume = $panier->getSummary();

        $this->assertTrue($resume->isEmpty());
        $this->assertSame('notice.cart.removed_named', $this->notice($resume)->getMessage());
    }

    public function testGetSummaryRamenesLaQuantiteAuStock(): void
    {
        $panier = $this->service();
        $produit = $this->produit(prix: 1000, stock: 6);
        $panier->add($produit, 6);
        $produit->setStock(2);

        $resume = $panier->getSummary();

        $this->assertSame(2, $resume->lines[0]->quantity);
        $this->assertSame(2000, $resume->subtotalInCents);
        $this->assertSame(2, $resume->lines[0]->maxQuantity);
        $this->assertSame('notice.cart.reduced', $this->notice($resume)->getMessage());
        $this->assertSame(2, $this->notice($resume)->getParameters()['max']);
        $this->assertSame([$produit->getId()->toRfc4122() => 2], $this->session->get('cart'));
    }

    public function testLePrixEstToujoursRelusDepuisLeProduit(): void
    {
        $panier = $this->service();
        $produit = $this->produit(prix: 1000);
        $panier->add($produit, 1);
        $produit->setPriceInCents(1250);

        $this->assertSame(1250, $panier->getSummary()->subtotalInCents);
        $this->assertSame([$produit->getId()->toRfc4122() => 1], $this->session->get('cart'), 'Seules des paires uuid => quantité sont stockées.');
    }

    public function testDonneesCorrompuesEnSessionSontIgnorees(): void
    {
        $panier = $this->service();
        $valide = $this->produit();
        $this->session->set('cart', [
            $valide->getId()->toRfc4122() => 2,
            'pas-un-uuid' => 3,
            Uuid::v7()->toRfc4122() => -1,
            Uuid::v7()->toRfc4122().'' => '5',
        ]);

        $this->assertSame([$valide->getId()->toRfc4122() => 2], $panier->getQuantities());
    }

    public function testLectureSansSessionPrecedenteNeDemarrePasLaSession(): void
    {
        $panier = $this->service(sessionPrecedente: false);

        $this->assertSame(0, $panier->itemCount());
        $this->assertTrue($panier->isEmpty());
        $this->assertSame([], $panier->getQuantities());
        $this->assertTrue($panier->getSummary()->isEmpty());
        $panier->clear();

        $this->assertFalse($this->session->isStarted(), 'Un visiteur sans panier ne doit pas recevoir de session.');
    }

    public function testUneEcritureDemarreLaSession(): void
    {
        $panier = $this->service(sessionPrecedente: false);

        $panier->add($this->produit(), 1);

        $this->assertTrue($this->session->isStarted());
        $this->assertSame(1, $panier->itemCount(), 'Après écriture, la session est démarrée et le panier est lisible.');
    }

    private function notice(CartSummary $resume): TranslatableMessage
    {
        $notice = $resume->notices[0];
        $this->assertInstanceOf(TranslatableMessage::class, $notice);

        return $notice;
    }
}
