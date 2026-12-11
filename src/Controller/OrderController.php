<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Security\Voter\OrderVoter;
use App\Service\Checkout\OrderTrackingUrlGenerator;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\IsSignatureValid;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class OrderController extends AbstractController
{
    public function __construct(private readonly OrderTrackingUrlGenerator $trackingUrls)
    {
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

    /** Accès invité ultérieur par URL signée (expire au bout de 30 jours). */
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
