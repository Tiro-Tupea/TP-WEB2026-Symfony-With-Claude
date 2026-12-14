<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Payment\PaymentGatewayInterface;
use App\Security\Voter\OrderVoter;
use App\Service\Checkout\OrderTrackingUrlGenerator;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\IsSignatureValid;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

final class OrderController extends AbstractController
{
    public function __construct(
        private readonly OrderTrackingUrlGenerator $trackingUrls,
        private readonly PaymentGatewayInterface $paymentGateway,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/commande/{id}', name: 'app_order_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, 'order', statusCode: Response::HTTP_NOT_FOUND)]
    public function show(#[MapEntity] Order $order): Response
    {
        return $this->render('order/show.html.twig', [
            'order' => $order,
            'trackingUrl' => $order->isGuest() ? $this->trackingUrls->generate($order) : null,
        ], $this->privateResponse());
    }

    /** Démarre (ou reprend) le paiement : redirige vers la passerelle configurée. */
    #[Route('/commande/{id}/payer', name: 'app_order_pay', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, 'order', statusCode: Response::HTTP_NOT_FOUND)]
    public function pay(#[MapEntity] Order $order): RedirectResponse
    {
        if (!$this->isGranted(OrderVoter::PAY, $order)) {
            $this->addFlash('warning', OrderStatus::PendingPayment === $order->getStatus()
                ? $this->translator->trans('flash.cannot_pay')
                : $this->translator->trans('flash.not_pending'));

            return $this->redirectToRoute('app_order_show', ['id' => $order->getId()->toRfc4122()]);
        }

        return $this->redirect($this->paymentGateway->startPayment($order));
    }

    /** Accès invité ultérieur par URL signée (expire au bout de 7 jours). */
    #[Route('/commande/{id}/suivi', name: 'app_order_track', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsSignatureValid]
    public function track(#[MapEntity] Order $order): Response
    {
        return $this->render('order/show.html.twig', ['order' => $order, 'trackingUrl' => null], $this->privateResponse());
    }

    private function privateResponse(): Response
    {
        $response = new Response();
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
