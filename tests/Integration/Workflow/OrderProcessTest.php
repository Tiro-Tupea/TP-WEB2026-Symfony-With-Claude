<?php

declare(strict_types=1);

namespace App\Tests\Integration\Workflow;

use App\Entity\Embeddable\Address;
use App\Entity\Order;
use App\Entity\Product;
use App\Enum\OrderStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Symfony\Component\Workflow\WorkflowInterface;

final class OrderProcessTest extends KernelTestCase
{
    /** Transitions réalisables depuis chaque place. */
    private const AUTORISEES = [
        'cart' => ['submit', 'cancel'],
        'pending_payment' => ['pay', 'cancel'],
        'paid' => ['ship', 'refund'],
        'shipped' => ['refund'],
        'cancelled' => [],
        'refunded' => [],
    ];

    private const TRANSITIONS = ['submit', 'pay', 'ship', 'cancel', 'refund'];

    /** Chemin le plus court (transitions) pour atteindre chaque place. */
    private const CHEMINS = [
        'cart' => [],
        'pending_payment' => ['submit'],
        'paid' => ['submit', 'pay'],
        'shipped' => ['submit', 'pay', 'ship'],
        'cancelled' => ['submit', 'cancel'],
        'refunded' => ['submit', 'pay', 'refund'],
    ];

    private function workflow(): WorkflowInterface
    {
        return self::getContainer()->get('state_machine.order_process');
    }

    private function commande(bool $avecLigne = true): Order
    {
        $commande = new Order('CMD-20261211-ABCDEF', 'jean@example.com', 'Jean', 'Dupont', new Address('Jean Dupont', 'Rue de la Loi 16', null, '1000', 'Bruxelles', 'BE', null));
        if ($avecLigne) {
            $produit = new Product();
            $produit->setName('Clarinette')->setPriceInCents(1999)->setStock(5);
            $commande->addItem($produit, 2);
        }

        return $commande;
    }

    private function commandeA(string $place): Order
    {
        $commande = $this->commande();
        foreach (self::CHEMINS[$place] as $transition) {
            $this->workflow()->apply($commande, $transition);
        }
        $this->assertSame(OrderStatus::from($place), $commande->getStatus(), \sprintf('La préparation du test doit amener la commande à « %s ».', $place));

        return $commande;
    }

    public function testLesPlacesDeLaDefinitionCorrespondentALEnum(): void
    {
        $places = array_values($this->workflow()->getDefinition()->getPlaces());
        $attendues = array_map(static fn (OrderStatus $s): string => $s->value, OrderStatus::cases());

        sort($places);
        sort($attendues);
        $this->assertSame($attendues, $places, 'Les places du workflow doivent être exactement les cas de OrderStatus.');
    }

    public function testLaPlaceInitialeEstCart(): void
    {
        $this->assertSame(['cart'], array_values($this->workflow()->getDefinition()->getInitialPlaces()));
        $this->assertSame(OrderStatus::Cart, $this->commande()->getStatus());
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: bool}>
     */
    public static function matriceDesTransitions(): iterable
    {
        foreach (self::AUTORISEES as $place => $autorisees) {
            foreach (self::TRANSITIONS as $transition) {
                $ok = \in_array($transition, $autorisees, true);
                yield \sprintf('%s depuis %s : %s', $transition, $place, $ok ? 'autorisée' : 'refusée') => [$place, $transition, $ok];
            }
        }
    }

    #[DataProvider('matriceDesTransitions')]
    public function testMatriceDesTransitions(string $place, string $transition, bool $autorisee): void
    {
        $commande = $this->commandeA($place);

        $this->assertSame($autorisee, $this->workflow()->can($commande, $transition), \sprintf('« %s » depuis « %s » doit être %s.', $transition, $place, $autorisee ? 'autorisée' : 'refusée'));
    }

    #[DataProvider('matriceDesTransitions')]
    public function testApplyRefuseLesTransitionsInterditesEtLaisseStatutInchange(string $place, string $transition, bool $autorisee): void
    {
        if ($autorisee) {
            $this->expectNotToPerformAssertions();

            return;
        }
        $commande = $this->commandeA($place);

        try {
            $this->workflow()->apply($commande, $transition);
            $this->fail('La transition interdite aurait dû lever une exception.');
        } catch (NotEnabledTransitionException) {
            $this->assertSame(OrderStatus::from($place), $commande->getStatus(), 'Le statut ne doit pas changer après un refus.');
        }
    }

    public function testChaqueTransitionAboutitAuStatutAttendu(): void
    {
        $this->assertSame(OrderStatus::PendingPayment, $this->commandeA('pending_payment')->getStatus());
        $this->assertSame(OrderStatus::Paid, $this->commandeA('paid')->getStatus());
        $this->assertSame(OrderStatus::Shipped, $this->commandeA('shipped')->getStatus());
        $this->assertSame(OrderStatus::Cancelled, $this->commandeA('cancelled')->getStatus());
        $this->assertSame(OrderStatus::Refunded, $this->commandeA('refunded')->getStatus());
    }

    public function testCancelDepuisCartEstPossible(): void
    {
        $commande = $this->commande();

        $this->workflow()->apply($commande, 'cancel');

        $this->assertSame(OrderStatus::Cancelled, $commande->getStatus());
    }

    public function testSubmitEstBloqueeSurUneCommandeSansLigne(): void
    {
        $commande = $this->commande(avecLigne: false);

        $this->assertFalse($this->workflow()->can($commande, 'submit'), 'La garde « checkout » exige au moins une ligne.');
        $this->expectException(NotEnabledTransitionException::class);
        $this->workflow()->apply($commande, 'submit');
    }

    public function testSubmitEstAutoriseeAvecUneLigne(): void
    {
        $this->assertTrue($this->workflow()->can($this->commande(), 'submit'));
    }

    public function testSubmitEstBloqueeSiLEmailEstInvalide(): void
    {
        $commande = new Order('CMD-20261211-ABCDEF', 'pas-un-email', 'Jean', 'Dupont', new Address('Jean Dupont', 'Rue 1', null, '1000', 'Bruxelles'));
        $produit = new Product();
        $produit->setName('Flûte')->setPriceInCents(1000)->setStock(5);
        $commande->addItem($produit, 1);

        $this->assertFalse($this->workflow()->can($commande, 'submit'), 'Une commande invalide (email) ne doit pas être soumise.');
    }

    public function testToutesLesTransitionsDeLaDefinitionSontConnues(): void
    {
        $noms = array_map(static fn ($t): string => $t->getName(), $this->workflow()->getDefinition()->getTransitions());

        $this->assertEqualsCanonicalizing(self::TRANSITIONS, array_values(array_unique($noms)));
    }
}
