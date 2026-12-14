<?php

declare(strict_types=1);

namespace App\Tests\Unit\Translation;

use App\Payment\PaymentException;
use App\Service\CartException;
use App\Service\Checkout\CartChangedException;
use App\Service\Checkout\EmptyCartException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Translation\Translator;

final class ExceptionsTraduisiblesTest extends TestCase
{
    private function traducteur(): Translator
    {
        $traducteur = new Translator('fr');
        $traducteur->addLoader('yaml', new YamlFileLoader());
        foreach (['fr', 'en'] as $locale) {
            $traducteur->addResource('yaml', __DIR__.'/../../../translations/messages+intl-icu.'.$locale.'.yaml', $locale, 'messages+intl-icu');
        }

        return $traducteur;
    }

    public function testCartExceptionTraduitEnFrancaisEtEnAnglaisAvecSesParametres(): void
    {
        $e = new CartException('Votre panier est plein (30 articles différents au maximum).', 'error.cart.full', ['max' => 30]);

        $this->assertSame('Votre panier est plein (30 articles différents au maximum).', $e->trans($this->traducteur(), 'fr'));
        $this->assertSame('Your cart is full (maximum 30 different items).', $e->trans($this->traducteur(), 'en'));
    }

    public function testGetMessageResteFrancaisPourLesJournauxQuelleQueSoitLaLocale(): void
    {
        $e = new CartException('Produit inconnu.', 'error.cart.unknown_product');
        $e->trans($this->traducteur(), 'en');

        $this->assertSame('Produit inconnu.', $e->getMessage(), 'getMessage() doit rester en français (journaux).');
        $this->assertSame('Unknown product.', $e->trans($this->traducteur(), 'en'));
    }

    public function testGetTranslatableMessageExposeCleDomaineEtParametres(): void
    {
        $message = (new CartException('x', 'error.cart.unavailable', ['name' => 'Flûte']))->getTranslatableMessage();

        $this->assertSame('error.cart.unavailable', $message->getMessage());
        $this->assertSame('messages', $message->getDomain());
        $this->assertSame(['name' => 'Flûte'], $message->getParameters());
    }

    public function testPaymentExceptionTraduitLeStatutEnAnglais(): void
    {
        $e = new PaymentException('La commande CMD-1 n\'est pas en attente de paiement (statut : Payée).', 'error.payment.not_pending', ['reference' => 'CMD-1', 'status' => \App\Enum\OrderStatus::Paid]);

        $this->assertSame('Order CMD-1 is not awaiting payment (status: Paid).', $e->trans($this->traducteur(), 'en'));
        $this->assertSame('La commande CMD-1 n\'est pas en attente de paiement (statut : Payée).', $e->trans($this->traducteur(), 'fr'));
        $this->assertStringContainsString('statut : Payée', $e->getMessage());
    }

    public function testPaymentExceptionStockInsuffisantEnAnglais(): void
    {
        $e = new PaymentException('Stock insuffisant pour « Hautbois » : le paiement n\'a pas été effectué.', 'error.payment.insufficient_stock', ['name' => 'Hautbois']);

        $this->assertSame('Insufficient stock for "Hautbois": the payment was not processed.', $e->trans($this->traducteur(), 'en'));
        $this->assertStringStartsWith('Stock insuffisant', $e->getMessage());
    }

    public function testEmptyCartExceptionEstTraduisible(): void
    {
        $e = new EmptyCartException();

        $this->assertSame('Votre panier est vide.', $e->trans($this->traducteur(), 'fr'));
        $this->assertSame('Your cart is empty.', $e->trans($this->traducteur(), 'en'));
        $this->assertSame('Votre panier est vide.', $e->getMessage());
    }

    public function testCartChangedExceptionConserveLesMessagesFrancaisEtTraduitLesAutres(): void
    {
        $e = new CartChangedException(
            ['Un produit de votre panier n\'est plus disponible.', 'Stock insuffisant pour « Cor » (2 disponible(s)).'],
            [
                new TranslatableMessage('error.checkout.product_gone', [], 'messages'),
                new TranslatableMessage('error.checkout.insufficient_stock', ['name' => 'Cor', 'stock' => 2], 'messages'),
            ],
        );

        $this->assertCount(2, $e->getMessages());
        $this->assertStringStartsWith('Un produit de votre panier', $e->getMessages()[0]);
        $this->assertStringStartsWith('Un produit de votre panier', $e->getMessage(), 'getMessage() concatène les messages français.');
        $this->assertCount(2, $e->getTranslatableMessages());
        $this->assertSame(
            'A product in your cart is no longer available. Insufficient stock for "Cor" (2 available).',
            $e->trans($this->traducteur(), 'en'),
        );
    }

    public function testToutesLesCleDesExceptionsExistentEnAnglais(): void
    {
        $traducteur = $this->traducteur();
        foreach (['error.cart.quantity_min', 'error.cart.full', 'error.cart.unknown_product', 'error.cart.not_in_cart', 'error.cart.no_longer_available', 'error.cart.unavailable', 'error.checkout.product_gone', 'error.checkout.insufficient_stock', 'error.payment.insufficient_stock', 'error.payment.not_pending', 'cart.empty'] as $cle) {
            $this->assertNotSame($cle, $traducteur->trans($cle, [], 'messages', 'en'), 'Clé non traduite en en : '.$cle);
            $this->assertNotSame($cle, $traducteur->trans($cle, [], 'messages', 'fr'), 'Clé non traduite en fr : '.$cle);
        }
    }
}
