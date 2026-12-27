# API et assistants (MCP)

Patrimeter offre une **API REST** et un **service MCP**, pour qu'un assistant comme Claude lise vos données, ou en
saisisse. L'accès se fait :

- par un **jeton personnel**, créé dans Mon compte, onglet « Agents IA » (lecture seule ou lecture et écriture, durée
  limitée) ;
- ou par un **accès accordé à une application**, après connexion et consentement dans le navigateur (OAuth 2.1).

Le même onglet donne les adresses à indiquer à l'agent IA, et permet de retirer chaque accès. Un assistant qui appelle
ces outils transmet vos données à son fournisseur : votre consentement porte aussi sur cela.

Le débit est limité par jeton : 120 requêtes d'affilée, puis une par seconde.

L'API et le service MCP sont **désactivés par défaut** : l'administrateur de l'instance les active
([API et MCP](../exploitation/api.md)). Sinon, l'onglet « Agents IA » n'apparaît pas.

## Connecter un agent IA au service MCP

Dans Mon compte, onglet « Agents IA », choisissez votre agent, puis donnez votre accord dans Patrimeter. L'accès
s'affiche en bas de l'onglet, et vous le retirez quand vous voulez.

![Mon compte, onglet Agents IA](../captures/securite-agents-ia-ordinateur.png)

- **Claude**, **VS Code** (GitHub Copilot) et **Cursor** s'ouvrent avec l'adresse de votre instance déjà remplie : il
  reste à confirmer. Pour Claude, un seul ajout sert sur le site, l'ordinateur, le téléphone et dans Claude Code.
- **ChatGPT**, **Vibe** (Mistral, anciennement Le Chat), **Lumo** (Proton) et **Codex** (OpenAI) n'ont pas de lien de ce
  genre : une fenêtre copie ce qu'il faut et dit quoi faire. Les mêmes étapes sont ci-dessous.

Claude, ChatGPT et Vibe se connectent depuis Internet : votre instance doit y être joignable en HTTPS. Si son adresse ne
le permet pas, l'onglet ne les propose pas. Les autres, et Claude Code, se connectent depuis l'ordinateur où ils sont
installés.

Ci-dessous, remplacez `https://patrimeter.example.org/mcp` par l'adresse du service MCP de votre instance, que l'onglet
donne à copier.

### ChatGPT

1. Copiez l'adresse du service MCP et ouvrez les [plugins de ChatGPT](https://chatgpt.com/plugins).
2. Cliquez sur **+**, puis sur **Ajouter un serveur MCP personnalisé**.
3. Nommez-le Patrimeter, collez l'adresse, acceptez l'avertissement, puis **Créer en tant que plugin**.
4. Installez le plugin et donnez votre accord dans Patrimeter.

Ensuite, tapez `@` dans une conversation pour l'appeler. Si l'ajout n'apparaît pas, votre formule ChatGPT ne le permet
pas ([aide d'OpenAI](https://help.openai.com/fr-fr/articles/12584461-connecting-custom-mcp-servers-in-chatgpt)).

### Vibe (Mistral)

1. Copiez l'adresse du service MCP et ouvrez les [connecteurs de Vibe](https://chat.mistral.ai/connections).
2. Ajoutez un connecteur, puis ouvrez l'onglet des connecteurs MCP personnalisés.
3. Nommez-le `patrimeter`, sans espace, collez l'adresse, puis connectez-le.
4. Donnez votre accord dans Patrimeter.

Dans une organisation, seul un administrateur peut ajouter un connecteur
([aide de Mistral](https://docs.mistral.ai/vibe/work/web/connectors/mcp-connectors), en anglais).

Avec Vibe Code, dans un terminal, une commande suffit ; le navigateur s'ouvre pour votre accord :

```sh
vibe mcp add patrimeter --url https://patrimeter.example.org/mcp
```

### Lumo (Proton)

Les connecteurs n'existent que dans [Lumo Desktop](https://proton.me/fr/lumo/download), pour macOS, Windows et Linux.

1. Copiez l'adresse du service MCP.
2. Dans Lumo Desktop, ouvrez **Personnaliser › Connecteurs › Gérer les connecteurs**, puis ajoutez un serveur MCP.
3. Choisissez le transport distant (HTTP), collez l'adresse et donnez `patrimeter` pour identifiant et pour nom.
4. Donnez votre accord dans Patrimeter.

Par défaut, Lumo lance chaque action sans vous demander. Si vous l'autorisez à modifier vos données, réglez ces actions
sur « Demander à un humain », dans l'onglet Fonctions du connecteur ([aide de
Proton](https://proton.me/fr/support/lumo-connectors)).

### Codex (OpenAI)

Dans un terminal ; le navigateur s'ouvre pour votre accord :

```sh
codex mcp add patrimeter --url https://patrimeter.example.org/mcp
```

Ce réglage sert aussi à l'application ChatGPT pour ordinateur et à l'extension Codex de votre éditeur
([documentation d'OpenAI](https://learn.chatgpt.com/docs/extend/mcp), en anglais). Avec un jeton personnel, ajoutez
`--bearer-token-env-var PATRIMETER_TOKEN` à la commande.

### Autres agents

Tout client MCP compatible avec OAuth 2.1 ou avec un jeton porteur convient. L'onglet « Agents IA » donne les exemples
ci-dessous avec l'adresse de votre instance, à copier d'un clic.

Le plus simple est l'**accord dans le navigateur** (OAuth) : il n'y a aucun jeton à copier, l'agent ouvre la page
d'autorisation de Patrimeter. Sinon, créez un **jeton personnel** et gardez-le dans la variable d'environnement
`PATRIMETER_TOKEN`, jamais dans un fichier partagé ni dans un dépôt Git : qui le détient lit vos données.

### Claude Code

Avec l'accord dans le navigateur, puis la commande `/mcp` dans Claude Code :

```sh
claude mcp add --transport http --scope user patrimeter https://patrimeter.example.org/mcp
```

Avec un jeton personnel (il est alors enregistré dans la configuration de Claude Code) :

```sh
claude mcp add --transport http --scope user patrimeter https://patrimeter.example.org/mcp --header "Authorization: Bearer $PATRIMETER_TOKEN"
```

### GitHub Copilot

Visual Studio Code, dans `.vscode/mcp.json` : à la première utilisation, VS Code ouvre la page d'autorisation.

```json
{
  "servers": {
    "patrimeter": {
      "type": "http",
      "url": "https://patrimeter.example.org/mcp"
    }
  }
}
```

Copilot CLI, avec un jeton personnel :

```sh
copilot mcp add --transport http --header "Authorization: Bearer $PATRIMETER_TOKEN" patrimeter https://patrimeter.example.org/mcp
```

### Hermes Agent (Nous Research)

Dans `~/.hermes/config.yaml` ; Hermes ouvre la page d'autorisation à la première connexion :

```yaml
mcp_servers:
  patrimeter:
    url: "https://patrimeter.example.org/mcp"
    auth: oauth
```

Avec un jeton personnel, placé dans `~/.hermes/.env`, remplacez `auth: oauth` par :

```yaml
    headers:
      Authorization: "Bearer ${PATRIMETER_TOKEN}"
```

Référence complète (adresses, outils MCP, exemples) : [API et MCP](../exploitation/api.md). Chaque opération de l'API,
ses paramètres et ses réponses : [référence de l'API](../exploitation/api-reference.md), générée depuis la description
OpenAPI ([openapi.yaml](../exploitation/openapi.yaml)).

Votre serveur sert aussi la référence de sa propre version : dans l'onglet « Agents IA », **Référence de l'API de ce
serveur**, si l'API REST est activée.
