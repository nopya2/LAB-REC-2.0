# Étape 1 : compilation du backoffice Angular.
FROM node:22-alpine AS build
WORKDIR /app
COPY backoffice/package.json backoffice/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY backoffice/ ./
RUN npx ng build --configuration production

# Étape 2 : Nginx sert le backoffice et relaie /api vers php-fpm.
FROM nginx:1.27-alpine
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=build /app/dist/backoffice/browser /srv/backoffice
# Guide utilisateur et APK, générés par docs/outils/site-aide.js.
COPY aide/ /srv/aide/
