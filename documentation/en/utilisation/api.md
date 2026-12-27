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

In My account, "AI agents" tab, choose your agent, then give your approval in Patrimeter. The access is listed at the
bottom of the tab, and you revoke it whenever you like.

![My account, AI agents tab](../captures/securite-agents-ia-ordinateur.png)

- **Claude**, **VS Code** (GitHub Copilot) and **Cursor** open with the address of your instance already filled in: all
  that is left is to confirm. For Claude, a single addition serves on the website, on the desktop, on the phone and in
  Claude Code.
- **ChatGPT**, **Vibe** (Mistral, formerly Le Chat), **Lumo** (Proton) and **Codex** (OpenAI) have no such link: a
  window copies what is needed and says what to do. The same steps are below.

Claude, ChatGPT and Vibe connect from the Internet: your instance must be reachable from there over HTTPS. If its
address does not allow it, the tab does not offer them. The others, and Claude Code, connect from the computer where
they are installed.

Below, replace `https://patrimeter.example.org/mcp` with the address of the MCP service of your instance, which the tab
gives you to copy.

### ChatGPT

1. Copy the address of the MCP service and open the [ChatGPT plugins](https://chatgpt.com/plugins).
2. Select **+**, then **Add custom MCP server**.
3. Name it Patrimeter, paste the address, accept the warning, then select **Create as a plugin**.
4. Install the plugin and give your approval in Patrimeter.

Then type `@` in a conversation to call it. If you cannot see this option, your ChatGPT plan does not allow it
([OpenAI help](https://help.openai.com/en/articles/12584461-connecting-custom-mcp-servers-in-chatgpt)).

### Vibe (Mistral)

1. Copy the address of the MCP service and open the [Vibe connectors](https://chat.mistral.ai/connections).
2. Select **+ Add Connector**, then the **Custom MCP Connector** tab.
3. Name it `patrimeter`, without a space, paste the address, then select **Connect**.
4. Give your approval in Patrimeter.

In an organization, only an administrator can add a connector
([Mistral documentation](https://docs.mistral.ai/vibe/work/web/connectors/mcp-connectors)).

With Vibe Code, in a terminal, one command is enough; the browser opens for your approval:

```sh
vibe mcp add patrimeter --url https://patrimeter.example.org/mcp
```

### Lumo (Proton)

Connectors only exist in [Lumo Desktop](https://proton.me/lumo/download), for macOS, Windows and Linux.

1. Copy the address of the MCP service.
2. In Lumo Desktop, open **Customize › Connectors › Manage connectors**, then select **Add MCP server**.
3. Choose the **Remote (HTTP)** transport, paste the address, and enter `patrimeter` as the ID and the display name.
4. Give your approval in Patrimeter.

By default, Lumo runs each action without asking you. If you allow it to change your data, set those actions to "Ask
human", in the Functions tab of the connector ([Proton help](https://proton.me/support/lumo-connectors)).

### Codex (OpenAI)

In a terminal; the browser opens for your approval:

```sh
codex mcp add patrimeter --url https://patrimeter.example.org/mcp
```

This setting also serves the ChatGPT desktop app and the Codex extension of your editor
([OpenAI documentation](https://learn.chatgpt.com/docs/extend/mcp)). With a personal token, add
`--bearer-token-env-var PATRIMETER_TOKEN` to the command.

### Other agents

Any MCP client that supports OAuth 2.1 or a bearer token works. The "AI agents" tab gives the examples below with the
address of your instance, to copy in one click.

The simplest is **approval in the browser** (OAuth): there is no token to copy, the agent opens Patrimeter's
authorization page. Otherwise, create a **personal token** and keep it in the `PATRIMETER_TOKEN` environment variable,
never in a shared file or in a Git repository: whoever holds it reads your data.

### Claude Code

With approval in the browser, then the `/mcp` command in Claude Code:

```sh
claude mcp add --transport http --scope user patrimeter https://patrimeter.example.org/mcp
```

With a personal token (it is then saved in the Claude Code configuration):

```sh
claude mcp add --transport http --scope user patrimeter https://patrimeter.example.org/mcp --header "Authorization: Bearer $PATRIMETER_TOKEN"
```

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
