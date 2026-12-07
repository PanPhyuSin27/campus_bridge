#!/usr/bin/env bash
set -euo pipefail

cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../matching-ai"
if [[ ! -x .venv/bin/python ]]; then
    if ! command -v python3.12 >/dev/null; then
        printf '%s\n' 'Install Python 3.12 with venv support, then run scripts/setup-ai.sh again.' >&2
        exit 1
    fi
    python3.12 -m venv .venv
fi

if ! .venv/bin/python -c 'import sys; sys.exit(sys.version_info[:2] != (3, 12))'; then
    printf '%s\n' 'matching-ai/.venv needs Python 3.12. Move that environment aside and rerun setup.' >&2
    exit 1
fi
.venv/bin/python -m pip --disable-pip-version-check install --only-binary=:all: -r requirements-ubuntu.lock
.venv/bin/python -m scripts.download_model
