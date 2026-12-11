<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\ORM\EntityManagerInterface;

/**
 * Relit une entité en base et échoue clairement si elle est absente (évite les `find()` nullables dans les tests).
 * À utiliser dans un `KernelTestCase` / `WebTestCase`.
 */
trait TrouveEntites
{
    /**
     * @template T of object
     *
     * @param class-string<T> $classe
     *
     * @return T
     */
    private function trouver(string $classe, mixed $id): object
    {
        $entite = static::getContainer()->get(EntityManagerInterface::class)->find($classe, $id);
        self::assertNotNull($entite, \sprintf('%s introuvable en base.', $classe));

        return $entite;
    }
}
