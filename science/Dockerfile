# The worker of the citizen science pipeline, see README-tudomany.md. Everything comes from Debian's packages
# (astrometry.net and the Python libraries of the same release), no pip. ca-certificates: the HTTPS catalogue queries
# (VizieR) of Műhely / Változócsillagok.
FROM debian:bookworm-slim

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        astrometry.net \
        python3 python3-numpy python3-astropy python3-pil python3-psycopg2 \
        python3-scipy python3-skimage python3-photutils \
        tini \
        ca-certificates \
    && rm -rf /var/lib/apt/lists/* \
    && dpkg-query -W -f='${Version}' astrometry.net > /solver-version

RUN useradd --system --create-home --uid 10001 science
WORKDIR /app
COPY astrometry.cfg /app/astrometry.cfg
COPY worker /app/worker

USER science
ENV PYTHONUNBUFFERED=1
# tini passes SIGTERM on and reaps the children of solve-field
ENTRYPOINT ["/usr/bin/tini", "--"]
CMD ["python3", "-m", "worker"]
