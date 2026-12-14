<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Mail\OrderEmailSnapshot;
use App\Service\Checkout\OrderTrackingUrlGenerator;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Component\Workflow\Event\CompletedEvent;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Après la transition `pay` : décrémente le stock des produits commandés et envoie l'email de confirmation.
 * Exécuté dans la transaction du paiement (voir `PaymentProcessor`), produits déjà verrouillés.
 */
final class OrderPaidSubscriber
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly OrderTrackingUrlGenerator $trackingUrls,
        private readonly LocaleSwitcher $localeSwitcher,
        private readonly TranslatorInterface $translator,
        #[Autowire('%app.mailer.from%')]
        private readonly string $from,
    ) {
    }

    #[AsEventListener(event: 'workflow.order_process.completed.pay')]
    public function onOrderPaid(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        foreach ($order->getItems() as $item) {
            // Produit supprimé depuis la commande : la ligne reste un snapshot, il n'y a plus de stock à décrémenter.
            $item->getProduct()?->decreaseStock($item->getQuantity());
        }

        $this->mailer->send($this->buildEmail($order));
    }

    private function buildEmail(Order $order): TemplatedEmail
    {
        // Langue de l'acheteur = locale courante (requête `/{_locale}/paiement/...`) ; `fr` en CLI (fixtures).
        $locale = $this->localeSwitcher->getLocale();

        return (new TemplatedEmail())
            ->from(new Address($this->from, 'Souffle & Anche'))
            ->to(new Address($order->getCustomerEmail(), trim($order->getCustomerFirstName().' '.$order->getCustomerLastName())))
            ->locale($locale)
            ->subject($this->translator->trans('email.confirmation.subject', ['reference' => $order->getReference()], 'emails', $locale))
            ->htmlTemplate('emails/order_confirmation.html.twig')
            ->textTemplate('emails/order_confirmation.txt.twig')
            ->context([
                'order' => OrderEmailSnapshot::fromOrder($order),
                'trackingUrl' => $order->isGuest() ? $this->trackingUrls->generate($order, $locale) : null,
            ]);
    }
}
