---
description: Save a correction as a permanent rule for every future Claude session in this repo
argument-hint: <the correction, in your own words>
---

The owner is correcting you. Save it so no future session repeats the mistake.

Correction: $ARGUMENTS

If the correction above is empty, use the most recent correction the owner gave in this conversation, and quote it back before saving.

1. Read `.claude/memory/corrections.md`.
2. Write the rule as one line under the heading it fits: `- YYYY-MM-DD: <rule>. Why: <reason>.` Use today's date and the owner's own meaning; don't widen or soften it. If the owner gave no reason, write `Why: owner's instruction.`
3. If an existing line already covers this, or the correction changes it, edit that line instead of adding a new one. Never keep two lines that disagree.
4. If the correction also contradicts `CLAUDE.md`, don't edit `CLAUDE.md`. Save the rule, then tell the owner which CLAUDE.md line conflicts and ask whether to change it.
5. If the correction is "never run X" or "always ask before X" for a specific shell command, also add a row to `.claude/hooks/rules/commands.tsv` (`block` or `ask`, a `grep -E` pattern, the reason), add matching cases to `.claude/hooks/test-guards.sh`, and run `bash .claude/hooks/test-guards.sh` until it passes. Editing the rules asks the owner first; that is expected.
6. Commit only these files with the message `Remember: <short rule>`. If you are on `main`, first create a branch from `origin/main`. Push the branch and open a pull request to `main` (never push to `main`). Changes under `.claude/` need no plugin version bump.
7. Reply with the exact line you saved, which file, and the pull request link. Then apply the rule for the rest of this session.
