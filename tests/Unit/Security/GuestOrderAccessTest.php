<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\Embeddable\Address;
use App\Entity\Order;
use App\Security\GuestOrderAccess;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class GuestOrderAccessTest extends TestCase
{
    private Session $session;

    private function acces(bool $sessionPrecedente = true): GuestOrderAccess
    {
        $this->session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($this->session);
        if ($sessionPrecedente) {
            $request->cookies->set($this->session->getName(), 'abc');
        }
        $pile = new RequestStack();
        $pile->push($request);

        return new GuestOrderAccess($pile);
    }

    private function commande(): Order
    {
        return new Order('CMD-20261211-ABCDEF', 'a@example.com', 'Jean', 'Dupont', new Address('Jean Dupont', 'Rue 1', null, '1000', 'Bruxelles'));
    }

    public function testUneCommandeAccordeeEstAccessible(): void
    {
        $acces = $this->acces();
        $commande = $this->commande();

        $this->assertFalse($acces->isGranted($commande));
        $acces->grant($commande);
        $this->assertTrue($acces->isGranted($commande));
        $this->assertFalse($acces->isGranted($this->commande()), 'Une autre commande ne doit pas être accessible.');
    }

    public function testSeulesLesDixDernieresCommandesSontConservees(): void
    {
        $acces = $this->acces();
        $commandes = [];
        for ($i = 0; $i < 12; ++$i) {
            $commandes[$i] = $this->commande();
            $acces->grant($commandes[$i]);
        }

        $this->assertFalse($acces->isGranted($commandes[0]));
        $this->assertFalse($acces->isGranted($commandes[1]));
        $this->assertTrue($acces->isGranted($commandes[2]));
        $this->assertTrue($acces->isGranted($commandes[11]));
    }

    public function testAccorderDeuxFoisNeDupliquePas(): void
    {
        $acces = $this->acces();
        $commande = $this->commande();

        $acces->grant($commande);
        $acces->grant($commande);

        $this->assertCount(1, $this->session->get('order_access'));
    }

    public function testSansSessionPrecedenteAucunAccesEtPasDeSessionDemarree(): void
    {
        $acces = $this->acces(sessionPrecedente: false);

        $this->assertFalse($acces->isGranted($this->commande()));
        $this->assertFalse($this->session->isStarted());
    }

    public function testClearOublieToutesLesCommandesAccordees(): void
    {
        $acces = $this->acces();
        $commande = $this->commande();
        $acces->grant($commande);

        $acces->clear();

        $this->assertFalse($acces->isGranted($commande));
    }
}
