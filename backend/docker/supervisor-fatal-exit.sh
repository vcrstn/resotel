#!/bin/sh
set -eu

# Supervisor eventlistener protocol:
# Terminate supervisord if any critical managed process enters FATAL state so
# the container exits instead of staying up in a degraded/falsely healthy state.
while true; do
    printf 'READY\n'

    if ! IFS= read -r header; then
        exit 0
    fi

    # Extract payload length from header ("... len:NN")
    payload_len=0
    for token in $header; do
        case "$token" in
            len:*)
                payload_len="${token#len:}"
                ;;
        esac
    done

    payload=""
    if [ "$payload_len" -gt 0 ] 2>/dev/null; then
        payload="$(dd bs=1 count="$payload_len" 2>/dev/null || true)"
    fi

    printf 'RESULT 2\nOK'

    printf 'FATAL: Supervised process failed fatally (%s); stopping container.\n' "$payload" >&2

    if [ -f /tmp/supervisord.pid ]; then
        kill -TERM "$(cat /tmp/supervisord.pid)" 2>/dev/null || true
    else
        kill -TERM 1 2>/dev/null || true
    fi
done
