FROM node:24-alpine AS build
WORKDIR /app
RUN npm install -g pnpm@12.9.1
COPY ./Presentation/package.json ./Presentation/pnpm-lock.yaml ./
COPY ./Presentation/pnpm-workspace.yaml ./
RUN pnpm install --frozen-lockfile
COPY ./Presentation/ ./
RUN pnpm run build

FROM nginx:stable-alpine
COPY ./Presentation/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /app/dist/presentation/browser/ /usr/share/nginx/html/
EXPOSE 80

