export function remplir(conteneur, valeurs) {
    for (const element of conteneur.querySelectorAll('[data-champ]')) {
        if (element.dataset.champ in valeurs) {
            element.textContent = valeurs[element.dataset.champ];
        }
    }

    return conteneur;
}

export function creer(modele, valeurs) {
    return remplir(modele.content.firstElementChild.cloneNode(true), valeurs);
}
