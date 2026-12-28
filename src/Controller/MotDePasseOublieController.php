<?php

namespace App\Controller;

use Symfony\Component\Translation\TranslatableMessage;
use App\Form\MotDePasseOublieType;
use App\Form\NouveauMotDePasseType;
use App\Security\LienParEmail;
use App\Security\LimiteurDeTentatives;
use App\Security\LoginAuthenticator;
use App\Service\MotDePasseService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

#[Route('/mot-de-passe-oublie')]
class MotDePasseOublieController extends AbstractController
{
    public function __construct(
        private readonly MotDePasseService $motsDePasse,
        private readonly LimiteurDeTentatives $limiteur,
    ) {
    }

    #[Route('', name: 'app_mot_de_passe_oublie', methods: ['GET', 'POST'])]
    public function demander(Request $request): Response
    {
        $formulaire = $this->createForm(MotDePasseOublieType::class);
        $formulaire->handleRequest($request);
        $refus = $this->limiteur->controler($formulaire, 'mot-de-passe-oublie', LimiteurDeTentatives::reseau($request));

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $adresse = $formulaire->get('email')->getData();
            $this->motsDePasse->envoyerLeLien($adresse)
                ? $this->addFlash('success', new TranslatableMessage("Un email vient de partir vers %s. Suivez ce qu'il indique pour choisir un nouveau mot de passe.", ['%s' => $adresse]))
                : $this->addFlash('error', "L'email n'a pas pu partir. Réessayez dans quelques minutes.");

            return $this->redirectToRoute('app_login');
        }

        return $this->render('security/mot_de_passe_oublie.html.twig', ['formulaire' => $formulaire], $refus);
    }

    #[Route(
        '/{id}/{fin}/{signature}',
        name: LienParEmail::MOT_DE_PASSE,
        requirements: LienParEmail::PARAMETRES,
        methods: ['GET', 'POST'],
    )]
    public function choisir(Request $request, LienParEmail $liens, int $id, int $fin, string $signature): Response
    {
        $compte = $liens->compteDe(LienParEmail::MOT_DE_PASSE, $id, $fin, $signature);
        if (null === $compte || !$compte->isActif()) {
            $this->addFlash('error', "Ce lien n'est plus valable. Demandez-en un autre.");

            return $this->redirectToRoute('app_mot_de_passe_oublie');
        }

        $formulaire = $this->createForm(NouveauMotDePasseType::class, options: [
            'libelle' => 'Nouveau mot de passe',
            'libelle_confirmation' => 'Confirmation',
            'indication' => '••••••••',
        ]);
        $formulaire->handleRequest($request);
        $motDePasse = $formulaire->getData();

        if (null !== $motDePasse && $formulaire->isSubmitted() && $formulaire->isValid()) {
            $this->motsDePasse->reinitialiser($compte, $motDePasse);
            $adresse = $compte->getUserIdentifier();
            $this->limiteur->oublier(LoginAuthenticator::ACTION, LoginAuthenticator::auteur($adresse, LimiteurDeTentatives::reseau($request)));
            $request->getSession()->set(SecurityRequestAttributes::LAST_USERNAME, $adresse);
            $this->addFlash('success', 'Votre mot de passe est changé. Connectez-vous.');

            return $this->redirectToRoute('app_login');
        }

        return $this->render('security/nouveau_mot_de_passe.html.twig', ['formulaire' => $formulaire]);
    }
}
