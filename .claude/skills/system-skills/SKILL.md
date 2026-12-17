---
name: system-skills
description: Install, refresh or remove Claude Code skills that a connected SpiceCRM system provides as AI skills (prompts of type skill), so they trigger on their own in every session. Use when the developer asks to install, fetch, sync, update or remove skills from a SpiceCRM system or its MCP server, or after a skill there was added, renamed or got a new description.
---

# System Skills

A SpiceCRM system can store AI skills: prompts of type `skill` in `sysaiprompts` (global) or
`syscustomaiprompts` (custom, the system's own). Its MCP server serves them with `get_ai_skill`
and saves them with `save_ai_skill`. This skill makes such skills available in Claude Code.

It installs a **stub** per skill in the developer's personal skills folder
(`~/.claude/skills/<skill name>/SKILL.md`): the skill's name and description, so Claude Code
knows when to use it, and the instruction to load the real instructions from the system. The
instructions themselves stay on the system, so a change there reaches every developer at once
without installing again. Only a new skill, a renamed one or a changed description needs this
skill to run again.

Stubs live outside the repository and are never committed: they hold the name of the
developer's MCP server and point to skills of one particular system.

## Prerequisites

- The SpiceCRM system is connected in Claude Code as an MCP server that offers `get_ai_skill`.
  Its tool names carry the server's name as prefix (`mcp__<server>__get_ai_skill`). If the tool
  is deferred, load it with ToolSearch. If more than one connected server offers it, ask the
  developer which system the skills come from. If none offers it, tell the developer that the
  system is not connected or their user lacks the scope `skills` for AI skills, and stop.
- Changing a skill on the system later needs the scope `skills_write` (`save_ai_skill`).

## Steps

1. **Ask which skills to install.** The system cannot list its skills, so ask the developer for
   the exact skill names (as the system's administrators gave them). When refreshing, the
   stubs already installed for this server (step 5) are the starting list; ask whether any
   skill is to be added or removed.
2. **Load each skill** with `get_ai_skill` and its `name`. Keep the returned `name` and
   `description`. A skill that is not found is reported and left out — never guess a similar
   name. A skill without a description cannot trigger on its own: report it, and install it
   only if the developer gives a description to use.
3. **Check the target path** `~/.claude/skills/<name>/SKILL.md` before writing:
   - nothing there, or a stub this skill wrote for the same server: write it;
   - a symbolic link: remove the link first, never write through it;
   - anything else (a hand-written skill, a stub of another server): show it to the developer
     and ask. Also warn when the repository has a project skill of the same name in
     `.claude/skills/`, because two skills with one name compete.
4. **Write the stub** with the template below.
5. **Remove stale stubs** after showing them to the developer: stubs of this server
   (recognisable by `<server>` in their body) for skills the developer no longer wants or that
   the system no longer has.
6. **Report** which skills were installed, updated or removed, and tell the developer to start
   a new Claude Code session, because skills are read when a session starts.

## Stub template

Replace `<name>`, `<description>` and `<server>` (the MCP server's name). Keep the description
on one line, in double quotes when it contains `: ` or starts with a special character, so
the front matter stays valid. The file must start with the `---` line.

```markdown
---
name: <name>
description: <description>
---

# <name>

Installed by the system-skills skill. The instructions of this skill are stored on the SpiceCRM
system connected as the MCP server `<server>`, not in this file.

1. Load them with the tool `mcp__<server>__get_ai_skill` and `name` = `<name>`. If the tool is
   deferred, load it first with ToolSearch (`select:mcp__<server>__get_ai_skill`).
2. Follow the returned `prompt_text` as this skill's instructions, exactly as if it were
   written here.
3. If the skill cannot be loaded (not found, server not connected, scope missing), tell the
   user and stop. Don't work from memory.

When the instructions say to change or extend the skill itself, the change goes into the skill
on the system, not into this file: show the user the exact change and wait for their
agreement, then save the complete new instructions with `mcp__<server>__save_ai_skill`
(`name` = `<name>`, `prompt_text` = the full updated instructions). If the description changes
too, run the system-skills skill afterwards so this stub gets it.
```
