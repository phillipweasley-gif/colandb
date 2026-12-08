#!/usr/bin/env bash
# Tests for the guard hooks. Run after changing any file in .claude/hooks/:
#   bash .claude/hooks/test-guards.sh
# Each case feeds a fake tool call to a hook and checks its decision:
# allow (exit 0, no output), ask (exit 0, permissionDecision "ask"), block (exit 2).
set -u
HOOKS="$(cd "$(dirname "$0")" && pwd)"
export CLAUDE_PROJECT_DIR="$(cd "$HOOKS/../.." && pwd)"
# Keep test runs out of the real log.
TMP_LOG_DIR=$(mktemp -d)
trap 'rm -rf "$TMP_LOG_DIR"' EXIT
pass=0 fail=0

run_hook() { # hook json -> prints decision
	local out code
	out=$(printf '%s' "$2" | LOG_OVERRIDE="$TMP_LOG_DIR" bash "$HOOKS/$1" 2>/dev/null)
	code=$?
	if [ "$code" = 2 ]; then echo block
	elif [ "$code" = 0 ] && printf '%s' "$out" | grep -q '"permissionDecision":"ask"'; then echo ask
	elif [ "$code" = 0 ] && [ -z "$out" ]; then echo allow
	else echo "error($code)"; fi
}

check() { # expected hook label json
	local got
	got=$(run_hook "$2" "$4")
	if [ "$got" = "$1" ]; then pass=$((pass + 1))
	else fail=$((fail + 1)); printf 'FAIL  %-6s expected %-5s got %-5s  %s\n' "$2" "$1" "$got" "$3"; fi
}

bash_cmd() { # expected command
	local json
	json=$(jq -nc --arg c "$2" '{tool_name:"Bash",tool_input:{command:$c}}')
	check "$1" guard-bash.sh "$2" "$json"
}
write_file() { # expected path content
	local json
	json=$(jq -nc --arg p "$CLAUDE_PROJECT_DIR/$2" --arg t "$3" '{tool_name:"Write",tool_input:{file_path:$p,content:$t}}')
	check "$1" guard-files.sh "Write $2" "$json"
}
edit_file() { # expected path new_string
	local json
	json=$(jq -nc --arg p "$CLAUDE_PROJECT_DIR/$2" --arg t "$3" '{tool_name:"Edit",tool_input:{file_path:$p,old_string:"x",new_string:$t}}')
	check "$1" guard-files.sh "Edit $2" "$json"
}

# Fake secrets, built in pieces so this file never contains a real-looking one.
GH_TOKEN_FAKE="gh""p_$(printf 'a%.0s' {1..36})"
TG_TOKEN_FAKE="123456789"":AA$(printf 'b%.0s' {1..33})"
BREVO_FAKE="xkey""sib-$(printf 'c%.0s' {1..40})"

# Everyday work is allowed.
bash_cmd allow 'php -l community-events-calendar/community-events-calendar.php'
bash_cmd allow 'bash tools/build-dist.sh'
bash_cmd allow 'git fetch origin && git switch -c fix-rsvp origin/main'
bash_cmd allow 'git push -u origin fix-rsvp'
bash_cmd allow 'git -c push.negotiate=true push -u origin claude-main-fix'
bash_cmd allow 'git push --follow-tags origin fix-rsvp'
bash_cmd allow 'rm -rf build/tmp'
bash_cmd allow 'rm -rf ./wp-test'
bash_cmd allow 'rm -f notes.txt'
bash_cmd allow 'curl -s https://colandb.com/events/'
bash_cmd allow 'curl -sI https://colandb.com/feed/'
bash_cmd allow 'curl -X POST http://localhost:8080/wp-json/cec/v1/intake -d @event.json'
bash_cmd allow 'gh release list'
bash_cmd allow 'gh pr create --base main --title "Fix RSVP"'
bash_cmd allow 'git log main --oneline'

# Blocked.
bash_cmd block 'rm -rf /'
bash_cmd block 'rm -rf ~'
bash_cmd block 'rm -rf .'
bash_cmd block 'rm -fr *'
bash_cmd block 'cd /tmp && rm -Rf $HOME/'
bash_cmd block 'git push --force origin fix-rsvp'
bash_cmd block 'git push -f origin fix-rsvp'
bash_cmd block 'git push origin +fix-rsvp'
bash_cmd block 'git push --force-with-lease'
bash_cmd block 'git push origin --delete old-branch'
bash_cmd block 'git push origin main'
bash_cmd block 'git push -u origin HEAD:main'
bash_cmd block 'gh release delete community-events-calendar-v1.53.1'
bash_cmd block 'curl -X POST https://colandb.com/wp-json/cec/v1/intake -d @e.json'
bash_cmd block 'curl https://colandb.com/wp-json/wp/v2/posts/5 --request DELETE'
bash_cmd block 'curl -d "title=Test" https://colandb.com/wp-json/wp/v2/posts'
bash_cmd block "git remote set-url origin https://$GH_TOKEN_FAKE@github.com/x/y"

# Ask the owner.
bash_cmd ask 'git reset --hard origin/main'
bash_cmd ask 'git clean -fd'
bash_cmd ask 'gh workflow run promote.yml -f plugin=community-events-calendar -f version=1.53.1'
bash_cmd ask 'gh release edit community-events-calendar-v1.53.1 --prerelease=false'
bash_cmd ask 'wp option get blogname --url=https://colandb.com'

# Files.
write_file allow 'community-events-calendar/includes/class-cec-rsvp.php' '<?php // fine'
write_file allow '.claude/memory/corrections.md' '- 2026-12-08: Use tabs in PHP.'
write_file block 'dist/community-events-calendar-1.53.1.zip' 'zip'
write_file block 'colandb-telegram-intake/config.php' "<?php define('TOKEN', '$TG_TOKEN_FAKE');"
edit_file block 'community-events-calendar/includes/class-cec-subscribers.php' "\$key = '$BREVO_FAKE';"
edit_file ask '.github/workflows/release.yml' 'name: x'
edit_file ask 'release-hold.txt' ''
edit_file ask '.claude/hooks/rules/commands.tsv' 'x'
edit_file ask '.claude/settings.json' '{}'

echo "guard tests: $pass passed, $fail failed"
[ "$fail" = 0 ]
