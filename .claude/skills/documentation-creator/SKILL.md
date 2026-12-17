---
name: documentation-creator
description: Create or update a documentation record — a help page, user guide, admin guide, knowledge document, article or any other record with an HTML body — in a module of a SpiceCRM system that the user names, through the system's MCP server, including screenshots embedded as inline images. Use when the user asks to write, create, adjust or extend documentation, a docs page or a record's rich-text body, or to add screenshots to one.
---

# Documentation Creator

Writes documentation into a record of a SpiceCRM module and saves it through that system's MCP
server with the generic bean tools (`get_module_schema`, `get_module_beanname_`,
`get_module_beanname_beanid_`, `post_module_beanname_beanid_`). This skill names no module and
no field: the module comes from the user, and every field comes from that module's definition.

## Prerequisites

- The SpiceCRM system that holds the documentation is connected in Claude Code as an MCP
  server. Its tool names carry the server's name as prefix (`mcp__<server>__<tool>`); that
  name is also passed to the upload script. If more than one connected server offers these
  tools, ask the user which one holds the documentation. If the tools are deferred, load them
  with ToolSearch. If no server offers them, tell the user and stop.
- `<system url>` below is the system's frontend URL: the MCP server's URL (in `~/.claude.json`)
  without its `/api/common/ai/mcp` path. Ask the user when that doesn't give a working link.

## 1. Settle the module

Take the module from the user's request: a module name, or a link
`<system url>/#/module/<module>/<id>`. When the user gives neither, ask which module the
documentation goes into — never pick one yourself. A link that does not name the module
(e.g. a custom route such as `#/docs/<id>`) is resolved by asking the user, or by trying the
modules the user mentioned with `get_module_beanname_beanid_`.

## 2. Read the module definition

Call `get_module_schema` for the module and work out the roles below from what it returns —
field names, `type`, `maxLength`, `required`, `enum` with its option descriptions, and the
link fields whose `format` is `dictionary::<Bean>`:

| Role | How to recognise it |
|---|---|
| Title | the `required` short text field shown as the record's name (usually `name`) |
| Body | a text field without `maxLength` that holds the page's HTML |
| Container | an id field relating to another module (a link with another bean in its `format`, plus a matching `…_id` / `…_name` pair), e.g. a book, a project or a category |
| Parent | an id field relating to the same module (a link with the module's own bean in its `format`), which makes the records a tree |
| Sequence | a number field ordering the records among their siblings |
| Status | an `enum` field; read its options to tell draft from published |
| Editor / format | an `enum` field choosing how the body is edited or rendered; pick the HTML / rich-text option |
| Other required fields | every other `required` field: it needs a value on create |

Not every module has every role. When the schema leaves a role ambiguous (two long text
fields, two enums that could be the status), look at an existing record of the module, and
if that does not settle it, ask the user. Never guess a field name the schema does not list.

## 3. Find the place

- **Existing record:** read it with `get_module_beanname_beanid_`, requesting only the
  fields you identified apart from the body.
- **New record:** list its future siblings with `get_module_beanname_` — filtered by the
  container and / or parent the user named, requesting only the title, parent, sequence,
  status and the other short fields, `limit` 200. For a new tree node pick the next free
  sequence value among its siblings.
- Never request the body field in a list — bodies with images run into megabytes.
- Values that should match the neighbours (a stylesheet, a category, an editor type, the
  container) are copied from the parent or a sibling, never invented.

## 4. Write the content

1. **Read one or two sibling records** for their style before writing (fetch them one by
   one; when a result is saved to a file because it is too large, read it with a script
   that replaces `base64,...` before printing).
2. **Learn the feature from the code**, not from memory: templates, labels and controllers
   of the feature in this repository. Use the English label texts the UI shows for buttons,
   dialogs and fields.
3. **Write the body** (see **HTML style**) into the session folder
   (`DevUtils/CR/<session folder>/`), as `<record title in kebab-case>.html`.
4. **Screenshots** (see **Screenshots**), referenced from the HTML with their local file
   name.

## 5. Save the record

- Without images: `post_module_beanname_beanid_` with the module, the record id (a new
  lowercase GUID for a new record: `uuidgen | tr '[:upper:]' '[:lower:]'`), the body field
  and the other fields from step 2.
- With images: run the script (see **Uploading with inline images**). Never put base64
  image data into an MCP call or read it into the conversation.
- When updating a record someone else may be editing, send the `date_modified` you just read
  so a concurrent change is detected.
- **Link it from its parent** when the parent lists its child topics (e.g. a "Topics in this
  section" list); update the parent the same way, with its `date_modified`.
- Report the record's link `<system url>/#/module/<module>/<id>`.

Documentation is published content: ask before deleting a record, and do not change records
other than the ones the user named, apart from the parent's topic list.

## HTML style

- Start with `<h1>` holding the record's title, then a short paragraph saying what the page
  covers.
- Sections are `<h2>`, steps are `<ol>`, options `<ul>`; UI element names in `<strong>`
  exactly as the UI labels them.
- Notes as `<blockquote><p><strong>Tip</strong></p><p>…</p></blockquote>` (or
  **Important**).
- Images as `<p><img src="01_user_menu.png" alt="…"></p>` directly after the step they show.
- Links to other records with their full URL:
  `<a href="<system url>/#/module/<module>/<id>"><u>→ Title</u></a>`. Never `#anchor`
  links — the app uses hash routing.
- Escape `<` and `>` in text as `&lt;` / `&gt;`.
- Follow the siblings where they differ from this list.
- Written for the documentation's audience: a user guide in functional language without
  class or function names; an admin guide may name config settings the admin has to set.

## Screenshots

Take them from the **local development app**, never from a production system with real
customer or user data:

1. Find the running dev server (the `serve` port in `angular.json`, or
   `lsof -nP -iTCP -sTCP:LISTEN` for the `node` process) and open it in the browser pane with
   `preview_start` and its `url`.
2. If it shows the login page, ask the user to sign in with a test user — never type
   credentials yourself.
3. Keep the pane's native size (`resize_window` preset `desktop`); a larger emulated viewport
   is scaled down and the screenshot loses detail.
4. Navigate to the screen, take a `screenshot`, then capture just the relevant area with
   `zoom` and its `region`. The tool result names the saved PNG file; copy it into the session
   folder with a numbered name (`01_user_menu.png`, `02_…`).
5. Only open and cancel dialogs. Never click a button that creates, changes or deletes
   something just to get a screenshot — describe that step in text instead.
6. Look at the saved file with the Read tool before using it.

## Uploading with inline images

`scripts/upload_document.py` (in this skill's folder) embeds every local `<img src>` of the
HTML as a `data:` URI and saves the record. It knows no module or field of its own: pass the
module, the body field and every other field you settled in step 2. The image data never
passes through Claude. Run it in isolated mode from the repository root:

```bash
python3 -I .claude/skills/documentation-creator/scripts/upload_document.py \
    --mcp-server <server name> --module <module> --body-field <body field> \
    <record id> <path to body.html> \
    --set <field>=<value> --set <field>=<value> --jpeg 60
```

- A new id creates the record — pass every required field and the values copied from the
  neighbours with `--set`. An existing id updates it, and only the fields given change.
- `--jpeg <quality>` converts PNG screenshots to JPEG (60 keeps UI text sharp at a quarter of
  the size; needs macOS `sips` or the Python package Pillow). `--dry-run` shows what would be
  sent. `--conflict-check` refuses the save when the record changed since the script read it.
- Connection: `--mcp-server` names the MCP server in `~/.claude.json` whose URL and
  `Authorization` header are reused. Alternatively set the environment variables
  `SPICECRM_API` (the system's REST base URL, ending in `/api`) and `SPICECRM_TOKEN` (an api
  key).
- It prints the embedded images and the saved values of the given fields, never the payload.
  Report its output; on a failure show the error and stop, do not fall back to sending the
  images through MCP.
- To change only the text later, edit the HTML file and run the script again with the same
  id — the images are embedded again from the files.
