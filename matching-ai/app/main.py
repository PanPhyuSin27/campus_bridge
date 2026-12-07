import asyncio
from collections.abc import Callable
from contextlib import asynccontextmanager
import logging

import anyio
from fastapi import FastAPI

from .config import Settings
from .routers import embeddings, health
from .services.cache_service import EmbeddingCache
from .services.embedding_service import EmbeddingService, Encoder
from .services.model_loader import MODEL, ModelFilesError, load_model

logger = logging.getLogger(__name__)


def create_app(
    settings: Settings | None = None, model_factory: Callable[[int], Encoder] = load_model,
) -> FastAPI:
    settings = settings or Settings.from_env()

    async def initialize(application: FastAPI) -> None:
        try:
            encoder = await anyio.to_thread.run_sync(model_factory, settings.threads)
            application.state.embedding_service = EmbeddingService(
                encoder, MODEL, EmbeddingCache(settings.cache_entries),
            )
            application.state.load_status = "ready"
            logger.info("Pinned embedding model loaded")
        except ModelFilesError as exc:
            application.state.load_status = "unavailable"
            logger.warning("%s", exc)
        except Exception as exc:
            application.state.load_status = "unavailable"
            logger.warning("Embedding model initialization failed (%s)", type(exc).__name__)

    @asynccontextmanager
    async def lifespan(application: FastAPI):
        application.state.embedding_service = None
        application.state.load_status = "loading"
        application.state.requests = anyio.CapacityLimiter(settings.concurrency)
        load_task = asyncio.create_task(initialize(application))
        try:
            yield
        finally:
            await load_task

    application = FastAPI(
        title="CampusBridge matching inference", lifespan=lifespan,
        docs_url=None, redoc_url=None, openapi_url=None,
    )
    application.state.settings = settings
    application.include_router(health.router)
    application.include_router(embeddings.router)
    return application


def main() -> None:
    import uvicorn

    try:
        settings = Settings.from_env()
    except ValueError as exc:
        raise SystemExit(str(exc)) from None

    uvicorn.run(
        create_app(settings), host=settings.host, port=settings.port, workers=1,
        access_log=False, proxy_headers=False, limit_concurrency=64,
    )


if __name__ == "__main__":
    main()
