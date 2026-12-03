# Site de Patrimeter

[English](README.en.md). Vitrine statique bilingue de Patrimeter, indépendante de l’application.
Hugo 0.171.0 génère les pages à partir des contenus bilingues et de gabarits Go. Images et logos sont servis localement.
Les logos des technologies proviennent de Simple Icons 14 (CC0) ; les marques appartiennent à leurs propriétaires.

## Construire

```sh
sh ci/get-hugo.sh
HUGO=.tools/hugo sh build.sh
```

Ces commandes pour Linux amd64 vérifient l’empreinte du générateur et nécessitent `curl` et `zip`.
Ailleurs, installer la version de `.hugo-version` et lancer `sh build.sh`. Ouvrir `dist/index.html`.
Les textes sont dans `content/`, les gabarits dans `layouts/` et les captures dans `static/assets/`. Une modification de la branche par défaut publie `dist/` sur **GitLab Pages**.
L’adresse du site est disponible dans **Deploy → Pages** ou dans le journal du job `pages`.
