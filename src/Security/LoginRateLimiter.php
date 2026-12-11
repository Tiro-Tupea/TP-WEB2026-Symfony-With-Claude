<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RateLimiter\AbstractRequestRateLimiter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

/**
 * Limiteur de connexion à trois niveaux (branché par `login_throttling.limiter`) :
 * - par IP (réseau /64 en IPv6) : freine un client qui essaie beaucoup de comptes ;
 * - par identifiant + IP : freine un client qui insiste sur un même compte ;
 * - par identifiant seul, quelle que soit l'IP : freine la force brute distribuée sur un compte.
 *
 * Compromis : le plafond par compte permet à un tiers de bloquer volontairement la connexion d'un
 * client (déni de service ciblé) en épuisant son quota horaire ; il est donc large (20/heure) et
 * le blocage expire seul.
 */
final class LoginRateLimiter extends AbstractRequestRateLimiter
{
    public function __construct(
        #[Autowire(service: 'limiter.login_ip')]
        private readonly RateLimiterFactory $ipFactory,
        #[Autowire(service: 'limiter.login_account_ip')]
        private readonly RateLimiterFactory $accountIpFactory,
        #[Autowire(service: 'limiter.login_account')]
        private readonly RateLimiterFactory $accountFactory,
        #[Autowire('%kernel.secret%')]
        #[\SensitiveParameter]
        private readonly string $secret,
    ) {
    }

    /**
     * Connexion réussie : on remet à zéro les compteurs du compte (seul et avec l'IP) et on rend
     * le jeton pris sur le limiteur d'IP, qui borne le nombre de comptes essayés par un même client.
     */
    #[\Override]
    public function reset(Request $request): void
    {
        $this->accountIpLimiter($request)->reset();
        $this->accountLimiter($request)->reset();
        $this->ipLimiter($request)->consume(-1);
    }

    protected function getLimiters(Request $request): array
    {
        return [
            $this->ipLimiter($request),
            $this->accountIpLimiter($request),
            $this->accountLimiter($request),
        ];
    }

    private function ipLimiter(Request $request): LimiterInterface
    {
        return $this->ipFactory->create($this->hash($this->clientNetwork($request)));
    }

    private function accountIpLimiter(Request $request): LimiterInterface
    {
        return $this->accountIpFactory->create($this->hash($this->username($request).'-'.$this->clientNetwork($request)));
    }

    private function accountLimiter(Request $request): LimiterInterface
    {
        return $this->accountFactory->create($this->hash($this->username($request)));
    }

    /** Identifiant normalisé comme le fait DefaultLoginRateLimiter : casse, accents et caractères invisibles ignorés. */
    private function username(Request $request): string
    {
        $username = $request->attributes->get(SecurityRequestAttributes::LAST_USERNAME, '');
        $username = \is_string($username) ? $username : '';

        if (1 === preg_match('//u', $username)) {
            if (class_exists(\Normalizer::class)) {
                $username = \Normalizer::normalize($username, \Normalizer::FORM_KD) ?: $username;
            }
            $username = mb_convert_case($username, \MB_CASE_FOLD, 'UTF-8');

            return trim((string) preg_replace('/[\p{Mn}\p{Me}\p{Cf}\p{Cc}]++/u', '', $username));
        }

        return strtolower(trim($username));
    }

    private function clientNetwork(Request $request): string
    {
        $ip = $request->getClientIp() ?? '';

        if (!filter_var($ip, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6)) {
            return $ip;
        }

        $packed = inet_pton($ip);
        if (false === $packed || str_starts_with($packed, "\0\0\0\0\0\0\0\0\0\0\xFF\xFF")) {
            return $ip;
        }

        return inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8)).'/64';
    }

    private function hash(string $data): string
    {
        return strtr(substr(base64_encode(hash_hmac('sha256', $data, $this->secret, true)), 0, 8), '/+', '._');
    }
}
