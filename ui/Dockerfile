# The build context is the project folder: "Show code" includes the real PHP files.
FROM node:24-alpine AS source
WORKDIR /app/ui
COPY ui/package.json ui/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY ui ./
COPY src ../src
COPY config/packages/messenger.yaml ../config/packages/

# Lint, types and unit tests. "make ui-check" builds only up to here.
FROM source AS check
RUN npm run check

FROM source AS build
RUN npm run build

FROM mcr.microsoft.com/playwright:v1.66.1-noble AS e2e
WORKDIR /app/ui
COPY ui/package.json ui/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY ui ./
CMD ["npx", "playwright", "test"]

FROM nginx:stable-alpine
COPY ui/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /app/ui/dist /usr/share/nginx/html
