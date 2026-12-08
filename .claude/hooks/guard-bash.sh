#!/usr/bin/env bash
# PreToolUse hook for Bash: checks each shell command against
# .claude/hooks/rules/commands.tsv before Claude Code runs it.
source "$(dirname "$0")/lib.sh"

INPUT=$(cat)
if ! COMMAND=$(json_field "$INPUT" '.tool_input.command'); then
	guard_log "skipped" "Bash" "no JSON parser (install jq)" ""
	exit 0
fi
[ -n "$COMMAND" ] || exit 0

# Secrets first (e.g. a token in a git remote URL), so a command that
# carries a secret is never copied into the log.
match_rules "$RULES_DIR/secrets.tsv" "$COMMAND" "Bash" "(command contained a secret)"
match_rules "$RULES_DIR/commands.tsv" "$COMMAND" "Bash" "$COMMAND"
exit 0
