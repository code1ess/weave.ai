#!/usr/bin/env bash
set -euo pipefail
source "$(dirname "${BASH_SOURCE[0]}")/images.sh"

build_base() {
  local image="$1" target="$2" fingerprint="$3" argument="$4" label="$5"
  if ! docker image inspect "$image" >/dev/null 2>&1; then
    # Reuse a registry image when present; first builds may be local-only.
    docker pull "$image" >/dev/null 2>&1 || true
  fi
  if docker image inspect "$image" >/dev/null 2>&1; then
    local actual
    actual="$(docker image inspect --format "{{ index .Config.Labels \"$label\" }}" "$image")"
    if [ "$actual" != "$fingerprint" ]; then
      echo "Dependency fingerprint mismatch: $image" >&2
      exit 1
    fi
    echo "Reusing $image"
  else
    docker build --file "$PROJECT_DIR/docker/base.Dockerfile" --target "$target" \
      --build-arg "$argument=$fingerprint" --tag "$image" "$PROJECT_DIR"
  fi
  if [ "${PUSH_IMAGES:-0}" = 1 ]; then docker push "$image"; fi
}

docker info >/dev/null
build_base "$BASE_IMAGE" runtime "$BASE_FINGERPRINT" BASE_FINGERPRINT io.weaveai.base-fingerprint
build_base "$FRONTEND_IMAGE" frontend "$FRONTEND_FINGERPRINT" FRONTEND_FINGERPRINT io.weaveai.frontend-fingerprint
