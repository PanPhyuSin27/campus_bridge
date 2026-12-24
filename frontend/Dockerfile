# Build the Vue SPA. VITE_* values are baked in at build time — set them on the
# Railway service before deploying (Railway injects them into the Docker build).
FROM node:22-alpine AS build

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY . .

# Railway passes service Variables that match these ARG names as --build-arg.
# Set them on the service before the first deploy; change them → redeploy (rebuild).
ARG VITE_API_BASE_URL
ARG VITE_BROADCAST_AUTH_ENDPOINT
ARG VITE_REVERB_APP_KEY
ARG VITE_REVERB_HOST
ARG VITE_REVERB_PORT=443
ARG VITE_REVERB_SCHEME=https

ENV VITE_API_BASE_URL=$VITE_API_BASE_URL \
    VITE_BROADCAST_AUTH_ENDPOINT=$VITE_BROADCAST_AUTH_ENDPOINT \
    VITE_REVERB_APP_KEY=$VITE_REVERB_APP_KEY \
    VITE_REVERB_HOST=$VITE_REVERB_HOST \
    VITE_REVERB_PORT=$VITE_REVERB_PORT \
    VITE_REVERB_SCHEME=$VITE_REVERB_SCHEME

RUN test -n "$VITE_API_BASE_URL" || (echo 'VITE_API_BASE_URL is required at build time.' >&2; exit 1) \
    && npm run build-only

# Serve the static build. Port is injected at runtime via sed (not envsubst),
# so nginx variables like $uri are left intact.
FROM nginx:1.27-alpine

COPY docker/nginx.conf /etc/nginx/nginx.conf.template
COPY --from=build /app/dist /usr/share/nginx/html

ENV PORT=8080

EXPOSE 8080

CMD ["sh", "-c", "sed \"s/__PORT__/${PORT}/g\" /etc/nginx/nginx.conf.template > /etc/nginx/conf.d/default.conf && exec nginx -g 'daemon off;'"]
