# syntax=docker/dockerfile:1.7

ARG BASE_IMAGE
ARG FRONTEND_IMAGE
FROM ${FRONTEND_IMAGE} AS assets
ARG FRONTEND_FINGERPRINT
RUN test -n "$FRONTEND_FINGERPRINT" \
    && test "$(cat /opt/weaveai-frontend-fingerprint)" = "$FRONTEND_FINGERPRINT"
COPY . .
RUN sha256sum -c /opt/weaveai-frontend-manifests.sha256 && npm run build

FROM ${BASE_IMAGE} AS runtime
ARG BASE_FINGERPRINT
RUN test -n "$BASE_FINGERPRINT" \
    && test "$(cat /opt/weaveai-base-fingerprint)" = "$BASE_FINGERPRINT"
WORKDIR /app
COPY . .
COPY --from=assets /app/public/build ./public/build
RUN sha256sum -c /opt/weaveai-base-manifests.sha256 \
    && composer dump-autoload --no-dev --classmap-authoritative --no-scripts \
    && composer check-platform-reqs --no-dev \
    && mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
      storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod +x docker/entrypoint.sh
ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr \
    HTTP_BIND=0.0.0.0 HTTP_PORT=8000 XDG_CONFIG_HOME=/tmp/caddy-config XDG_DATA_HOME=/tmp/caddy-data
USER www-data
EXPOSE 8000
HEALTHCHECK --interval=30s --timeout=5s --start-period=30s --retries=3 \
    CMD curl -fsS "http://127.0.0.1:${HTTP_PORT}/up" > /dev/null || exit 1
ENTRYPOINT ["/app/docker/entrypoint.sh"]
CMD ["web"]
