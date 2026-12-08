#!/usr/bin/env bash
# Shared helpers for the repository's Claude Code guard hooks.
# Sourced by guard-bash.sh and guard-files.sh; not run on its own.
#
# A hook gets the tool call as JSON on stdin. These helpers read one field
# from it, look up rules in .claude/hooks/rules/*.tsv, and log every
# decision to .claude/logs/guard.log (git-ignored, local to each machine).

GUARD_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="${CLAUDE_PROJECT_DIR:-$(cd "$GUARD_DIR/../.." && pwd)}"
RULES_DIR="$GUARD_DIR/rules"
LOG_FILE="${LOG_OVERRIDE:-$PROJECT_DIR/.claude/logs}/guard.log" # LOG_OVERRIDE: tests only

# json_field <json> <jq path>   e.g. json_field "$INPUT" '.tool_input.command'
# Uses jq (built into macOS 15+), then python3, then node.
# Prints nothing if the field is missing; returns 3 if no parser exists.
json_field() {
	local json="$1" path="$2"
	if command -v jq >/dev/null 2>&1; then
		printf '%s' "$json" | jq -r "$path // empty"
	elif command -v python3 >/dev/null 2>&1; then
		printf '%s' "$json" | python3 -c '
import json, sys
data = json.load(sys.stdin)
for key in sys.argv[1].lstrip(".").split("."):
    data = data.get(key) if isinstance(data, dict) else None
print("" if data is None else data, end="")' "$path"
	elif command -v node >/dev/null 2>&1; then
		printf '%s' "$json" | node -e '
let s = ""; process.stdin.on("data", c => s += c).on("end", () => {
  let d = JSON.parse(s);
  for (const k of process.argv[1].replace(/^\./, "").split(".")) d = d && typeof d === "object" ? d[k] : undefined;
  process.stdout.write(d == null ? "" : String(d));
});' "$path"
	else
		return 3
	fi
}

# guard_log <decision> <tool> <rule reason> <subject>
guard_log() {
	mkdir -p "$(dirname "$LOG_FILE")" 2>/dev/null || return 0
	local subject
	subject=$(printf '%s' "$4" | tr '\n\t' '  ' | cut -c1-200)
	printf '%s\t%s\t%s\t%s\t%s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$1" "$2" "$3" "$subject" >>"$LOG_FILE" 2>/dev/null || true
}

# json_escape <text>  -> text safe inside a JSON string
json_escape() {
	printf '%s' "$1" | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g' | tr '\n\t' '  '
}

# decide <level> <reason> <tool> <subject>
# block: exit 2, Claude Code refuses the call and shows the reason to Claude.
# ask:   Claude Code stops and asks the owner to approve this one call.
decide() {
	local level="$1" reason="$2" tool="$3" subject="$4"
	guard_log "$level" "$tool" "$reason" "$subject"
	case "$level" in
	block)
		printf 'Blocked by the colandb repo guard: %s\n(Rule list: .claude/hooks/rules/. If the owner wants this done, ask them to do it themselves or to change the rule.)\n' "$reason" >&2
		exit 2
		;;
	ask)
		printf '{"hookSpecificOutput":{"hookEventName":"PreToolUse","permissionDecision":"ask","permissionDecisionReason":"colandb repo guard: %s"}}\n' "$(json_escape "$reason")"
		exit 0
		;;
	esac
}

# match_rules <rules file> <text> <tool> <subject>
# Rules file: one rule per line, tab-separated: level, extended regex, reason.
# Lines starting with # and blank lines are ignored. First match wins.
match_rules() {
	local file="$1" text="$2" tool="$3" subject="$4" level regex reason
	[ -f "$file" ] || return 0
	while IFS=$'\t' read -r level regex reason || [ -n "$level" ]; do
		case "$level" in '' | '#'*) continue ;; esac
		if printf '%s\n' "$text" | grep -Eq -- "$regex"; then
			decide "$level" "$reason" "$tool" "$subject"
		fi
	done <"$file"
}
