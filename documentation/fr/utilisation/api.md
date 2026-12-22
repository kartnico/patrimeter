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

L'onglet « Agents IA » donne les exemples ci-dessous avec l'adresse de votre instance, à copier d'un clic. Ici,
remplacez `https://patrimeter.example.org/mcp` par cette adresse.

Le plus simple est l'**accord dans le navigateur** (OAuth) : il n'y a aucun jeton à copier, l'agent ouvre la page
d'autorisation de Patrimeter. Sinon, créez un **jeton personnel** et gardez-le dans la variable d'environnement
`PATRIMETER_TOKEN`, jamais dans un fichier partagé ni dans un dépôt Git : qui le détient lit vos données.

Tout client MCP compatible avec OAuth 2.1 ou avec un jeton porteur convient.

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

Votre serveur sert aussi la référence de sa propre version : dans l'onglet « Agents IA », **Référence de l'API de ce
serveur**, si l'API REST est activée.
