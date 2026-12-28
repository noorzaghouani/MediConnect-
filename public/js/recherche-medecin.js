import { creer } from './modules/gabarit.js';
import { traduire } from './modules/textes.js';

const formulaire = document.querySelector('[data-recherche-medecin]');
const titreResultats = document.querySelector('[data-titre-resultats]');
const demandesEnCours = new WeakMap();

formulaire.addEventListener('submit', async (evenement) => {
    evenement.preventDefault();

    const criteres = new URLSearchParams(new FormData(formulaire));
    const nombre = await afficher(document.querySelector('[data-resultats]'), `${formulaire.action}?${criteres}`, {
        versElement: carteMedecin,
        vide: traduire('Aucun médecin trouvé pour cette recherche.'),
    });
    titreResultats.hidden = !nombre;
    titreResultats.textContent = `${traduire('Résultats de recherche')} (${nombre})`;
});

document.getElementById('disponibilites').addEventListener('show.bs.modal', ({ relatedTarget }) => {
    afficher(document.querySelector('[data-liste-creneaux]'), relatedTarget.dataset.urlCreneaux, {
        versElement: boutonCreneau,
        vide: traduire('Aucun créneau disponible pour le moment.'),
    });
});

function carteMedecin(medecin) {
    const carte = creer(document.querySelector('[data-modele-medecin]'), medecin);
    const bouton = carte.querySelector('[data-url-creneaux]');
    bouton.dataset.urlCreneaux = medecin.creneaux;
    bouton.dataset.champs = JSON.stringify({ titre: `${traduire('Disponibilités')} - ${medecin.titre}` });

    return carte;
}

function boutonCreneau(creneau) {
    const bouton = creer(document.querySelector('[data-modele-creneau]'), creneau);
    bouton.formAction = creneau.reservation;

    return bouton;
}

async function afficher(zone, url, { versElement, vide }) {
    demandesEnCours.get(zone)?.abort();
    const demande = new AbortController();
    demandesEnCours.set(zone, demande);
    zone.textContent = traduire('Chargement…');

    try {
        const reponse = await fetch(url, { headers: { Accept: 'application/json' }, signal: demande.signal });
        if (!reponse.ok) {
            throw new Error(`Réponse ${reponse.status} pour ${url}`);
        }
        const donnees = await reponse.json();
        zone.replaceChildren(...(donnees.length ? donnees.map(versElement) : [vide]));

        return donnees.length;
    } catch (erreur) {
        if (!demande.signal.aborted) {
            console.error(erreur);
            zone.textContent = traduire("La liste n'a pas pu être chargée. Actualisez la page puis réessayez.");
        }

        return 0;
    }
}
