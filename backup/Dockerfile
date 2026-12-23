FROM postgres:17-alpine
RUN apk add --no-cache age \
    && adduser -D -u 1000 radar \
    && install -d -o radar -m 700 /copias
COPY copiar.sh /usr/local/bin/copiar
COPY restaurar.sh /usr/local/bin/restaurar
COPY servicio.sh /usr/local/bin/servicio
RUN chmod 755 /usr/local/bin/copiar /usr/local/bin/restaurar /usr/local/bin/servicio
USER radar
ENTRYPOINT ["servicio"]
