# API and assistants (MCP)

Patrimeter offers a **REST API** and an **MCP service**, so that an assistant such as Claude can read your data, or
enter some. Access is given:

- by a **personal token**, created in My account, "AI agents" tab (read only, or read and write, limited lifetime);
- or by **access granted to an application**, after signing in and consenting in the browser (OAuth 2.1).

The same tab gives the addresses to give to the AI agent, and lets you revoke each access. An assistant that calls
these tools sends your data to its provider: your consent covers this too.

The rate is limited per token: 120 requests in a row, then one per second.

The API and the MCP service are **disabled by default**: the instance administrator enables them
([API and MCP](../exploitation/api.md)). Otherwise, the "AI agents" tab does not appear.

## Connecting an AI agent to the MCP service

The "AI agents" tab gives the examples below with the address of your instance, to copy in one click. Here, replace
`https://patrimeter.example.org/mcp` with that address.

The simplest is **approval in the browser** (OAuth): there is no token to copy, the agent opens Patrimeter's
authorization page. Otherwise, create a **personal token** and keep it in the `PATRIMETER_TOKEN` environment variable,
never in a shared file or in a Git repository: whoever holds it reads your data.

Any MCP client that supports OAuth 2.1 or a bearer token works.

![My account, AI agents tab](../captures/securite-agents-ia-ordinateur.png)

### Claude

Claude Code, with approval in the browser, then the `/mcp` command in Claude Code:

```sh
claude mcp add --transport http --scope user patrimeter https://patrimeter.example.org/mcp
```

With a personal token (it is then saved in the Claude Code configuration):

```sh
claude mcp add --transport http --scope user patrimeter https://patrimeter.example.org/mcp --header "Authorization: Bearer $PATRIMETER_TOKEN"
```

Claude apps (web and desktop): add a custom connector with the address of the MCP service. The connection then comes
from Anthropic's servers: the instance must be reachable from the Internet.

### Codex (OpenAI)

In `~/.codex/config.toml`, then the `codex mcp login patrimeter` command:

```toml
[mcp_servers.patrimeter]
url = "https://patrimeter.example.org/mcp"
```

With a personal token, add the line `bearer_token_env_var = "PATRIMETER_TOKEN"`.

### GitHub Copilot

Visual Studio Code, in `.vscode/mcp.json`: on first use, VS Code opens the authorization page.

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

Copilot CLI, with a personal token:

```sh
copilot mcp add --transport http --header "Authorization: Bearer $PATRIMETER_TOKEN" patrimeter https://patrimeter.example.org/mcp
```

### Hermes Agent (Nous Research)

In `~/.hermes/config.yaml`; Hermes opens the authorization page on the first connection:

```yaml
mcp_servers:
  patrimeter:
    url: "https://patrimeter.example.org/mcp"
    auth: oauth
```

With a personal token, stored in `~/.hermes/.env`, replace `auth: oauth` with:

```yaml
    headers:
      Authorization: "Bearer ${PATRIMETER_TOKEN}"
```

Complete reference (addresses, MCP tools, examples): [API and MCP](../exploitation/api.md). Each API operation,
its parameters and its responses: [API reference](../exploitation/api-reference.md), generated from the OpenAPI
description ([openapi.yaml](../exploitation/openapi.yaml)).

Your server also serves the reference of its own version: in the "AI agents" tab, **API reference of this server**,
if the REST API is enabled.
