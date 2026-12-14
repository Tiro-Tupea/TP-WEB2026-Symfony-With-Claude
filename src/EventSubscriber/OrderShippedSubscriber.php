<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Mail\OrderEmailSnapshot;
use App\Service\Checkout\OrderTrackingUrlGenerator;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Workflow\Event\CompletedEvent;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Après la transition `ship` : prévient le client que sa commande est expédiée.
 * Ne touche ni au stock ni au statut.
 *
 * L'abonné `completed.ship` ne fait que mémoriser la commande : l'email part seulement quand l'appelant
 * invoque `sendPending()` APRÈS le commit (une panne SMTP ne bloque pas l'expédition, et aucun email
 * n'est envoyé si la transaction échoue : `discardPending()`). Sans appel (fixtures), rien n'est envoyé.
 */
final class OrderShippedSubscriber implements ResetInterface
{
    /** @var list<Order> */
    private array $pending = [];

    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly OrderTrackingUrlGenerator $trackingUrls,
        private readonly LoggerInterface $logger,
        private readonly RequestStack $requestStack,
        private readonly TranslatorInterface $translator,
        #[Autowire('%app.mailer.from%')]
        private readonly string $from,
    ) {
    }

    #[AsEventListener(event: 'workflow.order_process.completed.ship')]
    public function onOrderShipped(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if ($order instanceof Order) {
            $this->pending[] = $order;
        }
    }

    /**
     * À appeler après le commit. Ne lève jamais : un échec d'envoi est journalisé et signalé par un flash d'avertissement.
     */
    public function sendPending(): void
    {
        $orders = $this->pending;
        $this->pending = [];

        foreach ($orders as $order) {
            try {
                $this->send($order);
            } catch (TransportExceptionInterface $e) {
                $this->logger->error('Email d\'expédition non envoyé.', ['reference' => $order->getReference(), 'exception' => $e]);
                $session = $this->requestStack->getCurrentRequest()?->hasSession() ? $this->requestStack->getSession() : null;
                if ($session instanceof FlashBagAwareSessionInterface) {
                    $session->getFlashBag()->add('warning', \sprintf('La commande %s est expédiée, mais l\'email au client n\'a pas pu être envoyé.', $order->getReference()));
                }
            }
        }
    }

    public function discardPending(): void
    {
        $this->pending = [];
    }

    public function reset(): void
    {
        $this->pending = [];
    }

    private function send(Order $order): void
    {
        // Langue du client inconnue (déclenché depuis /admin, sans migration) : message bilingue FR + EN,
        // liens de suivi signés avec la même expiration pour les deux langues.
        $expiresAt = new \DateTimeImmutable('+7 days');
        $guest = $order->isGuest();
        $subject = \sprintf(
            '%s / %s',
            $this->translator->trans('email.shipped.subject', ['reference' => $order->getReference()], 'emails', 'fr'),
            $this->translator->trans('email.shipped.subject', ['reference' => $order->getReference()], 'emails', 'en'),
        );

        $this->mailer->send(
            (new TemplatedEmail())
                ->from(new Address($this->from, 'Souffle & Anche'))
                ->to(new Address($order->getCustomerEmail(), trim($order->getCustomerFirstName().' '.$order->getCustomerLastName())))
                ->subject($subject)
                ->htmlTemplate('emails/order_shipped.html.twig')
                ->textTemplate('emails/order_shipped.txt.twig')
                ->context([
                    'order' => OrderEmailSnapshot::fromOrder($order),
                    'trackingUrlFr' => $guest ? $this->trackingUrls->generate($order, 'fr', $expiresAt) : null,
                    'trackingUrlEn' => $guest ? $this->trackingUrls->generate($order, 'en', $expiresAt) : null,
                ]),
        );
    }
}
