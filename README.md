# Werkbank

![License: GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)
![Version 0.12.1](https://img.shields.io/badge/version-0.12.1-informational)
![WordPress 6.2+](https://img.shields.io/badge/WordPress-6.2%2B-21759b?logo=wordpress&logoColor=white)
![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777bb4?logo=php&logoColor=white)
![Node 18+](https://img.shields.io/badge/Node.js-18%2B-5fa04e?logo=nodedotjs&logoColor=white)
![MCP](https://img.shields.io/badge/protocol-MCP-121416)
![Status: early](https://img.shields.io/badge/status-early-orange)

**Temporary access for Claude to rebuild a WordPress site. Install, work, lock, remove.**

A small WordPress plugin that speaks [MCP](https://modelcontextprotocol.io), plus a local hub for many sites. No build step, no service, no account. Built by [pxl.systems](https://pxl.systems). Deutsch: [README.de.md](README.de.md)

![The Werkbank page in WordPress: access status, a draft waiting for approval and the change journal](docs/werkbank-en.png)

> **Early version (0.12.1).** Developed and tried on a local test site (WordPress 7.2, PHP 8.2), not yet on customer sites. The admin page is in English or German; the tool descriptions are in German.

## What you can ask

- "Rebuild the home page of example.com as a draft and show me how it looks on a phone."
- "Change the opening hours in the footer."
- "Which of my sites have plugin updates waiting?"
- "Undo the last change."

## How it keeps you in control

- A key expires after 1 to 14 days. Only its hash is stored.
- Changes go live directly, or wait until a person approves them.
- Content and settings changes are journalled and can be undone, by Claude or on the admin page.
- One click locks the access. Deleting the plugin removes key and journal.

## What it can do

51 tools:

| Area | Tools |
|---|---|
| Pages and posts | `list_content`, `find_text`, `get_content`, `create_content`, `create_draft_copy`, `update_content`, `set_front_page`, `go_live`, `request_approval` |
| Design | `get_design`, `set_global_styles`, `set_page_css`, `get_css`, `set_css`, `list_templates`, `get_template`, `set_template`, `get_pattern`, `get_theme_mods`, `set_theme_mod`, `preview_link` |
| Page builders | `page_outline`, `element_change` |
| Menus and media | `list_menus`, `create_menu`, `update_menu_item`, `list_media`, `import_media`, `upload_ticket`, `set_alt_text` |
| Content types | `list_types`, `save_post_type`, `save_taxonomy`, `remove_type`, `list_terms`, `save_term`, `set_terms` |
| Site and plugins | `site_info`, `list_options`, `get_option`, `set_option`, `plugin_action`, `list_abilities`, `run_ability`, `rest_get` |
| Search rankings | `seo_snapshot`, `seo_compare`, `redirects` |
| Journal and handover | `list_changes`, `undo`, `report_summary` |
| Before updates | `update_check` |

The admin page also builds a **handover report** for your customer: what was done, the before and after comparison, every change, and whether access is locked. Print it or save it as PDF before you delete the plugin.

The hub adds `list_sites`. Preview links work for one hour without a login.

Page builders: Elementor (tried with 4.4.4, classic widgets), Divi 4 and 5, WPBakery, Bricks (edit only) and blocks. Divi, WPBakery and Bricks are only tested against their data format, not a real installation.

## Requirements

- WordPress 6.2 or newer, PHP 7.4 or newer (the declared minimum, older versions than the tested ones are untried)
- `list_abilities` and `run_ability` need the WordPress Abilities API (6.9 or newer)
- Node.js 18 or newer and [Claude Code](https://claude.com/claude-code) or another MCP client

## Quick start

Back up the site first.

**1. WordPress.** Download [werkbank.zip](https://github.com/iamsaad82/werkbank/releases/latest/download/werkbank.zip), upload it under Plugins → Add new → Upload, activate. Take exactly this file: WordPress rejects GitHub's “Source code (zip)” and “Download ZIP” with “no valid header”.

Later versions show up under Plugins like any other update (from 0.12.0): the site asks the GitHub releases of this repository, at `api.github.com`, and you click “update now”.

**2. Claude.** Once per computer:

- **Claude Desktop:** download [werkbank.mcpb](https://github.com/iamsaad82/werkbank/releases/latest/download/werkbank.mcpb) and double-click it.
- **Claude Code:** `npm install -g github:iamsaad82/werkbank && werkbank setup`

**3. Connect.** Tell Claude: *“Connect example.com to Werkbank.”* Your browser opens the site, you click **Allow**. No key to copy.

When done, lock the access and delete the plugin.

In a terminal, `werkbank connect example.com` does the same, `werkbank check` lists all sites with updates and expiry, `werkbank remove example.com` forgets one. If the browser is on another computer than Claude, create a key under Tools → Werkbank and use `werkbank add example.com`. Keys are stored in `~/.config/werkbank/sites.json` (mode 600).

## Limits, read before use

- **The key works like an administrator login.** Werkbank never executes PHP sent to it and writes no arbitrary files, but content may contain scripts, and abilities of other plugins may do more.
- Installing new plugins is off unless you allow it when creating the key.
- Non-public content types (orders, form entries, code snippets) are blocked. There are no tools for users or passwords.
- Plugin installs and updates cannot be undone, and neither can abilities.
- Secrets in settings are hidden by name. This is not complete.
- CSS, menus, templates and theme settings take effect immediately, in review mode too.
- Site content reaches the AI service you connect. For customer sites, check your data protection agreements first.

## Development

`./build.sh` builds the two downloads into `dist/`.

The hub ships a fixed tool list in `hub/tools.json`, so a compromised site cannot change what the assistant reads. After changing tools, regenerate the file from `tools/list` of your own test site. Security reports: see [SECURITY.md](SECURITY.md).

## Licence

GPL-2.0-or-later, see [LICENSE](LICENSE). The fonts in `werkbank/assets/` are under the SIL Open Font License. No warranty.

Not affiliated with WordPress or Anthropic.
