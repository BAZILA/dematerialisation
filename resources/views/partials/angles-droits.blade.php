{{--
    Angles droits sur TOUTES les interfaces : espace du personnel, espace
    étudiant, connexion, inscription, candidature publique, double
    authentification et pages d'erreur. Boutons, cartes, champs, badges,
    fenêtres, notifications : une seule règle, incluse en dernier dans
    l'en-tête de chaque gabarit, plutôt que des dizaines d'arrondis à
    reprendre un par un — et les futurs écrans en héritent d'office.

    Restent ronds les seuls éléments dont la forme porte un SENS : le
    bouton radio (rond = un seul choix possible, carré = case à cocher),
    l'interrupteur, l'indicateur de chargement, et les pastilles d'état.
--}}
<style>
    /* « html:root * » plutôt que « * » : un sélecteur un cran plus précis
       que celui d'une classe, pour l'emporter aussi sur les arrondis
       qu'une classe impose avec !important — ceux de Bootstrap
       (.rounded-pill…) comme ceux des écrans de connexion. */
    html:root *, html:root *::before, html:root *::after { border-radius: 0 !important; }

    html:root .form-check-input[type="radio"],
    html:root .spinner-border, html:root .spinner-grow,
    html:root .toast-dot, html:root .pastille-etat, html:root .tl-dot { border-radius: 50% !important; }

    html:root .form-switch .form-check-input { border-radius: 2em !important; }
</style>
