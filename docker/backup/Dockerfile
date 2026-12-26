FROM postgres:18-alpine
RUN apk add --no-cache openssl rclone
COPY backup.sh restore.sh loop.sh /usr/local/bin/
RUN chmod +x /usr/local/bin/*.sh
ENTRYPOINT []
CMD ["loop.sh"]
