#!/bin/sh
# Local suppression manager. Listens only on this computer.
cd "$(dirname "$0")/.." || exit 1
export APP_PATH="$(pwd)"
exec php -d max_execution_time=120 -S 127.0.0.1:8775 -t tools/suppressions
