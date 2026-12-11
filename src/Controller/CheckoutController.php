<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\CheckoutData;
use App\Entity\User;
use App\Form\CheckoutFormType;
use App\Payment\PaymentGatewayInterface;
use App\Security\GuestOrderAccess;
use App\Service\CartService;
use App\Service\Checkout\CartChangedException;
use App\Service\Checkout\EmptyCartException;
use App\Service\Checkout\OrderPlacer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class CheckoutController extends AbstractController
{
    public function __construct(
        private readonly CartService $cart,
        private readonly OrderPlacer $placer,
        private readonly GuestOrderAccess $guestAccess,
        private readonly PaymentGatewayInterface $paymentGateway,
        #[Autowire(service: 'limiter.checkout')]
        private readonly RateLimiterFactoryInterface $checkoutLimiter,
        #[Autowire(service: 'limiter.checkout_email')]
        private readonly RateLimiterFactoryInterface $checkoutEmailLimiter,
    ) {
    }

    #[Route('/commander', name: 'app_checkout', methods: ['GET', 'POST'])]
    public function checkout(Request $request): Response
    {
        $summary = $this->cart->getSummary();
        if ($summary->isEmpty()) {
            $this->addFlash('warning', 'Votre panier est vide.');
            $this->flashNotices($summary->notices);

            return $this->redirectToRoute('app_cart');
        }

        // Le résumé a corrigé le panier (stock, produit retiré) : on ne commande pas à l'insu du client.
        if ($request->isMethod('POST') && [] !== $summary->notices) {
            $this->flashNotices($summary->notices);

            return $this->redirectToRoute('app_cart');
        }

        $user = $this->getUser();
        $customer = $user instanceof User ? $user : null;

        $form = $this->createForm(CheckoutFormType::class, $customer ? new CheckoutData(recipientName: trim($customer->getFirstName().' '.$customer->getLastName())) : null, [
            'include_contact' => null === $customer,
        ])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var CheckoutData $data */
            $data = $form->getData();
            $email = null !== $customer ? mb_strtolower(trim($customer->getEmail())) : $data->normalizedEmail();

            // Limiteur par IP puis par email de la commande (clé normalisée en minuscules).
            if (!$this->checkoutLimiter->create($request->getClientIp())->consume()->isAccepted()
                || !$this->checkoutEmailLimiter->create($email)->consume()->isAccepted()) {
                $this->addFlash('error', 'Trop de commandes en peu de temps. Veuillez réessayer plus tard.');

                return $this->render('checkout/index.html.twig', ['form' => $form, 'summary' => $summary], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
            }

            try {
                $order = $this->placer->place($data, $customer);
            } catch (CartChangedException $e) {
                foreach ($e->getMessages() as $message) {
                    $this->addFlash('warning', $message);
                }

                return $this->redirectToRoute('app_cart');
            } catch (EmptyCartException $e) {
                $this->addFlash('warning', $e->getMessage());

                return $this->redirectToRoute('app_cart');
            }

            $this->guestAccess->grant($order);
            $this->addFlash('success', \sprintf('Commande %s enregistrée.', $order->getReference()));

            return $this->redirect($this->paymentGateway->startPayment($order), Response::HTTP_SEE_OTHER);
        }

        return $this->render('checkout/index.html.twig', [
            'form' => $form,
            'summary' => $summary,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /** @param list<string> $notices */
    private function flashNotices(array $notices): void
    {
        foreach ($notices as $notice) {
            $this->addFlash('warning', $notice);
        }
    }
}
