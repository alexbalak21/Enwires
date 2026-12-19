# Guide de l'éditeur (Quentin)

Ce que vous pouvez faire dans l'administration, sans toucher au code.

## Mettre en forme un texte
Dans le constructeur de pages, au-dessus de chaque champ texte :
- **B**, *I*, U : gras, italique, souligné (sélectionnez d'abord le texte).
- **Link** : sélectionnez le texte, cliquez, saisissez l'adresse (`https://…` ou `/page`).
- **↵** : retour à la ligne.
- **Style…** : *Subtitle* (sous-titre), *Lead text* (texte d'introduction), *Big*, *Small*, *Accent colour*, *Capitals label*.
  Ces styles reprennent les tailles et couleurs de la charte : ils garantissent l'harmonie entre les pages.

Vous pouvez aussi taper les balises à la main : `<strong>`, `<em>`, `<u>`, `<br>`, `<a href="…">`, `<span class="text-xl font-semibold">`.

## Écrire du HTML
Ajoutez un bloc **HTML** : titres, listes, tableaux, images, liens. Les scripts et iframes sont supprimés par sécurité.
Le contenu se traduit par langue comme les autres blocs.

## Revenir en arrière
**Pages > History** (ou le lien *History* en haut du constructeur) : chaque enregistrement est conservé, avec la date, l'auteur et ce qui a changé.
Cliquez sur une version pour la prévisualiser, puis **Restore**. La version remplacée est conservée : vous pouvez annuler la restauration.

## Mettre les pages V2 en ligne
1. Vérifiez chaque page V2 (toutes les langues). Gardez-les **masquées aux moteurs de recherche** jusque-là (case dans *Settings* de la page).
2. **Pages > Go live** : « Replace the content of *Home* with a copy of *Home V2* ». L'adresse et le menu de la page ne changent pas.
3. En cas de problème : *History* de la page > restaurer l'ancienne version.
4. Décochez « Hide from search engines » sur les pages V2 qui doivent être référencées.

## Vidéo
**Videos** : envoyez un MP4 ou WebM **déjà compressé** (moins de 100 Mo pour 2 minutes). Puis ajoutez un bloc **Video**.
Pour une vidéo YouTube ou Vimeo, collez son adresse dans le bloc Video (sans choisir de fichier).

## Langues
**Settings > Languages** : activer, désactiver, réordonner. Tant qu'une page n'est pas traduite, le texte anglais s'affiche.
