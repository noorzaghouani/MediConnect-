<?php

namespace App\Controller;

use App\Enum\Langue;
use Symfony\Component\Translation\TranslatableMessage;
use App\Form\InscriptionType;
use App\Security\EspacePersonnel;
use App\Security\LienParEmail;
use App\Security\LimiteurDeTentatives;
use App\Security\LoginAuthenticator;
use App\Service\InscriptionService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

class InscriptionController extends AbstractController
{
    #[Route('/register', name: 'app_register', methods: ['GET', 'POST'])]
    public function inscrire(
        Request $request,
        InscriptionService $inscriptions,
        LimiteurDeTentatives $limiteur,
        EspacePersonnel $espacePersonnel,
    ): Response {
        if (null !== $this->getUser()) {
            return $this->redirect($espacePersonnel->urlDe($this->getUser()));
        }

        $formulaire = $this->createForm(InscriptionType::class);
        $formulaire->handleRequest($request);
        $refus = $limiteur->controler($formulaire, 'inscription', LimiteurDeTentatives::reseau($request));
        $compte = $formulaire->getData();

        if (null !== $compte && $formulaire->isSubmitted() && $formulaire->isValid()) {
            $compte->setLangue(Langue::choisie($request->getLocale()));
            $envoye = $inscriptions->demander(
                $compte,
                $formulaire->get('password')->getData(),
                $formulaire->get('diplome')->getData(),
            );
            $envoye
                ? $this->addFlash('success', new TranslatableMessage("Un email vient de partir vers %s. Ouvrez le lien qu'il contient pour activer votre compte.", ['%s' => $compte->getEmail()]))
                : $this->addFlash('error', "L'email de confirmation n'a pas pu partir. Connectez-vous dans quelques minutes pour en recevoir un autre.");

            return $this->redirectToRoute('app_login');
        }

        return $this->render('registration/register.html.twig', ['formulaire' => $formulaire], $refus);
    }

    #[Route(
        '/register/{id}/{fin}/{signature}',
        name: LienParEmail::CONFIRMATION,
        requirements: LienParEmail::PARAMETRES,
        methods: ['GET'],
    )]
    public function confirmer(Request $request, LienParEmail $liens, int $id, int $fin, string $signature): Response
    {
        $compte = $liens->compteDe(LienParEmail::CONFIRMATION, $id, $fin, $signature);
        if (null === $compte) {
            $this->addFlash('error', "Ce lien n'est plus valable. Connectez-vous pour en recevoir un autre.");
        } else {
            $request->getSession()->set(LoginAuthenticator::LIEN_OUVERT, $compte->getId());
            $request->getSession()->set(SecurityRequestAttributes::LAST_USERNAME, $compte->getUserIdentifier());
            $this->addFlash('success', 'Merci ! Connectez-vous pour ouvrir votre compte.');
        }

        return $this->redirectToRoute('app_login');
    }
}
