<?php

declare(strict_types=1);

namespace App\Story;

use App\Entity\Brand;
use App\Entity\Category;
use App\Entity\Product;
use App\Enum\VatRate;
use App\Factory\BrandFactory;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Jeu de données de démo : boutique d'instruments à vent (prix TTC en centimes, TVA belge).
 *
 * Comptes : admin@example.com (ROLE_ADMIN) et client@example.com, mot de passe « demo1234 » (ou DEMO_ADMIN_PASSWORD si défini).
 * Les images sont des visuels génériques versionnés dans public/uploads/products/demo/.
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
    /**
     * Photo du design par catégorie (slug => fichier). Les catégories sans photo propre reprennent
     * la photo du design la plus proche (choix utilisateur, 2026-12-14). Toute catégorie doit y figurer.
     */
    private const PHOTOS_CATEGORIE = [
        'flutes-traversieres' => 'demo/flutes-traversieres.webp',
        'clarinettes' => 'demo/clarinettes.webp',
        'saxophones' => 'demo/saxophones.webp',
        'trompettes' => 'demo/trompettes.webp',
        'tubas-euphoniums' => 'demo/tubas-euphoniums.webp',
        'hautbois' => 'demo/clarinettes.webp',
        'bassons' => 'demo/clarinettes.webp',
        'harmonicas-flutes-a-bec' => 'demo/flutes-traversieres.webp',
        'anches' => 'demo/saxophones.webp',
        'trombones' => 'demo/trompettes.webp',
        'becs-embouchures' => 'demo/trompettes.webp',
        'cors' => 'demo/tubas-euphoniums.webp',
        'etuis-accessoires' => 'demo/saxophones.webp',
    ];

    /** Photo spécifique à un produit (nom => fichier). */
    private const PHOTOS_PRODUIT = ['Conn 20J tuba en si bémol' => 'demo/tuba.webp'];

    /** @var array<string, array{0: string, 1: string}> slug => [nom, description] */
    private const CATEGORIES = [
        'flutes-traversieres' => ['Flûtes traversières', 'Flûtes traversières d\'étude, intermédiaires et professionnelles.'],
        'clarinettes' => ['Clarinettes', 'Clarinettes en si bémol et en la, du débutant au concertiste.'],
        'saxophones' => ['Saxophones', 'Saxophones soprano, alto, ténor et baryton.'],
        'hautbois' => ['Hautbois', 'Hautbois pour élèves de conservatoire et musiciens d\'orchestre.'],
        'bassons' => ['Bassons', 'Bassons de formation et instruments professionnels.'],
        'trompettes' => ['Trompettes', 'Trompettes en si bémol et en ut, cornets et bugles.'],
        'trombones' => ['Trombones', 'Trombones ténor et basse, à piston de quarte ou non.'],
        'cors' => ['Cors', 'Cors d\'harmonie simples et doubles.'],
        'tubas-euphoniums' => ['Tubas et euphoniums', 'Tubas, sousaphones et euphoniums pour fanfares et harmonies.'],
        'harmonicas-flutes-a-bec' => ['Harmonicas et flûtes à bec', 'Instruments d\'initiation et de loisir.'],
        'anches' => ['Anches', 'Anches simples et doubles, en boîte.'],
        'becs-embouchures' => ['Becs et embouchures', 'Becs de clarinette et de saxophone, embouchures de cuivres.'],
        'etuis-accessoires' => ['Étuis et accessoires', 'Étuis, pupitres, graisses, écouvillons et entretien.'],
    ];

    /** @var list<string> */
    private const MARQUES = [
        'Yamaha', 'Buffet Crampon', 'Selmer', 'Vandoren', 'Bach', 'Jupiter', 'Pearl Flute', 'Conn',
        'Hohner', 'Denis Wick', 'Rico', 'Gewa', 'Moeck', 'Howarth', 'Fox',
    ];

    /**
     * [catégorie, marque, nom, prix TTC en centimes, stock, description]
     *
     * @var list<array{0: string, 1: string, 2: string, 3: int, 4: int, 5: string}>
     */
    private const PRODUITS = [
        ['flutes-traversieres', 'Yamaha', 'Yamaha YFL-222 flûte traversière d\'étude', 89900, 12, 'Flûte en ut, tête argentée, mécanique en ligne, idéale pour débuter.'],
        ['flutes-traversieres', 'Pearl Flute', 'Pearl PF-505 flûte traversière', 119000, 6, 'Flûte d\'étude à tête en argent massif, tampons de qualité.'],
        ['flutes-traversieres', 'Yamaha', 'Yamaha YFL-472 flûte traversière intermédiaire', 189000, 4, 'Corps et tête en argent massif, mécanique à trous bouchés.'],
        ['flutes-traversieres', 'Jupiter', 'Jupiter JFL-700 flûte traversière', 54900, 9, 'Flûte d\'initiation robuste et facile à entretenir.'],
        ['clarinettes', 'Buffet Crampon', 'Buffet Crampon E11 clarinette si bémol', 119900, 8, 'Clarinette en grenadille, 17 clés et 6 anneaux, instrument d\'étude de référence.'],
        ['clarinettes', 'Yamaha', 'Yamaha YCL-255 clarinette si bémol', 79900, 14, 'Clarinette en ABS résistant, parfaite pour l\'école de musique.'],
        ['clarinettes', 'Buffet Crampon', 'Buffet Crampon R13 clarinette si bémol professionnelle', 320000, 3, 'Le modèle professionnel le plus joué en orchestre, en grenadille sélectionnée.'],
        ['clarinettes', 'Jupiter', 'Jupiter JCL-700 clarinette si bémol', 62900, 10, 'Clarinette d\'initiation, justesse soignée.'],
        ['saxophones', 'Yamaha', 'Yamaha YAS-280 saxophone alto', 139000, 7, 'Saxophone alto d\'étude, mécanique ergonomique, vernis doré.'],
        ['saxophones', 'Selmer', 'Selmer Série III saxophone alto', 459000, 2, 'Saxophone alto professionnel, sonorité riche et projection.'],
        ['saxophones', 'Yamaha', 'Yamaha YTS-480 saxophone ténor', 289000, 3, 'Saxophone ténor intermédiaire avec clé de fa dièse aigu.'],
        ['saxophones', 'Jupiter', 'Jupiter JAS-500 saxophone alto', 74900, 11, 'Saxophone alto d\'initiation à prix doux.'],
        ['hautbois', 'Buffet Crampon', 'Buffet Crampon BC4052 hautbois', 289000, 2, 'Hautbois en grenadille, système conservatoire.'],
        ['hautbois', 'Howarth', 'Howarth S5 hautbois d\'étude', 179000, 3, 'Hautbois d\'étude à clés argentées, bonne facilité d\'émission.'],
        ['bassons', 'Fox', 'Fox Renard 220 basson', 349000, 1, 'Basson de formation, érable flammé, clés nickelées.'],
        ['trompettes', 'Bach', 'Bach TR300H2 trompette si bémol', 119900, 9, 'Trompette d\'étude à perce moyenne, vernie.'],
        ['trompettes', 'Yamaha', 'Yamaha YTR-4335GII trompette si bémol', 149000, 5, 'Trompette intermédiaire à pavillon en laiton doré.'],
        ['trompettes', 'Bach', 'Bach Stradivarius 180S37 trompette professionnelle', 339000, 2, 'Trompette professionnelle argentée, la référence des orchestres.'],
        ['trompettes', 'Jupiter', 'Jupiter JTR700 trompette si bémol', 49900, 13, 'Trompette d\'initiation à prix accessible.'],
        ['trombones', 'Conn', 'Conn 88H trombone ténor à piston', 259000, 3, 'Trombone ténor à piston de quarte, sonorité chaude.'],
        ['trombones', 'Yamaha', 'Yamaha YSL-354 trombone ténor', 109000, 6, 'Trombone ténor d\'étude, coulisse très fluide.'],
        ['cors', 'Yamaha', 'Yamaha YHR-567 cor double', 349000, 2, 'Cor double en fa/si bémol, pavillon fixe.'],
        ['cors', 'Jupiter', 'Jupiter JHR1100 cor simple en fa', 129000, 4, 'Cor simple en fa pour débutants.'],
        ['tubas-euphoniums', 'Yamaha', 'Yamaha YEP-321 euphonium', 279000, 3, 'Euphonium à quatre pistons, vernis clair.'],
        ['tubas-euphoniums', 'Conn', 'Conn 20J tuba en si bémol', 459000, 1, 'Tuba contrebasse à quatre pistons, pour harmonie et fanfare.'],
        ['harmonicas-flutes-a-bec', 'Hohner', 'Hohner Marine Band 1896 harmonica diatonique en do', 4900, 40, 'Harmonica diatonique à dix trous, le classique du blues.'],
        ['harmonicas-flutes-a-bec', 'Yamaha', 'Yamaha YRS-24B flûte à bec soprano', 1090, 60, 'Flûte à bec soprano en plastique, doigté baroque.'],
        ['harmonicas-flutes-a-bec', 'Moeck', 'Moeck Flauto Rondo flûte à bec alto', 8900, 15, 'Flûte à bec alto en érable, doigté baroque.'],
        ['anches', 'Vandoren', 'Vandoren Traditionnelles clarinette si bémol, boîte de 10 (force 3)', 3790, 50, 'Anches de clarinette, coupe classique, son rond.'],
        ['anches', 'Vandoren', 'Vandoren V12 saxophone alto, boîte de 10 (force 3)', 4590, 35, 'Anches de saxophone alto à pointe fine, son brillant.'],
        ['anches', 'Rico', 'Rico Royal saxophone ténor, boîte de 10 (force 2,5)', 4290, 30, 'Anches de saxophone ténor régulières et abordables.'],
        ['becs-embouchures', 'Vandoren', 'Vandoren B45 bec de clarinette si bémol', 13500, 12, 'Bec de clarinette à table moyenne, référence des clarinettistes.'],
        ['becs-embouchures', 'Selmer', 'Selmer S80 C* bec de saxophone alto', 15900, 8, 'Bec en ébonite, son classique et centré.'],
        ['becs-embouchures', 'Denis Wick', 'Denis Wick 5BS embouchure de trombone', 8900, 10, 'Embouchure de trombone ténor, grande queue.'],
        ['becs-embouchures', 'Bach', 'Bach 7C embouchure de trompette', 6900, 20, 'Embouchure de trompette polyvalente, plaquée argent.'],
        ['etuis-accessoires', 'Gewa', 'Gewa étui pour clarinette si bémol', 7900, 18, 'Étui rigide léger avec housse et bandoulière.'],
        ['etuis-accessoires', 'Yamaha', 'Yamaha graisse pour liège, tube de 10 g', 590, 80, 'Graisse pour liège de tenons, tube pratique.'],
        ['etuis-accessoires', 'Gewa', 'Gewa pupitre pliant en métal', 3490, 25, 'Pupitre pliant noir, hauteur réglable, livré avec housse.'],
        ['etuis-accessoires', 'Yamaha', 'Yamaha kit d\'entretien pour trompette', 2490, 0, 'Huile à pistons, chiffon, brosse et graisse de coulisse (rupture de stock).'],
    ];

    public function build(): void
    {
        // Comptes de démo (mot de passe : voir UserFactory::MOT_DE_PASSE_DEMO).
        UserFactory::new()->admin()->create([
            'email' => 'admin@example.com',
            'firstName' => 'Alice',
            'lastName' => 'Administratrice',
        ]);
        $client = UserFactory::createOne([
            'email' => 'client@example.com',
            'firstName' => 'Camille',
            'lastName' => 'Client',
        ]);
        $autresClients = UserFactory::createMany(5);

        /** @var array<string, Category> $categories */
        $categories = [];
        foreach (self::CATEGORIES as $slug => [$nom, $description]) {
            $categories[$slug] = CategoryFactory::createOne(['name' => $nom, 'slug' => $slug, 'description' => $description]);
        }

        /** @var array<string, Brand> $marques */
        $marques = [];
        foreach (self::MARQUES as $nom) {
            $marques[$nom] = BrandFactory::createOne(['name' => $nom]);
        }

        /** @var list<Product> $produits */
        $produits = [];
        foreach (self::PRODUITS as [$slugCategorie, $marque, $nom, $prix, $stock, $description]) {
            $produits[] = ProductFactory::createOne([
                'category' => $categories[$slugCategorie],
                'brand' => $marques[$marque],
                'name' => $nom,
                'description' => $description,
                'priceInCents' => $prix,
                'vatRate' => VatRate::Standard,
                'stock' => $stock,
                'imageFilename' => self::PHOTOS_PRODUIT[$nom] ?? self::PHOTOS_CATEGORIE[$slugCategorie],
            ]);
        }

        // Un produit désactivé (invisible au catalogue).
        ProductFactory::createOne([
            'category' => $categories['saxophones'],
            'brand' => $marques['Selmer'],
            'name' => 'Selmer Reference 54 saxophone alto (série retirée)',
            'description' => 'Modèle retiré du catalogue, conservé pour les commandes passées.',
            'priceInCents' => 549000,
            'stock' => 0,
            'isActive' => false,
            'imageFilename' => 'demo/saxophones.webp',
        ]);

        // Commandes de démo : soumises par le workflow `order_process` (payer déclenche l'abonné : stock décrémenté, email de confirmation ; pas de commande remboursée, politique de stock à décider).
        OrderFactory::new()->pour($client)->avecLignes([[$produits[26], 2], [$produits[34], 1]])->soumise()->create();
        OrderFactory::new()->pour($client)->avecLignes([[$produits[4], 1], [$produits[27], 2]])->soumise()->create();
        OrderFactory::new()->avecLignes([[$produits[9], 1]])->soumise()->create(); // invité, port offert
        OrderFactory::new()->pour($client)->avecLignes([[$produits[25], 1], [$produits[28], 3]])->payee()->create();
        OrderFactory::new()->avecLignes([[$produits[5], 1]])->payee()->create(); // invité, payée
        OrderFactory::new()->pour($client)->avecLignes([[$produits[31], 1], [$produits[33], 2]])->expediee()->create();
        OrderFactory::new()->avecLignes([[$produits[16], 1]])->annulee()->create(); // invité, annulée
        foreach ($autresClients as $autre) {
            $choisis = array_map(
                static fn (Product $produit): array => [$produit, random_int(1, 2)],
                ProductFactory::randomSet(random_int(1, 3), ['isActive' => true]),
            );
            OrderFactory::new()->pour($autre)->avecLignes($choisis)->soumise()->create();
        }
    }
}
