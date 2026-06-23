#!/usr/bin/env bash
#
# PreToolUse(Bash) guardrail: block destructive git operations before they run.
# Reads the tool-call JSON on stdin; we just scan the raw payload for the
# command string, so there's no `jq` dependency (keeps it portable on the
# Windows/WSL host where Claude Code actually runs the hook).
#
# Exit 2 + message on stderr => Claude is told the command is blocked.

INPUT=$(cat)

# Patterns we refuse to run. These rewrite history, throw away work, or push.
DANGEROUS_PATTERNS=(
  "git push"
  "push --force"
  "git reset --hard"
  "reset --hard"
  "git clean -f"
  "git clean -fd"
  "git branch -D"
  "git checkout \."
  "git restore \."
  "git commit --amend"
  "git rebase"
)

for pattern in "${DANGEROUS_PATTERNS[@]}"; do
  if printf '%s' "$INPUT" | grep -qE "$pattern"; then
    echo "BLOCKED: command matches dangerous git pattern '$pattern'." >&2
    echo "Pushing, rewriting history, or discarding work is reserved for the user." >&2
    echo "Stage and commit if asked, but stop here and let the human run this one." >&2
    exit 2
  fi
done

exit 0
