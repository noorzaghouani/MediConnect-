import { remplir } from './modules/gabarit.js';
import { traduire } from './modules/textes.js';

document.addEventListener('submit', (evenement) => {
    const formulaire = evenement.target;
    if (evenement.defaultPrevented) {
        return;
    }
    if (formulaire.dataset.confirmer && !confirm(formulaire.dataset.confirmer)) {
        evenement.preventDefault();
        return;
    }
    setTimeout(() => bloquerEnvoi(formulaire, true));
});

addEventListener('pageshow', () => {
    for (const formulaire of document.forms) {
        bloquerEnvoi(formulaire, false);
    }
});

function bloquerEnvoi(formulaire, bloque) {
    for (const bouton of formulaire.querySelectorAll('[type="submit"]')) {
        bouton.disabled = bloque;
    }
}

document.addEventListener('click', ({ target }) => {
    const oeil = target.closest('[data-afficher-mot-de-passe]');
    if (oeil) {
        basculerMotDePasse(oeil);
    }

    const impression = target.closest('[data-imprimer]');
    if (impression) {
        imprimer(document.getElementById(impression.dataset.imprimer));
    }
});

function basculerMotDePasse(oeil) {
    const champ = oeil.parentElement.querySelector('input');
    const visible = champ.type === 'password';
    champ.type = visible ? 'text' : 'password';
    oeil.setAttribute('aria-pressed', String(visible));
    oeil.querySelector('i').className = visible ? 'fas fa-eye-slash' : 'fas fa-eye';
}

function imprimer(element) {
    const copie = element.cloneNode(true);
    copie.removeAttribute('id');
    copie.classList.add('a-imprimer');
    document.body.append(copie);
    addEventListener('afterprint', () => copie.remove(), { once: true });
    print();
}

document.addEventListener('input', ({ target }) => {
    const [, prefixe] = target.id.match(/^(.+_)(?:first|second)$/) ?? [];
    if (prefixe) {
        const confirmation = document.getElementById(`${prefixe}second`);
        const identiques = document.getElementById(`${prefixe}first`).value === confirmation.value;
        confirmation.setCustomValidity(identiques ? '' : traduire('Les mots de passe ne correspondent pas.'));
    }
});

document.addEventListener('show.bs.modal', ({ target, relatedTarget }) => {
    if (relatedTarget?.dataset.champs) {
        remplir(target, JSON.parse(relatedTarget.dataset.champs));
    }
});

document.addEventListener('change', ({ target }) => {
    if (target.dataset.tailleMax) {
        const tropLourd = target.files[0]?.size > Number(target.dataset.tailleMax);
        target.setCustomValidity(tropLourd ? traduire('Le fichier est trop volumineux.') : '');
        target.reportValidity();
    }
});
