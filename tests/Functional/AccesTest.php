<?php

namespace App\Tests\Functional;

use App\Entity\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Component\Routing\RouterInterface;

#[TestDox('Qui peut ouvrir quoi')]
final class AccesTest extends ParcoursTestCase
{
    private const array ESPACES = [
        'admin' => ['/admin/dashboard', '/admin/medecins', '/admin/patients', '/admin/demandes'],
        'medecin' => ['/medecin/dashboard', '/medecin/patients', '/medecin/disponibilites', '/medecin/ordonnances', '/medecin/ordonnance/new'],
        'patient' => ['/patient/dashboard', '/patient/rdv', '/patient/mon-dossier-medical', '/patient/ordonnances', '/patient/search-medecin'],
    ];

    private const array PUBLIQUES = ['app_home', 'app_login', 'app_login_code', 'app_logout', 'app_register', 'app_confirmer_adresse', 'app_mot_de_passe_oublie', 'app_nouveau_mot_de_passe', 'app_health', 'app_langue'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->navigateur->disableReboot();
    }

    public static function espaces(): iterable
    {
        foreach (array_keys(self::ESPACES) as $espace) {
            yield $espace => [$espace];
        }
    }

    #[DataProvider('espaces')]
    public function testChacunNAccedeQuASonEspace(string $espace): void
    {
        $this->navigateur->loginUser($this->compte($espace));

        foreach (self::ESPACES as $proprietaire => $adresses) {
            foreach ($adresses as $adresse) {
                $this->navigateur->request('GET', $adresse);
                self::assertResponseStatusCodeSame($proprietaire === $espace ? 200 : 403, $adresse);
            }
        }
        $this->ouvrir('/profil');
    }

    #[TestDox('Un visiteur est renvoyé à la connexion pour toute adresse non publique, y compris les futures')]
    public function testAucuneAdresseOubliee(): void
    {
        $routeur = self::service(RouterInterface::class);
        $protegees = 0;

        foreach ($routeur->getRouteCollection() as $nom => $route) {
            if (\in_array($nom, self::PUBLIQUES, true) || str_starts_with($nom, '_')) {
                continue;
            }
            $adresse = $routeur->generate($nom, array_fill_keys($route->compile()->getPathVariables(), 1));
            foreach ($route->getMethods() ?: ['GET'] as $methode) {
                $this->navigateur->request($methode, $adresse);
                self::assertResponseRedirects('/login', 302, "$methode $adresse");
                ++$protegees;
            }
        }

        self::assertGreaterThan(30, $protegees);
    }

    public function testLesPagesPubliquesSOuvrentSansCompte(): void
    {
        foreach (['/', '/login', '/register', '/health'] as $adresse) {
            $this->ouvrir($adresse);
        }
    }

    public function testUnMedecinNonVerifieNeVoitQueLaPageDAttente(): void
    {
        $medecin = $this->fabrique->medecin(verifie: false);
        $this->navigateur->loginUser($medecin);

        foreach (self::ESPACES['medecin'] as $adresse) {
            $this->navigateur->request('GET', $adresse);
            self::assertResponseRedirects('/medecin/en-attente', message: $adresse);
        }
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('h1', 'Vérification en cours');

        self::relire($medecin)->setEstVerifie(true);
        self::entityManager()->flush();
        $this->navigateur->request('GET', '/medecin/en-attente');
        self::assertResponseRedirects('/medecin/dashboard');
    }

    public function testUnCompteConnecteNeReVoitPasLaConnexionNiLInscription(): void
    {
        $this->navigateur->loginUser($this->fabrique->patient());

        foreach (['/login', '/register'] as $adresse) {
            $this->navigateur->request('GET', $adresse);
            self::assertResponseRedirects('/patient/dashboard');
        }
    }

    private function compte(string $espace): User
    {
        return match ($espace) {
            'admin' => $this->fabrique->administrateur(),
            'medecin' => $this->fabrique->medecin(),
            default => $this->fabrique->patient(),
        };
    }
}
