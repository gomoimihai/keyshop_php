# Debian, because the test server is not published for Alpine on ARM.
FROM debian:trixie-slim

ARG TARGETARCH
ARG VERSION=1.42.0
ADD https://github.com/temporalio/sdk-java/releases/download/v${VERSION}/temporal-test-server_${VERSION}_linux_${TARGETARCH}.tar.gz /tmp/server.tar.gz
RUN tar -xzf /tmp/server.tar.gz -C /tmp \
    && mv /tmp/temporal-test-server_*/temporal-test-server /usr/local/bin/ \
    && rm -r /tmp/*

USER nobody
CMD ["temporal-test-server", "7233", "--enable-time-skipping"]
