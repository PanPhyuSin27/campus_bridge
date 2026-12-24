# Python 3.12 is required (see app/__main__.py). The INT8 ONNX graph needs ~1 GiB RAM.
FROM python:3.12-slim-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends libgomp1 \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

COPY requirements.txt requirements-common.lock requirements-ubuntu.lock ./
RUN pip install --no-cache-dir -r requirements-ubuntu.lock

COPY app ./app
COPY scripts ./scripts

# Bake the pinned MiniLM ONNX graph + tokenizer into the image so startup can stay offline.
ENV HF_HOME=/app/hf-cache \
    TOKENIZERS_PARALLELISM=false
RUN python -m scripts.download_model

ENV MATCHING_AI_HOST=0.0.0.0 \
    HF_HUB_OFFLINE=1

EXPOSE 8001

# Railway injects PORT; this service reads MATCHING_AI_PORT (and requires a token off-loopback).
CMD ["sh", "-c", "export MATCHING_AI_PORT=${PORT:-8001}; exec python -m app"]
