<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Racine « / » : redirige vers la page d'accueil de la langue préférée du navigateur (repli : fr).
 * Route déclarée dans config/routes.yaml (hors import préfixé). Aucune session, aucune mémorisation.
 */
#[AsController]
final class LocaleRedirectController
{
    /**
     * @param list<string> $enabledLocales
     */
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        #[Autowire('%kernel.enabled_locales%')]
        private readonly array $enabledLocales,
        #[Autowire('%kernel.default_locale%')]
        private readonly string $defaultLocale,
    ) {
    }

    public function __invoke(Request $request): RedirectResponse
    {
        $locale = $request->getPreferredLanguage($this->enabledLocales) ?? $this->defaultLocale;

        $response = new RedirectResponse($this->urlGenerator->generate('app_home', ['_locale' => $locale]), 302);
        $response->headers->set('Vary', 'Accept-Language');

        return $response;
    }
}
