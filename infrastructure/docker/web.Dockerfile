FROM node:24-alpine
WORKDIR /srv
ARG LOCAL_UID=1000
RUN if [ "$LOCAL_UID" != 1000 ]; then apk add --no-cache shadow && usermod -u "$LOCAL_UID" node; fi \
 && mkdir node_modules && chown node:node /srv node_modules /home/node
USER node
CMD ["npm","run","dev","--","--host","0.0.0.0"]
