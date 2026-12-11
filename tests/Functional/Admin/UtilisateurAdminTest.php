<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Order;
use App\Entity\User;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Tests\Support\TrouveEntites;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Back-office utilisateurs : aucun hash exposé, pas de création, rôles protégés pour son propre compte.
 */
final class UtilisateurAdminTest extends WebTestCase
{
    use Factories;

    use ResetDatabase;
    use TrouveEntites;

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function relire(User $utilisateur): User
    {
        $this->em()->clear();

        return $this->trouver(User::class, $utilisateur->getId());
    }

    private function relireOuNull(User $utilisateur): ?User
    {
        $this->em()->clear();

        return $this->em()->find(User::class, $utilisateur->getId());
    }

    private function connecter(KernelBrowser $client): User
    {
        $admin = UserFactory::new()->admin()->create(['email' => 'admin@example.com']);
        $client->loginUser($admin);

        return $admin;
    }

    private function supprimer(KernelBrowser $client, User $cible): void
    {
        $id = $cible->getId()->toRfc4122();
        $crawler = $client->request('GET', '/admin/user/'.$id);
        $client->request('POST', '/admin/user/'.$id.'/delete', ['token' => $crawler->filter('input[name="token"]')->attr('value')]);
    }

    public function testNiLaListeNiLeDetailNeContiennentDeHashDeMotDePasse(): void
    {
        $client = static::createClient();
        $admin = $this->connecter($client);
        $hash = $admin->getPassword();
        $this->assertNotSame('', $hash);

        foreach (['/admin/user', '/admin/user/'.$admin->getId()->toRfc4122()] as $url) {
            $client->request('GET', $url);
            $this->assertResponseIsSuccessful();
            $contenu = (string) $client->getResponse()->getContent();
            $this->assertStringNotContainsString('$2y$', $contenu, 'Aucun hash bcrypt sur '.$url);
            $this->assertStringNotContainsString('$argon', $contenu, 'Aucun hash argon sur '.$url);
            $this->assertStringNotContainsString($hash, $contenu, 'Le hash du compte ne doit pas apparaître sur '.$url);
        }
    }

    public function testLeFormulaireDEditionNeContientAucunChampMotDePasse(): void
    {
        $client = static::createClient();
        $this->connecter($client);
        $client2 = UserFactory::createOne();

        $crawler = $client->request('GET', '/admin/user/'.$client2->getId()->toRfc4122().'/edit');

        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $crawler->filter('input[name*="assword"]'), 'Aucun champ mot de passe.');
    }

    public function testCreationDUtilisateurEstIndisponible(): void
    {
        $client = static::createClient();
        $this->connecter($client);

        $client->request('GET', '/admin/user/new');
        $this->assertResponseStatusCodeSame(403);

        $client->request('POST', '/admin/user/new', ['User' => ['email' => 'pirate@example.com']]);
        $this->assertResponseStatusCodeSame(403);
        $this->assertNull($this->em()->getRepository(User::class)->findOneBy(['email' => 'pirate@example.com']));
    }

    public function testPromouvoirUnClientEnAdministrateur(): void
    {
        $client = static::createClient();
        $this->connecter($client);
        $cible = UserFactory::createOne(['email' => 'client@example.com']);

        $crawler = $client->request('GET', '/admin/user/'.$cible->getId()->toRfc4122().'/edit');
        $formulaire = $crawler->filter('form#edit-User-form')->form();
        /** @var list<ChoiceFormField> $cases */
        $cases = $formulaire['User[roles]'];
        $cases[0]->tick();
        $client->submit($formulaire);

        $this->assertResponseRedirects();
        $this->assertContains('ROLE_ADMIN', $this->relire($cible)->getRoles());
    }

    public function testRetrograderUnAutreAdministrateur(): void
    {
        $client = static::createClient();
        $this->connecter($client);
        $autre = UserFactory::new()->admin()->create(['email' => 'second-admin@example.com']);

        $crawler = $client->request('GET', '/admin/user/'.$autre->getId()->toRfc4122().'/edit');
        $formulaire = $crawler->filter('form#edit-User-form')->form();
        /** @var list<ChoiceFormField> $cases */
        $cases = $formulaire['User[roles]'];
        $cases[0]->untick();
        $client->submit($formulaire);

        $this->assertResponseRedirects();
        $this->assertNotContains('ROLE_ADMIN', $this->relire($autre)->getRoles());
    }

    public function testSurSonProprePompteLeChampRoleEstDesactive(): void
    {
        $client = static::createClient();
        $admin = $this->connecter($client);

        $crawler = $client->request('GET', '/admin/user/'.$admin->getId()->toRfc4122().'/edit');

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('input[name="User[roles][]"][disabled]'), 'Le champ rôle doit être désactivé.');
    }

    public function testPostForgeAvecRolesVidesLaisseLeRoleAdministrateurSurSonPropreCompte(): void
    {
        $client = static::createClient();
        $admin = $this->connecter($client);
        $id = $admin->getId()->toRfc4122();
        $crawler = $client->request('GET', '/admin/user/'.$id.'/edit');
        $jeton = $crawler->filter('input[name="User[_token]"]')->attr('value');

        $client->request('POST', '/admin/user/'.$id.'/edit', ['User' => [
            'firstName' => 'Nouveau', 'lastName' => 'Nom', 'roles' => [], '_token' => $jeton,
        ]]);

        $relu = $this->relire($admin);
        $this->assertContains('ROLE_ADMIN', $relu->getRoles(), 'L\'administrateur ne doit pas pouvoir se rétrograder.');
        $this->assertSame('Nouveau', $relu->getFirstName(), 'Les autres champs restent modifiables.');
    }

    public function testAutoSuppressionForgeeEstRefusee(): void
    {
        $client = static::createClient();
        $admin = $this->connecter($client);

        $this->supprimer($client, $admin);

        $this->assertResponseRedirects();
        $client->followRedirect();
        $this->assertAnySelectorTextContains('[class*="danger"]', 'propre compte');
        $this->assertNotNull($this->relireOuNull($admin), 'Le compte ne doit pas être supprimé.');
    }

    public function testSupprimerUnClientAvecCommandesConserveLesCommandesSansLien(): void
    {
        $client = static::createClient();
        $this->connecter($client);
        $acheteur = UserFactory::createOne(['email' => 'acheteur@example.com']);
        $commande = OrderFactory::new()->pour($acheteur)->avecLignes([[ProductFactory::createOne(['stock' => 5]), 1]])->payee()->create();

        $this->supprimer($client, $acheteur);

        $this->assertResponseRedirects();
        $this->assertNull($this->relireOuNull($acheteur), 'Le compte doit être supprimé.');
        $conservee = $this->em()->find(Order::class, $commande->getId());
        $this->assertNotNull($conservee, 'La commande doit être conservée.');
        $this->assertNull($conservee->getCustomer(), 'Le lien client doit passer à NULL.');
        $this->assertSame('acheteur@example.com', $conservee->getCustomerEmail(), 'L\'email copié sur la commande est conservé.');
    }

    public function testLEmailNEstPasModifiableParUnPostForge(): void
    {
        $client = static::createClient();
        $this->connecter($client);
        $cible = UserFactory::createOne(['email' => 'client@example.com']);
        $id = $cible->getId()->toRfc4122();
        $crawler = $client->request('GET', '/admin/user/'.$id.'/edit');
        $jeton = $crawler->filter('input[name="User[_token]"]')->attr('value');

        $client->request('POST', '/admin/user/'.$id.'/edit', ['User' => [
            'email' => 'pirate@example.com', 'firstName' => 'Paul', 'lastName' => 'Durand', '_token' => $jeton,
        ]]);

        $relu = $this->relire($cible);
        $this->assertSame('client@example.com', $relu->getEmail(), 'L\'email est en lecture seule.');
        $this->assertSame('Paul', $relu->getFirstName());
    }
}
