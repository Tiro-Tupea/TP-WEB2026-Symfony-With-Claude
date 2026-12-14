<?php

declare(strict_types=1);

namespace App\Tests\Support;

/**
 * Parcours récursif d'un graphe de valeurs (tableaux, objets) pour en lister les classes.
 */
final class ParcoursObjets
{
    /**
     * @return list<string> classes distinctes rencontrées, entités et collections Doctrine comprises
     */
    public static function classes(mixed $valeur): array
    {
        $trouvees = [];
        $vus = [];
        self::visiter($valeur, $trouvees, $vus);

        return array_keys($trouvees);
    }

    /**
     * Classes des objets d'une chaîne produite par `serialize()` (sans rien désérialiser).
     *
     * @return list<string>
     */
    public static function classesSerialisees(string $serialise): array
    {
        preg_match_all('/(?:^|[;{}])[OE]:\d+:"([^"]+)"/', $serialise, $correspondances);

        return array_values(array_unique($correspondances[1]));
    }

    /**
     * @param list<string> $classes
     *
     * @return list<string> classes interdites dans un message mis en file (entités et collections Doctrine)
     */
    public static function interdites(array $classes): array
    {
        return array_values(array_filter(
            $classes,
            static fn (string $classe): bool => str_starts_with($classe, 'App\\Entity\\')
                || str_starts_with($classe, 'Doctrine\\')
                || str_starts_with($classe, 'Proxies\\'),
        ));
    }

    /**
     * @param array<string, true> $trouvees
     * @param array<int, true> $vus
     */
    private static function visiter(mixed $valeur, array &$trouvees, array &$vus): void
    {
        if (\is_array($valeur)) {
            foreach ($valeur as $element) {
                self::visiter($element, $trouvees, $vus);
            }

            return;
        }
        if (!\is_object($valeur) || isset($vus[spl_object_id($valeur)])) {
            return;
        }
        $vus[spl_object_id($valeur)] = true;
        $trouvees[$valeur::class] = true;

        foreach ((new \ReflectionObject($valeur))->getProperties() as $propriete) {
            if ($propriete->isStatic() || !$propriete->isInitialized($valeur)) {
                continue;
            }
            self::visiter($propriete->getValue($valeur), $trouvees, $vus);
        }
    }
}
