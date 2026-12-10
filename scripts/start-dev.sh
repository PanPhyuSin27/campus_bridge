#!/usr/bin/env bash
set -euo pipefail
if ! command -v node >/dev/null; then
    printf '%s\n' 'Install Node.js 22.18+ on the 22 line, or Node.js 24.12 or newer.' >&2
    exit 1
fi
exec node "$(dirname -- "${BASH_SOURCE[0]}")/start-dev.mjs" "$@"
