<?php

declare(strict_types=1);

namespace App\Tests\Integration\Twig;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\LocaleSwitcher;
use Twig\Environment;

final class PriceExtensionLocaleTest extends KernelTestCase
{
    public function testLeFiltrePriceSuitLeLocaleSwitcherDuConteneur(): void
    {
        $conteneur = static::getContainer();
        $switcher = $conteneur->get(LocaleSwitcher::class);
        $twig = $conteneur->get(Environment::class);
        $gabarit = $twig->createTemplate('{{ 123456|price }}');

        $anglais = $switcher->runWithLocale('en', static fn (): string => $gabarit->render());
        $this->assertSame('€1,234.56', $anglais, 'En locale « en », le rendu Twig doit être au format anglais.');

        $francais = $switcher->runWithLocale('fr', static fn (): string => $gabarit->render());
        $this->assertSame("1\u{202F}234,56\u{00A0}€", $francais, 'En locale « fr », le rendu Twig doit rester au format français.');
    }
}
