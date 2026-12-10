<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\BrowserKit\Cookie;

/**
 * Isole la fabrication d'un jeton CSRF valide pour les tests fonctionnels.
 *
 * Mécanisme actuel : CSRF « stateless » (double soumission : champ de formulaire + cookie
 * `csrf-token_<jeton>`). Si le projet passe en CSRF avec état, seul cet assistant est à adapter
 * (récupérer le jeton via le service `security.csrf.token_manager` ou la page rendue).
 */
trait CsrfAssistant
{
    /**
     * Retourne un jeton valide et prépare le client (cookie) pour que la soumission l'accepte.
     */
    private function jetonCsrfValide(KernelBrowser $client, string $identifiant = 'submit'): string
    {
        $jeton = 'jeton'.bin2hex(random_bytes(16));
        $client->getCookieJar()->set(new Cookie('csrf-token_'.$jeton, 'csrf-token'));

        return $jeton;
    }

    /** Jeton bien formé mais sans cookie associé : doit être refusé. */
    private function jetonCsrfInvalide(): string
    {
        return 'invalide'.bin2hex(random_bytes(16));
    }
}
