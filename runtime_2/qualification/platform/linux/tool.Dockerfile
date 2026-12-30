FROM ubuntu:24.04
COPY packages.txt /packages.txt
RUN apt-get update && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends $(cat /packages.txt)
COPY wide /wide
COPY core_fixture /core_fixture
COPY workers.phs /workers.phs
COPY tool-test.sh /tool-test.sh
ENTRYPOINT ["/bin/bash", "/tool-test.sh"]
