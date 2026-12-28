<?php

namespace App\Tests\Functional;

use App\Enum\Langue;
use App\Entity\User;
use App\Tests\Integration\IntegrationTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Mime\Email;

abstract class ParcoursTestCase extends IntegrationTestCase
{
    protected KernelBrowser $navigateur;

    protected function setUp(): void
    {
        $this->navigateur = self::createClient();
        $this->navigateur->getCookieJar()->set(new Cookie(Langue::TEMOIN, Langue::Francais->value));
        parent::setUp();
    }

    protected function ouvrir(string $adresse, ?User $compte = null): void
    {
        if (null !== $compte) {
            $this->navigateur->loginUser($compte);
        }
        self::entityManager()->clear();
        $this->navigateur->request('GET', $adresse);
        self::assertResponseIsSuccessful();
    }

    protected function cliquer(string $adresse): void
    {
        $formulaire = $this->navigateur->getCrawler()->filter("form[action=\"$adresse\"]");
        self::assertCount(1, $formulaire, "La page ne propose pas une fois l'action $adresse.");
        $this->navigateur->submit($formulaire->form());
    }

    protected function envoyer(string $bouton, array $champs): void
    {
        $formulaire = $this->navigateur->getCrawler()->selectButton($bouton)->form();
        $this->navigateur->request(
            $formulaire->getMethod(),
            $formulaire->getUri(),
            array_replace_recursive($formulaire->getPhpValues(), $champs),
        );
    }

    protected function detourner(string $adresse, string $cible): void
    {
        $formulaire = $this->navigateur->getCrawler()->filter("form[action=\"$adresse\"]")->form();
        $this->navigateur->request('POST', $cible, $formulaire->getPhpValues());
    }

    protected function emailEnvoyeA(string $adresse): string
    {
        $message = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $message);
        self::assertEmailAddressContains($message, 'To', $adresse);

        return html_entity_decode((string) $message->getHtmlBody());
    }

    protected function codeEnvoyeA(string $adresse): string
    {
        self::assertSame(1, preg_match('~>\s*(\d{6})\s*<~', $this->emailEnvoyeA($adresse), $code));

        return $code[1];
    }

    protected function lienEnvoyeA(string $adresse): string
    {
        self::assertSame(1, preg_match('~href="([^"]+)"~', $this->emailEnvoyeA($adresse), $lien));

        return $lien[1];
    }

    protected function assertMessage(string $texte, string $type = 'success'): void
    {
        self::assertResponseRedirects();
        $this->navigateur->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains(".alert-$type", $texte);
    }

    protected function assertSaisieRefusee(string $message): void
    {
        self::assertResponseStatusCodeSame(422);
        self::assertAnySelectorTextContains('.invalid-feedback, .alert-danger', $message);
    }
}
