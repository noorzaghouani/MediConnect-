<?php

namespace App\Tests\Functional;

use App\Entity\DocumentMedical;
use App\Entity\Ordonnance;
use App\Enum\Langue;
use App\Enum\StatutRendezVous;
use App\Security\EspacePersonnel;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;
use Twig\Environment;

#[BackupGlobals(true)]
#[TestDox('Protections communes à toutes les pages')]
final class ProtectionsTest extends ParcoursTestCase
{
    protected function tearDown(): void
    {
        Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
        parent::tearDown();
    }

    #[TestDox('Une action sans jeton CSRF valide est refusée et ne change rien')]
    public function testActionsSansJeton(): void
    {
        $administrateur = $this->fabrique->administrateur();
        $patient = $this->fabrique->patient();
        $medecin = $this->fabrique->medecin();
        $candidat = $this->fabrique->medecin(verifie: false);
        $creneau = $this->fabrique->creneau($medecin, 'tomorrow 09:00');
        $rendezVous = $this->fabrique->rendezVous($patient, $medecin, 'tomorrow 10:00');
        $ordonnance = $this->fabrique->ordonnance($patient, $medecin);
        $document = $this->fabrique->document($patient);

        $actions = [
            [$patient, "/patient/book/{$creneau->getId()}"],
            [$patient, "/patient/move/{$rendezVous->getId()}/{$creneau->getId()}"],
            [$patient, "/patient/cancel/{$rendezVous->getId()}"],
            [$patient, "/patient/document/{$document->getId()}/supprimer"],
            [$medecin, "/medecin/confirm/{$rendezVous->getId()}"],
            [$medecin, "/medecin/reject/{$rendezVous->getId()}"],
            [$medecin, "/medecin/disponibilites/{$creneau->getId()}/delete"],
            [$medecin, "/medecin/ordonnance/{$ordonnance->getId()}/delete"],
            [$administrateur, "/admin/medecin/{$candidat->getId()}/valider"],
            [$administrateur, "/admin/medecin/{$candidat->getId()}/refuser"],
            [$administrateur, "/admin/compte/{$patient->getId()}/desactiver"],
            [$administrateur, "/admin/compte/{$patient->getId()}/reactiver"],
            [$patient, '/logout'],
            [$patient, '/langue'],
        ];
        $adressesPost = array_filter(
            iterator_to_array(self::service(RouterInterface::class)->getRouteCollection()),
            static fn (Route $route): bool => ['POST'] === $route->getMethods(),
        );
        self::assertSameSize($adressesPost, $actions, 'Toute nouvelle action doit être ajoutée à cette liste.');

        foreach ($actions as [$compte, $adresse]) {
            $this->ouvrir(self::service(EspacePersonnel::class)->urlDe($compte), $compte);
            $this->navigateur->request('POST', $adresse, ['_token' => 'faux']);
            $this->assertMessage('Token de sécurité invalide.', 'danger');
        }

        self::assertTrue(self::relire($creneau)->estLibre());
        self::assertSame(StatutRendezVous::EnAttente, self::relire($rendezVous)->getStatut());
        self::assertSame(1, self::compter(Ordonnance::class));
        self::assertSame(1, self::compter(DocumentMedical::class));
        self::assertFalse(self::relire($candidat)->isEstVerifie());
        self::assertTrue(self::relire($patient)->isActif());
        self::assertSame(Langue::Francais, self::relire($patient)->getLangue());
    }

    public function testUnFormulaireAvecUnFauxJetonEstRefuse(): void
    {
        $patient = $this->fabrique->patient();
        $this->ouvrir('/patient/dashboard', $patient);
        $this->envoyer('Enregistrer Tout', ['profil' => ['nom' => 'Pirate', '_token' => 'faux']]);

        $this->assertSaisieRefusee('Le jeton CSRF est invalide.');
        self::assertSame('Patient', self::relire($patient)->getNom());
    }

    #[TestDox('Un en-tête Referer falsifié ne sert jamais de redirection vers un autre site')]
    public function testRedirectionExterieure(): void
    {
        $creneau = $this->fabrique->creneau($this->fabrique->medecin());
        $this->navigateur->loginUser($this->fabrique->patient());

        foreach (['https://pirate.example/', 'http://localhost.pirate.example/', 'http://localhost@pirate.example/'] as $origine) {
            $this->navigateur->request('POST', "/patient/book/{$creneau->getId()}", server: ['HTTP_REFERER' => $origine]);
            self::assertResponseRedirects('/patient/dashboard', message: $origine);
        }
    }

    #[TestDox('Toutes les réponses, erreurs comprises, portent les en-têtes de protection')]
    public function testEntetes(): void
    {
        foreach (['/adresse-inconnue' => 404, '/health' => 200, '/patient/dashboard' => 302, '/login' => 200] as $adresse => $code) {
            $this->navigateur->request('GET', $adresse);

            self::assertResponseStatusCodeSame($code, $adresse);
            self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
            self::assertResponseHeaderSame('X-Frame-Options', 'DENY');
            self::assertResponseHeaderSame('Referrer-Policy', 'same-origin');
        }

        $politique = (string) $this->navigateur->getResponse()->headers->get('Content-Security-Policy');
        self::assertStringContainsString("script-src 'self';", $politique);
        self::assertStringNotContainsString('unsafe', $politique);
    }

    #[TestDox('Le navigateur ne garde aucune copie des pages d’un compte connecté')]
    public function testPagesNonGardees(): void
    {
        $this->ouvrir('/patient/mon-dossier-medical', $this->fabrique->patient());

        self::assertTrue($this->navigateur->getResponse()->headers->hasCacheControlDirective('no-store'));
    }

    #[TestDox('Aucune page ne contient de code en ligne ni de script d’un autre site')]
    public function testCodeEnLigne(): void
    {
        $patient = $this->fabrique->patient();
        $medecin = $this->fabrique->medecin();
        $this->fabrique->rendezVous($patient, $medecin, statut: StatutRendezVous::Confirme);
        $this->fabrique->consultation($patient, $medecin);
        $ordonnance = $this->fabrique->ordonnance($patient, $medecin);

        foreach ([
            [null, ['/', '/login', '/register']],
            [$patient, ['/patient/dashboard', '/patient/rdv?date=2030-01-01', '/patient/mon-dossier-medical', '/patient/ordonnances']],
            [$medecin, ['/medecin/dashboard', '/medecin/patients', '/medecin/disponibilites', "/medecin/ordonnance/{$ordonnance->getId()}/edit"]],
            [$this->fabrique->administrateur(), ['/admin/dashboard', '/admin/medecins', '/admin/demandes']],
        ] as [$compte, $adresses]) {
            foreach ($adresses as $adresse) {
                $this->ouvrir($adresse, $compte);
                $interdits = $this->navigateur->getCrawler()->filterXPath(
                    '//script[not(@src) or contains(@src, "//")] | //style | //*[@style] | //*[@*[starts-with(name(), "on")]]',
                );
                self::assertCount(0, $interdits, $adresse);
            }
        }
    }

    #[TestDox('Les en-têtes du proxy ne sont crus que s’ils viennent du proxy')]
    #[TestWith(['private_ranges', true, '203.0.113.7'], 'proxy de confiance')]
    #[TestWith(['', false, '172.18.0.5'], 'aucun proxy déclaré')]
    public function testProxy(string $proxys, bool $https, string $client): void
    {
        self::ensureKernelShutdown();
        $_SERVER['SYMFONY_TRUSTED_PROXIES'] = $_ENV['SYMFONY_TRUSTED_PROXIES'] = $proxys;
        $navigateur = self::createClient();

        $navigateur->request('GET', '/login', server: [
            'REMOTE_ADDR' => '172.18.0.5',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.7',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'pirate.example',
        ]);

        $requete = $navigateur->getRequest();
        self::assertSame([$https, $client, 'localhost'], [$requete->isSecure(), $requete->getClientIp(), $requete->getHost()]);
        $session = $navigateur->getResponse()->headers->getCookies()[0];
        self::assertSame([true, 'lax'], [$session->isHttpOnly(), $session->getSameSite()]);
    }

    #[TestDox('La sonde de santé signale une base injoignable sans donner de détail')]
    public function testSante(): void
    {
        $this->ouvrir('/health');
        self::assertSame('{"status":"ok"}', $this->navigateur->getResponse()->getContent());

        self::ensureKernelShutdown();
        $_SERVER['DATABASE_URL'] = $_ENV['DATABASE_URL'] = 'sqlite:///'.__DIR__.'/absent/base.db';
        $navigateur = self::createClient();
        $navigateur->request('GET', '/health');

        self::assertResponseStatusCodeSame(503);
        self::assertSame('{"status":"error"}', $navigateur->getResponse()->getContent());
    }

    #[TestDox('La page d’erreur s’affiche sans compte ni base de données')]
    public function testPageDErreur(): void
    {
        foreach ([403 => 'Access denied', 404 => 'Page not found', 500 => 'Something went wrong'] as $code => $titre) {
            $page = self::service(Environment::class)->render('@Twig/Exception/error.html.twig', ['status_code' => $code]);
            self::assertStringContainsString("<h1>$titre</h1>", $page);
        }
    }
}
