# Politique de confidentialité

{{controller_section}}

## Données traitées

- **Journaux du serveur** : Lors de votre visite, le serveur web enregistre automatiquement des données techniques d'accès (adresse IP, horodatage, URL demandée et type de navigateur) afin d'assurer la sécurité, la stabilité et la prévention des abus (art. 6, par. 1, point f du RGPD).
- **Aucun compte utilisateur ni stockage local** : ZonPHP ne comporte ni inscription, ni compte utilisateur, ni formulaire de données personnelles. Aucun `localStorage` ni `sessionStorage` n'est utilisé.
- **Cookie de session strictement nécessaire** : Ce site utilise uniquement un cookie de session PHP interne strictement nécessaire (`{{session_cookie_name}}`, `HttpOnly`, `SameSite=Lax`, et `Secure` en HTTPS) pour conserver votre langue, votre thème et la vue de graphique active durant votre visite (art. 6, par. 1, point f du RGPD). Ce cookie est supprimé à la fermeture du navigateur ou via **? → Effacer la séance**.

## Ressources externes et CDN

Pour afficher l'interface, les icônes, le sélecteur de date et les graphiques, votre navigateur charge des bibliothèques JavaScript et CSS depuis les réseaux de diffusion de contenu (CDN) suivants, ce qui transmet votre adresse IP à ces prestataires (art. 6, par. 1, point f du RGPD) :

- **Google Hosted Libraries (`ajax.googleapis.com`)** – jQuery, jQuery UI
- **jsDelivr (`cdn.jsdelivr.net`)** – Bootstrap CSS, Chart.js et plugins de graphiques, Hammer.js
- **cdnjs / Cloudflare (`cdnjs.cloudflare.com`)** – Bootstrap JS, Bootstrap Datepicker, Font Awesome, Moment.js

Si l'exploitant du site l'active en option, des images externes ou Google Analytics (`www.googletagmanager.com`, désactivé par défaut) peuvent également être chargés.

## Vos droits

Conformément au RGPD, vous disposez d'un droit d'accès, de rectification, d'effacement, de limitation du traitement et d'opposition concernant vos données personnelles, ainsi que du droit d'introduire une réclamation auprès d'une autorité de contrôle.
