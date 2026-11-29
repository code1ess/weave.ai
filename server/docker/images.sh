#!/usr/bin/env bash
# Shared by both builders. Hashes deliberately exclude application source.
PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BASE_FINGERPRINT="$(cd "$PROJECT_DIR" && sha256sum docker/base.Dockerfile composer.json composer.lock | sha256sum | cut -d ' ' -f 1)"
FRONTEND_FINGERPRINT="$(cd "$PROJECT_DIR" && sha256sum docker/base.Dockerfile package.json package-lock.json | sha256sum | cut -d ' ' -f 1)"
BASE_IMAGE="${BASE_IMAGE_REPOSITORY:-weaveai/php-base}:deps-${BASE_FINGERPRINT}"
FRONTEND_IMAGE="${FRONTEND_IMAGE_REPOSITORY:-weaveai/frontend-base}:deps-${FRONTEND_FINGERPRINT}"
export DOCKER_BUILDKIT=1
