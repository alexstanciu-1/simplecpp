FROM ubuntu:24.04
COPY packages.txt /packages.txt
RUN apt-get update && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends $(cat /packages.txt)
COPY target-consume.sh /target-consume.sh
ENTRYPOINT ["/bin/bash", "/target-consume.sh"]
