<?php

declare(strict_types=1);

namespace App\Controller;

use App\Form\RegistrationFormType;
use App\Security\EmailAlreadyUsedException;
use App\Security\UserRegistrar;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

final class RegistrationController extends AbstractController
{
    public function __construct(
        private readonly UserRegistrar $registrar,
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
        #[Autowire(service: 'limiter.registration')]
        private readonly RateLimiterFactoryInterface $registrationLimiter,
    ) {
    }

    #[Route('/inscription', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(Request $request): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_account');
        }

        if ($request->isMethod('POST') && !$this->registrationLimiter->create($request->getClientIp())->consume()->isAccepted()) {
            $this->addFlash('error', $this->translator->trans('flash.register_rate_limited'));

            return $this->render('security/register.html.twig', ['form' => $this->createForm(RegistrationFormType::class)], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
        }

        $form = $this->createForm(RegistrationFormType::class)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var \App\Dto\RegistrationData $data */
            $data = $form->getData();
            try {
                $user = $this->registrar->register($data);
            } catch (EmailAlreadyUsedException $e) {
                $form->get('email')->addError(new FormError($this->translator->trans('email.taken', [], 'validators')));

                return $this->render('security/register.html.twig', ['form' => $form], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
            }

            $this->security->login($user, 'form_login', 'main');
            $this->addFlash('success', $this->translator->trans('flash.welcome', ['name' => $user->getFirstName()]));

            return $this->redirectToRoute('app_home');
        }

        return $this->render('security/register.html.twig', ['form' => $form]);
    }
}
