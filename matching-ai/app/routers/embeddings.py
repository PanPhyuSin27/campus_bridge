from hmac import compare_digest
import logging

import anyio
from fastapi import APIRouter, HTTPException, Request
from pydantic import ValidationError
from starlette.requests import ClientDisconnect

from ..schemas import EmbedRequest, EmbedResponse

router = APIRouter(prefix="/v1")
logger = logging.getLogger(__name__)


def reject(status: int, code: str, message: str, headers: dict | None = None) -> HTTPException:
    return HTTPException(status, detail={"code": code, "message": message}, headers=headers)


async def read_texts(request: Request, max_bytes: int, max_batch: int, max_chars: int) -> list[str]:
    if request.headers.get("content-type", "").partition(";")[0].strip().lower() != "application/json":
        raise reject(415, "expected_json", "Content-Type must be application/json.")
    try:
        declared_size = int(request.headers.get("content-length", "0"))
    except ValueError:
        raise reject(400, "invalid_content_length", "Invalid Content-Length.") from None
    if declared_size < 0:
        raise reject(400, "invalid_content_length", "Invalid Content-Length.")
    if declared_size > max_bytes:
        raise reject(413, "body_too_large", f"JSON body exceeds {max_bytes} bytes.")
    body = bytearray()
    async for chunk in request.stream():
        if len(body) + len(chunk) > max_bytes:
            raise reject(413, "body_too_large", f"JSON body exceeds {max_bytes} bytes.")
        body.extend(chunk)
    try:
        payload = EmbedRequest.model_validate_json(body, strict=True)
    except ValidationError:
        raise reject(422, "invalid_texts", "Provide a JSON object containing a texts array of strings.") from None
    if len(payload.texts) > max_batch:
        raise reject(413, "batch_too_large", f"Send at most {max_batch} texts per request.")
    if not payload.texts or any(not text.strip() or len(text) > max_chars for text in payload.texts):
        raise reject(422, "invalid_texts", f"Provide non-blank texts of at most {max_chars} characters.")
    return payload.texts


@router.post("/embeddings", response_model=EmbedResponse)
async def embeddings(request: Request) -> EmbedResponse:
    state = request.app.state
    settings = state.settings
    if settings.api_token:
        scheme, _, supplied = request.headers.get("authorization", "").partition(" ")
        if scheme.lower() != "bearer" or not compare_digest(supplied.encode(), settings.api_token.encode()):
            raise reject(401, "unauthorized", "A valid service token is required.", {"WWW-Authenticate": "Bearer"})
    service = state.embedding_service
    if service is None:
        raise reject(503, "model_not_ready", "The embedding model is unavailable.")
    try:
        state.requests.acquire_nowait()
    except anyio.WouldBlock:
        raise reject(429, "busy", "The inference service is busy. Retry later.", {"Retry-After": "1"}) from None

    try:
        try:
            with anyio.fail_after(5):
                texts = await read_texts(request, settings.max_body_bytes, settings.max_batch, settings.max_text_chars)
        except TimeoutError:
            raise reject(408, "request_timeout", "Request body did not arrive in time.") from None
        except ClientDisconnect:
            raise reject(400, "request_incomplete", "Request body was incomplete.") from None
        try:
            vectors = await anyio.to_thread.run_sync(service.embed, texts)
        except Exception as exc:
            logger.warning("Embedding inference failed (%s)", type(exc).__name__)
            raise reject(503, "inference_failed", "Embedding inference failed.") from None
        return EmbedResponse(**service.spec.metadata(), embeddings=vectors)
    finally:
        state.requests.release()
