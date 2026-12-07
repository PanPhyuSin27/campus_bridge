#!/usr/bin/env bash
set -euo pipefail

cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../matching-ai"
if [[ ! -x .venv/bin/python ]]; then
    printf '%s\n' 'Run scripts/setup-ai.sh to prepare the AI service.' >&2
    exit 1
fi
exec .venv/bin/python -m app
