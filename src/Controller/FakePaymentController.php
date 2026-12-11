<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Payment\PaymentException;
use App\Payment\PaymentProcessor;
use App\Payment\PaymentResult;
use App\Security\Voter\OrderVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Fausse passerelle bancaire (mode simulation) : trois boutons pour choisir l'issue du paiement.
 */
#[IsGranted(OrderVoter::VIEW, 'order', statusCode: Response::HTTP_NOT_FOUND)]
final class FakePaymentController extends AbstractController
{
    public const CSRF_TOKEN_ID = 'payment';

    public function __construct(
        private readonly PaymentProcessor $processor,
        #[Autowire('%app.fake_payment_enabled%')]
        private readonly bool $enabled,
    ) {
    }

    #[Route('/paiement/{id}', name: 'app_payment_fake', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function show(#[MapEntity] Order $order): Response
    {
        $this->assertEnabled();

        if (!$this->isGranted(OrderVoter::PAY, $order)) {
            return $this->notPayable($order);
        }

        $response = new Response();
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $this->render('payment/fake.html.twig', ['order' => $order], $response);
    }

    #[Route('/paiement/{id}/{resultat}', name: 'app_payment_fake_result', requirements: ['id' => Requirement::UUID, 'resultat' => 'succes|echec|abandon'], methods: ['POST'])]
    public function result(#[MapEntity] Order $order, string $resultat, Request $request): Response
    {
        $this->assertEnabled();

        // L'accès en lecture (404 sinon) ne suffit pas : payer exige ORDER_PAY.
        if (!$this->isGranted(OrderVoter::PAY, $order)) {
            return $this->notPayable($order);
        }

        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, (string) $request->request->get('_csrf_token'))) {
            $this->addFlash('error', 'Jeton de sécurité invalide, veuillez réessayer.');

            return $this->redirectToRoute('app_payment_fake', ['id' => $order->getId()->toRfc4122()], Response::HTTP_SEE_OTHER);
        }

        $issue = match ($resultat) {
            'succes' => PaymentResult::Success,
            'echec' => PaymentResult::Failure,
            default => PaymentResult::Abandoned,
        };

        try {
            $this->processor->process($order, $issue);
        } catch (PaymentException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('app_order_show', ['id' => $order->getId()->toRfc4122()], Response::HTTP_SEE_OTHER);
        }

        switch ($issue) {
            case PaymentResult::Success:
                $this->addFlash('success', \sprintf('Paiement accepté : la commande %s est payée. Un email de confirmation vous a été envoyé.', $order->getReference()));
                break;
            case PaymentResult::Failure:
                $this->addFlash('error', 'Paiement refusé : fonds insuffisants. Vous pouvez réessayer.');
                break;
            case PaymentResult::Abandoned:
                $this->addFlash('warning', \sprintf('Paiement abandonné : la commande %s a été annulée.', $order->getReference()));
                break;
        }

        return $this->redirectToRoute('app_order_show', ['id' => $order->getId()->toRfc4122()], Response::HTTP_SEE_OTHER);
    }

    /** Passerelle factice désactivée par configuration (APP_FAKE_PAYMENT_ENABLED=false) : la page n'existe pas. */
    private function assertEnabled(): void
    {
        if (!$this->enabled) {
            throw $this->createNotFoundException();
        }
    }

    private function notPayable(Order $order): Response
    {
        $this->addFlash('warning', OrderStatus::PendingPayment === $order->getStatus()
            ? \sprintf('Vous ne pouvez pas payer la commande %s.', $order->getReference())
            : \sprintf('La commande %s n\'est pas en attente de paiement (statut : %s).', $order->getReference(), $order->getStatus()->label()));

        return $this->redirectToRoute('app_order_show', ['id' => $order->getId()->toRfc4122()], Response::HTTP_SEE_OTHER);
    }
}
