# Learned corrections

Rules the owner has taught Claude in this repository. CLAUDE.md imports this
file, so every Claude Code session starts with it. Follow every line.

Add to it with `/remember <correction>` (see `.claude/commands/remember.md`).
One rule per line: `- YYYY-MM-DD: <rule>. Why: <reason>.` When a new
correction changes an old rule, edit the old line instead of adding a second one.

## Building plugins

- 2026-12-08: Every WordPress plugin we build includes a built-in error log the owner can read in wp-admin under that plugin's own menu. Why: the owner troubleshoots from the admin backend, not server logs.
- 2026-12-08: Separation of concerns: each job gets its own file, class or module. Don't grow one file to do several jobs. Why: the owner's standing rule for everything we build.
- 2026-12-08: No shortcuts. When a build-out is done, audit it against the request and say plainly anything that was cut short. Why: the owner's standing rule.

## Testing and releasing

## Live site (colandb.com)

## Working with the owner

- 2026-12-08: Look up and verify a tool, library or resource before recommending it. Why: the owner's standing rule.
