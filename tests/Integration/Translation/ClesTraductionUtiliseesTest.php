<?php

declare(strict_types=1);

namespace App\Tests\Integration\Translation;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Translation\TranslatorBagInterface;

/**
 * Garde du lot 4 (ADR 0006) : toute clé de traduction citée dans `src/` existe en français ET en anglais.
 * Les clés sont découvertes par balayage du code (aucune liste en dur à maintenir).
 */
final class ClesTraductionUtiliseesTest extends KernelTestCase
{
    /** Clé sémantique du domaine « messages » : préfixes du lot 4 + `cart.empty`. */
    private const MOTIF_CLE_MESSAGES = "/'((?:flash|error|notice|feedback|form)\\.[a-z_]+(?:\\.[a-z_]+)*|cart\\.empty)'/";

    /** Clé du domaine « validators » passée à `message:` / `minMessage:` ou déclarée dans une constante `*_MESSAGE`. */
    private const MOTIFS_CLE_VALIDATORS = [
        "/[mM]essage:\\s*'([a-z_]+\\.[a-z_]+)'/",
        "/const\\s+\\w*MESSAGE\\w*\\s*=\\s*'([a-z_]+\\.[a-z_]+)'/",
    ];

    /**
     * @return list<string>
     */
    private function cles(string $motif): array
    {
        $cles = [];
        foreach ((new Finder())->files()->in(__DIR__.'/../../../src')->name('*.php') as $fichier) {
            if (preg_match_all($motif, $fichier->getContents(), $correspondances)) {
                foreach ($correspondances[1] as $cle) {
                    $cles[$cle] = $cle;
                }
            }
        }
        ksort($cles);

        return array_values($cles);
    }

    private function catalogueDe(string $locale): \Symfony\Component\Translation\MessageCatalogueInterface
    {
        /** @var TranslatorBagInterface $traducteur */
        $traducteur = static::getContainer()->get('translator');

        return $traducteur->getCatalogue($locale);
    }

    public function testLeBalayageTrouveDesClesSinonLaGardeNeVerifieRien(): void
    {
        $this->assertGreaterThan(20, \count($this->cles(self::MOTIF_CLE_MESSAGES)), 'Le balayage des clés « messages » ne trouve presque rien : motif obsolète ?');
        $validators = [];
        foreach (self::MOTIFS_CLE_VALIDATORS as $motif) {
            $validators = [...$validators, ...$this->cles($motif)];
        }
        $this->assertGreaterThan(15, \count($validators), 'Le balayage des clés « validators » ne trouve presque rien : motif obsolète ?');
    }

    public function testToutesLesClesDuDomaineMessagesExistentEnFrancaisEtEnAnglais(): void
    {
        self::bootKernel();
        $manquantes = [];
        foreach (['fr', 'en'] as $locale) {
            $catalogue = $this->catalogueDe($locale);
            foreach ($this->cles(self::MOTIF_CLE_MESSAGES) as $cle) {
                if (!$catalogue->defines($cle, 'messages')) {
                    $manquantes[] = $locale.' : '.$cle;
                }
            }
        }

        $this->assertSame([], $manquantes, 'Clés du domaine « messages » utilisées dans src/ mais absentes d\'un catalogue.');
    }

    public function testToutesLesClesDuDomaineValidatorsExistentEnFrancaisEtEnAnglais(): void
    {
        self::bootKernel();
        $manquantes = [];
        foreach (['fr', 'en'] as $locale) {
            $catalogue = $this->catalogueDe($locale);
            foreach (self::MOTIFS_CLE_VALIDATORS as $motif) {
                foreach ($this->cles($motif) as $cle) {
                    if (!$catalogue->defines($cle, 'validators')) {
                        $manquantes[] = $locale.' : '.$cle;
                    }
                }
            }
        }

        $this->assertSame([], $manquantes, 'Clés du domaine « validators » utilisées dans src/ mais absentes d\'un catalogue.');
    }

    public function testLesCleDesExceptionsEtDesNoticesCitentLesBonsGroupes(): void
    {
        $cles = $this->cles(self::MOTIF_CLE_MESSAGES);
        foreach (['error.cart.full', 'error.checkout.product_gone', 'error.payment.not_pending', 'cart.empty', 'notice.cart.reduced', 'feedback.cart.added', 'flash.welcome'] as $attendue) {
            $this->assertContains($attendue, $cles, 'Clé témoin non découverte par le balayage : '.$attendue);
        }
    }
}
