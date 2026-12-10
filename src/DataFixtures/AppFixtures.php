<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Story\AppStory;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

/**
 * Point d'entrée de `doctrine:fixtures:load` : délègue à la story Foundry `AppStory`.
 *
 * (`#[AsFixture]` ne concerne que `foundry:load-fixtures` ; cette classe garantit que la commande
 * Doctrine standard charge elle aussi les données, une seule fois.)
 */
final class AppFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        AppStory::load();
    }
}
