<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Checkout;

use App\Repository\OrderRepository;
use App\Service\Checkout\OrderReferenceGenerator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class OrderReferenceGeneratorTest extends TestCase
{
    public function testLeFormatRespecteLaRegexDeLEntiteOrder(): void
    {
        $depot = $this->createStub(OrderRepository::class);
        $depot->method('referenceExists')->willReturn(false);
        $generateur = new OrderReferenceGenerator($depot, new MockClock('2026-12-11 10:00:00', 'Europe/Brussels'));

        for ($i = 0; $i < 50; ++$i) {
            $this->assertMatchesRegularExpression('/^CMD-20261211-[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{6}$/', $generateur->generate());
        }
    }

    public function testLaDateEstCelleDeBruxellesEtNonCelleDUtc(): void
    {
        $depot = $this->createStub(OrderRepository::class);
        $depot->method('referenceExists')->willReturn(false);
        // 23 h 30 UTC le 31 décembre = 00 h 30 le 1er janvier à Bruxelles.
        $generateur = new OrderReferenceGenerator($depot, new MockClock('2026-12-31 23:30:00', 'UTC'));

        $this->assertStringStartsWith('CMD-20270101-', $generateur->generate());
    }

    public function testNouvelEssaiEnCasDeCollision(): void
    {
        $depot = $this->createMock(OrderRepository::class);
        $depot->expects($this->exactly(3))->method('referenceExists')->willReturnOnConsecutiveCalls(true, true, false);
        $generateur = new OrderReferenceGenerator($depot, new MockClock('2026-12-11 10:00:00'));

        $this->assertMatchesRegularExpression('/^CMD-\d{8}-[A-Z0-9]{6}$/', $generateur->generate());
    }

    public function testEchecApresCinqCollisions(): void
    {
        $depot = $this->createMock(OrderRepository::class);
        $depot->expects($this->exactly(5))->method('referenceExists')->willReturn(true);
        $generateur = new OrderReferenceGenerator($depot, new MockClock('2026-12-11 10:00:00'));

        $this->expectException(\RuntimeException::class);
        $generateur->generate();
    }
}
