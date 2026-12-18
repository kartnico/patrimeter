# API et assistants (MCP)

Patrimeter offre une **API REST** et un **service MCP** (pour un assistant comme Claude) avec la même
authentification que le site :

- **jeton personnel**, créé dans Mon compte, onglet « Agents IA » (lecture seule ou lecture et écriture,
  durée limitée) ;
- ou **accès accordé à une application**, après connexion et consentement dans le navigateur (OAuth 2.1).

Chaque accès se retire depuis le même onglet, qui donne aussi les adresses du service MCP et de l'API à indiquer
à l'agent IA (menu du compte, **Agents IA**), chacune avec un bouton **Copier** qui la met dans le presse-papiers. Un
assistant qui appelle ces outils transmet vos données à
son fournisseur : le consentement porte aussi sur cela.

Le débit est limité par jeton : 120 requêtes d'affilée, puis une par seconde. Chaque réponse indique ce qu'il en reste
(en-tête `X-RateLimit-Remaining`).

L'API et le service MCP sont **désactivés par défaut** : l'administrateur de l'instance les active, chacun, par
les variables `API_ENABLED` et `MCP_ENABLED` ([API et MCP](../exploitation/api.md)). Tant qu'aucun des deux n'est
activé, l'onglet « Agents IA » n'apparaît pas dans Mon compte, ni dans le menu du compte.

## Connecter un agent IA au service MCP

L'onglet « Agents IA » donne ces exemples avec l'adresse exacte du service MCP de votre instance ; l'icône de copie, en
haut à droite de chaque bloc de code, le met dans le presse-papiers (une coche confirme la copie). Ci-dessous,
`https://patrimeter.example.org/mcp` est à remplacer par cette adresse.

L'**accord dans le navigateur** (OAuth) est le plus simple : aucun jeton à copier, l'agent ouvre la page
d'autorisation de Patrimeter, puis son accès apparaît dans l'onglet, d'où vous le retirez. Sinon, créez un
**jeton personnel** et gardez-le dans la variable d'environnement `PATRIMETER_TOKEN`, jamais dans un fichier partagé
ni dans un dépôt Git : qui le détient lit vos données.

Ces formats sont ceux que documente chaque éditeur en décembre 2026 ; tout client MCP compatible avec OAuth 2.1 ou un
jeton porteur convient aussi.

![Mon compte, onglet Agents IA](../captures/securite-agents-ia-ordinateur.png)

### Claude

Claude Code, avec l'accord dans le navigateur, puis la commande `/mcp` dans Claude Code :

```sh
claude mcp add --transport http --scope user patrimeter https://patrimeter.example.org/mcp
```

Avec un jeton personnel (il est alors enregistré dans la configuration de Claude Code) :

```sh
claude mcp add --transport http --scope user patrimeter https://patrimeter.example.org/mcp --header "Authorization: Bearer $PATRIMETER_TOKEN"
```

Applications Claude (web et bureau) : ajoutez un connecteur personnalisé avec l'adresse du service MCP. La connexion
part alors des serveurs d'Anthropic : l'instance doit être joignable depuis Internet.

### Codex (OpenAI)

Dans `~/.codex/config.toml`, puis la commande `codex mcp login patrimeter` :

```toml
[mcp_servers.patrimeter]
url = "https://patrimeter.example.org/mcp"
```

Avec un jeton personnel, ajoutez la ligne `bearer_token_env_var = "PATRIMETER_TOKEN"`.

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

Référence complète (adresses, outils MCP, exemples) : [API et MCP](../exploitation/api.md). Chaque opération de l'API, ses
paramètres et ses réponses : [référence de l'API](../exploitation/api-reference.md), générée depuis la description
OpenAPI ([openapi.yaml](../exploitation/openapi.yaml)).

Votre serveur sert aussi cette référence, celle de sa version, sans accès à Internet : dans l'onglet « Agents IA »,
**Référence de l'API de ce serveur**, avec les descriptions OpenAPI en français et en anglais à télécharger. Elle
n'existe que si l'API REST est activée.
