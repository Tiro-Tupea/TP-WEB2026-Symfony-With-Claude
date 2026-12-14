<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * Adresses de la page courante dans chaque langue (sélecteur de langue et balises hreflang).
 */
final class LocaleSwitcherExtension
{
    /** Paramètres de query du front conservés lors du changement de langue (tout le reste est écarté). */
    private const KEPT_QUERY_PARAMETERS = ['page', 'categorie', 'q', 'tri'];

    /** Routes à URL signée (suivi invité) : seules à être re-signées. */
    private const SIGNED_ROUTES = ['app_order_track'];

    /**
     * @param list<string> $enabledLocales
     */
    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly UriSigner $uriSigner,
        #[Autowire('%kernel.enabled_locales%')]
        private readonly array $enabledLocales,
    ) {
    }

    /**
     * @return array<string, string> locale => URL
     */
    #[AsTwigFunction('locale_alternates')]
    public function localeAlternates(): array
    {
        $request = $this->requestStack->getCurrentRequest();
        $route = $request?->attributes->get('_route');
        $params = $request?->attributes->get('_route_params');
        $routable = $request instanceof Request
            && $request->isMethod('GET')
            && \is_string($route)
            && \is_array($params)
            && isset($params['_locale'])
            && \in_array($params['_locale'], $this->enabledLocales, true);

        $alternates = [];
        foreach ($this->enabledLocales as $locale) {
            $alternates[$locale] = $routable
                ? $this->urlFor($request, $route, $params, $locale)
                : $this->urlGenerator->generate('app_home', ['_locale' => $locale]);
        }

        return $alternates;
    }

    /**
     * @param array<string, mixed> $params
     */
    private function urlFor(Request $request, string $route, array $params, string $locale): string
    {
        $expiration = $request->query->get('_expiration');
        $isSigned = $request->query->has('_hash') && $this->uriSigner->checkRequest($request);

        $query = array_intersect_key($request->query->all(), array_flip(self::KEPT_QUERY_PARAMETERS));

        $params = [...$query, ...$params, '_locale' => $locale];

        if (!$isSigned) {
            return $this->urlGenerator->generate($route, $params);
        }

        // Re-signature réservée aux routes de suivi et aux liens à échéance : sinon repli sur l'accueil.
        if (!\in_array($route, self::SIGNED_ROUTES, true) || !\is_scalar($expiration) || '' === (string) $expiration) {
            return $this->urlGenerator->generate('app_home', ['_locale' => $locale]);
        }

        $url = $this->urlGenerator->generate($route, $params, UrlGeneratorInterface::ABSOLUTE_URL);

        // Même échéance que la page courante : le changement de langue ne prolonge jamais la validité.
        return $this->uriSigner->sign($url, new \DateTimeImmutable('@'.(int) $expiration));
    }
}
