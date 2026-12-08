---
description: Show every learned correction and guard rule, and what the guard stopped recently
---

Show the owner what limits you in this repository. Change nothing.

1. **Learned corrections:** read `.claude/memory/corrections.md` and list every rule under its heading, with its date.
2. **Guard rules:** read `.claude/hooks/rules/commands.tsv`, `paths.tsv` and `secrets.tsv`. Group them as "Blocked" and "Asks you first", and describe each one in plain words (what it stops and why), not as a regex.
3. **Recent guard activity:** if `.claude/logs/guard.log` exists, show the last 20 lines as a short table: time, blocked or asked, what was attempted, and which rule. Say if the log is missing (nothing has been stopped on this machine yet).
4. End with one line: to add a rule, use `/remember <correction>`.
