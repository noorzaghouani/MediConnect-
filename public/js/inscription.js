const champsMedecin = document.querySelector('[data-champs-medecin]');
const roles = document.querySelectorAll('[name="inscription[role]"]');

for (const role of roles) {
    role.addEventListener('change', actualiser);
}
actualiser();

function actualiser() {
    const estMedecin = [...roles].some((role) => role.checked && role.value === 'medecin');
    champsMedecin.hidden = !estMedecin;
    for (const champ of champsMedecin.querySelectorAll('input, select')) {
        champ.required = estMedecin;
        champ.disabled = !estMedecin;
    }
}
