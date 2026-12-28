const ANGLAIS = {
    'Les mots de passe ne correspondent pas.': 'The passwords do not match.',
    'Le fichier est trop volumineux.': 'The file is too large.',
    'Médicament': 'Medication',
    'Chargement…': 'Loading…',
    'Aucun médecin trouvé pour cette recherche.': 'No doctor matches this search.',
    'Résultats de recherche': 'Search results',
    'Disponibilités': 'Availability',
    'Aucun créneau disponible pour le moment.': 'No time slot available at the moment.',
    "La liste n'a pas pu être chargée. Actualisez la page puis réessayez.": 'The list could not be loaded. Refresh the page and try again.',
};

export function traduire(texte) {
    return document.documentElement.lang === 'en' ? ANGLAIS[texte] ?? texte : texte;
}
