import { traduire } from './modules/textes.js';

const lignes = document.querySelector('[data-lignes]');
const modele = document.querySelector('[data-modele-ligne]');
const boutonAjouter = document.querySelector('[data-ajouter-ligne]');
let prochainIndice = Number(lignes.dataset.prochain);

boutonAjouter.addEventListener('click', () => {
    ajouterLigne();
    lignes.lastElementChild.querySelector('input').focus();
});

lignes.addEventListener('click', ({ target }) => {
    if (target.closest('[data-retirer-ligne]')) {
        target.closest('[data-ligne]').remove();
        actualiser();
    }
});

if (!lignes.children.length) {
    ajouterLigne();
}
actualiser();

function ajouterLigne() {
    lignes.insertAdjacentHTML('beforeend', modele.innerHTML.replaceAll('__name__', prochainIndice++));
    actualiser();
}

function actualiser() {
    const nombre = lignes.children.length;
    [...lignes.children].forEach((ligne, rang) => {
        ligne.querySelector('[data-numero]').textContent = `${traduire('Médicament')} ${rang + 1}`;
        ligne.querySelector('[data-retirer-ligne]').disabled = nombre === 1;
    });
    boutonAjouter.disabled = nombre >= Number(lignes.dataset.max);
}
