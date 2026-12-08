#!/usr/bin/env bash
# PreToolUse hook for Write, Edit and MultiEdit: checks the file path
# against .claude/hooks/rules/paths.tsv and the new text against
# .claude/hooks/rules/secrets.tsv before Claude Code changes a file.
source "$(dirname "$0")/lib.sh"

INPUT=$(cat)
TOOL=$(json_field "$INPUT" '.tool_name') || {
	guard_log "skipped" "file" "no JSON parser (install jq)" ""
	exit 0
}
FILE=$(json_field "$INPUT" '.tool_input.file_path')
[ -n "$FILE" ] || exit 0

# Compare paths relative to the repository root.
REL="${FILE#"$PROJECT_DIR"/}"
match_rules "$RULES_DIR/paths.tsv" "$REL" "$TOOL" "$REL"

# New text: Write sends content, Edit sends new_string, MultiEdit sends edits[].
if command -v jq >/dev/null 2>&1; then
	NEW_TEXT=$(printf '%s' "$INPUT" | jq -r '[.tool_input.content, .tool_input.new_string, (.tool_input.edits // [] | .[].new_string)] | map(select(. != null)) | join("\n")')
else
	NEW_TEXT="$(json_field "$INPUT" '.tool_input.content')
$(json_field "$INPUT" '.tool_input.new_string')"
fi
match_rules "$RULES_DIR/secrets.tsv" "$NEW_TEXT" "$TOOL" "$REL (secret in new text)"
exit 0
