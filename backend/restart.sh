#!/usr/bin/env bash
set -euo pipefail

cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.."

compose=(docker compose)
if [[ -f env.docker ]]; then
    compose+=(--env-file env.docker)
fi

"${compose[@]}" config --quiet
"${compose[@]}" up -d --build --wait --wait-timeout 120
"${compose[@]}" ps
