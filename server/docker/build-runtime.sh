#!/usr/bin/env bash
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/images.sh"
bash "$PROJECT_DIR/docker/build-base.sh"
docker build --file "$PROJECT_DIR/Dockerfile" \
  --build-arg "BASE_IMAGE=$BASE_IMAGE" --build-arg "BASE_FINGERPRINT=$BASE_FINGERPRINT" \
  --build-arg "FRONTEND_IMAGE=$FRONTEND_IMAGE" --build-arg "FRONTEND_FINGERPRINT=$FRONTEND_FINGERPRINT" \
  --tag "${RUNTIME_IMAGE:-weaveai/web:local}" "$PROJECT_DIR"
if [ "${PUSH_IMAGES:-0}" = 1 ]; then docker push "${RUNTIME_IMAGE:-weaveai/web:local}"; fi
