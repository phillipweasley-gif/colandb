# Repo guard hooks

Claude Code runs these before every shell command and file change in this
repository (wired up in `.claude/settings.json`). They turn the hard rules in
`CLAUDE.md` into checks that can't be forgotten.

| File | Job |
|---|---|
| `guard-bash.sh` | Checks each shell command against `rules/secrets.tsv`, then `rules/commands.tsv`. |
| `guard-files.sh` | Checks each Write/Edit path against `rules/paths.tsv` and the new text against `rules/secrets.tsv`. |
| `lib.sh` | Shared helpers: reading the tool call, matching rules, logging, the block/ask reply. |
| `rules/*.tsv` | The rules themselves. Each line: `level<TAB>regex<TAB>reason`. |
| `test-guards.sh` | Tests every rule. Run `bash .claude/hooks/test-guards.sh` after any change here. |

**Levels:** `block` refuses the call and tells Claude why. `ask` pauses and asks
the owner to approve that one call (used where the owner sometimes asks a
session to do it, such as promoting a release).

**Log:** every block and ask is written to `.claude/logs/guard.log` on the
machine where it happened (git-ignored). `/rules` shows the latest entries.

**Requirements:** bash and one JSON reader: `jq` (built into macOS 15 and
later), `python3` or `node`. With none of them the hooks let everything
through and log that they were skipped. The tests need `jq`.

**Not a security boundary.** These catch mistakes; they don't stop someone
who is deliberately working around them. Shell commands are matched as text,
so a rule can occasionally fire on a command that only mentions the pattern.
